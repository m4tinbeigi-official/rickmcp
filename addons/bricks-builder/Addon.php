<?php
/**
 * RickMCP Add-on: Bricks Builder.
 *
 * @package WpMcp\Addons\Packages\BricksBuilder
 */

namespace WpMcp\Addons\Packages\BricksBuilder;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Bricks Builder page element trees (_bricks_page_content_2) and templates.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'bricks-builder';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'bricks' === $slug || defined( 'BRICKS_VERSION' ) || class_exists( 'Bricks\Theme' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_bricks_get_page_elements',
			[
				'module'      => 'addons',
				'title'       => 'Bricks: Get Page Elements',
				'description' => 'Retrieve Bricks builder JSON element tree for a post or page.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_page_elements' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_bricks_update_elements',
			[
				'module'      => 'addons',
				'title'       => 'Bricks: Update Page Elements',
				'description' => 'Update Bricks builder element tree for a post with rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['post_id'] ) ? [ 'type' => 'post', 'id' => absint( $args['post_id'] ) ] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id', 'elements' ],
					'properties' => [
						'post_id'  => [ 'type' => 'integer' ],
						'elements' => [ 'type' => 'array', 'description' => 'Array of Bricks element objects' ],
					],
				],
				'callback'    => [ $this, 'tool_update_elements' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_bricks_list_templates',
			[
				'module'      => 'addons',
				'title'       => 'Bricks: List Templates',
				'description' => 'List Bricks builder templates (bricks_template post type).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_templates' ],
			]
		);
	}

	public function tool_get_page_elements( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		if ( 0 === $post_id ) {
			return new \WP_Error( 'wp_mcp_invalid_post_id', __( 'Valid post ID required.', 'rickmcp' ) );
		}

		$elements = get_post_meta( $post_id, '_bricks_page_content_2', true );
		if ( ! is_array( $elements ) ) {
			$elements = [];
		}

		return [
			'post_id'       => $post_id,
			'element_count' => count( $elements ),
			'elements'      => $elements,
		];
	}

	public function tool_update_elements( array $args ) {
		$post_id  = absint( $args['post_id'] ?? 0 );
		$elements = is_array( $args['elements'] ?? null ) ? $args['elements'] : [];

		if ( 0 === $post_id ) {
			return new \WP_Error( 'wp_mcp_invalid_post_id', __( 'Valid post ID required.', 'rickmcp' ) );
		}

		update_post_meta( $post_id, '_bricks_page_content_2', $elements );

		return [
			'post_id' => $post_id,
			'updated' => true,
			'count'   => count( $elements ),
		];
	}

	public function tool_list_templates(): array {
		$posts = get_posts(
			[
				'post_type'      => 'bricks_template',
				'post_status'    => 'any',
				'posts_per_page' => 100,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'     => $p->ID,
				'title'  => $p->post_title,
				'type'   => get_post_meta( $p->ID, '_bricks_template_type', true ),
				'status' => $p->post_status,
			];
		}

		return [
			'total'     => count( $items ),
			'templates' => $items,
		];
	}
}
