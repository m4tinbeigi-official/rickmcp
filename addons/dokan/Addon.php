<?php
/**
 * RickMCP Add-on: Dokan Multivendor.
 *
 * @package WpMcp\Addons\Packages\Dokan
 */

namespace WpMcp\Addons\Packages\Dokan;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes Dokan multivendor marketplace inspection tools.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'dokan';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'WeDevs_Dokan' ) || defined( 'DOKAN_PLUGIN_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_dokan_list_vendors',
			[
				'module'      => 'addons',
				'title'       => 'Dokan: List Vendors',
				'description' => 'List registered Dokan marketplace vendors (seller role).',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [ 'limit' => [ 'type' => 'integer', 'default' => 25 ] ],
				],
				'callback'    => [ $this, 'tool_list_vendors' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_dokan_list_withdraws',
			[
				'module'      => 'addons',
				'title'       => 'Dokan: List Withdraw Requests',
				'description' => 'List Dokan vendor withdrawal requests.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [ 'limit' => [ 'type' => 'integer', 'default' => 25 ] ],
				],
				'callback'    => [ $this, 'tool_list_withdraws' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_dokan_get_settings',
			[
				'module'      => 'addons',
				'title'       => 'Dokan: Get Marketplace Settings',
				'description' => 'Inspect Dokan general and selling settings.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_settings' ],
			]
		);
	}

	public function tool_list_vendors( array $args ): array {
		$limit = min( 100, max( 1, absint( $args['limit'] ?? 25 ) ) );
		$users = get_users( [ 'role' => 'seller', 'number' => $limit ] );
		$items = [];
		foreach ( $users as $u ) {
			$store   = get_user_meta( $u->ID, 'dokan_profile_settings', true );
			$items[] = [
				'id'         => $u->ID,
				'login'      => $u->user_login,
				'store_name' => is_array( $store ) ? ( $store['store_name'] ?? '' ) : '',
				'enabled'    => 'yes' === get_user_meta( $u->ID, 'dokan_enable_selling', true ),
			];
		}
		return [ 'vendors' => $items ];
	}

	public function tool_list_withdraws( array $args ): array {
		global $wpdb;
		$limit = min( 100, max( 1, absint( $args['limit'] ?? 25 ) ) );
		if ( ! isset( $wpdb->prefix ) ) {
			return [ 'withdraws' => [] ];
		}
		$table = $wpdb->prefix . 'dokan_withdraw';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return [ 'withdraws' => [] ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, user_id, amount, method, status, date FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		return [ 'withdraws' => is_array( $rows ) ? $rows : [] ];
	}

	public function tool_get_settings(): array {
		return [
			'general' => get_option( 'dokan_general', [] ),
			'selling' => get_option( 'dokan_selling', [] ),
		];
	}
}
