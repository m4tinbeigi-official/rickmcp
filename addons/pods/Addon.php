<?php
/**
 * RickMCP Add-on: Pods Framework.
 *
 * @package WpMcp\Addons\Packages\Pods
 */

namespace WpMcp\Addons\Packages\Pods;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Pods custom content types and fields.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'pods';
	}

	public function is_target_plugin_active(): bool {
		return function_exists( 'pods' ) || class_exists( 'Pods' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_pods_list_types',
			[
				'module'      => 'addons',
				'title'       => 'Pods: List Registered Pods',
				'description' => 'List all content types and taxonomies managed by Pods framework.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_types' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_pods_get_fields',
			[
				'module'      => 'addons',
				'title'       => 'Pods: Get Pod Item Fields',
				'description' => 'Retrieve field values for a specific Pod item.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'pod', 'item_id' ],
					'properties' => [
						'pod'     => [ 'type' => 'string', 'description' => 'Pod name e.g. book or post' ],
						'item_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_fields' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_pods_save_field',
			[
				'module'      => 'addons',
				'title'       => 'Pods: Save Pod Field Value',
				'description' => 'Update or save a field value on a Pod item with rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['item_id'] ) ? [ 'type' => 'post', 'id' => absint( $args['item_id'] ) ] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'pod', 'item_id', 'field', 'value' ],
					'properties' => [
						'pod'     => [ 'type' => 'string' ],
						'item_id' => [ 'type' => 'integer' ],
						'field'   => [ 'type' => 'string' ],
						'value'   => [ 'description' => 'New field value' ],
					],
				],
				'callback'    => [ $this, 'tool_save_field' ],
			]
		);
	}

	public function tool_list_types(): array {
		$types = [];
		if ( function_exists( 'pods_api' ) ) {
			$api   = pods_api();
			$types = $api->load_pods( [ 'names' => true ] );
		}

		return [
			'total' => count( $types ),
			'pods'  => $types,
		];
	}

	public function tool_get_fields( array $args ) {
		$pod_name = sanitize_key( (string) ( $args['pod'] ?? '' ) );
		$item_id  = absint( $args['item_id'] ?? 0 );

		if ( function_exists( 'pods' ) ) {
			$pod = pods( $pod_name, $item_id );
			if ( $pod && $pod->exists() ) {
				return [
					'pod'     => $pod_name,
					'item_id' => $item_id,
					'fields'  => $pod->fields(),
				];
			}
		}

		return [
			'pod'     => $pod_name,
			'item_id' => $item_id,
			'fields'  => get_post_meta( $item_id ),
		];
	}

	public function tool_save_field( array $args ) {
		$pod_name = sanitize_key( (string) ( $args['pod'] ?? '' ) );
		$item_id  = absint( $args['item_id'] ?? 0 );
		$field    = sanitize_key( (string) ( $args['field'] ?? '' ) );
		$value    = $args['value'] ?? null;

		if ( function_exists( 'pods' ) ) {
			$pod = pods( $pod_name, $item_id );
			if ( $pod && $pod->exists() ) {
				$pod->save( [ $field => $value ] );
				return [ 'saved' => true, 'pod' => $pod_name, 'field' => $field, 'value' => $value ];
			}
		}

		update_post_meta( $item_id, $field, $value );

		return [ 'saved' => true, 'field' => $field, 'value' => $value ];
	}
}
