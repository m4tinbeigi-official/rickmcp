<?php
/**
 * RickMCP Add-on: TablePress.
 *
 * @package WpMcp\Addons\Packages\Tablepress
 */

namespace WpMcp\Addons\Packages\Tablepress;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists, inspects, and updates TablePress tables.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'tablepress';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'TablePress' ) || defined( 'TABLEPRESS_ABSPATH' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_tablepress_list_tables',
			[
				'module'      => 'addons',
				'title'       => 'TablePress: List Tables',
				'description' => 'List all TablePress tables and their IDs.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_tables' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_tablepress_get_table',
			[
				'module'      => 'addons',
				'title'       => 'TablePress: Get Table',
				'description' => 'Retrieve rows and metadata for a TablePress table ID.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'table_id' ],
					'properties' => [ 'table_id' => [ 'type' => 'string' ] ],
				],
				'callback'    => [ $this, 'tool_get_table' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_tablepress_update_table',
			[
				'module'      => 'addons',
				'title'       => 'TablePress: Update Table Data',
				'description' => 'Update rows of a TablePress table with rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [ 'type' => 'post', 'id' => absint( ( get_option( 'tablepress_tables', [] )['table_post'][ (string) ( $args['table_id'] ?? '' ) ] ?? 0 ) ) ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'table_id', 'data' ],
					'properties' => [
						'table_id' => [ 'type' => 'string' ],
						'data'     => [ 'type' => 'array', 'items' => [ 'type' => 'array' ] ],
					],
				],
				'callback'    => [ $this, 'tool_update_table' ],
			]
		);
	}

	public function tool_list_tables(): array {
		$map    = get_option( 'tablepress_tables', [] );
		$posts  = is_array( $map['table_post'] ?? null ) ? $map['table_post'] : [];
		$tables = [];
		foreach ( $posts as $tid => $post_id ) {
			$post     = get_post( absint( $post_id ) );
			$tables[] = [
				'table_id' => (string) $tid,
				'post_id'  => absint( $post_id ),
				'name'     => $post ? $post->post_title : '',
			];
		}
		return [ 'tables' => $tables ];
	}

	public function tool_get_table( array $args ) {
		$tid     = sanitize_key( (string) ( $args['table_id'] ?? '' ) );
		$map     = get_option( 'tablepress_tables', [] );
		$post_id = absint( $map['table_post'][ $tid ] ?? 0 );
		$post    = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return new \WP_Error( 'wp_mcp_tablepress_not_found', __( 'TablePress table not found.', 'rickmcp' ) );
		}
		$rows = json_decode( (string) $post->post_content, true );
		return [
			'table_id' => $tid,
			'post_id'  => $post_id,
			'name'     => $post->post_title,
			'data'     => is_array( $rows ) ? $rows : [],
		];
	}

	public function tool_update_table( array $args ) {
		$tid     = sanitize_key( (string) ( $args['table_id'] ?? '' ) );
		$data    = $args['data'] ?? null;
		$map     = get_option( 'tablepress_tables', [] );
		$post_id = absint( $map['table_post'][ $tid ] ?? 0 );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return new \WP_Error( 'wp_mcp_tablepress_not_found', __( 'TablePress table not found.', 'rickmcp' ) );
		}
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'wp_mcp_tablepress_invalid_data', __( '2D array data is required.', 'rickmcp' ) );
		}
		wp_update_post( [ 'ID' => $post_id, 'post_content' => wp_json_encode( $data ) ] );
		return [ 'updated' => true, 'table_id' => $tid, 'rows' => count( $data ) ];
	}
}
