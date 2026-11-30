<?php
/**
 * RickMCP Add-on: UpdraftPlus Backup.
 *
 * @package WpMcp\Addons\Packages\UpdraftPlus
 */

namespace WpMcp\Addons\Packages\UpdraftPlus;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects backups and triggers on-demand backups before critical AI mutations.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'updraftplus';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'UpdraftPlus' ) || defined( 'UPDRAFTPLUS_DIR' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_updraft_list_backups',
			[
				'module'      => 'addons',
				'title'       => 'UpdraftPlus: List Existing Backups',
				'description' => 'Retrieve list of completed database and file backups created by UpdraftPlus.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_backups' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_updraft_trigger_backup',
			[
				'module'      => 'addons',
				'title'       => 'UpdraftPlus: Trigger Instant Backup',
				'description' => 'Trigger an on-demand database or full site backup via UpdraftPlus before major modifications.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'only_db' => [ 'type' => 'boolean', 'default' => true, 'description' => 'Whether to only backup database (faster) or entire files' ],
					],
				],
				'callback'    => [ $this, 'tool_trigger_backup' ],
			]
		);
	}

	public function tool_list_backups(): array {
		$history = (array) get_option( 'updraft_backup_history', [] );
		$list    = [];

		foreach ( $history as $timestamp => $data ) {
			$list[] = [
				'timestamp' => $timestamp,
				'date'      => gmdate( 'Y-m-d H:i:s', (int) $timestamp ),
				'entities'  => is_array( $data ) ? array_keys( $data ) : [],
			];
		}

		return [
			'total'   => count( $list ),
			'backups' => $list,
		];
	}

	public function tool_trigger_backup( array $args ): array {
		$only_db = ! empty( $args['only_db'] );

		if ( class_exists( '\UpdraftPlus' ) && isset( $GLOBALS['updraftplus'] ) ) {
			$updraft = $GLOBALS['updraftplus'];
			if ( method_exists( $updraft, 'boot_backup' ) ) {
				$updraft->boot_backup( $only_db ? 'db' : 'files,db' );
				return [
					'triggered' => true,
					'mode'      => $only_db ? 'db_only' : 'full',
					'message'   => 'UpdraftPlus backup scheduled successfully.',
				];
			}
		}

		// Fallback trigger via WP-Cron action
		do_action( 'updraft_backup' );

		return [
			'triggered' => true,
			'mode'      => $only_db ? 'db_only' : 'full',
			'message'   => 'UpdraftPlus backup action triggered.',
		];
	}
}
