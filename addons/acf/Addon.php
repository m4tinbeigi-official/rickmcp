<?php
/**
 * RickMCP Add-on: Advanced Custom Fields (ACF).
 *
 * @package WpMcp\Addons\Packages\Acf
 */

namespace WpMcp\Addons\Packages\Acf;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes ACF field groups, field reading, and typed field updates.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'acf';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'ACF' ) || function_exists( 'acf_get_field_groups' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_acf_list_field_groups',
			[
				'module'      => 'addons',
				'title'       => 'ACF: List Field Groups & Schemas',
				'description' => 'List all registered Advanced Custom Fields groups and their child field names/types.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_field_groups' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_acf_get_fields',
			[
				'module'      => 'addons',
				'title'       => 'ACF: Get Object Field Values',
				'description' => 'Read all ACF field values for a post ID, product ID, or "options".',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'target_id' ],
					'properties' => [
						'target_id' => [ 'type' => [ 'integer', 'string' ], 'default' => 'options' ],
					],
				],
				'callback'    => [ $this, 'tool_get_fields' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_acf_update_fields',
			[
				'module'      => 'addons',
				'title'       => 'ACF: Update Field Values',
				'description' => 'Update one or more ACF fields on a post or options page with pre-mutation rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static function ( array $args ): ?array {
					$tid = $args['target_id'] ?? 0;
					if ( ! is_numeric( $tid ) ) {
						return null;
					}
					return [
						'type'    => 'post_meta',
						'id'      => absint( $tid ),
						'context' => [ 'keys' => array_keys( is_array( $args['fields'] ?? null ) ? $args['fields'] : [] ) ],
					];
				},
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'target_id', 'fields' ],
					'properties' => [
						'target_id' => [ 'type' => [ 'integer', 'string' ] ],
						'fields'    => [ 'type' => 'object' ],
					],
				],
				'callback'    => [ $this, 'tool_update_fields' ],
			]
		);
	}

	/**
	 * List ACF field groups and definitions.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_field_groups(): array {
		$groups = function_exists( 'acf_get_field_groups' ) ? acf_get_field_groups() : [];
		$out    = [];

		foreach ( $groups as $group ) {
			$fields_raw = function_exists( 'acf_get_fields' ) ? ( acf_get_fields( $group['key'] ?? '' ) ?: [] ) : [];
			$fields     = [];
			foreach ( $fields_raw as $f ) {
				$fields[] = [
					'key'   => $f['key'] ?? '',
					'name'  => $f['name'] ?? '',
					'label' => $f['label'] ?? '',
					'type'  => $f['type'] ?? '',
				];
			}
			$out[] = [
				'key'    => $group['key'] ?? '',
				'title'  => $group['title'] ?? '',
				'active' => ! empty( $group['active'] ),
				'fields' => $fields,
			];
		}

		return [ 'field_groups' => $out ];
	}

	/**
	 * Read ACF values.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_get_fields( array $args ): array {
		$target_id = $args['target_id'] ?? 'options';
		$values    = function_exists( 'get_fields' ) ? ( get_fields( $target_id ) ?: [] ) : [];

		return [
			'target_id' => $target_id,
			'fields'    => $values,
		];
	}

	/**
	 * Update ACF values.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_fields( array $args ) {
		$target_id = $args['target_id'] ?? '';
		$fields    = is_array( $args['fields'] ?? null ) ? $args['fields'] : [];

		if ( '' === $target_id || empty( $fields ) ) {
			return new \WP_Error( 'wp_mcp_acf_invalid_args', __( 'target_id and fields are required.', 'rickmcp' ) );
		}

		if ( 'options' === $target_id && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Updating ACF options requires manage_options.', 'rickmcp' ) );
		}

		$updated = [];
		foreach ( $fields as $selector => $value ) {
			$clean_sel = sanitize_key( (string) $selector );
			$clean_val = is_string( $value ) ? wp_kses_post( $value ) : $value;
			if ( function_exists( 'update_field' ) ) {
				update_field( $clean_sel, $clean_val, $target_id );
			} elseif ( is_numeric( $target_id ) ) {
				update_post_meta( (int) $target_id, $clean_sel, $clean_val );
			}
			$updated[] = $clean_sel;
		}

		return [
			'target_id' => $target_id,
			'updated'   => $updated,
		];
	}
}
