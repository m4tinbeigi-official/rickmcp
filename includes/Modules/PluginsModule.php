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

		$registry->register_tool(
			'wp_mcp_update_plugin',
			[
				'module'      => $this->get_id(),
				'title'       => 'Update Installed Plugin (Dry-Run Guarded)',
				'description' => 'Update an installed WordPress plugin to the latest available version.',
				'capability'  => 'update_plugins',
				'risk_tier'   => 'high',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'plugin_file' ],
					'properties' => [
						'plugin_file'        => [ 'type' => 'string' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_update_plugin' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_delete_plugin',
			[
				'module'      => $this->get_id(),
				'title'       => 'Delete Inactive Plugin (Dry-Run Guarded)',
				'description' => 'Permanently delete an inactive plugin. Active plugins and Rick MCP itself cannot be deleted.',
				'capability'  => 'delete_plugins',
				'risk_tier'   => 'critical',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => true ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'plugin_file' ],
					'properties' => [
						'plugin_file'        => [ 'type' => 'string' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_delete_plugin' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_list_themes',
			[
				'module'      => $this->get_id(),
				'title'       => 'List Installed WordPress Themes',
				'description' => 'List all installed WordPress themes, versions, and active theme status.',
				'capability'  => 'switch_themes',
				'risk_tier'   => 'safe',
				'annotations' => [ 'readOnlyHint' => true ],
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_themes' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_switch_theme',
			[
				'module'      => $this->get_id(),
				'title'       => 'Switch Active WordPress Theme (Dry-Run Guarded)',
				'description' => 'Switch the active WordPress theme by stylesheet slug.',
				'capability'  => 'switch_themes',
				'risk_tier'   => 'critical',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'stylesheet' ],
					'properties' => [
						'stylesheet'         => [ 'type' => 'string' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_switch_theme' ],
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

	/**
	 * Update an installed plugin.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_plugin( array $args, Guard $guard ) {
		$this->load_plugin_admin_includes();
		$plugin_file = sanitize_text_field( (string) ( $args['plugin_file'] ?? '' ) );
		$all         = function_exists( 'get_plugins' ) ? get_plugins() : [];
		if ( ! isset( $all[ $plugin_file ] ) ) {
			return new \WP_Error( 'wp_mcp_plugin_not_found', __( 'Installed plugin not found.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_update_plugin',
			$args,
			[
				'plugin_file' => $plugin_file,
				'plugin_name' => $all[ $plugin_file ]['Name'] ?? $plugin_file,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		if ( ! class_exists( 'Plugin_Upgrader' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/class-wp-upgrader.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! class_exists( 'Plugin_Upgrader' ) ) {
			return new \WP_Error( 'wp_mcp_upgrader_unavailable', __( 'WordPress Plugin Upgrader unavailable in this runtime.', 'rickmcp' ) );
		}

		$upgrader = new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() );
		$res      = $upgrader->upgrade( $plugin_file );
		if ( is_wp_error( $res ) || false === $res ) {
			return is_wp_error( $res ) ? $res : new \WP_Error( 'wp_mcp_update_failed', __( 'Plugin update failed or no update available.', 'rickmcp' ) );
		}

		return [
			'plugin_file' => $plugin_file,
			'updated'     => true,
		];
	}

	/**
	 * Delete an inactive plugin safely.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_delete_plugin( array $args, Guard $guard ) {
		$this->load_plugin_admin_includes();
		$plugin_file = sanitize_text_field( (string) ( $args['plugin_file'] ?? '' ) );

		if ( defined( 'WP_MCP_BASENAME' ) && WP_MCP_BASENAME === $plugin_file ) {
			return new \WP_Error( 'wp_mcp_self_lockout_blocked', __( 'RickMCP cannot delete itself over MCP.', 'rickmcp' ) );
		}

		$all = function_exists( 'get_plugins' ) ? get_plugins() : [];
		if ( ! isset( $all[ $plugin_file ] ) ) {
			return new \WP_Error( 'wp_mcp_plugin_not_found', __( 'Installed plugin not found.', 'rickmcp' ) );
		}

		$active = (array) get_option( 'active_plugins', [] );
		if ( in_array( $plugin_file, $active, true ) ) {
			return new \WP_Error( 'wp_mcp_plugin_active', __( 'Deactivate the plugin before deleting it.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_delete_plugin',
			$args,
			[
				'plugin_file' => $plugin_file,
				'plugin_name' => $all[ $plugin_file ]['Name'] ?? $plugin_file,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		if ( ! function_exists( 'delete_plugins' ) ) {
			return new \WP_Error( 'wp_mcp_delete_unavailable', __( 'delete_plugins() unavailable in this runtime.', 'rickmcp' ) );
		}

		$res = delete_plugins( [ $plugin_file ] );
		if ( is_wp_error( $res ) || ! $res ) {
			return is_wp_error( $res ) ? $res : new \WP_Error( 'wp_mcp_delete_failed', __( 'Could not delete plugin.', 'rickmcp' ) );
		}

		return [
			'plugin_file' => $plugin_file,
			'deleted'     => true,
		];
	}

	/**
	 * List installed WordPress themes.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_themes(): array {
		$themes = function_exists( 'wp_get_themes' ) ? wp_get_themes() : [];
		$active = function_exists( 'get_stylesheet' ) ? get_stylesheet() : '';
		$out    = [];

		foreach ( $themes as $slug => $theme ) {
			$out[] = [
				'stylesheet' => (string) $slug,
				'name'       => method_exists( $theme, 'get' ) ? (string) $theme->get( 'Name' ) : (string) $slug,
				'version'    => method_exists( $theme, 'get' ) ? (string) $theme->get( 'Version' ) : '',
				'active'     => ( (string) $slug === $active ),
			];
		}

		return [ 'themes' => $out, 'active_theme' => $active ];
	}

	/**
	 * Switch active WordPress theme with dry-run confirmation.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_switch_theme( array $args, Guard $guard ) {
		$stylesheet = sanitize_key( (string) ( $args['stylesheet'] ?? '' ) );
		if ( '' === $stylesheet ) {
			return new \WP_Error( 'wp_mcp_invalid_theme', __( 'Theme stylesheet slug is required.', 'rickmcp' ) );
		}

		if ( function_exists( 'wp_get_theme' ) ) {
			$theme = wp_get_theme( $stylesheet );
			if ( method_exists( $theme, 'exists' ) && ! $theme->exists() ) {
				return new \WP_Error( 'wp_mcp_theme_not_found', __( 'Installed theme not found.', 'rickmcp' ) );
			}
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_switch_theme',
			$args,
			[
				'current_theme' => function_exists( 'get_stylesheet' ) ? get_stylesheet() : '',
				'target_theme'  => $stylesheet,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		if ( function_exists( 'switch_theme' ) ) {
			switch_theme( $stylesheet );
		}

		return [
			'stylesheet' => $stylesheet,
			'switched'   => true,
		];
	}

	private function load_plugin_admin_includes(): void {
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}
}
