#!/usr/bin/env bash
# ============================================================================
# FalconDebugger Agent — Git helpers
# ============================================================================

# Create a new branch from main.
git_create_branch() {
    local branch="$1"

    cd "$FALCON_REPO_DIR" || return 1

    git checkout "${FALCON_MAIN_BRANCH}" 2>/dev/null
    git pull --ff-only origin "${FALCON_MAIN_BRANCH}" || {
        log_warn "Could not pull latest ${FALCON_MAIN_BRANCH}. Continuing with local state."
    }
    git checkout -b "$branch"

    log_info "Created branch: ${branch}"
}

# Check if there are uncommitted changes.
git_has_changes() {
    cd "$FALCON_REPO_DIR" || return 1
    ! git diff --quiet HEAD 2>/dev/null || ! git diff --cached --quiet 2>/dev/null || [[ -n "$(git ls-files --others --exclude-standard)" ]]
}

# Stage, commit, and push.
git_commit_and_push() {
    local branch="$1"
    local message="$2"

    cd "$FALCON_REPO_DIR" || return 1

    # Stage tracked changes + new files in working dir (not unrelated dirs).
    git add .
    git commit -m "${message}

Co-Authored-By: FalconDebugger Agent <falcon@theuws.com>"

    git push -u origin "$branch"

    log_info "Pushed branch: ${branch}"
}

# Create a PR via gh CLI.
git_create_pr() {
    local branch="$1"
    local title="$2"
    local body="$3"

    cd "$FALCON_REPO_DIR" || return 1

    local pr_url
    pr_url=$(gh pr create \
        --base "${FALCON_MAIN_BRANCH}" \
        --head "$branch" \
        --title "$title" \
        --body "$body" \
        2>&1)

    echo "$pr_url"
}

# Attempt auto-merge via gh.
git_auto_merge() {
    local pr_url="$1"

    log_info "Attempting auto-merge for: ${pr_url}"

    gh pr merge "$pr_url" --auto --squash 2>&1 || {
        log_warn "Auto-merge not available. PR requires manual review."
    }
}

# Clean up a branch (switch back to main, delete local branch).
# Uses -d (safe delete) — refuses to delete unmerged branches.
git_cleanup_branch() {
    local branch="$1"

    cd "$FALCON_REPO_DIR" || return 1

    git checkout "${FALCON_MAIN_BRANCH}" 2>/dev/null || true
    git branch -d "$branch" 2>/dev/null || log_warn "Could not delete branch ${branch} (may have unmerged changes)"

    log_debug "Cleaned up branch: ${branch}"
}
