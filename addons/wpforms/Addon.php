<?php
/**
 * RickMCP Add-on: WPForms.
 *
 * @package WpMcp\Addons\Packages\WpForms
 */

namespace WpMcp\Addons\Packages\WpForms;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes WPForms listing, schema inspection, and safe updates.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'wpforms';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'WPFORMS_VERSION' ) || function_exists( 'wpforms' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_wpforms_list_forms',
			[
				'module'      => 'addons',
				'title'       => 'WPForms: List Forms',
				'description' => 'List all WPForms forms and field counts.',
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
			'wp_mcp_wpforms_get_form',
			[
				'module'      => 'addons',
				'title'       => 'WPForms: Get Form JSON Schema',
				'description' => 'Retrieve decoded WPForms JSON fields, settings, and confirmations.',
				'capability'  => 'manage_options',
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
			'wp_mcp_wpforms_save_form',
			[
				'module'      => 'addons',
				'title'       => 'WPForms: Create or Update Form',
				'description' => 'Create or update a WPForms form JSON configuration with snapshot rollback.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['form_id'] ) ? [
					'type' => 'post',
					'id'   => absint( $args['form_id'] ),
				] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'title', 'fields' ],
					'properties' => [
						'form_id' => [ 'type' => 'integer' ],
						'title'   => [ 'type' => 'string' ],
						'fields'  => [ 'type' => 'object' ],
					],
				],
				'callback'    => [ $this, 'tool_save_form' ],
			]
		);
	}

	/**
	 * List WPForms posts.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_forms(): array {
		$query = new \WP_Query(
			[
				'post_type'      => 'wpforms',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
			]
		);

		$forms = [];
		foreach ( $query->posts as $p ) {
			if ( ! $p instanceof \WP_Post ) {
				continue;
			}
			$decoded = json_decode( $p->post_content, true );
			$forms[] = [
				'id'          => (int) $p->ID,
				'title'       => $p->post_title,
				'field_count' => is_array( $decoded['fields'] ?? null ) ? count( $decoded['fields'] ) : 0,
				'shortcode'   => sprintf( '[wpforms id="%d"]', $p->ID ),
			];
		}

		return [ 'forms' => $forms ];
	}

	/**
	 * Get WPForms schema.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_form( array $args ) {
		$form_id = absint( $args['form_id'] ?? 0 );
		$post    = get_post( $form_id );

		if ( ! $post instanceof \WP_Post || 'wpforms' !== $post->post_type ) {
			return new \WP_Error( 'wp_mcp_wpforms_not_found', __( 'WPForms form not found.', 'rickmcp' ) );
		}

		return [
			'id'     => $form_id,
			'title'  => $post->post_title,
			'schema' => json_decode( $post->post_content, true ) ?: [],
		];
	}

	/**
	 * Save WPForms configuration.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_save_form( array $args ): array {
		$form_id = absint( $args['form_id'] ?? 0 );
		$title   = sanitize_text_field( (string) ( $args['title'] ?? 'WPForms Form' ) );
		$fields  = is_array( $args['fields'] ?? null ) ? $args['fields'] : [];

		$existing_schema = [];
		if ( $form_id > 0 && ( $post = get_post( $form_id ) ) ) {
			$existing_schema = json_decode( $post->post_content, true ) ?: [];
		}

		$existing_schema['fields']              = $fields;
		$existing_schema['settings']['form_title'] = $title;
		$json                                    = wp_json_encode( $existing_schema );

		if ( $form_id > 0 ) {
			wp_update_post(
				[
					'ID'           => $form_id,
					'post_title'   => $title,
					'post_content' => wp_slash( (string) $json ),
				]
			);
		} else {
			$form_id = (int) wp_insert_post(
				[
					'post_title'   => $title,
					'post_content' => wp_slash( (string) $json ),
					'post_type'    => 'wpforms',
					'post_status'  => 'publish',
				]
			);
		}

		return [
			'id'        => $form_id,
			'title'     => $title,
			'shortcode' => sprintf( '[wpforms id="%d"]', $form_id ),
		];
	}
}
