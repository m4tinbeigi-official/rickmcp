<?php
/**
 * Universal WordPress Discovery & Dynamic REST API Schema Bridge Module.
 *
 * @package WpMcp\Modules
 */

namespace WpMcp\Modules;

use WpMcp\Mcp\Registry;
use WpMcp\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes site schema, post types, taxonomies, Gutenberg blocks, and optional dynamic REST routes.
 */
class DiscoveryModule implements ModuleInterface {

	public function get_id(): string {
		return 'discovery';
	}

	public function is_available(): bool {
		return true;
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_site_overview',
			[
				'module'      => $this->get_id(),
				'title'       => 'Get WordPress Site Overview',
				'description' => 'Get site name, URL, language, active theme, WooCommerce availability, and content counts.',
				'capability'  => 'read',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_site_overview' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_list_post_types_and_taxonomies',
			[
				'module'      => $this->get_id(),
				'title'       => 'Discover Post Types & Taxonomies',
				'description' => 'Discover all registered WordPress and third-party plugin post types and taxonomies.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_post_types_and_taxonomies' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_list_gutenberg_blocks',
			[
				'module'      => $this->get_id(),
				'title'       => 'Discover Gutenberg Block Registry',
				'description' => 'List registered Gutenberg block types and their attributes so AI generates valid block layouts.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'namespace' => [ 'type' => 'string', 'description' => 'Filter by namespace prefix e.g. core/ or woocommerce/' ],
					],
				],
				'callback'    => [ $this, 'tool_list_gutenberg_blocks' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_discover_rest_routes',
			[
				'module'      => $this->get_id(),
				'title'       => 'Discover Registered WP REST API Routes',
				'description' => 'Inspect registered WordPress REST API namespaces and routes exposed by core and installed plugins.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'namespace' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_discover_rest_routes' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_call_rest_route',
			[
				'module'      => $this->get_id(),
				'title'       => 'Dispatch Dynamic WP REST Route (Opt-In)',
				'description' => 'Invoke a WordPress REST route internally via rest_do_request when Dynamic REST Bridge is enabled; respects each plugin native permission_callback.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'critical',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'route' ],
					'properties' => [
						'route'  => [ 'type' => 'string', 'description' => 'Route starting with /, e.g. /wp/v2/types' ],
						'method' => [ 'type' => 'string', 'enum' => [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ], 'default' => 'GET' ],
						'params' => [ 'type' => 'object' ],
					],
				],
				'callback'    => [ $this, 'tool_call_rest_route' ],
			]
		);

		$registry->register_resource(
			'wordpress://site/overview',
			[
				'module'      => $this->get_id(),
				'name'        => 'WordPress Site Overview',
				'description' => 'Live site title, URL, locale, active theme, and module capabilities.',
				'capability'  => 'read',
				'callback'    => [ $this, 'tool_site_overview' ],
			]
		);

		$registry->register_resource(
			'wordpress://content/schema',
			[
				'module'      => $this->get_id(),
				'name'        => 'Post Types & Taxonomies Schema',
				'description' => 'All public and custom post types and taxonomies registered on this WordPress site.',
				'capability'  => 'edit_posts',
				'callback'    => [ $this, 'tool_list_post_types_and_taxonomies' ],
			]
		);

		$registry->register_resource(
			'wordpress://blocks/registry',
			[
				'module'      => $this->get_id(),
				'name'        => 'Gutenberg Block Registry',
				'description' => 'Registered Gutenberg blocks available for page and post authoring.',
				'capability'  => 'edit_posts',
				'callback'    => static fn(): array => ( new self() )->tool_list_gutenberg_blocks( [] ),
			]
		);
	}

	/**
	 * Site overview.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_site_overview(): array {
		return [
			'name'               => get_bloginfo( 'name' ),
			'description'        => get_bloginfo( 'description' ),
			'home_url'           => home_url(),
			'language'           => get_bloginfo( 'language' ),
			'wordpress_version'  => get_bloginfo( 'version' ),
			'woocommerce_active' => class_exists( 'WooCommerce' ) || function_exists( 'WC' ),
			'enabled_modules'    => Plugin::get_settings()['enabled_modules'],
		];
	}

	/**
	 * Discover registered post types & taxonomies.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_post_types_and_taxonomies(): array {
		$post_types = get_post_types( [ 'show_ui' => true ], 'objects' );
		$taxonomies = get_taxonomies( [ 'show_ui' => true ], 'objects' );

		$pt_out = [];
		foreach ( $post_types as $slug => $obj ) {
			$pt_out[] = [
				'slug'         => $slug,
				'label'        => $obj->label ?? $slug,
				'hierarchical' => (bool) ( $obj->hierarchical ?? false ),
			];
		}

		$tax_out = [];
		foreach ( $taxonomies as $slug => $obj ) {
			$tax_out[] = [
				'slug'         => $slug,
				'label'        => $obj->label ?? $slug,
				'hierarchical' => (bool) ( $obj->hierarchical ?? false ),
			];
		}

		return [
			'post_types' => $pt_out,
			'taxonomies' => $tax_out,
		];
	}

	/**
	 * Discover registered Gutenberg blocks.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_gutenberg_blocks( array $args ): array {
		$prefix = sanitize_text_field( (string) ( $args['namespace'] ?? '' ) );
		$blocks = [];

		if ( class_exists( 'WP_Block_Type_Registry' ) ) {
			$registry = \WP_Block_Type_Registry::get_instance();
			foreach ( $registry->get_all_registered() as $name => $block ) {
				if ( '' !== $prefix && 0 !== strpos( $name, $prefix ) ) {
					continue;
				}
				$blocks[] = [
					'name'       => $name,
					'title'      => $block->title ?? $name,
					'category'   => $block->category ?? '',
					'attributes' => is_array( $block->attributes ?? null ) ? array_keys( $block->attributes ) : [],
				];
			}
		}

		return [ 'blocks' => array_slice( $blocks, 0, 150 ) ];
	}

	/**
	 * Discover registered REST routes.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_discover_rest_routes( array $args ): array {
		$server    = function_exists( 'rest_get_server' ) ? rest_get_server() : null;
		$namespace = sanitize_text_field( (string) ( $args['namespace'] ?? '' ) );

		if ( ! $server ) {
			return [ 'namespaces' => [], 'routes' => [] ];
		}

		$routes     = $server->get_routes();
		$namespaces = $server->get_namespaces();
		$filtered   = [];

		foreach ( array_keys( $routes ) as $route ) {
			if ( '' !== $namespace && 0 !== strpos( $route, '/' . ltrim( $namespace, '/' ) ) ) {
				continue;
			}
			$filtered[] = $route;
		}

		return [
			'namespaces' => $namespaces,
			'routes'     => array_slice( $filtered, 0, 150 ),
		];
	}

	/**
	 * Dispatch an internal REST request if Dynamic REST Bridge is explicitly enabled.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_call_rest_route( array $args ) {
		$settings = Plugin::get_settings();
		if ( empty( $settings['enable_dynamic_rest'] ) ) {
			return new \WP_Error( 'wp_mcp_dynamic_rest_disabled', __( 'Dynamic REST Bridge is disabled. Enable it in WP-MCP settings.', 'rickmcp' ) );
		}

		$route  = '/' . ltrim( sanitize_text_field( (string) ( $args['route'] ?? '' ) ), '/' );
		$method = strtoupper( sanitize_key( (string) ( $args['method'] ?? 'GET' ) ) );

		// Never allow self-escalation via WP-MCP admin endpoints.
		if ( 0 === strpos( $route, '/wp-mcp/' ) ) {
			return new \WP_Error( 'wp_mcp_route_forbidden', __( 'Calling WP-MCP internal endpoints via dynamic bridge is forbidden.', 'rickmcp' ) );
		}

		$request = new \WP_REST_Request( $method, $route );
		if ( ! empty( $args['params'] ) && is_array( $args['params'] ) ) {
			foreach ( $args['params'] as $k => $v ) {
				$request->set_param( (string) $k, $v );
			}
		}

		$response = rest_do_request( $request );
		return [
			'status' => $response->get_status(),
			'data'   => $response->get_data(),
		];
	}
}
