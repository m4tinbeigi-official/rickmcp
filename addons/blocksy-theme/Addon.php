<?php
/**
 * RickMCP Add-on: Blocksy Theme Manager.
 *
 * @package WpMcp\Addons\Packages\BlocksyTheme
 */

namespace WpMcp\Addons\Packages\BlocksyTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Blocksy theme customizer mods and per-post Blocksy meta options.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'blocksy-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'blocksy' === $slug || defined( 'BLOCKSY_VERSION' ) || function_exists( 'blocksy_get_theme_mod' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_blocksy_get_settings',
			[
				'module'      => 'addons',
				'title'       => 'Blocksy: Get Theme Settings',
				'description' => 'Retrieve Blocksy theme_mods_blocksy settings.',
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
			'wp_mcp_blocksy_update_setting',
			[
				'module'      => 'addons',
				'title'       => 'Blocksy: Update Theme Setting',
				'description' => 'Update a Blocksy theme_mod setting with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [ 'type' => 'option', 'id' => 'theme_mods_blocksy' ],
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
			'wp_mcp_blocksy_get_page_meta',
			[
				'module'      => 'addons',
				'title'       => 'Blocksy: Get Page Meta',
				'description' => 'Inspect blocksy_post_meta_options for a post or page.',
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
			'wp_mcp_blocksy_update_page_meta',
			[
				'module'      => 'addons',
				'title'       => 'Blocksy: Update Page Meta',
				'description' => 'Update blocksy_post_meta_options on a post with rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [ 'type' => 'post', 'id' => absint( $args['post_id'] ?? 0 ) ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id', 'options' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
						'options' => [ 'type' => 'object' ],
					],
				],
				'callback'    => [ $this, 'tool_update_page_meta' ],
			]
		);
	}

	public function tool_get_settings( array $args ): array {
		$mods = get_option( 'theme_mods_blocksy', [] );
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
			return new \WP_Error( 'wp_mcp_blocksy_invalid_key', __( 'Setting key is required.', 'rickmcp' ) );
		}
		$mods = get_option( 'theme_mods_blocksy', [] );
		$mods = is_array( $mods ) ? $mods : [];
		$mods[ $key ] = is_scalar( $args['value'] ) ? sanitize_text_field( (string) $args['value'] ) : $args['value'];
		update_option( 'theme_mods_blocksy', $mods );
		return [ 'updated' => true, 'key' => $key, 'value' => $mods[ $key ] ];
	}

	public function tool_get_page_meta( array $args ) {
		$pid = absint( $args['post_id'] ?? 0 );
		if ( $pid <= 0 || ! get_post( $pid ) ) {
			return new \WP_Error( 'wp_mcp_blocksy_invalid_post', __( 'Post not found.', 'rickmcp' ) );
		}
		$meta = get_post_meta( $pid, 'blocksy_post_meta_options', true );
		return [ 'post_id' => $pid, 'options' => is_array( $meta ) ? $meta : [] ];
	}

	public function tool_update_page_meta( array $args ) {
		$pid     = absint( $args['post_id'] ?? 0 );
		$options = $args['options'] ?? null;
		if ( $pid <= 0 || ! get_post( $pid ) ) {
			return new \WP_Error( 'wp_mcp_blocksy_invalid_post', __( 'Post not found.', 'rickmcp' ) );
		}
		if ( ! is_array( $options ) ) {
			return new \WP_Error( 'wp_mcp_blocksy_invalid_options', __( 'Options object is required.', 'rickmcp' ) );
		}
		$existing = get_post_meta( $pid, 'blocksy_post_meta_options', true );
		$merged   = array_merge( is_array( $existing ) ? $existing : [], $options );
		update_post_meta( $pid, 'blocksy_post_meta_options', $merged );
		return [ 'updated' => true, 'post_id' => $pid, 'options' => $merged ];
	}
}
