<?php
/**
 * RickMCP Add-on: Elementor Page Builder.
 *
 * @package WpMcp\Addons\Packages\Elementor
 */

namespace WpMcp\Addons\Packages\Elementor;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes Elementor page data, widget text updates, templates, and CSS cache regeneration.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'elementor';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'ELEMENTOR_VERSION' ) || class_exists( '\\Elementor\\Plugin' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_elementor_get_page_data',
			[
				'module'      => 'addons',
				'title'       => 'Elementor: Get Page Widget Tree',
				'description' => 'Read decoded _elementor_data layout tree and widget IDs/settings for an Elementor-built page or post.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_page_data' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_elementor_update_widget_text',
			[
				'module'      => 'addons',
				'title'       => 'Elementor: Update Widget Text/Settings',
				'description' => 'Update settings (e.g., title, editor, text, link) on a specific Elementor element_id with snapshot rollback.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [
					'type'    => 'post_meta',
					'id'      => absint( $args['post_id'] ?? 0 ),
					'context' => [ 'keys' => [ '_elementor_data' ] ],
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id', 'element_id', 'settings' ],
					'properties' => [
						'post_id'    => [ 'type' => 'integer' ],
						'element_id' => [ 'type' => 'string' ],
						'settings'   => [ 'type' => 'object' ],
					],
				],
				'callback'    => [ $this, 'tool_update_widget_text' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_elementor_list_templates',
			[
				'module'      => 'addons',
				'title'       => 'Elementor: List Library Templates',
				'description' => 'List saved Elementor Library templates (pages, sections, headers, footers).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'limit' => [ 'type' => 'integer', 'default' => 30 ],
					],
				],
				'callback'    => [ $this, 'tool_list_templates' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_elementor_clear_cache',
			[
				'module'      => 'addons',
				'title'       => 'Elementor: Regenerate CSS Cache',
				'description' => 'Clear and regenerate Elementor CSS files cache after layout or styling updates.',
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

	/**
	 * Decode _elementor_data for a post.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_page_data( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		if ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Post not found or permission denied.', 'rickmcp' ) );
		}

		$raw  = (string) get_post_meta( $post_id, '_elementor_data', true );
		$tree = '' !== $raw ? json_decode( $raw, true ) : [];

		return [
			'post_id'     => $post_id,
			'edit_mode'   => get_post_meta( $post_id, '_elementor_edit_mode', true ),
			'template'    => get_post_meta( $post_id, '_wp_page_template', true ),
			'elements'    => is_array( $tree ) ? $tree : [],
		];
	}

	/**
	 * Recursively update settings on an Elementor element ID.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_widget_text( array $args ) {
		$post_id    = absint( $args['post_id'] ?? 0 );
		$element_id = sanitize_text_field( (string) ( $args['element_id'] ?? '' ) );
		$new_fields = is_array( $args['settings'] ?? null ) ? $args['settings'] : [];

		if ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Post not found or permission denied.', 'rickmcp' ) );
		}

		$raw  = (string) get_post_meta( $post_id, '_elementor_data', true );
		$tree = json_decode( $raw, true );
		if ( ! is_array( $tree ) ) {
			return new \WP_Error( 'wp_mcp_elementor_empty', __( 'No Elementor layout data found on this post.', 'rickmcp' ) );
		}

		$found = false;
		$tree  = $this->patch_element( $tree, $element_id, $new_fields, $found );

		if ( ! $found ) {
			return new \WP_Error( 'wp_mcp_element_not_found', __( 'Target Elementor element_id not found.', 'rickmcp' ) );
		}

		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
		delete_post_meta( $post_id, '_elementor_css' );

		return [
			'post_id'    => $post_id,
			'element_id' => $element_id,
			'updated'    => true,
		];
	}

	/**
	 * List saved Elementor library templates.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_templates( array $args ): array {
		$query = new \WP_Query(
			[
				'post_type'      => 'elementor_library',
				'post_status'    => 'publish',
				'posts_per_page' => max( 1, min( 100, absint( $args['limit'] ?? 30 ) ) ),
			]
		);

		$templates = [];
		foreach ( $query->posts as $tpl ) {
			if ( ! $tpl instanceof \WP_Post ) {
				continue;
			}
			$templates[] = [
				'id'    => (int) $tpl->ID,
				'title' => $tpl->post_title,
				'type'  => get_post_meta( $tpl->ID, '_elementor_template_type', true ),
			];
		}

		return [ 'templates' => $templates ];
	}

	/**
	 * Regenerate Elementor CSS cache.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_clear_cache(): array {
		if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			return [ 'cleared' => true ];
		}

		return [ 'cleared' => false, 'reason' => 'Elementor files_manager unavailable.' ];
	}

	/**
	 * Recursively locate and patch an Elementor element.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $target_id  Target element ID.
	 * @param array<string, mixed>             $new_fields Settings to merge.
	 * @param bool                             $found      Pass-by-ref flag.
	 * @return array<int, array<string, mixed>>
	 */
	private function patch_element( array $elements, string $target_id, array $new_fields, bool &$found ): array {
		foreach ( $elements as &$el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( (string) ( $el['id'] ?? '' ) === $target_id ) {
				$el['settings'] = is_array( $el['settings'] ?? null ) ? $el['settings'] : [];
				foreach ( $new_fields as $k => $v ) {
					$clean_k                   = sanitize_key( (string) $k );
					$el['settings'][ $clean_k ] = is_string( $v ) ? wp_kses_post( $v ) : $v;
				}
				$found = true;
				break;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = $this->patch_element( $el['elements'], $target_id, $new_fields, $found );
				if ( $found ) {
					break;
				}
			}
		}
		return $elements;
	}
}
