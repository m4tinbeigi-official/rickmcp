<?php
/**
 * OAuth 2.1 + PKCE Authorization Server for MCP Cloud Connectors.
 *
 * Implements RFC 8414 metadata discovery, RFC 7591 dynamic client registration,
 * and OAuth 2.1 PKCE S256 authorization code exchange issuing scoped MCP Bearer tokens.
 *
 * @package WpMcp\Security
 */

namespace WpMcp\Security;

use WpMcp\Mcp\RestController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight WordPress-native OAuth 2.1 + PKCE provider for remote MCP clients.
 */
class OAuthServer {

	private TokenManager $token_manager;

	public function __construct( TokenManager $token_manager ) {
		$this->token_manager = $token_manager;
	}

	/**
	 * Register REST routes and root `.well-known` discovery handler.
	 */
	public function register_hooks(): void {
		add_action( 'parse_request', [ $this, 'maybe_serve_well_known' ] );
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Serve RFC 8414 & RFC 9728 discovery metadata at site root `/.well-known/*`
	 * and browser OAuth 2.1 + PKCE consent screen at `/?wp_mcp_oauth=authorize`.
	 */
	public function maybe_serve_well_known(): void {
		$uri       = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path      = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home_path = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home_path && 0 === strpos( $path, $home_path ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}

		if ( '/.well-known/oauth-authorization-server' === $path ) {
			status_header( 200 );
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( $this->get_metadata() );
			exit;
		}

		if ( '/.well-known/oauth-protected-resource' === $path ) {
			status_header( 200 );
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode(
				[
					'resource'              => esc_url_raw( rest_url( RestController::NAMESPACE . '/mcp' ) ),
					'authorization_servers' => [ esc_url_raw( home_url() ) ],
					'scopes_supported'      => [ 'read', 'content', 'media', 'navigation', 'woocommerce', 'seo', 'discovery', 'addons', 'users', 'system', 'plugins' ],
				]
			);
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['wp_mcp_oauth'] ) && 'authorize' === sanitize_key( wp_unslash( $_GET['wp_mcp_oauth'] ) ) ) {
			$this->handle_browser_authorize();
		}
	}

	/**
	 * Register REST endpoints for OAuth 2.1 metadata, registration, authorization, and token exchange.
	 */
	public function register_routes(): void {
		register_rest_route(
			RestController::NAMESPACE,
			'/oauth/metadata',
			[
				'methods'             => 'GET',
				'callback'            => fn(): \WP_REST_Response => new \WP_REST_Response( $this->get_metadata(), 200 ),
				'permission_callback' => '__return_true',
			]
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/oauth/register',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_register' ],
				'permission_callback' => '__return_true',
			]
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/oauth/authorize',
			[
				'methods'             => 'GET, POST',
				'callback'            => [ $this, 'handle_authorize' ],
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			]
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/oauth/token',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_token' ],
				'permission_callback' => '__return_true',
			]
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/oauth/revoke',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_revoke' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * Return OAuth 2.1 Authorization Server Metadata.
	 *
	 * @return array<string, mixed>
	 */
	public function get_metadata(): array {
		return [
			'issuer'                                => esc_url_raw( home_url() ),
			'authorization_endpoint'                => esc_url_raw( add_query_arg( 'wp_mcp_oauth', 'authorize', home_url( '/' ) ) ),
			'token_endpoint'                        => esc_url_raw( rest_url( RestController::NAMESPACE . '/oauth/token' ) ),
			'registration_endpoint'                 => esc_url_raw( rest_url( RestController::NAMESPACE . '/oauth/register' ) ),
			'response_types_supported'              => [ 'code' ],
			'grant_types_supported'                 => [ 'authorization_code', 'refresh_token' ],
			'code_challenge_methods_supported'      => [ 'S256' ],
			'revocation_endpoint'                   => esc_url_raw( rest_url( RestController::NAMESPACE . '/oauth/revoke' ) ),
			'token_endpoint_auth_methods_supported' => [ 'none', 'client_secret_post' ],
			'scopes_supported'                      => [ 'read', 'content', 'media', 'navigation', 'woocommerce', 'seo', 'discovery', 'addons' ],
		];
	}

	/**
	 * Check whether OAuth 2.1 server is enabled in plugin settings.
	 */
	private function is_oauth_enabled(): bool {
		$settings = \WpMcp\Plugin::get_settings();
		return ! array_key_exists( 'oauth_enabled', $settings ) || ! empty( $settings['oauth_enabled'] );
	}

	/**
	 * List registered OAuth clients for the Admin UI.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list_clients(): array {
		$clients = get_option( 'wp_mcp_oauth_clients', [] );
		return is_array( $clients ) ? array_values( $clients ) : [];
	}

	/**
	 * Revoke/delete a registered OAuth client.
	 */
	public function revoke_client( string $client_id ): bool {
		$client_id = sanitize_text_field( $client_id );
		delete_transient( 'wp_mcp_oauth_cli_' . md5( $client_id ) );
		$clients = get_option( 'wp_mcp_oauth_clients', [] );
		if ( ! is_array( $clients ) || ! isset( $clients[ $client_id ] ) ) {
			return false;
		}
		unset( $clients[ $client_id ] );
		update_option( 'wp_mcp_oauth_clients', $clients, false );
		return true;
	}

	/**
	 * RFC 7591 Dynamic Client Registration (rate-limited per IP).
	 */
	public function handle_register( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! $this->is_oauth_enabled() ) {
			return new \WP_REST_Response( [ 'error' => 'oauth_disabled' ], 403 );
		}
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
		$rl_key = 'wp_mcp_oauth_reg_rl_' . md5( $ip );
		$count  = (int) get_transient( $rl_key );
		if ( $count >= 10 ) {
			return new \WP_REST_Response( [ 'error' => 'too_many_requests' ], 429 );
		}
		set_transient( $rl_key, $count + 1, 60 );

		$params        = $request->get_json_params() ?: [];
		$client_name   = sanitize_text_field( (string) ( $params['client_name'] ?? 'MCP Cloud Client' ) );
		$redirect_uris = [];

		foreach ( (array) ( $params['redirect_uris'] ?? [] ) as $uri ) {
			$clean = esc_url_raw( (string) $uri );
			$scheme = strtolower( (string) wp_parse_url( $clean, PHP_URL_SCHEME ) );
			if ( in_array( $scheme, [ 'https', 'http' ], true ) ) {
				$redirect_uris[] = $clean;
			}
		}

		if ( empty( $redirect_uris ) ) {
			return new \WP_REST_Response( [ 'error' => 'invalid_redirect_uri' ], 400 );
		}

		$client_id = 'wpmcp_cli_' . bin2hex( random_bytes( 10 ) );
		$record    = [
			'client_id'     => $client_id,
			'client_name'   => $client_name,
			'redirect_uris' => $redirect_uris,
			'created_at'    => time(),
		];

		set_transient( 'wp_mcp_oauth_cli_' . md5( $client_id ), $record, 30 * DAY_IN_SECONDS );
		$clients               = get_option( 'wp_mcp_oauth_clients', [] );
		$clients               = is_array( $clients ) ? $clients : [];
		$clients[ $client_id ] = $record;
		update_option( 'wp_mcp_oauth_clients', $clients, false );

		return new \WP_REST_Response(
			[
				'client_id'                  => $client_id,
				'client_name'                => $client_name,
				'redirect_uris'              => $redirect_uris,
				'token_endpoint_auth_method' => 'none',
			],
			201
		);
	}

	/**
	 * Issue an authorization code for an authenticated WordPress administrator (PKCE S256 required).
	 */
	public function handle_authorize( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! $this->is_oauth_enabled() ) {
			return new \WP_REST_Response( [ 'error' => 'oauth_disabled' ], 403 );
		}
		$client_id      = sanitize_text_field( (string) $request->get_param( 'client_id' ) );
		$redirect_uri   = esc_url_raw( (string) $request->get_param( 'redirect_uri' ) );
		$code_challenge = sanitize_text_field( (string) $request->get_param( 'code_challenge' ) );
		$challenge_meth = sanitize_text_field( (string) ( $request->get_param( 'code_challenge_method' ) ?: 'S256' ) );
		$state          = sanitize_text_field( (string) ( $request->get_param( 'state' ) ?: '' ) );
		$scope_str      = sanitize_text_field( (string) ( $request->get_param( 'scope' ) ?: 'read content media navigation woocommerce seo discovery addons' ) );

		$client = get_transient( 'wp_mcp_oauth_cli_' . md5( $client_id ) );
		if ( ! is_array( $client ) || ! in_array( $redirect_uri, $client['redirect_uris'], true ) ) {
			return new \WP_REST_Response( [ 'error' => 'invalid_client_or_redirect' ], 400 );
		}

		if ( 'S256' !== $challenge_meth || '' === $code_challenge ) {
			return new \WP_REST_Response( [ 'error' => 'invalid_pkce_challenge' ], 400 );
		}

		if ( 'GET' === strtoupper( $request->get_method() ) && '1' !== (string) $request->get_param( 'approve' ) ) {
			return new \WP_REST_Response(
				[
					'consent_required' => true,
					'client_name'      => $client['client_name'],
					'scopes'           => preg_split( '/\s+/', trim( $scope_str ) ),
					'instruction'      => __( 'POST or submit approve=1 as an authenticated WordPress administrator to authorize this MCP client.', 'rickmcp' ),
				],
				200
			);
		}

		$code = 'wpmcp_code_' . bin2hex( random_bytes( 16 ) );
		set_transient(
			'wp_mcp_oauth_code_' . hash( 'sha256', $code ),
			[
				'client_id'      => $client_id,
				'redirect_uri'   => $redirect_uri,
				'code_challenge' => $code_challenge,
				'user_id'        => get_current_user_id(),
				'label'          => $client['client_name'],
				'scopes'         => array_values( array_filter( preg_split( '/\s+/', trim( $scope_str ) ) ) ),
			],
			300
		);

		return new \WP_REST_Response(
			[
				'code'         => $code,
				'state'        => $state,
				'redirect_uri' => add_query_arg(
					[
						'code'  => $code,
						'state' => $state,
					],
					$redirect_uri
				),
			],
			200
		);
	}

	/**
	 * Exchange an authorization code + PKCE code_verifier (or refresh_token) for an MCP Bearer token.
	 */
	public function handle_token( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! $this->is_oauth_enabled() ) {
			return new \WP_REST_Response( [ 'error' => 'oauth_disabled' ], 403 );
		}

		$params        = $request->get_json_params() ?: [];
		$grant_type    = sanitize_text_field( (string) ( $params['grant_type'] ?? $request->get_param( 'grant_type' ) ) );
		$settings      = \WpMcp\Plugin::get_settings();
		$ttl_days      = max( 1, min( 365, (int) ( $settings['oauth_token_ttl_days'] ?? 30 ) ) );

		if ( 'refresh_token' === $grant_type ) {
			$refresh_token = sanitize_text_field( (string) ( $params['refresh_token'] ?? $request->get_param( 'refresh_token' ) ) );
			$client_id     = sanitize_text_field( (string) ( $params['client_id'] ?? $request->get_param( 'client_id' ) ) );
			if ( '' === $refresh_token ) {
				return new \WP_REST_Response( [ 'error' => 'invalid_request' ], 400 );
			}
			$rt_key    = 'wp_mcp_oauth_rt_' . hash( 'sha256', $refresh_token );
			$rt_record = get_transient( $rt_key );
			delete_transient( $rt_key );

			if ( ! is_array( $rt_record ) || ( '' !== $client_id && $rt_record['client_id'] !== $client_id ) ) {
				return new \WP_REST_Response( [ 'error' => 'invalid_grant' ], 400 );
			}

			return $this->mint_oauth_token_response(
				(int) $rt_record['user_id'],
				(string) $rt_record['client_id'],
				(string) $rt_record['label'],
				(array) $rt_record['scopes'],
				$ttl_days
			);
		}

		$code          = sanitize_text_field( (string) ( $params['code'] ?? $request->get_param( 'code' ) ) );
		$redirect_uri  = esc_url_raw( (string) ( $params['redirect_uri'] ?? $request->get_param( 'redirect_uri' ) ) );
		$client_id     = sanitize_text_field( (string) ( $params['client_id'] ?? $request->get_param( 'client_id' ) ) );
		$code_verifier = (string) ( $params['code_verifier'] ?? $request->get_param( 'code_verifier' ) );

		if ( 'authorization_code' !== $grant_type || '' === $code || '' === $code_verifier ) {
			return new \WP_REST_Response( [ 'error' => 'invalid_request' ], 400 );
		}

		$key    = 'wp_mcp_oauth_code_' . hash( 'sha256', $code );
		$record = get_transient( $key );
		delete_transient( $key );

		if ( ! is_array( $record ) ) {
			return new \WP_REST_Response( [ 'error' => 'invalid_grant' ], 400 );
		}

		if ( $record['client_id'] !== $client_id || $record['redirect_uri'] !== $redirect_uri ) {
			return new \WP_REST_Response( [ 'error' => 'invalid_grant_binding' ], 400 );
		}

		$expected_challenge = rtrim( strtr( base64_encode( hash( 'sha256', $code_verifier, true ) ), '+/', '-_' ), '=' );
		if ( ! hash_equals( (string) $record['code_challenge'], $expected_challenge ) ) {
			return new \WP_REST_Response( [ 'error' => 'invalid_pkce_verifier' ], 400 );
		}

		return $this->mint_oauth_token_response(
			(int) $record['user_id'],
			(string) $record['client_id'],
			(string) $record['label'],
			(array) $record['scopes'],
			$ttl_days
		);
	}

	/**
	 * Mint an OAuth access_token + refresh_token pair.
	 *
	 * @param int                  $user_id   User ID.
	 * @param string               $client_id Client ID.
	 * @param string               $label     Client label.
	 * @param array<int, string>   $scopes    Granted scopes.
	 * @param int                  $ttl_days  TTL in days.
	 */
	private function mint_oauth_token_response( int $user_id, string $client_id, string $label, array $scopes, int $ttl_days ): \WP_REST_Response {
		$token = $this->token_manager->create_token(
			$user_id,
			'OAuth: ' . $label,
			$scopes,
			[],
			$ttl_days
		);

		if ( is_wp_error( $token ) ) {
			return new \WP_REST_Response( [ 'error' => 'server_error', 'error_description' => $token->get_error_message() ], 500 );
		}

		$refresh_token = 'wpmcp_rt_' . bin2hex( random_bytes( 20 ) );
		set_transient(
			'wp_mcp_oauth_rt_' . hash( 'sha256', $refresh_token ),
			[
				'user_id'   => $user_id,
				'client_id' => $client_id,
				'label'     => $label,
				'scopes'    => $scopes,
				'token_id'  => (int) ( $token['id'] ?? 0 ),
			],
			90 * DAY_IN_SECONDS
		);

		return new \WP_REST_Response(
			[
				'access_token'  => $token['token'],
				'refresh_token' => $refresh_token,
				'token_type'    => 'Bearer',
				'expires_in'    => $ttl_days * DAY_IN_SECONDS,
				'scope'         => implode( ' ', $token['scopes'] ),
			],
			200
		);
	}

	/**
	 * RFC 7009 OAuth token revocation endpoint.
	 */
	public function handle_revoke( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params() ?: [];
		$token  = sanitize_text_field( (string) ( $params['token'] ?? $request->get_param( 'token' ) ) );

		if ( '' === $token ) {
			return new \WP_REST_Response( [ 'error' => 'invalid_request' ], 400 );
		}

		if ( 0 === strpos( $token, 'wpmcp_rt_' ) ) {
			delete_transient( 'wp_mcp_oauth_rt_' . hash( 'sha256', $token ) );
		} else {
			$verified = $this->token_manager->verify_token( $token );
			if ( is_array( $verified ) && ! empty( $verified['id'] ) ) {
				$this->token_manager->revoke_token( (int) $verified['id'] );
			}
		}

		return new \WP_REST_Response( [ 'revoked' => true ], 200 );
	}

	/**
	 * Handle browser-based OAuth 2.1 + PKCE authorization & HTML consent screen.
	 */
	private function handle_browser_authorize(): void {
		if ( ! $this->is_oauth_enabled() ) {
			wp_die( esc_html__( 'OAuth 2.1 server is disabled in Rick MCP settings.', 'rickmcp' ), 403 );
		}
		if ( ! is_user_logged_in() ) {
			$current_url = ( is_ssl() ? 'https://' : 'http://' ) . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) ) . sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
			wp_safe_redirect( wp_login_url( $current_url ) );
			exit;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only WordPress administrators can authorize MCP OAuth clients.', 'rickmcp' ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$client_id      = sanitize_text_field( wp_unslash( $_REQUEST['client_id'] ?? '' ) );
		$redirect_uri   = esc_url_raw( wp_unslash( $_REQUEST['redirect_uri'] ?? '' ) );
		$code_challenge = sanitize_text_field( wp_unslash( $_REQUEST['code_challenge'] ?? '' ) );
		$challenge_meth = sanitize_text_field( wp_unslash( $_REQUEST['code_challenge_method'] ?? 'S256' ) );
		$state          = sanitize_text_field( wp_unslash( $_REQUEST['state'] ?? '' ) );
		$scope_str      = sanitize_text_field( wp_unslash( $_REQUEST['scope'] ?? 'read content media navigation woocommerce seo discovery addons' ) );
		// phpcs:enable

		$client = get_transient( 'wp_mcp_oauth_cli_' . md5( $client_id ) );
		if ( ! is_array( $client ) || ! in_array( $redirect_uri, $client['redirect_uris'], true ) ) {
			wp_die( esc_html__( 'Invalid OAuth client_id or redirect_uri.', 'rickmcp' ), 400 );
		}

		if ( 'S256' !== $challenge_meth || '' === $code_challenge ) {
			wp_die( esc_html__( 'Invalid PKCE code_challenge (S256 required).', 'rickmcp' ), 400 );
		}

		if ( 'POST' === strtoupper( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			check_admin_referer( 'wp_mcp_oauth_authorize' );
			$decision = sanitize_key( wp_unslash( $_POST['decision'] ?? 'deny' ) );
			if ( 'approve' !== $decision ) {
				wp_redirect( add_query_arg( [ 'error' => 'access_denied', 'state' => $state ], $redirect_uri ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
				exit;
			}

			$code = 'wpmcp_code_' . bin2hex( random_bytes( 16 ) );
			set_transient(
				'wp_mcp_oauth_code_' . hash( 'sha256', $code ),
				[
					'client_id'      => $client_id,
					'redirect_uri'   => $redirect_uri,
					'code_challenge' => $code_challenge,
					'user_id'        => get_current_user_id(),
					'label'          => $client['client_name'],
					'scopes'         => array_values( array_filter( preg_split( '/\s+/', trim( $scope_str ) ) ) ),
				],
				300
			);

			wp_redirect( add_query_arg( [ 'code' => $code, 'state' => $state ], $redirect_uri ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}

		$scopes = array_values( array_filter( preg_split( '/\s+/', trim( $scope_str ) ) ) );
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="utf-8" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<title><?php esc_html_e( 'Authorize MCP Client — Rick MCP', 'rickmcp' ); ?></title>
			<style>
				body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f0f0f1; color: #1d2327; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
				.card { background: #fff; border: 1px solid #c3c4c7; border-radius: 6px; padding: 28px; max-width: 440px; width: 100%; box-shadow: 0 2px 6px rgba(0,0,0,.06); }
				h1 { font-size: 20px; margin: 0 0 12px; }
				ul { background: #f6f7f7; border-radius: 4px; padding: 12px 12px 12px 28px; margin: 14px 0; }
				.actions { display: flex; gap: 10px; margin-top: 20px; }
				button { flex: 1; padding: 10px 16px; border-radius: 4px; border: 1px solid transparent; font-weight: 600; cursor: pointer; }
				.approve { background: #2271b1; color: #fff; }
				.deny { background: #fff; border-color: #c3c4c7; color: #1d2327; }
			</style>
		</head>
		<body>
			<div class="card">
				<h1><?php esc_html_e( 'Authorize AI Client', 'rickmcp' ); ?></h1>
				<p><?php echo esc_html( sprintf( __( '"%s" is requesting MCP access to your WordPress site.', 'rickmcp' ), $client['client_name'] ) ); ?></p>
				<ul>
					<?php foreach ( $scopes as $scope ) : ?>
						<li><code><?php echo esc_html( $scope ); ?></code></li>
					<?php endforeach; ?>
				</ul>
				<form method="post">
					<?php wp_nonce_field( 'wp_mcp_oauth_authorize' ); ?>
					<input type="hidden" name="client_id" value="<?php echo esc_attr( $client_id ); ?>" />
					<input type="hidden" name="redirect_uri" value="<?php echo esc_attr( $redirect_uri ); ?>" />
					<input type="hidden" name="code_challenge" value="<?php echo esc_attr( $code_challenge ); ?>" />
					<input type="hidden" name="code_challenge_method" value="<?php echo esc_attr( $challenge_meth ); ?>" />
					<input type="hidden" name="state" value="<?php echo esc_attr( $state ); ?>" />
					<input type="hidden" name="scope" value="<?php echo esc_attr( $scope_str ); ?>" />
					<div class="actions">
						<button type="submit" name="decision" value="deny" class="deny"><?php esc_html_e( 'Deny', 'rickmcp' ); ?></button>
						<button type="submit" name="decision" value="approve" class="approve"><?php esc_html_e( 'Approve Access', 'rickmcp' ); ?></button>
					</div>
				</form>
			</div>
		</body>
		</html>
		<?php
		exit;
	}
}
