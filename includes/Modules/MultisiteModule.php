<?php
/**
 * WordPress Multisite Network Management Module (Available on Multisite Installs).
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
 * Exposes Multisite sub-site listing and safe cross-site summaries.
 */
class MultisiteModule implements ModuleInterface {

	public function get_id(): string {
		return 'multisite';
	}

	public function is_available(): bool {
		return function_exists( 'is_multisite' ) && is_multisite();
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_network_list_sites',
			[
				'module'      => $this->get_id(),
				'title'       => 'Multisite: List Network Sites',
				'description' => 'List sites in the WordPress Multisite network with domain, path, and blog ID.',
				'capability'  => 'manage_network',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'number' => [ 'type' => 'integer', 'default' => 50, 'maximum' => 200 ],
					],
				],
				'callback'    => [ $this, 'tool_list_sites' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_network_site_summary',
			[
				'module'      => $this->get_id(),
				'title'       => 'Multisite: Inspect Sub-Site Summary',
				'description' => 'Safely switch context to a network blog_id, inspect site title/URL/theme/plugins, and restore context.',
				'capability'  => 'manage_network',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'blog_id' ],
					'properties' => [
						'blog_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_site_summary' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_network_create_site',
			[
				'module'      => $this->get_id(),
				'title'       => 'Multisite: Create Sub-Site (Dry-Run Guarded)',
				'description' => 'Create a new sub-site in the WordPress Multisite network.',
				'capability'  => 'create_sites',
				'risk_tier'   => 'critical',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'domain', 'path', 'title' ],
					'properties' => [
						'domain'             => [ 'type' => 'string' ],
						'path'               => [ 'type' => 'string' ],
						'title'              => [ 'type' => 'string' ],
						'user_id'            => [ 'type' => 'integer' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_create_site' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_network_toggle_plugin',
			[
				'module'      => $this->get_id(),
				'title'       => 'Multisite: Network Activate/Deactivate Plugin',
				'description' => 'Network-activate or network-deactivate a plugin across the Multisite network (protects Rick MCP).',
				'capability'  => 'manage_network_plugins',
				'risk_tier'   => 'high',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'plugin_file', 'action' ],
					'properties' => [
						'plugin_file'        => [ 'type' => 'string' ],
						'action'             => [ 'type' => 'string', 'enum' => [ 'activate', 'deactivate' ] ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_network_toggle_plugin' ],
			]
		);
	}

	/**
	 * List network sites.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_sites( array $args ): array {
		$sites = function_exists( 'get_sites' ) ? get_sites( [ 'number' => max( 1, min( 200, absint( $args['number'] ?? 50 ) ) ) ] ) : [];
		$out   = [];

		foreach ( $sites as $site ) {
			$out[] = [
				'blog_id' => (int) $site->blog_id,
				'domain'  => $site->domain,
				'path'    => $site->path,
				'public'  => (bool) $site->public,
			];
		}

		return [ 'sites' => $out ];
	}

	/**
	 * Safely inspect a sub-site summary via switch_to_blog / restore_current_blog.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_site_summary( array $args ) {
		$blog_id = absint( $args['blog_id'] ?? 0 );
		if ( $blog_id <= 0 || ! function_exists( 'switch_to_blog' ) || ! function_exists( 'get_blog_details' ) ) {
			return new \WP_Error( 'wp_mcp_invalid_blog', __( 'Multisite sub-site not found.', 'rickmcp' ) );
		}

		if ( ! get_blog_details( $blog_id ) ) {
			return new \WP_Error( 'wp_mcp_invalid_blog', __( 'Multisite sub-site not found.', 'rickmcp' ) );
		}

		switch_to_blog( $blog_id );
		try {
			$summary = [
				'blog_id'        => $blog_id,
				'name'           => get_bloginfo( 'name' ),
				'home_url'       => home_url(),
				'active_plugins' => (array) get_option( 'active_plugins', [] ),
			];
		} finally {
			restore_current_blog();
		}

		return $summary;
	}

	/**
	 * Create a new sub-site in the Multisite network.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_create_site( array $args, Guard $guard ) {
		$domain  = sanitize_text_field( (string) ( $args['domain'] ?? '' ) );
		$path    = '/' . ltrim( sanitize_text_field( (string) ( $args['path'] ?? '/' ) ), '/' );
		$title   = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		$user_id = absint( $args['user_id'] ?? get_current_user_id() );

		if ( '' === $domain || '' === $title ) {
			return new \WP_Error( 'wp_mcp_invalid_site_args', __( 'Domain and title are required.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_network_create_site',
			$args,
			[
				'domain'  => $domain,
				'path'    => $path,
				'title'   => $title,
				'user_id' => $user_id,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		if ( ! function_exists( 'wpmu_create_blog' ) ) {
			return new \WP_Error( 'wp_mcp_multisite_unavailable', __( 'wpmu_create_blog() unavailable in this runtime.', 'rickmcp' ) );
		}

		$blog_id = wpmu_create_blog( $domain, $path, $title, $user_id );
		if ( is_wp_error( $blog_id ) ) {
			return $blog_id;
		}

		return [
			'blog_id' => (int) $blog_id,
			'domain'  => $domain,
			'path'    => $path,
			'created' => true,
		];
	}

	/**
	 * Network-activate or network-deactivate a plugin.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_network_toggle_plugin( array $args, Guard $guard ) {
		$plugin_file = sanitize_text_field( (string) ( $args['plugin_file'] ?? '' ) );
		$action      = sanitize_key( (string) ( $args['action'] ?? '' ) );

		if ( 'deactivate' === $action && defined( 'WP_MCP_BASENAME' ) && WP_MCP_BASENAME === $plugin_file ) {
			return new \WP_Error( 'wp_mcp_self_lockout_blocked', __( 'RickMCP cannot deactivate itself over MCP.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_network_toggle_plugin',
			$args,
			[
				'plugin_file' => $plugin_file,
				'action'      => $action,
				'network'     => true,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		if ( ! function_exists( 'activate_plugin' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( 'activate' === $action && function_exists( 'activate_plugin' ) ) {
			$res = activate_plugin( $plugin_file, '', true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		} elseif ( function_exists( 'deactivate_plugins' ) ) {
			deactivate_plugins( $plugin_file, false, true );
		}

		return [
			'plugin_file' => $plugin_file,
			'action'      => $action,
			'network'     => true,
			'completed'   => true,
		];
	}
}
