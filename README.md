<div align="center">

<img src="./wordpress-org-assets/banner-1544x500.png" alt="Rick MCP Banner" width="100%" />

# ⚡ Rick MCP

### The Standard, Enterprise-Grade Model Context Protocol (MCP) Server for WordPress & WooCommerce

[![WordPress Tested](https://img.shields.io/badge/WordPress-6.2%20%E2%80%93%206.7-21759B?style=for-the-badge&logo=wordpress&logoColor=white)](https://wordpress.org/)
[![PHP Version](https://img.shields.io/badge/PHP-8.0%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![WooCommerce Ready](https://img.shields.io/badge/WooCommerce-Compatible-96588A?style=for-the-badge&logo=woocommerce&logoColor=white)](https://woocommerce.com/)
[![MCP Spec](https://img.shields.io/badge/MCP-JSON--RPC%202.0%20%7C%20Streamable%20HTTP%20%2B%20SSE-10B981?style=for-the-badge)](https://modelcontextprotocol.io/)
[![Automated Tests](https://img.shields.io/badge/Tests-108%20Passed%20%E2%9C%93-brightgreen?style=for-the-badge)](./tests)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue?style=for-the-badge)](./LICENSE)
[![Security: Zero Telemetry](https://img.shields.io/badge/Privacy-100%25%20Zero%20Telemetry-EF4444?style=for-the-badge)](./SECURITY.md)

<p align="center">
  <b>Connect Claude Desktop, Cursor, Windsurf, ChatGPT, Antigravity, VS Code, or any MCP-compatible AI agent directly to your WordPress & WooCommerce site in under 60 seconds.</b><br>
  <i>Full-site administrative power, Gutenberg block awareness, 4-tier security guardrails, two-phase dry-run safety previews, and 1-click time-machine rollback.</i>
</p>

<p align="center">
  <video src="./brag-output/brag.mp4" poster="./brag-output/brag.jpg" width="100%" controls>
    <a href="./brag-output/brag.mp4">
      <img src="./brag-output/brag.jpg" alt="Watch Rick MCP Launch Video" width="100%" />
    </a>
  </video>
  <br>
  <a href="./brag-output/brag.mp4">🎬 <b>Watch 20-Second Product Launch Video &amp; Animation (with Audio)</b></a>
</p>

[Quickstart](#-60-second-quickstart) • [What's New in v1.2.0](#-whats-new-in-v120) • [Architecture](#%EF%B8%8F-architecture) • [Client Setup](#-connect-your-favorite-ai-client) • [Capabilities](#-modular-capabilities-catalog) • [Add-ons](#-14-installable-famous-plugin--theme-add-ons) • [Security](#%EF%B8%8F-enterprise-4-tier-security-matrix) • [WP-CLI](#-wp-cli-command-reference)

</div>

---

## 📑 Table of Contents

- [✨ Why Rick MCP?](#-why-rick-mcp)
- [🔥 What's New in v1.2.0](#-whats-new-in-v120)
- [🏗️ Architecture](#%EF%B8%8F-architecture)
- [🚀 60-Second Quickstart](#-60-second-quickstart)
- [🔌 Connect Your Favorite AI Client](#-connect-your-favorite-ai-client)
  - [Option 1: Streamable HTTP (Cursor, Windsurf, Antigravity)](#option-1-direct-streamable-http-cursor-windsurf-antigravity)
  - [Option 2: Claude Desktop via Stdio Bridge](#option-2-claude-desktop-via-stdio-bridge)
  - [Option 3: ChatGPT Custom Connectors (OAuth 2.1 + PKCE)](#option-3-chatgpt-custom-connectors-oauth-21--pkce)
  - [Option 4: VS Code (Cline / Roo Code)](#option-4-vs-code-cline--roo-code)
  - [Option 5: WordPress Application Passwords (HTTP Basic Auth)](#option-5-wordpress-application-passwords-http-basic-auth)
- [🧰 Modular Capabilities Catalog](#-modular-capabilities-catalog)
- [🧩 14 Installable Famous-Plugin & Theme Add-ons](#-14-installable-famous-plugin--theme-add-ons)
- [🛡️ Enterprise 4-Tier Security Matrix](#%EF%B8%8F-enterprise-4-tier-security-matrix)
- [⏪ 1-Click Rollback & Mutation Snapshots](#-1-click-rollback--mutation-snapshots)
- [💻 WP-CLI Command Reference](#-wp-cli-command-reference)
- [👨‍💻 Developer Extensibility (Hooks & Filters)](#-developer-extensibility-hooks--filters)
- [🧪 Testing & Verification](#-testing--verification)
- [⚖️ License & Trademark Protection](#%EF%B8%8F-license--trademark-protection)
- [👨‍💻 About the Author](#-about-the-author)

---

## ✨ Why Rick MCP?

Traditional AI connectors rely on fragile webhooks, brittle REST wrappers, or third-party cloud services that intercept your business data and charge recurring subscription fees. **Rick MCP** turns WordPress itself into a native, high-performance, self-hosted **Model Context Protocol (MCP)** server:

* **🔌 Universal AI Interoperability:** Works with **Claude Desktop**, **Cursor IDE**, **Windsurf**, **Google Antigravity**, **ChatGPT**, and any custom agent supporting the official JSON-RPC 2.0 MCP standard.
* **🧠 Complete MCP Trio:** Implements **Tools** (with official `readOnlyHint`, `destructiveHint`, and `idempotentHint` annotations), **Dynamic Resource Templates** (`wordpress://...`, `woocommerce://...`), and built-in **Prompts**.
* **🛍️ Deep WooCommerce Management:** Complete automation for simple & variable products, attributes, variations, stock synchronization, reviews moderation, bulk pricing with preview diffs, orders, customer details, refunds, and coupons.
* **🧱 Gutenberg Block Engine:** Inspect, generate, and edit posts using semantic block structures (`parse_blocks` / `serialize_blocks`) or raw HTML seamlessly.
* **🛡️ Zero-Trust Enterprise Guardrails:** SHA-256 cryptographically hashed scoped tokens, Global IP Allowlists, strict WordPress RBAC enforcement, Two-Phase Dry-Run confirmation gates, SSRF defenses, and an **Emergency Kill Switch**.
* **⏪ Time-Machine Audit Trail:** Automatically captures pre-mutation snapshots before any update or deletion so administrators can **Roll Back AI mutations in 1 click**.
* **🪶 Zero Dependencies & Zero Bloat:** Built purely in clean PSR-4 PHP 8.0+ with **zero external Composer packages required on production hosts**.
* **🔒 100% Zero Telemetry:** No external calls, no analytics, no phone-home pings. All requests execute strictly between your AI client and your private WordPress database.

---

## 🔥 What's New in v1.2.0

Rick MCP v1.2.0 delivers production-grade security controls, expanded WooCommerce capabilities, and official MCP Resource Templates:

* **📝 Enforce Draft-Only Policy (`enforce_draft_only`):** Prevent AI agents from publishing posts, pages, or products directly to the live site. When enabled, all created content is automatically constrained to `draft` status for administrative review.
* **🌐 Global IP Allowlist & CORS Headers:** Lock down incoming MCP traffic to specific trusted IP addresses or CIDR blocks, and configure custom `Access-Control-Allow-Origin` headers for browser-based AI workspaces.
* **🚨 Real-Time Security Alerts (Email & Webhook):** Receive immediate notifications via administrator email or Slack / Discord / Telegram webhook whenever a Tier 3/4 destructive action occurs, rate limits spike, or unauthorized access is denied.
* **⏱️ Configurable Confirmation TTL & Audit Retention:** Adjust the exact time window (in minutes) for two-phase dry-run confirmation tokens and control audit log retention days directly from the Admin UI.
* **🎯 Granular Token Scoping & SEO Specialist Preset:** Restrict tokens to individual tools (e.g. only `wp_mcp_woo_list_orders`), with a new built-in `seo_specialist` preset for focused content marketing agents.
* **⚡ MCP Dynamic Resource Templates:** Fully implements the official MCP Resource Template specification (`resources/templates/list`) with dynamic URI matching for:
  * `wordpress://posts/{id}`: Inspect full post content, Gutenberg block tree, and metadata.
  * `woocommerce://orders/{id}`: Inspect line items, billing/shipping addresses, and financial totals.
  * `woocommerce://products/{id}`: Inspect product pricing, stock status, and variations.
* **🛍️ WooCommerce Customer Reviews & Variations Tools:**
  * `wp_mcp_woo_manage_reviews`: List, approve, hold, spam, trash, or reply to customer product reviews.
  * `wp_mcp_woo_manage_variations`: List, create, update prices/stock, and delete product variations.
* **🖼️ Dedicated Post Featured Image Tool (`wp_mcp_set_post_featured_image`):** Assign or remove thumbnails with snapshot rollback safety.
* **💾 Audit Log Export & Snapshot Database Pruning:** Export complete audit histories to CSV or JSON, and prune heavy database snapshot payloads while retaining event records.
* **🐞 Navigation & Routing Fixes:** Resolved admin menu slug routing and asset enqueue checks on `admin.php?page=rickmcp`.

---

## 🏗️ Architecture

```text
┌─────────────────────────────────────────────────────────────────────────┐
│           AI Clients: Claude Desktop, Cursor, Windsurf, Antigravity     │
└────────────────────────────────────┬────────────────────────────────────┘
                                     │ JSON-RPC 2.0 (MCP Protocol)
            ┌────────────────────────┴────────────────────────┐
            ▼                                                 ▼
   Streamable HTTP / SSE                            Local Stdio Bridge
   /wp-json/wp-mcp/v1/mcp                           npx @m4tinbeigi/wp-mcp-bridge
            │                                                 │
            └────────────────────────┬────────────────────────┘
                                     ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                           Rick MCP Core Engine                          │
│                                                                         │
│  [1] Emergency Kill Switch & Sliding-Window Rate Limiter                │
│  [2] Global IP Allowlist & Custom CORS Policy Enforcement               │
│  [3] SHA-256 Scoped Bearer Token & Application Password Authenticator   │
│  [4] Strict WordPress RBAC (current_user_can) & 4-Tier Risk Matrix      │
│  [5] Two-Phase Dry-Run Engine & Confirmation Token Validator            │
│  [6] Draft-Only Policy Gate & Media Upload MIME/Size Guardrails         │
│  [7] Pre-Mutation Snapshot Engine (Full Object Serialization)           │
│  [8] Structured Audit Logger with Real-time Email & Webhook Alerts      │
│  [9] Modular Registry: Core + WooCommerce + SEO + 14 Famous Add-ons     │
└────────────────────────────────────┬────────────────────────────────────┘
                                     │
                                     ▼
┌─────────────────────────────────────────────────────────────────────────┐
│     WordPress Core APIs, Gutenberg Block Registry & WooCommerce Engine  │
└─────────────────────────────────────────────────────────────────────────┘
```

---

## 🚀 60-Second Quickstart

### Step 1: Install & Activate Rick MCP
1. Download or clone this repository into your plugins folder:
   ```bash
   git clone https://github.com/m4tinbeigi-official/rickmcp.git wp-content/plugins/rickmcp
   ```
2. Activate **Rick MCP** from **WordPress Admin → Plugins**.
3. Navigate to **Rick MCP** in your admin sidebar.

### Step 2: Generate a Scoped Token
1. Open the **Quick Connect** tab in the Rick MCP dashboard.
2. Choose a **Permission Preset** (`Store & Content Manager`, `Content & SEO Editor`, `SEO Specialist`, `Read Only`, or `Full Site Admin`).
3. Click **Generate Token** and copy your `wpmcp_live_...` secret token immediately.

---

## 🔌 Connect Your Favorite AI Client (1-Click & Fast Setup)

Rick MCP features a dedicated **AI Client Connection Hub** directly inside **WordPress Admin → Rick MCP → Quick Connect** with 1-click config file downloads, 1-line terminal commands, and live connection verification for the leading AI platforms:

### 🟣 Claude (Anthropic Claude Desktop & Claude Code CLI)
* **1-Click Download:** Download `claude_desktop_config.json` directly from the dashboard and place it in:
  * **macOS:** `~/Library/Application Support/Claude/claude_desktop_config.json`
  * **Windows:** `%APPDATA%\Claude\claude_desktop_config.json`
* **JSON Config:**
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
* **Claude Code CLI (1-Line Terminal Setup):**
  ```bash
  claude mcp add my-wordpress-site npx -y @m4tinbeigi/wp-mcp-bridge --url "https://example.com/wp-json/wp-mcp/v1/mcp" --token "wpmcp_live_YOUR_GENERATED_TOKEN"
  ```

---

### 🔵 Codex (Cursor IDE, VS Code Codex & Codex CLI)
* **1-Click Download:** Download `mcp.json` from the dashboard and save it inside your project's `.cursor/mcp.json` folder.
* **Cursor Settings:** Or open **Cursor Settings → Features → MCP → Add New MCP Server**.
* **JSON Config (Streamable HTTP):**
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
* **Codex CLI / Agent (1-Line Terminal Setup):**
  ```bash
  codex mcp add my-wordpress-site --url "https://example.com/wp-json/wp-mcp/v1/mcp" --header "Authorization: Bearer wpmcp_live_YOUR_GENERATED_TOKEN"
  ```

---

### 🌌 Antigravity (Google DeepMind Agent & AGY CLI)
* **1-Click Download:** Download `antigravity-mcp.json` and place it in `~/.gemini/antigravity/mcp/my-wordpress-site.json` or configure in Antigravity agent settings.
* **JSON Config (Streamable HTTP):**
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
* **Antigravity CLI (1-Line Terminal Setup):**
  ```bash
  agy mcp add my-wordpress-site --url "https://example.com/wp-json/wp-mcp/v1/mcp" --header "Authorization: Bearer wpmcp_live_YOUR_GENERATED_TOKEN"
  ```
* **1-Line Shell Auto-Installer:**
  ```bash
  mkdir -p ~/.gemini/antigravity/mcp && cat << 'EOF' > ~/.gemini/antigravity/mcp/my-wordpress-site.json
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
  EOF
  ```

---

### 🟢 ChatGPT Custom Connectors (OAuth 2.1 + PKCE)

Rick MCP includes a built-in RFC 8414 & RFC 7591 OAuth 2.1 Authorization Server:

* **Authorization Server Metadata:** `https://example.com/.well-known/oauth-authorization-server`
* **Dynamic Client Registration:** `https://example.com/wp-json/wp-mcp/v1/oauth/register`
* **Authorization / Consent:** `https://example.com/wp-json/wp-mcp/v1/oauth/authorize`
* **Token Minting:** `https://example.com/wp-json/wp-mcp/v1/oauth/token`

### Option 4: VS Code (Cline / Roo Code)

In VS Code MCP settings, add:

```json
{
  "mcpServers": {
    "wordpress-rick-mcp": {
      "url": "https://example.com/wp-json/wp-mcp/v1/mcp",
      "headers": {
        "Authorization": "Bearer wpmcp_live_YOUR_GENERATED_TOKEN"
      }
    }
  }
}
```

### Option 5: WordPress Application Passwords (HTTP Basic Auth)

Rick MCP seamlessly supports native WordPress Application Passwords:

```json
{
  "mcpServers": {
    "my-wordpress-site": {
      "url": "https://example.com/wp-json/wp-mcp/v1/mcp",
      "headers": {
        "Authorization": "Basic YWRtaW46eHh4eCB4eHh4IHh4eHggeHh4eA=="
      }
    }
  }
}
```

---

## 🧰 Modular Capabilities Catalog

Every module can be independently enabled or disabled in **Rick MCP → Modules & Risk Matrix**:

| Module | Key AI Tools & Capabilities | Default Status |
|---|---|---|
| **Content & Gutenberg** | `wp_mcp_list_posts`, `wp_mcp_get_post`, `wp_mcp_create_post`, `wp_mcp_update_post`, `wp_mcp_delete_post`, `wp_mcp_bulk_update_posts`, `wp_mcp_manage_taxonomies`, `wp_mcp_moderate_comments`, `wp_mcp_list_revisions`, `wp_mcp_set_post_featured_image` | ✅ Enabled |
| **Media Library** | `wp_mcp_list_media`, `wp_mcp_upload_media_from_url` (SSRF-guarded), `wp_mcp_update_media_meta`, `wp_mcp_upload_media_base64`, `wp_mcp_bulk_audit_alt_text` | ✅ Enabled |
| **Navigation & Theme** | `wp_mcp_list_menus`, `wp_mcp_save_menu`, `wp_mcp_get_theme_overview`, `wp_mcp_get_theme_json`, `wp_mcp_manage_fse_templates`, `wp_mcp_list_widgets` | ✅ Enabled |
| **WooCommerce Suite** | `wp_mcp_woo_list_products`, `wp_mcp_woo_get_product`, `wp_mcp_woo_create_product`, `wp_mcp_woo_update_product`, `wp_mcp_woo_bulk_update_prices` (Dry-Run), `wp_mcp_woo_list_orders`, `wp_mcp_woo_update_order`, `wp_mcp_woo_refund_order`, `wp_mcp_woo_create_coupon`, `wp_mcp_woo_store_analytics`, `wp_mcp_woo_list_customers`, `wp_mcp_woo_shipping_and_gateways`, `wp_mcp_woo_bulk_update_stock`, `wp_mcp_woo_manage_reviews`, `wp_mcp_woo_manage_variations` | ✅ Enabled *(auto-detected)* |
| **SEO & Custom Fields** | `wp_mcp_get_seo_meta`, `wp_mcp_update_seo_meta` (Supports Yoast SEO, Rank Math, All in One SEO, and ACF fields) | ✅ Enabled |
| **Universal Discovery** | `wp_mcp_site_overview`, `wp_mcp_list_post_types_and_taxonomies`, `wp_mcp_list_gutenberg_blocks`, `wp_mcp_discover_rest_routes`, `wp_mcp_call_rest_route`, `wp_mcp_export_client_config` | ✅ Enabled |
| **Abilities API Bridge** | `wp_mcp_discover_abilities`, `wp_mcp_get_ability_info`, `wp_mcp_execute_ability` (Direct bi-directional bridge to canonical WordPress Abilities API & `mcp-adapter`) | ✅ Enabled |
| **Plugin Add-ons Engine** | Dynamic discovery and execution for 31 famous plugin & theme adapters | ✅ Enabled |
| **Multisite Network** | `wp_mcp_network_list_sites`, `wp_mcp_network_site_summary` via safe `switch_to_blog` | 🔒 Opt-In |
| **Users & Roles** | `wp_mcp_list_users`, `wp_mcp_update_user_role` (Strict privilege-escalation prevention) | 🔒 Opt-In |
| **System & Diagnostics** | `wp_mcp_get_settings`, `wp_mcp_update_setting`, `wp_mcp_manage_cron`, `wp_mcp_get_site_health`, `wp_mcp_read_debug_log`, `wp_mcp_db_inspect`, `wp_mcp_db_cleanup`, `wp_mcp_export_data` | 🔒 Opt-In |
| **Plugins & Extensions** | `wp_mcp_list_plugins`, `wp_mcp_toggle_plugin` (Guarded against self-lockout), `wp_mcp_install_wporg_plugin` | 🔒 Opt-In |

---

## 🧩 31 Installable Famous-Plugin & Theme Add-ons

Rick MCP ships with **31 modular, independent adapters** pre-bundled in the `addons/` directory. Each add-on can be activated, deactivated, deleted, reinstalled, or extended:

| Add-on Slug | Target WordPress Plugin / Theme | Capabilities Unlocked for AI Agents |
|---|---|---|
| `elementor` | **Elementor Website Builder** | Inspect `_elementor_data` widget trees, update headings/text with snapshot rollback, list templates, and regenerate CSS cache |
| `acf` | **Advanced Custom Fields** | Inspect ACF field groups, read schema definitions, and update structured post and options fields |
| `meta-box` | **Meta Box Custom Fields** | Read and update Meta Box field values on posts and settings with rollback snapshot |
| `jet-engine` | **JetEngine Dynamic Content** | Inspect Crocoblock JetEngine post types, taxonomies, and manage post meta fields |
| `pods` | **Pods Framework** | List Pods content types and save/retrieve custom field values |
| `bricks-builder` | **Bricks Builder** | Inspect and update Bricks builder JSON element trees (`_bricks_page_content_2`) and templates |
| `divi` | **Divi Builder & Theme** | Inspect Divi builder status, raw layouts, and Divi Library layout templates |
| `spectra` | **Spectra Gutenberg Blocks** | Inspect Brainstorm Force Spectra block settings and regenerate asset cache |
| `contact-form-7` | **Contact Form 7** | List forms, inspect form tags and mail templates, create and update forms |
| `wpforms` | **WPForms** | List forms, decode form JSON schemas, and create or update forms |
| `gravity-forms` | **Gravity Forms** | List forms, read field schemas, and fetch recent entry submissions via `GFAPI` |
| `fluent-forms` | **Fluent Forms** | List forms, inspect form schemas, and fetch submission entry logs |
| `formidable-forms` | **Formidable Forms** | List forms, read schemas, and retrieve entry responses |
| `easy-digital-downloads` | **Easy Digital Downloads (EDD)** | Inspect digital downloads, store payments/orders, and manage discount codes |
| `woocommerce-subscriptions`| **WooCommerce Subscriptions** | Manage recurring subscriptions, next renewal dates, and status changes with rollback |
| `learndash` | **LearnDash LMS** | Inspect courses (`sfwd-courses`), lessons, topics, quizzes, and learner curriculum |
| `tutor-lms` | **Tutor LMS** | List courses, inspect curriculum topics, and monitor student enrollments |
| `memberpress` | **MemberPress Membership** | List membership plans (`memberpressproduct`) and content protection access rules |
| `redirection` | **Redirection** | List 301/302/307 redirects, add new rules, and safely delete redirect entries |
| `litespeed-cache` | **LiteSpeed Cache** | Purge all cache, purge specific post IDs, and inspect cache purge status |
| `wp-rocket` | **WP Rocket** | Clear domain and post cache, trigger sitemap preloading, inspect optimization status |
| `polylang` | **Polylang Multilingual** | List site languages, inspect translations, and link multilingual post translations |
| `wpml` | **WPML Multilingual** | Inspect active languages and translate posts across TRID translation groups |
| `updraftplus` | **UpdraftPlus Backup** | Trigger on-demand instant database/file backups before risky operations and list backups |
| `wordfence` | **Wordfence Security** | Inspect WAF firewall status, version, and list blocked IP addresses |
| `woodmart-theme` | **WoodMart Theme & Shop** | Manage theme options, HTML Blocks (`cms_block`), Theme Builder layouts, Header Builder, and purge theme cache with rollback |
| `astra-theme` | **Astra Theme & Pro** | Manage Customizer options (`astra-settings`), 9-color global palettes, Custom Layouts & Hooks (`astra-advanced-hook`), page layout meta, and asset cache refresh |
| `flatsome-theme` | **Flatsome Theme & UX Builder** | Read and update Flatsome theme mods, UX Blocks (`blocks` post type), and product layouts |
| `generatepress-theme` | **GeneratePress & GP Premium** | Manage theme settings (`generate_settings`), GP Elements hooks and block elements |
| `kadence-theme` | **Kadence Theme** | Manage theme options, global color palettes, and typography presets |
| `jannah-theme` | **Jannah Theme & Taqyeem** | Manage news/magazine options (`tie_options`), post layout & video/audio embeds, Taqyeem review & rating boxes, built-in advertising spaces, and transient cache purge |

---

## 🛡️ Enterprise 4-Tier Security Matrix

Rick MCP is engineered from the ground up for zero-trust environments:

```text
 ┌────────────────────────────────────────────────────────┐
 │                   4-Tier Risk Matrix                   │
 ├────────┬─────────────────┬─────────────────────────────┤
 │ Tier 1 │ Safe (Read)     │ Immediate execution         │
 │ Tier 2 │ Standard Write  │ Capability + Snapshot       │
 │ Tier 3 │ Bulk/Structural │ Two-Phase Dry-Run Required  │
 │ Tier 4 │ Critical Admin  │ Disabled by Default (Opt-In)│
 └────────┴─────────────────┴─────────────────────────────┘
```

| Risk Tier | Typical Operations | Enforcement Policy |
|---|---|---|
| **Tier 1 — Safe** | Listing posts, reading products, analytics, site overview | Executed immediately. Labeled with `readOnlyHint: true`. |
| **Tier 2 — Standard Write** | Creating a post, updating a single product price, setting featured media | Checked against user capabilities (`edit_posts`, `manage_woocommerce`). Automatic **Pre-Mutation Snapshot** captured. |
| **Tier 3 — Bulk / Structural** | Bulk price updates, bulk stock sync, menu restructuring, refunds | **Enforces Two-Phase Dry-Run**. The tool returns a preview diff and a short-lived `confirmation_token`. Mutation only occurs after explicit user re-submission. |
| **Tier 4 — Critical Admin** | User role escalation, plugin toggle, DB cleanup, system options | **Disabled by default**. Requires explicit administrator opt-in in settings, strict capabilities (`manage_options`), and confirmation tokens. |

### Defense-in-Depth Features:
* **SSRF Guard:** Rejects private IP ranges (`127.0.0.1`, `10.0.0.0/8`, `192.168.0.0/16`), AWS metadata endpoints (`169.254.169.254`), and dangerous protocols (`file://`, `gopher://`).
* **Secret Redaction:** Passwords, API tokens, authorization headers, and credit card numbers are automatically sanitized before writing to audit logs.
* **Self-Lockout Prevention:** Rick MCP prevents AI agents from deactivating Rick MCP itself or revoking the active token during execution.
* **Emergency Kill Switch:** A single toggle in the WordPress admin bar or via WP-CLI immediately suspends all incoming AI connections with HTTP 503.

---

## ⏪ 1-Click Rollback & Mutation Snapshots

Before any database write occurs, Rick MCP captures a full JSON snapshot of the target object (post, product, meta, menu, option, or Elementor widget tree).

1. Open **Rick MCP → Audit Log & Rollback** in your WordPress admin.
2. Review the chronological timeline of all AI actions, tool names, parameters, and risk tiers.
3. Click **Rollback** on any mutated entry to restore the exact previous state in milliseconds.
4. Export the complete audit log to **CSV** or **JSON** for compliance and security auditing.
5. Click **Prune Snapshots** to free up database space without deleting audit event records.

---

## 💻 WP-CLI Command Reference

Manage Rick MCP directly over SSH or in automated CI/CD deployment pipelines:

```bash
# Check server health, active connections, and module status
wp mcp status

# Mint a new scoped token for an AI client
wp mcp token create --user=1 --label="Production Claude" --preset=store_manager --ttl=90

# List all issued tokens and expiration dates
wp mcp token list

# Immediately revoke a compromised token
wp mcp token revoke 3

# Activate the Emergency Kill Switch (halts all MCP traffic)
wp mcp kill-switch on

# Resume normal AI operations
wp mcp kill-switch off

# List status of all 12 famous-plugin add-ons
wp mcp addons list

# Activate or deactivate an add-on
wp mcp addons activate elementor
wp mcp addons deactivate tutor-lms

# Prune audit log entries older than 30 days
wp mcp cleanup-logs --days=30
```

---

## 👨‍💻 Developer Extensibility (Hooks & Filters)

Extend Rick MCP from custom plugins or themes with just a few lines of code:

### Register a Custom MCP Tool
```php
add_action( 'wp_mcp_register_tools', function ( \WpMcp\Mcp\Registry $registry ) {
    $registry->register_tool(
        'my_plugin_get_bookings',
        [
            'module'      => 'discovery',
            'title'       => 'Get Recent Bookings',
            'description' => 'Retrieve upcoming calendar bookings from My Custom Plugin.',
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

### Register a Dynamic MCP Resource Template
```php
add_action( 'wp_mcp_register_resources', function ( \WpMcp\Mcp\Registry $registry ) {
    $registry->register_resource_template(
        'myplugin://bookings/{id}',
        [
            'module'      => 'discovery',
            'name'        => 'Custom Booking by ID',
            'description' => 'Retrieve detailed information for a specific booking ID.',
            'mimeType'    => 'application/json',
            'capability'  => 'manage_options',
            'callback'    => function ( array $params ) {
                $booking_id = absint( $params['id'] ?? 0 );
                return [ 'booking_id' => $booking_id, 'status' => 'confirmed' ];
            },
        ]
    );
} );
```

---

## 🧪 Testing & Verification

Rick MCP includes a comprehensive, standalone test suite that runs without requiring a live database:

```bash
# Lint all PHP files
composer lint

# Run the automated unit & MCP protocol test suite (108 tests)
composer test
```

```text
Running WP-MCP Automated Test Suite...

1. Activation & Default Settings (5 passed)
2. Scoped Token Management & Authenticator (6 passed)
3. MCP Protocol Handshake, Resources, Prompts & Scope Filtering (8 passed)
4. Content Creation, Gutenberg Blocks, Snapshot & 1-Click Rollback (6 passed)
5. WooCommerce Variable Products & Two-Phase Dry-Run Guard (6 passed)
6. Security Hardening (SSRF, Allowlist, Kill Switch, Rate Limit) (12 passed)
7. Modular Famous-Plugin Add-ons Lifecycle & Execution (15 passed)
8. Author Metadata, Links & Plugin Row Meta (6 passed)
9. OAuth 2.1 + PKCE, Extended Modules, i18n & 12 Add-ons (28 passed)
10. v1.2.0 Enhancements: Settings, Scoping, Templates, Draft-Only, Reviews, Variations & Audit Export (16 passed)

========================================
Results: 108 passed, 0 failed.
```

---

## ⚖️ License & Trademark Protection

* **Source Code License:** The PHP code of Rick MCP is licensed under the **GNU General Public License v2.0 or later (GPL-2.0-or-later)** ([LICENSE](./LICENSE)), in full compliance with the WordPress.org Plugin Directory guidelines.
* **Trademark & Attribution Notice:** The **Rick MCP** name, brand identity, logos, and original artwork are **NOT** licensed under GPL and remain protected under [TRADEMARK.md](./TRADEMARK.md). Any derivative distribution or fork **must** preserve original copyright notices and must be clearly rebranded without using the `Rick MCP` trademark.

---

## 👨‍💻 About the Author

Created and actively maintained by **[Rick Sanchez](https://ricksanchez.ir)**:

* 🌐 **Website:** [https://ricksanchez.ir](https://ricksanchez.ir)
* 𝕏 **X (Twitter):** [@m4tinbeigi](https://x.com/m4tinbeigi)
* 📸 **Instagram:** [@m4tinbeigi](https://instagram.com/m4tinbeigi)
* 💼 **LinkedIn:** [linkedin.com/in/matinbeigi](https://linkedin.com/in/matinbeigi)

---

<div align="center">
  <b>Rick MCP</b> — Built with precision for the open WordPress, WooCommerce & AI ecosystem by <a href="https://ricksanchez.ir">Rick Sanchez</a>.
</div>
