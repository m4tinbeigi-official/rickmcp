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
		activeClient: 'claude',
		guideLang: cfg.isRtl ? 'fa' : 'en',
		addonCategory: 'all',
		addonSearch: '',
		addonOnlyDetected: false,
		toolSearch: '',
		data: null,
		newToken: null,
		probeResult: null,
		probeLoading: false,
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

	function downloadJsonFile(filename, content) {
		const blob = new Blob([content], { type: 'application/json;charset=utf-8;' });
		const url = URL.createObjectURL(blob);
		const link = document.createElement('a');
		link.href = url;
		link.download = filename;
		document.body.appendChild(link);
		link.click();
		document.body.removeChild(link);
		URL.revokeObjectURL(url);
	}

	function getClaudeConfig(tokenValue) {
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

	function getClaudeCli(tokenValue) {
		const tok = tokenValue || 'wpmcp_live_YOUR_GENERATED_TOKEN';
		return `claude mcp add ${slugify(cfg.siteName || 'wordpress')} npx -y @m4tinbeigi/wp-mcp-bridge --url "${cfg.mcpUrl}" --token "${tok}"`;
	}

	function getCodexConfig(tokenValue) {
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

	function getCodexCli(tokenValue) {
		const tok = tokenValue || 'wpmcp_live_YOUR_GENERATED_TOKEN';
		return `codex mcp add ${slugify(cfg.siteName || 'wordpress')} --url "${cfg.mcpUrl}" --header "Authorization: Bearer ${tok}"`;
	}

	function getAntigravityConfig(tokenValue) {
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

	function getAntigravityCli(tokenValue) {
		const tok = tokenValue || 'wpmcp_live_YOUR_GENERATED_TOKEN';
		return `agy mcp add ${slugify(cfg.siteName || 'wordpress')} --url "${cfg.mcpUrl}" --header "Authorization: Bearer ${tok}"`;
	}

	function getAntigravityAutoInstall(tokenValue) {
		const tok = tokenValue || 'wpmcp_live_YOUR_GENERATED_TOKEN';
		const slug = slugify(cfg.siteName || 'wordpress');
		return `mkdir -p ~/.gemini/antigravity/mcp && cat << 'EOF' > ~/.gemini/antigravity/mcp/${slug}.json\n` + getAntigravityConfig(tok) + `\nEOF`;
	}

	function clientConfigSnippet(tokenValue) {
		return getCodexConfig(tokenValue);
	}

	function stdioBridgeSnippet(tokenValue) {
		return getClaudeConfig(tokenValue);
	}

	function renderHeader() {
		const ks = state.data.kill_switch;
		return `
			<h1 class="wp-heading-inline">
				<span class="dashicons dashicons-rest-api" aria-hidden="true"></span>
				RickMCP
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
		const activeClient = state.activeClient || 'claude';
		const siteSlug = slugify(cfg.siteName || 'wordpress');

		const claudeJson = getClaudeConfig(tokVal);
		const claudeCli = getClaudeCli(tokVal);
		const codexJson = getCodexConfig(tokVal);
		const codexCli = getCodexCli(tokVal);
		const antigravityJson = getAntigravityConfig(tokVal);
		const antigravityCli = getAntigravityCli(tokVal);
		const antigravityAuto = getAntigravityAutoInstall(tokVal);

		let clientDetailsHtml = '';

		if (activeClient === 'claude') {
			clientDetailsHtml = `
				<div class="wp-mcp-action-bar">
					<button type="button" class="button button-primary" data-download-config="claude">
						<span class="dashicons dashicons-download"></span> ${tr('downloadConfig', 'Download')} claude_desktop_config.json
					</button>
					<button type="button" class="button button-secondary" data-copy="${esc(claudeJson)}">
						<span class="dashicons dashicons-clipboard"></span> ${tr('copyConfigJson', 'Copy Config JSON')}
					</button>
					<button type="button" class="button button-secondary" data-copy="${esc(claudeCli)}">
						<span class="dashicons dashicons-terminal"></span> ${tr('copyCliCommand', 'Copy CLI Command')}
					</button>
					<button type="button" class="button button-secondary" data-action="probe">
						<span class="dashicons dashicons-rest-api"></span> ${state.probeLoading ? tr('testingConnection', 'Testing...') : tr('testConnection', 'Test Connection')}
					</button>
				</div>

				<p style="margin:8px 0 4px;"><strong>Claude Desktop Config (<code>claude_desktop_config.json</code>):</strong></p>
				<div class="wp-mcp-code">${esc(claudeJson)}</div>

				<p style="margin:12px 0 4px;"><strong>Claude Code CLI (1-Line Terminal Command):</strong></p>
				<div class="wp-mcp-code">${esc(claudeCli)}</div>

				<div class="wp-mcp-path-box">
					<strong><span class="dashicons dashicons-location"></span> ${tr('configLocation', 'Config File Location')}:</strong>
					<ul style="margin:4px 0 0 18px;">
						<li><strong>macOS:</strong> <code>~/Library/Application Support/Claude/claude_desktop_config.json</code></li>
						<li><strong>Windows:</strong> <code>%APPDATA%\\Claude\\claude_desktop_config.json</code></li>
					</ul>
					<ul class="wp-mcp-steps-mini">
						<li><span class="wp-mcp-step-num">1</span> <span>Download or copy the configuration JSON above.</span></li>
						<li><span class="wp-mcp-step-num">2</span> <span>Paste it into your Claude desktop config file (or merge inside <code>mcpServers</code>).</span></li>
						<li><span class="wp-mcp-step-num">3</span> <span>Restart Claude Desktop. RickMCP WordPress tools will be available instantly!</span></li>
					</ul>
				</div>
			`;
		} else if (activeClient === 'codex') {
			clientDetailsHtml = `
				<div class="wp-mcp-action-bar">
					<button type="button" class="button button-primary" data-download-config="codex">
						<span class="dashicons dashicons-download"></span> ${tr('downloadConfig', 'Download')} mcp.json
					</button>
					<button type="button" class="button button-secondary" data-copy="${esc(codexJson)}">
						<span class="dashicons dashicons-clipboard"></span> ${tr('copyConfigJson', 'Copy Config JSON')}
					</button>
					<button type="button" class="button button-secondary" data-copy="${esc(codexCli)}">
						<span class="dashicons dashicons-terminal"></span> ${tr('copyCliCommand', 'Copy CLI Command')}
					</button>
					<button type="button" class="button button-secondary" data-action="probe">
						<span class="dashicons dashicons-rest-api"></span> ${state.probeLoading ? tr('testingConnection', 'Testing...') : tr('testConnection', 'Test Connection')}
					</button>
				</div>

				<p style="margin:8px 0 4px;"><strong>Cursor / Codex Config (<code>.cursor/mcp.json</code> or Settings):</strong></p>
				<div class="wp-mcp-code">${esc(codexJson)}</div>

				<p style="margin:12px 0 4px;"><strong>Codex / Cursor CLI (1-Line Terminal Command):</strong></p>
				<div class="wp-mcp-code">${esc(codexCli)}</div>

				<div class="wp-mcp-path-box">
					<strong><span class="dashicons dashicons-location"></span> ${tr('configLocation', 'Config File Location')}:</strong>
					<ul style="margin:4px 0 0 18px;">
						<li><strong>Project Root:</strong> <code>.cursor/mcp.json</code> inside your project directory</li>
						<li><strong>Cursor Settings:</strong> Open Cursor Settings &rarr; Features &rarr; MCP &rarr; Add New MCP Server</li>
					</ul>
					<ul class="wp-mcp-steps-mini">
						<li><span class="wp-mcp-step-num">1</span> <span>Download <code>mcp.json</code> and save it in your project's <code>.cursor/</code> folder.</span></li>
						<li><span class="wp-mcp-step-num">2</span> <span>Cursor automatically detects Streamable HTTP transport with zero external node bridges.</span></li>
						<li><span class="wp-mcp-step-num">3</span> <span>Your AI agent can now inspect posts, WooCommerce orders, products, and site health directly!</span></li>
					</ul>
				</div>
			`;
		} else {
			// Antigravity (Google DeepMind)
			clientDetailsHtml = `
				<div class="wp-mcp-action-bar">
					<button type="button" class="button button-primary" data-download-config="antigravity">
						<span class="dashicons dashicons-download"></span> ${tr('downloadConfig', 'Download')} antigravity-mcp.json
					</button>
					<button type="button" class="button button-secondary" data-copy="${esc(antigravityJson)}">
						<span class="dashicons dashicons-clipboard"></span> ${tr('copyConfigJson', 'Copy Config JSON')}
					</button>
					<button type="button" class="button button-secondary" data-copy="${esc(antigravityCli)}">
						<span class="dashicons dashicons-terminal"></span> ${tr('copyCliCommand', 'Copy AGY Command')}
					</button>
					<button type="button" class="button button-secondary" data-copy="${esc(antigravityAuto)}">
						<span class="dashicons dashicons-admin-generic"></span> Auto-Config Script
					</button>
					<button type="button" class="button button-secondary" data-action="probe">
						<span class="dashicons dashicons-rest-api"></span> ${state.probeLoading ? tr('testingConnection', 'Testing...') : tr('testConnection', 'Test Connection')}
					</button>
				</div>

				<p style="margin:8px 0 4px;"><strong>Antigravity Agent Config (<code>antigravity-mcp.json</code>):</strong></p>
				<div class="wp-mcp-code">${esc(antigravityJson)}</div>

				<p style="margin:12px 0 4px;"><strong>Antigravity 1-Line Auto-Config (Creates MCP server configuration):</strong></p>
				<div class="wp-mcp-code">${esc(antigravityAuto)}</div>

				<div class="wp-mcp-path-box">
					<strong><span class="dashicons dashicons-location"></span> ${tr('configLocation', 'Config File Location')}:</strong>
					<ul style="margin:4px 0 0 18px;">
						<li><strong>Antigravity MCP Directory:</strong> <code>~/.gemini/antigravity/mcp/${esc(siteSlug)}.json</code></li>
						<li><strong>Agent Config:</strong> Add under <code>mcpServers</code> in your Antigravity agent settings</li>
					</ul>
					<ul class="wp-mcp-steps-mini">
						<li><span class="wp-mcp-step-num">1</span> <span>Run the 1-Line Auto-Config in your terminal or download <code>antigravity-mcp.json</code>.</span></li>
						<li><span class="wp-mcp-step-num">2</span> <span>Antigravity connects over Streamable HTTP and discovers all tools, Gutenberg blocks, and WooCommerce resources.</span></li>
						<li><span class="wp-mcp-step-num">3</span> <span>Prompt Antigravity with natural language: "Summarize WooCommerce sales" or "Draft a new Gutenberg post"!</span></li>
					</ul>
				</div>
			`;
		}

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
										<td><input id="tok-label" type="text" class="regular-text" value="Claude / Cursor / Antigravity" required /></td>
									</tr>
									<tr>
										<th scope="row"><label for="tok-preset">Permission Preset</label></th>
										<td>
											<select id="tok-preset">
												<option value="read_only">Read Only (Tier 1 Safe Inspection)</option>
												<option value="content_editor">Content &amp; SEO Editor</option>
												<option value="seo_specialist">SEO Specialist (Read, SEO, Content)</option>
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
					<div class="postbox-header"><h2 class="hndle">${tr('clientConnectTitle', 'AI Client Connection Hub')}</h2></div>
					<div class="inside">
						<!-- Client Tabs Switcher -->
						<div class="wp-mcp-client-tabs">
							<div class="wp-mcp-client-tab tab-claude ${activeClient === 'claude' ? 'active' : ''}" data-client-tab="claude">
								<span class="wp-mcp-badge-claude">Anthropic</span>
								<div class="wp-mcp-client-tab-title">
									<span class="dashicons dashicons-laptop"></span>
									${tr('clientClaude', 'Claude')}
								</div>
								<div class="wp-mcp-client-tab-desc">Claude Desktop &amp; Claude Code</div>
							</div>

							<div class="wp-mcp-client-tab tab-codex ${activeClient === 'codex' ? 'active' : ''}" data-client-tab="codex">
								<span class="wp-mcp-badge-codex">Cursor / OpenAI</span>
								<div class="wp-mcp-client-tab-title">
									<span class="dashicons dashicons-rest-api"></span>
									${tr('clientCodex', 'Codex / Cursor')}
								</div>
								<div class="wp-mcp-client-tab-desc">Cursor IDE &amp; Codex CLI</div>
							</div>

							<div class="wp-mcp-client-tab tab-antigravity ${activeClient === 'antigravity' ? 'active' : ''}" data-client-tab="antigravity">
								<span class="wp-mcp-badge-antigravity">Google DeepMind</span>
								<div class="wp-mcp-client-tab-title">
									<span class="dashicons dashicons-star-filled"></span>
									${tr('clientAntigravity', 'Antigravity')}
								</div>
								<div class="wp-mcp-client-tab-desc">Google Agent &amp; AGY CLI</div>
							</div>
						</div>

						<!-- Quick Token Status / Generator Bar -->
						${tokVal ? `
							<div class="wp-mcp-quick-token-banner">
								<div><span class="dashicons dashicons-yes-alt" style="color:#00a32a;vertical-align:text-bottom;"></span> <strong>Active Token:</strong> <code>${esc(tokVal.substring(0, 20))}...</code> (injected into all configurations)</div>
								<button type="button" class="button button-small" data-copy="${esc(tokVal)}">Copy Token</button>
							</div>
						` : `
							<div class="wp-mcp-quick-token-alert">
								<div><span class="dashicons dashicons-admin-network" style="color:#dba617;vertical-align:text-bottom;"></span> <strong>Quick Setup:</strong> No token generated yet. Click to generate a live token and populate all configurations instantly:</div>
								<button type="button" class="button button-primary" data-action="quick-generate-token">
									${tr('quickGenerateToken', '1-Click Generate Token & Connect')}
								</button>
							</div>
						`}

						<!-- Client Content -->
						${clientDetailsHtml}

						<!-- Probe / Diagnostic Result Box -->
						${state.probeResult ? `
							${state.probeResult.success ? `
								<div class="wp-mcp-probe-success-box">
									<strong><span class="dashicons dashicons-yes-alt"></span> ${tr('connectionReady', 'Endpoint ready & verified!')}</strong>
									<br>
									<span><strong>Status:</strong> HTTP ${esc(state.probeResult.status || 200)} OK &bull; <strong>Latency:</strong> ${esc(state.probeResult.latency || 0)}ms &bull; <strong>Protocol:</strong> 2025-03-26</span>
									<br>
									<span><strong>Transport:</strong> Streamable HTTP &amp; SSE &bull; <strong>Active Tools:</strong> ${(state.data.active_tools || []).length} Tools Ready &bull; Zero-Lockout Security Active</span>
								</div>
							` : `
								<div class="wp-mcp-probe-error-box">
									<strong><span class="dashicons dashicons-warning"></span> Connection Probe Failed</strong>
									<br>
									<span>${esc(state.probeResult.error || 'Endpoint returned HTTP ' + state.probeResult.status)}</span>
								</div>
							`}
						` : ''}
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
		const catCounts = {};
		addons.forEach((a) => {
			const c = a.category || 'General';
			catCounts[c] = (catCounts[c] || 0) + 1;
		});
		const categories = Object.keys(catCounts).sort();

		const filtered = addons.filter((a) => {
			if (state.addonCategory !== 'all' && (a.category || 'General') !== state.addonCategory) return false;
			if (state.addonOnlyDetected && !a.target_plugin_active) return false;
			if (state.addonSearch) {
				const q = state.addonSearch.toLowerCase();
				const hay = `${a.name} ${a.slug} ${a.target_plugin} ${a.category} ${a.description} ${(a.tools || []).join(' ')}`.toLowerCase();
				if (!hay.includes(q)) return false;
			}
			return true;
		});

		return `
			<div class="postbox">
				<div class="postbox-header"><h2 class="hndle">Install or Manage Plugin Add-ons (${addons.length})</h2></div>
				<div class="inside">
					<p style="margin:0;">Each popular theme or plugin integration runs as an independent add-on inside RickMCP. Activate, deactivate, remove, or reinstall any bundled adapter anytime. Developers can also register custom integrations via the <code>wp_mcp_register_tools</code> WordPress hook.</p>
				</div>
			</div>

			<div class="wp-filter">
				<ul class="filter-links">
					<li>
						<a href="#all" class="${state.addonCategory === 'all' ? 'current' : ''}" data-addon-cat="all">
							All <span class="count">(${addons.length})</span>
						</a>
					</li>
					${categories.map((cat) => `
						<li>
							<a href="#${esc(slugify(cat))}" class="${state.addonCategory === cat ? 'current' : ''}" data-addon-cat="${esc(cat)}">
								${esc(cat)} <span class="count">(${catCounts[cat]})</span>
							</a>
						</li>
					`).join('')}
				</ul>
				<div class="wp-mcp-filter-right">
					<label class="wp-mcp-detected-toggle">
						<input type="checkbox" id="wp-mcp-addon-detected-only" ${state.addonOnlyDetected ? 'checked' : ''} />
						<span>Detected on Site</span>
					</label>
					<div class="search-form search-plugins">
						<label class="screen-reader-text" for="wp-mcp-addon-search">Search Add-ons</label>
						<input type="search" id="wp-mcp-addon-search" class="wp-filter-search" placeholder="Search themes, plugins, tools..." value="${esc(state.addonSearch)}" />
					</div>
				</div>
			</div>

			<div class="wp-mcp-plugin-cards" id="wp-mcp-addons-grid">
				${filtered.length === 0 ? `
					<div class="notice notice-info inline"><p>No add-ons match your current filter.</p></div>
				` : filtered.map((a) => `
					<div class="plugin-card" data-addon-card="${esc(a.slug)}">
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
								<strong>Target (${esc(a.target_plugin)}):</strong>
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

			<div class="wp-mcp-tools-header">
				<h2>Registered MCP Tools (${tools.length})</h2>
				<input type="search" id="wp-mcp-tool-search" class="regular-text" placeholder="Filter tools by name, module, or description..." value="${esc(state.toolSearch)}" />
			</div>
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
				<tbody id="wp-mcp-tools-tbody">
					${tools.map((tool) => {
						const isOff = disabledTools.includes(tool.name);
						const hay = `${tool.name} ${tool.description} ${tool.module} ${tool.capability}`.toLowerCase();
						const hidden = state.toolSearch && !hay.includes(state.toolSearch.toLowerCase());
						return `
							<tr data-tool-search="${esc(hay)}" ${hidden ? 'style="display:none;"' : ''}>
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
			<div style="margin-bottom: 12px; display: flex; gap: 8px; align-items: center; justify-content: flex-end;">
				<button type="button" class="button button-secondary" id="btn-export-csv">
					<span class="dashicons dashicons-download" style="vertical-align:middle;"></span> ${esc(cfg.i18n.exportCsv || 'Export CSV')}
				</button>
				<button type="button" class="button button-secondary" id="btn-export-json">
					<span class="dashicons dashicons-media-code" style="vertical-align:middle;"></span> ${esc(cfg.i18n.exportJson || 'Export JSON')}
				</button>
				<button type="button" class="button button-secondary" id="btn-prune-snapshots" title="Free up database storage by clearing old mutation snapshots">
					<span class="dashicons dashicons-trash" style="vertical-align:middle;"></span> ${esc(cfg.i18n.pruneSnapshots || 'Prune Snapshots')}
				</button>
			</div>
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
		const oauthClients = Array.isArray(state.data.oauth_clients) ? state.data.oauth_clients : [];
		const whEvents = Array.isArray(s.outbound_webhook_events) ? s.outbound_webhook_events : [];
		return `
			<div class="postbox">
				<div class="postbox-header"><h2 class="hndle">Security &amp; Guardrail Settings</h2></div>
				<div class="inside">
					<form id="wp-mcp-settings-form">
						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row">Global Read-Only Mode</th>
									<td>
										<label><input type="checkbox" id="set-read-only" ${s.read_only_mode ? 'checked' : ''} /> Block all write, update, and delete MCP operations globally (Read-Only)</label>
										<p class="description">Allows AI agents to read and analyze site data without making any modifications.</p>
									</td>
								</tr>
								<tr>
									<th scope="row">Application Passwords</th>
									<td>
										<label><input type="checkbox" id="set-app-pw" ${s.allow_app_passwords ? 'checked' : ''} /> Allow WordPress native Application Passwords (HTTP Basic Auth)</label>
									</td>
								</tr>
								<tr>
									<th scope="row">Draft-Only Policy</th>
									<td>
										<label><input type="checkbox" id="set-draft-only" ${s.enforce_draft_only ? 'checked' : ''} /> Force AI created posts and products to always be saved as <strong>Draft</strong></label>
										<p class="description">Prevents AI from publishing content directly to live site without manual review.</p>
									</td>
								</tr>
								<tr>
									<th scope="row">Two-Phase Dry-Run</th>
									<td>
										<label><input type="checkbox" id="set-dry-run" ${s.require_dry_run_for_bulk ? 'checked' : ''} /> Require Dry-Run preview &amp; confirmation token for bulk/critical tools</label>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-confirm-ttl">Confirmation Token TTL</label></th>
									<td>
										<input id="set-confirm-ttl" type="number" class="small-text" min="1" max="60" value="${esc(s.confirmation_ttl_minutes || 10)}" />
										<span>minutes validity for two-phase confirmation tokens</span>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-post-types">Allowed Post Types</label></th>
									<td>
										<input id="set-post-types" type="text" class="regular-text code" value="${esc(s.allowed_post_types || '')}" placeholder="e.g. post, page, product (leave empty for all)" />
										<p class="description">Restrict AI content tools to specific comma-separated post types.</p>
									</td>
								</tr>
								<tr>
									<th scope="row">Mutation Snapshots</th>
									<td>
										<label><input type="checkbox" id="set-snapshots" ${s.enable_snapshots ? 'checked' : ''} /> Capture pre-mutation state snapshots for 1-click Rollback</label>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-retention">Audit Log Retention</label></th>
									<td>
										<input id="set-retention" type="number" class="small-text" min="7" max="365" value="${esc(s.audit_retention_days || 90)}" />
										<span>days to retain audit history</span>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-snap-retention">Snapshot Retention &amp; Cap</label></th>
									<td>
										<input id="set-snap-retention" type="number" class="small-text" min="1" max="365" value="${esc(s.snapshot_retention_days || 30)}" />
										<span>days &nbsp;|&nbsp; Max stored:</span>
										<input id="set-max-snapshots" type="number" class="small-text" min="10" max="10000" value="${esc(s.max_snapshots_stored || 500)}" />
									</td>
								</tr>
								<tr>
									<th scope="row">PII Log Redaction</th>
									<td>
										<label><input type="checkbox" id="set-redact-pii" ${s.redact_pii_in_logs ? 'checked' : ''} /> Mask email addresses and phone numbers in audit log payloads</label>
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
									<th scope="row"><label for="set-global-ip">Global IP Allowlist</label></th>
									<td>
										<textarea id="set-global-ip" rows="3" class="large-text code" placeholder="Optional comma- or newline-separated allowed IP addresses">${esc(s.global_ip_allowlist || '')}</textarea>
										<p class="description">When configured, all incoming MCP calls must originate from these exact IP addresses.</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-cors">Allowed CORS Origins</label></th>
									<td>
										<input id="set-cors" type="text" class="regular-text code" value="${esc(s.allowed_cors_origins || '')}" placeholder="e.g. * or https://claude.ai" />
										<p class="description">Custom Access-Control-Allow-Origin header for browser or web-based AI clients.</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-alert-email">Security Alert Email</label></th>
									<td>
										<input id="set-alert-email" type="email" class="regular-text" value="${esc(s.security_alert_email || '')}" placeholder="admin@example.com" />
										<p class="description">Receives instant notifications for Tier 3/4 destructive events, rate limit spikes, or blocked IPs.</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-webhook-url">Security Webhook URL</label></th>
									<td>
										<input id="set-webhook-url" type="url" class="regular-text code" value="${esc(s.security_webhook_url || '')}" placeholder="https://hooks.slack.com/services/... or Discord/Telegram webhook" />
										<button type="button" class="button button-secondary" id="btn-test-alert" style="margin-left:6px;">Test Security Alert</button>
										<p class="description">Sends real-time JSON security alerts on critical events.</p>
									</td>
								</tr>
								<tr>
									<th scope="row">OAuth 2.1 + PKCE Server</th>
									<td>
										<label><input type="checkbox" id="set-oauth-enabled" ${s.oauth_enabled !== false ? 'checked' : ''} /> Enable OAuth 2.1 + PKCE &amp; Dynamic Client Registration</label>
										<div style="margin-top:6px;">
											<label for="set-oauth-ttl">Access Token TTL:</label>
											<input id="set-oauth-ttl" type="number" class="small-text" min="1" max="365" value="${esc(s.oauth_token_ttl_days || 30)}" />
											<span>days</span>
										</div>
									</td>
								</tr>
								<tr>
									<th scope="row">Outbound Event Webhooks</th>
									<td>
										<label><input type="checkbox" id="set-outbound-wh-enabled" ${s.outbound_webhooks_enabled ? 'checked' : ''} /> Enable signed Outbound Webhooks on WordPress/WooCommerce/MCP events</label>
										<div style="margin-top:8px;">
											<input id="set-outbound-wh-url" type="url" class="regular-text code" value="${esc(s.outbound_webhook_url || '')}" placeholder="https://agent.example.com/webhook" />
											<button type="button" class="button button-secondary" id="btn-test-outbound-wh" style="margin-left:6px;">Test Outbound Webhook</button>
										</div>
										<div style="margin-top:6px;">
											<input id="set-outbound-wh-secret" type="text" class="regular-text code" value="${esc(s.outbound_webhook_secret || '')}" placeholder="Optional HMAC-SHA256 signing secret" />
										</div>
										<div style="margin-top:6px; display:flex; gap:12px; flex-wrap:wrap;">
											${['wp_mcp_tool_executed', 'woo_new_order', 'wp_new_comment', 'wp_post_published'].map((ev) => `
												<label><input type="checkbox" class="set-outbound-wh-event" value="${ev}" ${whEvents.includes(ev) ? 'checked' : ''} /> <code>${ev}</code></label>
											`).join('')}
										</div>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-max-upload">Max AI Upload Size</label></th>
									<td>
										<input id="set-max-upload" type="number" class="small-text" min="1" max="100" value="${esc(s.max_upload_size_mb || 10)}" />
										<span>MB maximum file size for AI media sideloading</span>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="set-mime-types">Allowed MIME Types</label></th>
									<td>
										<input id="set-mime-types" type="text" class="regular-text code" value="${esc(s.allowed_mime_types || 'image/jpeg,image/png,image/webp,image/gif')}" />
										<p class="description">Comma-separated MIME types allowed for AI media uploads.</p>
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

			<div class="postbox" style="margin-top:16px;">
				<div class="postbox-header"><h2 class="hndle">Registered OAuth 2.1 Clients (${oauthClients.length})</h2></div>
				<div class="inside">
					${oauthClients.length ? `
						<table class="wp-list-table widefat fixed striped">
							<thead><tr><th>Client Name</th><th>Client ID</th><th>Redirect URIs</th><th>Action</th></tr></thead>
							<tbody>
								${oauthClients.map((c) => `
									<tr>
										<td>${esc(c.client_name || '')}</td>
										<td><code>${esc(c.client_id || '')}</code></td>
										<td><code>${esc((c.redirect_uris || []).join(', '))}</code></td>
										<td><button type="button" class="button button-small" data-revoke-oauth-client="${esc(c.client_id || '')}">Revoke</button></td>
									</tr>
								`).join('')}
							</tbody>
						</table>
					` : '<p class="description">No dynamic OAuth 2.1 clients registered yet.</p>'}
				</div>
			</div>

			<div class="postbox" style="margin-top:16px;">
				<div class="postbox-header"><h2 class="hndle">Settings Backup, Import &amp; Reset</h2></div>
				<div class="inside">
					<p style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
						<button type="button" class="button button-secondary" id="btn-export-settings">Export Settings (JSON)</button>
						<button type="button" class="button button-secondary" id="btn-reset-settings" style="color:#b32d2e; border-color:#b32d2e;">Reset to Defaults</button>
					</p>
					<div style="margin-top:10px;">
						<textarea id="import-settings-json" rows="3" class="large-text code" placeholder="Paste exported Rick MCP settings JSON here..."></textarea>
						<p><button type="button" class="button button-secondary" id="btn-import-settings">Import Settings JSON</button></p>
					</div>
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
					<h2 class="hndle">${isFa ? 'راهنمای کامل استفاده از RickMCP' : 'RickMCP Step-by-Step User Guide'}</h2>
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
										? 'در تب <strong>Quick Connect</strong> کلاینت مورد نظر خود (Claude، Codex یا Antigravity) را انتخاب کنید. کانفیگ آماده با ۱ کلیک قابل دانلود و کپی است:'
										: 'In the <strong>Quick Connect</strong> tab, select your target AI client (Claude, Codex, or Antigravity). Download the ready-to-use config or copy terminal commands with 1 click:'}
									<ul style="margin:6px 18px;">
										<li><strong>🟣 Claude (Desktop &amp; Code):</strong> ${isFa ? 'دانلود <code>claude_desktop_config.json</code> و قرار دادن در مسیر کلاینت، یا دستور ترمینال <code>claude mcp add</code>.' : 'Download <code>claude_desktop_config.json</code> into Claude desktop path, or run <code>claude mcp add</code>.'}</li>
										<li><strong>🔵 Codex (Cursor &amp; VS Code):</strong> ${isFa ? 'دانلود <code>mcp.json</code> و قرار دادن در پوشه <code>.cursor/</code> پروژه، یا کپی تنظیمات Streamable HTTP در تنظیمات Cursor.' : 'Download <code>mcp.json</code> into project <code>.cursor/</code> folder, or paste Streamable HTTP into Cursor Settings.'}</li>
										<li><strong>🌌 Antigravity (Google DeepMind):</strong> ${isFa ? 'دانلود <code>antigravity-mcp.json</code> یا اجرای اسکریپت خودکارسازی برای پوشه <code>~/.gemini/antigravity/mcp/</code>.' : 'Download <code>antigravity-mcp.json</code> into <code>~/.gemini/antigravity/mcp/</code> or run the 1-line auto-installer.'}</li>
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
						<strong>RickMCP</strong> is engineered by <strong><a href="${esc(author.url)}" target="_blank" rel="noopener noreferrer">${esc(author.name)}</a></strong> to connect WordPress &amp; WooCommerce sites natively to modern AI assistants using the official Model Context Protocol (MCP), while preserving full WordPress admin standards and security.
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
					RickMCP v${esc(state.data.version)} — Built for WordPress by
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

		root.querySelectorAll('[data-addon-cat]').forEach((el) => {
			el.addEventListener('click', (e) => {
				e.preventDefault();
				state.addonCategory = el.getAttribute('data-addon-cat') || 'all';
				render();
			});
		});

		const addonDetectedEl = document.getElementById('wp-mcp-addon-detected-only');
		if (addonDetectedEl) {
			addonDetectedEl.addEventListener('change', () => {
				state.addonOnlyDetected = addonDetectedEl.checked;
				render();
			});
		}

		const addonSearchEl = document.getElementById('wp-mcp-addon-search');
		if (addonSearchEl) {
			addonSearchEl.addEventListener('input', () => {
				state.addonSearch = addonSearchEl.value;
				const pos = addonSearchEl.selectionStart;
				render();
				const next = document.getElementById('wp-mcp-addon-search');
				if (next) {
					next.focus();
					if (typeof pos === 'number') next.setSelectionRange(pos, pos);
				}
			});
		}

		const toolSearchEl = document.getElementById('wp-mcp-tool-search');
		if (toolSearchEl) {
			toolSearchEl.addEventListener('input', () => {
				state.toolSearch = toolSearchEl.value;
				const q = state.toolSearch.toLowerCase();
				root.querySelectorAll('#wp-mcp-tools-tbody tr').forEach((row) => {
					const hay = row.getAttribute('data-tool-search') || '';
					row.style.display = (!q || hay.includes(q)) ? '' : 'none';
				});
			});
		}

		root.querySelectorAll('[data-client-tab]').forEach((btn) => {
			btn.addEventListener('click', () => {
				state.activeClient = btn.getAttribute('data-client-tab') || 'claude';
				render();
			});
		});

		root.querySelectorAll('[data-download-config]').forEach((btn) => {
			btn.addEventListener('click', () => {
				const client = btn.getAttribute('data-download-config') || state.activeClient || 'claude';
				const tokVal = state.newToken ? state.newToken.token : '';
				let filename = 'config.json';
				let content = '';

				if (client === 'claude') {
					filename = 'claude_desktop_config.json';
					content = getClaudeConfig(tokVal);
				} else if (client === 'codex') {
					filename = 'mcp.json';
					content = getCodexConfig(tokVal);
				} else if (client === 'antigravity') {
					filename = 'antigravity-mcp.json';
					content = getAntigravityConfig(tokVal);
				}

				downloadJsonFile(filename, content);
				state.notice = `${filename} downloaded successfully!`;
				state.noticeType = 'success';
				render();
			});
		});

		const quickTokenBtn = root.querySelector('[data-action="quick-generate-token"]');
		if (quickTokenBtn) {
			quickTokenBtn.addEventListener('click', async () => {
				const clientName = state.activeClient ? state.activeClient.toUpperCase() : 'AI';
				const res = await api('/admin/tokens', 'POST', {
					label: `${clientName} Quick Connect`,
					preset: 'full_admin',
					ttl_days: 90,
					allowed_ips: [],
				});
				state.newToken = res;
				state.notice = '1-Click Token generated and injected into all client configurations!';
				state.noticeType = 'success';
				await loadState();
			});
		}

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
				state.probeLoading = true;
				render();
				const t0 = performance.now();
				try {
					const res = await fetch(cfg.mcpUrl, { method: 'GET', credentials: 'same-origin' });
					const latency = Math.round(performance.now() - t0);
					const data = await res.json().catch(() => ({}));
					state.probeResult = {
						success: res.ok,
						status: res.status,
						latency,
						data,
					};
				} catch (err) {
					state.probeResult = {
						success: false,
						status: 0,
						latency: Math.round(performance.now() - t0),
						error: err.message,
					};
				}
				state.probeLoading = false;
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
				const selectedEvents = Array.from(document.querySelectorAll('.set-outbound-wh-event:checked')).map((el) => el.value);
				await api('/admin/settings', 'POST', {
					read_only_mode: document.getElementById('set-read-only').checked,
					allow_app_passwords: document.getElementById('set-app-pw').checked,
					enforce_draft_only: document.getElementById('set-draft-only').checked,
					require_dry_run_for_bulk: document.getElementById('set-dry-run').checked,
					confirmation_ttl_minutes: parseInt(document.getElementById('set-confirm-ttl').value, 10) || 10,
					allowed_post_types: (document.getElementById('set-post-types').value || '').trim(),
					enable_snapshots: document.getElementById('set-snapshots').checked,
					audit_retention_days: parseInt(document.getElementById('set-retention').value, 10) || 90,
					snapshot_retention_days: parseInt(document.getElementById('set-snap-retention').value, 10) || 30,
					max_snapshots_stored: parseInt(document.getElementById('set-max-snapshots').value, 10) || 500,
					redact_pii_in_logs: document.getElementById('set-redact-pii').checked,
					enable_dynamic_rest: document.getElementById('set-dyn-rest').checked,
					rate_limit_per_minute: parseInt(document.getElementById('set-rate').value, 10) || 120,
					global_ip_allowlist: (document.getElementById('set-global-ip').value || '').trim(),
					allowed_cors_origins: (document.getElementById('set-cors').value || '').trim(),
					security_alert_email: (document.getElementById('set-alert-email').value || '').trim(),
					security_webhook_url: (document.getElementById('set-webhook-url').value || '').trim(),
					oauth_enabled: document.getElementById('set-oauth-enabled').checked,
					oauth_token_ttl_days: parseInt(document.getElementById('set-oauth-ttl').value, 10) || 30,
					outbound_webhooks_enabled: document.getElementById('set-outbound-wh-enabled').checked,
					outbound_webhook_url: (document.getElementById('set-outbound-wh-url').value || '').trim(),
					outbound_webhook_secret: (document.getElementById('set-outbound-wh-secret').value || '').trim(),
					outbound_webhook_events: selectedEvents,
					max_upload_size_mb: parseInt(document.getElementById('set-max-upload').value, 10) || 10,
					allowed_mime_types: (document.getElementById('set-mime-types').value || '').trim(),
					delete_data_on_uninstall: document.getElementById('set-uninstall').checked,
				});
				state.notice = 'Security & guardrail settings saved successfully.';
				state.noticeType = 'success';
				await loadState();
			});
		}

		const btnTestAlert = document.getElementById('btn-test-alert');
		if (btnTestAlert) {
			btnTestAlert.addEventListener('click', async () => {
				try {
					await api('/admin/alerts/test', 'POST', {});
					state.notice = 'Test security alert dispatched.';
					state.noticeType = 'success';
				} catch (err) {
					state.notice = err.message || 'Failed to send test alert.';
					state.noticeType = 'error';
				}
				render();
			});
		}

		const btnTestOutbound = document.getElementById('btn-test-outbound-wh');
		if (btnTestOutbound) {
			btnTestOutbound.addEventListener('click', async () => {
				try {
					await api('/admin/webhooks/test', 'POST', {});
					state.notice = 'Test outbound webhook dispatched.';
					state.noticeType = 'success';
				} catch (err) {
					state.notice = err.message || 'Failed to dispatch outbound webhook.';
					state.noticeType = 'error';
				}
				render();
			});
		}

		root.querySelectorAll('[data-revoke-oauth-client]').forEach((btn) => {
			btn.addEventListener('click', async () => {
				await api('/admin/oauth/clients', 'DELETE', { client_id: btn.getAttribute('data-revoke-oauth-client') });
				state.notice = 'OAuth client revoked.';
				state.noticeType = 'success';
				await loadState();
			});
		});

		const btnExportSettings = document.getElementById('btn-export-settings');
		if (btnExportSettings) {
			btnExportSettings.addEventListener('click', async () => {
				const res = await api('/admin/settings/export', 'GET');
				downloadJsonFile('rickmcp-settings.json', JSON.stringify(res, null, 2));
				state.notice = 'Settings exported to rickmcp-settings.json.';
				state.noticeType = 'success';
				render();
			});
		}

		const btnImportSettings = document.getElementById('btn-import-settings');
		if (btnImportSettings) {
			btnImportSettings.addEventListener('click', async () => {
				const raw = (document.getElementById('import-settings-json').value || '').trim();
				if (!raw) return;
				try {
					const parsed = JSON.parse(raw);
					await api('/admin/settings/import', 'POST', parsed);
					state.notice = 'Settings imported successfully.';
					state.noticeType = 'success';
					await loadState();
				} catch (err) {
					state.notice = err.message || 'Invalid settings JSON.';
					state.noticeType = 'error';
					render();
				}
			});
		}

		const btnResetSettings = document.getElementById('btn-reset-settings');
		if (btnResetSettings) {
			btnResetSettings.addEventListener('click', async () => {
				await api('/admin/settings/reset', 'POST', {});
				state.notice = 'Settings reset to defaults.';
				state.noticeType = 'success';
				await loadState();
			});
		}

		const btnExportCsv = document.getElementById('btn-export-csv');
		if (btnExportCsv) {
			btnExportCsv.addEventListener('click', async () => {
				const res = await api('/admin/audit/export?format=csv', 'GET');
				if (res && res.content) {
					const blob = new Blob([res.content], { type: 'text/csv;charset=utf-8;' });
					const link = document.createElement('a');
					link.href = URL.createObjectURL(blob);
					link.download = res.filename || 'wp-mcp-audit.csv';
					link.click();
					URL.revokeObjectURL(link.href);
				}
			});
		}

		const btnExportJson = document.getElementById('btn-export-json');
		if (btnExportJson) {
			btnExportJson.addEventListener('click', async () => {
				const res = await api('/admin/audit/export?format=json', 'GET');
				if (res && res.logs) {
					const blob = new Blob([JSON.stringify(res.logs, null, 2)], { type: 'application/json' });
					const link = document.createElement('a');
					link.href = URL.createObjectURL(blob);
					link.download = `wp-mcp-audit-${new Date().toISOString().slice(0, 10)}.json`;
					link.click();
					URL.revokeObjectURL(link.href);
				}
			});
		}

		const btnPruneSnapshots = document.getElementById('btn-prune-snapshots');
		if (btnPruneSnapshots) {
			btnPruneSnapshots.addEventListener('click', async () => {
				if (!confirm('Are you sure you want to prune snapshots older than 30 days? Audit log event rows will be preserved.')) {
					return;
				}
				const res = await api('/admin/audit/prune-snapshots', 'POST', { days: 30 });
				state.notice = res.message || 'Snapshots pruned successfully.';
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
	}

	loadState().catch((err) => {
		root.innerHTML = `<div class="notice notice-error"><p>RickMCP Error: ${esc(err.message)}</p></div>`;
	});
})();
