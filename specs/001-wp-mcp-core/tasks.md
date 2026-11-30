# Tasks: WP-MCP Core & Full-Site Management

## Phase 1: Foundation & Spec Kit
- [x] T001 Initialize Git & GitHub Spec Kit (`specify init`) with constitution
- [x] T002 Create `LICENSE` (GPLv2+), `TRADEMARK.md`, `SECURITY.md`, `README.md`, `readme.txt`, `composer.json`

## Phase 2: Core MCP Server, Auth & Safety Engine
- [x] T003 Create `wp-mcp.php`, `uninstall.php`, `includes/Activator.php`, `includes/Plugin.php`
- [x] T004 Implement Security Engine (`TokenManager`, `Authenticator`, `RateLimiter`, `ConfirmationManager`, `Guard`)
- [x] T005 Implement Audit & Snapshot Engine (`AuditLogger`, `SnapshotManager`)
- [x] T006 Implement MCP Core (`Registry`, `Server`, `RestController` for Streamable HTTP + SSE)

## Phase 3: Modular Tool Suites & Famous-Plugin Add-ons
- [x] T007 Implement `ContentModule`, `MediaModule`, `NavigationModule`
- [x] T008 Implement `WooCommerceModule` and `SeoModule`
- [x] T009 Implement `UsersModule`, `SystemModule`, `PluginsModule`, `DiscoveryModule`
- [x] T010 Implement `AddonManager` & 7 installable/removable famous-plugin add-ons (`elementor`, `acf`, `contact-form-7`, `wpforms`, `redirection`, `litespeed-cache`, `polylang`)

## Phase 4: Admin UI & Local Stdio Bridge
- [x] T011 Implement `AdminPage.php`, `assets/css/admin.css`, `assets/js/admin.js` (with Plugin Add-ons tab & ZIP uploader)
- [x] T012 Implement `bridge/package.json` and `bridge/bin/wp-mcp-bridge.mjs`

## Phase 5: Verification
- [x] T013 Implement `tests/bootstrap.php` and `tests/run-tests.php`
- [x] T014 Run `php -l` lint across all PHP files and verify 100% pass on `php tests/run-tests.php`
