<?php
/**
 * RickMCP Add-on: Divi Builder & Theme.
 *
 * @package WpMcp\Addons\Packages\Divi
 */

namespace WpMcp\Addons\Packages\Divi;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Divi builder page status and Divi Library templates.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'divi';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'divi' === $slug || defined( 'ET_BUILDER_VERSION' ) || function_exists( 'et_setup_theme' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_divi_get_page_layout',
			[
				'module'      => 'addons',
				'title'       => 'Divi: Get Page Builder Layout',
				'description' => 'Retrieve Divi builder status, raw content, and settings for a post.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_page_layout' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_divi_list_library_templates',
			[
				'module'      => 'addons',
				'title'       => 'Divi: List Library Templates',
				'description' => 'List Divi Library layout templates (et_pb_layout post type).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_library_templates' ],
			]
		);
	}

	public function tool_get_page_layout( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$post    = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		$is_builder_used = 'on' === get_post_meta( $post_id, '_et_pb_use_builder', true );

		return [
			'post_id'        => $post_id,
			'builder_active' => $is_builder_used,
			'content'        => $post->post_content,
		];
	}

	public function tool_list_library_templates(): array {
		$posts = get_posts(
			[
				'post_type'      => 'et_pb_layout',
				'post_status'    => 'any',
				'posts_per_page' => 100,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'    => $p->ID,
				'title' => $p->post_title,
				'type'  => get_post_meta( $p->ID, '_et_pb_built_for_post_type', true ),
			];
		}

		return [
			'total'     => count( $items ),
			'templates' => $items,
		];
	}
}
