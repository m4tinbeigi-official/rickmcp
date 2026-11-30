<?php
/**
 * RickMCP Add-on: Wordfence Security.
 *
 * @package WpMcp\Addons\Packages\Wordfence
 */

namespace WpMcp\Addons\Packages\Wordfence;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Wordfence firewall inspection, IP blocking/unblocking, scan issues, and scan triggers.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'wordfence';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'wordfence' ) || defined( 'WORDFENCE_VERSION' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_wordfence_get_status',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: Get Security Status',
				'description' => 'Retrieve Wordfence firewall status, WAF mode, and version.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_status' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wordfence_list_blocked_ips',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: List Blocked IPs',
				'description' => 'List IP addresses currently blocked by Wordfence firewall rules.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'limit' => [ 'type' => 'integer', 'default' => 50 ],
					],
				],
				'callback'    => [ $this, 'tool_list_blocked_ips' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wordfence_block_ip',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: Block IP Address',
				'description' => 'Block an IPv4/IPv6 address in Wordfence firewall with reason and optional duration.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'ip' ],
					'properties' => [
						'ip'             => [ 'type' => 'string' ],
						'reason'         => [ 'type' => 'string', 'default' => 'Blocked via RickMCP' ],
						'duration_hours' => [ 'type' => 'integer', 'default' => 0 ],
					],
				],
				'callback'    => [ $this, 'tool_block_ip' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wordfence_unblock_ip',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: Unblock IP Address',
				'description' => 'Remove a Wordfence IP block by block_id or IP address.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'block_id' => [ 'type' => 'integer' ],
						'ip'       => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_unblock_ip' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wordfence_list_issues',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: List Scan Issues',
				'description' => 'List security scan issues detected by Wordfence (wfissues).',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'status' => [ 'type' => 'string', 'enum' => [ 'new', 'ignoreP', 'ignoreC', 'all' ], 'default' => 'new' ],
						'limit'  => [ 'type' => 'integer', 'default' => 50 ],
					],
				],
				'callback'    => [ $this, 'tool_list_issues' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wordfence_trigger_scan',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: Trigger Security Scan',
				'description' => 'Start a Wordfence security scan on the site.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_trigger_scan' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wordfence_get_config',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: Get Firewall & Scan Config',
				'description' => 'Inspect key Wordfence configuration flags from wfconfig table.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_config' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wordfence_resolve_issue',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: Resolve or Ignore Issue',
				'description' => 'Update a Wordfence scan issue status (ignoreP, ignoreC, new) or delete it.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'issue_id', 'action' ],
					'properties' => [
						'issue_id' => [ 'type' => 'integer' ],
						'action'   => [ 'type' => 'string', 'enum' => [ 'ignoreP', 'ignoreC', 'new', 'delete' ] ],
					],
				],
				'callback'    => [ $this, 'tool_resolve_issue' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wordfence_list_live_traffic',
			[
				'module'      => 'addons',
				'title'       => 'Wordfence: List Live Traffic Hits',
				'description' => 'Inspect recent Wordfence Live Traffic hits (wfhits) for threat analysis.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'limit' => [ 'type' => 'integer', 'default' => 50 ],
					],
				],
				'callback'    => [ $this, 'tool_list_live_traffic' ],
			]
		);
	}

	public function tool_get_status(): array {
		$waf_status = get_option( 'wordfence_wafStatus', 'disabled' );
		$version    = defined( 'WORDFENCE_VERSION' ) ? WORDFENCE_VERSION : 'unknown';

		return [
			'wordfence_version' => $version,
			'firewall_status'   => $waf_status,
		];
	}

	public function tool_list_blocked_ips( array $args ): array {
		global $wpdb;
		$limit = max( 1, min( 100, absint( $args['limit'] ?? 50 ) ) );
		if ( ! isset( $wpdb->prefix ) ) {
			return [ 'total' => 0, 'blocked_ips' => [] ];
		}
		$table = $wpdb->prefix . 'wfblocks7';
		$ips   = [];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $this->table_exists( $table ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, IP, blockedTime, expiration, reason FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$raw_ip = $row['IP'] ?? '';
					if ( is_string( $raw_ip ) && ( 4 === strlen( $raw_ip ) || 16 === strlen( $raw_ip ) ) ) {
						$decoded = @inet_ntop( $raw_ip );
						if ( false !== $decoded ) {
							$row['IP'] = $decoded;
						}
					}
					$ips[] = $row;
				}
			}
		}

		return [
			'total'       => count( $ips ),
			'blocked_ips' => $ips,
		];
	}

	public function tool_block_ip( array $args ) {
		global $wpdb;
		$ip = trim( sanitize_text_field( (string) ( $args['ip'] ?? '' ) ) );
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return new \WP_Error( 'wp_mcp_wordfence_invalid_ip', __( 'Valid IPv4 or IPv6 address required.', 'rickmcp' ) );
		}

		$reason   = sanitize_text_field( (string) ( $args['reason'] ?? 'Blocked via RickMCP' ) );
		$hours    = absint( $args['duration_hours'] ?? 0 );
		$duration = $hours > 0 ? $hours * 3600 : 0;

		if ( class_exists( 'wfBlock' ) && method_exists( 'wfBlock', 'create' ) ) {
			\wfBlock::create(
				[
					'type'       => defined( 'wfBlock::TYPE_IP_MANUAL' ) ? \wfBlock::TYPE_IP_MANUAL : 1,
					'ip'         => $ip,
					'reason'     => $reason,
					'expiration' => $duration > 0 ? time() + $duration : 0,
				]
			);
			return [ 'blocked' => true, 'ip' => $ip, 'reason' => $reason, 'method' => 'wfBlock' ];
		}

		if ( isset( $wpdb->prefix ) ) {
			$table = $wpdb->prefix . 'wfblocks7';
			if ( $this->table_exists( $table ) ) {
				$packed = @inet_pton( $ip );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert(
					$table,
					[
						'type'        => 1,
						'IP'          => false !== $packed ? $packed : $ip,
						'blockedTime' => time(),
						'reason'      => $reason,
						'expiration'  => $duration > 0 ? time() + $duration : 0,
					]
				);
				return [ 'blocked' => true, 'ip' => $ip, 'reason' => $reason, 'block_id' => (int) $wpdb->insert_id ];
			}
		}

		return new \WP_Error( 'wp_mcp_wordfence_unavailable', __( 'Wordfence blocks table not available.', 'rickmcp' ) );
	}

	public function tool_unblock_ip( array $args ) {
		global $wpdb;
		$block_id = absint( $args['block_id'] ?? 0 );
		$ip       = trim( sanitize_text_field( (string) ( $args['ip'] ?? '' ) ) );

		if ( $block_id <= 0 && '' === $ip ) {
			return new \WP_Error( 'wp_mcp_wordfence_missing_target', __( 'Either block_id or ip is required.', 'rickmcp' ) );
		}

		if ( ! isset( $wpdb->prefix ) ) {
			return new \WP_Error( 'wp_mcp_wordfence_unavailable', __( 'Wordfence database not available.', 'rickmcp' ) );
		}

		$table = $wpdb->prefix . 'wfblocks7';
		if ( ! $this->table_exists( $table ) ) {
			return [ 'unblocked' => false, 'reason' => 'table_not_found' ];
		}

		if ( $block_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$deleted = $wpdb->delete( $table, [ 'id' => $block_id ], [ '%d' ] );
			return [ 'unblocked' => (bool) $deleted, 'block_id' => $block_id ];
		}

		$packed = @inet_pton( $ip );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( $table, [ 'IP' => false !== $packed ? $packed : $ip ] );
		return [ 'unblocked' => (bool) $deleted, 'ip' => $ip ];
	}

	public function tool_list_issues( array $args ): array {
		global $wpdb;
		$limit  = max( 1, min( 100, absint( $args['limit'] ?? 50 ) ) );
		$status = sanitize_key( (string) ( $args['status'] ?? 'new' ) );
		if ( ! isset( $wpdb->prefix ) ) {
			return [ 'issues' => [] ];
		}

		$table = $wpdb->prefix . 'wfissues';
		if ( ! $this->table_exists( $table ) ) {
			return [ 'issues' => [] ];
		}

		if ( 'all' === $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, time, type, severity, status, shortMsg FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, time, type, severity, status, shortMsg FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT %d", $status, $limit ), ARRAY_A );
		}

		return [ 'issues' => is_array( $rows ) ? $rows : [] ];
	}

	public function tool_trigger_scan(): array {
		if ( class_exists( 'wfScanEngine' ) && method_exists( 'wfScanEngine', 'startScan' ) ) {
			\wfScanEngine::startScan();
			return [ 'scan_started' => true, 'method' => 'wfScanEngine' ];
		}
		do_action( 'wordfence_start_scheduled_scan' );
		return [ 'scan_started' => true, 'method' => 'action_hook' ];
	}

	public function tool_get_config(): array {
		global $wpdb;
		$keys = [
			'wafStatus',
			'loginSec_maxFailures',
			'loginSec_lockoutMins',
			'liveTrafficEnabled',
			'scansEnabled_core',
			'scansEnabled_plugins',
			'scansEnabled_themes',
			'firewallEnabled',
		];
		$cfg = [];
		if ( isset( $wpdb->prefix ) ) {
			$table = $wpdb->prefix . 'wfconfig';
			if ( $this->table_exists( $table ) ) {
				$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT name, val FROM {$table} WHERE name IN ({$placeholders})", ...$keys ), ARRAY_A );
				if ( is_array( $rows ) ) {
					foreach ( $rows as $row ) {
						$cfg[ (string) $row['name'] ] = $row['val'];
					}
				}
			}
		}
		return [ 'config' => $cfg ];
	}

	public function tool_resolve_issue( array $args ) {
		global $wpdb;
		$issue_id = absint( $args['issue_id'] ?? 0 );
		$action   = (string) ( $args['action'] ?? '' );
		$allowed  = [ 'ignoreP', 'ignoreC', 'new', 'delete' ];
		if ( $issue_id <= 0 || ! in_array( $action, $allowed, true ) ) {
			return new \WP_Error( 'wp_mcp_wordfence_invalid_issue', __( 'Valid issue_id and action required.', 'rickmcp' ) );
		}
		if ( ! isset( $wpdb->prefix ) ) {
			return new \WP_Error( 'wp_mcp_wordfence_unavailable', __( 'Wordfence database not available.', 'rickmcp' ) );
		}
		$table = $wpdb->prefix . 'wfissues';
		if ( ! $this->table_exists( $table ) ) {
			return [ 'updated' => false, 'reason' => 'table_not_found' ];
		}
		if ( 'delete' === $action ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = $wpdb->delete( $table, [ 'id' => $issue_id ], [ '%d' ] );
			return [ 'deleted' => (bool) $ok, 'issue_id' => $issue_id ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->update( $table, [ 'status' => $action ], [ 'id' => $issue_id ], [ '%s' ], [ '%d' ] );
		return [ 'updated' => false !== $ok, 'issue_id' => $issue_id, 'status' => $action ];
	}

	public function tool_list_live_traffic( array $args ): array {
		global $wpdb;
		$limit = max( 1, min( 100, absint( $args['limit'] ?? 50 ) ) );
		if ( ! isset( $wpdb->prefix ) ) {
			return [ 'hits' => [] ];
		}
		$table = $wpdb->prefix . 'wfhits';
		if ( ! $this->table_exists( $table ) ) {
			return [ 'hits' => [] ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, ctime, IP, URL, statusCode, action, userID FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		$hits = [];
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$raw_ip = $row['IP'] ?? '';
				if ( is_string( $raw_ip ) && ( 4 === strlen( $raw_ip ) || 16 === strlen( $raw_ip ) ) ) {
					$decoded = @inet_ntop( $raw_ip );
					if ( false !== $decoded ) {
						$row['IP'] = $decoded;
					}
				}
				$hits[] = $row;
			}
		}
		return [ 'hits' => $hits ];
	}

	private function table_exists( string $table ): bool {
		global $wpdb;
		if ( ! isset( $wpdb->prefix ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}
}
