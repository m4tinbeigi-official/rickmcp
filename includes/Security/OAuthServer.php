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
	 * Serve RFC 8414 & RFC 9728 discovery metadata at site root `/.well-known/*`.
	 */
	public function maybe_serve_well_known(): void {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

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
	}

	/**
	 * Return OAuth 2.1 Authorization Server Metadata.
	 *
	 * @return array<string, mixed>
	 */
	public function get_metadata(): array {
		return [
			'issuer'                                => esc_url_raw( home_url() ),
			'authorization_endpoint'                => esc_url_raw( rest_url( RestController::NAMESPACE . '/oauth/authorize' ) ),
			'token_endpoint'                        => esc_url_raw( rest_url( RestController::NAMESPACE . '/oauth/token' ) ),
			'registration_endpoint'                 => esc_url_raw( rest_url( RestController::NAMESPACE . '/oauth/register' ) ),
			'response_types_supported'              => [ 'code' ],
			'grant_types_supported'                 => [ 'authorization_code' ],
			'code_challenge_methods_supported'      => [ 'S256' ],
			'token_endpoint_auth_methods_supported' => [ 'none', 'client_secret_post' ],
			'scopes_supported'                      => [ 'read', 'content', 'media', 'navigation', 'woocommerce', 'seo', 'discovery', 'addons' ],
		];
	}

	/**
	 * RFC 7591 Dynamic Client Registration.
	 */
	public function handle_register( \WP_REST_Request $request ): \WP_REST_Response {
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
	 * Exchange an authorization code + PKCE code_verifier for an MCP Bearer token.
	 */
	public function handle_token( \WP_REST_Request $request ): \WP_REST_Response {
		$params        = $request->get_json_params() ?: [];
		$grant_type    = sanitize_text_field( (string) ( $params['grant_type'] ?? $request->get_param( 'grant_type' ) ) );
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

		$token = $this->token_manager->create_token(
			(int) $record['user_id'],
			'OAuth: ' . (string) $record['label'],
			(array) $record['scopes'],
			[],
			90
		);

		if ( is_wp_error( $token ) ) {
			return new \WP_REST_Response( [ 'error' => 'server_error', 'error_description' => $token->get_error_message() ], 500 );
		}

		return new \WP_REST_Response(
			[
				'access_token' => $token['token'],
				'token_type'   => 'Bearer',
				'expires_in'   => 90 * DAY_IN_SECONDS,
				'scope'        => implode( ' ', $token['scopes'] ),
			],
			200
		);
	}
}
