# wp-mcp Engineering Constitution

## Core Principles

### I. WordPress.org Plugin Compliance & Open-Source Integrity
Every file distributed inside the `wp-mcp` plugin MUST adhere to WordPress.org Plugin Directory Guidelines and GNU GPLv2+ licensing. Source files MUST remain readable and un-obfuscated, avoid arbitrary code execution (`eval`, `assert`, raw shell exec), make zero undisclosed external network calls (zero telemetry), and strictly enforce WordPress capability checks, nonces, input sanitization, output escaping, and prepared SQL statements (`$wpdb->prepare`).

### II. MCP Protocol Fidelity
`wp-mcp` implements JSON-RPC 2.0 over Streamable HTTP (`/wp-json/wp-mcp/v1/mcp`) and Legacy HTTP+SSE (`/sse`, `/messages`), plus an optional zero-dependency local stdio bridge. All tools MUST expose strict JSON Schemas and standard MCP Tool Annotations (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`), alongside first-class `resources/*` and `prompts/*` support.

### III. Security-First Defense in Depth
Full-site control MUST never bypass WordPress authorization. Every action passes through five layers: (1) Kill Switch check, (2) Scoped SHA-256 Bearer Token or Application Password authentication + Sliding-Window Rate Limiter, (3) WordPress `current_user_can()` + Token Scope verification, (4) Risk-Tier Gate (Opt-In critical modules & Two-Phase Dry-Run Confirmation Tokens for bulk/destructive actions), and (5) SSRF/Path-Traversal/Allowlist validation.

### IV. Pre-Mutation Snapshots & Reversible Automation
Every state-mutating tool operating on posts, products, menus, options, or SEO metadata MUST record a structured audit entry and capture pre-mutation state snapshots when supported, enabling 1-click Rollback from the WordPress admin dashboard.

### V. Modularity, Zero-Bloat & Extensibility
`wp-mcp` runs cleanly on PHP 8.0+ without requiring end-users to run Composer or Node build steps in production. Core logic uses clean PSR-4 namespaces (`WpMcp\`) with a built-in SPL autoloader fallback, independent pluggable modules (`ModuleInterface`), and developer hooks (`wp_mcp_register_tool`, `wp_mcp_register_resource`, `wp_mcp_register_prompt`).

### VI. Automated Verification (NON-NEGOTIABLE)
Every protocol handler, security guard, dry-run flow, snapshot rollback, and module tool MUST have deterministic automated tests executable via PHP CLI (`tests/run-tests.php`) with syntax linting (`php -l`) across all PHP files.

## Governance

- Constitution rules supersede convenience shortcuts; security guards MUST never be weakened for ease of implementation.
- Brand name, logo, and trademarks (`wp-mcp`) remain protected under `TRADEMARK.md`, separate from the GPLv2+ code license.

**Version**: 1.0.0 | **Ratified**: 2026-11-30 | **Last Amended**: 2026-11-30
