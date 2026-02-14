#!/usr/bin/env bash
# ============================================================================
# FalconDebugger Agent — Installation helper
#
# Checks dependencies, creates directories, sets up launchd (macOS).
# ============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "FalconDebugger Agent — Setup"
echo "============================"
echo ""

# Check dependencies.
echo "Checking dependencies..."
MISSING=()

command -v bash >/dev/null 2>&1 || MISSING+=("bash")
command -v curl >/dev/null 2>&1 || MISSING+=("curl")
command -v jq >/dev/null 2>&1 || MISSING+=("jq (brew install jq)")
command -v git >/dev/null 2>&1 || MISSING+=("git")
command -v claude >/dev/null 2>&1 || MISSING+=("claude (npm install -g @anthropic-ai/claude-code)")
command -v gh >/dev/null 2>&1 || MISSING+=("gh (brew install gh)")

if [[ ${#MISSING[@]} -gt 0 ]]; then
    echo ""
    echo "Missing dependencies:"
    for dep in "${MISSING[@]}"; do
        echo "  - $dep"
    done
    echo ""
    echo "Install missing dependencies and run again."
    exit 1
fi

echo "  All dependencies found."
echo ""

# Create directories.
echo "Creating directories..."
mkdir -p "${SCRIPT_DIR}/logs"
echo "  Created ${SCRIPT_DIR}/logs"

# Create .env if it doesn't exist.
if [[ ! -f "${SCRIPT_DIR}/.env" ]]; then
    cp "${SCRIPT_DIR}/.env.example" "${SCRIPT_DIR}/.env"
    echo ""
    echo "Created .env from template. Edit it with your configuration:"
    echo "  ${SCRIPT_DIR}/.env"
else
    echo "  .env already exists."
fi

# Make scripts executable.
chmod +x "${SCRIPT_DIR}/falcon-agent.sh"
chmod +x "${SCRIPT_DIR}/install.sh"
echo "  Made scripts executable."

# Offer launchd setup (macOS only).
if [[ "$(uname)" == "Darwin" ]]; then
    echo ""
    echo "macOS detected. Set up launchd for automatic polling?"
    read -r -p "Install launchd plist? [y/N] " response

    if [[ "$response" =~ ^[Yy]$ ]]; then
        PLIST_SRC="${SCRIPT_DIR}/schedules/com.falcondebugger.agent.plist"
        PLIST_DST="${HOME}/Library/LaunchAgents/com.falcondebugger.agent.plist"

        # Update paths in the plist.
        sed "s|/path/to/falcon-agent.sh|${SCRIPT_DIR}/falcon-agent.sh|g" "$PLIST_SRC" > "$PLIST_DST"

        launchctl unload "$PLIST_DST" 2>/dev/null || true
        launchctl load "$PLIST_DST"

        echo "  Installed and loaded: ${PLIST_DST}"
        echo "  Agent will run every 30 minutes."
    fi
fi

echo ""
echo "Setup complete! Next steps:"
echo "  1. Edit ${SCRIPT_DIR}/.env with your configuration"
echo "  2. Run: ${SCRIPT_DIR}/falcon-agent.sh --test"
echo "  3. Run: ${SCRIPT_DIR}/falcon-agent.sh --run"
