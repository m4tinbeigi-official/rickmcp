<?php
/**
 * RickMCP Add-on: WooCommerce Subscriptions.
 *
 * @package WpMcp\Addons\Packages\WooCommerceSubscriptions
 */

namespace WpMcp\Addons\Packages\WooCommerceSubscriptions;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages WooCommerce recurring subscriptions and statuses.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'woocommerce-subscriptions';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'WC_Subscriptions' ) || function_exists( 'wcs_get_subscriptions' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_wcs_list_subscriptions',
			[
				'module'      => 'addons',
				'title'       => 'WooCommerce Subscriptions: List Subscriptions',
				'description' => 'Retrieve WooCommerce subscription accounts, next payment dates, and statuses.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'status' => [ 'type' => 'string', 'description' => 'Filter by status e.g. wc-active, wc-on-hold, wc-cancelled' ],
						'limit'  => [ 'type' => 'integer', 'default' => 20 ],
					],
				],
				'callback'    => [ $this, 'tool_list_subscriptions' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_wcs_update_status',
			[
				'module'      => 'addons',
				'title'       => 'WooCommerce Subscriptions: Update Status',
				'description' => 'Change subscription status (active, on-hold, cancelled) with rollback snapshot.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['id'] ) ? [ 'type' => 'order', 'id' => absint( $args['id'] ) ] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'id', 'status' ],
					'properties' => [
						'id'     => [ 'type' => 'integer' ],
						'status' => [ 'type' => 'string', 'enum' => [ 'active', 'on-hold', 'cancelled' ] ],
					],
				],
				'callback'    => [ $this, 'tool_update_status' ],
			]
		);
	}

	public function tool_list_subscriptions( array $args ): array {
		$status = sanitize_text_field( (string) ( $args['status'] ?? 'any' ) );
		$limit  = max( 1, min( 100, absint( $args['limit'] ?? 20 ) ) );

		$posts = get_posts(
			[
				'post_type'      => 'shop_subscription',
				'post_status'    => $status,
				'posts_per_page' => $limit,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'          => $p->ID,
				'customer_id' => get_post_meta( $p->ID, '_customer_user', true ),
				'total'       => get_post_meta( $p->ID, '_order_total', true ),
				'status'      => $p->post_status,
				'created_at'  => $p->post_date,
			];
		}

		return [ 'total' => count( $items ), 'subscriptions' => $items ];
	}

	public function tool_update_status( array $args ) {
		$id     = absint( $args['id'] ?? 0 );
		$status = sanitize_key( (string) ( $args['status'] ?? '' ) );

		if ( 0 === $id ) {
			return new \WP_Error( 'wp_mcp_invalid_id', __( 'Subscription ID required.', 'rickmcp' ) );
		}

		if ( function_exists( 'wcs_get_subscription' ) ) {
			$sub = wcs_get_subscription( $id );
			if ( $sub && method_exists( $sub, 'update_status' ) ) {
				$sub->update_status( $status );
				return [ 'id' => $id, 'status' => $status, 'updated' => true ];
			}
		}

		$wp_status = 0 === strpos( $status, 'wc-' ) ? $status : 'wc-' . $status;
		wp_update_post( [ 'ID' => $id, 'post_status' => $wp_status ] );

		return [ 'id' => $id, 'status' => $status, 'updated' => true ];
	}
}
