<?php
/**
 * RickMCP Add-on: Astra Theme Manager.
 *
 * @package WpMcp\Addons\Packages\AstraTheme
 */

namespace WpMcp\Addons\Packages\AstraTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Astra theme settings, global color palettes, custom layouts, and page meta.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'astra-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'astra' === $slug || defined( 'ASTRA_THEME_VERSION' ) || class_exists( 'Astra_Theme_Options' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_astra_get_settings',
			[
				'module'      => 'addons',
				'title'       => 'Astra: Get Theme Settings',
				'description' => 'Retrieve Astra theme customizer settings from astra-settings option.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'keys' => [
							'type'  => 'array',
							'items' => [ 'type' => 'string' ],
						],
					],
				],
				'callback'    => [ $this, 'tool_get_settings' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_astra_update_setting',
			[
				'module'      => 'addons',
				'title'       => 'Astra: Update Theme Setting',
				'description' => 'Update a specific setting in Astra customizer options with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [ 'type' => 'option', 'id' => 'astra-settings' ],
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
			'wp_mcp_astra_get_palette',
			[
				'module'      => 'addons',
				'title'       => 'Astra: Get Global Color Palette',
				'description' => 'Inspect active Astra global color palette colors and preset.',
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
			'wp_mcp_astra_update_palette',
			[
				'module'      => 'addons',
				'title'       => 'Astra: Update Global Color Palette',
				'description' => 'Update Astra active color palette preset and colors with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [ 'type' => 'option', 'id' => 'astra-color-palettes' ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'active_preset', 'palette' ],
					'properties' => [
						'active_preset' => [ 'type' => 'string' ],
						'palette'       => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
					],
				],
				'callback'    => [ $this, 'tool_update_palette' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_astra_list_custom_layouts',
			[
				'module'      => 'addons',
				'title'       => 'Astra: List Custom Layouts (Pro)',
				'description' => 'List Astra Pro Custom Layouts / Hooks (astra-advanced-hook) templates.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_custom_layouts' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_astra_get_custom_layout',
			[
				'module'      => 'addons',
				'title'       => 'Astra: Get Custom Layout',
				'description' => 'Retrieve Astra custom layout template by ID.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_custom_layout' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_astra_save_custom_layout',
			[
				'module'      => 'addons',
				'title'       => 'Astra: Save Custom Layout',
				'description' => 'Create or update Astra Pro custom layout hook template.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['id'] ) ? [ 'type' => 'post', 'id' => absint( $args['id'] ) ] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'title', 'content', 'action_hook' ],
					'properties' => [
						'id'          => [ 'type' => 'integer' ],
						'title'       => [ 'type' => 'string' ],
						'content'     => [ 'type' => 'string' ],
						'layout_type' => [ 'type' => 'string', 'default' => 'hooks' ],
						'action_hook' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_save_custom_layout' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_astra_get_page_meta',
			[
				'module'      => 'addons',
				'title'       => 'Astra: Get Page Meta',
				'description' => 'Retrieve Astra specific page layout and header settings.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_page_meta' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_astra_update_page_meta',
			[
				'module'      => 'addons',
				'title'       => 'Astra: Update Page Meta',
				'description' => 'Update Astra page layout, sidebar, and header meta.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['post_id'] ) ? [ 'type' => 'post', 'id' => absint( $args['post_id'] ) ] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id', 'meta' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
						'meta'    => [ 'type' => 'object' ],
					],
				],
				'callback'    => [ $this, 'tool_update_page_meta' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_astra_clear_cache',
			[
				'module'      => 'addons',
				'title'       => 'Astra: Clear Asset Cache',
				'description' => 'Purge generated Astra dynamic CSS and local fonts cache.',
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

	public function tool_get_settings( array $args ): array {
		$all  = (array) get_option( 'astra-settings', [] );
		$keys = is_array( $args['keys'] ?? null ) ? $args['keys'] : [];

		if ( empty( $keys ) ) {
			return [ 'total' => count( $all ), 'settings' => $all ];
		}

		$filtered = [];
		foreach ( $keys as $k ) {
			if ( array_key_exists( $k, $all ) ) {
				$filtered[ $k ] = $all[ $k ];
			}
		}

		return [ 'total' => count( $filtered ), 'settings' => $filtered ];
	}

	public function tool_update_setting( array $args ) {
		$key   = sanitize_text_field( (string) ( $args['key'] ?? '' ) );
		$value = $args['value'] ?? null;

		if ( '' === $key ) {
			return new \WP_Error( 'wp_mcp_astra_invalid_key', __( 'Astra setting key is required.', 'rickmcp' ) );
		}

		$settings         = (array) get_option( 'astra-settings', [] );
		$settings[ $key ] = $value;
		update_option( 'astra-settings', $settings, false );

		return [ 'updated' => true, 'key' => $key, 'value' => $value ];
	}

	public function tool_get_palette(): array {
		$stored = (array) get_option( 'astra-color-palettes', [] );
		return [
			'active_preset' => $stored['currentPalette'] ?? ( $stored['active_preset'] ?? '' ),
			'palettes'      => $stored['palettes'] ?? [],
			'palette'       => $stored['palette'] ?? [],
		];
	}

	public function tool_update_palette( array $args ): array {
		$preset  = sanitize_text_field( (string) ( $args['active_preset'] ?? 'palette-1' ) );
		$palette = (array) ( $args['palette'] ?? [] );

		$data = [
			'currentPalette' => $preset,
			'active_preset'  => $preset,
			'palette'        => $palette,
		];
		update_option( 'astra-color-palettes', $data, false );

		return [ 'updated' => true, 'active_preset' => $preset ];
	}

	public function tool_list_custom_layouts(): array {
		$posts = get_posts(
			[
				'post_type'      => 'astra-advanced-hook',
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

		return [ 'total' => count( $items ), 'layouts' => $items ];
	}

	public function tool_get_custom_layout( array $args ) {
		$id   = absint( $args['id'] ?? 0 );
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || 'astra-advanced-hook' !== $post->post_type ) {
			return new \WP_Error( 'wp_mcp_layout_not_found', __( 'Astra custom layout not found.', 'rickmcp' ) );
		}

		return [
			'id'          => $post->ID,
			'title'       => $post->post_title,
			'content'     => $post->post_content,
			'layout_type' => get_post_meta( $post->ID, 'ast-advanced-hook-layout', true ),
			'action_hook' => get_post_meta( $post->ID, 'ast-advanced-hook-action', true ),
		];
	}

	public function tool_save_custom_layout( array $args ) {
		$id          = absint( $args['id'] ?? 0 );
		$title       = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		$content     = (string) ( $args['content'] ?? '' );
		$layout_type = sanitize_text_field( (string) ( $args['layout_type'] ?? 'hooks' ) );
		$action_hook = sanitize_text_field( (string) ( $args['action_hook'] ?? '' ) );

		$post_arr = [
			'post_title'   => $title,
			'post_content' => $content,
			'post_type'    => 'astra-advanced-hook',
			'post_status'  => 'publish',
		];

		if ( $id > 0 ) {
			$post_arr['ID'] = $id;
			$pid            = wp_update_post( $post_arr );
		} else {
			$pid = wp_insert_post( $post_arr );
		}

		if ( is_wp_error( $pid ) || 0 === $pid ) {
			return new \WP_Error( 'wp_mcp_astra_layout_save_failed', __( 'Failed to save Astra layout.', 'rickmcp' ) );
		}

		update_post_meta( $pid, 'ast-advanced-hook-layout', $layout_type );
		update_post_meta( $pid, 'ast-advanced-hook-action', $action_hook );

		return [ 'id' => (int) $pid, 'saved' => true ];
	}

	public function tool_get_page_meta( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		if ( 0 === $post_id ) {
			return new \WP_Error( 'wp_mcp_invalid_post_id', __( 'Valid post ID required.', 'rickmcp' ) );
		}

		$all_meta = get_post_meta( $post_id );
		$astra    = [];

		foreach ( $all_meta as $k => $v ) {
			$clean_key = 0 === strpos( $k, 'astra-' ) ? substr( $k, 6 ) : $k;
			$astra[ $clean_key ] = maybe_unserialize( $v[0] ?? '' );
		}

		return [
			'post_id' => $post_id,
			'astra'   => $astra,
		];
	}

	public function tool_update_page_meta( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$meta    = is_array( $args['meta'] ?? null ) ? $args['meta'] : [];

		if ( 0 === $post_id ) {
			return new \WP_Error( 'wp_mcp_invalid_post_id', __( 'Valid post ID required.', 'rickmcp' ) );
		}

		foreach ( $meta as $k => $v ) {
			update_post_meta( $post_id, $k, $v );
			update_post_meta( $post_id, 'astra-' . $k, $v );
		}

		return [ 'post_id' => $post_id, 'updated' => true ];
	}

	public function tool_clear_cache(): array {
		if ( class_exists( 'Astra_Minify' ) && method_exists( 'Astra_Minify', 'refresh_assets' ) ) {
			\Astra_Minify::refresh_assets();
		}

		return [ 'cleared' => true ];
	}
}
