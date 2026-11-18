# Changelog

All notable changes to FalconDebugger will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.1] - 2026-11-18

### Fixed
- Link to Joost de Valk's write-up pointed to a page that no longer exists; it now points to
  "Building an Autonomous Feedback Agent" (README, CREDITS and plugin header).

## [1.0.0] - 2026-02-14

### Added
- WordPress plugin with Custom Post Type `falcon_feedback`
- REST API (`falcon/v1`) with API key authentication (X-Falcon-Key header)
- Admin UI with WP_List_Table, detail view, and settings page
- Frontend feedback widget (admin bar + optional floating button)
- Keyboard shortcut Ctrl+Shift+F to open feedback modal
- Auto-capture: page URL, user agent, screen size, WP version, blog ID
- Multisite support: feedback centralized on main site via `switch_to_blog()`
- Polylang integration with graceful degradation
- WPML integration with graceful degradation
- API key security: SHA-256 hashed, timing-safe comparison
- Rate limiting via WordPress transients (60/hour default)
- IP whitelist support (optional)
- CLI agent (`falcon-agent.sh`) with modes: --run, --loop, --optimize, --status, --test
- Claude Code CLI integration for autonomous bug fixing
- GitHub PR creation via `gh` CLI
- Lock file to prevent concurrent agent runs
- macOS launchd plist for 30-minute scheduling
- Agent prompts for fix, review, and optimization workflows
- Clean uninstall (removes all data)
