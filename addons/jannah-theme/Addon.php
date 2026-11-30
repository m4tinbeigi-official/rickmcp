<?php
/**
 * RickMCP Add-on: Jannah Theme & Taqyeem Manager.
 *
 * @package WpMcp\Addons\Packages\Jannah
 */

namespace WpMcp\Addons\Packages\Jannah;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes Jannah theme options (tie_options), post-specific media & layout options,
 * Taqyeem review & rating boxes, built-in advertising spots, and cache clearing.
 */
class Addon implements AddonInterface {

	/**
	 * Forbidden option keys to prevent arbitrary script execution or credential leaks.
	 */
	private const BLOCKED_KEYS = [
		'header_code',
		'body_code',
		'footer_code',
		'custom_css',
		'custom_js',
		'google_maps_api',
		'weather_api_key',
		'onesignal_app_id',
		'onesignal_api_key',
		'crypto_api_key',
		'token',
		'secret',
		'purchase_code',
	];

	/**
	 * Whitelisted Jannah post options keys.
	 */
	private const ALLOWED_POST_OPTION_KEYS = [
		'tie_post_head',
		'tie_sidebar_pos',
		'tie_post_layout',
		'tie_hide_header',
		'tie_hide_footer',
		'tie_reading_time',
		'tie_video_url',
		'tie_audio_mp3',
		'tie_post_sub_title',
		'tie_views',
		'tie_source',
		'tie_via',
	];

	/**
	 * Recognized Jannah banner ad slots.
	 */
	private const AD_SLOTS = [
		'banner_top'          => 'Above Header Leaderboard',
		'banner_header'       => 'Header Banner (Beside Logo)',
		'banner_below_header' => 'Below Header Banner',
		'banner_above'        => 'Above Article Content',
		'banner_below'        => 'Below Article Content',
		'banner_article_1'    => 'Article Inline Ad #1',
		'banner_article_2'    => 'Article Inline Ad #2',
		'banner_amp'          => 'AMP Dedicated Banner',
		'banner_bg'           => 'Background Takeover Ad',
	];

	public function get_slug(): string {
		return 'jannah-theme';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'TIELABS_JANNAH_VERSION' )
			|| defined( 'TIELABS_DB_VERSION' )
			|| defined( 'TIELABS_TEMPLATE_PATH' )
			|| ( defined( 'TIELABS_THEME_SLUG' ) && 'jannah' === TIELABS_THEME_SLUG )
			|| ( function_exists( 'get_template' ) && 'jannah' === get_template() )
			|| ( function_exists( 'get_option' ) && 'jannah' === get_option( 'template' ) );
	}

	public function register( Registry $registry ): void {
		// 1. Get Jannah Theme Options.
		$registry->register_tool(
			'wp_mcp_jannah_get_options',
			[
				'module'      => 'addons',
				'title'       => 'Jannah: Inspect Theme Options',
				'description' => 'Read safe Jannah theme options (dark mode, breaking news, typography, layouts, reading time, share buttons, header, footer, colors).',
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

		// 2. Update Jannah Theme Option.
		$registry->register_tool(
			'wp_mcp_jannah_update_option',
			[
				'module'      => 'addons',
				'title'       => 'Jannah: Update Theme Option',
				'description' => 'Update a safe non-script Jannah theme option inside tie_options with snapshot rollback.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [
					'type' => 'option',
					'id'   => 'tie_options',
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'key', 'value' ],
					'properties' => [
						'key'   => [
							'type'        => 'string',
							'description' => 'The TieLabs option key (e.g. dark_mode, reading_time, post_authorbio, primary_color).',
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

		// 3. Get Post-Specific Options.
		$registry->register_tool(
			'wp_mcp_jannah_get_post_options',
			[
				'module'      => 'addons',
				'title'       => 'Jannah: Get Post Options',
				'description' => 'Read Jannah post-specific settings (sidebar position, post layout, header media type, video/audio embeds, subtitle, reading time).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [
							'type'        => 'integer',
							'description' => 'The post ID to inspect.',
						],
					],
				],
				'callback'    => [ $this, 'tool_get_post_options' ],
			]
		);

		// 4. Update Post-Specific Options.
		$registry->register_tool(
			'wp_mcp_jannah_update_post_options',
			[
				'module'      => 'addons',
				'title'       => 'Jannah: Update Post Options',
				'description' => 'Update Jannah post-specific options (sidebar position, post layout, video/audio embed, subtitle, hide header/footer) with snapshot rollback.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [
					'type'    => 'post_meta',
					'id'      => absint( $args['post_id'] ?? 0 ),
					'context' => [
						'keys' => [ 'tie_post_options', 'tie_post_sub_title', 'tie_views' ],
					],
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id', 'options' ],
					'properties' => [
						'post_id' => [
							'type'        => 'integer',
							'description' => 'The post ID to update.',
						],
						'options' => [
							'type'        => 'object',
							'description' => 'Dictionary of Jannah post options to update (e.g. tie_sidebar_pos, tie_post_layout, tie_post_head, tie_video_url, tie_post_sub_title).',
						],
					],
				],
				'callback'    => [ $this, 'tool_update_post_options' ],
			]
		);

		// 5. Get Taqyeem Post Reviews.
		$registry->register_tool(
			'wp_mcp_jannah_get_post_reviews',
			[
				'module'      => 'addons',
				'title'       => 'Jannah: Get Post Review Box',
				'description' => 'Inspect the built-in Taqyeem review box data on a post (criteria ratings, overall score, style, summary, pros, and cons).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [
							'type'        => 'integer',
							'description' => 'The post ID with review data.',
						],
					],
				],
				'callback'    => [ $this, 'tool_get_post_reviews' ],
			]
		);

		// 6. Update Taqyeem Post Reviews.
		$registry->register_tool(
			'wp_mcp_jannah_update_post_reviews',
			[
				'module'      => 'addons',
				'title'       => 'Jannah: Update Post Review Box',
				'description' => 'Configure or update Taqyeem review criteria, overall score, summary, pros, and cons on a post with snapshot rollback.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [
					'type'    => 'post_meta',
					'id'      => absint( $args['post_id'] ?? 0 ),
					'context' => [
						'keys' => [
							'taq_review_title',
							'taq_review_style',
							'taq_review_position',
							'taq_review_summary',
							'taq_review_total',
							'taq_review_criteria',
							'taq_review_pros',
							'taq_review_cons',
						],
					],
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id'  => [
							'type'        => 'integer',
							'description' => 'The post ID.',
						],
						'title'    => [
							'type'        => 'string',
							'description' => 'Review box title/heading.',
						],
						'summary'  => [
							'type'        => 'string',
							'description' => 'Review summary / verdict text.',
						],
						'style'    => [
							'type'        => 'string',
							'enum'        => [ 'points', 'percentage', 'stars' ],
							'description' => 'Rating display style (default: points).',
						],
						'position' => [
							'type'        => 'string',
							'enum'        => [ 'top', 'bottom', 'both', 'custom' ],
							'description' => 'Review box position in article (default: bottom).',
						],
						'criteria' => [
							'type'        => 'array',
							'description' => 'List of rating criteria items, each with text and score (e.g. [{"text":"Performance","score":90}]).',
							'items'       => [
								'type'       => 'object',
								'required'   => [ 'text', 'score' ],
								'properties' => [
									'text'  => [ 'type' => 'string' ],
									'score' => [ 'type' => 'number' ],
								],
							],
						],
						'pros'     => [
							'type'        => 'array',
							'items'       => [ 'type' => 'string' ],
							'description' => 'List of positive highlights (pros).',
						],
						'cons'     => [
							'type'        => 'array',
							'items'       => [ 'type' => 'string' ],
							'description' => 'List of negative points (cons).',
						],
					],
				],
				'callback'    => [ $this, 'tool_update_post_reviews' ],
			]
		);

		// 7. Get Ad Blocks.
		$registry->register_tool(
			'wp_mcp_jannah_get_ad_blocks',
			[
				'module'      => 'addons',
				'title'       => 'Jannah: Inspect Ad Spaces',
				'description' => 'Inspect built-in Jannah banner advertising slots (header leaderboard, article top, article bottom, inline ads, AMP banner).',
				'capability'  => 'manage_options',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => (object) [],
				],
				'callback'    => [ $this, 'tool_get_ad_blocks' ],
			]
		);

		// 8. Update Ad Block.
		$registry->register_tool(
			'wp_mcp_jannah_update_ad_block',
			[
				'module'      => 'addons',
				'title'       => 'Jannah: Update Ad Space',
				'description' => 'Update an advertising slot (image URL, click URL, alt text, or active status) in tie_options with snapshot rollback.',
				'capability'  => 'manage_options',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn(): array => [
					'type' => 'option',
					'id'   => 'tie_options',
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'slot_id' ],
					'properties' => [
						'slot_id'  => [
							'type'        => 'string',
							'description' => 'Ad slot identifier (e.g. banner_top, banner_header, banner_above, banner_below, banner_article_1, banner_article_2, banner_amp).',
						],
						'active'   => [
							'type'        => 'boolean',
							'description' => 'Whether this ad slot is enabled.',
						],
						'img_url'  => [
							'type'        => 'string',
							'description' => 'Banner image URL.',
						],
						'url'      => [
							'type'        => 'string',
							'description' => 'Target click URL for the banner.',
						],
						'alt'      => [
							'type'        => 'string',
							'description' => 'Alt text for the banner image.',
						],
						'nofollow' => [
							'type'        => 'boolean',
							'description' => 'Add rel="nofollow" to the link.',
						],
					],
				],
				'callback'    => [ $this, 'tool_update_ad_block' ],
			]
		);

		// 9. Clear Theme Cache.
		$registry->register_tool(
			'wp_mcp_jannah_clear_cache',
			[
				'module'      => 'addons',
				'title'       => 'Jannah: Clear Theme Cache',
				'description' => 'Purge TieLabs transients, CSS cache, weather cache, and social transients so changes reflect immediately.',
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
	 * Read safe TieLabs theme options.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_get_options( array $args ): array {
		$all  = (array) get_option( 'tie_options', [] );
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
	 * Update a single safe TieLabs theme option.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_option( array $args ) {
		$key = sanitize_key( (string) ( $args['key'] ?? '' ) );
		if ( '' === $key || in_array( $key, self::BLOCKED_KEYS, true ) ) {
			return new \WP_Error( 'wp_mcp_jannah_key_forbidden', __( 'This Jannah option key cannot be modified via MCP.', 'rickmcp' ) );
		}

		$all = (array) get_option( 'tie_options', [] );
		$val = $args['value'];
		if ( is_string( $val ) ) {
			$val = sanitize_text_field( $val );
		}
		$all[ $key ] = $val;

		update_option( 'tie_options', $all );

		return [
			'key'     => $key,
			'value'   => $val,
			'updated' => true,
		];
	}

	/**
	 * Read post-level Jannah settings.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_post_options( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		$raw_options = get_post_meta( $post_id, 'tie_post_options', true );
		$options     = is_array( $raw_options ) ? $raw_options : [];

		// Merge individual post meta if present.
		foreach ( self::ALLOWED_POST_OPTION_KEYS as $meta_key ) {
			$indiv_val = get_post_meta( $post_id, $meta_key, true );
			if ( '' !== $indiv_val && false !== $indiv_val && ! isset( $options[ $meta_key ] ) ) {
				$options[ $meta_key ] = $indiv_val;
			}
		}

		return [
			'post_id' => $post_id,
			'jannah'  => $options,
		];
	}

	/**
	 * Update post-level Jannah settings.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_post_options( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		$inputs      = (array) ( $args['options'] ?? [] );
		$raw_options = get_post_meta( $post_id, 'tie_post_options', true );
		$options     = is_array( $raw_options ) ? $raw_options : [];
		$updated     = [];

		foreach ( $inputs as $k => $v ) {
			$k = sanitize_key( (string) $k );
			if ( ! in_array( $k, self::ALLOWED_POST_OPTION_KEYS, true ) ) {
				continue;
			}
			$clean_v = is_string( $v ) ? sanitize_text_field( $v ) : $v;

			$options[ $k ] = $clean_v;
			// Also sync specific individual meta keys.
			update_post_meta( $post_id, $k, $clean_v );
			$updated[] = $k;
		}

		update_post_meta( $post_id, 'tie_post_options', $options );

		return [
			'post_id'      => $post_id,
			'updated_keys' => $updated,
			'updated'      => true,
		];
	}

	/**
	 * Get Taqyeem review box details on a post.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_post_reviews( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		$criteria = get_post_meta( $post_id, 'taq_review_criteria', true );
		$pros     = get_post_meta( $post_id, 'taq_review_pros', true );
		$cons     = get_post_meta( $post_id, 'taq_review_cons', true );

		return [
			'post_id'  => $post_id,
			'title'    => (string) get_post_meta( $post_id, 'taq_review_title', true ),
			'summary'  => (string) get_post_meta( $post_id, 'taq_review_summary', true ),
			'style'    => (string) get_post_meta( $post_id, 'taq_review_style', true ) ?: 'points',
			'position' => (string) get_post_meta( $post_id, 'taq_review_position', true ) ?: 'bottom',
			'total'    => (float) get_post_meta( $post_id, 'taq_review_total', true ),
			'criteria' => is_array( $criteria ) ? $criteria : [],
			'pros'     => is_array( $pros ) ? $pros : [],
			'cons'     => is_array( $cons ) ? $cons : [],
		];
	}

	/**
	 * Update Taqyeem review box on a post.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_post_reviews( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		if ( isset( $args['title'] ) ) {
			update_post_meta( $post_id, 'taq_review_title', sanitize_text_field( (string) $args['title'] ) );
		}
		if ( isset( $args['summary'] ) ) {
			update_post_meta( $post_id, 'taq_review_summary', sanitize_textarea_field( (string) $args['summary'] ) );
		}
		if ( isset( $args['style'] ) && in_array( $args['style'], [ 'points', 'percentage', 'stars' ], true ) ) {
			update_post_meta( $post_id, 'taq_review_style', sanitize_key( $args['style'] ) );
		}
		if ( isset( $args['position'] ) && in_array( $args['position'], [ 'top', 'bottom', 'both', 'custom' ], true ) ) {
			update_post_meta( $post_id, 'taq_review_position', sanitize_key( $args['position'] ) );
		}

		$criteria_clean = [];
		$total_score    = 0.0;

		if ( isset( $args['criteria'] ) && is_array( $args['criteria'] ) ) {
			foreach ( $args['criteria'] as $item ) {
				if ( ! is_array( $item ) || empty( $item['text'] ) ) {
					continue;
				}
				$score = max( 0, (float) ( $item['score'] ?? 0 ) );
				$criteria_clean[] = [
					'text'  => sanitize_text_field( (string) $item['text'] ),
					'score' => $score,
				];
				$total_score += $score;
			}
			update_post_meta( $post_id, 'taq_review_criteria', $criteria_clean );

			$count = count( $criteria_clean );
			if ( $count > 0 ) {
				$average = round( $total_score / $count, 1 );
				update_post_meta( $post_id, 'taq_review_total', $average );
			}
		}

		if ( isset( $args['pros'] ) && is_array( $args['pros'] ) ) {
			$clean_pros = array_map( 'sanitize_text_field', $args['pros'] );
			update_post_meta( $post_id, 'taq_review_pros', array_values( array_filter( $clean_pros ) ) );
		}
		if ( isset( $args['cons'] ) && is_array( $args['cons'] ) ) {
			$clean_cons = array_map( 'sanitize_text_field', $args['cons'] );
			update_post_meta( $post_id, 'taq_review_cons', array_values( array_filter( $clean_cons ) ) );
		}

		return [
			'post_id' => $post_id,
			'updated' => true,
		];
	}

	/**
	 * Inspect configured Jannah advertising spaces.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_get_ad_blocks(): array {
		$options = (array) get_option( 'tie_options', [] );
		$slots   = [];

		foreach ( self::AD_SLOTS as $slot_id => $name ) {
			$slot_data = $options[ $slot_id ] ?? [];
			$is_active = ! empty( $options[ $slot_id . '_active' ] ) || ! empty( $slot_data['active'] );

			$slots[ $slot_id ] = [
				'name'     => $name,
				'active'   => (bool) $is_active,
				'img_url'  => (string) ( $slot_data['img'] ?? '' ),
				'url'      => (string) ( $slot_data['url'] ?? '' ),
				'alt'      => (string) ( $slot_data['alt'] ?? '' ),
				'nofollow' => ! empty( $slot_data['nofollow'] ),
			];
		}

		return [
			'slots' => $slots,
		];
	}

	/**
	 * Update an advertising space in tie_options.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_ad_block( array $args ) {
		$slot_id = sanitize_key( (string) ( $args['slot_id'] ?? '' ) );
		if ( ! array_key_exists( $slot_id, self::AD_SLOTS ) ) {
			return new \WP_Error( 'wp_mcp_jannah_invalid_slot', __( 'Invalid Jannah ad slot ID.', 'rickmcp' ) );
		}

		$options   = (array) get_option( 'tie_options', [] );
		$slot_data = is_array( $options[ $slot_id ] ?? null ) ? $options[ $slot_id ] : [];

		if ( isset( $args['active'] ) ) {
			$options[ $slot_id . '_active' ] = ! empty( $args['active'] ) ? 'yes' : 'no';
			$slot_data['active']             = ! empty( $args['active'] );
		}
		if ( isset( $args['img_url'] ) ) {
			$slot_data['img'] = esc_url_raw( (string) $args['img_url'] );
		}
		if ( isset( $args['url'] ) ) {
			$slot_data['url'] = esc_url_raw( (string) $args['url'] );
		}
		if ( isset( $args['alt'] ) ) {
			$slot_data['alt'] = sanitize_text_field( (string) $args['alt'] );
		}
		if ( isset( $args['nofollow'] ) ) {
			$slot_data['nofollow'] = ! empty( $args['nofollow'] );
		}

		$options[ $slot_id ] = $slot_data;
		update_option( 'tie_options', $options );

		return [
			'slot_id' => $slot_id,
			'slot'    => $slot_data,
			'updated' => true,
		];
	}

	/**
	 * Clear TieLabs transient cache and CSS.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_clear_cache(): array {
		if ( class_exists( '\TIELABS_HELPER' ) && method_exists( '\TIELABS_HELPER', 'clear_transients' ) ) {
			\TIELABS_HELPER::clear_transients();
		}

		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( 'tie_cache_css' );
			delete_transient( 'tie_weather_data' );
			delete_transient( 'tie_twitter_data' );
		}

		return [
			'cleared'   => true,
			'timestamp' => gmdate( 'Y-m-d H:i:s' ),
		];
	}
}
