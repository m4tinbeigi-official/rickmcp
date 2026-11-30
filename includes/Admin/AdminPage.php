<?php
/**
 * WordPress Admin Dashboard page, asset loader, and full i18n localization.
 *
 * @package WpMcp\Admin
 */

namespace WpMcp\Admin;

use WpMcp\Audit\AuditLogger;
use WpMcp\Mcp\Registry;
use WpMcp\Mcp\RestController;
use WpMcp\Security\TokenManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the native WordPress Admin UI screen, localized UI strings, and plugin row links.
 */
class AdminPage {

	public const AUTHOR_NAME      = 'Rick Sanchez';
	public const AUTHOR_URL       = 'https://ricksanchez.ir';
	public const SOCIAL_X         = 'https://x.com/m4tinbeigi';
	public const SOCIAL_INSTAGRAM = 'https://instagram.com/m4tinbeigi';
	public const SOCIAL_LINKEDIN  = 'https://linkedin.com/in/matinbeigi';

	private Registry $registry;
	private TokenManager $token_manager;
	private AuditLogger $audit_logger;

	public function __construct( Registry $registry, TokenManager $token_manager, AuditLogger $audit_logger ) {
		$this->registry      = $registry;
		$this->token_manager = $token_manager;
		$this->audit_logger  = $audit_logger;
	}

	/**
	 * Hook into WordPress admin menus, scripts, and plugin meta links.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', [ $this, 'add_menu_page' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_filter( 'plugin_row_meta', [ $this, 'add_plugin_row_meta' ], 10, 2 );
		add_filter( 'plugin_action_links_' . WP_MCP_BASENAME, [ $this, 'add_plugin_action_links' ] );
	}

	/**
	 * Register RickMCP top-level admin menu using native WordPress icon and position.
	 */
	public function add_menu_page(): void {
		add_menu_page(
			__( 'Rick MCP', 'rickmcp' ),
			__( 'Rick MCP', 'rickmcp' ),
			'manage_options',
			'rickmcp',
			[ $this, 'render_page' ],
			'dashicons-rest-api',
			58
		);
	}

	/**
	 * Add quick Settings link on the WordPress Plugins list table.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function add_plugin_action_links( array $links ): array {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=rickmcp' ) ),
			esc_html__( 'Settings', 'rickmcp' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Add author & social links in the WordPress Plugins screen row meta.
	 *
	 * @param string[] $links Existing meta links.
	 * @param string   $file  Plugin basename.
	 * @return string[]
	 */
	public function add_plugin_row_meta( array $links, string $file ): array {
		if ( WP_MCP_BASENAME !== $file ) {
			return $links;
		}

		$links[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( self::AUTHOR_URL ), esc_html__( 'Author Website', 'rickmcp' ) );
		$links[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">X</a>', esc_url( self::SOCIAL_X ) );
		$links[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">Instagram</a>', esc_url( self::SOCIAL_INSTAGRAM ) );
		$links[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">LinkedIn</a>', esc_url( self::SOCIAL_LINKEDIN ) );

		return $links;
	}

	/**
	 * Enqueue CSS/JS exclusively on the RickMCP admin screen.
	 *
	 * @param string $hook_suffix Current admin hook suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_rickmcp' !== $hook_suffix && 'toplevel_page_wp-mcp' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'wp-mcp-admin',
			WP_MCP_URL . 'assets/css/admin.css',
			[ 'dashicons' ],
			WP_MCP_VERSION
		);

		wp_enqueue_script(
			'wp-mcp-admin',
			WP_MCP_URL . 'assets/js/admin.js',
			[],
			WP_MCP_VERSION,
			true
		);

		wp_localize_script(
			'wp-mcp-admin',
			'wpMcpAdminConfig',
			[
				'restUrl'  => esc_url_raw( rest_url( RestController::NAMESPACE ) ),
				'mcpUrl'   => esc_url_raw( rest_url( RestController::NAMESPACE . '/mcp' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'siteName' => get_bloginfo( 'name' ),
				'homeUrl'  => esc_url_raw( home_url() ),
				'isRtl'    => is_rtl(),
				'version'  => WP_MCP_VERSION,
				'author'   => [
					'name'      => self::AUTHOR_NAME,
					'url'       => self::AUTHOR_URL,
					'x'         => self::SOCIAL_X,
					'instagram' => self::SOCIAL_INSTAGRAM,
					'linkedin'  => self::SOCIAL_LINKEDIN,
				],
				'i18n'     => self::get_i18n_strings(),
			]
		);
	}

	/**
	 * Translatable UI string dictionary consumed by assets/js/admin.js.
	 *
	 * @return array<string, string>
	 */
	public static function get_i18n_strings(): array {
		return [
			'tabConnect'          => __( 'Quick Connect', 'rickmcp' ),
			'tabGuide'            => __( 'User Guide', 'rickmcp' ),
			'tabAddons'           => __( 'Plugin Add-ons', 'rickmcp' ),
			'tabModules'          => __( 'Modules & Tools', 'rickmcp' ),
			'tabAudit'            => __( 'Audit Log & Rollback', 'rickmcp' ),
			'tabPlayground'       => __( 'Playground', 'rickmcp' ),
			'tabSettings'         => __( 'Security Settings', 'rickmcp' ),
			'tabAbout'            => __( 'About Author', 'rickmcp' ),
			'killSwitchEngage'    => __( 'Emergency Kill Switch', 'rickmcp' ),
			'killSwitchResume'    => __( 'Resume AI Connections', 'rickmcp' ),
			'killSwitchActiveMsg' => __( 'Emergency Kill Switch is ACTIVE: All incoming MCP requests are suspended (HTTP 503).', 'rickmcp' ),
			'serverStatus'        => __( 'Server Status', 'rickmcp' ),
			'usageAnalytics'      => __( 'Usage Analytics', 'rickmcp' ),
			'aboutAuthor'         => __( 'About the Author', 'rickmcp' ),
			'generateToken'       => __( 'Generate Token', 'rickmcp' ),
			'issuedTokens'        => __( 'Issued Tokens', 'rickmcp' ),
			'saveChanges'         => __( 'Save Changes', 'rickmcp' ),
			'saveSettings'        => __( 'Save Settings', 'rickmcp' ),
			'runTool'             => __( 'Run Tool', 'rickmcp' ),
			'rollback'            => __( 'Rollback', 'rickmcp' ),
			'restored'            => __( 'Restored', 'rickmcp' ),
			'activate'            => __( 'Activate', 'rickmcp' ),
			'deactivate'          => __( 'Deactivate', 'rickmcp' ),
			'deleteAddon'         => __( 'Delete Add-on', 'rickmcp' ),
			'installNow'          => __( 'Install Now', 'rickmcp' ),
			'copied'              => __( 'Copied to clipboard.', 'rickmcp' ),
			'totalCalls'          => __( 'Total Calls', 'rickmcp' ),
			'successCalls'        => __( 'Successful', 'rickmcp' ),
			'deniedCalls'         => __( 'Blocked / Denied', 'rickmcp' ),
			'rollbacksCount'      => __( 'Rollbacks', 'rickmcp' ),
			'topTools'            => __( 'Top Tools', 'rickmcp' ),
			'exportCsv'           => __( 'Export CSV', 'rickmcp' ),
			'exportJson'          => __( 'Export JSON', 'rickmcp' ),
			'pruneSnapshots'      => __( 'Prune Snapshots', 'rickmcp' ),
			'pruned'              => __( 'Snapshots pruned successfully.', 'rickmcp' ),
			'draftOnlyPolicy'     => __( 'Enforce Draft-Only Policy', 'rickmcp' ),
			'globalIpAllowlist'   => __( 'Global IP Allowlist', 'rickmcp' ),
			'corsOrigins'         => __( 'Allowed CORS Origins', 'rickmcp' ),
			'alertEmail'          => __( 'Security Alert Email', 'rickmcp' ),
			'webhookUrl'          => __( 'Security Webhook URL', 'rickmcp' ),
			'confirmTtl'          => __( 'Confirmation Token TTL (Minutes)', 'rickmcp' ),
			'retentionDays'       => __( 'Audit Retention (Days)', 'rickmcp' ),
			'maxUploadSize'       => __( 'Max Upload Size (MB)', 'rickmcp' ),
			'allowedMimeTypes'    => __( 'Allowed MIME Types', 'rickmcp' ),
			'clientConnectTitle'  => __( 'AI Client Connection Hub', 'rickmcp' ),
			'clientClaude'        => __( 'Claude (Anthropic)', 'rickmcp' ),
			'clientCodex'         => __( 'Codex (Cursor / VS Code)', 'rickmcp' ),
			'clientAntigravity'   => __( 'Antigravity (Google DeepMind)', 'rickmcp' ),
			'downloadConfig'      => __( 'Download Config File', 'rickmcp' ),
			'copyConfigJson'      => __( 'Copy Config JSON', 'rickmcp' ),
			'copyCliCommand'      => __( 'Copy Terminal Command', 'rickmcp' ),
			'quickGenerateToken'  => __( '⚡ 1-Click Generate Token & Connect', 'rickmcp' ),
			'testConnection'      => __( 'Test Live Connection', 'rickmcp' ),
			'configLocation'      => __( 'Config File Location', 'rickmcp' ),
			'testingConnection'   => __( 'Testing endpoint...', 'rickmcp' ),
			'connectionReady'     => __( 'Endpoint ready & verified!', 'rickmcp' ),
		];
	}

	/**
	 * Render native WordPress admin page container.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access Rick MCP.', 'rickmcp' ) );
		}
		?>
		<div class="wrap wp-mcp-wrap">
			<div id="wp-mcp-admin-root">
				<h1 class="wp-heading-inline">
					<span class="dashicons dashicons-rest-api" aria-hidden="true"></span>
					<?php esc_html_e( 'Rick MCP', 'rickmcp' ); ?>
				</h1>
				<hr class="wp-header-end" />
				<p><?php esc_html_e( 'Loading Rick MCP...', 'rickmcp' ); ?></p>
			</div>
		</div>
		<?php
	}
}
