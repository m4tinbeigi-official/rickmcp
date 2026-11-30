<?php
/**
 * Structured AI action audit logger and rollback coordinator.
 *
 * @package WpMcp\Audit
 */

namespace WpMcp\Audit;

use WpMcp\Security\Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records every MCP tool execution and provides query/rollback APIs for the admin UI.
 */
class AuditLogger {

	private SnapshotManager $snapshot_manager;

	public function __construct( SnapshotManager $snapshot_manager ) {
		$this->snapshot_manager = $snapshot_manager;
	}

	/**
	 * Persist an audit log entry.
	 *
	 * @param array<string, mixed> $entry Log fields.
	 */
	public function log( array $entry ): int {
		global $wpdb;

		$table = $wpdb->prefix . 'wp_mcp_audit_logs';
		$args  = $entry['args'] ?? [];

		if ( is_array( $args ) ) {
			unset( $args['confirmation_token'] );
		}

		$args_json     = Guard::redact_for_audit( (string) wp_json_encode( $args ) );
		$snapshot_json = ! empty( $entry['snapshot'] ) ? wp_json_encode( $entry['snapshot'] ) : null;
		$summary       = Guard::redact_for_audit( (string) ( $entry['result_summary'] ?? '' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			[
				'user_id'        => (int) ( $entry['user_id'] ?? 0 ),
				'token_id'       => (int) ( $entry['token_id'] ?? 0 ),
				'tool_name'      => sanitize_text_field( (string) ( $entry['tool_name'] ?? '' ) ),
				'module'         => sanitize_text_field( (string) ( $entry['module'] ?? 'core' ) ),
				'risk_tier'      => sanitize_text_field( (string) ( $entry['risk_tier'] ?? 'safe' ) ),
				'status'         => sanitize_text_field( (string) ( $entry['status'] ?? 'success' ) ),
				'args_json'      => $args_json,
				'result_summary' => substr( $summary, 0, 1000 ),
				'target_type'    => isset( $entry['target_type'] ) ? sanitize_text_field( (string) $entry['target_type'] ) : null,
				'target_id'      => isset( $entry['target_id'] ) ? sanitize_text_field( (string) $entry['target_id'] ) : null,
				'snapshot_json'  => $snapshot_json,
				'rolled_back_at' => null,
				'ip_address'     => sanitize_text_field( (string) ( $entry['ip_address'] ?? '' ) ),
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			],
			[ '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);

		$risk   = (string) ( $entry['risk_tier'] ?? 'safe' );
		$status = (string) ( $entry['status'] ?? 'success' );
		if ( 'critical' === $risk || 'denied' === $status ) {
			\WpMcp\Plugin::send_security_alert(
				'Security Event: ' . (string) ( $entry['tool_name'] ?? 'Action' ),
				sprintf(
					"Tool: %s\nRisk Tier: %s\nStatus: %s\nIP: %s\nSummary: %s",
					(string) ( $entry['tool_name'] ?? '' ),
					$risk,
					$status,
					(string) ( $entry['ip_address'] ?? '' ),
					$summary
				)
			);
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch recent audit log rows for the admin timeline.
	 *
	 * @param int $limit  Maximum rows.
	 * @param int $offset Row offset.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_logs( int $limit = 50, int $offset = 0 ): array {
		global $wpdb;

		$table  = $wpdb->prefix . 'wp_mcp_audit_logs';
		$limit  = max( 1, min( 2000, $limit ) );
		$offset = max( 0, $offset );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, user_id, token_id, tool_name, module, risk_tier, status, args_json, result_summary, target_type, target_id, (snapshot_json IS NOT NULL) AS has_snapshot, rolled_back_at, ip_address, created_at FROM %i ORDER BY id DESC LIMIT %d OFFSET %d',
				$table,
				$limit,
				$offset
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return [];
		}

		return array_map(
			static function ( array $row ): array {
				$row['id']           = (int) $row['id'];
				$row['user_id']      = (int) $row['user_id'];
				$row['token_id']     = (int) $row['token_id'];
				$row['has_snapshot'] = ! empty( $row['has_snapshot'] );
				$row['args']         = json_decode( (string) ( $row['args_json'] ?? '{}' ), true ) ?: [];
				unset( $row['args_json'] );
				return $row;
			},
			$rows
		);
	}

	/**
	 * Roll back a previously logged action using its stored snapshot.
	 *
	 * @param int $log_id Audit log record ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function rollback_log( int $log_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'wp_mcp_audit_logs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $log_id ),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return new \WP_Error( 'wp_mcp_log_not_found', __( 'Audit log entry not found.', 'rickmcp' ) );
		}

		if ( ! empty( $row['rolled_back_at'] ) ) {
			return new \WP_Error( 'wp_mcp_already_rolled_back', __( 'This entry has already been rolled back.', 'rickmcp' ) );
		}

		if ( empty( $row['snapshot_json'] ) ) {
			return new \WP_Error( 'wp_mcp_no_snapshot', __( 'No snapshot available for this audit entry.', 'rickmcp' ) );
		}

		$snapshot = json_decode( (string) $row['snapshot_json'], true );
		if ( ! is_array( $snapshot ) ) {
			return new \WP_Error( 'wp_mcp_corrupt_snapshot', __( 'Snapshot payload could not be decoded.', 'rickmcp' ) );
		}

		$result = $this->snapshot_manager->restore( $snapshot );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			[ 'rolled_back_at' => gmdate( 'Y-m-d H:i:s' ) ],
			[ 'id' => $log_id ],
			[ '%s' ],
			[ '%d' ]
		);

		$this->log(
			[
				'user_id'        => get_current_user_id(),
				'token_id'       => 0,
				'tool_name'      => 'wp_mcp_admin_rollback',
				'module'         => (string) $row['module'],
				'risk_tier'      => 'standard',
				'status'         => 'success',
				'args'           => [ 'rolled_back_log_id' => $log_id ],
				'result_summary' => sprintf( 'Rolled back log #%d (%s)', $log_id, $row['tool_name'] ),
				'target_type'    => $row['target_type'],
				'target_id'      => $row['target_id'],
				'ip_address'     => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1',
			]
		);

		return $result;
	}

	/**
	 * Delete audit log entries older than retention days.
	 *
	 * @param int|null $days Optional retention days override.
	 */
	public function cleanup_expired_logs( ?int $days = null ): int {
		global $wpdb;

		$settings = \WpMcp\Plugin::get_settings();
		$days     = max( 1, $days ?? (int) ( $settings['audit_retention_days'] ?? 90 ) );
		$cutoff   = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$table    = $wpdb->prefix . 'wp_mcp_audit_logs';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $cutoff )
		);

		$snapshot_days = max( 1, (int) ( $settings['snapshot_retention_days'] ?? 30 ) );
		$this->prune_snapshots( $snapshot_days );

		$max_snapshots = max( 10, (int) ( $settings['max_snapshots_stored'] ?? 500 ) );
		$this->enforce_max_snapshots( $max_snapshots );

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Keep at most $max_snapshots recent snapshot payloads, nulling older ones.
	 */
	public function enforce_max_snapshots( int $max_snapshots = 500 ): int {
		global $wpdb;

		$max_snapshots = max( 1, $max_snapshots );
		$table         = $wpdb->prefix . 'wp_mcp_audit_logs';

		if ( ! method_exists( $wpdb, 'get_var' ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$threshold_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE snapshot_json IS NOT NULL ORDER BY id DESC LIMIT 1 OFFSET %d',
				$table,
				$max_snapshots
			)
		);

		if ( null === $threshold_id ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$affected = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET snapshot_json = NULL WHERE snapshot_json IS NOT NULL AND id <= %d',
				$table,
				(int) $threshold_id
			)
		);

		return is_int( $affected ) ? $affected : 0;
	}

	/**
	 * Compute live usage analytics from recent audit log entries.
	 *
	 * @return array<string, mixed>
	 */
	public function get_usage_stats(): array {
		$logs        = $this->get_logs( 2000, 0 );
		$total       = count( $logs );
		$success     = 0;
		$denied      = 0;
		$errors      = 0;
		$rollbacks   = 0;
		$tool_counts = [];

		foreach ( $logs as $row ) {
			$status = (string) ( $row['status'] ?? '' );
			if ( 'success' === $status || 'dry_run' === $status ) {
				++$success;
			} elseif ( 'denied' === $status ) {
				++$denied;
			} elseif ( 'error' === $status ) {
				++$errors;
			}
			if ( ! empty( $row['rolled_back_at'] ) ) {
				++$rollbacks;
			}
			$tool = (string) ( $row['tool_name'] ?? '' );
			if ( '' !== $tool ) {
				$tool_counts[ $tool ] = ( $tool_counts[ $tool ] ?? 0 ) + 1;
			}
		}

		arsort( $tool_counts );
		$top_tools = [];
		foreach ( array_slice( $tool_counts, 0, 5, true ) as $name => $count ) {
			$top_tools[] = [ 'name' => $name, 'count' => $count ];
		}

		return [
			'total_calls'   => $total,
			'success_calls' => $success,
			'denied_calls'  => $denied,
			'error_calls'   => $errors,
			'rollbacks'     => $rollbacks,
			'top_tools'     => $top_tools,
		];
	}

	/**
	 * Prune heavy snapshot JSON payloads older than $days (or all) to conserve database space while retaining log history.
	 *
	 * @param int|null $days Days threshold. If 0 or null, prunes snapshots older than 30 days.
	 * @return int Number of rows where snapshots were pruned.
	 */
	public function prune_snapshots( ?int $days = 30 ): int {
		global $wpdb;

		$days   = max( 0, (int) ( $days ?? 30 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$table  = $wpdb->prefix . 'wp_mcp_audit_logs';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$affected = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET snapshot_json = NULL WHERE snapshot_json IS NOT NULL AND created_at < %s',
				$table,
				$cutoff
			)
		);

		return is_int( $affected ) ? $affected : 0;
	}

	/**
	 * Export audit log records as CSV string or structured array for JSON.
	 *
	 * @param string $format 'csv' or 'json'.
	 * @param int    $limit  Maximum records to export.
	 * @return array<int, array<string, mixed>>|string
	 */
	public function export_logs( string $format = 'csv', int $limit = 500 ) {
		$logs = $this->get_logs( $limit, 0 );

		if ( 'json' === $format ) {
			return $logs;
		}

		$fp = fopen( 'php://temp', 'r+' );
		if ( false === $fp ) {
			return '';
		}

		fputcsv( $fp, [ 'id', 'timestamp', 'user_id', 'tool_name', 'module', 'risk_tier', 'status', 'ip_address', 'result_summary' ], ',', '"', '\\' );

		foreach ( $logs as $row ) {
			fputcsv(
				$fp,
				[
					$row['id'] ?? '',
					$row['created_at'] ?? '',
					$row['user_id'] ?? '',
					$row['tool_name'] ?? '',
					$row['module'] ?? '',
					$row['risk_tier'] ?? '',
					$row['status'] ?? '',
					$row['ip_address'] ?? '',
					$row['result_summary'] ?? '',
				],
				',',
				'"',
				'\\'
			);
		}

		rewind( $fp );
		$csv = stream_get_contents( $fp );
		fclose( $fp );

		return is_string( $csv ) ? $csv : '';
	}
}
