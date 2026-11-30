<div align="center">

# ⚡ WP-MCP

### The Standard, Secure Model Context Protocol (MCP) Server for WordPress & WooCommerce

[![WordPress Tested](https://img.shields.io/badge/WordPress-6.2%20%E2%80%93%206.7-21759B?style=for-the-badge&logo=wordpress&logoColor=white)](https://wordpress.org/)
[![PHP Version](https://img.shields.io/badge/PHP-8.0%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![WooCommerce Ready](https://img.shields.io/badge/WooCommerce-Compatible-96588A?style=for-the-badge&logo=woocommerce&logoColor=white)](https://woocommerce.com/)
[![MCP Spec](https://img.shields.io/badge/MCP-JSON--RPC%202.0%20%7C%20Streamable%20HTTP%20%2B%20SSE-10B981?style=for-the-badge)](https://modelcontextprotocol.io/)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue?style=for-the-badge)](./LICENSE)
[![Security: Zero Eval](https://img.shields.io/badge/Security-Defense%20in%20Depth-EF4444?style=for-the-badge)](./SECURITY.md)

**Connect Claude Desktop, Cursor, Windsurf, ChatGPT, Antigravity, or any MCP-compatible AI agent directly to your WordPress & WooCommerce site in under 60 seconds—with full-site capabilities, dry-run safety previews, and 1-click rollback.**

</div>

---

## ✨ Why WP-MCP?

Traditional AI integrations rely on brittle custom scripts, generic REST API wrappers, or bloated SaaS connectors that lock you into a single LLM provider. **WP-MCP** turns WordPress itself into a native, zero-telemetry **Model Context Protocol (MCP) Server**:

- **🔌 Universal AI Compatibility:** Works seamlessly with **Claude Desktop**, **Cursor**, **Windsurf**, **Antigravity**, **VS Code**, and custom LLM agents.
- **🧠 Full MCP Trio Support:** Implements **Tools** (with official `readOnlyHint` / `destructiveHint` annotations), live **Resources** (`wordpress://...`, `woocommerce://...`), and built-in **Prompts**.
- **🛍️ Complete WooCommerce Suite:** Manage simple & variable products, inventory, bulk pricing with preview diffs, orders, refunds, coupons, and live sales analytics.
- **🛡️ Enterprise Guardrails:** Scoped SHA-256 Bearer Tokens, Application Passwords, 4-Tier Risk Controls, Two-Phase Dry-Run Confirmation, SSRF Guards, and an instant **Emergency Kill Switch**.
- **⏪ Time-Machine Audit Trail:** Automatically captures pre-mutation snapshots before updates or deletions so you can **Roll Back AI changes in 1 click**.
- **🪶 Zero-Bloat Runtime:** Built in clean PSR-4 PHP 8.0+ with zero external Composer dependencies required on production hosts.

---

## 🏗️ Architecture

```text
┌─────────────────────────────────────────────────────────────────────────┐
│             AI Clients (Claude, Cursor, Windsurf, Antigravity)          │
└───────────────────────────────────┬─────────────────────────────────────┘
                                    │  JSON-RPC 2.0 (MCP)
          ┌─────────────────────────┴─────────────────────────┐
          ▼                                                   ▼
 Streamable HTTP / SSE                              Local Stdio Bridge
 /wp-json/wp-mcp/v1/mcp                             npx @m4tinbeigi/wp-mcp-bridge
          │                                                   │
          └─────────────────────────┬─────────────────────────┘
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                         WP-MCP Core Engine                              │
│                                                                         │
│  [1] Kill Switch & Sliding-Window Rate Limiter                          │
│  [2] SHA-256 Scoped Token / Application Password Authenticator          │
│  [3] WordPress RBAC (current_user_can) + Risk Tier Policy Gate          │
│  [4] Two-Phase Dry-Run & Confirmation Token Validator                   │
│  [5] Modular Registry (9 Core + Woo + SEO + Discovery Modules + Hooks)  │
│  [6] Pre-Mutation Snapshot Engine & Audit Logger (1-Click Rollback)     │
└───────────────────────────────────┬─────────────────────────────────────┘
                                    │
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│            WordPress Core APIs, Gutenberg Blocks & WooCommerce          │
└─────────────────────────────────────────────────────────────────────────┘
```

---

## 🚀 60-Second Quickstart

### 1. Install & Activate
1. Download or clone this repository into `wp-content/plugins/rickmcp` (or install from WordPress.org once published).
2. Activate **WP-MCP** from **WordPress Admin → Plugins**.
3. Open **WP-MCP** in your admin sidebar and use the **Quick Connect Wizard** to generate a scoped token.

### 2. Connect Your AI Client

#### Option A: Direct Streamable HTTP (Recommended for modern MCP clients)
```json
{
  "mcpServers": {
    "my-wordpress-site": {
      "url": "https://example.com/wp-json/wp-mcp/v1/mcp",
      "headers": {
        "Authorization": "Bearer wpmcp_live_YOUR_GENERATED_TOKEN"
      }
    }
  }
}
```

#### Option B: Local Stdio Bridge (`claude_desktop_config.json`)
```json
{
  "mcpServers": {
    "my-wordpress-site": {
      "command": "npx",
      "args": [
        "-y",
        "@m4tinbeigi/wp-mcp-bridge",
        "--url",
        "https://example.com/wp-json/wp-mcp/v1/mcp",
        "--token",
        "wpmcp_live_YOUR_GENERATED_TOKEN"
      ]
    }
  }
}
```

> **Tip:** You can also use native **WordPress Application Passwords** via standard HTTP Basic Auth (`Authorization: Basic base64(username:app_password)`).

---

## 🧰 Modular Capabilities Catalog

Every module can be toggled independently in **WP-MCP → Modules & Risk Matrix**:

| Module | Key Capabilities | Default Status |
|---|---|---|
| **Content & Gutenberg** | CRUD posts, pages, CPTs, block-aware editing, revisions, taxonomies, comment moderation | ✅ Enabled |
| **Media Library** | List/search media, SSRF-safe remote sideload, Alt Text & SEO metadata optimization, safe delete | ✅ Enabled |
| **Navigation & Theme** | Inspect & build `wp_nav_menu` menus, assign menu locations, list block navigation, inspect theme & sidebars | ✅ Enabled |
| **WooCommerce Suite** | Simple & variable products, stock control, bulk price Dry-Run, orders, notes, refunds, coupons, analytics | ✅ Enabled *(auto-detected)* |
| **SEO & Custom Fields** | Read/write Yoast SEO, Rank Math, AIOSEO, and ACF / custom post meta fields | ✅ Enabled |
| **Universal Discovery** | Inspect registered CPTs, Taxonomies, Gutenberg Block Registry, and dynamic `WP_REST_Server` schemas | ✅ Enabled |
| **Plugin Add-ons Engine** | Independent, installable/removable adapters for 12 popular plugins (Elementor, ACF, CF7, WPForms, Redirection, LiteSpeed, Polylang, WP Rocket, Gravity Forms, WPML, Tutor LMS, WoodMart) | ✅ Enabled |
| **Multisite Network** | List network sites and inspect cross-site summaries via `switch_to_blog` | 🔒 Opt-In |
| **Users & Roles** | Search/list users, update safe profile fields, guarded role updates (escalation lock) | 🔒 Opt-In |
| **System & Diagnostics** | Allowlisted core options, permalinks, WP-Cron management, Site Health, redacted `debug.log` tail | 🔒 Opt-In |
| **Plugins & Extensions** | Inspect installed plugins, activate/deactivate safely (never self-lockout), install official WordPress.org slugs | 🔒 Opt-In |

---

## 🛡️ 4-Tier Security & Safety Model

| Tier | Risk Profile | Enforcement Policy |
|---|---|---|
| **Tier 1 — Safe** | Read-only queries & analytics | Immediate execution (`readOnlyHint: true`) |
| **Tier 2 — Standard Write** | Single-item create/update | Capability check + automatic **Pre-Mutation Snapshot** |
| **Tier 3 — Bulk / Structural** | Bulk edits, menu rebuilds, refunds | Requires **Two-Phase Dry-Run** preview & `confirmation_token` |
| **Tier 4 — Critical Admin** | Users, plugins, system options | Disabled by default (**Opt-In**) + strict scope + confirmation token |

Read the complete security architecture in [SECURITY.md](./SECURITY.md).

---

## 🧩 Installable Famous-Plugin Add-ons

WP-MCP ships with **12 independent, modular plugin add-ons** pre-installed and active by default under **WP-MCP → Plugin Add-ons**. Each add-on can be **Activated, Deactivated, Uninstalled (Deleted), or Re-installed** independently—or you can upload custom `.zip` add-on packages:

| Add-on Slug | Target WordPress Plugin | AI Capabilities Unlocked |
|---|---|---|
| `elementor` | **Elementor** | Inspect `_elementor_data` widget tree, update widget text/headings with Rollback, list templates, regenerate CSS cache |
| `acf` | **Advanced Custom Fields** | List ACF field groups/schemas, read & update structured post/options fields |
| `contact-form-7` | **Contact Form 7** | List forms, read form markup & mail settings, create/edit forms |
| `wpforms` | **WPForms** | List forms, decode JSON form schemas, create/update forms |
| `redirection` | **Redirection** | List 301/302/307 redirect rules, add new redirects, guarded delete |
| `litespeed-cache` | **LiteSpeed Cache** | Purge all/post/URL cache and inspect caching status |
| `polylang` | **Polylang** | List site languages, inspect & link multilingual translations |
| `wp-rocket` | **WP Rocket** | Clear domain/post cache, trigger sitemap preload, inspect optimization status |
| `gravity-forms` | **Gravity Forms** | List forms, read form field schemas, retrieve recent submissions via `GFAPI` |
| `wpml` | **WPML** | List active languages and inspect TRID translation mappings |
| `tutor-lms` | **Tutor LMS** | List courses, inspect curriculum topics, and check student enrollments |
| `woodmart-theme` | **WoodMart Theme** | Read & safely update non-script WoodMart theme options with snapshot rollback |

---

## 🔐 OAuth 2.1 + PKCE & WP-CLI Support

- **OAuth 2.1 + PKCE (`S256`):** Exposes `/.well-known/oauth-authorization-server`, RFC 7591 Dynamic Client Registration (`/wp-json/wp-mcp/v1/oauth/register`), consent endpoint, and token exchange for ChatGPT Connectors & Claude Web Integrations.
- **WP-CLI (`wp mcp ...`):** Manage tokens, emergency kill switch, add-ons, and audit cleanup directly from SSH/terminal (`wp mcp status`, `wp mcp token create`, `wp mcp kill-switch on`, `wp mcp addons list`, `wp mcp cleanup-logs`).
- **Full Localization:** Includes `languages/rickmcp.pot` and compiled Persian `languages/rickmcp-fa_IR.mo` + bilingual interactive **User Guide**.

---

## 👨‍💻 Developer Extensibility

Third-party plugins and custom themes can register their own AI tools, resources, or prompts with 5 lines of PHP:

```php
add_action( 'wp_mcp_register_tools', function ( \WpMcp\Mcp\Registry $registry ) {
    $registry->register_tool(
        'my_plugin_get_bookings',
        [
            'module'      => 'discovery',
            'title'       => 'Get Custom Bookings',
            'description' => 'Fetch upcoming bookings from My Plugin.',
            'capability'  => 'manage_options',
            'risk_tier'   => 'safe',
            'annotations' => [
                'readOnlyHint'    => true,
                'destructiveHint' => false,
                'idempotentHint'  => true,
            ],
            'inputSchema' => [
                'type'       => 'object',
                'properties' => [
                    'limit' => [ 'type' => 'integer', 'default' => 10 ],
                ],
            ],
            'callback'    => function ( array $args ) {
                return [ 'bookings' => [] ];
            },
        ]
    );
} );
```

---

## 🧪 Testing & Verification

```bash
# Lint all PHP files
composer lint

# Run automated unit & MCP protocol test suite (works standalone via WP stubs)
composer test
```

---

## ⚖️ License & Trademark Protection

* **Source Code License:** Licensed under the **GNU General Public License v2.0 or later (GPL-2.0-or-later)** ([LICENSE](./LICENSE)), in compliance with official WordPress.org Plugin Directory guidelines.
* **Trademark & Attribution Notice:** The **RickMCP** name, brand identity, logos, and original artwork are **NOT** licensed under GPL and remain strictly protected under [TRADEMARK.md](./TRADEMARK.md). Any derivative distribution or fork **must** preserve all original copyright & author notices and must be clearly rebranded without using the `RickMCP` trademark.

---

## 👨‍💻 About the Author

Created and maintained by **[Rick Sanchez](https://ricksanchez.ir)**:

- 🌐 **Website:** [https://ricksanchez.ir](https://ricksanchez.ir)
- 𝕏 **X (Twitter):** [x.com/m4tinbeigi](https://x.com/m4tinbeigi)
- 📸 **Instagram:** [instagram.com/m4tinbeigi](https://instagram.com/m4tinbeigi)
- 💼 **LinkedIn:** [linkedin.com/in/matinbeigi](https://linkedin.com/in/matinbeigi)

---

<div align="center">
Built with precision for the open WordPress & AI ecosystem by <a href="https://ricksanchez.ir">Rick Sanchez</a>.
</div>
