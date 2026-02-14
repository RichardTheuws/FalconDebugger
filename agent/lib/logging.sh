#!/usr/bin/env bash
# ============================================================================
# FalconDebugger Agent — Logging helpers
# ============================================================================

log_info() {
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] [INFO]  $*" | tee -a "${FALCON_LOG_DIR:-/tmp}/falcon-agent.log"
}

log_warn() {
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] [WARN]  $*" | tee -a "${FALCON_LOG_DIR:-/tmp}/falcon-agent.log"
}

log_error() {
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] [ERROR] $*" | tee -a "${FALCON_LOG_DIR:-/tmp}/falcon-agent.log" >&2
}

log_debug() {
    if [[ "${FALCON_DEBUG:-false}" == "true" ]]; then
        echo "[$(date '+%Y-%m-%d %H:%M:%S')] [DEBUG] $*" | tee -a "${FALCON_LOG_DIR:-/tmp}/falcon-agent.log"
    fi
}
