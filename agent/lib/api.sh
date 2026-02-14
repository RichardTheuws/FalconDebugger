#!/usr/bin/env bash
# ============================================================================
# FalconDebugger Agent — API helpers (curl wrappers)
# ============================================================================

# Fetch feedback by status. Returns JSON array.
api_fetch_feedback() {
    local status="${1:-new}"

    curl -sf \
        -H "X-Falcon-Key: ${FALCON_API_KEY}" \
        -H "Content-Type: application/json" \
        "${FALCON_API_URL}/feedback?status=${status}&per_page=10"
}

# Get single feedback by ID.
api_get_feedback() {
    local id="$1"

    curl -sf \
        -H "X-Falcon-Key: ${FALCON_API_KEY}" \
        -H "Content-Type: application/json" \
        "${FALCON_API_URL}/feedback/${id}"
}

# Update feedback (PATCH).
api_update_feedback() {
    local id="$1"
    local data="$2"

    curl -sf \
        -X PATCH \
        -H "X-Falcon-Key: ${FALCON_API_KEY}" \
        -H "Content-Type: application/json" \
        -d "$data" \
        "${FALCON_API_URL}/feedback/${id}"
}

# Add a comment to a feedback item.
api_add_comment() {
    local id="$1"
    local content="$2"
    local author="${3:-FalconAgent}"

    curl -sf \
        -X POST \
        -H "X-Falcon-Key: ${FALCON_API_KEY}" \
        -H "Content-Type: application/json" \
        -d "{\"content\": $(echo "$content" | jq -Rs .), \"author\": \"${author}\"}" \
        "${FALCON_API_URL}/feedback/${id}/comments"
}
