<?php
/**
 * Two-Phase Dry-Run Confirmation Token Manager.
 *
 * @package WpMcp\Security
 */

namespace WpMcp\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Issues and verifies single-use confirmation tokens bound to user, tool, and payload hash.
 */
class ConfirmationManager {

	/**
	 * Confirmation token validity window in seconds.
	 */
	public const TTL_SECONDS = 300;

	/**
	 * Get dynamic TTL seconds based on plugin configuration.
	 */
	public function get_ttl_seconds(): int {
		$settings    = \WpMcp\Plugin::get_settings();
		$ttl_minutes = (int) ( $settings['confirmation_ttl_minutes'] ?? 10 );
		return max( 60, min( 3600, $ttl_minutes * 60 ) );
	}

	/**
	 * Issue a short-lived confirmation token after generating a Dry-Run preview.
	 *
	 * @param int                  $user_id   WordPress user ID.
	 * @param string               $tool_name Tool identifier.
	 * @param array<string, mixed> $args      Tool input arguments.
	 */
	public function issue_token( int $user_id, string $tool_name, array $args ): string {
		$payload_hash = $this->compute_payload_hash( $args );

		try {
			$token = 'wpmcp_confirm_' . bin2hex( random_bytes( 12 ) );
		} catch ( \Exception $e ) {
			$token = 'wpmcp_confirm_' . wp_generate_password( 24, false, false );
		}

		$record = [
			'user_id'      => $user_id,
			'tool_name'    => $tool_name,
			'payload_hash' => $payload_hash,
			'issued_at'    => time(),
		];

		set_transient( $this->transient_key( $token ), $record, $this->get_ttl_seconds() );

		return $token;
	}

	/**
	 * Verify and consume a confirmation token.
	 *
	 * @param string               $token     Confirmation token supplied by client.
	 * @param int                  $user_id   Current WordPress user ID.
	 * @param string               $tool_name Tool identifier being executed.
	 * @param array<string, mixed> $args      Tool input arguments.
	 * @return true|\WP_Error
	 */
	public function consume_token( string $token, int $user_id, string $tool_name, array $args ) {
		$token = trim( $token );
		if ( '' === $token ) {
			return new \WP_Error( 'wp_mcp_confirmation_required', __( 'A valid confirmation_token from a dry_run preview is required.', 'rickmcp' ) );
		}

		$key    = $this->transient_key( $token );
		$record = get_transient( $key );

		if ( ! is_array( $record ) ) {
			return new \WP_Error( 'wp_mcp_confirmation_expired', __( 'Confirmation token is invalid or expired. Run dry_run again.', 'rickmcp' ) );
		}

		if ( (int) ( $record['user_id'] ?? 0 ) !== $user_id ) {
			return new \WP_Error( 'wp_mcp_confirmation_user_mismatch', __( 'Confirmation token belongs to a different user.', 'rickmcp' ) );
		}

		if ( (string) ( $record['tool_name'] ?? '' ) !== $tool_name ) {
			return new \WP_Error( 'wp_mcp_confirmation_tool_mismatch', __( 'Confirmation token does not match this tool.', 'rickmcp' ) );
		}

		$expected_hash = $this->compute_payload_hash( $args );
		if ( ! hash_equals( (string) ( $record['payload_hash'] ?? '' ), $expected_hash ) ) {
			return new \WP_Error( 'wp_mcp_confirmation_payload_mismatch', __( 'Arguments changed after dry_run preview. Run dry_run again with identical parameters.', 'rickmcp' ) );
		}

		delete_transient( $key );

		return true;
	}

	/**
	 * Compute deterministic SHA-256 hash over normalized arguments (ignoring control keys).
	 *
	 * @param array<string, mixed> $args Input arguments.
	 */
	private function compute_payload_hash( array $args ): string {
		unset( $args['dry_run'], $args['confirmation_token'] );
		$normalized = $this->ksort_recursive( $args );
		return hash( 'sha256', (string) wp_json_encode( $normalized ) );
	}

	/**
	 * Recursively sort array keys for stable hashing.
	 *
	 * @param mixed $value Value to sort.
	 * @return mixed
	 */
	private function ksort_recursive( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( ! empty( $value ) && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}
		foreach ( $value as $k => $v ) {
			$value[ $k ] = $this->ksort_recursive( $v );
		}
		return $value;
	}

	private function transient_key( string $token ): string {
		return 'wp_mcp_cfm_' . hash( 'sha256', $token );
	}
}
