<?php
/**
 * RickMCP Add-on: GeneratePress Theme & Elements.
 *
 * @package WpMcp\Addons\Packages\GeneratePressTheme
 */

namespace WpMcp\Addons\Packages\GeneratePressTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages GeneratePress theme settings and GP Elements.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'generatepress-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'generatepress' === $slug || defined( 'GENERATE_VERSION' ) || function_exists( 'generate_get_defaults' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_generatepress_get_settings',
			[
				'module'      => 'addons',
				'title'       => 'GeneratePress: Get Settings',
				'description' => 'Retrieve GeneratePress theme settings (generate_settings option).',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_settings' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_generatepress_update_setting',
			[
				'module'      => 'addons',
				'title'       => 'GeneratePress: Update Setting',
				'description' => 'Update a specific GeneratePress theme setting with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [ 'type' => 'option', 'id' => 'generate_settings' ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'key', 'value' ],
					'properties' => [
						'key'   => [ 'type' => 'string' ],
						'value' => [ 'description' => 'Setting value' ],
					],
				],
				'callback'    => [ $this, 'tool_update_setting' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_generatepress_list_elements',
			[
				'module'      => 'addons',
				'title'       => 'GeneratePress: List Elements (GP Premium)',
				'description' => 'List GP Premium Elements (gp_elements) hooks, headers, and block elements.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_elements' ],
			]
		);
	}

	public function tool_get_settings(): array {
		$settings = (array) get_option( 'generate_settings', [] );
		return [ 'total' => count( $settings ), 'settings' => $settings ];
	}

	public function tool_update_setting( array $args ) {
		$key   = sanitize_key( (string) ( $args['key'] ?? '' ) );
		$value = $args['value'] ?? null;

		if ( '' === $key ) {
			return new \WP_Error( 'wp_mcp_gp_invalid_key', __( 'GeneratePress key required.', 'rickmcp' ) );
		}

		$settings         = (array) get_option( 'generate_settings', [] );
		$settings[ $key ] = $value;
		update_option( 'generate_settings', $settings, false );

		return [ 'updated' => true, 'key' => $key, 'value' => $value ];
	}

	public function tool_list_elements(): array {
		$posts = get_posts(
			[
				'post_type'      => 'gp_elements',
				'post_status'    => 'any',
				'posts_per_page' => 50,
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

		return [ 'total' => count( $items ), 'elements' => $items ];
	}
}
