<?php
/**
 * RickMCP Add-on: Easy Digital Downloads (EDD).
 *
 * @package WpMcp\Addons\Packages\EasyDigitalDownloads
 */

namespace WpMcp\Addons\Packages\EasyDigitalDownloads;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages EDD downloads, payments, and discount codes.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'easy-digital-downloads';
	}

	public function is_target_plugin_active(): bool {
		return class_exists( 'Easy_Digital_Downloads' ) || function_exists( 'EDD' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_edd_list_downloads',
			[
				'module'      => 'addons',
				'title'       => 'EDD: List Downloads',
				'description' => 'List Easy Digital Downloads products with pricing and sales counts.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_downloads' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_edd_list_payments',
			[
				'module'      => 'addons',
				'title'       => 'EDD: List Orders & Payments',
				'description' => 'Retrieve recent EDD store payment orders and revenue details.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'limit' => [ 'type' => 'integer', 'default' => 20 ],
					],
				],
				'callback'    => [ $this, 'tool_list_payments' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_edd_list_discounts',
			[
				'module'      => 'addons',
				'title'       => 'EDD: List Discount Codes',
				'description' => 'List active EDD discount and promo codes.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_discounts' ],
			]
		);
	}

	public function tool_list_downloads(): array {
		$posts = get_posts(
			[
				'post_type'      => 'download',
				'post_status'    => 'any',
				'posts_per_page' => 50,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'     => $p->ID,
				'title'  => $p->post_title,
				'price'  => function_exists( 'edd_get_download_price' ) ? edd_get_download_price( $p->ID ) : get_post_meta( $p->ID, 'edd_price', true ),
				'sales'  => get_post_meta( $p->ID, '_edd_download_sales', true ),
				'status' => $p->post_status,
			];
		}

		return [ 'total' => count( $items ), 'downloads' => $items ];
	}

	public function tool_list_payments( array $args ): array {
		$limit = max( 1, min( 100, absint( $args['limit'] ?? 20 ) ) );
		$posts = get_posts(
			[
				'post_type'      => 'edd_payment',
				'post_status'    => 'any',
				'posts_per_page' => $limit,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'     => $p->ID,
				'total'  => function_exists( 'edd_get_payment_amount' ) ? edd_get_payment_amount( $p->ID ) : get_post_meta( $p->ID, '_edd_payment_total', true ),
				'status' => $p->post_status,
				'date'   => $p->post_date,
			];
		}

		return [ 'total' => count( $items ), 'payments' => $items ];
	}

	public function tool_list_discounts(): array {
		$posts = get_posts(
			[
				'post_type'      => 'edd_discount',
				'post_status'    => 'any',
				'posts_per_page' => 50,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'     => $p->ID,
				'code'   => $p->post_title,
				'amount' => get_post_meta( $p->ID, '_edd_discount_amount', true ),
				'type'   => get_post_meta( $p->ID, '_edd_discount_type', true ),
			];
		}

		return [ 'total' => count( $items ), 'discounts' => $items ];
	}
}
