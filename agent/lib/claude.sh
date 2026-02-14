#!/usr/bin/env bash
# ============================================================================
# FalconDebugger Agent — Claude Code CLI helpers
# ============================================================================

# Build a prompt from template + feedback JSON.
build_claude_prompt() {
    local template_file="$1"
    local feedback_json="$2"

    local template
    template=$(cat "$template_file")

    local id title type priority description page_url language site_name user_agent screen_size
    id=$(echo "$feedback_json" | jq -r '.id')
    title=$(echo "$feedback_json" | jq -r '.title')
    type=$(echo "$feedback_json" | jq -r '.type')
    priority=$(echo "$feedback_json" | jq -r '.priority')
    description=$(echo "$feedback_json" | jq -r '.description')
    page_url=$(echo "$feedback_json" | jq -r '.page_url // ""')
    language=$(echo "$feedback_json" | jq -r '.language // ""')
    site_name=$(echo "$feedback_json" | jq -r '.site_name // ""')
    user_agent=$(echo "$feedback_json" | jq -r '.user_agent // ""')
    screen_size=$(echo "$feedback_json" | jq -r '.screen_size // ""')

    cat <<EOF
${template}

---

## Feedback #${id}

- **Title**: ${title}
- **Type**: ${type}
- **Priority**: ${priority}
- **Page URL**: ${page_url}
- **Language**: ${language}
- **Site**: ${site_name}
- **User Agent**: ${user_agent}
- **Screen Size**: ${screen_size}

### Description

${description}
EOF
}

# Invoke Claude Code CLI and return output.
invoke_claude() {
    local prompt="$1"
    local working_dir="$2"

    log_info "Invoking Claude Code CLI..."

    local output stderr_file exit_code
    stderr_file=$(mktemp)

    output=$(cd "$working_dir" && echo "$prompt" | claude -p \
        --dangerously-skip-permissions \
        --output-format json \
        2>"$stderr_file") && exit_code=0 || exit_code=$?

    if [[ -s "$stderr_file" ]]; then
        log_debug "Claude stderr: $(cat "$stderr_file")"
    fi
    rm -f "$stderr_file"

    if [[ $exit_code -ne 0 ]]; then
        log_error "Claude exited with code ${exit_code}"
        echo "$output"
        return $exit_code
    fi

    # Extract the text content from JSON output.
    local text
    text=$(echo "$output" | jq -r '.result // .content // .text // .' 2>/dev/null || echo "$output")

    echo "$text"
    return 0
}

# Parse STATUS line from Claude output.
# Expected: "STATUS: RESOLVED" or "STATUS: NEEDS_INFO" or "STATUS: DECLINED"
parse_claude_status() {
    local output="$1"

    # POSIX-compatible regex (grep -P not available on macOS).
    local status
    status=$(echo "$output" | grep -o 'STATUS:[[:space:]]*[A-Z_]*' | tail -1 | sed 's/STATUS:[[:space:]]*//')

    if [[ -z "$status" ]]; then
        # Default to NEEDS_INFO — safer than assuming RESOLVED.
        echo "NEEDS_INFO"
    else
        echo "$status"
    fi
}

# Parse message/reason from Claude output (after STATUS line).
parse_claude_message() {
    local output="$1"

    local message
    message=$(echo "$output" | grep -A100 'STATUS:' | tail -n +2 | head -20)

    if [[ -z "$message" ]]; then
        echo "$output" | tail -20
    else
        echo "$message"
    fi
}
