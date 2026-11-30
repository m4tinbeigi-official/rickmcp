<?php
/**
 * RickMCP Add-on: WPBakery Page Builder.
 *
 * @package WpMcp\Addons\Packages\Wpbakery
 */

namespace WpMcp\Addons\Packages\Wpbakery;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects and manages WPBakery Page Builder post metadata and templates.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'wpbakery';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'WPB_VC_VERSION' ) || class_exists( 'Vc_Manager' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_wpb_get_post_data',
			[
				'module'      => 'addons',
				'title'       => 'WPBakery: Get Post Data',
				'description' => 'Retrieve WPBakery active flag, custom CSS, and shortcode content for a post.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [ 'post_id' => [ 'type' => 'integer' ] ],
				],
				'callback'    => [ $this, 'tool_get_post_data' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wpb_update_custom_css',
			[
				'module'      => 'addons',
				'title'       => 'WPBakery: Update Post Custom CSS',
				'description' => 'Update _wpb_shortcodes_custom_css for a post with rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [ 'type' => 'post', 'id' => absint( $args['post_id'] ?? 0 ) ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id', 'css' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
						'css'     => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_update_custom_css' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wpb_list_templates',
			[
				'module'      => 'addons',
				'title'       => 'WPBakery: List Saved Templates',
				'description' => 'List saved WPBakery templates from wp_options (wpb_js_templates).',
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

	public function tool_get_post_data( array $args ) {
		$pid  = absint( $args['post_id'] ?? 0 );
		$post = get_post( $pid );
		if ( ! $post ) {
			return new \WP_Error( 'wp_mcp_wpb_invalid_post', __( 'Post not found.', 'rickmcp' ) );
		}
		return [
			'post_id'    => $pid,
			'vc_enabled' => 'true' === (string) get_post_meta( $pid, '_wpb_vc_js_status', true ),
			'custom_css' => (string) get_post_meta( $pid, '_wpb_shortcodes_custom_css', true ),
			'content'    => $post->post_content,
		];
	}

	public function tool_update_custom_css( array $args ) {
		$pid = absint( $args['post_id'] ?? 0 );
		if ( $pid <= 0 || ! get_post( $pid ) ) {
			return new \WP_Error( 'wp_mcp_wpb_invalid_post', __( 'Post not found.', 'rickmcp' ) );
		}
		$css = wp_strip_all_tags( (string) ( $args['css'] ?? '' ) );
		update_post_meta( $pid, '_wpb_shortcodes_custom_css', $css );
		return [ 'updated' => true, 'post_id' => $pid, 'custom_css' => $css ];
	}

	public function tool_list_templates(): array {
		$templates = get_option( 'wpb_js_templates', [] );
		return [ 'templates' => is_array( $templates ) ? $templates : [] ];
	}
}
