<?php
/**
 * Users & Role Management Module (Opt-In High-Privilege Module).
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
 * Provides guarded user inspection, profile updates, and role changes.
 */
class UsersModule implements ModuleInterface {

	public function get_id(): string {
		return 'users';
	}

	public function is_available(): bool {
		return true;
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_list_users',
			[
				'module'      => $this->get_id(),
				'title'       => 'List WordPress Users',
				'description' => 'Search and list WordPress users and their assigned roles.',
				'capability'  => 'list_users',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'role'   => [ 'type' => 'string' ],
						'search' => [ 'type' => 'string' ],
						'limit'  => [ 'type' => 'integer', 'default' => 25, 'maximum' => 100 ],
					],
				],
				'callback'    => [ $this, 'tool_list_users' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_update_user_role',
			[
				'module'      => $this->get_id(),
				'title'       => 'Change User Role (Dry-Run & Escalation Guarded)',
				'description' => 'Update a user role; administrator promotion is blocked unless explicitly filtered, and dry_run confirmation is required.',
				'capability'  => 'promote_users',
				'risk_tier'   => 'critical',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'user_id', 'role' ],
					'properties' => [
						'user_id'            => [ 'type' => 'integer' ],
						'role'               => [ 'type' => 'string' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_update_user_role' ],
			]
		);
	}

	/**
	 * List WordPress users safely (never returns password hashes or activation keys).
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_users( array $args ): array {
		$query = [
			'number' => max( 1, min( 100, absint( $args['limit'] ?? 25 ) ) ),
		];

		if ( ! empty( $args['role'] ) ) {
			$query['role'] = sanitize_key( (string) $args['role'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$query['search'] = '*' . sanitize_text_field( (string) $args['search'] ) . '*';
		}

		$users = get_users( $query );
		$out   = [];

		foreach ( $users as $user ) {
			if ( ! $user instanceof \WP_User ) {
				continue;
			}
			$out[] = [
				'id'           => (int) $user->ID,
				'username'     => $user->user_login,
				'display_name' => $user->display_name,
				'email'        => $user->user_email,
				'roles'        => array_values( $user->roles ),
			];
		}

		return [ 'users' => $out ];
	}

	/**
	 * Update user role with strict escalation guard and dry_run confirmation.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_user_role( array $args, Guard $guard ) {
		$user_id  = absint( $args['user_id'] ?? 0 );
		$new_role = sanitize_key( (string) ( $args['role'] ?? '' ) );

		if ( $user_id === get_current_user_id() ) {
			return new \WP_Error( 'wp_mcp_self_role_blocked', __( 'Cannot modify your own user role via MCP.', 'rickmcp' ) );
		}

		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return new \WP_Error( 'wp_mcp_user_not_found', __( 'Target user not found.', 'rickmcp' ) );
		}

		if ( 'administrator' === $new_role && ! apply_filters( 'wp_mcp_allow_admin_role_promotion', false, $user_id ) ) {
			return new \WP_Error( 'wp_mcp_escalation_blocked', __( 'Promoting users to Administrator via AI is blocked by security policy.', 'rickmcp' ) );
		}

		$roles = function_exists( 'wp_roles' ) ? wp_roles()->get_names() : [ 'subscriber' => 'Subscriber', 'editor' => 'Editor', 'shop_manager' => 'Shop manager' ];
		if ( ! isset( $roles[ $new_role ] ) ) {
			return new \WP_Error( 'wp_mcp_invalid_role', __( 'Target WordPress role does not exist.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_update_user_role',
			$args,
			[
				'user_id'       => $user_id,
				'username'      => $user->user_login,
				'current_roles' => array_values( $user->roles ),
				'new_role'      => $new_role,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		$user->set_role( $new_role );

		return [
			'user_id'  => $user_id,
			'new_role' => $new_role,
			'updated'  => true,
		];
	}
}
