<?php
/**
 * RickMCP Add-on: OceanWP Theme Manager.
 *
 * @package WpMcp\Addons\Packages\OceanwpTheme
 */

namespace WpMcp\Addons\Packages\OceanwpTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages OceanWP theme customizer mods and Ocean Extra per-page meta settings.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'oceanwp-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'oceanwp' === $slug || defined( 'OCEANWP_THEME_VERSION' ) || class_exists( 'OCEANWP_Theme_Class' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_oceanwp_get_settings',
			[
				'module'      => 'addons',
				'title'       => 'OceanWP: Get Theme Settings',
				'description' => 'Retrieve OceanWP theme_mods settings.',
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
			'wp_mcp_oceanwp_update_setting',
			[
				'module'      => 'addons',
				'title'       => 'OceanWP: Update Theme Setting',
				'description' => 'Update an OceanWP theme_mod setting with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [ 'type' => 'option', 'id' => 'theme_mods_oceanwp' ],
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
			'wp_mcp_oceanwp_get_page_meta',
			[
				'module'      => 'addons',
				'title'       => 'OceanWP: Get Page Meta',
				'description' => 'Inspect Ocean Extra per-page meta options (ocean_* keys).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [ 'post_id' => [ 'type' => 'integer' ] ],
				],
				'callback'    => [ $this, 'tool_get_page_meta' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_oceanwp_update_page_meta',
			[
				'module'      => 'addons',
				'title'       => 'OceanWP: Update Page Meta',
				'description' => 'Update an OceanWP per-page meta key (ocean_*) with rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [ 'type' => 'post', 'id' => absint( $args['post_id'] ?? 0 ) ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id', 'meta_key', 'value' ],
					'properties' => [
						'post_id'  => [ 'type' => 'integer' ],
						'meta_key' => [ 'type' => 'string' ],
						'value'    => [ 'description' => 'Meta value' ],
					],
				],
				'callback'    => [ $this, 'tool_update_page_meta' ],
			]
		);
	}

	public function tool_get_settings( array $args ): array {
		$mods = get_option( 'theme_mods_oceanwp', [] );
		if ( ! is_array( $mods ) ) {
			$mods = get_theme_mods();
			$mods = is_array( $mods ) ? $mods : [];
		}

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
			return new \WP_Error( 'wp_mcp_oceanwp_invalid_key', __( 'Setting key is required.', 'rickmcp' ) );
		}

		$mods = get_option( 'theme_mods_oceanwp', [] );
		$mods = is_array( $mods ) ? $mods : [];
		$mods[ $key ] = is_scalar( $args['value'] ) ? sanitize_text_field( (string) $args['value'] ) : $args['value'];
		update_option( 'theme_mods_oceanwp', $mods );

		return [ 'updated' => true, 'key' => $key, 'value' => $mods[ $key ] ];
	}

	public function tool_get_page_meta( array $args ) {
		$pid = absint( $args['post_id'] ?? 0 );
		if ( $pid <= 0 || ! get_post( $pid ) ) {
			return new \WP_Error( 'wp_mcp_oceanwp_invalid_post', __( 'Post not found.', 'rickmcp' ) );
		}

		$all  = get_post_meta( $pid );
		$meta = [];
		if ( is_array( $all ) ) {
			foreach ( $all as $k => $vals ) {
				if ( str_starts_with( (string) $k, 'ocean_' ) ) {
					$meta[ $k ] = maybe_unserialize( $vals[0] ?? '' );
				}
			}
		}

		return [ 'post_id' => $pid, 'meta' => $meta ];
	}

	public function tool_update_page_meta( array $args ) {
		$pid = absint( $args['post_id'] ?? 0 );
		$key = sanitize_key( (string) ( $args['meta_key'] ?? '' ) );
		if ( $pid <= 0 || ! get_post( $pid ) ) {
			return new \WP_Error( 'wp_mcp_oceanwp_invalid_post', __( 'Post not found.', 'rickmcp' ) );
		}
		if ( ! str_starts_with( $key, 'ocean_' ) ) {
			return new \WP_Error( 'wp_mcp_oceanwp_invalid_meta_key', __( 'Only ocean_* meta keys are permitted.', 'rickmcp' ) );
		}

		$val = is_scalar( $args['value'] ) ? sanitize_text_field( (string) $args['value'] ) : $args['value'];
		update_post_meta( $pid, $key, $val );

		return [ 'updated' => true, 'post_id' => $pid, 'meta_key' => $key, 'value' => $val ];
	}
}
