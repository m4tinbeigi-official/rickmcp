<?php
/**
 * WordPress Plugins Lifecycle Module (Opt-In High-Privilege Module).
 *
 * @package WpMcp\Modules
 */

namespace WpMcp\Modules;

use WpMcp\Mcp\Registry;
use WpMcp\Security\Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects installed plugins, toggles active state (protecting wp-mcp), and installs WordPress.org slugs.
 */
class PluginsModule implements ModuleInterface {

	public function get_id(): string {
		return 'plugins';
	}

	public function is_available(): bool {
		return true;
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_list_plugins',
			[
				'module'      => $this->get_id(),
				'title'       => 'List Installed WordPress Plugins',
				'description' => 'List installed plugins, versions, authors, and active/inactive status.',
				'capability'  => 'activate_plugins',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_plugins' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_toggle_plugin',
			[
				'module'      => $this->get_id(),
				'title'       => 'Activate or Deactivate Plugin (Dry-Run Guarded)',
				'description' => 'Safely activate or deactivate an installed plugin; self-deactivation of wp-mcp is blocked.',
				'capability'  => 'activate_plugins',
				'risk_tier'   => 'critical',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'plugin_file', 'action' ],
					'properties' => [
						'plugin_file'        => [ 'type' => 'string', 'description' => 'Relative plugin path e.g. woocommerce/woocommerce.php' ],
						'action'             => [ 'type' => 'string', 'enum' => [ 'activate', 'deactivate' ] ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_toggle_plugin' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_install_wporg_plugin',
			[
				'module'      => $this->get_id(),
				'title'       => 'Install Plugin from WordPress.org Repository',
				'description' => 'Install an official plugin exclusively by its WordPress.org slug (arbitrary zip URLs are forbidden).',
				'capability'  => 'install_plugins',
				'risk_tier'   => 'critical',
				'annotations' => [ 'openWorldHint' => true ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'slug' ],
					'properties' => [
						'slug'               => [ 'type' => 'string' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_install_wporg_plugin' ],
			]
		);
	}

	/**
	 * List installed plugins.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_plugins(): array {
		$this->load_plugin_admin_includes();
		$all    = function_exists( 'get_plugins' ) ? get_plugins() : [];
		$active = (array) get_option( 'active_plugins', [] );
		$out    = [];

		foreach ( $all as $file => $meta ) {
			$out[] = [
				'plugin_file' => $file,
				'name'        => $meta['Name'] ?? $file,
				'version'     => $meta['Version'] ?? '',
				'active'      => in_array( $file, $active, true ),
			];
		}

		return [ 'plugins' => $out ];
	}

	/**
	 * Activate or deactivate a plugin safely.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_toggle_plugin( array $args, Guard $guard ) {
		$this->load_plugin_admin_includes();
		$plugin_file = sanitize_text_field( (string) ( $args['plugin_file'] ?? '' ) );
		$action      = sanitize_key( (string) ( $args['action'] ?? '' ) );

		if ( 'deactivate' === $action && defined( 'WP_MCP_BASENAME' ) && WP_MCP_BASENAME === $plugin_file ) {
			return new \WP_Error( 'wp_mcp_self_lockout_blocked', __( 'RickMCP cannot deactivate itself over MCP.', 'rickmcp' ) );
		}

		$all = function_exists( 'get_plugins' ) ? get_plugins() : [];
		if ( ! isset( $all[ $plugin_file ] ) ) {
			return new \WP_Error( 'wp_mcp_plugin_not_found', __( 'Installed plugin not found.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_toggle_plugin',
			$args,
			[
				'plugin_file' => $plugin_file,
				'plugin_name' => $all[ $plugin_file ]['Name'] ?? $plugin_file,
				'action'      => $action,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		if ( 'activate' === $action ) {
			$res = activate_plugin( $plugin_file );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		} else {
			deactivate_plugins( $plugin_file );
		}

		return [
			'plugin_file' => $plugin_file,
			'action'      => $action,
			'completed'   => true,
		];
	}

	/**
	 * Install a plugin exclusively from official WordPress.org repository by slug.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_install_wporg_plugin( array $args, Guard $guard ) {
		$slug = sanitize_title( (string) ( $args['slug'] ?? '' ) );
		if ( '' === $slug || ! preg_match( '/^[a-z0-9\-]+$/', $slug ) ) {
			return new \WP_Error( 'wp_mcp_invalid_slug', __( 'Provide a valid WordPress.org plugin slug.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_install_wporg_plugin',
			$args,
			[
				'source' => 'wordpress.org',
				'slug'   => $slug,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		$this->load_plugin_admin_includes();
		if ( ! function_exists( 'plugins_api' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin-install.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! function_exists( 'plugins_api' ) || ! class_exists( 'Plugin_Upgrader' ) ) {
			return new \WP_Error( 'wp_mcp_upgrader_unavailable', __( 'WordPress Plugin Upgrader unavailable in this runtime.', 'rickmcp' ) );
		}

		$api = plugins_api( 'plugin_information', [ 'slug' => $slug, 'fields' => [ 'sections' => false ] ] );
		if ( is_wp_error( $api ) || empty( $api->download_link ) ) {
			return new \WP_Error( 'wp_mcp_wporg_lookup_failed', __( 'Plugin not found in WordPress.org directory.', 'rickmcp' ) );
		}

		$upgrader = new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() );
		$res      = $upgrader->install( $api->download_link );

		if ( is_wp_error( $res ) || ! $res ) {
			return new \WP_Error( 'wp_mcp_install_failed', __( 'Plugin installation failed.', 'rickmcp' ) );
		}

		return [
			'installed' => true,
			'slug'      => $slug,
			'version'   => $api->version ?? '',
		];
	}

	private function load_plugin_admin_includes(): void {
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}
}
