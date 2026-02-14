#!/usr/bin/env bash
# ============================================================================
# FalconDebugger Agent — Autonomous feedback-to-fix pipeline
#
# Polls WordPress REST API for new feedback, pipes to Claude Code CLI,
# creates git branches, commits fixes, and opens PRs.
#
# Usage:
#   falcon-agent.sh --run          # Process one feedback item
#   falcon-agent.sh --loop         # Continuous loop (30 min interval)
#   falcon-agent.sh --optimize     # Proactive code review (no feedback)
#   falcon-agent.sh --status       # Show agent status
#   falcon-agent.sh --test         # Test connections (API, Claude, gh)
#
# Inspired by Joost de Valk's autonomous feedback pipeline at Rondo Club.
# ============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Load config first (before libs, so env vars are available).
ENV_FILE="${SCRIPT_DIR}/.env"
if [[ -f "$ENV_FILE" ]]; then
    set -a
    source "$ENV_FILE"
    set +a
fi

# Source libraries.
source "${SCRIPT_DIR}/lib/logging.sh"
source "${SCRIPT_DIR}/lib/api.sh"
source "${SCRIPT_DIR}/lib/claude.sh"
source "${SCRIPT_DIR}/lib/git.sh"

# Required environment variables.
: "${FALCON_API_URL:?Set FALCON_API_URL in .env (e.g. https://yoursite.com/wp-json/falcon/v1)}"
: "${FALCON_API_KEY:?Set FALCON_API_KEY in .env}"
: "${FALCON_REPO_DIR:?Set FALCON_REPO_DIR in .env (path to your project repo)}"
: "${FALCON_MAIN_BRANCH:=main}"
: "${FALCON_LOOP_INTERVAL:=1800}" # 30 minutes
: "${FALCON_AUTO_MERGE:=false}"
: "${FALCON_LOG_DIR:=${SCRIPT_DIR}/logs}"
: "${FALCON_LOCK_FILE:=${SCRIPT_DIR}/.lock}"

# Validate numeric interval.
if ! [[ "$FALCON_LOOP_INTERVAL" =~ ^[0-9]+$ ]]; then
    echo "FALCON_LOOP_INTERVAL must be a number, got: $FALCON_LOOP_INTERVAL" >&2
    exit 1
fi

# Ensure log directory exists.
mkdir -p "$FALCON_LOG_DIR"

# ============================================================================
# Lock management — prevent concurrent runs (atomic via noclobber)
# ============================================================================

acquire_lock() {
    if (set -o noclobber; echo $$ > "$FALCON_LOCK_FILE") 2>/dev/null; then
        return 0
    fi

    # Lock file exists — check if stale.
    local pid
    pid=$(cat "$FALCON_LOCK_FILE" 2>/dev/null || echo "unknown")

    # If the PID is our own (e.g. re-acquiring in loop mode), allow it.
    if [[ "$pid" == "$$" ]]; then
        return 0
    fi

    if [[ "$pid" != "unknown" ]] && kill -0 "$pid" 2>/dev/null; then
        log_error "Another instance is running (PID: $pid). Exiting."
        exit 1
    fi

    log_warn "Stale lock file found (PID: $pid). Removing."
    rm -f "$FALCON_LOCK_FILE"

    # Retry once.
    if (set -o noclobber; echo $$ > "$FALCON_LOCK_FILE") 2>/dev/null; then
        return 0
    fi

    log_error "Could not acquire lock after removing stale file. Exiting."
    exit 1
}

release_lock() {
    rm -f "$FALCON_LOCK_FILE"
}

trap release_lock EXIT

# ============================================================================
# Core workflow
# ============================================================================

process_feedback() {
    local feedback_json="$1"
    local id title type priority description page_url language

    id=$(echo "$feedback_json" | jq -r '.id')
    title=$(echo "$feedback_json" | jq -r '.title')
    type=$(echo "$feedback_json" | jq -r '.type')
    priority=$(echo "$feedback_json" | jq -r '.priority')
    description=$(echo "$feedback_json" | jq -r '.description')
    page_url=$(echo "$feedback_json" | jq -r '.page_url // ""')
    language=$(echo "$feedback_json" | jq -r '.language // ""')

    log_info "Processing feedback #${id}: ${title} (${type}, ${priority})"

    # Update status to in_progress.
    api_update_feedback "$id" '{"status": "in_progress"}'

    # Sanitize branch name components.
    local safe_type safe_title branch_name
    safe_type=$(echo "$type" | sed 's/[^a-z0-9]/-/g')
    safe_title=$(echo "$title" | tr '[:upper:]' '[:lower:]' | sed 's/[^a-z0-9]/-/g' | sed 's/-$//' | head -c 40)
    branch_name="falcon/${safe_type}/${id}-${safe_title}"

    git_create_branch "$branch_name"

    # Build the prompt for Claude.
    local prompt_file="${SCRIPT_DIR}/prompts/agent-prompt.md"
    local prompt
    prompt=$(build_claude_prompt "$prompt_file" "$feedback_json")

    # Invoke Claude Code — capture exit code safely.
    local claude_output claude_exit
    claude_output=$(invoke_claude "$prompt" "$FALCON_REPO_DIR") && claude_exit=0 || claude_exit=$?

    if [[ $claude_exit -ne 0 ]]; then
        log_error "Claude failed for feedback #${id}"
        api_update_feedback "$id" "{\"status\": \"needs_info\", \"agent_response\": \"Claude Code failed to process this feedback. Manual review needed.\"}"
        api_add_comment "$id" "Agent encountered an error processing this feedback. Claude exit code: ${claude_exit}"
        git_cleanup_branch "$branch_name"
        return 1
    fi

    # Parse Claude's status line.
    local status_line
    status_line=$(parse_claude_status "$claude_output")

    case "$status_line" in
        RESOLVED)
            log_info "Claude resolved feedback #${id}"

            # Check if there are actual changes to commit.
            if git_has_changes; then
                git_commit_and_push "$branch_name" "fix(falcon-${id}): ${title}"

                # Create PR — use jq for safe JSON construction.
                local pr_body pr_url
                pr_body=$(printf 'Resolves feedback #%s.\n\n%s\n\n---\n*Auto-generated by FalconDebugger Agent*' "$id" "$description")
                pr_url=$(git_create_pr "$branch_name" "${type}: ${title}" "$pr_body")

                # Use jq for safe JSON construction.
                local update_json
                update_json=$(jq -n \
                    --arg status "resolved" \
                    --arg pr_url "$pr_url" \
                    --arg response "$claude_output" \
                    '{status: $status, pr_url: $pr_url, agent_response: $response}')
                api_update_feedback "$id" "$update_json"
                api_add_comment "$id" "Fix submitted: ${pr_url}"

                log_info "PR created: ${pr_url}"

                # Auto-merge if configured.
                if [[ "$FALCON_AUTO_MERGE" == "true" ]]; then
                    git_auto_merge "$pr_url"
                fi
            else
                log_warn "Claude reported RESOLVED but no file changes detected."
                api_update_feedback "$id" "{\"status\": \"needs_info\", \"agent_response\": \"Agent reported resolved but no code changes were made. Manual review recommended.\"}"
            fi
            ;;

        NEEDS_INFO)
            log_info "Claude needs more info for feedback #${id}"
            local agent_msg
            agent_msg=$(parse_claude_message "$claude_output")
            local update_json
            update_json=$(jq -n --arg status "needs_info" --arg response "$agent_msg" '{status: $status, agent_response: $response}')
            api_update_feedback "$id" "$update_json"
            api_add_comment "$id" "Agent needs more information: ${agent_msg}"
            git_cleanup_branch "$branch_name"
            ;;

        DECLINED)
            log_info "Claude declined feedback #${id}"
            local decline_reason
            decline_reason=$(parse_claude_message "$claude_output")
            local update_json
            update_json=$(jq -n --arg status "declined" --arg response "$decline_reason" '{status: $status, agent_response: $response}')
            api_update_feedback "$id" "$update_json"
            api_add_comment "$id" "Agent declined: ${decline_reason}"
            git_cleanup_branch "$branch_name"
            ;;

        *)
            log_warn "Unknown status from Claude for feedback #${id}: ${status_line}"
            local update_json
            update_json=$(jq -n --arg status "needs_info" --arg response "$claude_output" '{status: $status, agent_response: $response}')
            api_update_feedback "$id" "$update_json"
            git_cleanup_branch "$branch_name"
            ;;
    esac
}

# ============================================================================
# Modes
# ============================================================================

# Process one feedback item (no locking — caller handles locks).
_process_one() {
    log_info "Fetching new feedback..."

    local feedback_list
    feedback_list=$(api_fetch_feedback "new")

    local count
    count=$(echo "$feedback_list" | jq 'length')

    if [[ "$count" == "0" || "$count" == "null" ]]; then
        log_info "No new feedback to process."
        return 0
    fi

    log_info "Found ${count} new feedback item(s). Processing first one."

    local first
    first=$(echo "$feedback_list" | jq '.[0]')
    process_feedback "$first"
}

run_once() {
    acquire_lock
    _process_one
}

run_loop() {
    acquire_lock
    log_info "Starting FalconDebugger agent loop (interval: ${FALCON_LOOP_INTERVAL}s)"

    while true; do
        _process_one || true
        log_info "Sleeping ${FALCON_LOOP_INTERVAL} seconds..."
        sleep "$FALCON_LOOP_INTERVAL"
    done
}

run_optimize() {
    acquire_lock
    log_info "Running proactive code optimization..."

    # Create branch BEFORE invoking Claude so changes land on the branch.
    local branch_name="falcon/optimize/$(date +%Y%m%d-%H%M%S)"
    git_create_branch "$branch_name"

    local prompt_file="${SCRIPT_DIR}/prompts/optimize-prompt.md"
    local prompt
    prompt=$(cat "$prompt_file")

    local claude_output claude_exit
    claude_output=$(invoke_claude "$prompt" "$FALCON_REPO_DIR") && claude_exit=0 || claude_exit=$?

    if [[ $claude_exit -eq 0 ]] && git_has_changes; then
        git_commit_and_push "$branch_name" "refactor: proactive code quality improvements"
        local pr_body pr_url
        pr_body=$(printf 'Automated code quality review by FalconDebugger Agent.\n\n---\n*Auto-generated by FalconDebugger Agent*')
        pr_url=$(git_create_pr "$branch_name" "refactor: proactive code quality improvements" "$pr_body")
        log_info "Optimization PR: ${pr_url}"
    else
        log_info "No optimization changes needed."
        git_cleanup_branch "$branch_name"
    fi
}

run_status() {
    echo "FalconDebugger Agent Status"
    echo "=========================="
    echo ""
    echo "API URL:        ${FALCON_API_URL}"
    echo "Repo:           ${FALCON_REPO_DIR}"
    echo "Main branch:    ${FALCON_MAIN_BRANCH}"
    echo "Loop interval:  ${FALCON_LOOP_INTERVAL}s"
    echo "Auto-merge:     ${FALCON_AUTO_MERGE}"
    echo "Log dir:        ${FALCON_LOG_DIR}"
    echo ""

    if [[ -f "$FALCON_LOCK_FILE" ]]; then
        echo "Lock: ACTIVE (PID: $(cat "$FALCON_LOCK_FILE"))"
    else
        echo "Lock: None"
    fi
    echo ""

    # Check API health.
    echo -n "API health: "
    local health
    health=$(curl -sf "${FALCON_API_URL}/health" 2>/dev/null) && echo "OK ($(echo "$health" | jq -r '.version'))" || echo "UNREACHABLE"

    # Check Claude.
    echo -n "Claude CLI: "
    command -v claude >/dev/null 2>&1 && echo "Available" || echo "NOT FOUND"

    # Check gh CLI.
    echo -n "GitHub CLI: "
    command -v gh >/dev/null 2>&1 && echo "Available ($(gh auth status 2>&1 | head -1))" || echo "NOT FOUND"

    # Check jq.
    echo -n "jq:         "
    command -v jq >/dev/null 2>&1 && echo "Available" || echo "NOT FOUND"
}

run_test() {
    log_info "Running connection tests..."
    local pass=0
    local fail=0

    # Test 1: API health.
    echo -n "  API health check... "
    if curl -sf "${FALCON_API_URL}/health" >/dev/null 2>&1; then
        echo "PASS"
        pass=$((pass + 1))
    else
        echo "FAIL"
        fail=$((fail + 1))
    fi

    # Test 2: API auth.
    echo -n "  API authentication... "
    if api_fetch_feedback "new" >/dev/null 2>&1; then
        echo "PASS"
        pass=$((pass + 1))
    else
        echo "FAIL"
        fail=$((fail + 1))
    fi

    # Test 3: Claude CLI.
    echo -n "  Claude Code CLI... "
    if command -v claude >/dev/null 2>&1; then
        echo "PASS"
        pass=$((pass + 1))
    else
        echo "FAIL (install: npm install -g @anthropic-ai/claude-code)"
        fail=$((fail + 1))
    fi

    # Test 4: GitHub CLI.
    echo -n "  GitHub CLI (gh)... "
    if command -v gh >/dev/null 2>&1 && gh auth status >/dev/null 2>&1; then
        echo "PASS"
        pass=$((pass + 1))
    else
        echo "FAIL (install: brew install gh && gh auth login)"
        fail=$((fail + 1))
    fi

    # Test 5: jq.
    echo -n "  jq... "
    if command -v jq >/dev/null 2>&1; then
        echo "PASS"
        pass=$((pass + 1))
    else
        echo "FAIL (install: brew install jq)"
        fail=$((fail + 1))
    fi

    # Test 6: Repo access.
    echo -n "  Repo directory... "
    if [[ -d "$FALCON_REPO_DIR/.git" ]]; then
        echo "PASS"
        pass=$((pass + 1))
    else
        echo "FAIL (${FALCON_REPO_DIR} is not a git repo)"
        fail=$((fail + 1))
    fi

    echo ""
    echo "Results: ${pass} passed, ${fail} failed"

    [[ $fail -eq 0 ]] && return 0 || return 1
}

# ============================================================================
# Main
# ============================================================================

case "${1:---help}" in
    --run)
        run_once
        ;;
    --loop)
        run_loop
        ;;
    --optimize)
        run_optimize
        ;;
    --status)
        run_status
        ;;
    --test)
        run_test
        ;;
    --help|-h)
        echo "Usage: falcon-agent.sh [--run|--loop|--optimize|--status|--test]"
        echo ""
        echo "Modes:"
        echo "  --run        Process one new feedback item"
        echo "  --loop       Continuous polling loop (${FALCON_LOOP_INTERVAL:-1800}s interval)"
        echo "  --optimize   Proactive code quality review"
        echo "  --status     Show agent configuration and dependency status"
        echo "  --test       Test all connections (API, Claude, gh, repo)"
        exit 0
        ;;
    *)
        echo "Unknown option: $1"
        echo "Run with --help for usage."
        exit 1
        ;;
esac
