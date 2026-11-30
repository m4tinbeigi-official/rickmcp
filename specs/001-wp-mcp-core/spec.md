# Feature Specification: WP-MCP Core & Full-Site Management Engine

**Feature Branch**: `001-wp-mcp-core`
**Created**: 2026-11-30
**Status**: Approved for Implementation
**Input**: User request to build a free, WordPress.org-compliant WordPress & WooCommerce MCP server plugin (`wp-mcp`) enabling complete AI-driven site management with defense-in-depth security.

## User Scenarios & Testing

### User Story 1 - Connect Any AI Client in Under 60 Seconds (Priority: P1)
As a WordPress site administrator, I want to generate a scoped API token from the `WP-MCP` admin dashboard and copy a ready-to-use JSON configuration for Claude Desktop, Cursor, Windsurf, or Antigravity so my AI assistant can immediately discover site tools.

**Acceptance Scenarios**:
1. **Given** an authenticated admin in `WP-MCP`, **When** they create a token with scope preset (`content_editor`, `store_manager`, or `full_admin`), **Then** the plaintext token is returned once and stored strictly as a `SHA-256` hash.
2. **Given** a valid Bearer token or WordPress Application Password, **When** an MCP client sends `initialize` and `tools/list` to `/wp-json/wp-mcp/v1/mcp`, **Then** the server returns protocol version `2025-03-26`, capabilities (`tools`, `resources`, `prompts`), and filtered tools authorized for that token and user.

---

### User Story 2 - Full-Site WordPress & Gutenberg Control (Priority: P1)
As a site owner, I want to manage posts, pages, Custom Post Types, Gutenberg blocks, media, categories/tags, comments, and navigation menus via natural language through my AI assistant.

**Acceptance Scenarios**:
1. **Given** enabled `content`, `media`, and `navigation` modules, **When** an AI calls `wp_mcp_create_post` or `wp_mcp_upload_media_from_url`, **Then** inputs are sanitized, remote URLs pass SSRF validation, and pre-mutation snapshots are saved.
2. **Given** a malicious SSRF URL targeting `http://127.0.0.1` or `http://169.254.169.254`, **When** `wp_mcp_upload_media_from_url` is called, **Then** the request is rejected before any outbound HTTP call is made.

---

### User Story 3 - Complete WooCommerce Store Automation with Dry-Run Safety (Priority: P1)
As a WooCommerce merchant, I want AI to create simple/variable products, update stock, manage orders, issue refunds, create coupons, and run bulk price updates safely with previews.

**Acceptance Scenarios**:
1. **Given** WooCommerce is active and an AI calls `wp_mcp_woo_bulk_update_prices` with `dry_run: true`, **When** matching products exist, **Then** no prices are mutated and a deterministic preview diff + short-lived `confirmation_token` is returned.
2. **Given** the user approves and the AI re-invokes `wp_mcp_woo_bulk_update_prices` with the valid `confirmation_token`, **Then** product prices update atomically and pre-mutation snapshots allow 1-click Rollback.

---

### User Story 4 - High-Privilege Administration, Kill Switch & Rollback (Priority: P2)
As a site administrator, I want opt-in control over plugins, users/roles, core settings, WP-Cron, and redacted debug logs, plus an instant Kill Switch and 1-click Rollback in the audit log.

**Acceptance Scenarios**:
1. **Given** high-privilege modules (`users`, `system`, `plugins`) are disabled by default, **When** a client attempts to list or execute them, **Then** the server denies access until explicitly enabled by an Administrator.
2. **Given** `wp_mcp_kill_switch` is enabled, **When** any MCP request arrives, **Then** the REST API returns HTTP `503` immediately regardless of token validity.
3. **Given** a recorded snapshot from a previous update, **When** an admin clicks Rollback in the audit log, **Then** the previous post/product/option state is restored accurately.

## Functional Requirements

- **FR-001**: Implement JSON-RPC 2.0 MCP server supporting `initialize`, `ping`, `notifications/initialized`, `tools/list`, `tools/call`, `resources/list`, `resources/read`, `prompts/list`, and `prompts/get`.
- **FR-002**: Expose Streamable HTTP endpoint (`/wp-json/wp-mcp/v1/mcp`) and Legacy SSE endpoints (`/sse`, `/messages`).
- **FR-003**: Enforce 4-tier risk policy (`safe`, `standard`, `bulk`, `critical`), sliding-window rate limiting, WordPress `current_user_can()`, and token scope verification.
- **FR-004**: Persist audit logs and pre-mutation snapshots in custom DB tables (`{prefix}wp_mcp_tokens`, `{prefix}wp_mcp_audit_logs`).
- **FR-005**: Expose developer hooks (`wp_mcp_register_tools`, `wp_mcp_register_resources`, `wp_mcp_register_prompts`, `wp_mcp_before_tool_execute`).
- **FR-006**: Bundle an optional local stdio Node.js bridge (`bridge/bin/wp-mcp-bridge.mjs`).

## Success Criteria

- **SC-001**: Zero `php -l` syntax errors across all plugin files.
- **SC-002**: 100% pass rate on automated unit & protocol tests covering MCP handshake, RBAC, token hashing, SSRF blocking, rate limiting, Dry-Run two-phase confirmation, WooCommerce tools, and Rollback.
- **SC-003**: Zero `eval()`, zero raw unescaped SQL, zero undisclosed external calls.
