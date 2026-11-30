<?php
/**
 * RickMCP Add-on: Beaver Builder.
 *
 * @package WpMcp\Addons\Packages\BeaverBuilder
 */

namespace WpMcp\Addons\Packages\BeaverBuilder;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects Beaver Builder layouts, saved templates, and clears builder asset caches.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'beaver-builder';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'FL_BUILDER_VERSION' ) || class_exists( 'FLBuilderModel' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_bb_get_layout',
			[
				'module'      => 'addons',
				'title'       => 'Beaver Builder: Get Layout Data',
				'description' => 'Retrieve Beaver Builder _fl_builder_data nodes and enabled status for a post.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [ 'post_id' => [ 'type' => 'integer' ] ],
				],
				'callback'    => [ $this, 'tool_get_layout' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_bb_list_templates',
			[
				'module'      => 'addons',
				'title'       => 'Beaver Builder: List Templates',
				'description' => 'List saved Beaver Builder templates (fl-builder-template).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [ 'limit' => [ 'type' => 'integer', 'default' => 25 ] ],
				],
				'callback'    => [ $this, 'tool_list_templates' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_bb_clear_cache',
			[
				'module'      => 'addons',
				'title'       => 'Beaver Builder: Clear Asset Cache',
				'description' => 'Clear compiled CSS/JS asset cache in Beaver Builder.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_clear_cache' ],
			]
		);
	}

	public function tool_get_layout( array $args ) {
		$pid = absint( $args['post_id'] ?? 0 );
		if ( $pid <= 0 || ! get_post( $pid ) ) {
			return new \WP_Error( 'wp_mcp_bb_invalid_post', __( 'Post not found.', 'rickmcp' ) );
		}
		$enabled = (bool) get_post_meta( $pid, '_fl_builder_enabled', true );
		$data    = get_post_meta( $pid, '_fl_builder_data', true );
		return [
			'post_id' => $pid,
			'enabled' => $enabled,
			'nodes'   => is_array( $data ) ? $data : [],
		];
	}

	public function tool_list_templates( array $args ): array {
		$limit = min( 100, max( 1, absint( $args['limit'] ?? 25 ) ) );
		$posts = get_posts(
			[
				'post_type'      => 'fl-builder-template',
				'post_status'    => 'any',
				'posts_per_page' => $limit,
			]
		);
		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [ 'id' => $p->ID, 'title' => $p->post_title, 'status' => $p->post_status ];
		}
		return [ 'templates' => $items ];
	}

	public function tool_clear_cache(): array {
		if ( class_exists( 'FLBuilderModel' ) && method_exists( 'FLBuilderModel', 'delete_asset_cache_for_all_posts' ) ) {
			\FLBuilderModel::delete_asset_cache_for_all_posts();
			return [ 'cleared' => true, 'method' => 'FLBuilderModel' ];
		}
		do_action( 'fl_builder_cache_cleared' );
		return [ 'cleared' => true, 'method' => 'action_hook' ];
	}
}
