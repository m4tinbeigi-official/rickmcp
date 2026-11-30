# Security Policy

## Defense-in-Depth Architecture

`wp-mcp` is engineered so AI agents can manage WordPress and WooCommerce cleanly **without exposing arbitrary code execution or bypassing WordPress permissions**:

1. **No Arbitrary Code Execution:** `wp-mcp` never uses `eval()`, `exec()`, `shell_exec()`, or unvalidated SQL interpolation. All operations invoke typed WordPress Core and WooCommerce APIs.
2. **Dual Authentication & Hashed Scoped Tokens:**
   - Supports WordPress native **Application Passwords** (`5.6+`).
   - Supports **Scoped Bearer Tokens** stored strictly as cryptographic `SHA-256` hashes with configurable scope profiles, IP allowlists, and expiration timestamps.
3. **WordPress Capability Enforcement:** Every single MCP tool call verifies both the token's allowed scopes **and** the mapped WordPress user's `current_user_can()` permissions.
4. **4-Tier Risk Policy & Opt-In Critical Modules:**
   - High-privilege modules (`Plugins/Themes`, `Users & Roles`, `System Settings/Options`) are **disabled by default** and require explicit Administrator opt-in.
5. **Two-Phase Dry-Run Confirmation:** Bulk or destructive tools require a preview step (`dry_run: true`) that issues a short-lived `confirmation_token` bound to the exact user and payload hash before execution.
6. **Pre-Mutation Snapshots & 1-Click Rollback:** Mutating tools capture previous state into `wp_mcp_audit_logs` before writing, enabling instant rollback from the WordPress admin dashboard.
7. **SSRF, XSS & Log Redaction Guards:**
   - Remote media sideloading validates public URLs via `wp_http_validate_url()` and blocks private/loopback/metadata IP ranges.
   - `debug.log` inspection automatically masks passwords, API tokens, secret keys, and database credentials before returning lines to AI clients.
8. **Emergency Kill Switch:** Instant one-click lockout option (`wp_mcp_kill_switch`) halts all MCP endpoints immediately with HTTP `503`.

## Reporting a Vulnerability

Please do **not** open public GitHub issues for suspected security vulnerabilities. Report vulnerabilities privately via email (`security@wp-mcp.local` / project maintainer security contact) with steps to reproduce and affected versions.
