<?php
/**
 * WP-CLI Commands for RickMCP Administration (`wp mcp ...`).
 *
 * @package WpMcp\Cli
 */

namespace WpMcp\Cli;

use WpMcp\Plugin;
use WpMcp\Security\TokenManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage RickMCP tokens, kill switch, add-ons, and audit logs from the terminal.
 */
class Commands {

	/**
	 * Display current RickMCP status, endpoints, and tool count.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mcp status
	 */
	public function status(): void {
		$plugin = Plugin::instance();
		$plugin->boot_registry();
		$stats  = $plugin->get_audit_logger()->get_usage_stats();
		$addons = $plugin->get_addon_manager()->list_addons();

		\WP_CLI::line( 'RickMCP Version:    ' . WP_MCP_VERSION );
		\WP_CLI::line( 'MCP Endpoint:      ' . rest_url( 'wp-mcp/v1/mcp' ) );
		\WP_CLI::line( 'Kill Switch:       ' . ( Plugin::is_kill_switch_active() ? 'ACTIVE (LOCKED)' : 'Inactive' ) );
		\WP_CLI::line( 'Registered Tools:  ' . count( $plugin->get_registry()->get_all_tools() ) );
		\WP_CLI::line( 'Add-ons Catalog:   ' . count( $addons ) );
		\WP_CLI::line( 'Audit Total Calls: ' . ( $stats['total_calls'] ?? 0 ) );
	}

	/**
	 * Create a scoped API token (`wp mcp token <create|list|revoke>`).
	 *
	 * ## OPTIONS
	 *
	 * <subcommand>
	 * : Subcommand: create, list, or revoke.
	 *
	 * [<id>]
	 * : Token ID when revoking.
	 *
	 * [--user=<id>]
	 * : WordPress user ID (default 1).
	 *
	 * [--label=<label>]
	 * : Client label.
	 *
	 * [--preset=<preset>]
	 * : Scope preset (read_only, content_editor, store_manager, full_admin).
	 *
	 * [--ttl=<days>]
	 * : Expiration in days.
	 */
	public function token( array $args, array $assoc_args ): void {
		$sub = $args[0] ?? 'list';
		$mgr = Plugin::instance()->get_token_manager();

		if ( 'create' === $sub ) {
			$user_id = (int) ( $assoc_args['user'] ?? 1 );
			$label   = (string) ( $assoc_args['label'] ?? 'WP-CLI Token' );
			$preset  = (string) ( $assoc_args['preset'] ?? 'store_manager' );
			$ttl     = isset( $assoc_args['ttl'] ) ? (int) $assoc_args['ttl'] : null;
			$scopes  = TokenManager::PRESETS[ $preset ] ?? [ 'read' ];

			$res = $mgr->create_token( $user_id, $label, $scopes, [], $ttl );
			if ( is_wp_error( $res ) ) {
				\WP_CLI::error( $res->get_error_message() );
			}
			\WP_CLI::success( 'Token created: ' . $res['token'] );
			return;
		}

		if ( 'revoke' === $sub ) {
			$id = (int) ( $args[1] ?? 0 );
			if ( $id <= 0 || ! $mgr->revoke_token( $id ) ) {
				\WP_CLI::error( 'Failed to revoke token #' . $id );
			}
			\WP_CLI::success( 'Revoked token #' . $id );
			return;
		}

		$tokens = $mgr->list_tokens();
		\WP_CLI\Utils\format_items( 'table', $tokens, [ 'id', 'user_id', 'label', 'token_prefix', 'revoked_at' ] );
	}

	/**
	 * Toggle emergency kill switch (`wp mcp kill-switch <on|off>`).
	 */
	public function kill_switch( array $args ): void {
		$mode   = strtolower( (string) ( $args[0] ?? 'status' ) );
		if ( 'on' === $mode ) {
			update_option( 'wp_mcp_kill_switch', '1', true );
			\WP_CLI::warning( 'RickMCP Emergency Kill Switch ENGAGED.' );
			return;
		}
		if ( 'off' === $mode ) {
			update_option( 'wp_mcp_kill_switch', '0', true );
			\WP_CLI::success( 'RickMCP connections resumed.' );
			return;
		}
		\WP_CLI::line( 'Kill Switch: ' . ( Plugin::is_kill_switch_active() ? 'ON' : 'OFF' ) );
	}

	/**
	 * Manage plugin add-ons (`wp mcp addons <list|activate|deactivate|install|uninstall> [<slug>]`).
	 */
	public function addons( array $args ): void {
		$action = $args[0] ?? 'list';
		$slug   = (string) ( $args[1] ?? '' );
		$mgr    = Plugin::instance()->get_addon_manager();

		if ( 'activate' === $action || 'deactivate' === $action ) {
			$res = $mgr->set_addon_active( $slug, 'activate' === $action );
			if ( is_wp_error( $res ) ) {
				\WP_CLI::error( $res->get_error_message() );
			}
			\WP_CLI::success( sprintf( 'Add-on %s %sd.', $slug, $action ) );
			return;
		}

		if ( 'install' === $action ) {
			$res = $mgr->install_bundled( $slug );
			if ( is_wp_error( $res ) ) {
				\WP_CLI::error( $res->get_error_message() );
			}
			\WP_CLI::success( "Add-on {$slug} installed." );
			return;
		}

		if ( 'uninstall' === $action ) {
			$res = $mgr->uninstall( $slug );
			if ( is_wp_error( $res ) ) {
				\WP_CLI::error( $res->get_error_message() );
			}
			\WP_CLI::success( "Add-on {$slug} uninstalled." );
			return;
		}

		\WP_CLI\Utils\format_items( 'table', $mgr->list_addons(), [ 'slug', 'name', 'installed', 'active', 'target_plugin_active' ] );
	}

	/**
	 * Purge expired audit logs according to audit_retention_days (`wp mcp cleanup-logs`).
	 */
	public function cleanup_logs(): void {
		$deleted = Plugin::instance()->get_audit_logger()->cleanup_expired_logs();
		\WP_CLI::success( sprintf( 'Deleted %d expired audit log entries.', $deleted ) );
	}
}
