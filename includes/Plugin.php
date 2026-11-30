<?php
/**
 * Main plugin container and lifecycle orchestrator.
 *
 * @package WpMcp
 */

namespace WpMcp;

use WpMcp\Addons\AddonManager;
use WpMcp\Admin\AdminPage;
use WpMcp\Audit\AuditLogger;
use WpMcp\Audit\SnapshotManager;
use WpMcp\Cli\Commands;
use WpMcp\Events\WebhookDispatcher;
use WpMcp\Mcp\Registry;
use WpMcp\Mcp\RestController;
use WpMcp\Mcp\Server;
use WpMcp\Modules\AbilitiesBridgeModule;
use WpMcp\Modules\ContentModule;
use WpMcp\Modules\DiscoveryModule;
use WpMcp\Modules\MediaModule;
use WpMcp\Modules\ModuleInterface;
use WpMcp\Modules\MultisiteModule;
use WpMcp\Modules\NavigationModule;
use WpMcp\Modules\PluginsModule;
use WpMcp\Modules\SeoModule;
use WpMcp\Modules\SystemModule;
use WpMcp\Modules\UsersModule;
use WpMcp\Modules\WooCommerceModule;
use WpMcp\Security\Authenticator;
use WpMcp\Security\ConfirmationManager;
use WpMcp\Security\Guard;
use WpMcp\Security\OAuthServer;
use WpMcp\Security\RateLimiter;
use WpMcp\Security\TokenManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton orchestrator wiring all RickMCP services and modules.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Whether init() has already executed.
	 */
	private bool $initialized = false;

	private TokenManager $token_manager;
	private RateLimiter $rate_limiter;
	private Authenticator $authenticator;
	private ConfirmationManager $confirmation_manager;
	private SnapshotManager $snapshot_manager;
	private AuditLogger $audit_logger;
	private Guard $guard;
	private Registry $registry;
	private AddonManager $addon_manager;
	private OAuthServer $oauth_server;
	private Server $server;
	private RestController $rest_controller;
	private AdminPage $admin_page;
	private WebhookDispatcher $webhook_dispatcher;

	/**
	 * Registered module instances.
	 *
	 * @var ModuleInterface[]
	 */
	private array $modules = [];

	/**
	 * Retrieve singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Reset singleton (for automated testing only).
	 */
	public static function reset(): void {
		self::$instance = null;
	}

	/**
	 * Wire services and register WordPress hooks.
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$this->token_manager        = new TokenManager();
		$this->rate_limiter         = new RateLimiter();
		$this->authenticator        = new Authenticator( $this->token_manager );
		$this->confirmation_manager = new ConfirmationManager();
		$this->snapshot_manager     = new SnapshotManager();
		$this->audit_logger         = new AuditLogger( $this->snapshot_manager );
		$this->guard                = new Guard( $this->confirmation_manager );
		$this->registry             = new Registry();
		$this->addon_manager        = new AddonManager();
		$this->oauth_server         = new OAuthServer( $this->token_manager );
		$this->webhook_dispatcher   = new WebhookDispatcher();

		$this->server = new Server(
			$this->registry,
			$this->guard,
			$this->audit_logger,
			$this->snapshot_manager
		);

		$this->rest_controller = new RestController(
			$this->server,
			$this->authenticator,
			$this->rate_limiter,
			$this->token_manager,
			$this->audit_logger,
			$this->snapshot_manager,
			$this->addon_manager
		);

		$this->admin_page = new AdminPage(
			$this->registry,
			$this->token_manager,
			$this->audit_logger
		);

		$this->register_default_modules();

		$this->oauth_server->register_hooks();
		$this->webhook_dispatcher->register_hooks();

		add_action( 'rest_api_init', [ $this->rest_controller, 'register_routes' ] );
		add_action( 'init', [ $this, 'boot_registry' ], 99 );
		add_action( 'wp_mcp_cleanup_audit_logs', [ $this->audit_logger, 'cleanup_expired_logs' ] );

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\\WP_CLI' ) ) {
			\WP_CLI::add_command( 'mcp', Commands::class );
		}

		if ( is_admin() ) {
			$this->admin_page->register_hooks();
		}
	}

	/**
	 * Load settings merged with safe defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$defaults = Activator::default_settings();
		$stored   = get_option( 'wp_mcp_settings', [] );

		if ( ! is_array( $stored ) ) {
			$stored = [];
		}

		$merged                    = array_merge( $defaults, $stored );
		$merged['enabled_modules'] = array_merge(
			$defaults['enabled_modules'],
			is_array( $stored['enabled_modules'] ?? null ) ? $stored['enabled_modules'] : []
		);

		return $merged;
	}

	/**
	 * Check whether the emergency kill switch is engaged.
	 */
	public static function is_kill_switch_active(): bool {
		return '1' === (string) get_option( 'wp_mcp_kill_switch', '0' );
	}

	/**
	 * Check whether a specific module is enabled.
	 */
	public static function is_module_enabled( string $module_id ): bool {
		$settings = self::get_settings();
		return ! empty( $settings['enabled_modules'][ $module_id ] );
	}

	/**
	 * Register built-in modules and trigger third-party module discovery.
	 */
	private function register_default_modules(): void {
		$this->modules = [
			new ContentModule(),
			new MediaModule(),
			new NavigationModule(),
			new WooCommerceModule(),
			new SeoModule(),
			new UsersModule(),
			new SystemModule(),
			new PluginsModule(),
			new DiscoveryModule(),
			new AbilitiesBridgeModule(),
			new MultisiteModule(),
		];

		/**
		 * Filter the list of module instances loaded by RickMCP.
		 *
		 * @param ModuleInterface[] $modules Registered modules.
		 */
		$this->modules = apply_filters( 'wp_mcp_modules', $this->modules );
	}

	/**
	 * Populate tools, resources, and prompts after all CPTs and plugins are registered.
	 */
	public function boot_registry(): void {
		$this->registry->clear();

		foreach ( $this->modules as $module ) {
			if ( $module->is_available() ) {
				$module->register( $this->registry );
			}
		}

		if ( self::is_module_enabled( 'addons' ) ) {
			$this->addon_manager->boot_active_addons( $this->registry );
		}

		/**
		 * Allow third-party plugins and themes to register custom MCP tools.
		 *
		 * @param Registry $registry The central MCP registry.
		 */
		do_action( 'wp_mcp_register_tools', $this->registry );

		/**
		 * Allow third-party plugins and themes to register custom MCP resources.
		 *
		 * @param Registry $registry The central MCP registry.
		 */
		do_action( 'wp_mcp_register_resources', $this->registry );

		/**
		 * Allow third-party plugins and themes to register custom MCP prompts.
		 *
		 * @param Registry $registry The central MCP registry.
		 */
		do_action( 'wp_mcp_register_prompts', $this->registry );
	}

	public function get_registry(): Registry {
		return $this->registry;
	}

	public function get_server(): Server {
		return $this->server;
	}

	public function get_token_manager(): TokenManager {
		return $this->token_manager;
	}

	public function get_authenticator(): Authenticator {
		return $this->authenticator;
	}

	public function get_audit_logger(): AuditLogger {
		return $this->audit_logger;
	}

	public function get_snapshot_manager(): SnapshotManager {
		return $this->snapshot_manager;
	}

	public function get_rest_controller(): RestController {
		return $this->rest_controller;
	}

	public function get_confirmation_manager(): ConfirmationManager {
		return $this->confirmation_manager;
	}

	public function get_rate_limiter(): RateLimiter {
		return $this->rate_limiter;
	}

	public function get_addon_manager(): AddonManager {
		return $this->addon_manager;
	}

	public function get_oauth_server(): OAuthServer {
		return $this->oauth_server;
	}

	public function get_webhook_dispatcher(): WebhookDispatcher {
		return $this->webhook_dispatcher;
	}

	/**
	 * Send high-priority security alert via email and/or webhook.
	 *
	 * @param string $title   Alert title.
	 * @param string $details Detailed event description or context.
	 */
	public static function send_security_alert( string $title, string $details ): void {
		$settings = self::get_settings();
		$email    = trim( (string) ( $settings['security_alert_email'] ?? '' ) );
		$webhook  = trim( (string) ( $settings['security_webhook_url'] ?? '' ) );

		if ( '' !== $email && is_email( $email ) && function_exists( 'wp_mail' ) ) {
			$site_name = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : 'WordPress';
			$subject   = sprintf( '[%s Security Alert] %s', $site_name, $title );
			$body      = $title . "\n\n" . $details . "\n\nTime: " . gmdate( 'Y-m-d H:i:s' ) . ' UTC';
			wp_mail( $email, $subject, $body );
		}

		if ( '' !== $webhook && function_exists( 'wp_remote_post' ) ) {
			$site_name = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : 'WordPress';
			$site_url  = function_exists( 'home_url' ) ? home_url() : '';
			wp_remote_post(
				$webhook,
				[
					'timeout' => 5,
					'headers' => [ 'Content-Type' => 'application/json' ],
					'body'    => (string) wp_json_encode(
						[
							'event'     => 'rickmcp_security_alert',
							'site'      => $site_name,
							'site_url'  => $site_url,
							'title'     => $title,
							'details'   => $details,
							'timestamp' => gmdate( 'c' ),
						]
					),
				]
			);
		}
	}
}
