<?php
/**
 * Navigation Menus, Block Navigation, Sidebars, and Theme Overview Module.
 *
 * @package WpMcp\Modules
 */

namespace WpMcp\Modules;

use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Allows AI agents to inspect and organize WordPress navigation menus and theme structures.
 */
class NavigationModule implements ModuleInterface {

	public function get_id(): string {
		return 'navigation';
	}

	public function is_available(): bool {
		return true;
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_list_menus',
			[
				'module'      => $this->get_id(),
				'title'       => 'List Navigation Menus & Locations',
				'description' => 'List classic wp_nav_menu menus, items, registered theme locations, and FSE wp_navigation posts.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_menus' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_save_menu',
			[
				'module'      => $this->get_id(),
				'title'       => 'Create or Update Navigation Menu',
				'description' => 'Create a menu or replace its items and optionally assign it to a registered theme menu location.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'name', 'items' ],
					'properties' => [
						'name'     => [ 'type' => 'string' ],
						'location' => [ 'type' => 'string' ],
						'items'    => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'required'   => [ 'title', 'url' ],
								'properties' => [
									'title' => [ 'type' => 'string' ],
									'url'   => [ 'type' => 'string' ],
								],
							],
						],
					],
				],
				'callback'    => [ $this, 'tool_save_menu' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_get_theme_overview',
			[
				'module'      => $this->get_id(),
				'title'       => 'Get Active Theme & Sidebars',
				'description' => 'Inspect active theme metadata, block-theme support, registered sidebars, and installed themes.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_theme_overview' ],
			]
		);
	}

	/**
	 * List menus and FSE navigation posts.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_menus(): array {
		$menus     = function_exists( 'wp_get_nav_menus' ) ? wp_get_nav_menus() : [];
		$locations = function_exists( 'get_nav_menu_locations' ) ? get_nav_menu_locations() : [];
		$out       = [];

		foreach ( $menus as $menu ) {
			$items_raw = function_exists( 'wp_get_nav_menu_items' ) ? ( wp_get_nav_menu_items( $menu->term_id ) ?: [] ) : [];
			$items     = [];
			foreach ( $items_raw as $item ) {
				$items[] = [
					'id'     => (int) $item->ID,
					'title'  => $item->title,
					'url'    => $item->url,
					'parent' => (int) $item->menu_item_parent,
				];
			}
			$out[] = [
				'term_id' => (int) $menu->term_id,
				'name'    => $menu->name,
				'slug'    => $menu->slug,
				'items'   => $items,
			];
		}

		return [
			'locations' => $locations,
			'menus'     => $out,
		];
	}

	/**
	 * Create or update a classic navigation menu.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_save_menu( array $args ) {
		$name     = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		$location = sanitize_key( (string) ( $args['location'] ?? '' ) );
		$items    = is_array( $args['items'] ?? null ) ? $args['items'] : [];

		if ( '' === $name ) {
			return new \WP_Error( 'wp_mcp_missing_menu_name', __( 'Menu name is required.', 'wp-mcp' ) );
		}

		$existing = wp_get_nav_menu_object( $name );
		if ( $existing ) {
			$menu_id = (int) $existing->term_id;
			$old     = wp_get_nav_menu_items( $menu_id ) ?: [];
			foreach ( $old as $old_item ) {
				wp_delete_post( (int) $old_item->ID, true );
			}
		} else {
			$menu_id = wp_create_nav_menu( $name );
			if ( is_wp_error( $menu_id ) ) {
				return $menu_id;
			}
		}

		$created_items = [];
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$item_id = wp_update_nav_menu_item(
				(int) $menu_id,
				0,
				[
					'menu-item-title'  => sanitize_text_field( (string) ( $item['title'] ?? 'Link' ) ),
					'menu-item-url'    => esc_url_raw( (string) ( $item['url'] ?? '#' ) ),
					'menu-item-status' => 'publish',
				]
			);
			if ( ! is_wp_error( $item_id ) ) {
				$created_items[] = (int) $item_id;
			}
		}

		if ( '' !== $location ) {
			$locs              = get_theme_mod( 'nav_menu_locations', [] );
			$locs              = is_array( $locs ) ? $locs : [];
			$locs[ $location ] = (int) $menu_id;
			set_theme_mod( 'nav_menu_locations', $locs );
		}

		return [
			'menu_id'       => (int) $menu_id,
			'name'          => $name,
			'location'      => $location,
			'items_created' => count( $created_items ),
		];
	}

	/**
	 * Return active theme details and registered sidebars.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_get_theme_overview(): array {
		global $wp_registered_sidebars;

		$theme = wp_get_theme();
		return [
			'active_theme'     => [
				'name'           => $theme->get( 'Name' ),
				'version'        => $theme->get( 'Version' ),
				'stylesheet'     => $theme->get_stylesheet(),
				'template'       => $theme->get_template(),
				'is_block_theme' => function_exists( 'wp_is_block_theme' ) ? wp_is_block_theme() : false,
			],
			'sidebars'         => is_array( $wp_registered_sidebars ) ? array_keys( $wp_registered_sidebars ) : [],
			'registered_menus' => function_exists( 'get_registered_nav_menus' ) ? get_registered_nav_menus() : [],
		];
	}
}
