<?php
/**
 * Cryptographic scoped API token management.
 *
 * @package WpMcp\Security
 */

namespace WpMcp\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages creation, SHA-256 verification, scope checking, and revocation of MCP tokens.
 */
class TokenManager {

	/**
	 * Built-in scope presets for quick onboarding.
	 */
	public const PRESETS = [
		'read_only'      => [ 'read' ],
		'content_editor' => [ 'read', 'content', 'media', 'navigation', 'seo', 'discovery', 'addons' ],
		'store_manager'  => [ 'read', 'woocommerce', 'content', 'media', 'seo', 'discovery', 'addons' ],
		'seo_specialist' => [ 'read', 'seo', 'content', 'discovery' ],
		'full_admin'     => [ '*' ],
	];

	/**
	 * Create a new scoped MCP token. Plaintext is returned once and never stored.
	 *
	 * @param int      $user_id     WordPress user ID bound to this token.
	 * @param string   $label       Human-readable label.
	 * @param string[] $scopes      Allowed module/scope slugs or ['*'].
	 * @param string[] $allowed_ips Optional IP allowlist.
	 * @param int|null $ttl_days    Optional expiration in days (null = never expires).
	 * @return array<string, mixed>|\WP_Error
	 */
	public function create_token( int $user_id, string $label, array $scopes, array $allowed_ips = [], ?int $ttl_days = null ) {
		global $wpdb;

		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'wp_mcp_invalid_user', __( 'Invalid target WordPress user.', 'rickmcp' ) );
		}

		$clean_label = sanitize_text_field( $label );
		if ( '' === $clean_label ) {
			$clean_label = __( 'AI Client Token', 'rickmcp' );
		}

		$clean_scopes = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $scopes ) ) ) );
		if ( empty( $clean_scopes ) ) {
			$clean_scopes = [ 'read' ];
		}

		$clean_ips = [];
		foreach ( $allowed_ips as $ip ) {
			$ip = trim( sanitize_text_field( (string) $ip ) );
			if ( '' !== $ip && self::is_valid_ip_or_cidr( $ip ) ) {
				$clean_ips[] = $ip;
			}
		}

		try {
			$random_hex = bin2hex( random_bytes( 20 ) );
		} catch ( \Exception $e ) {
			$random_hex = wp_generate_password( 40, false, false );
		}

		$plain_token  = 'wpmcp_live_' . $random_hex;
		$token_prefix = substr( $plain_token, 0, 18 ) . '...';
		$token_hash   = hash( 'sha256', $plain_token );
		$now          = gmdate( 'Y-m-d H:i:s' );
		$expires_at   = ( null !== $ttl_days && $ttl_days > 0 )
			? gmdate( 'Y-m-d H:i:s', time() + ( $ttl_days * DAY_IN_SECONDS ) )
			: null;

		$table = $wpdb->prefix . 'wp_mcp_tokens';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table,
			[
				'user_id'      => $user_id,
				'label'        => $clean_label,
				'token_prefix' => $token_prefix,
				'token_hash'   => $token_hash,
				'scopes'       => wp_json_encode( $clean_scopes ),
				'allowed_ips'  => wp_json_encode( $clean_ips ),
				'expires_at'   => $expires_at,
				'last_used_at' => null,
				'created_at'   => $now,
				'revoked_at'   => null,
			],
			[ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);

		if ( false === $inserted ) {
			return new \WP_Error( 'wp_mcp_token_db_error', __( 'Could not persist MCP token.', 'rickmcp' ) );
		}

		return [
			'id'           => (int) $wpdb->insert_id,
			'user_id'      => $user_id,
			'label'        => $clean_label,
			'token'        => $plain_token,
			'token_prefix' => $token_prefix,
			'scopes'       => $clean_scopes,
			'allowed_ips'  => $clean_ips,
			'expires_at'   => $expires_at,
			'created_at'   => $now,
		];
	}

	/**
	 * Verify an incoming plaintext Bearer token.
	 *
	 * @param string $plain_token Raw token string.
	 * @param string $client_ip   Optional client IP for allowlist check.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function verify_token( string $plain_token, string $client_ip = '' ) {
		global $wpdb;

		$plain_token = trim( $plain_token );
		if ( 0 !== strpos( $plain_token, 'wpmcp_live_' ) ) {
			return new \WP_Error( 'wp_mcp_invalid_token_format', __( 'Invalid MCP token format.', 'rickmcp' ), [ 'status' => 401 ] );
		}

		$token_hash = hash( 'sha256', $plain_token );
		$table      = $wpdb->prefix . 'wp_mcp_tokens';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s LIMIT 1', $table, $token_hash ),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return new \WP_Error( 'wp_mcp_invalid_token', __( 'Unrecognized MCP token.', 'rickmcp' ), [ 'status' => 401 ] );
		}

		if ( ! empty( $row['revoked_at'] ) ) {
			return new \WP_Error( 'wp_mcp_revoked_token', __( 'This MCP token has been revoked.', 'rickmcp' ), [ 'status' => 401 ] );
		}

		if ( ! empty( $row['expires_at'] ) && strtotime( $row['expires_at'] ) < time() ) {
			return new \WP_Error( 'wp_mcp_expired_token', __( 'This MCP token has expired.', 'rickmcp' ), [ 'status' => 401 ] );
		}

		$allowed_ips = json_decode( (string) $row['allowed_ips'], true );
		if ( is_array( $allowed_ips ) && ! empty( $allowed_ips ) ) {
			if ( '' === $client_ip || ! self::ip_matches_allowlist( $client_ip, $allowed_ips ) ) {
				return new \WP_Error( 'wp_mcp_ip_blocked', __( 'Client IP is not on the token allowlist.', 'rickmcp' ), [ 'status' => 403 ] );
			}
		}

		$scopes = json_decode( (string) $row['scopes'], true );
		if ( ! is_array( $scopes ) ) {
			$scopes = [];
		}

		// Touch last_used_at at most once every 5 minutes to avoid write lock contention on read-heavy bursts.
		$last_used_ts = ! empty( $row['last_used_at'] ) ? strtotime( (string) $row['last_used_at'] ) : 0;
		if ( ! $last_used_ts || ( time() - $last_used_ts ) >= 300 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				[ 'last_used_at' => gmdate( 'Y-m-d H:i:s' ) ],
				[ 'id' => (int) $row['id'] ],
				[ '%s' ],
				[ '%d' ]
			);
		}

		return [
			'id'           => (int) $row['id'],
			'user_id'      => (int) $row['user_id'],
			'label'        => (string) $row['label'],
			'token_prefix' => (string) $row['token_prefix'],
			'scopes'       => $scopes,
			'allowed_ips'  => is_array( $allowed_ips ) ? $allowed_ips : [],
			'expires_at'   => $row['expires_at'],
		];
	}

	/**
	 * High-privilege modules excluded from generic `read` scope unless explicitly granted.
	 */
	private const SENSITIVE_READ_MODULES = [ 'users', 'system', 'plugins', 'multisite' ];

	/**
	 * Check whether an auth context allows executing a given tool definition.
	 *
	 * @param string[]             $scopes Authorized scopes.
	 * @param array<string, mixed> $tool   Registered tool metadata.
	 */
	public function scopes_allow_tool( array $scopes, array $tool ): bool {
		if ( in_array( '*', $scopes, true ) ) {
			return true;
		}

		$module    = (string) ( $tool['module'] ?? 'core' );
		$risk_tier = (string) ( $tool['risk_tier'] ?? 'safe' );

		if ( 'safe' === $risk_tier ) {
			if ( in_array( 'read:all', $scopes, true ) || in_array( $module . ':read', $scopes, true ) ) {
				return true;
			}
			if ( in_array( 'read', $scopes, true ) && ! in_array( $module, self::SENSITIVE_READ_MODULES, true ) ) {
				return true;
			}
		}

		if ( in_array( $module, $scopes, true ) ) {
			return true;
		}

		$tool_name = (string) ( $tool['name'] ?? '' );
		if ( '' !== $tool_name && in_array( $tool_name, $scopes, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Validate an IP address or CIDR block (IPv4 or IPv6).
	 */
	public static function is_valid_ip_or_cidr( string $entry ): bool {
		if ( filter_var( $entry, FILTER_VALIDATE_IP ) ) {
			return true;
		}

		if ( false === strpos( $entry, '/' ) ) {
			return false;
		}

		[ $subnet, $prefix ] = explode( '/', $entry, 2 );
		if ( ! ctype_digit( $prefix ) ) {
			return false;
		}

		$prefix_len = (int) $prefix;
		if ( filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return $prefix_len >= 0 && $prefix_len <= 32;
		}
		if ( filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return $prefix_len >= 0 && $prefix_len <= 128;
		}

		return false;
	}

	/**
	 * Check whether a client IP matches any exact IP or CIDR entry in an allowlist.
	 *
	 * @param string   $client_ip Validated client IP.
	 * @param string[] $allowlist List of IPs or CIDR ranges.
	 */
	public static function ip_matches_allowlist( string $client_ip, array $allowlist ): bool {
		if ( '' === $client_ip || ! filter_var( $client_ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		foreach ( $allowlist as $entry ) {
			$entry = trim( (string) $entry );
			if ( '' === $entry ) {
				continue;
			}
			if ( $client_ip === $entry ) {
				return true;
			}
			if ( false !== strpos( $entry, '/' ) && self::ip_in_cidr( $client_ip, $entry ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if an IPv4 or IPv6 address falls within a CIDR subnet.
	 */
	private static function ip_in_cidr( string $ip, string $cidr ): bool {
		[ $subnet, $prefix ] = explode( '/', $cidr, 2 );
		if ( ! ctype_digit( $prefix ) ) {
			return false;
		}

		$ip_bin     = @inet_pton( $ip );
		$subnet_bin = @inet_pton( $subnet );
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}

		$prefix_len = (int) $prefix;
		$max_bits   = strlen( $ip_bin ) * 8;
		if ( $prefix_len < 0 || $prefix_len > $max_bits ) {
			return false;
		}

		$full_bytes = intdiv( $prefix_len, 8 );
		$rem_bits   = $prefix_len % 8;

		if ( $full_bytes > 0 && substr( $ip_bin, 0, $full_bytes ) !== substr( $subnet_bin, 0, $full_bytes ) ) {
			return false;
		}

		if ( $rem_bits > 0 ) {
			$mask = ( 0xFF << ( 8 - $rem_bits ) ) & 0xFF;
			if ( ( ord( $ip_bin[ $full_bytes ] ) & $mask ) !== ( ord( $subnet_bin[ $full_bytes ] ) & $mask ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * List token records without hashes for the admin UI.
	 *
	 * @param int|null $user_id Optional filter by user ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_tokens( ?int $user_id = null ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'wp_mcp_tokens';

		if ( null !== $user_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT id, user_id, label, token_prefix, scopes, allowed_ips, expires_at, last_used_at, created_at, revoked_at FROM %i WHERE user_id = %d ORDER BY id DESC', $table, $user_id ),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT id, user_id, label, token_prefix, scopes, allowed_ips, expires_at, last_used_at, created_at, revoked_at FROM %i ORDER BY id DESC', $table ),
				ARRAY_A
			);
		}

		if ( ! is_array( $rows ) ) {
			return [];
		}

		return array_map(
			static function ( array $row ): array {
				$row['id']          = (int) $row['id'];
				$row['user_id']     = (int) $row['user_id'];
				$row['scopes']      = json_decode( (string) $row['scopes'], true ) ?: [];
				$row['allowed_ips'] = json_decode( (string) $row['allowed_ips'], true ) ?: [];
				return $row;
			},
			$rows
		);
	}

	/**
	 * Revoke a token immediately.
	 */
	public function revoke_token( int $token_id ): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'wp_mcp_tokens';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$table,
			[ 'revoked_at' => gmdate( 'Y-m-d H:i:s' ) ],
			[ 'id' => $token_id ],
			[ '%s' ],
			[ '%d' ]
		);

		return false !== $updated && $updated > 0;
	}
}
