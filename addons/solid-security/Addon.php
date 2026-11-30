<?php
/**
 * RickMCP Add-on: Solid Security (iThemes Security).
 *
 * @package WpMcp\Addons\Packages\SolidSecurity
 */

namespace WpMcp\Addons\Packages\SolidSecurity;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects Solid Security active modules and lockouts.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'solid-security';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'ITSEC_Core' ) || defined( 'ITSEC_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_solidsec_get_status',
			[
				'module'      => 'addons',
				'title'       => 'Solid Security: Get Status',
				'description' => 'Inspect active Solid Security modules and global configuration.',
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
			'wp_mcp_solidsec_list_lockouts',
			[
				'module'      => 'addons',
				'title'       => 'Solid Security: List Active Lockouts',
				'description' => 'List active IP/user lockouts recorded by Solid Security.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [ 'limit' => [ 'type' => 'integer', 'default' => 25 ] ],
				],
				'callback'    => [ $this, 'tool_list_lockouts' ],
			]
		);
	}

	public function tool_get_status(): array {
		$storage = get_option( 'itsec-storage', [] );
		$modules = is_array( $storage ) ? array_keys( $storage ) : [];
		return [
			'active_modules' => $modules,
			'module_count'   => count( $modules ),
		];
	}

	public function tool_list_lockouts( array $args ): array {
		global $wpdb;
		$limit = min( 100, max( 1, absint( $args['limit'] ?? 25 ) ) );
		if ( ! isset( $wpdb->prefix ) ) {
			return [ 'lockouts' => [] ];
		}
		$table = $wpdb->prefix . 'itsec_lockouts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			return [ 'lockouts' => [] ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT lockout_id, lockout_type, lockout_start, lockout_expire, lockout_host FROM {$table} ORDER BY lockout_id DESC LIMIT %d", $limit ), ARRAY_A );
		return [ 'lockouts' => is_array( $rows ) ? $rows : [] ];
	}
}
