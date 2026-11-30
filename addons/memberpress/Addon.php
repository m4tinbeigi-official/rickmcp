<?php
/**
 * RickMCP Add-on: MemberPress Membership Manager.
 *
 * @package WpMcp\Addons\Packages\MemberPress
 */

namespace WpMcp\Addons\Packages\MemberPress;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages MemberPress memberships and access rules.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'memberpress';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'MEPR_VERSION' ) || class_exists( 'MeprAccountCtrl' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_memberpress_list_memberships',
			[
				'module'      => 'addons',
				'title'       => 'MemberPress: List Memberships',
				'description' => 'List all MemberPress membership plans (memberpressproduct).',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_memberships' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_memberpress_list_rules',
			[
				'module'      => 'addons',
				'title'       => 'MemberPress: List Access Rules',
				'description' => 'List MemberPress content protection rules (memberpressrule).',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_rules' ],
			]
		);
	}

	public function tool_list_memberships(): array {
		$posts = get_posts(
			[
				'post_type'      => 'memberpressproduct',
				'post_status'    => 'any',
				'posts_per_page' => 100,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'     => $p->ID,
				'title'  => $p->post_title,
				'price'  => get_post_meta( $p->ID, '_mepr_product_price', true ),
				'period' => get_post_meta( $p->ID, '_mepr_product_period', true ),
			];
		}

		return [ 'total' => count( $items ), 'memberships' => $items ];
	}

	public function tool_list_rules(): array {
		$posts = get_posts(
			[
				'post_type'      => 'memberpressrule',
				'post_status'    => 'any',
				'posts_per_page' => 100,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'    => $p->ID,
				'title' => $p->post_title,
				'type'  => get_post_meta( $p->ID, '_mepr_rules_type', true ),
			];
		}

		return [ 'total' => count( $items ), 'rules' => $items ];
	}
}
