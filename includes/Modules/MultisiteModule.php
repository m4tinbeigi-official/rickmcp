<?php
/**
 * WordPress Multisite Network Management Module (Available on Multisite Installs).
 *
 * @package WpMcp\Modules
 */

namespace WpMcp\Modules;

use WpMcp\Mcp\Registry;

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
}
