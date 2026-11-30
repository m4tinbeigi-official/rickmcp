<?php
/**
 * Sliding-window transient rate limiter.
 *
 * @package WpMcp\Security
 */

namespace WpMcp\Security;

use WpMcp\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prevents runaway AI tool loops or brute-force attempts via per-minute quotas.
 */
class RateLimiter {

	/**
	 * Consume one request quota unit for the given auth context.
	 *
	 * @param array<string, mixed> $auth_context Authenticated caller details.
	 * @return true|\WP_Error
	 */
	public function check_and_increment( array $auth_context ) {
		$settings = Plugin::get_settings();
		$limit    = max( 1, (int) ( $settings['rate_limit_per_minute'] ?? 120 ) );

		$token_id = (int) ( $auth_context['token_id'] ?? 0 );
		$user_id  = (int) ( $auth_context['user_id'] ?? 0 );
		$ip       = (string) ( $auth_context['ip'] ?? '0.0.0.0' );

		$bucket_id = $token_id > 0
			? 'tok_' . $token_id
			: ( $user_id > 0 ? 'usr_' . $user_id : 'ip_' . md5( $ip ) );

		$minute_slot = (string) floor( time() / 60 );
		$key         = 'wp_mcp_rl_' . $bucket_id . '_' . $minute_slot;

		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			if ( $count === $limit ) {
				Plugin::send_security_alert(
					'Rate Limit Exceeded',
					sprintf( 'Bucket %s (IP: %s) exceeded threshold of %d requests/min.', $bucket_id, $ip, $limit )
				);
			}
			return new \WP_Error(
				'wp_mcp_rate_limited',
				sprintf(
					/* translators: %d: requests per minute limit */
					__( 'Rate limit exceeded (%d requests per minute). Please retry shortly.', 'rickmcp' ),
					$limit
				),
				[ 'status' => 429 ]
			);
		}

		set_transient( $key, $count + 1, 90 );

		return true;
	}
}
