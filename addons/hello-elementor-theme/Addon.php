<?php
/**
 * RickMCP Add-on: Hello Elementor Theme Manager.
 *
 * @package WpMcp\Addons\Packages\HelloElementorTheme
 */

namespace WpMcp\Addons\Packages\HelloElementorTheme;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Hello Elementor theme settings.
 */
class Addon implements AddonInterface {

	private const ALLOWED_OPTIONS = [
		'hello_elementor_settings_description_meta_tag',
		'hello_elementor_settings_skip_link',
		'hello_elementor_settings_header_footer',
		'hello_elementor_settings_page_title',
		'hello_elementor_settings_hello_style',
		'hello_elementor_settings_hello_theme',
	];

	public function get_slug(): string {
		return 'hello-elementor-theme';
	}

	public function is_target_plugin_active(): bool {
		$theme = wp_get_theme();
		$slug  = strtolower( (string) $theme->get_template() );
		return 'hello-elementor' === $slug || defined( 'HELLO_ELEMENTOR_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_hello_get_settings',
			[
				'module'      => 'addons',
				'title'       => 'Hello Elementor: Get Settings',
				'description' => 'Retrieve Hello Elementor theme settings flags.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_settings' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_hello_update_setting',
			[
				'module'      => 'addons',
				'title'       => 'Hello Elementor: Update Setting',
				'description' => 'Update a Hello Elementor setting option with rollback snapshot.',
				'capability'  => 'edit_theme_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [ 'type' => 'option', 'id' => sanitize_key( (string) ( $args['key'] ?? '' ) ) ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'key', 'value' ],
					'properties' => [
						'key'   => [ 'type' => 'string', 'enum' => self::ALLOWED_OPTIONS ],
						'value' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_update_setting' ],
			]
		);
	}

	public function tool_get_settings(): array {
		$out = [];
		foreach ( self::ALLOWED_OPTIONS as $opt ) {
			$out[ $opt ] = get_option( $opt, '' );
		}
		return [ 'settings' => $out ];
	}

	public function tool_update_setting( array $args ) {
		$key = sanitize_key( (string) ( $args['key'] ?? '' ) );
		if ( ! in_array( $key, self::ALLOWED_OPTIONS, true ) ) {
			return new \WP_Error( 'wp_mcp_hello_invalid_key', __( 'Invalid Hello Elementor setting key.', 'rickmcp' ) );
		}

		$val = sanitize_text_field( (string) ( $args['value'] ?? '' ) );
		update_option( $key, $val );

		return [ 'updated' => true, 'key' => $key, 'value' => $val ];
	}
}
