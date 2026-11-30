# Implementation Plan: WP-MCP Core & Full-Site Management

**Branch**: `001-wp-mcp-core` | **Date**: 2026-11-30 | **Spec**: [spec.md](./spec.md)

## Technical Context

- **Language / Runtime**: PHP 8.0+ (WordPress 6.2–6.7 compatible), Vanilla ES6+ JS & CSS for WP Admin, Node 18+ ESM for optional stdio bridge
- **Autoloading**: Built-in PSR-4 `spl_autoload_register` (`WpMcp\` -> `includes/`) + `composer.json`
- **Storage**: WordPress options (`wp_mcp_settings`, `wp_mcp_kill_switch`) + custom tables (`{prefix}wp_mcp_tokens`, `{prefix}wp_mcp_audit_logs`) + transients for rate limits, SSE queue, and confirmation tokens
- **Testing**: Standalone PHP CLI test harness (`tests/run-tests.php`) with comprehensive WordPress & WooCommerce API stubs (`tests/bootstrap.php`)

## Project Structure

- `wp-mcp.php`, `uninstall.php`, `composer.json`, `readme.txt`, `README.md`, `LICENSE`, `TRADEMARK.md`, `SECURITY.md`
- `includes/Plugin.php`, `includes/Activator.php`
- `includes/Security/`: `TokenManager.php`, `Authenticator.php`, `RateLimiter.php`, `ConfirmationManager.php`, `Guard.php`
- `includes/Audit/`: `AuditLogger.php`, `SnapshotManager.php`
- `includes/Mcp/`: `Registry.php`, `Server.php`, `RestController.php`
- `includes/Modules/`: `ModuleInterface.php`, `ContentModule.php`, `MediaModule.php`, `NavigationModule.php`, `WooCommerceModule.php`, `SeoModule.php`, `UsersModule.php`, `SystemModule.php`, `PluginsModule.php`, `DiscoveryModule.php`
- `includes/Admin/`: `AdminPage.php`
- `assets/css/admin.css`, `assets/js/admin.js`
- `bridge/package.json`, `bridge/bin/wp-mcp-bridge.mjs`
- `tests/bootstrap.php`, `tests/run-tests.php`
