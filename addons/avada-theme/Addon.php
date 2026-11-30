<?php
/**
 * RickMCP Add-on: Avada Theme Manager.
 *
 * @package WpMcp\Addons\Packages\AvadaTheme
 */

namespace WpMcp\Addons\Packages\AvadaTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Avada global options (fusion_options), Fusion Builder templates, and dynamic CSS cache.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'avada-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'avada' === $slug || defined( 'AVADA_VERSION' ) || class_exists( 'Avada' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_avada_get_options',
			[
				'module'      => 'addons',
				'title'       => 'Avada: Get Global Options',
				'description' => 'Retrieve Avada global theme options from fusion_options.',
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
			'wp_mcp_avada_update_option',
			[
				'module'      => 'addons',
				'title'       => 'Avada: Update Global Option',
				'description' => 'Update an Avada fusion_options setting with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [ 'type' => 'option', 'id' => 'fusion_options' ],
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
			'wp_mcp_avada_list_templates',
			[
				'module'      => 'addons',
				'title'       => 'Avada: List Fusion Templates',
				'description' => 'List Fusion Builder saved templates and layouts.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'limit' => [ 'type' => 'integer', 'default' => 25 ],
					],
				],
				'callback'    => [ $this, 'tool_list_templates' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_avada_clear_cache',
			[
				'module'      => 'addons',
				'title'       => 'Avada: Clear Dynamic CSS Cache',
				'description' => 'Reset Avada / Fusion dynamic CSS & JS caches.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_clear_cache' ],
			]
		);
	}

	public function tool_get_options( array $args ): array {
		$opts = get_option( 'fusion_options', [] );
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
			return new \WP_Error( 'wp_mcp_avada_invalid_key', __( 'Option key is required.', 'rickmcp' ) );
		}
		$opts = get_option( 'fusion_options', [] );
		$opts = is_array( $opts ) ? $opts : [];
		$opts[ $key ] = is_scalar( $args['value'] ) ? sanitize_text_field( (string) $args['value'] ) : $args['value'];
		update_option( 'fusion_options', $opts );
		return [ 'updated' => true, 'key' => $key, 'value' => $opts[ $key ] ];
	}

	public function tool_list_templates( array $args ): array {
		$limit = min( 100, max( 1, absint( $args['limit'] ?? 25 ) ) );
		$posts = get_posts(
			[
				'post_type'      => [ 'fusion_template', 'fusion_tb_layout', 'fusion_element' ],
				'post_status'    => 'any',
				'posts_per_page' => $limit,
			]
		);
		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'        => $p->ID,
				'title'     => $p->post_title,
				'post_type' => $p->post_type,
				'status'    => $p->post_status,
			];
		}
		return [ 'templates' => $items ];
	}

	public function tool_clear_cache(): array {
		if ( function_exists( 'fusion_reset_all_caches' ) ) {
			fusion_reset_all_caches();
			return [ 'cleared' => true, 'method' => 'fusion_reset_all_caches' ];
		}
		delete_transient( 'fusion_dynamic_css_ids' );
		do_action( 'avada_clear_dynamic_css_cache' );
		return [ 'cleared' => true, 'method' => 'transient_cleanup' ];
	}
}
