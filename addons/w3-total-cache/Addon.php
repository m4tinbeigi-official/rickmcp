<?php
/**
 * RickMCP Add-on: W3 Total Cache.
 *
 * @package WpMcp\Addons\Packages\W3TotalCache
 */

namespace WpMcp\Addons\Packages\W3TotalCache;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes W3 Total Cache flushing and status inspection.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'w3-total-cache';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'W3TC_VERSION' ) || function_exists( 'w3tc_flush_all' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_w3tc_flush',
			[
				'module'      => 'addons',
				'title'       => 'W3TC: Flush Cache',
				'description' => 'Flush all W3 Total Cache layers or a specific post ID cache.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'scope'   => [ 'type' => 'string', 'enum' => [ 'all', 'post' ], 'default' => 'all' ],
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_flush' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_w3tc_get_status',
			[
				'module'      => 'addons',
				'title'       => 'W3TC: Get Status',
				'description' => 'Inspect W3 Total Cache version and active cache flags.',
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

	public function tool_flush( array $args ) {
		$scope = sanitize_key( (string) ( $args['scope'] ?? 'all' ) );
		if ( 'post' === $scope ) {
			$pid = absint( $args['post_id'] ?? 0 );
			if ( $pid <= 0 ) {
				return new \WP_Error( 'wp_mcp_w3tc_invalid_post', __( 'Valid post_id required.', 'rickmcp' ) );
			}
			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( $pid );
			}
			return [ 'flushed' => true, 'scope' => 'post', 'post_id' => $pid ];
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		return [ 'flushed' => true, 'scope' => 'all' ];
	}

	public function tool_status(): array {
		return [
			'version'          => defined( 'W3TC_VERSION' ) ? W3TC_VERSION : 'unknown',
			'wp_cache_enabled' => defined( 'WP_CACHE' ) && WP_CACHE,
		];
	}
}
