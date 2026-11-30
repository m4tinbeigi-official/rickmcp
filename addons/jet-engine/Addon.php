<?php
/**
 * RickMCP Add-on: JetEngine Dynamic Content.
 *
 * @package WpMcp\Addons\Packages\JetEngine
 */

namespace WpMcp\Addons\Packages\JetEngine;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Crocoblock JetEngine post types, meta fields, and relations.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'jet-engine';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'Jet_Engine' ) || defined( 'JET_ENGINE_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_jetengine_list_cpt',
			[
				'module'      => 'addons',
				'title'       => 'JetEngine: List Custom Post Types',
				'description' => 'List Custom Post Types registered through JetEngine CPT builder.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_cpt' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_jetengine_get_meta_fields',
			[
				'module'      => 'addons',
				'title'       => 'JetEngine: Get Post Meta Fields',
				'description' => 'Retrieve JetEngine meta box field values for a specific post.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_meta_fields' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_jetengine_update_meta',
			[
				'module'      => 'addons',
				'title'       => 'JetEngine: Update Post Meta',
				'description' => 'Update JetEngine post custom field values with rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['post_id'] ) ? [ 'type' => 'post', 'id' => absint( $args['post_id'] ) ] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id', 'fields' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
						'fields'  => [ 'type' => 'object' ],
					],
				],
				'callback'    => [ $this, 'tool_update_meta' ],
			]
		);
	}

	public function tool_list_cpt(): array {
		$cpts = [];
		if ( class_exists( 'Jet_Engine' ) && isset( jet_engine()->cpt ) ) {
			$raw  = jet_engine()->cpt->data->get_raw();
			$cpts = is_array( $raw ) ? array_values( $raw ) : [];
		}

		return [
			'total' => count( $cpts ),
			'cpts'  => $cpts,
		];
	}

	public function tool_get_meta_fields( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		if ( 0 === $post_id ) {
			return new \WP_Error( 'wp_mcp_invalid_post_id', __( 'Valid post ID required.', 'rickmcp' ) );
		}

		$all    = get_post_meta( $post_id );
		$fields = [];
		foreach ( $all as $k => $v ) {
			if ( 0 !== strpos( $k, '_wp_' ) ) {
				$fields[ $k ] = maybe_unserialize( $v[0] ?? '' );
			}
		}

		return [
			'post_id' => $post_id,
			'fields'  => $fields,
		];
	}

	public function tool_update_meta( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$fields  = is_array( $args['fields'] ?? null ) ? $args['fields'] : [];

		if ( 0 === $post_id || empty( $fields ) ) {
			return new \WP_Error( 'wp_mcp_invalid_args', __( 'Post ID and fields required.', 'rickmcp' ) );
		}

		$updated = [];
		foreach ( $fields as $k => $v ) {
			$clean = sanitize_key( $k );
			update_post_meta( $post_id, $clean, $v );
			$updated[ $clean ] = $v;
		}

		return [
			'post_id' => $post_id,
			'updated' => $updated,
		];
	}
}
