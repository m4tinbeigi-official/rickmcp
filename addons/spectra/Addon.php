<?php
/**
 * RickMCP Add-on: Spectra Gutenberg Blocks.
 *
 * @package WpMcp\Addons\Packages\Spectra
 */

namespace WpMcp\Addons\Packages\Spectra;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Brainstorm Force Spectra block settings and asset cache.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'spectra';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'UAGB_VER' ) || class_exists( 'UAGB_Loader' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_spectra_get_settings',
			[
				'module'      => 'addons',
				'title'       => 'Spectra: Get Global Settings',
				'description' => 'Retrieve Spectra global Gutenberg block settings.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_settings' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_spectra_regenerate_assets',
			[
				'module'      => 'addons',
				'title'       => 'Spectra: Regenerate Asset Cache',
				'description' => 'Regenerate Spectra block CSS and JavaScript file caches.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_regenerate_assets' ],
			]
		);
	}

	public function tool_get_settings(): array {
		$settings = (array) get_option( '_uagb_global_settings', [] );
		return [ 'settings' => $settings ];
	}

	public function tool_regenerate_assets(): array {
		if ( class_exists( '\UAGB_Admin_Helper' ) && method_exists( '\UAGB_Admin_Helper', 'clear_cache' ) ) {
			\UAGB_Admin_Helper::clear_cache();
		}

		return [ 'regenerated' => true ];
	}
}
