<?php
/**
 * WP-MCP Add-on: Redirection.
 *
 * @package WpMcp\Addons\Packages\Redirection
 */

namespace WpMcp\Addons\Packages\Redirection;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;
use WpMcp\Security\Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages WordPress Redirection plugin rules safely.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'redirection';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'REDIRECTION_VERSION' ) || class_exists( 'Red_Item' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_redirection_list_rules',
			[
				'module'      => 'addons',
				'title'       => 'Redirection: List Active Redirect Rules',
				'description' => 'List configured URL redirects, HTTP codes, and hit counts.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'limit' => [ 'type' => 'integer', 'default' => 50 ],
					],
				],
				'callback'    => [ $this, 'tool_list_rules' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_redirection_create_rule',
			[
				'module'      => 'addons',
				'title'       => 'Redirection: Create Redirect Rule',
				'description' => 'Create a 301, 302, or 307 URL redirect rule via Red_Item.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'source_url', 'target_url' ],
					'properties' => [
						'source_url'  => [ 'type' => 'string' ],
						'target_url'  => [ 'type' => 'string' ],
						'action_code' => [ 'type' => 'integer', 'enum' => [ 301, 302, 307 ], 'default' => 301 ],
						'group_id'    => [ 'type' => 'integer', 'default' => 1 ],
					],
				],
				'callback'    => [ $this, 'tool_create_rule' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_redirection_delete_rule',
			[
				'module'      => 'addons',
				'title'       => 'Redirection: Delete Redirect Rule (Dry-Run Guarded)',
				'description' => 'Delete a redirect rule by ID with two-phase dry_run confirmation.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'bulk',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'rule_id' ],
					'properties' => [
						'rule_id'            => [ 'type' => 'integer' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_delete_rule' ],
			]
		);
	}

	/**
	 * List redirect rules.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_rules( array $args ): array {
		global $wpdb;

		$limit = max( 1, min( 100, absint( $args['limit'] ?? 50 ) ) );
		$table = $wpdb->prefix . 'redirection_items';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, url, action_data, action_code, status, last_count FROM `{$table}` ORDER BY id DESC LIMIT %d", $limit ),
			ARRAY_A
		);

		return [ 'rules' => is_array( $rows ) ? $rows : [] ];
	}

	/**
	 * Create a redirect rule.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_create_rule( array $args ) {
		if ( ! class_exists( 'Red_Item' ) ) {
			return new \WP_Error( 'wp_mcp_redirection_missing', __( 'Red_Item class unavailable.', 'rickmcp' ) );
		}

		$source = '/' . ltrim( sanitize_text_field( (string) ( $args['source_url'] ?? '' ) ), '/' );
		$target = esc_url_raw( (string) ( $args['target_url'] ?? '' ) );
		$code   = in_array( (int) ( $args['action_code'] ?? 301 ), [ 301, 302, 307 ], true ) ? (int) $args['action_code'] : 301;

		$item = \Red_Item::create(
			[
				'url'         => $source,
				'action_data' => [ 'url' => $target ],
				'action_type' => 'url',
				'action_code' => $code,
				'match_type'  => 'url',
				'group_id'    => max( 1, absint( $args['group_id'] ?? 1 ) ),
			]
		);

		if ( is_wp_error( $item ) ) {
			return $item;
		}

		return [
			'created'     => true,
			'id'          => method_exists( $item, 'get_id' ) ? $item->get_id() : 0,
			'source_url'  => $source,
			'target_url'  => $target,
			'action_code' => $code,
		];
	}

	/**
	 * Delete redirect rule safely.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_delete_rule( array $args, Guard $guard ) {
		$rule_id = absint( $args['rule_id'] ?? 0 );
		if ( ! class_exists( 'Red_Item' ) || $rule_id <= 0 ) {
			return new \WP_Error( 'wp_mcp_redirection_not_found', __( 'Redirect rule not found.', 'rickmcp' ) );
		}

		$item = \Red_Item::get_by_id( $rule_id );
		if ( ! $item ) {
			return new \WP_Error( 'wp_mcp_redirection_not_found', __( 'Redirect rule not found.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_redirection_delete_rule',
			$args,
			[
				'rule_id' => $rule_id,
				'source'  => method_exists( $item, 'get_url' ) ? $item->get_url() : '',
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		$item->delete();

		return [
			'deleted' => true,
			'rule_id' => $rule_id,
		];
	}
}
