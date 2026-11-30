<?php
/**
 * RickMCP Add-on: Wordfence Security.
 *
 * @package WpMcp\Addons\Packages\Wordfence
 */

namespace WpMcp\Addons\Packages\Wordfence;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Wordfence firewall inspection and blocked IP audits.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'wordfence';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'wordfence' ) || defined( 'WORDFENCE_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_wordfence_get_status',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: Get Security Status',
				'description' => 'Retrieve Wordfence firewall status, WAF mode, and scan summary.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_status' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wordfence_list_blocked_ips',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: List Blocked IPs',
				'description' => 'List IP addresses currently blocked by Wordfence firewall rules.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'limit' => [ 'type' => 'integer', 'default' => 50 ],
					],
				],
				'callback'    => [ $this, 'tool_list_blocked_ips' ],
			]
		);
	}

	public function tool_get_status(): array {
		$waf_status = get_option( 'wordfence_wafStatus', 'disabled' );
		$version    = defined( 'WORDFENCE_VERSION' ) ? WORDFENCE_VERSION : 'unknown';

		return [
			'wordfence_version' => $version,
			'firewall_status'   => $waf_status,
		];
	}

	public function tool_list_blocked_ips( array $args ): array {
		global $wpdb;
		$limit = max( 1, min( 100, absint( $args['limit'] ?? 50 ) ) );
		$table = $wpdb->prefix . 'wfblocks7';
		$ips   = [];

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, IP, blockedTime, reason FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ips  = is_array( $rows ) ? $rows : [];
		}

		return [
			'total'       => count( $ips ),
			'blocked_ips' => $ips,
		];
	}
}
