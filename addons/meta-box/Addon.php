<?php
/**
 * RickMCP Add-on: Meta Box Custom Fields.
 *
 * @package WpMcp\Addons\Packages\MetaBox
 */

namespace WpMcp\Addons\Packages\MetaBox;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Meta Box custom fields with rollback snapshot.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'meta-box';
	}

	public function is_target_plugin_active(): bool {
		return function_exists( 'rwmb_meta' ) || defined( 'RWMB_VER' ) || class_exists( 'RW_Meta_Box' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_metabox_get_fields',
			[
				'module'      => 'addons',
				'title'       => 'Meta Box: Get Post Field Values',
				'description' => 'Retrieve Meta Box field values for a post or custom post type.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id'    => [ 'type' => 'integer' ],
						'field_keys' => [
							'type'  => 'array',
							'items' => [ 'type' => 'string' ],
						],
					],
				],
				'callback'    => [ $this, 'tool_get_fields' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_metabox_update_fields',
			[
				'module'      => 'addons',
				'title'       => 'Meta Box: Update Post Fields',
				'description' => 'Update Meta Box field values for a post with rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['post_id'] ) ? [ 'type' => 'post', 'id' => absint( $args['post_id'] ) ] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id', 'fields' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
						'fields'  => [
							'type'                 => 'object',
							'additionalProperties' => true,
						],
					],
				],
				'callback'    => [ $this, 'tool_update_fields' ],
			]
		);
	}

	public function tool_get_fields( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$keys    = is_array( $args['field_keys'] ?? null ) ? $args['field_keys'] : [];

		if ( 0 === $post_id ) {
			return new \WP_Error( 'wp_mcp_invalid_post_id', __( 'Valid post ID required.', 'rickmcp' ) );
		}

		$results = [];
		if ( ! empty( $keys ) ) {
			foreach ( $keys as $k ) {
				$val = function_exists( 'rwmb_meta' ) ? rwmb_meta( $k, [], $post_id ) : get_post_meta( $post_id, $k, true );
				$results[ $k ] = $val;
			}
		} else {
			$all = get_post_meta( $post_id );
			foreach ( $all as $k => $v ) {
				if ( 0 !== strpos( $k, '_' ) ) {
					$results[ $k ] = maybe_unserialize( $v[0] ?? '' );
				}
			}
		}

		return [
			'post_id' => $post_id,
			'fields'  => $results,
		];
	}

	public function tool_update_fields( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$fields  = is_array( $args['fields'] ?? null ) ? $args['fields'] : [];

		if ( 0 === $post_id || empty( $fields ) ) {
			return new \WP_Error( 'wp_mcp_invalid_args', __( 'Post ID and fields array required.', 'rickmcp' ) );
		}

		$updated = [];
		foreach ( $fields as $k => $v ) {
			$clean_key = sanitize_key( $k );
			if ( function_exists( 'rwmb_set_meta' ) ) {
				rwmb_set_meta( $post_id, $clean_key, $v );
			} else {
				update_post_meta( $post_id, $clean_key, $v );
			}
			$updated[ $clean_key ] = $v;
		}

		return [
			'post_id' => $post_id,
			'updated' => $updated,
		];
	}
}
