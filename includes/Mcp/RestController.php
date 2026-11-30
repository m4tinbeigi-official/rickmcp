<?php
/**
 * WordPress REST API Controller exposing Streamable HTTP, SSE, and Admin endpoints.
 *
 * @package WpMcp\Mcp
 */

namespace WpMcp\Mcp;

use WpMcp\Activator;
use WpMcp\Addons\AddonManager;
use WpMcp\Audit\AuditLogger;
use WpMcp\Audit\SnapshotManager;
use WpMcp\Plugin;
use WpMcp\Security\Authenticator;
use WpMcp\Security\RateLimiter;
use WpMcp\Security\TokenManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers REST endpoints for MCP clients and the WP-MCP Admin UI.
 */
class RestController {

	public const NAMESPACE = 'wp-mcp/v1';

	private Server $server;
	private Authenticator $authenticator;
	private RateLimiter $rate_limiter;
	private TokenManager $token_manager;
	private AuditLogger $audit_logger;
	private SnapshotManager $snapshot_manager;
	private AddonManager $addon_manager;

	/**
	 * Holds latest authenticated caller context for the active request.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $current_auth_context = null;

	public function __construct(
		Server $server,
		Authenticator $authenticator,
		RateLimiter $rate_limiter,
		TokenManager $token_manager,
		AuditLogger $audit_logger,
		SnapshotManager $snapshot_manager,
		?AddonManager $addon_manager = null
	) {
		$this->server           = $server;
		$this->authenticator    = $authenticator;
		$this->rate_limiter     = $rate_limiter;
		$this->token_manager    = $token_manager;
		$this->audit_logger     = $audit_logger;
		$this->snapshot_manager = $snapshot_manager;
		$this->addon_manager    = $addon_manager ?? new AddonManager();
	}

	/**
	 * Register all REST routes on rest_api_init.
	 */
	public function register_routes(): void {
		// 1. Primary Streamable HTTP MCP Endpoint (POST & GET).
		register_rest_route(
			self::NAMESPACE,
			'/mcp',
			[
				[
					'methods'             => 'POST, GET, DELETE',
					'callback'            => [ $this, 'handle_streamable_http' ],
					'permission_callback' => [ $this, 'permission_mcp_request' ],
				],
			]
		);

		// 2. Legacy SSE Handshake Endpoint.
		register_rest_route(
			self::NAMESPACE,
			'/sse',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_sse_connect' ],
				'permission_callback' => [ $this, 'permission_mcp_request' ],
			]
		);

		// 3. Legacy SSE Messages Endpoint.
		register_rest_route(
			self::NAMESPACE,
			'/messages',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_sse_message' ],
				'permission_callback' => [ $this, 'permission_mcp_request' ],
			]
		);

		// 4. Admin Dashboard REST Endpoints (Strict manage_options + REST Nonce).
		register_rest_route(
			self::NAMESPACE,
			'/admin/state',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_admin_state' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/tokens',
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'handle_admin_create_token' ],
					'permission_callback' => [ $this, 'permission_admin_only' ],
				],
				[
					'methods'             => 'DELETE',
					'callback'            => [ $this, 'handle_admin_revoke_token' ],
					'permission_callback' => [ $this, 'permission_admin_only' ],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/settings',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_save_settings' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/kill-switch',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_kill_switch' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/rollback',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_rollback' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/playground',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_playground' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/addons/toggle',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_addon_toggle' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/addons/install',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_addon_install' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/addons/uninstall',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_addon_uninstall' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/addons/upload',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_addon_upload' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);
	}

	/**
	 * Permission callback for MCP transport endpoints.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return bool|\WP_Error
	 */
	public function permission_mcp_request( \WP_REST_Request $request ) {
		if ( Plugin::is_kill_switch_active() ) {
			return new \WP_Error(
				'wp_mcp_kill_switch_active',
				__( 'WP-MCP emergency kill switch is active. All AI connections are suspended.', 'wp-mcp' ),
				[ 'status' => 503 ]
			);
		}

		$auth = $this->authenticator->authenticate( $request );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$rate = $this->rate_limiter->check_and_increment( $auth );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		$this->current_auth_context = $auth;

		return true;
	}

	/**
	 * Permission callback for WP-MCP Admin UI REST calls.
	 */
	public function permission_admin_only(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Streamable HTTP endpoint (/wp-json/wp-mcp/v1/mcp).
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_streamable_http( \WP_REST_Request $request ): \WP_REST_Response {
		$method     = strtoupper( $request->get_method() );
		$session_id = sanitize_text_field( (string) $request->get_header( 'mcp-session-id' ) );

		if ( 'DELETE' === $method ) {
			if ( '' !== $session_id ) {
				delete_transient( 'wp_mcp_sess_' . md5( $session_id ) );
			}
			return new \WP_REST_Response( [ 'closed' => true ], 200 );
		}

		if ( 'GET' === $method ) {
			// Lightweight capability probe / server info for HTTP GET clients.
			return new \WP_REST_Response(
				[
					'name'            => 'wp-mcp',
					'version'         => WP_MCP_VERSION,
					'protocolVersion' => Server::PROTOCOL_VERSION,
					'transport'       => 'streamable-http',
					'status'          => 'ready',
				],
				200
			);
		}

		$body    = $request->get_json_params();
		$raw     = $request->get_body();
		$payload = ! empty( $body ) ? $body : json_decode( $raw, true );

		$auth_context = $this->current_auth_context ?? [];
		$response     = $this->server->handle_payload( $payload, $auth_context );

		if ( null === $response ) {
			return new \WP_REST_Response( null, 202 );
		}

		if ( '' === $session_id && is_array( $payload ) && 'initialize' === ( $payload['method'] ?? '' ) ) {
			$session_id = 'wpmcp_' . wp_generate_uuid4();
			set_transient( 'wp_mcp_sess_' . md5( $session_id ), $auth_context['user_id'] ?? 0, DAY_IN_SECONDS );
		}

		$rest_response = new \WP_REST_Response( $response, 200 );
		if ( '' !== $session_id ) {
			$rest_response->header( 'Mcp-Session-Id', $session_id );
		}

		return $rest_response;
	}

	/**
	 * Legacy SSE stream endpoint (/wp-json/wp-mcp/v1/sse).
	 */
	public function handle_sse_connect(): void {
		$session_id = 'sse_' . wp_generate_uuid4();
		$msg_url    = add_query_arg(
			'sessionId',
			$session_id,
			rest_url( self::NAMESPACE . '/messages' )
		);

		set_transient( 'wp_mcp_sse_q_' . md5( $session_id ), [], 300 );

		header( 'Content-Type: text/event-stream; charset=utf-8' );
		header( 'Cache-Control: no-cache, no-transform' );
		header( 'Connection: keep-alive' );
		header( 'X-Accel-Buffering: no' );

		echo "event: endpoint\n";
		echo 'data: ' . esc_url_raw( $msg_url ) . "\n\n";
		if ( ob_get_level() > 0 ) {
			@ob_flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		flush();

		// Short-lived SSE poll loop safe for PHP-FPM hosts (max ~15s per connection).
		$iterations = 0;
		while ( $iterations < 30 && ! connection_aborted() ) {
			$queue_key = 'wp_mcp_sse_q_' . md5( $session_id );
			$queue     = get_transient( $queue_key );
			if ( is_array( $queue ) && ! empty( $queue ) ) {
				delete_transient( $queue_key );
				foreach ( $queue as $event_payload ) {
					echo "event: message\n";
					echo 'data: ' . wp_json_encode( $event_payload ) . "\n\n";
				}
				if ( ob_get_level() > 0 ) {
					@ob_flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				flush();
			}
			usleep( 500000 );
			++$iterations;
		}
		exit;
	}

	/**
	 * Legacy SSE messages endpoint (/wp-json/wp-mcp/v1/messages).
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_sse_message( \WP_REST_Request $request ): \WP_REST_Response {
		$session_id = sanitize_text_field( (string) $request->get_param( 'sessionId' ) );
		$payload    = $request->get_json_params() ?: json_decode( $request->get_body(), true );
		$response   = $this->server->handle_payload( $payload, $this->current_auth_context ?? [] );

		if ( null !== $response && '' !== $session_id ) {
			$queue_key = 'wp_mcp_sse_q_' . md5( $session_id );
			$queue     = get_transient( $queue_key );
			if ( ! is_array( $queue ) ) {
				$queue = [];
			}
			$queue[] = $response;
			set_transient( $queue_key, $queue, 300 );
		}

		return new \WP_REST_Response( $response ?? [ 'accepted' => true ], 202 );
	}

	/**
	 * Admin dashboard bootstrap payload.
	 */
	public function handle_admin_state(): \WP_REST_Response {
		$settings       = Plugin::get_settings();
		$registry       = Plugin::instance()->get_registry();
		$all_map        = $registry->get_all_tools();
		$visible_tools  = $registry->get_visible_tools_for_mcp( [ 'scopes' => [ '*' ] ] );
		$tools          = [];

		foreach ( $visible_tools as $vt ) {
			$meta    = $all_map[ $vt['name'] ] ?? [];
			$tools[] = [
				'name'        => $vt['name'],
				'title'       => $meta['title'] ?? $vt['name'],
				'description' => $vt['description'],
				'module'      => $meta['module'] ?? 'core',
				'risk_tier'   => $meta['risk_tier'] ?? 'safe',
				'capability'  => $meta['capability'] ?? 'manage_options',
				'enabled'     => true,
				'inputSchema' => $vt['inputSchema'],
			];
		}

		$all_registered = [];
		foreach ( $all_map as $tool ) {
			$all_registered[] = [
				'name'        => $tool['name'],
				'title'       => $tool['title'],
				'description' => $tool['description'],
				'module'      => $tool['module'],
				'risk_tier'   => $tool['risk_tier'],
				'capability'  => $tool['capability'],
			];
		}

		return new \WP_REST_Response(
			[
				'version'          => WP_MCP_VERSION,
				'mcp_endpoint'     => rest_url( self::NAMESPACE . '/mcp' ),
				'sse_endpoint'     => rest_url( self::NAMESPACE . '/sse' ),
				'kill_switch'      => Plugin::is_kill_switch_active(),
				'woocommerce'      => class_exists( 'WooCommerce' ),
				'is_multisite'     => function_exists( 'is_multisite' ) && is_multisite(),
				'oauth_metadata'   => Plugin::instance()->get_oauth_server()->get_metadata(),
				'usage_stats'      => $this->audit_logger->get_usage_stats(),
				'settings'         => $settings,
				'tokens'           => $this->token_manager->list_tokens(),
				'presets'          => TokenManager::PRESETS,
				'addons'           => $this->addon_manager->list_addons(),
				'active_tools'     => $tools,
				'registered_tools' => $all_registered,
				'audit_logs'       => $this->audit_logger->get_logs( 50 ),
			],
			200
		);
	}

	/**
	 * Admin REST: create scoped API token.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_create_token( \WP_REST_Request $request ): \WP_REST_Response {
		$params      = $request->get_json_params() ?: [];
		$label       = sanitize_text_field( (string) ( $params['label'] ?? 'AI Client' ) );
		$preset      = sanitize_key( (string) ( $params['preset'] ?? '' ) );
		$scopes      = TokenManager::PRESETS[ $preset ] ?? ( is_array( $params['scopes'] ?? null ) ? $params['scopes'] : [ 'read' ] );
		$allowed_ips = is_array( $params['allowed_ips'] ?? null ) ? $params['allowed_ips'] : [];
		$ttl_days    = isset( $params['ttl_days'] ) && (int) $params['ttl_days'] > 0 ? (int) $params['ttl_days'] : null;

		$result = $this->token_manager->create_token(
			get_current_user_id(),
			$label,
			$scopes,
			$allowed_ips,
			$ttl_days
		);

		if ( is_wp_error( $result ) ) {
			return new \WP_REST_Response( [ 'error' => $result->get_error_message() ], 400 );
		}

		return new \WP_REST_Response( $result, 201 );
	}

	/**
	 * Admin REST: revoke token.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_revoke_token( \WP_REST_Request $request ): \WP_REST_Response {
		$params   = $request->get_json_params() ?: [];
		$token_id = absint( $params['id'] ?? $request->get_param( 'id' ) );

		if ( $token_id <= 0 || ! $this->token_manager->revoke_token( $token_id ) ) {
			return new \WP_REST_Response( [ 'error' => __( 'Could not revoke token.', 'wp-mcp' ) ], 404 );
		}

		return new \WP_REST_Response( [ 'revoked' => true, 'id' => $token_id ], 200 );
	}

	/**
	 * Admin REST: save plugin settings.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_save_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$params   = $request->get_json_params() ?: [];
		$defaults = Activator::default_settings();
		$current  = Plugin::get_settings();

		if ( is_array( $params['enabled_modules'] ?? null ) ) {
			foreach ( $defaults['enabled_modules'] as $mod => $default_val ) {
				if ( array_key_exists( $mod, $params['enabled_modules'] ) ) {
					$current['enabled_modules'][ $mod ] = (bool) $params['enabled_modules'][ $mod ];
				}
			}
		}

		if ( is_array( $params['disabled_tools'] ?? null ) ) {
			$current['disabled_tools'] = array_values( array_unique( array_map( 'sanitize_key', $params['disabled_tools'] ) ) );
		}

		foreach ( [ 'allow_app_passwords', 'require_dry_run_for_bulk', 'enable_dynamic_rest', 'enable_snapshots', 'delete_data_on_uninstall' ] as $bool_key ) {
			if ( array_key_exists( $bool_key, $params ) ) {
				$current[ $bool_key ] = (bool) $params[ $bool_key ];
			}
		}

		if ( isset( $params['rate_limit_per_minute'] ) ) {
			$current['rate_limit_per_minute'] = max( 5, min( 2000, absint( $params['rate_limit_per_minute'] ) ) );
		}

		if ( isset( $params['audit_retention_days'] ) ) {
			$current['audit_retention_days'] = max( 7, min( 365, absint( $params['audit_retention_days'] ) ) );
		}

		update_option( 'wp_mcp_settings', $current, false );

		return new \WP_REST_Response( [ 'saved' => true, 'settings' => $current ], 200 );
	}

	/**
	 * Admin REST: toggle emergency kill switch.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_kill_switch( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params() ?: [];
		$active = ! empty( $params['active'] );
		update_option( 'wp_mcp_kill_switch', $active ? '1' : '0', true );

		return new \WP_REST_Response( [ 'kill_switch' => $active ], 200 );
	}

	/**
	 * Admin REST: trigger 1-click rollback on an audit log entry.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_rollback( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params() ?: [];
		$log_id = absint( $params['log_id'] ?? 0 );

		$res = $this->audit_logger->rollback_log( $log_id );
		if ( is_wp_error( $res ) ) {
			return new \WP_REST_Response( [ 'error' => $res->get_error_message() ], 400 );
		}

		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * Admin REST: execute an interactive playground JSON-RPC request as current admin.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_playground( \WP_REST_Request $request ): \WP_REST_Response {
		$params    = $request->get_json_params() ?: [];
		$tool_name = sanitize_key( (string) ( $params['tool'] ?? '' ) );
		$args      = is_array( $params['arguments'] ?? null ) ? $params['arguments'] : [];

		$rpc = [
			'jsonrpc' => '2.0',
			'id'      => 'playground-' . time(),
			'method'  => 'tools/call',
			'params'  => [
				'name'      => $tool_name,
				'arguments' => $args,
			],
		];

		$res = $this->server->handle_payload(
			$rpc,
			[
				'auth_type' => 'admin_playground',
				'token_id'  => 0,
				'user_id'   => get_current_user_id(),
				'scopes'    => [ '*' ],
				'ip'        => $this->authenticator->resolve_client_ip(),
			]
		);

		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * Admin REST: activate or deactivate an installed add-on.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_addon_toggle( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params() ?: [];
		$slug   = sanitize_key( (string) ( $params['slug'] ?? '' ) );
		$active = ! empty( $params['active'] );

		$res = $this->addon_manager->set_addon_active( $slug, $active );
		if ( is_wp_error( $res ) ) {
			return new \WP_REST_Response( [ 'error' => $res->get_error_message() ], 400 );
		}

		Plugin::instance()->boot_registry();
		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * Admin REST: install a bundled add-on.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_addon_install( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params() ?: [];
		$slug   = sanitize_key( (string) ( $params['slug'] ?? '' ) );

		$res = $this->addon_manager->install_bundled( $slug );
		if ( is_wp_error( $res ) ) {
			return new \WP_REST_Response( [ 'error' => $res->get_error_message() ], 400 );
		}

		Plugin::instance()->boot_registry();
		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * Admin REST: uninstall and delete an installed add-on.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_addon_uninstall( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params() ?: [];
		$slug   = sanitize_key( (string) ( $params['slug'] ?? '' ) );

		$res = $this->addon_manager->uninstall( $slug );
		if ( is_wp_error( $res ) ) {
			return new \WP_REST_Response( [ 'error' => $res->get_error_message() ], 400 );
		}

		Plugin::instance()->boot_registry();
		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * Admin REST: upload and install a custom .zip add-on package.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_addon_upload( \WP_REST_Request $request ): \WP_REST_Response {
		if ( empty( $_FILES['addon_zip']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return new \WP_REST_Response( [ 'error' => __( 'No ZIP archive uploaded.', 'wp-mcp' ) ], 400 );
		}

		$tmp = (string) $_FILES['addon_zip']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
		$res = $this->addon_manager->install_from_zip( $tmp );

		if ( is_wp_error( $res ) ) {
			return new \WP_REST_Response( [ 'error' => $res->get_error_message() ], 400 );
		}

		Plugin::instance()->boot_registry();
		return new \WP_REST_Response( $res, 201 );
	}
}
