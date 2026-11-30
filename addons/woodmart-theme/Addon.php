<?php
/**
 * WP-MCP Add-on: WoodMart Theme Options.
 *
 * @package WpMcp\Addons\Packages\WoodMart
 */

namespace WpMcp\Addons\Packages\WoodMart;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes safe inspection and updates of WoodMart theme options.
 */
class Addon implements AddonInterface {

	private const BLOCKED_KEYS = [ 'custom_js', 'custom_css', 'google_map_api_key', 'insta_token' ];

	public function get_slug(): string {
		return 'woodmart-theme';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'WOODMART_CORE_VERSION' ) || defined( 'WOODMART_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_woodmart_get_options',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Inspect Theme Options',
				'description' => 'Read safe WoodMart theme configuration options (shop layout, promo bar, typography, colors).',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'keys' => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
					],
				],
				'callback'    => [ $this, 'tool_get_options' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woodmart_update_option',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Update Safe Theme Option',
				'description' => 'Update a safe non-script WoodMart theme option key inside xts-woodmart-options with rollback snapshot.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [
					'type' => 'option',
					'id'   => 'xts-woodmart-options',
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'key', 'value' ],
					'properties' => [
						'key'   => [ 'type' => 'string' ],
						'value' => [ 'type' => [ 'string', 'integer', 'boolean' ] ],
					],
				],
				'callback'    => [ $this, 'tool_update_option' ],
			]
		);
	}

	/**
	 * Read WoodMart theme options cleanly.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_get_options( array $args ): array {
		$all  = (array) get_option( 'xts-woodmart-options', [] );
		$keys = is_array( $args['keys'] ?? null ) ? array_map( 'sanitize_key', $args['keys'] ) : [];

		$safe = [];
		foreach ( $all as $k => $v ) {
			if ( in_array( (string) $k, self::BLOCKED_KEYS, true ) ) {
				continue;
			}
			if ( ! empty( $keys ) && ! in_array( (string) $k, $keys, true ) ) {
				continue;
			}
			$safe[ $k ] = $v;
		}

		return [ 'options' => array_slice( $safe, 0, 80, true ) ];
	}

	/**
	 * Update a single safe WoodMart theme option.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_option( array $args ) {
		$key = sanitize_key( (string) ( $args['key'] ?? '' ) );
		if ( '' === $key || in_array( $key, self::BLOCKED_KEYS, true ) ) {
			return new \WP_Error( 'wp_mcp_woodmart_key_forbidden', __( 'This WoodMart option key cannot be modified via MCP.', 'rickmcp' ) );
		}

		$all         = (array) get_option( 'xts-woodmart-options', [] );
		$val         = is_string( $args['value'] ) ? sanitize_text_field( $args['value'] ) : $args['value'];
		$all[ $key ] = $val;
		update_option( 'xts-woodmart-options', $all );

		return [
			'key'     => $key,
			'value'   => $val,
			'updated' => true,
		];
	}
}
