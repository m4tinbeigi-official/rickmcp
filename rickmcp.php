<?php
/**
 * Plugin Name:       RickMCP
 * Plugin URI:        https://github.com/m4tinbeigi-official/rickmcp
 * Description:       Turn your WordPress & WooCommerce site into a secure Model Context Protocol (MCP) Server for full-site AI management with scoped tokens, dry-run previews, and 1-click rollback.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            Rick Sanchez
 * Author URI:        https://ricksanchez.ir
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rickmcp
 * Domain Path:       /languages
 *
 * @package WpMcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WP_MCP_VERSION', '1.1.0' );
define( 'WP_MCP_FILE', __FILE__ );
define( 'WP_MCP_PATH', plugin_dir_path( __FILE__ ) );
define( 'WP_MCP_URL', plugin_dir_url( __FILE__ ) );
define( 'WP_MCP_BASENAME', plugin_basename( __FILE__ ) );

// Built-in PSR-4 autoloader so the plugin works out-of-the-box without requiring Composer in production.
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'WpMcp\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative_class = substr( $class_name, strlen( $prefix ) );
		$file           = WP_MCP_PATH . 'includes/' . str_replace( '\\', '/', $relative_class ) . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, [ \WpMcp\Activator::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \WpMcp\Activator::class, 'deactivate' ] );

add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain( 'rickmcp', false, dirname( WP_MCP_BASENAME ) . '/languages' );
		\WpMcp\Plugin::instance()->init();
	}
);
