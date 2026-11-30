<?php
/**
 * Complete WooCommerce Store Automation Module.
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
 * Exposes WooCommerce catalog, bulk pricing, inventory, orders, refunds, coupons, and analytics.
 */
class WooCommerceModule implements ModuleInterface {

	public function get_id(): string {
		return 'woocommerce';
	}

	public function is_available(): bool {
		return class_exists( 'WooCommerce' ) || function_exists( 'WC' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_woo_list_products',
			[
				'module'      => $this->get_id(),
				'title'       => 'List WooCommerce Products',
				'description' => 'Search and filter WooCommerce products by keyword, category, status, or stock status.',
				'capability'  => 'edit_products',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'search'       => [ 'type' => 'string' ],
						'category'     => [ 'type' => 'string' ],
						'stock_status' => [ 'type' => 'string', 'enum' => [ 'instock', 'outofstock', 'onbackorder' ] ],
						'status'       => [ 'type' => 'string', 'default' => 'any' ],
						'limit'        => [ 'type' => 'integer', 'default' => 25, 'maximum' => 100 ],
						'page'         => [ 'type' => 'integer', 'default' => 1 ],
					],
				],
				'callback'    => [ $this, 'tool_list_products' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_get_product',
			[
				'module'      => $this->get_id(),
				'title'       => 'Get WooCommerce Product Details',
				'description' => 'Retrieve full details, stock, pricing, attributes, and variations for a WooCommerce product.',
				'capability'  => 'edit_products',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'product_id' ],
					'properties' => [
						'product_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_product' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_create_product',
			[
				'module'      => $this->get_id(),
				'title'       => 'Create WooCommerce Product',
				'description' => 'Create a simple or variable WooCommerce product with pricing, SKU, stock, categories, and variations.',
				'capability'  => 'edit_products',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'name' ],
					'properties' => [
						'name'              => [ 'type' => 'string' ],
						'type'              => [ 'type' => 'string', 'enum' => [ 'simple', 'variable' ], 'default' => 'simple' ],
						'status'            => [ 'type' => 'string', 'default' => 'draft' ],
						'regular_price'     => [ 'type' => 'string' ],
						'sale_price'        => [ 'type' => 'string' ],
						'sku'               => [ 'type' => 'string' ],
						'description'       => [ 'type' => 'string' ],
						'short_description' => [ 'type' => 'string' ],
						'manage_stock'      => [ 'type' => 'boolean', 'default' => false ],
						'stock_quantity'    => [ 'type' => 'integer' ],
						'category_ids'      => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
						'image_id'          => [ 'type' => 'integer' ],
						'attributes'        => [ 'type' => 'array' ],
						'variations'        => [ 'type' => 'array' ],
					],
				],
				'callback'    => [ $this, 'tool_create_product' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_update_product',
			[
				'module'      => $this->get_id(),
				'title'       => 'Update WooCommerce Product',
				'description' => 'Update product price, sale price, SKU, stock quantity, status, or descriptions with snapshot rollback.',
				'capability'  => 'edit_products',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [
					'type' => 'product',
					'id'   => absint( $args['product_id'] ?? 0 ),
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'product_id' ],
					'properties' => [
						'product_id'        => [ 'type' => 'integer' ],
						'name'              => [ 'type' => 'string' ],
						'status'            => [ 'type' => 'string' ],
						'regular_price'     => [ 'type' => 'string' ],
						'sale_price'        => [ 'type' => 'string' ],
						'sku'               => [ 'type' => 'string' ],
						'description'       => [ 'type' => 'string' ],
						'short_description' => [ 'type' => 'string' ],
						'manage_stock'      => [ 'type' => 'boolean' ],
						'stock_quantity'    => [ 'type' => 'integer' ],
						'stock_status'      => [ 'type' => 'string', 'enum' => [ 'instock', 'outofstock', 'onbackorder' ] ],
					],
				],
				'callback'    => [ $this, 'tool_update_product' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_bulk_update_prices',
			[
				'module'      => $this->get_id(),
				'title'       => 'Bulk Update Product Prices (Dry-Run Guarded)',
				'description' => 'Adjust regular prices by percentage or fixed amount across product IDs or category; enforces dry_run preview before execution.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'bulk',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'adjustment_type', 'adjustment_value' ],
					'properties' => [
						'product_ids'        => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
						'category'           => [ 'type' => 'string' ],
						'adjustment_type'    => [ 'type' => 'string', 'enum' => [ 'percent', 'fixed' ] ],
						'adjustment_value'   => [ 'type' => 'number' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_bulk_update_prices' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_list_orders',
			[
				'module'      => $this->get_id(),
				'title'       => 'List WooCommerce Orders',
				'description' => 'List recent WooCommerce orders filtered by status, customer ID, or limit.',
				'capability'  => 'edit_shop_orders',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'status'      => [ 'type' => 'string' ],
						'customer_id' => [ 'type' => 'integer' ],
						'limit'       => [ 'type' => 'integer', 'default' => 20, 'maximum' => 100 ],
					],
				],
				'callback'    => [ $this, 'tool_list_orders' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_update_order',
			[
				'module'      => $this->get_id(),
				'title'       => 'Update WooCommerce Order Status & Note',
				'description' => 'Update order status (processing, completed, cancelled, on-hold) and optionally add a customer or private note.',
				'capability'  => 'edit_shop_orders',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'order_id' ],
					'properties' => [
						'order_id'         => [ 'type' => 'integer' ],
						'status'           => [ 'type' => 'string' ],
						'note'             => [ 'type' => 'string' ],
						'is_customer_note' => [ 'type' => 'boolean', 'default' => false ],
					],
				],
				'callback'    => [ $this, 'tool_update_order' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_refund_order',
			[
				'module'      => $this->get_id(),
				'title'       => 'Issue WooCommerce Order Refund (Dry-Run Guarded)',
				'description' => 'Create an order refund with optional item restocking; enforces dry_run preview and confirmation token.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'critical',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'order_id', 'amount' ],
					'properties' => [
						'order_id'           => [ 'type' => 'integer' ],
						'amount'             => [ 'type' => 'number' ],
						'reason'             => [ 'type' => 'string' ],
						'restock_items'      => [ 'type' => 'boolean', 'default' => true ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_refund_order' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_create_coupon',
			[
				'module'      => $this->get_id(),
				'title'       => 'Create WooCommerce Coupon',
				'description' => 'Create a percentage or fixed discount coupon with optional minimum spend, usage limit, and expiry.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'code', 'amount' ],
					'properties' => [
						'code'          => [ 'type' => 'string' ],
						'discount_type' => [ 'type' => 'string', 'enum' => [ 'percent', 'fixed_cart', 'fixed_product' ], 'default' => 'percent' ],
						'amount'        => [ 'type' => 'string' ],
						'minimum_spend' => [ 'type' => 'string' ],
						'usage_limit'   => [ 'type' => 'integer' ],
						'expiry_date'   => [ 'type' => 'string', 'description' => 'YYYY-MM-DD' ],
						'free_shipping' => [ 'type' => 'boolean', 'default' => false ],
					],
				],
				'callback'    => [ $this, 'tool_create_coupon' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_store_analytics',
			[
				'module'      => $this->get_id(),
				'title'       => 'Get Store Sales & Inventory Analytics',
				'description' => 'Summarize recent store revenue, order count by status, and low-stock/out-of-stock products.',
				'capability'  => 'view_woocommerce_reports',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'days' => [ 'type' => 'integer', 'default' => 30, 'minimum' => 1, 'maximum' => 365 ],
					],
				],
				'callback'    => [ $this, 'tool_store_analytics' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_list_customers',
			[
				'module'      => $this->get_id(),
				'title'       => 'List WooCommerce Customers & LTV',
				'description' => 'Search store customers and summarize order count and lifetime total spent.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'search' => [ 'type' => 'string' ],
						'limit'  => [ 'type' => 'integer', 'default' => 25, 'maximum' => 100 ],
					],
				],
				'callback'    => [ $this, 'tool_list_customers' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_shipping_and_gateways',
			[
				'module'      => $this->get_id(),
				'title'       => 'Inspect WooCommerce Shipping Zones & Payment Gateways',
				'description' => 'Inspect configured shipping zones, shipping methods, and enabled payment gateways.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_shipping_and_gateways' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_bulk_update_stock',
			[
				'module'      => $this->get_id(),
				'title'       => 'Bulk Update Product/Variation Stock (Dry-Run Guarded)',
				'description' => 'Update stock_quantity across multiple product or variation IDs with mandatory dry_run preview.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'bulk',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'updates' ],
					'properties' => [
						'updates'            => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'required'   => [ 'product_id', 'stock_quantity' ],
								'properties' => [
									'product_id'     => [ 'type' => 'integer' ],
									'stock_quantity' => [ 'type' => 'integer' ],
								],
							],
						],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_bulk_update_stock' ],
			]
		);

		$registry->register_resource(
			'woocommerce://store/schema',
			[
				'module'      => $this->get_id(),
				'name'        => 'WooCommerce Store Schema',
				'description' => 'Currency, product categories, and store configuration overview.',
				'capability'  => 'manage_woocommerce',
				'callback'    => static function (): array {
					return [
						'currency'          => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
						'manage_stock'      => get_option( 'woocommerce_manage_stock', 'yes' ),
						'low_stock_amount'  => (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ),
						'prices_include_tax'=> get_option( 'woocommerce_prices_include_tax', 'no' ),
					];
				},
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_manage_reviews',
			[
				'module'      => $this->get_id(),
				'title'       => 'Manage WooCommerce Product Reviews',
				'description' => 'List, approve, spam, trash, or reply to WooCommerce customer reviews.',
				'capability'  => 'moderate_comments',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'action' ],
					'properties' => [
						'action'     => [ 'type' => 'string', 'enum' => [ 'list', 'approve', 'hold', 'spam', 'trash', 'reply' ] ],
						'product_id' => [ 'type' => 'integer', 'description' => 'Filter by product ID.' ],
						'comment_id' => [ 'type' => 'integer', 'description' => 'Review ID to moderate or reply to.' ],
						'reply_text' => [ 'type' => 'string', 'description' => 'Content when replying to a review.' ],
						'limit'      => [ 'type' => 'integer', 'default' => 10 ],
					],
				],
				'callback'    => [ $this, 'tool_manage_reviews' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_woo_manage_variations',
			[
				'module'      => $this->get_id(),
				'title'       => 'Manage Variable Product Variations',
				'description' => 'List, create, update, or delete variations for a variable WooCommerce product.',
				'capability'  => 'manage_woocommerce',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'product_id', 'action' ],
					'properties' => [
						'product_id'     => [ 'type' => 'integer' ],
						'action'         => [ 'type' => 'string', 'enum' => [ 'list', 'create', 'update', 'delete' ] ],
						'variation_id'   => [ 'type' => 'integer' ],
						'regular_price'  => [ 'type' => 'string' ],
						'sale_price'     => [ 'type' => 'string' ],
						'stock_quantity' => [ 'type' => 'integer' ],
						'stock_status'   => [ 'type' => 'string', 'enum' => [ 'instock', 'outofstock', 'onbackorder' ] ],
						'sku'            => [ 'type' => 'string' ],
						'attributes'     => [ 'type' => 'object', 'description' => 'Variation attributes key/values' ],
					],
				],
				'callback'    => [ $this, 'tool_manage_variations' ],
			]
		);

		$registry->register_resource_template(
			'woocommerce://orders/{id}',
			[
				'module'      => $this->get_id(),
				'name'        => 'WooCommerce Order by ID',
				'description' => 'Read full order details, line items, and status for a specific WooCommerce order.',
				'mimeType'    => 'application/json',
				'capability'  => 'manage_woocommerce',
				'callback'    => function ( array $params ) {
					$order_id = absint( $params['id'] ?? 0 );
					$order    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
					if ( ! $order ) {
						return [ 'error' => 'Order not found' ];
					}
					return [
						'id'             => $order->get_id(),
						'status'         => $order->get_status(),
						'total'          => $order->get_total(),
						'currency'       => $order->get_currency(),
						'billing'        => method_exists( $order, 'get_address' ) ? $order->get_address( 'billing' ) : [],
						'shipping'       => method_exists( $order, 'get_address' ) ? $order->get_address( 'shipping' ) : [],
						'payment_method' => method_exists( $order, 'get_payment_method_title' ) ? $order->get_payment_method_title() : '',
					];
				},
			]
		);

		$registry->register_resource_template(
			'woocommerce://products/{id}',
			[
				'module'      => $this->get_id(),
				'name'        => 'WooCommerce Product by ID',
				'description' => 'Read full product details and variations for a specific WooCommerce product.',
				'mimeType'    => 'application/json',
				'capability'  => 'manage_woocommerce',
				'callback'    => function ( array $params ) {
					$product_id = absint( $params['id'] ?? 0 );
					return $this->tool_get_product( [ 'product_id' => $product_id ] );
				},
			]
		);

		$registry->register_prompt(
			'woo_store_daily_briefing',
			[
				'description' => 'Generate an executive daily briefing covering revenue, pending orders, and low-stock products.',
				'arguments'   => [],
				'callback'    => static function (): array {
					return [
						[
							'role'    => 'user',
							'content' => [
								'type' => 'text',
								'text' => 'Call wp_mcp_woo_store_analytics (days=7), wp_mcp_woo_list_orders (status="processing"), and wp_mcp_woo_list_products (stock_status="outofstock") to build a concise store owner briefing.',
							],
						],
					];
				},
			]
		);
	}

	/**
	 * List WooCommerce products.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_products( array $args ): array {
		$query = [
			'limit' => max( 1, min( 100, absint( $args['limit'] ?? 25 ) ) ),
			'page'  => max( 1, absint( $args['page'] ?? 1 ) ),
		];

		if ( ! empty( $args['search'] ) ) {
			$query['s'] = sanitize_text_field( (string) $args['search'] );
		}
		if ( ! empty( $args['category'] ) ) {
			$query['category'] = [ sanitize_title( (string) $args['category'] ) ];
		}
		if ( ! empty( $args['stock_status'] ) ) {
			$query['stock_status'] = sanitize_key( (string) $args['stock_status'] );
		}
		if ( ! empty( $args['status'] ) && 'any' !== $args['status'] ) {
			$query['status'] = sanitize_key( (string) $args['status'] );
		}

		$products = wc_get_products( $query );
		$items    = [];

		foreach ( $products as $product ) {
			$items[] = $this->format_product_summary( $product );
		}

		return [ 'items' => $items, 'count' => count( $items ) ];
	}

	/**
	 * Get detailed product information including variations.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_product( array $args ) {
		$product = wc_get_product( absint( $args['product_id'] ?? 0 ) );
		if ( ! $product ) {
			return new \WP_Error( 'wp_mcp_product_not_found', __( 'WooCommerce product not found.', 'rickmcp' ) );
		}

		$data                = $this->format_product_summary( $product );
		$data['description'] = $product->get_description();
		$data['short_desc']  = $product->get_short_description();
		$data['variations']  = [];

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $var_id ) {
				$var = wc_get_product( $var_id );
				if ( $var ) {
					$data['variations'][] = [
						'id'            => $var->get_id(),
						'sku'           => $var->get_sku(),
						'price'         => $var->get_price(),
						'regular_price' => $var->get_regular_price(),
						'stock_qty'     => $var->get_stock_quantity(),
						'attributes'    => $var->get_attributes(),
					];
				}
			}
		}

		return $data;
	}

	/**
	 * Create a simple or variable WooCommerce product.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_create_product( array $args ) {
		$type    = sanitize_key( (string) ( $args['type'] ?? 'simple' ) );
		$product = ( 'variable' === $type && class_exists( 'WC_Product_Variable' ) )
			? new \WC_Product_Variable()
			: new \WC_Product_Simple();

		$product->set_name( sanitize_text_field( (string) $args['name'] ) );
		$status = sanitize_key( (string) ( $args['status'] ?? 'draft' ) );

		$settings        = \WpMcp\Plugin::get_settings();
		$policy_enforced = false;
		if ( ! empty( $settings['enforce_draft_only'] ) && 'draft' !== $status && 'pending' !== $status ) {
			$status          = 'draft';
			$policy_enforced = true;
		}
		$product->set_status( $status );

		if ( isset( $args['regular_price'] ) ) {
			$product->set_regular_price( wc_clean( (string) $args['regular_price'] ) );
		}
		if ( isset( $args['sale_price'] ) ) {
			$product->set_sale_price( wc_clean( (string) $args['sale_price'] ) );
		}
		if ( isset( $args['sku'] ) ) {
			$product->set_sku( sanitize_text_field( (string) $args['sku'] ) );
		}
		if ( isset( $args['description'] ) ) {
			$product->set_description( wp_kses_post( (string) $args['description'] ) );
		}
		if ( isset( $args['short_description'] ) ) {
			$product->set_short_description( wp_kses_post( (string) $args['short_description'] ) );
		}
		if ( isset( $args['manage_stock'] ) ) {
			$product->set_manage_stock( (bool) $args['manage_stock'] );
		}
		if ( isset( $args['stock_quantity'] ) ) {
			$product->set_stock_quantity( (int) $args['stock_quantity'] );
		}
		if ( ! empty( $args['category_ids'] ) && is_array( $args['category_ids'] ) ) {
			$product->set_category_ids( array_map( 'absint', $args['category_ids'] ) );
		}
		if ( ! empty( $args['image_id'] ) ) {
			$product->set_image_id( absint( $args['image_id'] ) );
		}

		// Attach custom attributes for variable products when supplied.
		if ( ! empty( $args['attributes'] ) && is_array( $args['attributes'] ) && class_exists( 'WC_Product_Attribute' ) ) {
			$wc_attrs = [];
			foreach ( $args['attributes'] as $attr_def ) {
				if ( ! is_array( $attr_def ) || empty( $attr_def['name'] ) ) {
					continue;
				}
				$attr = new \WC_Product_Attribute();
				$attr->set_name( sanitize_text_field( (string) $attr_def['name'] ) );
				$attr->set_options( array_map( 'sanitize_text_field', (array) ( $attr_def['options'] ?? [] ) ) );
				$attr->set_visible( true );
				$attr->set_variation( ! empty( $attr_def['variation'] ) );
				$wc_attrs[] = $attr;
			}
			$product->set_attributes( $wc_attrs );
		}

		$product_id = $product->save();
		if ( $product_id <= 0 ) {
			return new \WP_Error( 'wp_mcp_product_save_failed', __( 'Could not save product.', 'rickmcp' ) );
		}

		$created_variations = [];
		if ( 'variable' === $type && ! empty( $args['variations'] ) && is_array( $args['variations'] ) && class_exists( 'WC_Product_Variation' ) ) {
			foreach ( $args['variations'] as $var_def ) {
				if ( ! is_array( $var_def ) ) {
					continue;
				}
				$variation = new \WC_Product_Variation();
				$variation->set_parent_id( $product_id );
				if ( isset( $var_def['regular_price'] ) ) {
					$variation->set_regular_price( wc_clean( (string) $var_def['regular_price'] ) );
				}
				if ( isset( $var_def['sku'] ) ) {
					$variation->set_sku( sanitize_text_field( (string) $var_def['sku'] ) );
				}
				if ( isset( $var_def['stock_quantity'] ) ) {
					$variation->set_manage_stock( true );
					$variation->set_stock_quantity( (int) $var_def['stock_quantity'] );
				}
				if ( is_array( $var_def['attributes'] ?? null ) ) {
					$variation->set_attributes( array_map( 'sanitize_text_field', $var_def['attributes'] ) );
				}
				$created_variations[] = $variation->save();
			}
		}

		$out = [
			'id'         => (int) $product_id,
			'type'       => $type,
			'status'     => $product->get_status(),
			'variations' => $created_variations,
		];
		if ( $policy_enforced ) {
			$out['draft_policy_enforced'] = true;
			$out['notice']                = __( 'Status was forced to draft by RickMCP security policy.', 'rickmcp' );
		}
		return $out;
	}

	/**
	 * Update an existing WooCommerce product.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_product( array $args ) {
		$product = wc_get_product( absint( $args['product_id'] ?? 0 ) );
		if ( ! $product ) {
			return new \WP_Error( 'wp_mcp_product_not_found', __( 'WooCommerce product not found.', 'rickmcp' ) );
		}

		if ( isset( $args['name'] ) ) {
			$product->set_name( sanitize_text_field( (string) $args['name'] ) );
		}
		if ( isset( $args['status'] ) ) {
			$product->set_status( sanitize_key( (string) $args['status'] ) );
		}
		if ( isset( $args['regular_price'] ) ) {
			$product->set_regular_price( wc_clean( (string) $args['regular_price'] ) );
		}
		if ( isset( $args['sale_price'] ) ) {
			$product->set_sale_price( wc_clean( (string) $args['sale_price'] ) );
		}
		if ( isset( $args['sku'] ) ) {
			$product->set_sku( sanitize_text_field( (string) $args['sku'] ) );
		}
		if ( isset( $args['description'] ) ) {
			$product->set_description( wp_kses_post( (string) $args['description'] ) );
		}
		if ( isset( $args['short_description'] ) ) {
			$product->set_short_description( wp_kses_post( (string) $args['short_description'] ) );
		}
		if ( isset( $args['manage_stock'] ) ) {
			$product->set_manage_stock( (bool) $args['manage_stock'] );
		}
		if ( isset( $args['stock_quantity'] ) ) {
			$product->set_stock_quantity( (int) $args['stock_quantity'] );
		}
		if ( isset( $args['stock_status'] ) ) {
			$product->set_stock_status( sanitize_key( (string) $args['stock_status'] ) );
		}

		$product->save();

		return $this->format_product_summary( $product );
	}

	/**
	 * Bulk price update guarded by mandatory Dry-Run preview and confirmation token.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_bulk_update_prices( array $args, Guard $guard ) {
		$adj_type  = sanitize_key( (string) ( $args['adjustment_type'] ?? 'percent' ) );
		$adj_value = (float) ( $args['adjustment_value'] ?? 0 );

		$query = [ 'limit' => 100 ];
		if ( ! empty( $args['product_ids'] ) && is_array( $args['product_ids'] ) ) {
			$query['include'] = array_map( 'absint', $args['product_ids'] );
		} elseif ( ! empty( $args['category'] ) ) {
			$query['category'] = [ sanitize_title( (string) $args['category'] ) ];
		} else {
			return new \WP_Error( 'wp_mcp_missing_scope', __( 'Specify product_ids or category for bulk price updates.', 'rickmcp' ) );
		}

		$products = wc_get_products( $query );
		$changes  = [];

		foreach ( $products as $product ) {
			$old = (float) $product->get_regular_price();
			if ( $old <= 0 ) {
				continue;
			}
			$new = ( 'percent' === $adj_type )
				? round( $old * ( 1 + ( $adj_value / 100 ) ), 2 )
				: round( $old + $adj_value, 2 );
			$new = max( 0.0, $new );

			$changes[] = [
				'product_id' => $product->get_id(),
				'name'       => $product->get_name(),
				'old_price'  => $old,
				'new_price'  => $new,
			];
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_woo_bulk_update_prices',
			$args,
			[
				'matched_count' => count( $changes ),
				'changes'       => $changes,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		foreach ( $changes as $item ) {
			$p = wc_get_product( $item['product_id'] );
			if ( $p ) {
				$p->set_regular_price( (string) $item['new_price'] );
				$p->save();
			}
		}

		return [
			'updated_count' => count( $changes ),
			'changes'       => $changes,
		];
	}

	/**
	 * List recent WooCommerce orders.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_orders( array $args ): array {
		$query = [
			'limit' => max( 1, min( 100, absint( $args['limit'] ?? 20 ) ) ),
		];

		if ( ! empty( $args['status'] ) ) {
			$query['status'] = sanitize_key( (string) $args['status'] );
		}
		if ( ! empty( $args['customer_id'] ) ) {
			$query['customer_id'] = absint( $args['customer_id'] );
		}

		$orders = wc_get_orders( $query );
		$out    = [];

		foreach ( $orders as $order ) {
			$out[] = [
				'id'       => $order->get_id(),
				'status'   => $order->get_status(),
				'total'    => $order->get_total(),
				'currency' => $order->get_currency(),
				'customer' => $order->get_formatted_billing_full_name(),
				'date'     => $order->get_date_created() ? $order->get_date_created()->date( 'c' ) : '',
			];
		}

		return [ 'orders' => $out ];
	}

	/**
	 * Update WooCommerce order status and add an optional order note.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_order( array $args ) {
		$order = wc_get_order( absint( $args['order_id'] ?? 0 ) );
		if ( ! $order ) {
			return new \WP_Error( 'wp_mcp_order_not_found', __( 'Order not found.', 'rickmcp' ) );
		}

		if ( ! empty( $args['status'] ) ) {
			$order->update_status( sanitize_key( (string) $args['status'] ), '', true );
		}

		if ( ! empty( $args['note'] ) ) {
			$order->add_order_note(
				sanitize_textarea_field( (string) $args['note'] ),
				! empty( $args['is_customer_note'] ) ? 1 : 0
			);
		}

		$order->save();

		return [
			'order_id' => $order->get_id(),
			'status'   => $order->get_status(),
			'updated'  => true,
		];
	}

	/**
	 * Refund a WooCommerce order (Dry-Run guarded).
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_refund_order( array $args, Guard $guard ) {
		$order_id = absint( $args['order_id'] ?? 0 );
		$amount   = (float) ( $args['amount'] ?? 0 );
		$order    = wc_get_order( $order_id );

		if ( ! $order ) {
			return new \WP_Error( 'wp_mcp_order_not_found', __( 'Order not found.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_woo_refund_order',
			$args,
			[
				'order_id'      => $order_id,
				'order_total'   => $order->get_total(),
				'refund_amount' => $amount,
				'currency'      => $order->get_currency(),
				'reason'        => sanitize_text_field( (string) ( $args['reason'] ?? '' ) ),
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		$refund = wc_create_refund(
			[
				'amount'        => $amount,
				'reason'        => sanitize_text_field( (string) ( $args['reason'] ?? 'AI-assisted refund' ) ),
				'order_id'      => $order_id,
				'restock_items' => ! empty( $args['restock_items'] ),
			]
		);

		if ( is_wp_error( $refund ) ) {
			return $refund;
		}

		return [
			'refunded'  => true,
			'order_id'  => $order_id,
			'refund_id' => $refund->get_id(),
			'amount'    => $amount,
		];
	}

	/**
	 * Create a WooCommerce coupon.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_create_coupon( array $args ) {
		if ( ! class_exists( 'WC_Coupon' ) ) {
			return new \WP_Error( 'wp_mcp_woo_missing_class', __( 'WC_Coupon class unavailable.', 'rickmcp' ) );
		}

		$code = sanitize_text_field( (string) ( $args['code'] ?? '' ) );
		if ( '' === $code ) {
			return new \WP_Error( 'wp_mcp_missing_code', __( 'Coupon code is required.', 'rickmcp' ) );
		}

		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( sanitize_key( (string) ( $args['discount_type'] ?? 'percent' ) ) );
		$coupon->set_amount( wc_clean( (string) ( $args['amount'] ?? '0' ) ) );

		if ( ! empty( $args['minimum_spend'] ) ) {
			$coupon->set_minimum_amount( wc_clean( (string) $args['minimum_spend'] ) );
		}
		if ( ! empty( $args['usage_limit'] ) ) {
			$coupon->set_usage_limit( absint( $args['usage_limit'] ) );
		}
		if ( ! empty( $args['expiry_date'] ) ) {
			$coupon->set_date_expires( sanitize_text_field( (string) $args['expiry_date'] ) );
		}
		$coupon->set_free_shipping( ! empty( $args['free_shipping'] ) );

		$coupon_id = $coupon->save();

		return [
			'coupon_id' => (int) $coupon_id,
			'code'      => $coupon->get_code(),
			'amount'    => $coupon->get_amount(),
		];
	}

	/**
	 * Summarize store sales and inventory health.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_store_analytics( array $args ): array {
		$days   = max( 1, min( 365, absint( $args['days'] ?? 30 ) ) );
		$after  = gmdate( 'Y-m-d', time() - ( $days * DAY_IN_SECONDS ) );
		$orders = wc_get_orders(
			[
				'limit'        => 200,
				'date_created' => '>=' . $after,
			]
		);

		$revenue   = 0.0;
		$by_status = [];

		foreach ( $orders as $order ) {
			$st = $order->get_status();
			$by_status[ $st ] = ( $by_status[ $st ] ?? 0 ) + 1;
			if ( in_array( $st, [ 'completed', 'processing' ], true ) ) {
				$revenue += (float) $order->get_total();
			}
		}

		$out_of_stock = wc_get_products(
			[
				'limit'        => 20,
				'stock_status' => 'outofstock',
			]
		);

		return [
			'period_days'        => $days,
			'currency'           => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'total_orders'       => count( $orders ),
			'gross_revenue'      => round( $revenue, 2 ),
			'orders_by_status'   => $by_status,
			'out_of_stock_count' => count( $out_of_stock ),
		];
	}

	/**
	 * List WooCommerce customers with order count and total spend.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_customers( array $args ): array {
		$query = [
			'role'   => 'customer',
			'number' => max( 1, min( 100, absint( $args['limit'] ?? 25 ) ) ),
		];
		if ( ! empty( $args['search'] ) ) {
			$query['search'] = '*' . sanitize_text_field( (string) $args['search'] ) . '*';
		}

		$users = get_users( $query );
		$out   = [];

		foreach ( $users as $u ) {
			if ( ! $u instanceof \WP_User ) {
				continue;
			}
			$out[] = [
				'id'           => (int) $u->ID,
				'display_name' => $u->display_name,
				'email'        => $u->user_email,
				'order_count'  => function_exists( 'wc_get_customer_order_count' ) ? (int) wc_get_customer_order_count( $u->ID ) : 0,
				'total_spent'  => function_exists( 'wc_get_customer_total_spent' ) ? (string) wc_get_customer_total_spent( $u->ID ) : '0',
			];
		}

		return [ 'customers' => $out ];
	}

	/**
	 * Inspect shipping zones and payment gateways.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_shipping_and_gateways(): array {
		$zones_out = [];
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			foreach ( \WC_Shipping_Zones::get_zones() as $zone ) {
				$methods = [];
				foreach ( (array) ( $zone['shipping_methods'] ?? [] ) as $m ) {
					$methods[] = [
						'id'      => $m->id ?? '',
						'title'   => $m->title ?? '',
						'enabled' => ( 'yes' === ( $m->enabled ?? 'no' ) ),
					];
				}
				$zones_out[] = [
					'id'        => $zone['id'] ?? 0,
					'zone_name' => $zone['zone_name'] ?? '',
					'methods'   => $methods,
				];
			}
		}

		$gateways_out = [];
		if ( function_exists( 'WC' ) && WC() && isset( WC()->payment_gateways ) ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $gw ) {
				$gateways_out[] = [
					'id'      => $gw->id ?? '',
					'title'   => $gw->title ?? '',
					'enabled' => ( 'yes' === ( $gw->enabled ?? 'no' ) ),
				];
			}
		}

		return [
			'shipping_zones'   => $zones_out,
			'payment_gateways' => $gateways_out,
		];
	}

	/**
	 * Bulk update stock quantities with two-phase Dry-Run preview.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_bulk_update_stock( array $args, Guard $guard ) {
		$updates = is_array( $args['updates'] ?? null ) ? $args['updates'] : [];
		$preview = [];

		foreach ( $updates as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$pid = absint( $item['product_id'] ?? 0 );
			$qty = (int) ( $item['stock_quantity'] ?? 0 );
			$p   = wc_get_product( $pid );
			if ( $p ) {
				$preview[] = [
					'product_id' => $pid,
					'name'       => $p->get_name(),
					'old_stock'  => $p->get_stock_quantity(),
					'new_stock'  => $qty,
				];
			}
		}

		if ( empty( $preview ) ) {
			return new \WP_Error( 'wp_mcp_no_matching_products', __( 'No matching products found for stock update.', 'rickmcp' ) );
		}

		$gate = $guard->check_two_phase( 'wp_mcp_woo_bulk_update_stock', $args, [ 'changes' => $preview ] );
		if ( null !== $gate ) {
			return $gate;
		}

		foreach ( $preview as $row ) {
			$p = wc_get_product( $row['product_id'] );
			if ( $p ) {
				$p->set_manage_stock( true );
				$p->set_stock_quantity( (int) $row['new_stock'] );
				$p->set_stock_status( $row['new_stock'] > 0 ? 'instock' : 'outofstock' );
				$p->save();
			}
		}

		return [
			'updated_count' => count( $preview ),
			'changes'       => $preview,
		];
	}

	/**
	 * Manage WooCommerce customer product reviews.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_manage_reviews( array $args ) {
		$action = sanitize_key( (string) ( $args['action'] ?? 'list' ) );

		if ( 'list' === $action ) {
			$query_args = [
				'status' => 'all',
				'type'   => 'review',
				'number' => max( 1, min( 100, (int) ( $args['limit'] ?? 10 ) ) ),
			];
			if ( ! empty( $args['product_id'] ) ) {
				$query_args['post_id'] = absint( $args['product_id'] );
			}
			$comments = get_comments( $query_args );
			$reviews  = [];
			foreach ( (array) $comments as $c ) {
				$reviews[] = [
					'id'         => (int) $c->comment_ID,
					'product_id' => (int) $c->comment_post_ID,
					'author'     => $c->comment_author,
					'content'    => $c->comment_content,
					'rating'     => (int) get_comment_meta( $c->comment_ID, 'rating', true ),
					'status'     => $c->comment_approved,
					'date'       => $c->comment_date,
				];
			}
			return [ 'reviews' => $reviews ];
		}

		$comment_id = absint( $args['comment_id'] ?? 0 );
		if ( $comment_id <= 0 ) {
			return new \WP_Error( 'wp_mcp_invalid_comment', __( 'comment_id is required for review moderation.', 'rickmcp' ) );
		}

		if ( in_array( $action, [ 'approve', 'hold', 'spam', 'trash' ], true ) ) {
			$status_map = [
				'approve' => 'approve',
				'hold'    => 'hold',
				'spam'    => 'spam',
				'trash'   => 'trash',
			];
			wp_set_comment_status( $comment_id, $status_map[ $action ] );
			return [
				'comment_id' => $comment_id,
				'action'     => $action,
				'success'    => true,
				'message'    => sprintf( 'Review status updated to %s.', $action ),
			];
		}

		if ( 'reply' === $action ) {
			$reply_text = sanitize_textarea_field( (string) ( $args['reply_text'] ?? '' ) );
			if ( '' === $reply_text ) {
				return new \WP_Error( 'wp_mcp_empty_reply', __( 'reply_text is required to reply to a review.', 'rickmcp' ) );
			}
			$parent = get_comment( $comment_id );
			if ( ! $parent ) {
				return new \WP_Error( 'wp_mcp_review_not_found', __( 'Target review not found.', 'rickmcp' ) );
			}
			$reply_id = wp_insert_comment(
				[
					'comment_post_ID' => $parent->comment_post_ID,
					'comment_parent'  => $comment_id,
					'comment_content' => wp_kses_post( $reply_text ),
					'user_id'         => get_current_user_id(),
				]
			);
			return [
				'reply_id' => (int) $reply_id,
				'parent'   => $comment_id,
				'success'  => true,
			];
		}

		return new \WP_Error( 'wp_mcp_invalid_action', __( 'Unsupported review action.', 'rickmcp' ) );
	}

	/**
	 * Manage variable WooCommerce product variations.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_manage_variations( array $args ) {
		$product_id = absint( $args['product_id'] ?? 0 );
		$action     = sanitize_key( (string) ( $args['action'] ?? 'list' ) );

		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return new \WP_Error( 'wp_mcp_not_variable', __( 'Specified product is not a valid variable WooCommerce product.', 'rickmcp' ) );
		}

		if ( 'list' === $action ) {
			$variations = [];
			foreach ( $product->get_children() as $var_id ) {
				$var = wc_get_product( $var_id );
				if ( $var ) {
					$variations[] = [
						'id'            => $var->get_id(),
						'sku'           => $var->get_sku(),
						'price'         => $var->get_price(),
						'regular_price' => $var->get_regular_price(),
						'sale_price'    => $var->get_sale_price(),
						'stock_status'  => $var->get_stock_status(),
						'stock_qty'     => $var->get_stock_quantity(),
						'attributes'    => $var->get_attributes(),
					];
				}
			}
			return [ 'product_id' => $product_id, 'variations' => $variations ];
		}

		if ( 'create' === $action ) {
			if ( ! class_exists( 'WC_Product_Variation' ) ) {
				return new \WP_Error( 'wp_mcp_wc_missing', __( 'WC_Product_Variation class unavailable.', 'rickmcp' ) );
			}
			$var = new \WC_Product_Variation();
			$var->set_parent_id( $product_id );
			if ( isset( $args['regular_price'] ) ) {
				$var->set_regular_price( wc_clean( (string) $args['regular_price'] ) );
			}
			if ( isset( $args['sale_price'] ) ) {
				$var->set_sale_price( wc_clean( (string) $args['sale_price'] ) );
			}
			if ( isset( $args['sku'] ) ) {
				$var->set_sku( sanitize_text_field( (string) $args['sku'] ) );
			}
			if ( isset( $args['stock_quantity'] ) ) {
				$var->set_manage_stock( true );
				$var->set_stock_quantity( (int) $args['stock_quantity'] );
				$var->set_stock_status( (int) $args['stock_quantity'] > 0 ? 'instock' : 'outofstock' );
			}
			if ( is_array( $args['attributes'] ?? null ) ) {
				$var->set_attributes( array_map( 'sanitize_text_field', $args['attributes'] ) );
			}
			$var_id = $var->save();
			return [
				'product_id'   => $product_id,
				'variation_id' => (int) $var_id,
				'success'      => true,
			];
		}

		$var_id = absint( $args['variation_id'] ?? 0 );
		if ( $var_id <= 0 ) {
			return new \WP_Error( 'wp_mcp_invalid_variation', __( 'variation_id is required for update or delete.', 'rickmcp' ) );
		}

		$var = wc_get_product( $var_id );
		if ( ! $var || ! $var->is_type( 'variation' ) ) {
			return new \WP_Error( 'wp_mcp_variation_not_found', __( 'Variation product not found.', 'rickmcp' ) );
		}

		if ( 'update' === $action ) {
			if ( isset( $args['regular_price'] ) ) {
				$var->set_regular_price( wc_clean( (string) $args['regular_price'] ) );
			}
			if ( isset( $args['sale_price'] ) ) {
				$var->set_sale_price( wc_clean( (string) $args['sale_price'] ) );
			}
			if ( isset( $args['sku'] ) ) {
				$var->set_sku( sanitize_text_field( (string) $args['sku'] ) );
			}
			if ( isset( $args['stock_quantity'] ) ) {
				$var->set_manage_stock( true );
				$var->set_stock_quantity( (int) $args['stock_quantity'] );
				$var->set_stock_status( (int) $args['stock_quantity'] > 0 ? 'instock' : 'outofstock' );
			} elseif ( isset( $args['stock_status'] ) ) {
				$var->set_stock_status( sanitize_key( (string) $args['stock_status'] ) );
			}
			if ( is_array( $args['attributes'] ?? null ) ) {
				$var->set_attributes( array_map( 'sanitize_text_field', $args['attributes'] ) );
			}
			$var->save();
			return [
				'product_id'   => $product_id,
				'variation_id' => $var_id,
				'success'      => true,
			];
		}

		if ( 'delete' === $action ) {
			$var->delete( true );
			return [
				'product_id'   => $product_id,
				'variation_id' => $var_id,
				'deleted'      => true,
			];
		}

		return new \WP_Error( 'wp_mcp_invalid_action', __( 'Unsupported variation action.', 'rickmcp' ) );
	}

	/**
	 * Format a WC_Product cleanly.
	 *
	 * @param object $product WC_Product instance.
	 * @return array<string, mixed>
	 */
	private function format_product_summary( object $product ): array {
		return [
			'id'            => $product->get_id(),
			'name'          => $product->get_name(),
			'type'          => $product->get_type(),
			'status'        => $product->get_status(),
			'sku'           => $product->get_sku(),
			'price'         => $product->get_price(),
			'regular_price' => $product->get_regular_price(),
			'sale_price'    => $product->get_sale_price(),
			'stock_status'  => $product->get_stock_status(),
			'stock_qty'     => $product->get_stock_quantity(),
			'permalink'     => get_permalink( $product->get_id() ),
		];
	}
}
