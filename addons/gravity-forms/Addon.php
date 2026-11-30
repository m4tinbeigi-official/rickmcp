<?php
/**
 * RickMCP Add-on: Gravity Forms.
 *
 * @package WpMcp\Addons\Packages\GravityForms
 */

namespace WpMcp\Addons\Packages\GravityForms;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes Gravity Forms inspection and entry queries via GFAPI.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'gravity-forms';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'GFAPI' ) || class_exists( 'GFForms' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_gf_list_forms',
			[
				'module'      => 'addons',
				'title'       => 'Gravity Forms: List Forms',
				'description' => 'List active Gravity Forms with IDs and titles.',
				'capability'  => 'gravityforms_edit_forms',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_forms' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_gf_get_form',
			[
				'module'      => 'addons',
				'title'       => 'Gravity Forms: Get Form Schema',
				'description' => 'Read fields, confirmations, and notifications for a Gravity Form ID.',
				'capability'  => 'gravityforms_edit_forms',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'form_id' ],
					'properties' => [
						'form_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_form' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_gf_list_entries',
			[
				'module'      => 'addons',
				'title'       => 'Gravity Forms: List Recent Entries',
				'description' => 'Retrieve recent form submissions for a Gravity Form ID.',
				'capability'  => 'gravityforms_view_entries',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'form_id' ],
					'properties' => [
						'form_id' => [ 'type' => 'integer' ],
						'limit'   => [ 'type' => 'integer', 'default' => 20, 'maximum' => 100 ],
					],
				],
				'callback'    => [ $this, 'tool_list_entries' ],
			]
		);
	}

	/**
	 * List forms.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_forms(): array {
		$forms = class_exists( 'GFAPI' ) ? \GFAPI::get_forms() : [];
		$out   = [];
		foreach ( $forms as $f ) {
			$out[] = [
				'id'        => (int) ( $f['id'] ?? 0 ),
				'title'     => (string) ( $f['title'] ?? '' ),
				'is_active' => ! empty( $f['is_active'] ),
			];
		}
		return [ 'forms' => $out ];
	}

	/**
	 * Get form schema.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_form( array $args ) {
		$fid  = absint( $args['form_id'] ?? 0 );
		$form = class_exists( 'GFAPI' ) ? \GFAPI::get_form( $fid ) : false;
		if ( ! is_array( $form ) ) {
			return new \WP_Error( 'wp_mcp_gf_not_found', __( 'Gravity Form not found.', 'rickmcp' ) );
		}
		return $form;
	}

	/**
	 * List recent entries.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_entries( array $args ): array {
		$fid     = absint( $args['form_id'] ?? 0 );
		$limit   = max( 1, min( 100, absint( $args['limit'] ?? 20 ) ) );
		$entries = class_exists( 'GFAPI' ) ? \GFAPI::get_entries( $fid, [], null, [ 'offset' => 0, 'page_size' => $limit ] ) : [];
		return [
			'form_id' => $fid,
			'entries' => is_array( $entries ) ? $entries : [],
		];
	}
}
