(function () {
	'use strict';

	const cfg = window.wpMcpAdminConfig || {};
	const root = document.getElementById('wp-mcp-admin-root');
	if (!root) return;

	const tr = (key, fallback) => (cfg.i18n && cfg.i18n[key]) ? cfg.i18n[key] : fallback;

	const author = cfg.author || {
		name: 'Rick Sanchez',
		url: 'https://ricksanchez.ir',
		x: 'https://x.com/m4tinbeigi',
		instagram: 'https://instagram.com/m4tinbeigi',
		linkedin: 'https://linkedin.com/in/matinbeigi',
	};

	const state = {
		activeTab: 'connect',
		guideLang: cfg.isRtl ? 'fa' : 'en',
		data: null,
		newToken: null,
		probeResult: null,
		playgroundResult: null,
		notice: null,
		noticeType: 'success',
	};

	const MODULE_INFO = {
		content: { label: 'Content & Gutenberg', desc: 'Posts, Pages, CPTs, Gutenberg blocks, Taxonomies, Revisions, Comments', tier: 'standard' },
		media: { label: 'Media Library', desc: 'List assets, SSRF-safe URL sideloading, Alt Text & SEO updates', tier: 'standard' },
		navigation: { label: 'Navigation & Theme', desc: 'Classic wp_nav_menu builder, theme locations, sidebars & FSE overview', tier: 'standard' },
		woocommerce: { label: 'WooCommerce Suite', desc: 'Simple/Variable products, bulk price Dry-Run, orders, refunds, coupons, analytics', tier: 'bulk' },
		seo: { label: 'SEO & Custom Fields', desc: 'Yoast SEO, Rank Math, ACF & custom post meta', tier: 'standard' },
		discovery: { label: 'Universal Discovery', desc: 'CPTs, Taxonomies, Gutenberg Block Registry, REST route schemas', tier: 'safe' },
		addons: { label: 'Plugin Add-ons Engine', desc: 'Installable/Removable adapters for Elementor, ACF, CF7, WPForms, Redirection, LiteSpeed, Polylang, WP Rocket, Gravity Forms, WPML, Tutor LMS & WoodMart', tier: 'standard' },
		multisite: { label: 'Multisite Network (Opt-In)', desc: 'List network sites and inspect sub-site summaries via switch_to_blog', tier: 'critical' },
		users: { label: 'Users & Roles (Opt-In)', desc: 'User listing and guarded role updates (Admin escalation blocked)', tier: 'critical' },
		system: { label: 'System & Diagnostics (Opt-In)', desc: 'Allowlisted options, WP-Cron, Site Health & redacted debug.log', tier: 'critical' },
		plugins: { label: 'Plugins Lifecycle (Opt-In)', desc: 'List plugins, activate/deactivate safely, install WordPress.org slugs', tier: 'critical' },
	};

	async function api(path, method = 'GET', body = null) {
		const opts = {
			method,
			headers: {
				'X-WP-Nonce': cfg.nonce,
				'Content-Type': 'application/json',
			},
			credentials: 'same-origin',
		};
		if (body !== null) {
			opts.body = JSON.stringify(body);
		}
		const res = await fetch(`${cfg.restUrl}${path}`, opts);
		const json = await res.json().catch(() => ({}));
		if (!res.ok) {
			throw new Error(json.error || json.message || `HTTP ${res.status}`);
		}
		return json;
	}

	function esc(str) {
		return String(str ?? '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function slugify(txt) {
		return String(txt).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'wordpress';
	}

	async function loadState() {
		state.data = await api('/admin/state');
		render();
	}

	function clientConfigSnippet(tokenValue) {
		const tok = tokenValue || 'wpmcp_live_YOUR_GENERATED_TOKEN';
		return JSON.stringify(
			{
				mcpServers: {
					[slugify(cfg.siteName || 'wordpress')]: {
						url: cfg.mcpUrl,
						headers: {
							Authorization: `Bearer ${tok}`,
						},
					},
				},
			},
			null,
			2
		);
	}

	function stdioBridgeSnippet(tokenValue) {
		const tok = tokenValue || 'wpmcp_live_YOUR_GENERATED_TOKEN';
		return JSON.stringify(
			{
				mcpServers: {
					[slugify(cfg.siteName || 'wordpress')]: {
						command: 'npx',
						args: ['-y', '@m4tinbeigi/wp-mcp-bridge', '--url', cfg.mcpUrl, '--token', tok],
					},
				},
			},
			null,
			2
		);
	}

	function renderHeader() {
		const ks = state.data.kill_switch;
		return `
			<h1 class="wp-heading-inline">
				<span class="dashicons dashicons-rest-api" aria-hidden="true"></span>
				WP-MCP
				<span class="wp-mcp-version-badge">v${esc(state.data.version)}</span>
			</h1>
			<span class="wp-mcp-top-actions">
				<button type="button" class="page-title-action" data-action="toggle-kill-switch">
					${ks ? esc(tr('killSwitchResume', 'Resume AI Connections')) : esc(tr('killSwitchEngage', 'Emergency Kill Switch'))}
				</button>
			</span>
			<hr class="wp-header-end" />
			${ks ? `
				<div class="notice notice-error">
					<p><strong>${esc(tr('killSwitchActiveMsg', 'Emergency Kill Switch is ACTIVE: All incoming MCP requests are suspended (HTTP 503).'))}</strong></p>
				</div>
			` : ''}
			${state.notice ? `
				<div class="notice notice-${esc(state.noticeType)} is-dismissible">
					<p>${esc(state.notice)}</p>
				</div>
			` : ''}
		`;
	}

	function renderTabs() {
		const tabs = [
			['connect', 'dashicons-admin-network', tr('tabConnect', 'Quick Connect')],
			['guide', 'dashicons-book-alt', tr('tabGuide', 'User Guide')],
			['addons', 'dashicons-admin-plugins', tr('tabAddons', 'Plugin Add-ons')],
			['modules', 'dashicons-screenoptions', tr('tabModules', 'Modules & Tools')],
			['audit', 'dashicons-backup', tr('tabAudit', 'Audit Log & Rollback')],
			['playground', 'dashicons-editor-code', tr('tabPlayground', 'Playground')],
			['settings', 'dashicons-admin-settings', tr('tabSettings', 'Security Settings')],
			['about', 'dashicons-admin-users', tr('tabAbout', 'About Author')],
		];
		return `
			<nav class="nav-tab-wrapper wp-clearfix wp-mcp-nav-tabs" aria-label="Secondary menu">
				${tabs.map(([id, icon, label]) => `
					<a href="#${id}" class="nav-tab ${state.activeTab === id ? 'nav-tab-active' : ''}" data-tab="${id}">
						<span class="dashicons ${icon}" aria-hidden="true"></span>
						${esc(label)}
					</a>
				`).join('')}
			</nav>
		`;
	}

	function renderSidebarBox() {
		const stats = state.data.usage_stats || {};
		const topTools = stats.top_tools || [];
		return `
			<aside>
				<div class="postbox">
					<div class="postbox-header"><h2 class="hndle">${esc(tr('serverStatus', 'Server Status'))}</h2></div>
					<div class="inside">
						<p><strong>MCP Endpoint:</strong><br><code>${esc(state.data.mcp_endpoint)}</code></p>
						<p><strong>SSE Endpoint:</strong><br><code>${esc(state.data.sse_endpoint)}</code></p>
						<p><strong>OAuth 2.1 Discovery:</strong><br><code>${esc((cfg.homeUrl || '') + '/.well-known/oauth-authorization-server')}</code></p>
						<p><strong>Active Tools:</strong> ${(state.data.active_tools || []).length}</p>
						<p><strong>WooCommerce:</strong> ${state.data.woocommerce ? 'Detected' : 'Not Active'}</p>
					</div>
				</div>

				<div class="postbox">
					<div class="postbox-header"><h2 class="hndle">${esc(tr('usageAnalytics', 'Usage Analytics'))}</h2></div>
					<div class="inside">
						<p><strong>${esc(tr('totalCalls', 'Total Calls'))}:</strong> ${esc(stats.total_calls || 0)}</p>
						<p><strong>${esc(tr('successCalls', 'Successful'))}:</strong> ${esc(stats.success_calls || 0)} &nbsp;|&nbsp; <strong>${esc(tr('deniedCalls', 'Blocked / Denied'))}:</strong> ${esc(stats.denied_calls || 0)}</p>
						<p><strong>${esc(tr('rollbacksCount', 'Rollbacks'))}:</strong> ${esc(stats.rollbacks || 0)}</p>
						${topTools.length > 0 ? `
							<p><strong>${esc(tr('topTools', 'Top Tools'))}:</strong></p>
							<ul style="margin:4px 0 0 16px;list-style:disc;">
								${topTools.map((item) => `<li><code>${esc(item.name)}</code> (${esc(item.count)})</li>`).join('')}
							</ul>
						` : ''}
					</div>
				</div>

				<div class="postbox">
					<div class="postbox-header"><h2 class="hndle">${esc(tr('aboutAuthor', 'About the Author'))}</h2></div>
					<div class="inside">
						<p>
							Created by <strong><a href="${esc(author.url)}" target="_blank" rel="noopener noreferrer">${esc(author.name)}</a></strong>
						</p>
						<p class="description">WordPress &amp; AI Automation Engineer. Connect or follow for updates and releases:</p>
						<ul class="wp-mcp-author-links">
							<li><a href="${esc(author.url)}" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-admin-site-alt3"></span> ${esc(author.url.replace(/^https?:\/\//, ''))}</a></li>
							<li><a href="${esc(author.x)}" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-twitter"></span> x.com/m4tinbeigi</a></li>
							<li><a href="${esc(author.instagram)}" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-instagram"></span> instagram.com/m4tinbeigi</a></li>
							<li><a href="${esc(author.linkedin)}" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-linkedin"></span> linkedin.com/in/matinbeigi</a></li>
						</ul>
					</div>
				</div>
			</aside>
		`;
	}

	function renderConnectTab() {
		const tokens = state.data.tokens || [];
		const tokVal = state.newToken ? state.newToken.token : '';
		return `
			<div class="wp-mcp-two-col">
				<div class="postbox">
					<div class="postbox-header"><h2 class="hndle">Generate Scoped API Token</h2></div>
					<div class="inside">
						<form id="wp-mcp-token-form">
							<table class="form-table" role="presentation">
								<tbody>
									<tr>
										<th scope="row"><label for="tok-label">Client Label</label></th>
										<td><input id="tok-label" type="text" class="regular-text" value="Claude / Cursor Client" required /></td>
									</tr>
									<tr>
										<th scope="row"><label for="tok-preset">Permission Preset</label></th>
										<td>
											<select id="tok-preset">
												<option value="read_only">Read Only (Tier 1 Safe Inspection)</option>
												<option value="content_editor">Content &amp; SEO Editor</option>
												<option value="store_manager" selected>Store &amp; Content Manager (WooCommerce + Content)</option>
												<option value="full_admin">Full Site Admin (Follows Enabled Modules)</option>
											</select>
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="tok-ttl">Expiration (Days)</label></th>
										<td>
											<input id="tok-ttl" type="number" class="small-text" min="0" max="3650" value="90" />
											<p class="description">Set 0 for non-expiring token.</p>
										</td>
									</tr>
									<tr>
										<th scope="row"><label for="tok-ips">Allowed IPs</label></th>
										<td>
											<input id="tok-ips" type="text" class="regular-text" placeholder="Optional comma-separated IPs" />
										</td>
									</tr>
								</tbody>
							</table>
							<p class="submit">
								<button type="submit" class="button button-primary">Generate Token</button>
							</p>
						</form>
						${state.newToken ? `
							<div class="notice notice-success inline">
								<p><strong>Copy your token now — it will not be shown again:</strong></p>
								<div class="wp-mcp-code">${esc(state.newToken.token)}</div>
								<p><button type="button" class="button button-secondary" data-copy="${esc(state.newToken.token)}">Copy Token</button></p>
							</div>
						` : ''}
					</div>
				</div>

				<div class="postbox">
					<div class="postbox-header"><h2 class="hndle">AI Client Configuration</h2></div>
					<div class="inside">
						<p><strong>Streamable HTTP (Cursor, Antigravity, Modern Clients):</strong></p>
						<div class="wp-mcp-code">${esc(clientConfigSnippet(tokVal))}</div>
						<p><button type="button" class="button button-secondary" data-copy="${esc(clientConfigSnippet(tokVal))}">Copy HTTP JSON</button></p>

						<p><strong>Local Stdio Bridge (Claude Desktop):</strong></p>
						<div class="wp-mcp-code">${esc(stdioBridgeSnippet(tokVal))}</div>
						<p>
							<button type="button" class="button button-secondary" data-copy="${esc(stdioBridgeSnippet(tokVal))}">Copy Bridge JSON</button>
							<button type="button" class="button button-primary" data-action="probe">Test Live Endpoint</button>
						</p>
						${state.probeResult ? `<div class="wp-mcp-code">${esc(JSON.stringify(state.probeResult, null, 2))}</div>` : ''}
					</div>
				</div>
			</div>

			<h2>Issued Tokens</h2>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th scope="col" style="width:60px;">ID</th>
						<th scope="col">Label</th>
						<th scope="col">Prefix</th>
						<th scope="col">Scopes</th>
						<th scope="col">Last Used</th>
						<th scope="col">Status</th>
						<th scope="col">Action</th>
					</tr>
				</thead>
				<tbody>
					${tokens.length === 0 ? '<tr><td colspan="7">No API tokens have been created yet.</td></tr>' : tokens.map((t) => `
						<tr>
							<td>#${t.id}</td>
							<td><strong>${esc(t.label)}</strong></td>
							<td><code>${esc(t.token_prefix)}</code></td>
							<td><code>${esc(t.scopes.join(', '))}</code></td>
							<td>${esc(t.last_used_at || 'Never')}</td>
							<td>${t.revoked_at ? '<span class="wp-mcp-status-pill wp-mcp-pill-critical">Revoked</span>' : '<span class="wp-mcp-status-pill wp-mcp-pill-safe">Active</span>'}</td>
							<td>${!t.revoked_at ? `<button type="button" class="button button-link-delete" data-revoke-token="${t.id}">Revoke</button>` : '—'}</td>
						</tr>
					`).join('')}
				</tbody>
			</table>
		`;
	}

	function renderAddonsTab() {
		const addons = state.data.addons || [];
		return `
			<div class="postbox">
				<div class="postbox-header"><h2 class="hndle">Install or Manage Plugin Add-ons</h2></div>
				<div class="inside" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
					<p style="margin:0;">Each popular plugin integration runs as an independent add-on inside WP-MCP. Activate, deactivate, delete, or upload custom add-on packages.</p>
					<form id="wp-mcp-addon-upload-form" style="display:flex;gap:8px;align-items:center;">
						<input id="wp-mcp-addon-zip" type="file" accept=".zip" required />
						<button type="submit" class="button button-secondary">Install Add-on (.zip)</button>
					</form>
				</div>
			</div>

			<div class="wp-mcp-plugin-cards">
				${addons.map((a) => `
					<div class="plugin-card">
						<div class="plugin-card-top">
							<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
								<h3 style="margin:0;">${esc(a.name)}</h3>
								${a.installed
									? (a.active
										? '<span class="wp-mcp-status-pill wp-mcp-pill-safe">Active</span>'
										: '<span class="wp-mcp-status-pill wp-mcp-pill-bulk">Inactive</span>')
									: '<span class="wp-mcp-status-pill wp-mcp-pill-critical">Not Installed</span>'}
							</div>
							<div class="wp-mcp-addon-meta">
								Version ${esc(a.version)} • By <a href="${esc(author.url)}" target="_blank" rel="noopener noreferrer">${esc(a.author || author.name)}</a> • ${esc(a.category)}
							</div>
							<p style="margin:6px 0;">${esc(a.description)}</p>
							<div class="wp-mcp-addon-tools">
								<strong>Target Plugin (${esc(a.target_plugin)}):</strong>
								${a.target_plugin_active ? '<span style="color:#006e1c;font-weight:600;">Active</span>' : '<span style="color:#8a6100;">Not Active on Site</span>'}
								<br>
								<strong>Tools (${(a.tools || []).length}):</strong> <code>${esc((a.tools || []).join(', '))}</code>
							</div>
						</div>
						<div class="plugin-card-bottom">
							${a.installed ? `
								<button type="button" class="button ${a.active ? 'button-secondary' : 'button-primary'}" data-addon-toggle="${esc(a.slug)}" data-next-active="${a.active ? '0' : '1'}">
									${a.active ? 'Deactivate' : 'Activate'}
								</button>
								<button type="button" class="button button-link-delete" data-addon-uninstall="${esc(a.slug)}">Delete Add-on</button>
							` : `
								<button type="button" class="button button-primary" data-addon-install="${esc(a.slug)}">Install Now</button>
							`}
						</div>
					</div>
				`).join('')}
			</div>
		`;
	}

	function renderModulesTab() {
		const enabled = state.data.settings.enabled_modules || {};
		const tools = state.data.registered_tools || [];
		const disabledTools = state.data.settings.disabled_tools || [];

		return `
			<div class="postbox">
				<div class="postbox-header"><h2 class="hndle">Capability Modules</h2></div>
				<div class="inside">
					<p class="description">High-privilege modules (Users, System, Plugins) are disabled by default and require explicit Administrator opt-in.</p>
					<table class="wp-list-table widefat fixed striped" style="margin-top:10px;">
						<thead>
							<tr>
								<th scope="col" style="width:70px;">Enable</th>
								<th scope="col">Module</th>
								<th scope="col">Risk Tier</th>
								<th scope="col">Capabilities</th>
							</tr>
						</thead>
						<tbody>
							${Object.entries(MODULE_INFO).map(([id, info]) => `
								<tr>
									<td><input type="checkbox" class="wp-mcp-module-toggle" data-module="${id}" ${enabled[id] ? 'checked' : ''} /></td>
									<td><strong>${esc(info.label)}</strong></td>
									<td><span class="wp-mcp-status-pill wp-mcp-pill-${esc(info.tier)}">${esc(info.tier)}</span></td>
									<td>${esc(info.desc)}</td>
								</tr>
							`).join('')}
						</tbody>
					</table>
					<p class="submit">
						<button type="button" class="button button-primary" data-action="save-modules">Save Changes</button>
					</p>
				</div>
			</div>

			<h2>Registered MCP Tools (${tools.length})</h2>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th scope="col" style="width:70px;">Active</th>
						<th scope="col">Tool Identifier</th>
						<th scope="col" style="width:110px;">Module</th>
						<th scope="col" style="width:100px;">Risk Tier</th>
						<th scope="col" style="width:150px;">WP Capability</th>
					</tr>
				</thead>
				<tbody>
					${tools.map((tool) => {
						const isOff = disabledTools.includes(tool.name);
						return `
							<tr>
								<td><input type="checkbox" class="wp-mcp-tool-toggle" data-tool="${esc(tool.name)}" ${!isOff ? 'checked' : ''} /></td>
								<td><strong><code>${esc(tool.name)}</code></strong><br><span class="description">${esc(tool.description)}</span></td>
								<td><code>${esc(tool.module)}</code></td>
								<td><span class="wp-mcp-status-pill wp-mcp-pill-${esc(tool.risk_tier)}">${esc(tool.risk_tier)}</span></td>
								<td><code>${esc(tool.capability)}</code></td>
							</tr>
						`;
					}).join('')}
				</tbody>
			</table>
		`;
	}

	function renderAuditTab() {
		const logs = state.data.audit_logs || [];
		return `
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th scope="col" style="width:60px;">ID</th>
						<th scope="col" style="width:140px;">Time (UTC)</th>
						<th scope="col">Tool</th>
						<th scope="col" style="width:90px;">Risk</th>
						<th scope="col" style="width:90px;">Status</th>
						<th scope="col" style="width:120px;">Target</th>
						<th scope="col">Summary</th>
						<th scope="col" style="width:110px;">Rollback</th>
					</tr>
				</thead>
				<tbody>
					${logs.length === 0 ? '<tr><td colspan="8">No AI tool invocations recorded yet.</td></tr>' : logs.map((log) => `
						<tr>
							<td>#${log.id}</td>
							<td>${esc(log.created_at)}</td>
							<td><code>${esc(log.tool_name)}</code></td>
							<td><span class="wp-mcp-status-pill wp-mcp-pill-${esc(log.risk_tier)}">${esc(log.risk_tier)}</span></td>
							<td><code>${esc(log.status)}</code></td>
							<td>${log.target_type ? `${esc(log.target_type)} #${esc(log.target_id)}` : '—'}</td>
							<td><code>${esc((log.result_summary || '').slice(0, 120))}</code></td>
							<td>
								${log.rolled_back_at
									? '<span class="wp-mcp-status-pill wp-mcp-pill-safe">Restored</span>'
									: (log.has_snapshot
										? `<button type="button" class="button button-secondary" data-rollback="${log.id}">Rollback</button>`
										: '—')}
							</td>
						</tr>
					`).join('')}
				</tbody>
			</table>
		`;
	}

	function renderPlaygroundTab() {
		const activeTools = state.data.active_tools || [];
		return `
			<div class="postbox">
				<div class="postbox-header"><h2 class="hndle">Interactive MCP Tool Playground</h2></div>
				<div class="inside">
					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><label for="pg-tool">Active Tool</label></th>
								<td>
									<select id="pg-tool" class="regular-text">
										${activeTools.map((t) => `<option value="${esc(t.name)}">${esc(t.name)} — ${esc(t.description)}</option>`).join('')}
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="pg-args">JSON Arguments</label></th>
								<td><textarea id="pg-args" class="large-text code" rows="6">{}</textarea></td>
							</tr>
						</tbody>
					</table>
					<p class="submit">
						<button type="button" class="button button-primary" data-action="run-playground">Run Tool</button>
					</p>
					${state.playgroundResult ? `<div class="wp-mcp-code">${esc(JSON.stringify(state.playgroundResult, null, 2))}</div>` : ''}
				</div>
			</div>
		`;
	}

	function renderSettingsTab() {
		const s = state.data.settings;
		return `
			<div class="postbox">
				<div class="postbox-header"><h2 class="hndle">Security &amp; Guardrail Settings</h2></div>
				<div class="inside">
					<form id="wp-mcp-settings-form">
						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row">Application Passwords</th>
									<td>
										<label><input type="checkbox" id="set-app-pw" ${s.allow_app_passwords ? 'checked' : ''} /> Allow WordPress native Application Passwords (HTTP Basic Auth)</label>
									</td>
								</tr>
								<tr>
									<th scope="row">Two-Phase Dry-Run</th>
									<td>
										<label><input type="checkbox" id="set-dry-run" ${s.require_dry_run_for_bulk ? 'checked' : ''} /> Require Dry-Run preview &amp; confirmation token for bulk/critical tools</label>
									</td>
								</tr>
								<tr>
									<th scope="row">Mutation Snapshots</th>
									<td>
										<label><input type="checkbox" id="set-snapshots" ${s.enable_snapshots ? 'checked' : ''} /> Capture pre-mutation state snapshots for 1-click Rollback</label>
									</td>
								</tr>
								<tr>
									<th scope="row">Dynamic REST Bridge</th>
									<td>
										<label><input type="checkbox" id="set-dyn-rest" ${s.enable_dynamic_rest ? 'checked' : ''} /> Enable Dynamic WordPress REST route dispatch bridge (Opt-In)</label>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-rate">Rate Limit</label></th>
									<td>
										<input id="set-rate" type="number" class="small-text" min="5" max="2000" value="${esc(s.rate_limit_per_minute)}" />
										<span>requests per minute</span>
									</td>
								</tr>
								<tr>
									<th scope="row">Uninstall Cleanup</th>
									<td>
										<label><input type="checkbox" id="set-uninstall" ${s.delete_data_on_uninstall ? 'checked' : ''} /> Delete tokens and audit logs permanently when uninstalling plugin</label>
									</td>
								</tr>
							</tbody>
						</table>
						<p class="submit">
							<button type="submit" class="button button-primary">Save Settings</button>
						</p>
					</form>
				</div>
			</div>
		`;
	}

	function renderGuideTab() {
		const isFa = state.guideLang === 'fa';
		const tok = state.newToken ? state.newToken.token : 'wpmcp_live_YOUR_GENERATED_TOKEN';
		const prompts = isFa
			? [
				{
					title: 'تولید محتوای سئوشده در گوتنبرگ',
					text: 'با بررسی ساختار سایت و بلوک‌های گوتنبرگ، یک برگه پیش‌نویس برای معرفی خدمات ما بساز، متای سئو (عنوان، توضیحات و کلیدواژه کانونی) را تنظیم کن و لینک برگه را بده.',
				},
				{
					title: 'مدیریت هوشمند فروشگاه ووکامرس',
					text: 'آمار فروش ۳۰ روز گذشته ووکامرس را بگیر، لیست محصولات ناموجود یا رو به اتمام را گزارش بده و سفارش‌های در حال انجام را بررسی کن.',
				},
				{
					title: 'تغییر قیمت انبوه ایمن (با پیش‌نمایش Dry-Run)',
					text: 'برای محصولات دسته‌بندی مورد نظرم ۱۰ درصد افزایش قیمت در نظر بگیر. حتماً اول با dry_run پیش‌نمایش دقیق تغییرات را نشان بده و تا تایید من اعمال نهایی نکن.',
				},
				{
					title: 'ویرایش المنتور و پاک‌سازی کش لایت‌اسپید',
					text: 'ساختار المنتور برگه شماره ۱۰۰ را بخوان، متن تیتر اصلی را به متن جدید تغییر بده و پس از آن کش CSS المنتور و کش LiteSpeed Cache را پاک کن.',
				},
				{
					title: 'بررسی سلامت فنی و خطاهای سایت',
					text: 'وضعیت Site Health، کرون‌جاب‌های زمان‌بندی‌شده و ۵۰ خط آخر debug.log را بررسی کن و مشکلات احتمالی سایت را لیست کن.',
				},
			]
			: [
				{
					title: 'SEO Landing Page in Gutenberg',
					text: 'Inspect available Gutenberg blocks and create a draft landing page for our new service, optimize SEO title, meta description, and focus keyword, then share the permalink.',
				},
				{
					title: 'WooCommerce Store Daily Briefing',
					text: 'Call store analytics for the past 30 days, list all out-of-stock products, and summarize pending or processing orders.',
				},
				{
					title: 'Safe Bulk Price Adjustment (Dry-Run)',
					text: 'Prepare a 10% price increase on the target product category. Run with dry_run=true first and show me the exact diff before applying.',
				},
				{
					title: 'Elementor Edit & LiteSpeed Cache Purge',
					text: 'Inspect Elementor data for page ID 100, update the hero heading text, regenerate Elementor CSS cache, and purge LiteSpeed Cache.',
				},
				{
					title: 'Site Health & Log Diagnostics',
					text: 'Check WordPress Site Health, list scheduled WP-Cron events, and inspect the latest redacted debug.log entries for warnings.',
				},
			];

		return `
			<div class="postbox">
				<div class="postbox-header">
					<h2 class="hndle">${isFa ? 'راهنمای کامل استفاده از WP-MCP' : 'WP-MCP Step-by-Step User Guide'}</h2>
				</div>
				<div class="inside" dir="${isFa ? 'rtl' : 'ltr'}" style="text-align:${isFa ? 'right' : 'left'};">
					<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
						<p style="margin:0;">
							${isFa
								? 'این راهنما تمام مراحل اتصال دستیارهای هوش مصنوعی (Claude، Cursor، Windsurf، Antigravity) به سایت وردپرس و ووکامرس شما را به‌صورت گام‌به‌گام توضیح می‌دهد.'
								: 'Follow these 5 steps to connect any MCP-compatible AI client (Claude Desktop, Cursor, Windsurf, Antigravity) safely to your WordPress & WooCommerce site.'}
						</p>
						<div>
							<button type="button" class="button ${!isFa ? 'button-primary' : 'button-secondary'}" data-guide-lang="en">English</button>
							<button type="button" class="button ${isFa ? 'button-primary' : 'button-secondary'}" data-guide-lang="fa">فارسی</button>
						</div>
					</div>

					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th scope="col" style="width:120px;">${isFa ? 'مرحله' : 'Step'}</th>
								<th scope="col">${isFa ? 'شرح انجام کار' : 'Instructions'}</th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><strong>${isFa ? '۱. پیوند یکتا' : '1. Permalinks'}</strong></td>
								<td>${isFa
									? 'در پیشخوان وردپرس وارد <strong>تنظیمات ← پیوندهای یکتا</strong> شوید و مطمئن شوید ساختار روی حالت «ساده (Plain)» نباشد (مثلاً روی «نام نوشته» باشد) تا مسیر استاندارد <code>/wp-json/</code> فعال باشد.'
									: 'Ensure WordPress <strong>Settings → Permalinks</strong> is set to anything other than <em>Plain</em> (e.g., Post name) so the <code>/wp-json/wp-mcp/v1/mcp</code> endpoint resolves cleanly.'}</td>
							</tr>
							<tr>
								<td><strong>${isFa ? '۲. ساخت توکن' : '2. Create Token'}</strong></td>
								<td>${isFa
									? 'در تب <strong>Quick Connect</strong> یک کلید اتصال بسازید. برای تولید محتوا گزینه <em>Content &amp; SEO</em>، برای مدیریت فروشگاه <em>Store Manager</em> و برای کنترل کل سایت <em>Full Site Admin</em> را انتخاب کنید. کلید نمایش‌داده‌شده را فوراً کپی کنید.'
									: 'Open the <strong>Quick Connect</strong> tab, select a permission preset (Read Only, Content &amp; SEO, Store Manager, or Full Admin), click <strong>Generate Token</strong>, and copy your <code>wpmcp_live_...</code> token.'}</td>
							</tr>
							<tr>
								<td><strong>${isFa ? '۳. اتصال کلاینت' : '3. Connect AI'}</strong></td>
								<td>
									${isFa
										? 'برای <strong>Cursor / Windsurf / Antigravity</strong> از بخش <em>Streamable HTTP JSON</em> و برای <strong>Claude Desktop</strong> از بخش <em>Local Stdio Bridge</em> کپی کرده و در فایل تنظیمات کلاینت قرار دهید:'
										: 'Paste the <strong>Streamable HTTP JSON</strong> into Cursor, Windsurf, or Antigravity MCP settings, or paste the <strong>Local Stdio Bridge JSON</strong> into Claude Desktop config:'}
									<ul style="margin:6px 18px;">
										<li><strong>Claude Desktop (macOS):</strong> <code>~/Library/Application Support/Claude/claude_desktop_config.json</code></li>
										<li><strong>Claude Desktop (Windows):</strong> <code>%APPDATA%\\Claude\\claude_desktop_config.json</code></li>
										<li><strong>Endpoint URL:</strong> <code>${esc(cfg.mcpUrl)}</code></li>
										<li><strong>OAuth 2.1 + PKCE Metadata:</strong> <code>${esc((cfg.homeUrl || '') + '/.well-known/oauth-authorization-server')}</code></li>
										<li><strong>WP-CLI Commands:</strong> <code>wp mcp status</code>, <code>wp mcp token create --preset=store_manager</code>, <code>wp mcp kill-switch on</code></li>
									</ul>
								</td>
							</tr>
							<tr>
								<td><strong>${isFa ? '۴. ایمنی و بازگشت' : '4. Safety &amp; Undo'}</strong></td>
								<td>${isFa
									? 'تغییرات حساس مثل تغییر قیمت انبوه، حذف دائمی، بازپرداخت ووکامرس یا تغییر نقش کاربر ابتدا فقط به‌صورت <strong>پیش‌نمایش (Dry-Run)</strong> اجرا می‌شوند و تا تایید مجدد شما اعمال نمی‌شوند. همچنین در تب <strong>Audit Log</strong> می‌توانید هر تغییر را با <strong>۱ کلیک Rollback</strong> کنید و با دکمه <strong>Emergency Kill Switch</strong> در بالای صفحه فوراً تمام دسترسی‌ها را قطع کنید.'
									: 'Bulk and destructive operations enforce a two-phase <strong>Dry-Run Preview</strong> with a short-lived <code>confirmation_token</code>. Every mutation is captured in <strong>Audit Log &amp; Rollback</strong> for 1-click restoration, and the top <strong>Emergency Kill Switch</strong> locks all AI access immediately (HTTP 503).'}</td>
							</tr>
							<tr>
								<td><strong>${isFa ? '۵. افزونه‌های جانبی' : '5. Add-ons'}</strong></td>
								<td>${isFa
									? 'در تب <strong>Plugin Add-ons</strong> آداپتور ۱۲ افزونه معروف (Elementor، ACF، Contact Form 7، WPForms، Redirection، LiteSpeed Cache، Polylang، WP Rocket، Gravity Forms، WPML، Tutor LMS، WoodMart) به‌صورت پیش‌فرض نصب هستند. هر کدام را می‌توانید فعال/غیرفعال یا حذف و دوباره نصب کنید.'
									: 'Visit <strong>Plugin Add-ons</strong> to activate, deactivate, uninstall, reinstall, or upload custom adapters for Elementor, ACF, Contact Form 7, WPForms, Redirection, LiteSpeed Cache, Polylang, WP Rocket, Gravity Forms, WPML, Tutor LMS, and WoodMart.'}</td>
							</tr>
						</tbody>
					</table>

					<h3 style="margin-top:20px;">${isFa ? 'پرامپت‌های آماده برای شروع سریع (کلیک و کپی)' : 'Ready-to-Use Example Prompts (Click to Copy)'}</h3>
					<div class="wp-mcp-two-col">
						${prompts.map((p) => `
							<div class="postbox" style="margin-bottom:0;">
								<div class="postbox-header"><h2 class="hndle">${esc(p.title)}</h2></div>
								<div class="inside">
									<p style="margin-top:0;">${esc(p.text)}</p>
									<button type="button" class="button button-secondary" data-copy="${esc(p.text)}">${isFa ? 'کپی پرامپت' : 'Copy Prompt'}</button>
								</div>
							</div>
						`).join('')}
					</div>

					<h3 style="margin-top:20px;">${isFa ? 'عیب‌یابی رایج (Troubleshooting)' : 'Troubleshooting Tips'}</h3>
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th scope="col" style="width:240px;">${isFa ? 'مشکل' : 'Symptom'}</th>
								<th scope="col">${isFa ? 'راه‌حل' : 'Resolution'}</th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><code>HTTP 401 Unauthorized</code></td>
								<td>${isFa
									? 'برخی سرورهای Nginx/Apache هدر <code>Authorization</code> را حذف می‌کنند. در صورت بروز خطا، هدر <code>X-WP-MCP-Token: ${esc(tok)}</code> را ارسال کنید.'
									: 'Some shared hosts strip the <code>Authorization</code> header. Send <code>X-WP-MCP-Token: ' + esc(tok) + '</code> instead.'}</td>
							</tr>
							<tr>
								<td><code>HTTP 503 Service Unavailable</code></td>
								<td>${isFa
									? 'کلید اضطراری <strong>Emergency Kill Switch</strong> فعال است؛ از بالای همین صفحه روی <em>Resume AI Connections</em> کلیک کنید.'
									: 'The <strong>Emergency Kill Switch</strong> is engaged. Click <em>Resume AI Connections</em> in the header.'}</td>
							</tr>
							<tr>
								<td>${isFa ? 'ابزارهای ادمین/کاربران نمایش داده نمی‌شوند' : 'Users / System / Plugins tools hidden'}</td>
								<td>${isFa
									? 'به دلایل امنیتی ماژول‌های حساس به‌صورت پیش‌فرض خاموش هستند؛ از تب <strong>Modules &amp; Tools</strong> آن‌ها را فعال کنید.'
									: 'Critical modules are Opt-In by default. Enable them explicitly under <strong>Modules &amp; Tools</strong>.'}</td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>
		`;
	}

	function renderAboutTab() {
		return `
			<div class="postbox">
				<div class="postbox-header"><h2 class="hndle">About the Author</h2></div>
				<div class="inside">
					<h3 style="margin-top:0;">
						<a href="${esc(author.url)}" target="_blank" rel="noopener noreferrer">${esc(author.name)}</a>
					</h3>
					<p>
						<strong>WP-MCP</strong> is engineered by <strong><a href="${esc(author.url)}" target="_blank" rel="noopener noreferrer">${esc(author.name)}</a></strong> to connect WordPress &amp; WooCommerce sites natively to modern AI assistants using the official Model Context Protocol (MCP), while preserving full WordPress admin standards and security.
					</p>

					<div class="wp-mcp-author-grid">
						<a class="wp-mcp-social-card" href="${esc(author.url)}" target="_blank" rel="noopener noreferrer">
							<span class="dashicons dashicons-admin-site-alt3"></span>
							<div>
								<strong>Official Website</strong><br>
								<span class="description">ricksanchez.ir</span>
							</div>
						</a>
						<a class="wp-mcp-social-card" href="${esc(author.x)}" target="_blank" rel="noopener noreferrer">
							<span class="dashicons dashicons-twitter"></span>
							<div>
								<strong>X (Twitter)</strong><br>
								<span class="description">@m4tinbeigi</span>
							</div>
						</a>
						<a class="wp-mcp-social-card" href="${esc(author.instagram)}" target="_blank" rel="noopener noreferrer">
							<span class="dashicons dashicons-instagram"></span>
							<div>
								<strong>Instagram</strong><br>
								<span class="description">@m4tinbeigi</span>
							</div>
						</a>
						<a class="wp-mcp-social-card" href="${esc(author.linkedin)}" target="_blank" rel="noopener noreferrer">
							<span class="dashicons dashicons-linkedin"></span>
							<div>
								<strong>LinkedIn</strong><br>
								<span class="description">in/matinbeigi</span>
							</div>
						</a>
					</div>
				</div>
			</div>
		`;
	}

	function renderFooter() {
		return `
			<div class="wp-mcp-footer-credit">
				<span>
					WP-MCP v${esc(state.data.version)} — Built for WordPress by
					<a href="${esc(author.url)}" target="_blank" rel="noopener noreferrer"><strong>${esc(author.name)}</strong></a>
				</span>
				<span>
					<a href="${esc(author.url)}" target="_blank" rel="noopener noreferrer">Website</a> •
					<a href="${esc(author.x)}" target="_blank" rel="noopener noreferrer">X</a> •
					<a href="${esc(author.instagram)}" target="_blank" rel="noopener noreferrer">Instagram</a> •
					<a href="${esc(author.linkedin)}" target="_blank" rel="noopener noreferrer">LinkedIn</a>
				</span>
			</div>
		`;
	}

	function render() {
		if (!state.data) return;
		let tabHtml = '';
		if (state.activeTab === 'connect') tabHtml = renderConnectTab();
		else if (state.activeTab === 'guide') tabHtml = renderGuideTab();
		else if (state.activeTab === 'addons') tabHtml = renderAddonsTab();
		else if (state.activeTab === 'modules') tabHtml = renderModulesTab();
		else if (state.activeTab === 'audit') tabHtml = renderAuditTab();
		else if (state.activeTab === 'playground') tabHtml = renderPlaygroundTab();
		else if (state.activeTab === 'about') tabHtml = renderAboutTab();
		else tabHtml = renderSettingsTab();

		root.innerHTML =
			renderHeader() +
			renderTabs() +
			`<div class="wp-mcp-columns"><div>${tabHtml}</div>${renderSidebarBox()}</div>` +
			renderFooter();

		bindEvents();
	}

	function bindEvents() {
		root.querySelectorAll('[data-tab]').forEach((el) => {
			el.addEventListener('click', (e) => {
				e.preventDefault();
				state.activeTab = el.getAttribute('data-tab');
				render();
			});
		});

		root.querySelectorAll('[data-guide-lang]').forEach((btn) => {
			btn.addEventListener('click', () => {
				state.guideLang = btn.getAttribute('data-guide-lang') || 'en';
				render();
			});
		});

		root.querySelectorAll('[data-copy]').forEach((btn) => {
			btn.addEventListener('click', async () => {
				await navigator.clipboard.writeText(btn.getAttribute('data-copy') || '');
				state.notice = tr('copied', 'Copied to clipboard.');
				state.noticeType = 'success';
				render();
			});
		});

		const ksBtn = root.querySelector('[data-action="toggle-kill-switch"]');
		if (ksBtn) {
			ksBtn.addEventListener('click', async () => {
				await api('/admin/kill-switch', 'POST', { active: !state.data.kill_switch });
				await loadState();
			});
		}

		const tokForm = document.getElementById('wp-mcp-token-form');
		if (tokForm) {
			tokForm.addEventListener('submit', async (e) => {
				e.preventDefault();
				const ipsRaw = document.getElementById('tok-ips').value.trim();
				const res = await api('/admin/tokens', 'POST', {
					label: document.getElementById('tok-label').value,
					preset: document.getElementById('tok-preset').value,
					ttl_days: parseInt(document.getElementById('tok-ttl').value, 10) || 0,
					allowed_ips: ipsRaw ? ipsRaw.split(',').map((s) => s.trim()) : [],
				});
				state.newToken = res;
				state.notice = 'Scoped MCP token generated.';
				state.noticeType = 'success';
				await loadState();
			});
		}

		root.querySelectorAll('[data-revoke-token]').forEach((btn) => {
			btn.addEventListener('click', async () => {
				await api('/admin/tokens', 'DELETE', { id: parseInt(btn.getAttribute('data-revoke-token'), 10) });
				state.notice = 'Token revoked.';
				state.noticeType = 'success';
				await loadState();
			});
		});

		const probeBtn = root.querySelector('[data-action="probe"]');
		if (probeBtn) {
			probeBtn.addEventListener('click', async () => {
				const res = await fetch(cfg.mcpUrl, { method: 'GET', credentials: 'same-origin' }).catch((err) => ({ error: err.message }));
				state.probeResult = res.json ? await res.json() : res;
				render();
			});
		}

		const saveModBtn = root.querySelector('[data-action="save-modules"]');
		if (saveModBtn) {
			saveModBtn.addEventListener('click', async () => {
				const enabledModules = {};
				root.querySelectorAll('.wp-mcp-module-toggle').forEach((cb) => {
					enabledModules[cb.getAttribute('data-module')] = cb.checked;
				});
				const disabledTools = [];
				root.querySelectorAll('.wp-mcp-tool-toggle').forEach((cb) => {
					if (!cb.checked) disabledTools.push(cb.getAttribute('data-tool'));
				});
				await api('/admin/settings', 'POST', {
					enabled_modules: enabledModules,
					disabled_tools: disabledTools,
				});
				state.notice = 'Modules & Tool matrix saved.';
				state.noticeType = 'success';
				await loadState();
			});
		}

		root.querySelectorAll('[data-rollback]').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const logId = parseInt(btn.getAttribute('data-rollback'), 10);
				await api('/admin/rollback', 'POST', { log_id: logId });
				state.notice = `Successfully rolled back audit log #${logId}.`;
				state.noticeType = 'success';
				await loadState();
			});
		});

		const pgBtn = root.querySelector('[data-action="run-playground"]');
		if (pgBtn) {
			pgBtn.addEventListener('click', async () => {
				const tool = document.getElementById('pg-tool').value;
				let args = {};
				try {
					args = JSON.parse(document.getElementById('pg-args').value || '{}');
				} catch (err) {
					state.playgroundResult = { error: `Invalid JSON: ${err.message}` };
					render();
					return;
				}
				state.playgroundResult = await api('/admin/playground', 'POST', { tool, arguments: args });
				render();
			});
		}

		const setForm = document.getElementById('wp-mcp-settings-form');
		if (setForm) {
			setForm.addEventListener('submit', async (e) => {
				e.preventDefault();
				await api('/admin/settings', 'POST', {
					allow_app_passwords: document.getElementById('set-app-pw').checked,
					require_dry_run_for_bulk: document.getElementById('set-dry-run').checked,
					enable_snapshots: document.getElementById('set-snapshots').checked,
					enable_dynamic_rest: document.getElementById('set-dyn-rest').checked,
					rate_limit_per_minute: parseInt(document.getElementById('set-rate').value, 10) || 120,
					delete_data_on_uninstall: document.getElementById('set-uninstall').checked,
				});
				state.notice = 'Security settings saved.';
				state.noticeType = 'success';
				await loadState();
			});
		}

		root.querySelectorAll('[data-addon-toggle]').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const slug = btn.getAttribute('data-addon-toggle');
				const active = btn.getAttribute('data-next-active') === '1';
				await api('/admin/addons/toggle', 'POST', { slug, active });
				state.notice = `Add-on "${slug}" ${active ? 'activated' : 'deactivated'}.`;
				state.noticeType = 'success';
				await loadState();
			});
		});

		root.querySelectorAll('[data-addon-install]').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const slug = btn.getAttribute('data-addon-install');
				await api('/admin/addons/install', 'POST', { slug });
				state.notice = `Add-on "${slug}" installed and activated.`;
				state.noticeType = 'success';
				await loadState();
			});
		});

		root.querySelectorAll('[data-addon-uninstall]').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const slug = btn.getAttribute('data-addon-uninstall');
				await api('/admin/addons/uninstall', 'POST', { slug });
				state.notice = `Add-on "${slug}" deleted from installed add-ons.`;
				state.noticeType = 'success';
				await loadState();
			});
		});

		const uploadForm = document.getElementById('wp-mcp-addon-upload-form');
		if (uploadForm) {
			uploadForm.addEventListener('submit', async (e) => {
				e.preventDefault();
				const fileInput = document.getElementById('wp-mcp-addon-zip');
				if (!fileInput || !fileInput.files || !fileInput.files[0]) return;
				const fd = new FormData();
				fd.append('addon_zip', fileInput.files[0]);
				const res = await fetch(`${cfg.restUrl}/admin/addons/upload`, {
					method: 'POST',
					headers: { 'X-WP-Nonce': cfg.nonce },
					credentials: 'same-origin',
					body: fd,
				});
				const json = await res.json().catch(() => ({}));
				if (!res.ok) {
					state.notice = `Upload failed: ${json.error || res.status}`;
					state.noticeType = 'error';
					render();
					return;
				}
				state.notice = `Custom add-on "${json.slug}" installed successfully.`;
				state.noticeType = 'success';
				await loadState();
			});
		}
	}

	loadState().catch((err) => {
		root.innerHTML = `<div class="notice notice-error"><p>WP-MCP Error: ${esc(err.message)}</p></div>`;
	});
})();
