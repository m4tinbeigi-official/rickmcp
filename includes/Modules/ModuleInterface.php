<?php
/**
 * Contract for pluggable RickMCP modules.
 *
 * @package WpMcp\Modules
 */

namespace WpMcp\Modules;

use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines lifecycle registration for each modular capability group.
 */
interface ModuleInterface {

	/**
	 * Unique module identifier slug (matches settings['enabled_modules']).
	 */
	public function get_id(): string;

	/**
	 * Whether underlying dependencies (e.g., WooCommerce) are present.
	 */
	public function is_available(): bool;

	/**
	 * Register tools, resources, and prompts on the MCP Registry.
	 */
	public function register( Registry $registry ): void;
}
