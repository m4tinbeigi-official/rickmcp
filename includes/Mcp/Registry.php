<?php
/**
 * Central MCP Tools, Resources, and Prompts Registry.
 *
 * @package WpMcp\Mcp
 */

namespace WpMcp\Mcp;

use WpMcp\Plugin;
use WpMcp\Security\TokenManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and filters all registered MCP tools, resources, and prompts.
 */
class Registry {

	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $tools = [];

	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $resources = [];

	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $resource_templates = [];

	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $prompts = [];

	private TokenManager $token_manager;

	public function __construct() {
		$this->token_manager = new TokenManager();
	}

	/**
	 * Register an MCP tool.
	 *
	 * @param string               $name   Unique snake_case tool identifier.
	 * @param array<string, mixed> $config Tool schema, metadata, and callable.
	 */
	public function register_tool( string $name, array $config ): void {
		$name = sanitize_key( $name );
		if ( '' === $name || ! is_callable( $config['callback'] ?? null ) ) {
			return;
		}

		$risk_tier = (string) ( $config['risk_tier'] ?? 'safe' );
		$defaults  = [
			'name'         => $name,
			'module'       => (string) ( $config['module'] ?? 'core' ),
			'title'        => (string) ( $config['title'] ?? $name ),
			'description'  => (string) ( $config['description'] ?? '' ),
			'capability'   => (string) ( $config['capability'] ?? 'manage_options' ),
			'risk_tier'    => $risk_tier,
			'snapshot'     => $config['snapshot'] ?? null,
			'inputSchema'  => $config['inputSchema'] ?? [
				'type'       => 'object',
				'properties' => new \stdClass(),
			],
			'annotations'  => array_merge(
				[
					'title'           => (string) ( $config['title'] ?? $name ),
					'readOnlyHint'    => ( 'safe' === $risk_tier ),
					'destructiveHint' => in_array( $risk_tier, [ 'bulk', 'critical' ], true ),
					'idempotentHint'  => ( 'safe' === $risk_tier ),
					'openWorldHint'   => false,
				],
				is_array( $config['annotations'] ?? null ) ? $config['annotations'] : []
			),
			'callback'     => $config['callback'],
		];

		$this->tools[ $name ] = $defaults;
	}

	/**
	 * Register an MCP resource URI.
	 *
	 * @param string               $uri    Resource URI (e.g. wordpress://site/overview).
	 * @param array<string, mixed> $config Resource metadata and reader callable.
	 */
	public function register_resource( string $uri, array $config ): void {
		if ( '' === $uri || ! is_callable( $config['callback'] ?? null ) ) {
			return;
		}

		$this->resources[ $uri ] = [
			'uri'         => $uri,
			'module'      => (string) ( $config['module'] ?? 'discovery' ),
			'name'        => (string) ( $config['name'] ?? $uri ),
			'description' => (string) ( $config['description'] ?? '' ),
			'mimeType'    => (string) ( $config['mimeType'] ?? 'application/json' ),
			'capability'  => (string) ( $config['capability'] ?? 'read' ),
			'callback'    => $config['callback'],
		];
	}

	/**
	 * Register an MCP resource URI template (e.g. wordpress://posts/{id}).
	 *
	 * @param string               $uri_template URI template pattern.
	 * @param array<string, mixed> $config       Template metadata and reader callable.
	 */
	public function register_resource_template( string $uri_template, array $config ): void {
		if ( '' === $uri_template || ! is_callable( $config['callback'] ?? null ) ) {
			return;
		}

		$this->resource_templates[ $uri_template ] = [
			'uriTemplate' => $uri_template,
			'module'      => (string) ( $config['module'] ?? 'discovery' ),
			'name'        => (string) ( $config['name'] ?? $uri_template ),
			'description' => (string) ( $config['description'] ?? '' ),
			'mimeType'    => (string) ( $config['mimeType'] ?? 'application/json' ),
			'capability'  => (string) ( $config['capability'] ?? 'read' ),
			'callback'    => $config['callback'],
		];
	}

	/**
	 * Register a reusable MCP prompt template.
	 *
	 * @param string               $name   Prompt identifier.
	 * @param array<string, mixed> $config Prompt metadata and renderer callable.
	 */
	public function register_prompt( string $name, array $config ): void {
		$name = sanitize_key( $name );
		if ( '' === $name || ! is_callable( $config['callback'] ?? null ) ) {
			return;
		}

		$this->prompts[ $name ] = [
			'name'        => $name,
			'description' => (string) ( $config['description'] ?? '' ),
			'arguments'   => is_array( $config['arguments'] ?? null ) ? $config['arguments'] : [],
			'callback'    => $config['callback'],
		];
	}

	/**
	 * Retrieve a single tool definition.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_tool( string $name ): ?array {
		return $this->tools[ $name ] ?? null;
	}

	/**
	 * Retrieve all registered tools (used by Admin UI matrix).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_all_tools(): array {
		return $this->tools;
	}

	/**
	 * Reset all registered tools, resources, and prompts before reloading.
	 */
	public function clear(): void {
		$this->tools              = [];
		$this->resources          = [];
		$this->resource_templates = [];
		$this->prompts            = [];
	}

	/**
	 * Return MCP tools formatted for `tools/list`, filtered by active modules, scopes, and WP capabilities.
	 *
	 * @param array<string, mixed> $auth_context Auth metadata.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_visible_tools_for_mcp( array $auth_context ): array {
		$settings       = Plugin::get_settings();
		$disabled_tools = is_array( $settings['disabled_tools'] ?? null ) ? $settings['disabled_tools'] : [];
		$scopes         = is_array( $auth_context['scopes'] ?? null ) ? $auth_context['scopes'] : [];
		$visible        = [];

		foreach ( $this->tools as $name => $tool ) {
			if ( ! Plugin::is_module_enabled( (string) $tool['module'] ) ) {
				continue;
			}
			if ( in_array( $name, $disabled_tools, true ) ) {
				continue;
			}
			if ( ! $this->token_manager->scopes_allow_tool( $scopes, $tool ) ) {
				continue;
			}
			$cap = (string) $tool['capability'];
			if ( '' !== $cap && ! current_user_can( $cap ) ) {
				continue;
			}

			$schema = $tool['inputSchema'];
			if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) && empty( $schema['properties'] ) ) {
				$schema['properties'] = new \stdClass();
			}

			$visible[] = [
				'name'        => $tool['name'],
				'description' => $tool['description'],
				'inputSchema' => $schema,
				'annotations' => $tool['annotations'],
			];
		}

		return $visible;
	}

	/**
	 * Return MCP resources visible to the authenticated caller.
	 *
	 * @param array<string, mixed> $auth_context Auth metadata.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_visible_resources_for_mcp( array $auth_context ): array {
		$scopes  = is_array( $auth_context['scopes'] ?? null ) ? $auth_context['scopes'] : [];
		$visible = [];

		foreach ( $this->resources as $res ) {
			if ( ! Plugin::is_module_enabled( (string) $res['module'] ) ) {
				continue;
			}
			if ( ! $this->token_manager->scopes_allow_tool( $scopes, [ 'module' => $res['module'], 'risk_tier' => 'safe' ] ) ) {
				continue;
			}
			$cap = (string) $res['capability'];
			if ( '' !== $cap && ! current_user_can( $cap ) ) {
				continue;
			}

			$visible[] = [
				'uri'         => $res['uri'],
				'name'        => $res['name'],
				'description' => $res['description'],
				'mimeType'    => $res['mimeType'],
			];
		}

		return $visible;
	}

	/**
	 * Retrieve a registered resource by URI.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_resource( string $uri ): ?array {
		return $this->resources[ $uri ] ?? null;
	}

	/**
	 * Return all registered MCP resource templates.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_resource_templates_for_mcp(): array {
		$templates = [];
		foreach ( $this->resource_templates as $tmpl ) {
			if ( ! Plugin::is_module_enabled( (string) $tmpl['module'] ) ) {
				continue;
			}
			$templates[] = [
				'uriTemplate' => $tmpl['uriTemplate'],
				'name'        => $tmpl['name'],
				'description' => $tmpl['description'],
				'mimeType'    => $tmpl['mimeType'],
			];
		}
		return $templates;
	}

	/**
	 * Find a resource or dynamic template matching the given URI.
	 *
	 * @param string $uri The requested URI.
	 * @return array<string, mixed>|null
	 */
	public function find_resource_or_template( string $uri ): ?array {
		if ( isset( $this->resources[ $uri ] ) ) {
			return $this->resources[ $uri ];
		}

		foreach ( $this->resource_templates as $template_uri => $tmpl ) {
			if ( ! Plugin::is_module_enabled( (string) $tmpl['module'] ) ) {
				continue;
			}
			// Convert URI template {var} into named regex match (?P<var>[^/]+).
			$pattern = preg_replace( '/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[^/]+)', $template_uri );
			$regex   = '#^' . $pattern . '$#';

			if ( preg_match( $regex, $uri, $matches ) ) {
				$params = [];
				foreach ( $matches as $key => $val ) {
					if ( is_string( $key ) ) {
						$params[ $key ] = $val;
					}
				}

				return [
					'uri'         => $uri,
					'module'      => $tmpl['module'],
					'name'        => $tmpl['name'],
					'description' => $tmpl['description'],
					'mimeType'    => $tmpl['mimeType'],
					'capability'  => $tmpl['capability'],
					'callback'    => function () use ( $tmpl, $params ) {
						return call_user_func( $tmpl['callback'], $params );
					},
				];
			}
		}

		return null;
	}

	/**
	 * Return all MCP prompt definitions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_prompts_for_mcp(): array {
		$out = [];
		foreach ( $this->prompts as $prompt ) {
			$out[] = [
				'name'        => $prompt['name'],
				'description' => $prompt['description'],
				'arguments'   => $prompt['arguments'],
			];
		}
		return $out;
	}

	/**
	 * Retrieve a prompt definition by name.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_prompt( string $name ): ?array {
		return $this->prompts[ $name ] ?? null;
	}
}
