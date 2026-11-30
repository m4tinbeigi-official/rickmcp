<?php
/**
 * RickMCP Add-on: FluentCRM.
 *
 * @package WpMcp\Addons\Packages\FluentCrm
 */

namespace WpMcp\Addons\Packages\FluentCrm;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes FluentCRM contacts, lists, and tags inspection.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'fluent-crm';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'FLUENTCRM' ) || function_exists( 'FluentCrmApi' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_fcrm_list_contacts',
			[
				'module'      => 'addons',
				'title'       => 'FluentCRM: List Contacts',
				'description' => 'List FluentCRM subscribers/contacts.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [ 'limit' => [ 'type' => 'integer', 'default' => 25 ] ],
				],
				'callback'    => [ $this, 'tool_list_contacts' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_fcrm_list_lists',
			[
				'module'      => 'addons',
				'title'       => 'FluentCRM: List Contact Lists',
				'description' => 'List FluentCRM contact lists.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_lists' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_fcrm_list_tags',
			[
				'module'      => 'addons',
				'title'       => 'FluentCRM: List Tags',
				'description' => 'List FluentCRM contact tags.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_tags' ],
			]
		);
	}

	public function tool_list_contacts( array $args ): array {
		global $wpdb;
		$limit = min( 100, max( 1, absint( $args['limit'] ?? 25 ) ) );
		if ( ! isset( $wpdb->prefix ) ) {
			return [ 'contacts' => [] ];
		}
		$table = $wpdb->prefix . 'fc_subscribers';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return [ 'contacts' => [] ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, first_name, last_name, email, status, created_at FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		return [ 'contacts' => is_array( $rows ) ? $rows : [] ];
	}

	public function tool_list_lists(): array {
		global $wpdb;
		if ( ! isset( $wpdb->prefix ) ) {
			return [ 'lists' => [] ];
		}
		$table = $wpdb->prefix . 'fc_lists';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return [ 'lists' => [] ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT id, title, slug FROM {$table} ORDER BY id DESC LIMIT 100", ARRAY_A );
		return [ 'lists' => is_array( $rows ) ? $rows : [] ];
	}

	public function tool_list_tags(): array {
		global $wpdb;
		if ( ! isset( $wpdb->prefix ) ) {
			return [ 'tags' => [] ];
		}
		$table = $wpdb->prefix . 'fc_tags';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return [ 'tags' => [] ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT id, title, slug FROM {$table} ORDER BY id DESC LIMIT 100", ARRAY_A );
		return [ 'tags' => is_array( $rows ) ? $rows : [] ];
	}
}
