<?php
/**
 * Contract for installable/removable RickMCP plugin add-ons.
 *
 * @package WpMcp\Addons
 */

namespace WpMcp\Addons;

use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines metadata check and MCP tool registration for a modular plugin add-on.
 */
interface AddonInterface {

	/**
	 * Unique add-on slug matching its directory name and addon.json slug.
	 */
	public function get_slug(): string;

	/**
	 * Check whether the target WordPress plugin is currently active on this site.
	 */
	public function is_target_plugin_active(): bool;

	/**
	 * Register the add-on's MCP tools, resources, and prompts.
	 */
	public function register( Registry $registry ): void;
}
