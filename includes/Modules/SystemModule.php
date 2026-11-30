<?php
/**
 * System Settings (Allowlisted), WP-Cron, Site Health & Redacted Diagnostics Module.
 *
 * @package WpMcp\Modules
 */

namespace WpMcp\Modules;

use WpMcp\Mcp\Registry;
use WpMcp\Security\Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides opt-in administration of core settings, cron tasks, and redacted diagnostics.
 */
class SystemModule implements ModuleInterface {

	public function get_id(): string {
		return 'system';
	}

	public function is_available(): bool {
		return true;
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_get_settings',
			[
				'module'      => $this->get_id(),
				'title'       => 'Read Allowlisted WordPress Settings',
				'description' => 'Read safe, allowlisted core WordPress and WooCommerce configuration options.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'options' => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
					],
				],
				'callback'    => [ $this, 'tool_get_settings' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_update_setting',
			[
				'module'      => $this->get_id(),
				'title'       => 'Update Allowlisted WordPress Setting',
				'description' => 'Safely update an allowlisted WordPress option (e.g., blogname, blogdescription, posts_per_page) with automatic rollback snapshot.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'critical',
				'snapshot'    => static fn( array $args ): array => [
					'type' => 'option',
					'id'   => sanitize_key( (string) ( $args['option_name'] ?? '' ) ),
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'option_name', 'value' ],
					'properties' => [
						'option_name'        => [ 'type' => 'string' ],
						'value'              => [ 'type' => [ 'string', 'integer', 'boolean' ] ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_update_setting' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_manage_cron',
			[
				'module'      => $this->get_id(),
				'title'       => 'Inspect & Trigger WP-Cron Jobs',
				'description' => 'List scheduled WP-Cron events or manually run a specific hook.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'action' ],
					'properties' => [
						'action' => [ 'type' => 'string', 'enum' => [ 'list', 'run_hook' ] ],
						'hook'   => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_manage_cron' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_get_site_health',
			[
				'module'      => $this->get_id(),
				'title'       => 'Get WordPress Site Health & Environment',
				'description' => 'Inspect WordPress version, PHP environment, memory limit, SSL status, and debug configuration.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_get_site_health' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_read_debug_log',
			[
				'module'      => $this->get_id(),
				'title'       => 'Tail Redacted WordPress Debug Log',
				'description' => 'Read the last N lines of wp-content/debug.log with automatic redaction of tokens, passwords, and credentials.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'lines' => [ 'type' => 'integer', 'default' => 50, 'maximum' => 250 ],
					],
				],
				'callback'    => [ $this, 'tool_read_debug_log' ],
			]
		);

		$registry->register_resource(
			'wordpress://diagnostics/debug-log',
			[
				'module'      => $this->get_id(),
				'name'        => 'Redacted Debug Log Tail',
				'description' => 'Latest 50 lines from debug.log with sensitive values masked.',
				'mimeType'    => 'text/plain',
				'capability'  => 'manage_options',
				'callback'    => function (): string {
					$res = $this->tool_read_debug_log( [ 'lines' => 50 ] );
					return is_array( $res ) ? implode( "\n", $res['lines'] ?? [] ) : '';
				},
			]
		);

		$registry->register_prompt(
			'site_security_and_health_review',
			[
				'description' => 'Perform a security and operational health review of WordPress settings, cron jobs, plugins, and recent errors.',
				'arguments'   => [],
				'callback'    => static function (): array {
					return [
						[
							'role'    => 'user',
							'content' => [
								'type' => 'text',
								'text' => 'Run wp_mcp_get_site_health, wp_mcp_get_settings, wp_mcp_manage_cron (action="list"), and wp_mcp_read_debug_log, then produce an actionable security and performance checklist.',
							],
						],
					];
				},
			]
		);
	}

	/**
	 * Read allowlisted options.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_get_settings( array $args ): array {
		$requested = ! empty( $args['options'] ) && is_array( $args['options'] )
			? array_map( 'sanitize_key', $args['options'] )
			: Guard::ALLOWED_OPTIONS;

		$values = [];
		foreach ( $requested as $opt ) {
			if ( Guard::is_option_allowed( $opt ) ) {
				$values[ $opt ] = get_option( $opt, null );
			}
		}

		return [
			'allowed_options' => (array) apply_filters( 'wp_mcp_allowed_options', Guard::ALLOWED_OPTIONS ),
			'values'          => $values,
		];
	}

	/**
	 * Update an allowlisted core option with Dry-Run preview.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_setting( array $args, Guard $guard ) {
		$option_name = sanitize_key( (string) ( $args['option_name'] ?? '' ) );
		if ( ! Guard::is_option_allowed( $option_name ) ) {
			return new \WP_Error(
				'wp_mcp_option_forbidden',
				sprintf(
					/* translators: %s: option name */
					__( 'Option "%s" is not on the WP-MCP allowlist.', 'wp-mcp' ),
					$option_name
				)
			);
		}

		$current_val = get_option( $option_name, null );
		$new_val     = is_string( $args['value'] ) ? sanitize_text_field( $args['value'] ) : $args['value'];

		$gate = $guard->check_two_phase(
			'wp_mcp_update_setting',
			$args,
			[
				'option_name'   => $option_name,
				'current_value' => $current_val,
				'new_value'     => $new_val,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		update_option( $option_name, $new_val );

		return [
			'option_name' => $option_name,
			'value'       => get_option( $option_name ),
			'updated'     => true,
		];
	}

	/**
	 * List or trigger scheduled WP-Cron hooks.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_manage_cron( array $args ) {
		$action = sanitize_key( (string) ( $args['action'] ?? 'list' ) );

		if ( 'run_hook' === $action ) {
			$hook = sanitize_text_field( (string) ( $args['hook'] ?? '' ) );
			if ( '' === $hook || ! wp_next_scheduled( $hook ) ) {
				return new \WP_Error( 'wp_mcp_cron_not_found', __( 'Scheduled cron hook not found.', 'wp-mcp' ) );
			}
			do_action( $hook );
			return [ 'executed' => true, 'hook' => $hook ];
		}

		$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : [];
		$jobs  = [];

		if ( is_array( $crons ) ) {
			foreach ( $crons as $timestamp => $hooks ) {
				foreach ( (array) $hooks as $hook => $instances ) {
					$jobs[] = [
						'hook'      => $hook,
						'next_run'  => gmdate( 'c', (int) $timestamp ),
						'instances' => count( (array) $instances ),
					];
				}
			}
		}

		return [ 'cron_jobs' => array_slice( $jobs, 0, 50 ) ];
	}

	/**
	 * Gather environment & site health snapshot.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_get_site_health(): array {
		global $wp_version;

		return [
			'wordpress_version' => $wp_version ?? get_bloginfo( 'version' ),
			'php_version'       => PHP_VERSION,
			'is_ssl'            => is_ssl(),
			'home_url'          => home_url(),
			'site_url'          => site_url(),
			'permalink_struct'  => get_option( 'permalink_structure', '' ),
			'wp_debug'          => defined( 'WP_DEBUG' ) ? (bool) WP_DEBUG : false,
			'memory_limit'      => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : ini_get( 'memory_limit' ),
			'woocommerce_active'=> class_exists( 'WooCommerce' ),
		];
	}

	/**
	 * Read the tail of wp-content/debug.log with secret redaction.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_read_debug_log( array $args ): array {
		$max_lines = max( 1, min( 250, absint( $args['lines'] ?? 50 ) ) );
		$log_path  = defined( 'WP_CONTENT_DIR' ) ? trailingslashit( WP_CONTENT_DIR ) . 'debug.log' : '';

		if ( '' === $log_path || ! file_exists( $log_path ) || ! is_readable( $log_path ) ) {
			return [
				'exists' => false,
				'lines'  => [],
			];
		}

		$content = file( $log_path, FILE_IGNORE_NEW_LINES );
		if ( ! is_array( $content ) ) {
			return [ 'exists' => true, 'lines' => [] ];
		}

		$tail = array_slice( $content, -$max_lines );
		$safe = array_map( [ Guard::class, 'redact_secrets' ], $tail );

		return [
			'exists' => true,
			'count'  => count( $safe ),
			'lines'  => $safe,
		];
	}
}
