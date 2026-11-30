=== Rick MCP ===
Contributors: ricksanchez
Tags: mcp, ai, woocommerce, automation, claude, cursor, rest-api, assistant
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Claude, Cursor, ChatGPT, Antigravity, and any MCP-compatible AI agent to WordPress and WooCommerce with granular security, dry-run previews, and 1-click rollback.

== Description ==

**Rick MCP** turns your WordPress & WooCommerce site into a secure, standard **Model Context Protocol (MCP)** Server. Connect your favorite AI desktop or IDE assistant in under 60 seconds and manage content, products, orders, SEO, menus, users, diagnostics, and site settings using natural language—while retaining full administrative control.

= Key Features =

* **Standard MCP Transport:** Implements JSON-RPC 2.0 over Streamable HTTP (`/wp-json/wp-mcp/v1/mcp`) and Legacy HTTP+SSE (`/sse`, `/messages`), plus an optional zero-config local stdio bridge (`npx @m4tinbeigi/wp-mcp-bridge`).
* **Full WordPress & Gutenberg Control:** Create, edit, search, schedule, and manage posts, pages, Custom Post Types, Gutenberg block content, revisions, categories, tags, and comments.
* **Complete WooCommerce Automation:** Manage simple & variable products, product variations, customer reviews moderation, stock levels, bulk price adjustments (with safe Dry-Run preview), orders, tracking notes, refunds, coupons, and store sales analytics.
* **Media Library & SEO Integration:** Sideload remote images safely (SSRF-protected), set/remove post featured images, optimize missing Alt Text, and read/write Yoast SEO, Rank Math, AIOSEO, and ACF metadata.
* **Menus, Navigation & Site Diagnostics:** Inspect and update navigation menus, WP-Cron schedules, WordPress Site Health, core allowlisted settings, and redacted `debug.log` tails.
* **Universal REST Discovery:** Optionally expose registered WordPress REST routes and Gutenberg block registries dynamically to AI agents.
* **Enterprise-Grade Security & Guardrails:**
  * Scoped SHA-256 Bearer Tokens + WordPress Application Passwords
  * Strict `current_user_can()` verification on every call
  * Global IP allowlist & custom CORS origin filtering
  * Draft-only enforcement policy preventing unreviewed direct publishing
  * Real-time security email and webhook alerts for critical operations
  * 4-Tier Risk Matrix (high-privilege modules disabled by default)
  * Two-Phase Dry-Run Confirmation Tokens with configurable TTL
  * Pre-Mutation State Snapshots & **1-Click Rollback** in the Admin Audit Log
  * Audit log CSV/JSON export and snapshot database pruning
  * Instant **Emergency Kill Switch**
  * 100% Zero External Telemetry (all data stays strictly between your AI client and your WordPress server)

== Installation ==

1. Upload the `rickmcp` folder to `/wp-content/plugins/` or install directly through the WordPress Plugins screen.
2. Activate the plugin via the **Plugins** menu in WordPress.
3. Open **Rick MCP** in your WordPress Admin sidebar.
4. Generate a scoped connection token in the **Quick Connect Wizard** and paste the generated configuration into Claude Desktop, Cursor, Windsurf, or your MCP client.

== Frequently Asked Questions ==

= Does Rick MCP send my site data to third-party servers? =
No. Rick MCP operates strictly inside your own WordPress server with zero telemetry or external tracking. AI clients connect directly to your site over HTTPS.

= Can AI accidentally break my site or delete products? =
No. Destructive and bulk tools require an explicit two-phase Dry-Run confirmation token, critical modules (Plugins, Users, System Settings) are disabled by default, and mutating tools capture pre-action snapshots so you can roll back changes in one click.

= Does it require WooCommerce? =
No. All WordPress core modules work standalone. When WooCommerce is active, the WooCommerce module automatically unlocks store management tools.

== Screenshots ==

1. Quick Connect Wizard with instant client configuration generator and live connection tester.
2. Modular Tool & Risk Tier Access Matrix.
3. AI Audit Log timeline with Pre-Mutation Snapshots and 1-Click Rollback.

== Changelog ==

= 1.3.0 =
* Added official WordPress Abilities API Bridge (`wp_mcp_discover_abilities`, `wp_mcp_get_ability_info`, `wp_mcp_execute_ability`) for seamless compatibility with WordPress/mcp-adapter and future core Abilities API.
* Added 17 new famous plugin & theme add-ons (31 add-ons total in catalog): Flatsome, GeneratePress, Kadence, Meta Box, JetEngine, Pods, Bricks Builder, Divi, Spectra, LearnDash, MemberPress, Fluent Forms, Formidable Forms, Easy Digital Downloads, WooCommerce Subscriptions, UpdraftPlus, and Wordfence.
* Added Full Site Editing (FSE) Global Styles update (`wp_mcp_update_theme_json`) and Block Patterns discovery (`wp_mcp_list_block_patterns`).
* Added 1-Click AI Client Configuration exporter tool (`wp_mcp_export_client_config`) and built-in prompts catalog.
* Added periodic SSE Keep-Alive Heartbeat comments to prevent Cloudflare 524 timeouts on shared and reverse-proxy hosting.

= 1.2.0 =
* Fixed admin menu slug inconsistency and asset enqueuing (`admin.php?page=rickmcp`).
* Added "Enforce Draft-Only Policy" (`enforce_draft_only`) preventing AI from directly publishing posts/products without admin review.
* Added "Global IP Allowlist" (`global_ip_allowlist`) for server-level restriction of all incoming MCP connections.
* Added real-time Security Alerts via Email (`security_alert_email`) and Webhook (`security_webhook_url`) on Tier 3/4 operations, rate limit floods, and blocked attempts.
* Added configurable Confirmation Token TTL (`confirmation_ttl_minutes`) and Audit Log Retention Days (`audit_retention_days`) directly in the Admin UI.
* Added custom CORS Origins support (`allowed_cors_origins`) for browser and web-based AI clients.
* Added AI media upload safeguards: configurable Max Upload Size (`max_upload_size_mb`) and Allowed MIME Types (`allowed_mime_types`).
* Added Granular Token Scoping: new `seo_specialist` preset and individual tool name scoping.
* Added MCP Resource Templates (`resources/templates/list` and dynamic URI resolution for `wordpress://posts/{id}`, `woocommerce://orders/{id}`, `woocommerce://products/{id}`).
* Added WooCommerce Customer Reviews Moderation Tool (`wp_mcp_woo_manage_reviews`) to list, approve, spam, trash, or reply to customer reviews.
* Added WooCommerce Product Variations Tool (`wp_mcp_woo_manage_variations`) to create, update, list, and delete variations.
* Added Dedicated Post Featured Image Tool (`wp_mcp_set_post_featured_image`) to set or remove post thumbnails.
* Added Audit Log Export (CSV / JSON) and Snapshot Storage Pruning in the Audit Log admin screen.

= 1.1.0 =
* Added OAuth 2.1 + PKCE (`S256`) + RFC 7591 Dynamic Client Registration for cloud MCP connectors.
* Added WP-CLI commands (`wp mcp status|token|kill-switch|addons|cleanup-logs`), daily Audit Retention Cleanup cron, and live Usage Analytics widget.
* Added 7 new famous plugin & theme add-ons: WP Rocket, Gravity Forms, WPML, Tutor LMS, WoodMart Theme, Astra Theme & Pro, and Jannah Theme & Taqyeem (14 add-ons total).
* Expanded WooCommerce (customers, shipping/gateways, bulk stock Dry-Run), Media (Base64 image upload, bulk alt text), Navigation (theme.json, FSE templates, widgets), System (DB inspect/cleanup, JSON/CSV export), and WordPress Multisite support.
* Added full Persian translation (`rickmcp-fa_IR.mo`) and interactive bilingual User Guide tab.

= 1.0.0 =
* Initial release: Full MCP server (Streamable HTTP + SSE), 9 modular tool suites, 7 installable/removable famous-plugin add-ons (Elementor, ACF, Contact Form 7, WPForms, Redirection, LiteSpeed Cache, Polylang), 4-tier security guardrails, Dry-Run confirmation engine, Audit Log with 1-Click Rollback, and native WordPress Admin dashboard.

== Author ==

Developed by Rick Sanchez (https://ricksanchez.ir)

* Website: https://ricksanchez.ir
* X (Twitter): https://x.com/m4tinbeigi
* Instagram: https://instagram.com/m4tinbeigi
* LinkedIn: https://linkedin.com/in/matinbeigi
