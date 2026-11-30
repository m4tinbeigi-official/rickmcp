<?php
/**
 * RickMCP Add-on: Fluent Forms Manager.
 *
 * @package WpMcp\Addons\Packages\FluentForms
 */

namespace WpMcp\Addons\Packages\FluentForms;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages WP Fluent Forms forms and submissions.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'fluent-forms';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'FLUENTFORM_VERSION' ) || function_exists( 'wpFluentForm' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_fluentforms_list_forms',
			[
				'module'      => 'addons',
				'title'       => 'Fluent Forms: List Forms',
				'description' => 'List all forms created in Fluent Forms.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_forms' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_fluentforms_get_entries',
			[
				'module'      => 'addons',
				'title'       => 'Fluent Forms: Get Form Submissions',
				'description' => 'Retrieve submission entries for a specific Fluent Form.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'form_id' ],
					'properties' => [
						'form_id' => [ 'type' => 'integer' ],
						'limit'   => [ 'type' => 'integer', 'default' => 20 ],
					],
				],
				'callback'    => [ $this, 'tool_get_entries' ],
			]
		);
	}

	public function tool_list_forms(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		$forms = [];

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			$rows = $wpdb->get_results( "SELECT id, title, status, created_at FROM {$table} ORDER BY id DESC LIMIT 100", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$forms = is_array( $rows ) ? $rows : [];
		}

		return [ 'total' => count( $forms ), 'forms' => $forms ];
	}

	public function tool_get_entries( array $args ) {
		global $wpdb;
		$form_id = absint( $args['form_id'] ?? 0 );
		$limit   = max( 1, min( 100, absint( $args['limit'] ?? 20 ) ) );

		if ( 0 === $form_id ) {
			return new \WP_Error( 'wp_mcp_invalid_form_id', __( 'Form ID required.', 'rickmcp' ) );
		}

		$table   = $wpdb->prefix . 'fluentform_submissions';
		$entries = [];

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT id, form_id, response, status, created_at FROM {$table} WHERE form_id = %d ORDER BY id DESC LIMIT %d", $form_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$entries = is_array( $rows ) ? $rows : [];
		}

		return [
			'form_id' => $form_id,
			'total'   => count( $entries ),
			'entries' => $entries,
		];
	}
}
