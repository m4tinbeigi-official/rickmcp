<?php
/**
 * RickMCP Add-on: WP Super Cache.
 *
 * @package WpMcp\Addons\Packages\WpSuperCache
 */

namespace WpMcp\Addons\Packages\WpSuperCache;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes WP Super Cache clearing and status inspection.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'wp-super-cache';
	}

	public function is_target_plugin_active(): bool {
		return function_exists( 'wp_cache_clear_cache' ) || defined( 'WPSC_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_wpsc_clear_cache',
			[
				'module'      => 'addons',
				'title'       => 'WP Super Cache: Clear Cache',
				'description' => 'Clear full WP Super Cache or a specific post cache.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_clear_cache' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wpsc_get_status',
			[
				'module'      => 'addons',
				'title'       => 'WP Super Cache: Get Status',
				'description' => 'Inspect WP Super Cache configuration status.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_status' ],
			]
		);
	}

	public function tool_clear_cache( array $args ): array {
		$pid = absint( $args['post_id'] ?? 0 );
		if ( $pid > 0 && function_exists( 'wp_cache_post_change' ) ) {
			wp_cache_post_change( $pid );
			return [ 'cleared' => true, 'scope' => 'post', 'post_id' => $pid ];
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		return [ 'cleared' => true, 'scope' => 'all' ];
	}

	public function tool_get_status(): array {
		global $cache_enabled;
		return [
			'wp_cache'      => defined( 'WP_CACHE' ) && WP_CACHE,
			'cache_enabled' => ! empty( $cache_enabled ),
		];
	}
}
