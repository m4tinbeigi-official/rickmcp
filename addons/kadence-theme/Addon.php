<?php
/**
 * RickMCP Add-on: Kadence Theme Manager.
 *
 * @package WpMcp\Addons\Packages\KadenceTheme
 */

namespace WpMcp\Addons\Packages\KadenceTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Kadence theme settings, global color palettes, and typography presets.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'kadence-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'kadence' === $slug || defined( 'KADENCE_VERSION' ) || class_exists( 'Kadence\Theme' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_kadence_get_settings',
			[
				'module'      => 'addons',
				'title'       => 'Kadence: Get Theme Settings',
				'description' => 'Retrieve Kadence theme customizer mods and options.',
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
			'wp_mcp_kadence_update_setting',
			[
				'module'      => 'addons',
				'title'       => 'Kadence: Update Setting',
				'description' => 'Update a Kadence theme mod setting with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [ 'type' => 'option', 'id' => 'theme_mods_kadence' ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'name', 'value' ],
					'properties' => [
						'name'  => [ 'type' => 'string' ],
						'value' => [ 'description' => 'New value' ],
					],
				],
				'callback'    => [ $this, 'tool_update_setting' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_kadence_get_palette',
			[
				'module'      => 'addons',
				'title'       => 'Kadence: Get Global Color Palette',
				'description' => 'Retrieve active Kadence global color palette definition.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_palette' ],
			]
		);
	}

	public function tool_get_settings(): array {
		$mods = (array) get_theme_mods();
		return [ 'total' => count( $mods ), 'settings' => $mods ];
	}

	public function tool_update_setting( array $args ) {
		$name  = sanitize_key( (string) ( $args['name'] ?? '' ) );
		$value = $args['value'] ?? null;

		if ( '' === $name ) {
			return new \WP_Error( 'wp_mcp_kadence_invalid_key', __( 'Kadence setting name required.', 'rickmcp' ) );
		}

		set_theme_mod( $name, $value );

		return [ 'updated' => true, 'name' => $name, 'value' => $value ];
	}

	public function tool_get_palette(): array {
		$palette = get_theme_mod( 'global_palette', [] );
		return [ 'palette' => $palette ];
	}
}
