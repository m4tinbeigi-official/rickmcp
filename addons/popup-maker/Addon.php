<?php
/**
 * RickMCP Add-on: Popup Maker.
 *
 * @package WpMcp\Addons\Packages\PopupMaker
 */

namespace WpMcp\Addons\Packages\PopupMaker;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists, inspects, and toggles Popup Maker popups.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'popup-maker';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'Popup_Maker' ) || defined( 'POPMAKE_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_pum_list_popups',
			[
				'module'      => 'addons',
				'title'       => 'Popup Maker: List Popups',
				'description' => 'List Popup Maker popups (post_type=popup).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [ 'limit' => [ 'type' => 'integer', 'default' => 25 ] ],
				],
				'callback'    => [ $this, 'tool_list_popups' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_pum_get_popup',
			[
				'module'      => 'addons',
				'title'       => 'Popup Maker: Get Popup Details',
				'description' => 'Retrieve Popup Maker popup content and popup_settings meta.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'popup_id' ],
					'properties' => [ 'popup_id' => [ 'type' => 'integer' ] ],
				],
				'callback'    => [ $this, 'tool_get_popup' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_pum_toggle_popup',
			[
				'module'      => 'addons',
				'title'       => 'Popup Maker: Toggle Popup Status',
				'description' => 'Publish or unpublish (draft) a Popup Maker popup with rollback.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [ 'type' => 'post', 'id' => absint( $args['popup_id'] ?? 0 ) ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'popup_id', 'enabled' ],
					'properties' => [
						'popup_id' => [ 'type' => 'integer' ],
						'enabled'  => [ 'type' => 'boolean' ],
					],
				],
				'callback'    => [ $this, 'tool_toggle_popup' ],
			]
		);
	}

	public function tool_list_popups( array $args ): array {
		$limit = min( 100, max( 1, absint( $args['limit'] ?? 25 ) ) );
		$posts = get_posts(
			[
				'post_type'      => 'popup',
				'post_status'    => 'any',
				'posts_per_page' => $limit,
			]
		);
		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'     => $p->ID,
				'title'  => $p->post_title,
				'status' => $p->post_status,
			];
		}
		return [ 'popups' => $items ];
	}

	public function tool_get_popup( array $args ) {
		$pid  = absint( $args['popup_id'] ?? 0 );
		$post = get_post( $pid );
		if ( ! $post || 'popup' !== $post->post_type ) {
			return new \WP_Error( 'wp_mcp_pum_not_found', __( 'Popup not found.', 'rickmcp' ) );
		}
		return [
			'id'       => $pid,
			'title'    => $post->post_title,
			'status'   => $post->post_status,
			'content'  => $post->post_content,
			'settings' => get_post_meta( $pid, 'popup_settings', true ),
		];
	}

	public function tool_toggle_popup( array $args ) {
		$pid  = absint( $args['popup_id'] ?? 0 );
		$post = get_post( $pid );
		if ( ! $post || 'popup' !== $post->post_type ) {
			return new \WP_Error( 'wp_mcp_pum_not_found', __( 'Popup not found.', 'rickmcp' ) );
		}
		$status = ! empty( $args['enabled'] ) ? 'publish' : 'draft';
		wp_update_post( [ 'ID' => $pid, 'post_status' => $status ] );
		return [ 'updated' => true, 'popup_id' => $pid, 'status' => $status ];
	}
}
