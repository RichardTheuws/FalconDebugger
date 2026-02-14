# FalconDebugger

Autonomous feedback-to-fix pipeline for WordPress. Users report bugs via a widget, a CLI agent polls for new feedback, pipes it to Claude Code for autonomous fixes, and creates pull requests automatically.

**Inspired by [Joost de Valk](https://joost.blog/autonomous-feedback-to-fix/)'s autonomous feedback pipeline at Rondo Club.** See [CREDITS.md](CREDITS.md) for full attribution.

## How It Works

```
WordPress Site                          Developer Machine
┌─────────────────────┐                ┌─────────────────────────┐
│  Feedback Widget     │                │  falcon-agent.sh        │
│  (admin bar / Ctrl+  │    REST API    │                         │
│   Shift+F)           │◄──────────────►│  Poll → Claude Code CLI │
│                      │  X-Falcon-Key  │  → git branch → fix     │
│  CPT: falcon_feedback│                │  → commit → gh pr create│
│  (main site)         │                │  → Copilot review       │
└─────────────────────┘                └─────────────────────────┘
```

## Features

- **WordPress Plugin** — Custom Post Type, REST API, admin UI, feedback widget
- **CLI Agent** — Bash-based, polls every 30 min, zero external dependencies
- **Claude Code Integration** — Autonomous bug fixing with structured prompts
- **Multisite Support** — Feedback centralized on main site, widget on all subsites
- **Multilanguage** — Polylang and WPML integration with graceful degradation
- **Secure** — SHA-256 hashed API keys, rate limiting, IP whitelist
- **GitHub PRs** — Automatic branch creation, PR, and optional auto-merge

## Requirements

### Plugin (Server)
- WordPress 6.0+
- PHP 8.0+
- Optional: Polylang or WPML (for language context)

### Agent (Developer Machine)
- bash 4.0+, curl, jq
- [Claude Code CLI](https://claude.ai/claude-code) (`claude`)
- [GitHub CLI](https://cli.github.com/) (`gh`, authenticated)
- git
- macOS (launchd) or Linux (cron)

## Installation

### Plugin

1. Download or clone this repo
2. Copy `plugin/` to `wp-content/plugins/falcon-debugger/`
3. Activate the plugin (or Network Activate on multisite)
4. Go to **FalconDebugger > Settings** to generate an API key

### Agent

```bash
cd agent/
./install.sh
```

This will:
- Check all dependencies
- Create the `.env` file from template
- Optionally set up macOS launchd for automatic polling

Then configure your `.env`:

```bash
# Edit agent/.env
FALCON_API_URL=https://yoursite.com/wp-json/falcon/v1
FALCON_API_KEY=your-api-key-from-settings
FALCON_REPO_DIR=/path/to/your/project
```

### Test the Connection

```bash
./falcon-agent.sh --test
```

## Usage

### Submit Feedback (WordPress)

- Click **Report Bug** in the admin bar
- Or press **Ctrl+Shift+F** anywhere on the site
- Fill in type, priority, title, and description
- Auto-captured: page URL, user agent, screen size, language, site info

### Process Feedback (Agent)

```bash
# Process one feedback item
./falcon-agent.sh --run

# Continuous polling (every 30 min)
./falcon-agent.sh --loop

# Proactive code review (no feedback needed)
./falcon-agent.sh --optimize

# Check configuration and dependencies
./falcon-agent.sh --status
```

### REST API

All endpoints require `X-Falcon-Key` header (except `/health`).

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/falcon/v1/health` | Status check (no auth) |
| GET | `/falcon/v1/feedback` | List feedback (filterable) |
| GET | `/falcon/v1/feedback/{id}` | Get single feedback |
| PATCH | `/falcon/v1/feedback/{id}` | Update status/PR URL |
| POST | `/falcon/v1/feedback/{id}/comments` | Add agent comment |
| GET | `/falcon/v1/feedback/{id}/comments` | Get comments |

#### Example

```bash
# Health check
curl https://yoursite.com/wp-json/falcon/v1/health

# List new feedback
curl -H "X-Falcon-Key: YOUR_KEY" \
  "https://yoursite.com/wp-json/falcon/v1/feedback?status=new"

# Update feedback status
curl -X PATCH \
  -H "X-Falcon-Key: YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"status": "resolved", "pr_url": "https://github.com/..."}' \
  "https://yoursite.com/wp-json/falcon/v1/feedback/123"
```

## Multisite

When network-activated:
- Feedback widget appears on **all subsites**
- All feedback is stored on the **main site** (centralized)
- Each feedback item records `blog_id`, `site_url`, `site_name`
- The agent polls one endpoint and gets feedback from all sites

## Multilanguage

Supports Polylang and WPML with graceful degradation:

| Plugin | Data Captured |
|--------|---------------|
| Polylang | `language` (slug), `locale` |
| WPML | `language` (code), `locale`, `trid` (translation group) |
| None | `locale` only (from WordPress) |

If neither plugin is active, the plugin works identically — language fields are simply empty.

## Configuration

### Plugin Settings (WordPress Admin)

- **API Key** — Generate/regenerate, shown once
- **Rate Limit** — Requests per hour (default: 60)
- **IP Whitelist** — One IP per line (empty = allow all)
- **Widget Roles** — Which WordPress roles can see the widget
- **Floating Button** — Show/hide the floating report button

### Agent Settings (.env)

| Variable | Default | Description |
|----------|---------|-------------|
| `FALCON_API_URL` | (required) | WordPress REST API base URL |
| `FALCON_API_KEY` | (required) | API key from plugin settings |
| `FALCON_REPO_DIR` | (required) | Path to your project git repo |
| `FALCON_MAIN_BRANCH` | `main` | Main branch name |
| `FALCON_LOOP_INTERVAL` | `1800` | Polling interval in seconds |
| `FALCON_AUTO_MERGE` | `false` | Auto-squash-merge PRs |
| `FALCON_DEBUG` | `false` | Enable debug logging |

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Submit a pull request

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

## Credits

See [CREDITS.md](CREDITS.md) for full attribution.

FalconDebugger is inspired by [Joost de Valk](https://joost.blog/autonomous-feedback-to-fix/)'s autonomous feedback pipeline at Rondo Club.
