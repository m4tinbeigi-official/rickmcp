<?php
/**
 * Plugin activation, deactivation, and schema management.
 *
 * @package WpMcp
 */

namespace WpMcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles database table creation and default settings on activation.
 */
class Activator {

	/**
	 * Current schema version.
	 */
	public const DB_VERSION = '1.0.0';

	/**
	 * Run activation setup.
	 */
	public static function activate(): void {
		self::create_tables();
		self::seed_defaults();
		( new Addons\AddonManager() )->seed_bundled_addons();
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( 'wp_mcp_cleanup_audit_logs' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wp_mcp_cleanup_audit_logs' );
		}
		update_option( 'wp_mcp_db_version', self::DB_VERSION );
	}

	/**
	 * Run cleanup on deactivation (preserves tokens and audit history).
	 */
	public static function deactivate(): void {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'wp_mcp_cleanup_audit_logs' );
		}
	}

	/**
	 * Default plugin settings matrix.
	 *
	 * High-privilege modules (`users`, `system`, `plugins`) are disabled by default
	 * to enforce explicit administrator opt-in.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return [
			'enabled_modules'          => [
				'content'     => true,
				'media'       => true,
				'navigation'  => true,
				'woocommerce' => true,
				'seo'         => true,
				'discovery'   => true,
				'abilities'   => true,
				'addons'      => true,
				'multisite'   => false,
				'users'       => false,
				'system'      => false,
				'plugins'     => false,
			],
			'disabled_tools'           => [],
			'allow_app_passwords'      => true,
			'require_dry_run_for_bulk' => true,
			'rate_limit_per_minute'    => 120,
			'enable_dynamic_rest'      => false,
			'enable_snapshots'         => true,
			'audit_retention_days'     => 90,
			'delete_data_on_uninstall' => false,
			'enforce_draft_only'       => false,
			'confirmation_ttl_minutes' => 10,
			'global_ip_allowlist'      => '',
			'allowed_cors_origins'     => '',
			'security_alert_email'     => '',
			'security_webhook_url'     => '',
			'max_upload_size_mb'       => 10,
			'allowed_mime_types'       => 'image/jpeg,image/png,image/webp,image/gif',
			'read_only_mode'           => false,
			'allowed_post_types'       => '',
			'oauth_enabled'            => true,
			'oauth_token_ttl_days'     => 30,
			'snapshot_retention_days'  => 30,
			'max_snapshots_stored'     => 500,
			'redact_pii_in_logs'       => false,
			'outbound_webhooks_enabled'=> false,
			'outbound_webhook_url'     => '',
			'outbound_webhook_secret'  => '',
			'outbound_webhook_events'  => [ 'wp_mcp_tool_executed', 'woo_new_order', 'wp_new_comment', 'wp_post_published' ],
		];
	}

	/**
	 * Create plugin custom database tables via dbDelta.
	 */
	public static function create_tables(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset_collate = $wpdb->get_charset_collate();
		$tokens_table    = $wpdb->prefix . 'wp_mcp_tokens';
		$logs_table      = $wpdb->prefix . 'wp_mcp_audit_logs';

		$sql_tokens = "CREATE TABLE {$tokens_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			label varchar(191) NOT NULL,
			token_prefix varchar(24) NOT NULL,
			token_hash char(64) NOT NULL,
			scopes text NOT NULL,
			allowed_ips text NOT NULL,
			expires_at datetime NULL DEFAULT NULL,
			last_used_at datetime NULL DEFAULT NULL,
			created_at datetime NOT NULL,
			revoked_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY user_id (user_id)
		) {$charset_collate};";

		$sql_logs = "CREATE TABLE {$logs_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			token_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tool_name varchar(128) NOT NULL,
			module varchar(64) NOT NULL,
			risk_tier varchar(32) NOT NULL DEFAULT 'safe',
			status varchar(32) NOT NULL DEFAULT 'success',
			args_json longtext NULL,
			result_summary text NULL,
			target_type varchar(64) NULL DEFAULT NULL,
			target_id varchar(128) NULL DEFAULT NULL,
			snapshot_json longtext NULL,
			rolled_back_at datetime NULL DEFAULT NULL,
			ip_address varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY tool_name (tool_name),
			KEY user_id (user_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		if ( function_exists( 'dbDelta' ) ) {
			dbDelta( $sql_tokens );
			dbDelta( $sql_logs );
		}
	}

	/**
	 * Seed default plugin options if missing.
	 */
	private static function seed_defaults(): void {
		if ( false === get_option( 'wp_mcp_settings', false ) ) {
			add_option( 'wp_mcp_settings', self::default_settings(), '', 'no' );
		}
		if ( false === get_option( 'wp_mcp_kill_switch', false ) ) {
			add_option( 'wp_mcp_kill_switch', '0', '', 'yes' );
		}
	}
}
