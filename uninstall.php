<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package WpMcp
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$settings = get_option( 'wp_mcp_settings', [] );

if ( ! empty( $settings['delete_data_on_uninstall'] ) ) {
	global $wpdb;

	$tokens_table = $wpdb->prefix . 'wp_mcp_tokens';
	$logs_table   = $wpdb->prefix . 'wp_mcp_audit_logs';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $tokens_table ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $logs_table ) );
}

delete_option( 'wp_mcp_settings' );
delete_option( 'wp_mcp_kill_switch' );
delete_option( 'wp_mcp_db_version' );
delete_option( 'wp_mcp_addons_state' );
delete_option( 'wp_mcp_addons_seeded' );
delete_option( 'wp_mcp_addons_seeded_slugs' );
