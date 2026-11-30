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
 * Registers REST endpoints for MCP clients and the RickMCP Admin UI.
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
			'/admin/audit/export',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_admin_audit_export' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/audit/prune-snapshots',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_prune_snapshots' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/settings/export',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_admin_export_settings' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/settings/import',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_import_settings' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/settings/reset',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_reset_settings' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/alerts/test',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_test_alert' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/webhooks/test',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_admin_test_webhook' ],
				'permission_callback' => [ $this, 'permission_admin_only' ],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/admin/oauth/clients',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'handle_admin_list_oauth_clients' ],
					'permission_callback' => [ $this, 'permission_admin_only' ],
				],
				[
					'methods'             => 'DELETE',
					'callback'            => [ $this, 'handle_admin_revoke_oauth_client' ],
					'permission_callback' => [ $this, 'permission_admin_only' ],
				],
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
		if ( 'OPTIONS' === $request->get_method() ) {
			return true;
		}

		if ( Plugin::is_kill_switch_active() ) {
			return new \WP_Error(
				'wp_mcp_kill_switch_active',
				__( 'RickMCP emergency kill switch is active. All AI connections are suspended.', 'rickmcp' ),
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
	 * Attach configured CORS headers to a REST response.
	 */
	private function apply_cors_headers( \WP_REST_Response $response, ?\WP_REST_Request $request = null ): \WP_REST_Response {
		$settings = Plugin::get_settings();
		$cors_raw = trim( (string) ( $settings['allowed_cors_origins'] ?? '' ) );
		if ( '' === $cors_raw ) {
			return $response;
		}

		$allowed = array_values( array_filter( array_map( 'trim', preg_split( '/[\s,]+/', $cors_raw ) ) ) );
		$origin  = $request ? trim( (string) $request->get_header( 'origin' ) ) : '';

		if ( in_array( '*', $allowed, true ) ) {
			$response->header( 'Access-Control-Allow-Origin', '*' );
			$response->header( 'Access-Control-Allow-Methods', 'GET, POST, DELETE, OPTIONS' );
			$response->header( 'Access-Control-Allow-Headers', 'Authorization, Content-Type, Mcp-Session-Id, X-WP-MCP-Token' );
			return $response;
		}

		if ( '' !== $origin && in_array( $origin, $allowed, true ) ) {
			$response->header( 'Access-Control-Allow-Origin', $origin );
			$response->header( 'Vary', 'Origin' );
			$response->header( 'Access-Control-Allow-Methods', 'GET, POST, DELETE, OPTIONS' );
			$response->header( 'Access-Control-Allow-Headers', 'Authorization, Content-Type, Mcp-Session-Id, X-WP-MCP-Token' );
			$response->header( 'Access-Control-Allow-Credentials', 'true' );
		}

		return $response;
	}

	/**
	 * Permission callback for RickMCP Admin UI REST calls.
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

		if ( 'OPTIONS' === $method ) {
			$options_res = new \WP_REST_Response( null, 204 );
			return $this->apply_cors_headers( $options_res, $request );
		}

		if ( 'DELETE' === $method ) {
			if ( '' !== $session_id ) {
				delete_transient( 'wp_mcp_sess_' . md5( $session_id ) );
			}
			return $this->apply_cors_headers( new \WP_REST_Response( [ 'closed' => true ], 200 ), $request );
		}

		if ( 'GET' === $method ) {
			// Lightweight capability probe / server info for HTTP GET clients.
			return $this->apply_cors_headers(
				new \WP_REST_Response(
					[
						'name'            => 'rickmcp',
						'version'         => WP_MCP_VERSION,
						'protocolVersion' => Server::PROTOCOL_VERSION,
						'transport'       => 'streamable-http',
						'status'          => 'ready',
					],
					200
				),
				$request
			);
		}

		$body    = $request->get_json_params();
		$raw     = $request->get_body();
		$payload = ! empty( $body ) ? $body : json_decode( $raw, true );

		$is_initialize = is_array( $payload ) && 'initialize' === ( $payload['method'] ?? '' );
		if ( '' !== $session_id && ! $is_initialize ) {
			$sess_owner = get_transient( 'wp_mcp_sess_' . md5( $session_id ) );
			if ( false === $sess_owner ) {
				return $this->apply_cors_headers(
					new \WP_REST_Response( [ 'error' => 'Session not found or expired. Please re-initialize.' ], 404 ),
					$request
				);
			}
		}

		$auth_context = $this->current_auth_context ?? [];
		$response     = $this->server->handle_payload( $payload, $auth_context );

		if ( null === $response ) {
			return $this->apply_cors_headers( new \WP_REST_Response( null, 202 ), $request );
		}

		if ( '' === $session_id && $is_initialize ) {
			$session_id = 'wpmcp_' . wp_generate_uuid4();
			set_transient( 'wp_mcp_sess_' . md5( $session_id ), (int) ( $auth_context['user_id'] ?? 0 ), DAY_IN_SECONDS );
		}

		$rest_response = new \WP_REST_Response( $response, 200 );
		if ( '' !== $session_id ) {
			$rest_response->header( 'Mcp-Session-Id', $session_id );
		}

		return $this->apply_cors_headers( $rest_response, $request );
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
			// Periodic ping comment to keep connection alive through Cloudflare / proxies.
			if ( $iterations > 0 && 0 === ( $iterations % 10 ) ) {
				echo ": ping\n\n";
				if ( ob_get_level() > 0 ) {
					@ob_flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				flush();
			}

			$queue_key = 'wp_mcp_sse_q_' . md5( $session_id );
			$lock_key  = 'wp_mcp_sse_l_' . md5( $session_id );
			if ( ! get_transient( $lock_key ) ) {
				set_transient( $lock_key, 1, 2 );
				$queue = get_transient( $queue_key );
				if ( is_array( $queue ) && ! empty( $queue ) ) {
					delete_transient( $queue_key );
					delete_transient( $lock_key );
					foreach ( $queue as $event_payload ) {
						echo "event: message\n";
						echo 'data: ' . wp_json_encode( $event_payload ) . "\n\n";
					}
					if ( ob_get_level() > 0 ) {
						@ob_flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}
					flush();
				} else {
					delete_transient( $lock_key );
				}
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
			$lock_key  = 'wp_mcp_sse_l_' . md5( $session_id );
			for ( $i = 0; $i < 10 && get_transient( $lock_key ); $i++ ) {
				usleep( 10000 );
			}
			set_transient( $lock_key, 1, 2 );
			$queue = get_transient( $queue_key );
			if ( ! is_array( $queue ) ) {
				$queue = [];
			}
			$queue[] = $response;
			set_transient( $queue_key, $queue, 300 );
			delete_transient( $lock_key );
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
				'oauth_clients'    => Plugin::instance()->get_oauth_server()->list_clients(),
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
			return new \WP_REST_Response( [ 'error' => __( 'Could not revoke token.', 'rickmcp' ) ], 404 );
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

		foreach ( [ 'allow_app_passwords', 'require_dry_run_for_bulk', 'enable_dynamic_rest', 'enable_snapshots', 'delete_data_on_uninstall', 'enforce_draft_only', 'read_only_mode', 'oauth_enabled', 'redact_pii_in_logs', 'outbound_webhooks_enabled' ] as $bool_key ) {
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

		if ( isset( $params['snapshot_retention_days'] ) ) {
			$current['snapshot_retention_days'] = max( 1, min( 365, absint( $params['snapshot_retention_days'] ) ) );
		}

		if ( isset( $params['max_snapshots_stored'] ) ) {
			$current['max_snapshots_stored'] = max( 10, min( 10000, absint( $params['max_snapshots_stored'] ) ) );
		}

		if ( isset( $params['oauth_token_ttl_days'] ) ) {
			$current['oauth_token_ttl_days'] = max( 1, min( 365, absint( $params['oauth_token_ttl_days'] ) ) );
		}

		if ( isset( $params['confirmation_ttl_minutes'] ) ) {
			$current['confirmation_ttl_minutes'] = max( 1, min( 60, absint( $params['confirmation_ttl_minutes'] ) ) );
		}

		if ( isset( $params['max_upload_size_mb'] ) ) {
			$current['max_upload_size_mb'] = max( 1, min( 100, absint( $params['max_upload_size_mb'] ) ) );
		}

		foreach ( [ 'global_ip_allowlist', 'allowed_cors_origins', 'security_alert_email', 'security_webhook_url', 'allowed_mime_types', 'allowed_post_types', 'outbound_webhook_url', 'outbound_webhook_secret' ] as $str_key ) {
			if ( isset( $params[ $str_key ] ) ) {
				$current[ $str_key ] = sanitize_textarea_field( (string) $params[ $str_key ] );
			}
		}

		if ( is_array( $params['outbound_webhook_events'] ?? null ) ) {
			$current['outbound_webhook_events'] = array_values( array_unique( array_map( 'sanitize_key', $params['outbound_webhook_events'] ) ) );
		}

		update_option( 'wp_mcp_settings', $current, false );
		if ( is_array( $params['enabled_modules'] ?? null ) || is_array( $params['disabled_tools'] ?? null ) ) {
			Server::queue_notification( 'notifications/tools/list_changed' );
		}

		return new \WP_REST_Response( [ 'saved' => true, 'settings' => $current ], 200 );
	}

	/**
	 * Admin REST: export audit logs as CSV or JSON.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_audit_export( \WP_REST_Request $request ): \WP_REST_Response {
		$format = sanitize_key( (string) $request->get_param( 'format' ) ) ?: 'csv';
		$limit  = max( 1, min( 2000, absint( $request->get_param( 'limit' ) ?: 500 ) ) );
		$data   = $this->audit_logger->export_logs( $format, $limit );

		if ( 'csv' === $format ) {
			return new \WP_REST_Response(
				[
					'format'   => 'csv',
					'content'  => $data,
					'filename' => 'wp-mcp-audit-log-' . gmdate( 'Y-m-d' ) . '.csv',
				],
				200
			);
		}

		return new \WP_REST_Response( [ 'format' => 'json', 'logs' => $data ], 200 );
	}

	/**
	 * Admin REST: prune heavy snapshots while preserving audit event history.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_prune_snapshots( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params() ?: [];
		$days   = isset( $params['days'] ) ? absint( $params['days'] ) : 30;
		$pruned = $this->audit_logger->prune_snapshots( $days );

		return new \WP_REST_Response(
			[
				'pruned'  => true,
				'count'   => $pruned,
				'message' => sprintf(
					/* translators: 1: pruned snapshots count, 2: days */
					__( 'Pruned snapshots for %1$d audit records older than %2$d days.', 'rickmcp' ),
					$pruned,
					$days
				),
			],
			200
		);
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
		Server::queue_notification( 'notifications/tools/list_changed' );
		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * Admin REST: export plugin settings as JSON.
	 */
	public function handle_admin_export_settings(): \WP_REST_Response {
		$settings = Plugin::get_settings();
		return new \WP_REST_Response(
			[
				'version'     => WP_MCP_VERSION,
				'exported_at' => gmdate( 'c' ),
				'settings'    => $settings,
			],
			200
		);
	}

	/**
	 * Admin REST: import plugin settings from JSON payload.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_import_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$params   = $request->get_json_params() ?: [];
		$incoming = is_array( $params['settings'] ?? null ) ? $params['settings'] : $params;

		if ( empty( $incoming ) || ! is_array( $incoming ) ) {
			return new \WP_REST_Response( [ 'error' => __( 'Invalid settings payload.', 'rickmcp' ) ], 400 );
		}

		$sub_req = new \WP_REST_Request( 'POST', '/' . self::NAMESPACE . '/admin/settings' );
		$sub_req->set_body( (string) wp_json_encode( $incoming ) );
		$sub_req->set_header( 'Content-Type', 'application/json' );

		$res = $this->handle_admin_save_settings( $sub_req );
		$data = $res->get_data();
		return new \WP_REST_Response(
			[
				'imported' => true,
				'settings' => $data['settings'] ?? Plugin::get_settings(),
			],
			200
		);
	}

	/**
	 * Admin REST: reset plugin settings to safe defaults.
	 */
	public function handle_admin_reset_settings(): \WP_REST_Response {
		$defaults = Activator::default_settings();
		update_option( 'wp_mcp_settings', $defaults, false );
		Server::queue_notification( 'notifications/tools/list_changed' );

		return new \WP_REST_Response(
			[
				'reset'    => true,
				'settings' => $defaults,
			],
			200
		);
	}

	/**
	 * Admin REST: send a test security alert (email and/or webhook).
	 */
	public function handle_admin_test_alert(): \WP_REST_Response {
		$settings = Plugin::get_settings();
		$email    = trim( (string) ( $settings['security_alert_email'] ?? '' ) );
		$webhook  = trim( (string) ( $settings['security_webhook_url'] ?? '' ) );

		if ( '' === $email && '' === $webhook ) {
			return new \WP_REST_Response( [ 'error' => __( 'Configure a Security Alert Email or Webhook URL first.', 'rickmcp' ) ], 400 );
		}

		Plugin::send_security_alert(
			'Test Security Alert from Rick MCP',
			'This is a manual test alert triggered from the Rick MCP admin dashboard.'
		);

		return new \WP_REST_Response(
			[
				'sent'    => true,
				'email'   => '' !== $email,
				'webhook' => '' !== $webhook,
			],
			200
		);
	}

	/**
	 * Admin REST: send a test outbound webhook event.
	 */
	public function handle_admin_test_webhook(): \WP_REST_Response {
		$res = Plugin::instance()->get_webhook_dispatcher()->dispatch(
			'wp_mcp_test_webhook',
			[ 'message' => 'Test outbound webhook from Rick MCP.' ],
			true
		);

		if ( is_wp_error( $res ) ) {
			return new \WP_REST_Response( [ 'error' => $res->get_error_message() ], 400 );
		}

		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * Admin REST: list registered OAuth 2.1 clients.
	 */
	public function handle_admin_list_oauth_clients(): \WP_REST_Response {
		return new \WP_REST_Response(
			[ 'clients' => Plugin::instance()->get_oauth_server()->list_clients() ],
			200
		);
	}

	/**
	 * Admin REST: revoke a registered OAuth 2.1 client.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function handle_admin_revoke_oauth_client( \WP_REST_Request $request ): \WP_REST_Response {
		$params    = $request->get_json_params() ?: [];
		$client_id = sanitize_text_field( (string) ( $params['client_id'] ?? $request->get_param( 'client_id' ) ) );

		if ( '' === $client_id || ! Plugin::instance()->get_oauth_server()->revoke_client( $client_id ) ) {
			return new \WP_REST_Response( [ 'error' => __( 'OAuth client not found.', 'rickmcp' ) ], 404 );
		}

		return new \WP_REST_Response( [ 'revoked' => true, 'client_id' => $client_id ], 200 );
	}
}
