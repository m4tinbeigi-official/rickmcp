<?php
/**
 * RickMCP Add-on: WP Rocket.
 *
 * @package WpMcp\Addons\Packages\WpRocket
 */

namespace WpMcp\Addons\Packages\WpRocket;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes WP Rocket cache clearing, preloading, and configuration inspection.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'wp-rocket';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'WP_ROCKET_VERSION' ) || function_exists( 'rocket_clean_domain' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_wprocket_purge',
			[
				'module'      => 'addons',
				'title'       => 'WP Rocket: Clear Cache',
				'description' => 'Clear full domain cache or a specific post ID cache in WP Rocket.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'scope'   => [ 'type' => 'string', 'enum' => [ 'domain', 'post' ], 'default' => 'domain' ],
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_purge' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wprocket_preload',
			[
				'module'      => 'addons',
				'title'       => 'WP Rocket: Trigger Preload',
				'description' => 'Trigger WP Rocket sitemap cache preload.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_preload' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wprocket_get_status',
			[
				'module'      => 'addons',
				'title'       => 'WP Rocket: Get Status',
				'description' => 'Inspect WP Rocket version and key optimization flags.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_status' ],
			]
		);
	}

	/**
	 * Clear WP Rocket cache.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_purge( array $args ) {
		$scope = sanitize_key( (string) ( $args['scope'] ?? 'domain' ) );
		if ( 'post' === $scope ) {
			$pid = absint( $args['post_id'] ?? 0 );
			if ( $pid <= 0 || ! function_exists( 'rocket_clean_post' ) ) {
				return new \WP_Error( 'wp_mcp_wprocket_invalid_post', __( 'Valid post_id required.', 'rickmcp' ) );
			}
			rocket_clean_post( $pid );
			return [ 'cleared' => true, 'scope' => 'post', 'post_id' => $pid ];
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		return [ 'cleared' => true, 'scope' => 'domain' ];
	}

	/**
	 * Trigger sitemap preload.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_preload(): array {
		if ( function_exists( 'run_rocket_sitemap_preload' ) ) {
			run_rocket_sitemap_preload();
			return [ 'preload_triggered' => true ];
		}
		return [ 'preload_triggered' => false ];
	}

	/**
	 * Get WP Rocket status.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_status(): array {
		$opts = (array) get_option( 'wp_rocket_settings', [] );
		return [
			'version'        => defined( 'WP_ROCKET_VERSION' ) ? WP_ROCKET_VERSION : 'unknown',
			'minify_css'     => ! empty( $opts['minify_css'] ),
			'minify_js'      => ! empty( $opts['minify_js'] ),
			'lazyload'       => ! empty( $opts['lazyload'] ),
			'manual_preload' => ! empty( $opts['manual_preload'] ),
		];
	}
}
