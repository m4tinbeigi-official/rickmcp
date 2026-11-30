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

		$registry->register_tool(
			'wp_mcp_get_theme_json',
			[
				'module'      => $this->get_id(),
				'title'       => 'Read FSE theme.json Global Styles',
				'description' => 'Inspect active block theme global styles (colors, typography, spacing) from WP_Theme_JSON_Resolver.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_theme_json' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_update_theme_json',
			[
				'module'      => $this->get_id(),
				'title'       => 'Update FSE Global Styles (theme.json)',
				'description' => 'Update active block theme custom global styles (colors, typography, spacing) stored in wp_global_styles with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static function (): ?array {
					$theme     = wp_get_theme();
					$post_name = 'wp-global-styles-' . $theme->get_stylesheet();
					$existing  = get_posts(
						[
							'name'        => $post_name,
							'post_type'   => 'wp_global_styles',
							'post_status' => 'publish',
							'numberposts' => 1,
						]
					);
					if ( ! empty( $existing ) && $existing[0] instanceof \WP_Post ) {
						return [ 'type' => 'post', 'id' => (int) $existing[0]->ID ];
					}
					return null;
				},
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'styles' ],
					'properties' => [
						'styles'   => [ 'type' => 'object', 'description' => 'Global styles tree to merge/save' ],
						'settings' => [ 'type' => 'object', 'description' => 'Global settings tree (palette, typography presets)' ],
					],
				],
				'callback'    => [ $this, 'tool_update_theme_json' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_list_block_patterns',
			[
				'module'      => $this->get_id(),
				'title'       => 'List Gutenberg Block Patterns',
				'description' => 'List all registered block patterns and categories available for full site editing and content composition.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'category' => [ 'type' => 'string', 'description' => 'Optional pattern category filter' ],
					],
				],
				'callback'    => [ $this, 'tool_list_block_patterns' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_manage_fse_templates',
			[
				'module'      => $this->get_id(),
				'title'       => 'List or Update FSE Block Templates & Template Parts',
				'description' => 'List wp_template / wp_template_part posts or update a template part content with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['template_post_id'] ) ? [
					'type' => 'post',
					'id'   => absint( $args['template_post_id'] ),
				] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'action' ],
					'properties' => [
						'action'           => [ 'type' => 'string', 'enum' => [ 'list', 'update' ] ],
						'post_type'        => [ 'type' => 'string', 'enum' => [ 'wp_template', 'wp_template_part' ], 'default' => 'wp_template_part' ],
						'template_post_id' => [ 'type' => 'integer' ],
						'content'          => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_manage_fse_templates' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_list_widgets',
			[
				'module'      => $this->get_id(),
				'title'       => 'List Sidebars & Assigned Widgets',
				'description' => 'Inspect active WordPress widget areas and assigned widget IDs.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_widgets' ],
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
			return new \WP_Error( 'wp_mcp_missing_menu_name', __( 'Menu name is required.', 'rickmcp' ) );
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

	/**
	 * Return active theme global styles JSON.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_get_theme_json(): array {
		if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
			return \WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data();
		}

		$theme = wp_get_theme();
		$file  = trailingslashit( $theme->get_stylesheet_directory() ) . 'theme.json';
		if ( file_exists( $file ) ) {
			return json_decode( (string) file_get_contents( $file ), true ) ?: []; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}

		return [ 'settings' => [], 'styles' => [] ];
	}

	/**
	 * List or update FSE wp_template / wp_template_part posts.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_manage_fse_templates( array $args ) {
		$action = sanitize_key( (string) ( $args['action'] ?? 'list' ) );
		$pt     = sanitize_key( (string) ( $args['post_type'] ?? 'wp_template_part' ) );
		if ( ! in_array( $pt, [ 'wp_template', 'wp_template_part' ], true ) ) {
			$pt = 'wp_template_part';
		}

		if ( 'update' === $action ) {
			$tid = absint( $args['template_post_id'] ?? 0 );
			$p   = get_post( $tid );
			if ( ! $p instanceof \WP_Post || ! in_array( $p->post_type, [ 'wp_template', 'wp_template_part' ], true ) ) {
				return new \WP_Error( 'wp_mcp_template_not_found', __( 'FSE template post not found.', 'rickmcp' ) );
			}
			wp_update_post(
				[
					'ID'           => $tid,
					'post_content' => wp_kses_post( (string) ( $args['content'] ?? '' ) ),
				]
			);
			return [ 'template_post_id' => $tid, 'updated' => true ];
		}

		$query = new \WP_Query(
			[
				'post_type'      => $pt,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
			]
		);
		$items = [];
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$items[] = [
				'id'    => (int) $post->ID,
				'title' => $post->post_title,
				'slug'  => $post->post_name,
			];
		}

		return [ 'post_type' => $pt, 'templates' => $items ];
	}

	/**
	 * List registered sidebars and assigned widgets.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_widgets(): array {
		return [
			'sidebars_widgets' => (array) get_option( 'sidebars_widgets', [] ),
		];
	}

	/**
	 * Update active block theme custom global styles (theme.json).
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_theme_json( array $args ) {
		$styles   = is_array( $args['styles'] ?? null ) ? $args['styles'] : [];
		$settings = is_array( $args['settings'] ?? null ) ? $args['settings'] : [];

		$theme       = wp_get_theme();
		$theme_slug  = $theme->get_stylesheet();
		$post_name   = 'wp-global-styles-' . $theme_slug;

		$existing = get_posts(
			[
				'name'        => $post_name,
				'post_type'   => 'wp_global_styles',
				'post_status' => 'publish',
				'numberposts' => 1,
			]
		);

		$current_data = [
			'version'  => 3,
			'styles'   => $styles,
			'settings' => $settings,
		];

		if ( ! empty( $existing ) && $existing[0] instanceof \WP_Post ) {
			$post_id  = $existing[0]->ID;
			$prev     = json_decode( (string) $existing[0]->post_content, true );
			if ( is_array( $prev ) ) {
				$current_data['styles']   = array_merge( $prev['styles'] ?? [], $styles );
				$current_data['settings'] = array_merge( $prev['settings'] ?? [], $settings );
			}
			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => wp_json_encode( $current_data ),
				]
			);
		} else {
			$post_id = wp_insert_post(
				[
					'post_name'    => $post_name,
					'post_title'   => 'Custom Styles',
					'post_type'    => 'wp_global_styles',
					'post_status'  => 'publish',
					'post_content' => wp_json_encode( $current_data ),
				]
			);
		}

		return [
			'theme'     => $theme_slug,
			'post_id'   => $post_id,
			'updated'   => true,
			'saved_data' => $current_data,
		];
	}

	/**
	 * List all registered block patterns.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_block_patterns( array $args ): array {
		$category = sanitize_text_field( (string) ( $args['category'] ?? '' ) );
		$patterns = [];

		if ( class_exists( 'WP_Block_Patterns_Registry' ) ) {
			$registry = \WP_Block_Patterns_Registry::get_instance();
			foreach ( $registry->get_all_registered() as $name => $pattern ) {
				$categories = (array) ( $pattern['categories'] ?? [] );
				if ( '' !== $category && ! in_array( $category, $categories, true ) ) {
					continue;
				}
				$patterns[] = [
					'name'        => $name,
					'title'       => $pattern['title'] ?? $name,
					'description' => $pattern['description'] ?? '',
					'categories'  => $categories,
				];
			}
		}

		return [
			'total'    => count( $patterns ),
			'patterns' => array_slice( $patterns, 0, 100 ),
		];
	}
}
