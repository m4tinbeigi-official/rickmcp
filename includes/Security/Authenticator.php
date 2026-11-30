<?php
/**
 * Request authenticator supporting Scoped Bearer Tokens and WP Application Passwords.
 *
 * @package WpMcp\Security
 */

namespace WpMcp\Security;

use WpMcp\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Authenticates incoming REST requests to MCP endpoints.
 */
class Authenticator {

	private TokenManager $token_manager;

	public function __construct( TokenManager $token_manager ) {
		$this->token_manager = $token_manager;
	}

	/**
	 * Authenticate an incoming WP_REST_Request and switch WordPress current user.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return array<string, mixed>|\WP_Error Auth context array or WP_Error.
	 */
	public function authenticate( \WP_REST_Request $request ) {
		$client_ip = $this->resolve_client_ip();
		$settings  = Plugin::get_settings();

		// Global IP allowlist check if configured (supports exact IPs and CIDR ranges).
		$global_ips_raw = trim( (string) ( $settings['global_ip_allowlist'] ?? '' ) );
		if ( '' !== $global_ips_raw ) {
			$allowed_list = array_values( array_filter( array_map( 'trim', preg_split( '/[\s,]+/', $global_ips_raw ) ) ) );
			if ( ! empty( $allowed_list ) && ! TokenManager::ip_matches_allowlist( $client_ip, $allowed_list ) ) {
				Plugin::send_security_alert(
					'Blocked Unauthorized IP',
					sprintf( 'Connection from IP %s was rejected because it is not in the global allowlist.', $client_ip )
				);
				return new \WP_Error(
					'wp_mcp_global_ip_blocked',
					__( 'Client IP is not permitted by RickMCP global allowlist.', 'rickmcp' ),
					[ 'status' => 403 ]
				);
			}
		}

		$auth_hdr  = (string) $request->get_header( 'authorization' );
		$alt_hdr   = (string) $request->get_header( 'x-wp-mcp-token' );

		// 1. Check dedicated X-WP-MCP-Token header or Bearer token.
		$bearer_token = '';
		if ( '' !== $alt_hdr ) {
			$bearer_token = trim( $alt_hdr );
		} elseif ( 0 === stripos( $auth_hdr, 'Bearer ' ) ) {
			$bearer_token = trim( substr( $auth_hdr, 7 ) );
		}

		if ( '' !== $bearer_token ) {
			$verified = $this->token_manager->verify_token( $bearer_token, $client_ip );
			if ( is_wp_error( $verified ) ) {
				return $verified;
			}

			$user = get_userdata( (int) $verified['user_id'] );
			if ( ! $user ) {
				return new \WP_Error( 'wp_mcp_user_missing', __( 'Token owner account no longer exists.', 'rickmcp' ), [ 'status' => 401 ] );
			}

			wp_set_current_user( (int) $verified['user_id'] );

			return [
				'auth_type' => 'scoped_token',
				'token_id'  => (int) $verified['id'],
				'user_id'   => (int) $verified['user_id'],
				'scopes'    => $verified['scopes'],
				'ip'        => $client_ip,
			];
		}

		// 2. Fallback to WordPress Application Passwords (HTTP Basic Auth) when enabled.
		$settings = Plugin::get_settings();
		if ( ! empty( $settings['allow_app_passwords'] ) && 0 === stripos( $auth_hdr, 'Basic ' ) ) {
			$decoded = base64_decode( substr( $auth_hdr, 6 ), true );
			if ( is_string( $decoded ) && false !== strpos( $decoded, ':' ) ) {
				[ $username, $password ] = explode( ':', $decoded, 2 );
				$user = null;

				if ( function_exists( 'wp_authenticate_application_password' ) ) {
					$user = wp_authenticate_application_password( null, sanitize_user( $username ), $password );
				}

				if ( $user instanceof \WP_User ) {
					wp_set_current_user( (int) $user->ID );
					return [
						'auth_type' => 'application_password',
						'token_id'  => 0,
						'user_id'   => (int) $user->ID,
						'scopes'    => [ '*' ],
						'ip'        => $client_ip,
					];
				}
			}

			return new \WP_Error( 'wp_mcp_invalid_credentials', __( 'Invalid Application Password credentials.', 'rickmcp' ), [ 'status' => 401 ] );
		}

		return new \WP_Error(
			'wp_mcp_unauthorized',
			__( 'Missing authentication. Provide Authorization: Bearer <wpmcp_token> or WordPress Application Password.', 'rickmcp' ),
			[ 'status' => 401 ]
		);
	}

	/**
	 * Resolve client IP address safely without trusting spoofable headers by default.
	 */
	public function resolve_client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
		$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';

		/**
		 * Filter the resolved client IP address (e.g., behind a trusted reverse proxy).
		 *
		 * @param string $ip Validated REMOTE_ADDR value.
		 */
		return (string) apply_filters( 'wp_mcp_client_ip', $ip );
	}
}
