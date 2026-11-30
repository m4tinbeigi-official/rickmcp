<?php
/**
 * RickMCP Add-on: WoodMart Theme & WooCommerce Manager.
 *
 * @package WpMcp\Addons\Packages\WoodMart
 */

namespace WpMcp\Addons\Packages\WoodMart;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes comprehensive WoodMart theme configuration, HTML Blocks (cms_block),
 * Theme Builder Layouts (woodmart_layout), Header Builder, product metadata, and cache management.
 */
class Addon implements AddonInterface {

	/**
	 * Blocked theme option keys for security.
	 */
	private const BLOCKED_KEYS = [ 'custom_js', 'custom_css', 'google_map_api_key', 'insta_token', 'fb_app_secret' ];

	/**
	 * Whitelisted WoodMart product meta keys.
	 */
	private const ALLOWED_PRODUCT_META = [
		'_woodmart_extra_tabs',
		'_woodmart_size_guide',
		'_woodmart_whb_header',
		'_woodmart_single_product_style',
		'_woodmart_sidebar_position',
		'_woodmart_custom_sidebar',
		'_woodmart_new_label',
		'_woodmart_label_text',
		'_woodmart_product_video',
		'_woodmart_swatches_attribute',
		'_woodmart_product_badge',
		'_woodmart_product_badges',
		'_woodmart_extra_content',
	];

	public function get_slug(): string {
		return 'woodmart-theme';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'WOODMART_CORE_VERSION' )
			|| defined( 'WOODMART_VERSION' )
			|| defined( 'WOODMART_THEME_DIR' )
			|| ( function_exists( 'get_template' ) && 'woodmart' === get_template() )
			|| ( function_exists( 'get_option' ) && 'woodmart' === get_option( 'template' ) );
	}

	public function register( Registry $registry ): void {
		// 1. Inspect Theme Options.
		$registry->register_tool(
			'wp_mcp_woodmart_get_options',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Inspect Theme Options',
				'description' => 'Read safe WoodMart theme configuration options (shop layout, promo bar, typography, colors, header, footer).',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'keys' => [
							'type'        => 'array',
							'items'       => [ 'type' => 'string' ],
							'description' => 'Optional list of specific option keys to read.',
						],
					],
				],
				'callback'    => [ $this, 'tool_get_options' ],
			]
		);

		// 2. Update Theme Option.
		$registry->register_tool(
			'wp_mcp_woodmart_update_option',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Update Safe Theme Option',
				'description' => 'Update a safe non-script WoodMart theme option key inside xts-woodmart-options with snapshot rollback.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [
					'type' => 'option',
					'id'   => 'xts-woodmart-options',
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'key', 'value' ],
					'properties' => [
						'key'   => [
							'type'        => 'string',
							'description' => 'The WoodMart option key (e.g. promo_bar, primary-color, products_columns).',
						],
						'value' => [
							'type'        => [ 'string', 'integer', 'boolean', 'array' ],
							'description' => 'The new option value.',
						],
					],
				],
				'callback'    => [ $this, 'tool_update_option' ],
			]
		);

		// 3. List HTML Blocks.
		$registry->register_tool(
			'wp_mcp_woodmart_list_html_blocks',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: List HTML Blocks',
				'description' => 'List WoodMart HTML Blocks (cms_block) used for mega menus, custom footers, headers, promo popups, and product tabs.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'search' => [
							'type'        => 'string',
							'description' => 'Optional search query to filter HTML blocks by title or content.',
						],
						'limit'  => [
							'type'        => 'integer',
							'description' => 'Maximum blocks to return (default: 30, max: 100).',
						],
					],
				],
				'callback'    => [ $this, 'tool_list_html_blocks' ],
			]
		);

		// 4. Get HTML Block.
		$registry->register_tool(
			'wp_mcp_woodmart_get_html_block',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Get HTML Block Details',
				'description' => 'Retrieve content, shortcode, and metadata of a specific WoodMart HTML Block.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id' => [
							'type'        => 'integer',
							'description' => 'The HTML Block post ID.',
						],
					],
				],
				'callback'    => [ $this, 'tool_get_html_block' ],
			]
		);

		// 5. Save HTML Block (Create or Update).
		$registry->register_tool(
			'wp_mcp_woodmart_save_html_block',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Save HTML Block',
				'description' => 'Create or update a WoodMart HTML Block (cms_block) with pre-mutation snapshot rollback.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['id'] ) ? [
					'type' => 'post',
					'id'   => absint( $args['id'] ),
				] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'title' ],
					'properties' => [
						'id'      => [
							'type'        => 'integer',
							'description' => 'Post ID to update, or 0 / omit to create a new block.',
						],
						'title'   => [
							'type'        => 'string',
							'description' => 'Title of the HTML block.',
						],
						'content' => [
							'type'        => 'string',
							'description' => 'Raw HTML, block markup, or content of the block.',
						],
						'status'  => [
							'type'        => 'string',
							'enum'        => [ 'publish', 'draft', 'pending' ],
							'description' => 'Post status (default: publish).',
						],
					],
				],
				'callback'    => [ $this, 'tool_save_html_block' ],
			]
		);

		// 6. List Theme Builder Layouts.
		$registry->register_tool(
			'wp_mcp_woodmart_list_layouts',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: List Layouts',
				'description' => 'List WoodMart Theme Builder layouts (single product, shop archive, cart, checkout) and their assigned conditions.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'type'  => [
							'type'        => 'string',
							'enum'        => [ 'single_product', 'shop_archive', 'cart', 'checkout', 'empty_cart', 'all' ],
							'description' => 'Filter by layout type.',
						],
						'limit' => [
							'type'        => 'integer',
							'description' => 'Maximum layouts to return (default: 30).',
						],
					],
				],
				'callback'    => [ $this, 'tool_list_layouts' ],
			]
		);

		// 7. Get Layout Details.
		$registry->register_tool(
			'wp_mcp_woodmart_get_layout',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Get Layout Details',
				'description' => 'Get content, conditions, and type of a WoodMart Theme Builder layout.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id' => [
							'type'        => 'integer',
							'description' => 'The layout post ID.',
						],
					],
				],
				'callback'    => [ $this, 'tool_get_layout' ],
			]
		);

		// 8. Save Theme Builder Layout.
		$registry->register_tool(
			'wp_mcp_woodmart_save_layout',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Save Layout',
				'description' => 'Create or update a WoodMart Theme Builder layout and conditions with snapshot rollback.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['id'] ) ? [
					'type' => 'post',
					'id'   => absint( $args['id'] ),
				] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'title', 'layout_type' ],
					'properties' => [
						'id'          => [
							'type'        => 'integer',
							'description' => 'Layout post ID to update, or omit to create new.',
						],
						'title'       => [
							'type'        => 'string',
							'description' => 'Layout title.',
						],
						'layout_type' => [
							'type'        => 'string',
							'enum'        => [ 'single_product', 'shop_archive', 'cart', 'checkout', 'empty_cart' ],
							'description' => 'Layout template type.',
						],
						'conditions'  => [
							'type'        => [ 'array', 'string' ],
							'description' => 'Display conditions for this layout.',
						],
						'content'     => [
							'type'        => 'string',
							'description' => 'Layout post content.',
						],
						'status'      => [
							'type'        => 'string',
							'enum'        => [ 'publish', 'draft' ],
							'description' => 'Status of the layout.',
						],
					],
				],
				'callback'    => [ $this, 'tool_save_layout' ],
			]
		);

		// 9. Inspect Header Builder.
		$registry->register_tool(
			'wp_mcp_woodmart_get_headers',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Get Headers',
				'description' => 'Inspect WoodMart Header Builder configurations, list saved headers, and view active header ID.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => (object) [],
				],
				'callback'    => [ $this, 'tool_get_headers' ],
			]
		);

		// 10. Switch Active Header.
		$registry->register_tool(
			'wp_mcp_woodmart_set_active_header',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Set Active Header',
				'description' => 'Switch the active WoodMart Header Builder header ID with snapshot rollback.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [
					'type' => 'option',
					'id'   => 'whb_main_header',
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'header_id' ],
					'properties' => [
						'header_id' => [
							'type'        => 'string',
							'description' => 'The header ID to activate (from wp_mcp_woodmart_get_headers).',
						],
					],
				],
				'callback'    => [ $this, 'tool_set_active_header' ],
			]
		);

		// 11. Read Product WoodMart Meta.
		$registry->register_tool(
			'wp_mcp_woodmart_get_product_meta',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Get Product Extra Meta',
				'description' => 'Inspect WoodMart-specific WooCommerce product settings (custom tabs, size guide, custom header, layout style, badges).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'product_id' ],
					'properties' => [
						'product_id' => [
							'type'        => 'integer',
							'description' => 'The WooCommerce product ID.',
						],
					],
				],
				'callback'    => [ $this, 'tool_get_product_meta' ],
			]
		);

		// 12. Update Product WoodMart Meta.
		$registry->register_tool(
			'wp_mcp_woodmart_update_product_meta',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Update Product Extra Meta',
				'description' => 'Update WoodMart product options (extra tabs, size guide, badges, layout style) with snapshot rollback.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [
					'type'    => 'post_meta',
					'id'      => absint( $args['product_id'] ?? 0 ),
					'context' => [
						'keys' => array_keys( (array) ( $args['meta'] ?? [] ) ),
					],
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'product_id', 'meta' ],
					'properties' => [
						'product_id' => [
							'type'        => 'integer',
							'description' => 'The WooCommerce product ID.',
						],
						'meta'       => [
							'type'        => 'object',
							'description' => 'Key-value dictionary of _woodmart_* settings to update.',
						],
					],
				],
				'callback'    => [ $this, 'tool_update_product_meta' ],
			]
		);

		// 13. Clear WoodMart Cache.
		$registry->register_tool(
			'wp_mcp_woodmart_clear_cache',
			[
				'module'      => 'addons',
				'title'       => 'WoodMart: Clear Theme Cache',
				'description' => 'Purge WoodMart dynamic CSS cache, header builder cache, and transients so AI changes reflect immediately.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => (object) [],
				],
				'callback'    => [ $this, 'tool_clear_cache' ],
			]
		);
	}

	/**
	 * Read WoodMart theme options cleanly.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_get_options( array $args ): array {
		$all  = (array) get_option( 'xts-woodmart-options', [] );
		$keys = is_array( $args['keys'] ?? null ) ? array_map( 'sanitize_key', $args['keys'] ) : [];

		$safe = [];
		foreach ( $all as $k => $v ) {
			if ( in_array( (string) $k, self::BLOCKED_KEYS, true ) ) {
				continue;
			}
			if ( ! empty( $keys ) && ! in_array( (string) $k, $keys, true ) ) {
				continue;
			}
			$safe[ $k ] = $v;
		}

		return [
			'count'   => count( $safe ),
			'options' => array_slice( $safe, 0, 100, true ),
		];
	}

	/**
	 * Update a single safe WoodMart theme option.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_option( array $args ) {
		$key = sanitize_key( (string) ( $args['key'] ?? '' ) );
		if ( '' === $key || in_array( $key, self::BLOCKED_KEYS, true ) ) {
			return new \WP_Error( 'wp_mcp_woodmart_key_forbidden', __( 'This WoodMart option key cannot be modified via MCP.', 'rickmcp' ) );
		}

		$all = (array) get_option( 'xts-woodmart-options', [] );
		$val = $args['value'];
		if ( is_string( $val ) ) {
			$val = sanitize_text_field( $val );
		}
		$all[ $key ] = $val;
		update_option( 'xts-woodmart-options', $all );

		return [
			'key'     => $key,
			'value'   => $val,
			'updated' => true,
		];
	}

	/**
	 * List WoodMart HTML Blocks (cms_block).
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_html_blocks( array $args ): array {
		$limit  = min( max( absint( $args['limit'] ?? 30 ), 1 ), 100 );
		$search = ! empty( $args['search'] ) ? sanitize_text_field( (string) $args['search'] ) : '';

		$query_args = [
			'post_type'      => 'cms_block',
			'post_status'    => [ 'publish', 'draft' ],
			'posts_per_page' => $limit,
			'no_found_rows'  => false,
		];
		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}

		$query  = new \WP_Query( $query_args );
		$blocks = [];

		foreach ( $query->posts as $post ) {
			$blocks[] = [
				'id'        => $post->ID,
				'title'     => $post->post_title,
				'slug'      => $post->post_name,
				'status'    => $post->post_status,
				'shortcode' => sprintf( '[html_block id="%d"]', $post->ID ),
				'modified'  => $post->post_modified ?? '',
			];
		}

		return [
			'total'  => (int) $query->found_posts,
			'blocks' => $blocks,
		];
	}

	/**
	 * Get details and content of a single HTML Block.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_html_block( array $args ) {
		$id   = absint( $args['id'] ?? 0 );
		$post = get_post( $id );

		if ( ! $post || 'cms_block' !== ( $post->post_type ?? '' ) ) {
			return new \WP_Error( 'wp_mcp_woodmart_not_found', __( 'HTML Block not found.', 'rickmcp' ) );
		}

		return [
			'id'        => $post->ID,
			'title'     => $post->post_title,
			'slug'      => $post->post_name,
			'status'    => $post->post_status,
			'content'   => $post->post_content,
			'shortcode' => sprintf( '[html_block id="%d"]', $post->ID ),
			'modified'  => $post->post_modified ?? '',
		];
	}

	/**
	 * Save (create or update) a WoodMart HTML Block.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_save_html_block( array $args ) {
		$id      = absint( $args['id'] ?? 0 );
		$title   = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		$content = (string) ( $args['content'] ?? '' );
		$status  = sanitize_key( (string) ( $args['status'] ?? 'publish' ) );

		if ( '' === $title ) {
			return new \WP_Error( 'wp_mcp_woodmart_missing_title', __( 'Title is required for HTML Block.', 'rickmcp' ) );
		}

		if ( ! in_array( $status, [ 'publish', 'draft', 'pending' ], true ) ) {
			$status = 'publish';
		}

		if ( $id > 0 ) {
			$existing = get_post( $id );
			if ( ! $existing || 'cms_block' !== ( $existing->post_type ?? '' ) ) {
				return new \WP_Error( 'wp_mcp_woodmart_not_found', __( 'HTML Block to update was not found.', 'rickmcp' ) );
			}

			$res = wp_update_post(
				[
					'ID'           => $id,
					'post_title'   => $title,
					'post_content' => $content,
					'post_status'  => $status,
				],
				true
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$post_id = $id;
		} else {
			$post_id = wp_insert_post(
				[
					'post_type'    => 'cms_block',
					'post_title'   => $title,
					'post_content' => $content,
					'post_status'  => $status,
				],
				true
			);
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
		}

		return [
			'id'        => (int) $post_id,
			'title'     => $title,
			'shortcode' => sprintf( '[html_block id="%d"]', (int) $post_id ),
			'status'    => $status,
			'saved'     => true,
		];
	}

	/**
	 * List WoodMart Theme Builder layouts.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_layouts( array $args ): array {
		$limit = min( max( absint( $args['limit'] ?? 30 ), 1 ), 100 );
		$type  = sanitize_key( (string) ( $args['type'] ?? 'all' ) );

		$query_args = [
			'post_type'      => 'woodmart_layout',
			'post_status'    => [ 'publish', 'draft' ],
			'posts_per_page' => $limit,
		];

		$query   = new \WP_Query( $query_args );
		$layouts = [];

		foreach ( $query->posts as $post ) {
			$layout_type = (string) get_post_meta( $post->ID, 'woodmart_layout_type', true );
			if ( 'all' !== $type && '' !== $type && $layout_type !== $type ) {
				continue;
			}
			$conditions = get_post_meta( $post->ID, 'woodmart_layout_conditions', true );

			$layouts[] = [
				'id'          => $post->ID,
				'title'       => $post->post_title,
				'layout_type' => $layout_type ?: 'custom',
				'conditions'  => $conditions ?: [],
				'status'      => $post->post_status,
			];
		}

		return [
			'count'   => count( $layouts ),
			'layouts' => $layouts,
		];
	}

	/**
	 * Get WoodMart Theme Builder layout details.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_layout( array $args ) {
		$id   = absint( $args['id'] ?? 0 );
		$post = get_post( $id );

		if ( ! $post || 'woodmart_layout' !== ( $post->post_type ?? '' ) ) {
			return new \WP_Error( 'wp_mcp_woodmart_layout_not_found', __( 'WoodMart layout not found.', 'rickmcp' ) );
		}

		return [
			'id'          => $post->ID,
			'title'       => $post->post_title,
			'layout_type' => (string) get_post_meta( $post->ID, 'woodmart_layout_type', true ),
			'conditions'  => get_post_meta( $post->ID, 'woodmart_layout_conditions', true ),
			'content'     => $post->post_content,
			'status'      => $post->post_status,
		];
	}

	/**
	 * Save (create or update) a WoodMart Theme Builder layout.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_save_layout( array $args ) {
		$id          = absint( $args['id'] ?? 0 );
		$title       = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		$layout_type = sanitize_key( (string) ( $args['layout_type'] ?? 'single_product' ) );
		$content     = (string) ( $args['content'] ?? '' );
		$status      = sanitize_key( (string) ( $args['status'] ?? 'publish' ) );

		if ( '' === $title ) {
			return new \WP_Error( 'wp_mcp_woodmart_missing_title', __( 'Title is required for layout.', 'rickmcp' ) );
		}

		if ( $id > 0 ) {
			$existing = get_post( $id );
			if ( ! $existing || 'woodmart_layout' !== ( $existing->post_type ?? '' ) ) {
				return new \WP_Error( 'wp_mcp_woodmart_not_found', __( 'Layout to update was not found.', 'rickmcp' ) );
			}
			$res = wp_update_post(
				[
					'ID'           => $id,
					'post_title'   => $title,
					'post_content' => $content,
					'post_status'  => $status,
				],
				true
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$post_id = $id;
		} else {
			$post_id = wp_insert_post(
				[
					'post_type'    => 'woodmart_layout',
					'post_title'   => $title,
					'post_content' => $content,
					'post_status'  => $status,
				],
				true
			);
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
		}

		update_post_meta( (int) $post_id, 'woodmart_layout_type', $layout_type );
		if ( isset( $args['conditions'] ) ) {
			update_post_meta( (int) $post_id, 'woodmart_layout_conditions', $args['conditions'] );
		}

		return [
			'id'          => (int) $post_id,
			'title'       => $title,
			'layout_type' => $layout_type,
			'saved'       => true,
		];
	}

	/**
	 * Inspect WoodMart Header Builder configurations.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_get_headers(): array {
		$saved_headers = (array) get_option( 'whb_saved_headers', [] );
		$active_header = (string) get_option( 'whb_main_header', '' );

		if ( '' === $active_header ) {
			$options       = (array) get_option( 'xts-woodmart-options', [] );
			$active_header = (string) ( $options['header'] ?? 'default_header' );
		}

		$headers_list = [];
		foreach ( $saved_headers as $id => $data ) {
			$name = is_array( $data ) ? ( $data['name'] ?? $id ) : (string) $data;
			$headers_list[] = [
				'id'        => (string) $id,
				'name'      => (string) $name,
				'is_active' => ( (string) $id === $active_header ),
			];
		}

		return [
			'active_header_id' => $active_header,
			'headers'          => $headers_list,
		];
	}

	/**
	 * Switch active WoodMart Header.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_set_active_header( array $args ): array {
		$header_id = sanitize_key( (string) ( $args['header_id'] ?? '' ) );

		update_option( 'whb_main_header', $header_id );

		$options = (array) get_option( 'xts-woodmart-options', [] );
		if ( ! empty( $options ) ) {
			$options['header'] = $header_id;
			update_option( 'xts-woodmart-options', $options );
		}

		return [
			'active_header_id' => $header_id,
			'updated'          => true,
		];
	}

	/**
	 * Read WoodMart product meta.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_product_meta( array $args ) {
		$product_id = absint( $args['product_id'] ?? 0 );
		$post       = get_post( $product_id );

		if ( ! $post ) {
			return new \WP_Error( 'wp_mcp_product_not_found', __( 'Product not found.', 'rickmcp' ) );
		}

		$meta = [];
		foreach ( self::ALLOWED_PRODUCT_META as $key ) {
			$val = get_post_meta( $product_id, $key, true );
			if ( '' !== $val && false !== $val && [] !== $val ) {
				$meta[ $key ] = $val;
			}
		}

		return [
			'product_id' => $product_id,
			'woodmart'   => $meta,
		];
	}

	/**
	 * Update WoodMart product meta with snapshot rollback.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_product_meta( array $args ) {
		$product_id = absint( $args['product_id'] ?? 0 );
		$post       = get_post( $product_id );

		if ( ! $post ) {
			return new \WP_Error( 'wp_mcp_product_not_found', __( 'Product not found.', 'rickmcp' ) );
		}

		$inputs  = (array) ( $args['meta'] ?? [] );
		$updated = [];

		foreach ( $inputs as $k => $v ) {
			$k = sanitize_key( (string) $k );
			if ( 0 !== strpos( $k, '_woodmart_' ) && ! in_array( $k, self::ALLOWED_PRODUCT_META, true ) ) {
				continue;
			}
			update_post_meta( $product_id, $k, $v );
			$updated[] = $k;
		}

		return [
			'product_id'   => $product_id,
			'updated_keys' => $updated,
			'updated'      => true,
		];
	}

	/**
	 * Purge WoodMart cache and dynamic CSS.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_clear_cache(): array {
		if ( function_exists( 'woodmart_clear_theme_cache' ) ) {
			\woodmart_clear_theme_cache();
		}

		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( 'woodmart_custom_css' );
			delete_transient( 'woodmart_header_cache' );
			delete_transient( 'xts_woodmart_options' );
		}

		return [
			'cleared'   => true,
			'timestamp' => gmdate( 'Y-m-d H:i:s' ),
		];
	}
}
