<?php
/**
 * RickMCP Add-on: LiteSpeed Cache.
 *
 * @package WpMcp\Addons\Packages\LiteSpeedCache
 */

namespace WpMcp\Addons\Packages\LiteSpeedCache;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes LiteSpeed Cache purge and diagnostic inspection tools.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'litespeed-cache';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'LSCWP_V' ) || class_exists( '\\LiteSpeed\\Core' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_lscache_purge',
			[
				'module'      => 'addons',
				'title'       => 'LiteSpeed Cache: Purge Cache',
				'description' => 'Purge all LiteSpeed caches, a specific post ID cache, or a specific URL.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'scope' ],
					'properties' => [
						'scope'   => [ 'type' => 'string', 'enum' => [ 'all', 'post', 'url' ], 'default' => 'all' ],
						'post_id' => [ 'type' => 'integer' ],
						'url'     => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_purge' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_lscache_get_status',
			[
				'module'      => 'addons',
				'title'       => 'LiteSpeed Cache: Get Status',
				'description' => 'Inspect LiteSpeed Cache plugin version and active caching flags.',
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
	 * Purge LiteSpeed cache cleanly via official LiteSpeed actions.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_purge( array $args ) {
		$scope = sanitize_key( (string) ( $args['scope'] ?? 'all' ) );

		if ( 'post' === $scope ) {
			$pid = absint( $args['post_id'] ?? 0 );
			if ( $pid <= 0 ) {
				return new \WP_Error( 'wp_mcp_missing_post_id', __( 'post_id is required when scope=post.', 'rickmcp' ) );
			}
			do_action( 'litespeed_purge_post', $pid );
			return [ 'purged' => true, 'scope' => 'post', 'post_id' => $pid ];
		}

		if ( 'url' === $scope ) {
			$url = esc_url_raw( (string) ( $args['url'] ?? '' ) );
			if ( '' === $url ) {
				return new \WP_Error( 'wp_mcp_missing_url', __( 'url is required when scope=url.', 'rickmcp' ) );
			}
			do_action( 'litespeed_purge_url', $url );
			return [ 'purged' => true, 'scope' => 'url', 'url' => $url ];
		}

		do_action( 'litespeed_purge_all' );
		return [ 'purged' => true, 'scope' => 'all' ];
	}

	/**
	 * Return LiteSpeed Cache diagnostic status.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_status(): array {
		return [
			'version'      => defined( 'LSCWP_V' ) ? LSCWP_V : 'unknown',
			'cache_enabled'=> (bool) get_option( 'litespeed.conf.cache', true ),
		];
	}
}
