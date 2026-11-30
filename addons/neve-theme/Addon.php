<?php
/**
 * RickMCP Add-on: Neve Theme Manager.
 *
 * @package WpMcp\Addons\Packages\NeveTheme
 */

namespace WpMcp\Addons\Packages\NeveTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Neve theme mods and global color palettes.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'neve-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'neve' === $slug || defined( 'NEVE_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_neve_get_settings',
			[
				'module'      => 'addons',
				'title'       => 'Neve: Get Theme Settings',
				'description' => 'Retrieve Neve theme_mods_neve settings.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'keys' => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
					],
				],
				'callback'    => [ $this, 'tool_get_settings' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_neve_update_setting',
			[
				'module'      => 'addons',
				'title'       => 'Neve: Update Theme Setting',
				'description' => 'Update a Neve theme_mod setting with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [ 'type' => 'option', 'id' => 'theme_mods_neve' ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'key', 'value' ],
					'properties' => [
						'key'   => [ 'type' => 'string' ],
						'value' => [ 'description' => 'New setting value' ],
					],
				],
				'callback'    => [ $this, 'tool_update_setting' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_neve_get_palette',
			[
				'module'      => 'addons',
				'title'       => 'Neve: Get Global Colors',
				'description' => 'Retrieve Neve global color palette from neve_global_colors.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_palette' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_neve_update_palette',
			[
				'module'      => 'addons',
				'title'       => 'Neve: Update Global Colors',
				'description' => 'Update Neve global color palette in neve_global_colors with rollback.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [ 'type' => 'option', 'id' => 'neve_global_colors' ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'palette' ],
					'properties' => [
						'palette' => [ 'type' => 'object' ],
					],
				],
				'callback'    => [ $this, 'tool_update_palette' ],
			]
		);
	}

	public function tool_get_settings( array $args ): array {
		$mods = get_option( 'theme_mods_neve', [] );
		$mods = is_array( $mods ) ? $mods : [];
		$keys = $args['keys'] ?? [];
		if ( is_array( $keys ) && ! empty( $keys ) ) {
			$filtered = [];
			foreach ( $keys as $k ) {
				$k = sanitize_key( (string) $k );
				if ( array_key_exists( $k, $mods ) ) {
					$filtered[ $k ] = $mods[ $k ];
				}
			}
			return [ 'settings' => $filtered ];
		}
		return [ 'settings' => $mods ];
	}

	public function tool_update_setting( array $args ) {
		$key = sanitize_key( (string) ( $args['key'] ?? '' ) );
		if ( '' === $key ) {
			return new \WP_Error( 'wp_mcp_neve_invalid_key', __( 'Setting key is required.', 'rickmcp' ) );
		}
		$mods = get_option( 'theme_mods_neve', [] );
		$mods = is_array( $mods ) ? $mods : [];
		$mods[ $key ] = is_scalar( $args['value'] ) ? sanitize_text_field( (string) $args['value'] ) : $args['value'];
		update_option( 'theme_mods_neve', $mods );
		return [ 'updated' => true, 'key' => $key, 'value' => $mods[ $key ] ];
	}

	public function tool_get_palette(): array {
		return [ 'palette' => get_option( 'neve_global_colors', [] ) ];
	}

	public function tool_update_palette( array $args ) {
		$palette = $args['palette'] ?? null;
		if ( ! is_array( $palette ) ) {
			return new \WP_Error( 'wp_mcp_neve_invalid_palette', __( 'Palette object is required.', 'rickmcp' ) );
		}
		update_option( 'neve_global_colors', $palette );
		return [ 'updated' => true, 'palette' => $palette ];
	}
}
