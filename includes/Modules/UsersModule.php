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

		$registry->register_tool(
			'wp_mcp_create_user',
			[
				'module'      => $this->get_id(),
				'title'       => 'Create WordPress User',
				'description' => 'Create a new WordPress user with a specified role (administrator creation blocked by default).',
				'capability'  => 'create_users',
				'risk_tier'   => 'high',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'username', 'email' ],
					'properties' => [
						'username'     => [ 'type' => 'string' ],
						'email'        => [ 'type' => 'string' ],
						'password'     => [ 'type' => 'string', 'description' => 'Optional; auto-generated if omitted' ],
						'role'         => [ 'type' => 'string', 'default' => 'subscriber' ],
						'display_name' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_create_user' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_update_user',
			[
				'module'      => $this->get_id(),
				'title'       => 'Update WordPress User Profile',
				'description' => 'Update a user display name, email, website URL, or description.',
				'capability'  => 'edit_users',
				'risk_tier'   => 'standard',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'user_id' ],
					'properties' => [
						'user_id'      => [ 'type' => 'integer' ],
						'display_name' => [ 'type' => 'string' ],
						'email'        => [ 'type' => 'string' ],
						'description'  => [ 'type' => 'string' ],
						'user_url'     => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_update_user' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_delete_user',
			[
				'module'      => $this->get_id(),
				'title'       => 'Delete WordPress User (Dry-Run Guarded)',
				'description' => 'Delete a WordPress user with optional content reassignment. Self-deletion and administrator deletion are blocked by policy.',
				'capability'  => 'delete_users',
				'risk_tier'   => 'critical',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => true ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'user_id' ],
					'properties' => [
						'user_id'            => [ 'type' => 'integer' ],
						'reassign'           => [ 'type' => 'integer', 'description' => 'Optional user ID to reassign posts to' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_delete_user' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_destroy_user_sessions',
			[
				'module'      => $this->get_id(),
				'title'       => 'Destroy User Login Sessions',
				'description' => 'Force log out a user from all active WordPress sessions.',
				'capability'  => 'edit_users',
				'risk_tier'   => 'high',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'user_id' ],
					'properties' => [
						'user_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_destroy_user_sessions' ],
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

	/**
	 * Create a new WordPress user safely.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_create_user( array $args ) {
		$username = sanitize_user( (string) ( $args['username'] ?? '' ), true );
		$email    = sanitize_email( (string) ( $args['email'] ?? '' ) );
		$role     = sanitize_key( (string) ( $args['role'] ?? 'subscriber' ) );

		if ( '' === $username || ! is_email( $email ) ) {
			return new \WP_Error( 'wp_mcp_invalid_user_input', __( 'Valid username and email are required.', 'rickmcp' ) );
		}

		if ( 'administrator' === $role && ! apply_filters( 'wp_mcp_allow_admin_role_promotion', false, 0 ) ) {
			return new \WP_Error( 'wp_mcp_escalation_blocked', __( 'Creating Administrator users via AI is blocked by security policy.', 'rickmcp' ) );
		}

		$password = ! empty( $args['password'] ) ? (string) $args['password'] : wp_generate_password( 20, true, true );
		$userdata = [
			'user_login'   => $username,
			'user_email'   => $email,
			'user_pass'    => $password,
			'role'         => $role,
			'display_name' => sanitize_text_field( (string) ( $args['display_name'] ?? $username ) ),
		];

		$user_id = wp_insert_user( $userdata );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		return [
			'id'       => (int) $user_id,
			'username' => $username,
			'email'    => $email,
			'role'     => $role,
			'created'  => true,
		];
	}

	/**
	 * Update an existing user's profile fields.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_user( array $args ) {
		$user_id = absint( $args['user_id'] ?? 0 );
		$user    = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return new \WP_Error( 'wp_mcp_user_not_found', __( 'Target user not found.', 'rickmcp' ) );
		}

		$update = [ 'ID' => $user_id ];
		if ( isset( $args['display_name'] ) ) {
			$update['display_name'] = sanitize_text_field( (string) $args['display_name'] );
		}
		if ( isset( $args['email'] ) ) {
			$email = sanitize_email( (string) $args['email'] );
			if ( ! is_email( $email ) ) {
				return new \WP_Error( 'wp_mcp_invalid_email', __( 'Invalid email address.', 'rickmcp' ) );
			}
			$update['user_email'] = $email;
		}
		if ( isset( $args['description'] ) ) {
			$update['description'] = sanitize_textarea_field( (string) $args['description'] );
		}
		if ( isset( $args['user_url'] ) ) {
			$update['user_url'] = esc_url_raw( (string) $args['user_url'] );
		}

		$res = wp_update_user( $update );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return [
			'user_id' => $user_id,
			'updated' => true,
		];
	}

	/**
	 * Delete a WordPress user with dry-run confirmation and escalation protection.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_delete_user( array $args, Guard $guard ) {
		$user_id  = absint( $args['user_id'] ?? 0 );
		$reassign = isset( $args['reassign'] ) ? absint( $args['reassign'] ) : null;

		if ( $user_id === get_current_user_id() ) {
			return new \WP_Error( 'wp_mcp_self_delete_blocked', __( 'Cannot delete your own user account via MCP.', 'rickmcp' ) );
		}

		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return new \WP_Error( 'wp_mcp_user_not_found', __( 'Target user not found.', 'rickmcp' ) );
		}

		if ( in_array( 'administrator', $user->roles, true ) && ! apply_filters( 'wp_mcp_allow_admin_role_promotion', false, $user_id ) ) {
			return new \WP_Error( 'wp_mcp_admin_delete_blocked', __( 'Deleting Administrator users via AI is blocked by security policy.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_delete_user',
			$args,
			[
				'user_id'  => $user_id,
				'username' => $user->user_login,
				'reassign' => $reassign,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		if ( ! function_exists( 'wp_delete_user' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/user.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		$deleted = function_exists( 'wp_delete_user' ) ? wp_delete_user( $user_id, $reassign ) : false;
		if ( ! $deleted ) {
			return new \WP_Error( 'wp_mcp_delete_failed', __( 'Could not delete user.', 'rickmcp' ) );
		}

		return [
			'user_id' => $user_id,
			'deleted' => true,
		];
	}

	/**
	 * Destroy all active sessions for a user.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_destroy_user_sessions( array $args ) {
		$user_id = absint( $args['user_id'] ?? 0 );
		$user    = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return new \WP_Error( 'wp_mcp_user_not_found', __( 'Target user not found.', 'rickmcp' ) );
		}

		if ( class_exists( '\\WP_Session_Tokens' ) ) {
			\WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		}

		return [
			'user_id'           => $user_id,
			'sessions_cleared'  => true,
		];
	}
}
