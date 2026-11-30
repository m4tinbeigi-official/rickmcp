=== WP-MCP — AI Model Context Protocol Bridge for WordPress & WooCommerce ===
Contributors: ricksanchez
Tags: mcp, ai, woocommerce, automation, claude, cursor, rest-api, assistant
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Claude, Cursor, ChatGPT, Antigravity, and any MCP-compatible AI agent to WordPress and WooCommerce with granular security, dry-run previews, and 1-click rollback.

== Description ==

**WP-MCP** turns your WordPress & WooCommerce site into a secure, standard **Model Context Protocol (MCP)** Server. Connect your favorite AI desktop or IDE assistant in under 60 seconds and manage content, products, orders, SEO, menus, users, diagnostics, and site settings using natural language—while retaining full administrative control.

= Key Features =

* **Standard MCP Transport:** Implements JSON-RPC 2.0 over Streamable HTTP (`/wp-json/wp-mcp/v1/mcp`) and Legacy HTTP+SSE (`/sse`, `/messages`), plus an optional zero-config local stdio bridge (`npx @m4tinbeigi/wp-mcp-bridge`).
* **Full WordPress & Gutenberg Control:** Create, edit, search, schedule, and manage posts, pages, Custom Post Types, Gutenberg block content, revisions, categories, tags, and comments.
* **Complete WooCommerce Automation:** Manage simple & variable products, stock levels, bulk price adjustments (with safe Dry-Run preview), orders, tracking notes, refunds, coupons, and store sales analytics.
* **Media Library & SEO Integration:** Sideload remote images safely (SSRF-protected), optimize missing Alt Text, and read/write Yoast SEO, Rank Math, AIOSEO, and ACF metadata.
* **Menus, Navigation & Site Diagnostics:** Inspect and update navigation menus, WP-Cron schedules, WordPress Site Health, core allowlisted settings, and redacted `debug.log` tails.
* **Universal REST Discovery:** Optionally expose registered WordPress REST routes and Gutenberg block registries dynamically to AI agents.
* **Enterprise-Grade Security & Guardrails:**
  * Scoped SHA-256 Bearer Tokens + WordPress Application Passwords
  * Strict `current_user_can()` verification on every call
  * 4-Tier Risk Matrix (high-privilege modules disabled by default)
  * Two-Phase Dry-Run Confirmation Tokens for bulk/destructive operations
  * Pre-Mutation State Snapshots & **1-Click Rollback** in the Admin Audit Log
  * Instant **Emergency Kill Switch**
  * 100% Zero External Telemetry (all data stays strictly between your AI client and your WordPress server)

== Installation ==

1. Upload the `wp-mcp` folder to `/wp-content/plugins/` or install directly through the WordPress Plugins screen.
2. Activate the plugin via the **Plugins** menu in WordPress.
3. Open **WP-MCP** in your WordPress Admin sidebar.
4. Generate a scoped connection token in the **Quick Connect Wizard** and paste the generated configuration into Claude Desktop, Cursor, Windsurf, or your MCP client.

== Frequently Asked Questions ==

= Does WP-MCP send my site data to third-party servers? =
No. WP-MCP operates strictly inside your own WordPress server with zero telemetry or external tracking. AI clients connect directly to your site over HTTPS.

= Can AI accidentally break my site or delete products? =
No. Destructive and bulk tools require an explicit two-phase Dry-Run confirmation token, critical modules (Plugins, Users, System Settings) are disabled by default, and mutating tools capture pre-action snapshots so you can roll back changes in one click.

= Does it require WooCommerce? =
No. All WordPress core modules work standalone. When WooCommerce is active, the WooCommerce module automatically unlocks store management tools.

== Screenshots ==

1. Quick Connect Wizard with instant client configuration generator and live connection tester.
2. Modular Tool & Risk Tier Access Matrix.
3. AI Audit Log timeline with Pre-Mutation Snapshots and 1-Click Rollback.

== Changelog ==

= 1.1.0 =
* Added OAuth 2.1 + PKCE (`S256`) + RFC 7591 Dynamic Client Registration for cloud MCP connectors.
* Added WP-CLI commands (`wp mcp status|token|kill-switch|addons|cleanup-logs`), daily Audit Retention Cleanup cron, and live Usage Analytics widget.
* Added 5 new famous-plugin add-ons: WP Rocket, Gravity Forms, WPML, Tutor LMS, and WoodMart Theme Options (12 add-ons total).
* Expanded WooCommerce (customers, shipping/gateways, bulk stock Dry-Run), Media (Base64 image upload, bulk alt text), Navigation (theme.json, FSE templates, widgets), System (DB inspect/cleanup, JSON/CSV export), and WordPress Multisite support.
* Added full Persian translation (`wp-mcp-fa_IR.mo`) and interactive bilingual User Guide tab.

= 1.0.0 =
* Initial release: Full MCP server (Streamable HTTP + SSE), 9 modular tool suites, 7 installable/removable famous-plugin add-ons (Elementor, ACF, Contact Form 7, WPForms, Redirection, LiteSpeed Cache, Polylang), 4-tier security guardrails, Dry-Run confirmation engine, Audit Log with 1-Click Rollback, and native WordPress Admin dashboard.

== Author ==

Developed by Rick Sanchez (https://ricksanchez.ir)

* Website: https://ricksanchez.ir
* X (Twitter): https://x.com/m4tinbeigi
* Instagram: https://instagram.com/m4tinbeigi
* LinkedIn: https://linkedin.com/in/matinbeigi
