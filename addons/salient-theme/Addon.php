<?php
/**
 * RickMCP Add-on: Salient Theme Manager.
 *
 * @package WpMcp\Addons\Packages\SalientTheme
 */

namespace WpMcp\Addons\Packages\SalientTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Salient theme Redux options and Nectar page meta.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'salient-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'salient' === $slug || defined( 'NECTAR_THEME_NAME' ) || function_exists( 'get_nectar_theme_options' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_salient_get_options',
			[
				'module'      => 'addons',
				'title'       => 'Salient: Get Theme Options',
				'description' => 'Retrieve Salient global theme options from salient_redux.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'keys' => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
					],
				],
				'callback'    => [ $this, 'tool_get_options' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_salient_update_option',
			[
				'module'      => 'addons',
				'title'       => 'Salient: Update Theme Option',
				'description' => 'Update a Salient salient_redux option key with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [ 'type' => 'option', 'id' => 'salient_redux' ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'key', 'value' ],
					'properties' => [
						'key'   => [ 'type' => 'string' ],
						'value' => [ 'description' => 'New option value' ],
					],
				],
				'callback'    => [ $this, 'tool_update_option' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_salient_get_page_meta',
			[
				'module'      => 'addons',
				'title'       => 'Salient: Get Page Meta',
				'description' => 'Inspect Nectar per-page meta keys (_nectar_*) for a post.',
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
			'wp_mcp_salient_update_page_meta',
			[
				'module'      => 'addons',
				'title'       => 'Salient: Update Page Meta',
				'description' => 'Update a Nectar per-page meta key (_nectar_*) with rollback.',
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

	public function tool_get_options( array $args ): array {
		$opts = get_option( 'salient_redux', [] );
		$opts = is_array( $opts ) ? $opts : [];
		$keys = $args['keys'] ?? [];
		if ( is_array( $keys ) && ! empty( $keys ) ) {
			$filtered = [];
			foreach ( $keys as $k ) {
				$k = sanitize_key( (string) $k );
				if ( array_key_exists( $k, $opts ) ) {
					$filtered[ $k ] = $opts[ $k ];
				}
			}
			return [ 'options' => $filtered ];
		}
		return [ 'options' => $opts ];
	}

	public function tool_update_option( array $args ) {
		$key = sanitize_key( (string) ( $args['key'] ?? '' ) );
		if ( '' === $key ) {
			return new \WP_Error( 'wp_mcp_salient_invalid_key', __( 'Option key is required.', 'rickmcp' ) );
		}
		$opts = get_option( 'salient_redux', [] );
		$opts = is_array( $opts ) ? $opts : [];
		$opts[ $key ] = is_scalar( $args['value'] ) ? sanitize_text_field( (string) $args['value'] ) : $args['value'];
		update_option( 'salient_redux', $opts );
		return [ 'updated' => true, 'key' => $key, 'value' => $opts[ $key ] ];
	}

	public function tool_get_page_meta( array $args ) {
		$pid = absint( $args['post_id'] ?? 0 );
		if ( $pid <= 0 || ! get_post( $pid ) ) {
			return new \WP_Error( 'wp_mcp_salient_invalid_post', __( 'Post not found.', 'rickmcp' ) );
		}
		$all  = get_post_meta( $pid );
		$meta = [];
		if ( is_array( $all ) ) {
			foreach ( $all as $k => $vals ) {
				if ( str_starts_with( (string) $k, '_nectar_' ) ) {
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
			return new \WP_Error( 'wp_mcp_salient_invalid_post', __( 'Post not found.', 'rickmcp' ) );
		}
		if ( ! str_starts_with( $key, '_nectar_' ) ) {
			return new \WP_Error( 'wp_mcp_salient_invalid_meta_key', __( 'Only _nectar_* meta keys are permitted.', 'rickmcp' ) );
		}
		$val = is_scalar( $args['value'] ) ? sanitize_text_field( (string) $args['value'] ) : $args['value'];
		update_post_meta( $pid, $key, $val );
		return [ 'updated' => true, 'post_id' => $pid, 'meta_key' => $key, 'value' => $val ];
	}
}
