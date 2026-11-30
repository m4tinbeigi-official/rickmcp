<?php
/**
 * RickMCP Add-on: WP-Optimize.
 *
 * @package WpMcp\Addons\Packages\WpOptimize
 */

namespace WpMcp\Addons\Packages\WpOptimize;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes WP-Optimize cache purging and status inspection.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'wp-optimize';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'WPO_VERSION' ) || class_exists( 'WP_Optimize' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_wpo_purge_cache',
			[
				'module'      => 'addons',
				'title'       => 'WP-Optimize: Purge Cache',
				'description' => 'Purge WP-Optimize page cache across the site.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_purge_cache' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wpo_get_status',
			[
				'module'      => 'addons',
				'title'       => 'WP-Optimize: Get Status',
				'description' => 'Inspect WP-Optimize version, cache enabled flag, and minify settings.',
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

	public function tool_purge_cache(): array {
		if ( function_exists( 'wpo_cache_flush' ) ) {
			wpo_cache_flush();
			return [ 'purged' => true, 'method' => 'wpo_cache_flush' ];
		}
		do_action( 'wpo_cache_flush' );
		return [ 'purged' => true, 'method' => 'action_hook' ];
	}

	public function tool_get_status(): array {
		$cache_cfg = get_option( 'wpo_cache_config', [] );
		return [
			'version'       => defined( 'WPO_VERSION' ) ? WPO_VERSION : 'unknown',
			'cache_enabled' => ! empty( $cache_cfg['enable_page_caching'] ),
		];
	}
}
