<?php
/**
 * RickMCP Add-on: Flatsome Theme & UX Builder.
 *
 * @package WpMcp\Addons\Packages\FlatsomeTheme
 */

namespace WpMcp\Addons\Packages\FlatsomeTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Flatsome theme options, UX Blocks (blocks post type), and product layouts.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'flatsome-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'flatsome' === $slug || defined( 'FLATSOME_THEME_DIR' ) || class_exists( 'Flatsome_Default' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_flatsome_get_options',
			[
				'module'      => 'addons',
				'title'       => 'Flatsome: Get Theme Options',
				'description' => 'Read Flatsome theme options and customizer values.',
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
				'callback'    => [ $this, 'tool_get_options' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_flatsome_update_option',
			[
				'module'      => 'addons',
				'title'       => 'Flatsome: Update Theme Option',
				'description' => 'Update a Flatsome theme_mods option with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [ 'type' => 'option', 'id' => 'theme_mods_flatsome' ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'name', 'value' ],
					'properties' => [
						'name'  => [ 'type' => 'string', 'description' => 'Flatsome theme mod key' ],
						'value' => [ 'description' => 'New option value' ],
					],
				],
				'callback'    => [ $this, 'tool_update_option' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_flatsome_list_blocks',
			[
				'module'      => 'addons',
				'title'       => 'Flatsome: List UX Blocks',
				'description' => 'List Flatsome UX Blocks (blocks post type) used across headers, footers, and mega menus.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_blocks' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_flatsome_save_block',
			[
				'module'      => 'addons',
				'title'       => 'Flatsome: Save UX Block',
				'description' => 'Create or update a Flatsome UX Block with rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['id'] ) ? [ 'type' => 'post', 'id' => absint( $args['id'] ) ] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'title', 'content' ],
					'properties' => [
						'id'      => [ 'type' => 'integer', 'description' => 'Block post ID (omit to create new)' ],
						'title'   => [ 'type' => 'string' ],
						'content' => [ 'type' => 'string', 'description' => 'UX Builder shortcode content' ],
					],
				],
				'callback'    => [ $this, 'tool_save_block' ],
			]
		);
	}

	public function tool_get_options( array $args ): array {
		$theme_mods = (array) get_theme_mods();
		$keys       = is_array( $args['keys'] ?? null ) ? $args['keys'] : [];

		if ( empty( $keys ) ) {
			return [ 'total' => count( $theme_mods ), 'options' => $theme_mods ];
		}

		$filtered = [];
		foreach ( $keys as $k ) {
			if ( array_key_exists( $k, $theme_mods ) ) {
				$filtered[ $k ] = $theme_mods[ $k ];
			}
		}

		return [ 'total' => count( $filtered ), 'options' => $filtered ];
	}

	public function tool_update_option( array $args ) {
		$name  = sanitize_key( (string) ( $args['name'] ?? '' ) );
		$value = $args['value'] ?? null;

		if ( '' === $name ) {
			return new \WP_Error( 'wp_mcp_flatsome_invalid_key', __( 'Flatsome mod name required.', 'rickmcp' ) );
		}

		set_theme_mod( $name, $value );

		return [
			'updated' => true,
			'name'    => $name,
			'value'   => $value,
		];
	}

	public function tool_list_blocks(): array {
		$posts = get_posts(
			[
				'post_type'      => 'blocks',
				'post_status'    => 'any',
				'posts_per_page' => 100,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'    => $p->ID,
				'title' => $p->post_title,
				'slug'  => $p->post_name,
			];
		}

		return [ 'total' => count( $items ), 'blocks' => $items ];
	}

	public function tool_save_block( array $args ) {
		$id      = absint( $args['id'] ?? 0 );
		$title   = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		$content = (string) ( $args['content'] ?? '' );

		$post_arr = [
			'post_title'   => $title,
			'post_content' => $content,
			'post_type'    => 'blocks',
			'post_status'  => 'publish',
		];

		if ( $id > 0 ) {
			$post_arr['ID'] = $id;
			$pid            = wp_update_post( $post_arr );
		} else {
			$pid = wp_insert_post( $post_arr );
		}

		if ( is_wp_error( $pid ) || 0 === $pid ) {
			return new \WP_Error( 'wp_mcp_flatsome_save_failed', __( 'Failed to save Flatsome block.', 'rickmcp' ) );
		}

		return [ 'id' => (int) $pid, 'saved' => true ];
	}
}
