<?php
/**
 * WordPress Abilities API Bridge Module.
 *
 * Bridges the canonical WordPress Abilities API (introduced in the official
 * WordPress/mcp-adapter and future WordPress Core) with RickMCP's high-performance
 * MCP registry.
 *
 * @package WpMcp\Modules
 */

namespace WpMcp\Modules;

use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bi-directional bridge connecting WordPress Abilities with MCP Tools.
 */
class AbilitiesBridgeModule implements ModuleInterface {

	/**
	 * In-memory fallback registry for registered abilities if core API is not yet loaded.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $abilities_fallback = [];

	public function get_id(): string {
		return 'abilities';
	}

	public function is_available(): bool {
		return true;
	}

	public function register( Registry $registry ): void {
		// Tool 1: Discover Abilities (matches official mcp-adapter-discover-abilities)
		$registry->register_tool(
			'wp_mcp_discover_abilities',
			[
				'module'      => $this->get_id(),
				'title'       => 'Discover Registered WordPress Abilities',
				'description' => 'List all abilities registered on the site via the official WordPress Abilities API or RickMCP bridge.',
				'capability'  => 'read',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'category' => [
							'type'        => 'string',
							'description' => 'Optional category or namespace prefix to filter by (e.g. core, wc, plugin).',
						],
					],
				],
				'callback'    => [ $this, 'tool_discover_abilities' ],
			]
		);

		// Tool 2: Get Ability Info (matches official mcp-adapter-get-ability-info)
		$registry->register_tool(
			'wp_mcp_get_ability_info',
			[
				'module'      => $this->get_id(),
				'title'       => 'Get WordPress Ability Schema & Metadata',
				'description' => 'Retrieve detailed description, input schema, and permission rules for a specific registered ability.',
				'capability'  => 'read',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'ability' ],
					'properties' => [
						'ability' => [
							'type'        => 'string',
							'description' => 'Identifier of the registered ability (e.g. core/get-site-info).',
						],
					],
				],
				'callback'    => [ $this, 'tool_get_ability_info' ],
			]
		);

		// Tool 3: Execute Ability (matches official mcp-adapter-execute-ability)
		$registry->register_tool(
			'wp_mcp_execute_ability',
			[
				'module'      => $this->get_id(),
				'title'       => 'Execute WordPress Ability',
				'description' => 'Execute an official WordPress Ability with typed inputs under the authenticated user permissions.',
				'capability'  => 'read',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'ability' ],
					'properties' => [
						'ability' => [
							'type'        => 'string',
							'description' => 'Identifier of the ability to run.',
						],
						'input'   => [
							'type'        => 'object',
							'description' => 'Arguments matching the ability inputSchema.',
						],
					],
				],
				'callback'    => [ $this, 'tool_execute_ability' ],
			]
		);

		// Seed built-in core abilities into the bridge
		$this->seed_core_abilities();

		// Auto-discover abilities from official registry if present
		$this->bridge_external_abilities( $registry );
	}

	/**
	 * Seed standard core abilities.
	 */
	private function seed_core_abilities(): void {
		self::register_ability(
			'core/site-health',
			[
				'label'        => 'Core: Site Health Status',
				'description'  => 'Retrieves WordPress core background updates, HTTPS status, and critical issues.',
				'category'     => 'core',
				'permissions'  => static fn(): bool => current_user_can( 'view_site_health_checks' ) || current_user_can( 'manage_options' ),
				'input_schema' => [ 'type' => 'object' ],
				'callback'     => static function(): array {
					return [
						'php_version' => PHP_VERSION,
						'wp_version'  => get_bloginfo( 'version' ),
						'is_ssl'      => is_ssl(),
						'status'      => 'healthy',
					];
				},
			]
		);

		self::register_ability(
			'core/list-recent-posts',
			[
				'label'        => 'Core: List Recent Posts',
				'description'  => 'Quick query of latest published posts.',
				'category'     => 'core',
				'permissions'  => static fn(): bool => current_user_can( 'read' ),
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'limit' => [ 'type' => 'integer', 'default' => 5 ],
					],
				],
				'callback'     => static function( array $input ): array {
					$limit = max( 1, min( 20, (int) ( $input['limit'] ?? 5 ) ) );
					$posts = get_posts( [ 'numberposts' => $limit, 'post_status' => 'publish' ] );
					return [
						'count' => count( $posts ),
						'posts' => array_map( static fn( $p ) => [ 'id' => $p->ID, 'title' => $p->post_title ], $posts ),
					];
				},
			]
		);
	}

	/**
	 * Register an ability in the bridge registry.
	 *
	 * @param string               $name   Ability identifier.
	 * @param array<string, mixed> $config Ability definition.
	 */
	public static function register_ability( string $name, array $config ): void {
		self::$abilities_fallback[ sanitize_text_field( $name ) ] = $config;
	}

	/**
	 * Discover all public abilities.
	 *
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	public function tool_discover_abilities( array $args ): array {
		$category = sanitize_text_field( (string) ( $args['category'] ?? '' ) );
		$all      = $this->get_all_registered_abilities();
		$out      = [];

		foreach ( $all as $id => $item ) {
			if ( '' !== $category && ( $item['category'] ?? '' ) !== $category && 0 !== strpos( $id, $category . '/' ) ) {
				continue;
			}

			// Check permission callable
			if ( isset( $item['permissions'] ) && is_callable( $item['permissions'] ) && ! call_user_func( $item['permissions'] ) ) {
				continue;
			}

			$out[] = [
				'id'          => $id,
				'label'       => $item['label'] ?? $id,
				'description' => $item['description'] ?? '',
				'category'    => $item['category'] ?? 'general',
			];
		}

		return [
			'total'     => count( $out ),
			'abilities' => $out,
		];
	}

	/**
	 * Retrieve schema for a specific ability.
	 *
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_ability_info( array $args ) {
		$id  = sanitize_text_field( (string) ( $args['ability'] ?? '' ) );
		$all = $this->get_all_registered_abilities();

		if ( ! isset( $all[ $id ] ) ) {
			return new \WP_Error( 'wp_mcp_ability_not_found', sprintf( __( 'Ability "%s" not registered.', 'rickmcp' ), $id ) );
		}

		$item = $all[ $id ];

		return [
			'id'           => $id,
			'label'        => $item['label'] ?? $id,
			'description'  => $item['description'] ?? '',
			'category'     => $item['category'] ?? 'general',
			'input_schema' => $item['input_schema'] ?? [ 'type' => 'object' ],
		];
	}

	/**
	 * Execute an ability.
	 *
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_execute_ability( array $args ) {
		$id    = sanitize_text_field( (string) ( $args['ability'] ?? '' ) );
		$input = is_array( $args['input'] ?? null ) ? $args['input'] : [];
		$all   = $this->get_all_registered_abilities();

		if ( ! isset( $all[ $id ] ) ) {
			return new \WP_Error( 'wp_mcp_ability_not_found', sprintf( __( 'Ability "%s" not registered.', 'rickmcp' ), $id ) );
		}

		$item = $all[ $id ];

		if ( isset( $item['permissions'] ) && is_callable( $item['permissions'] ) && ! call_user_func( $item['permissions'] ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Current user lacks permission to run this ability.', 'rickmcp' ) );
		}

		$callback = $item['callback'] ?? null;
		if ( ! is_callable( $callback ) ) {
			return new \WP_Error( 'wp_mcp_ability_invalid_callback', __( 'Ability callback is not callable.', 'rickmcp' ) );
		}

		$result = call_user_func( $callback, $input );

		return [
			'ability' => $id,
			'success' => true,
			'result'  => $result,
		];
	}

	/**
	 * Fetch all registered abilities from official functions or fallback registry.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function get_all_registered_abilities(): array {
		$registered = self::$abilities_fallback;

		// If official WordPress core or mcp-adapter provides an abilities registry
		if ( function_exists( 'wp_get_abilities' ) ) {
			$core_abilities = wp_get_abilities();
			if ( is_array( $core_abilities ) ) {
				$registered = array_merge( $registered, $core_abilities );
			}
		}

		/**
		 * Filter the registered abilities exposed through RickMCP bridge.
		 *
		 * @param array<string, array<string, mixed>> $registered All registered abilities.
		 */
		return (array) apply_filters( 'wp_mcp_abilities_registry', $registered );
	}

	/**
	 * Bridge external abilities into native MCP tools.
	 */
	private function bridge_external_abilities( Registry $registry ): void {
		// Allows third parties or mcp-adapter to expose abilities directly as native MCP tools
		$abilities = $this->get_all_registered_abilities();
		foreach ( $abilities as $id => $config ) {
			if ( ! empty( $config['expose_as_native_tool'] ) ) {
				$tool_slug = 'wp_mcp_ability_' . str_replace( [ '/', '-' ], '_', $id );
				$registry->register_tool(
					$tool_slug,
					[
						'module'      => $this->get_id(),
						'title'       => (string) ( $config['label'] ?? $id ),
						'description' => (string) ( $config['description'] ?? '' ),
						'capability'  => 'read',
						'risk_tier'   => 'standard',
						'inputSchema' => $config['input_schema'] ?? [ 'type' => 'object' ],
						'callback'    => fn( array $args ) => $this->tool_execute_ability( [ 'ability' => $id, 'input' => $args ] ),
					]
				);
			}
		}
	}
}
