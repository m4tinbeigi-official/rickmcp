<?php
/**
 * SEO Plugins (Yoast SEO, Rank Math, AIOSEO) & Custom/ACF Meta Module.
 *
 * @package WpMcp\Modules
 */

namespace WpMcp\Modules;

use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides unified read/write access to SEO metadata and safe custom post meta fields.
 */
class SeoModule implements ModuleInterface {

	private const YOAST_KEYS = [
		'seo_title'        => '_yoast_wpseo_title',
		'meta_description' => '_yoast_wpseo_metadesc',
		'focus_keyword'    => '_yoast_wpseo_focuskw',
		'canonical_url'    => '_yoast_wpseo_canonical',
		'noindex'          => '_yoast_wpseo_meta-robots-noindex',
	];

	private const RANKMATH_KEYS = [
		'seo_title'        => 'rank_math_title',
		'meta_description' => 'rank_math_description',
		'focus_keyword'    => 'rank_math_focus_keyword',
		'canonical_url'    => 'rank_math_canonical_url',
	];

	public function get_id(): string {
		return 'seo';
	}

	public function is_available(): bool {
		return true;
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_get_seo_meta',
			[
				'module'      => $this->get_id(),
				'title'       => 'Get SEO & Custom Fields Metadata',
				'description' => 'Read Yoast SEO, Rank Math, and ACF/custom post metadata for any post, page, or product.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id'     => [ 'type' => 'integer' ],
						'custom_keys' => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
					],
				],
				'callback'    => [ $this, 'tool_get_seo_meta' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_update_seo_meta',
			[
				'module'      => $this->get_id(),
				'title'       => 'Update SEO & Custom Fields Metadata',
				'description' => 'Update SEO title, meta description, focus keyword, canonical URL, or custom/ACF meta keys with snapshot rollback.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => function ( array $args ): array {
					$provider_keys = array_values( $this->active_key_map() );
					$custom_keys   = array_keys( is_array( $args['custom_meta'] ?? null ) ? $args['custom_meta'] : [] );
					return [
						'type'    => 'post_meta',
						'id'      => absint( $args['post_id'] ?? 0 ),
						'context' => [ 'keys' => array_merge( $provider_keys, $custom_keys ) ],
					];
				},
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id'          => [ 'type' => 'integer' ],
						'seo_title'        => [ 'type' => 'string' ],
						'meta_description' => [ 'type' => 'string' ],
						'focus_keyword'    => [ 'type' => 'string' ],
						'canonical_url'    => [ 'type' => 'string' ],
						'noindex'          => [ 'type' => 'boolean' ],
						'custom_meta'      => [ 'type' => 'object', 'description' => 'Key-value custom post meta (excluding protected internal keys).' ],
					],
				],
				'callback'    => [ $this, 'tool_update_seo_meta' ],
			]
		);
	}

	/**
	 * Read SEO & custom metadata for a post.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_seo_meta( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		$provider = $this->detect_seo_provider();
		$map      = $this->active_key_map();
		$seo      = [];

		foreach ( $map as $logical => $meta_key ) {
			$seo[ $logical ] = get_post_meta( $post_id, $meta_key, true );
		}

		$custom = [];
		if ( ! empty( $args['custom_keys'] ) && is_array( $args['custom_keys'] ) ) {
			foreach ( $args['custom_keys'] as $key ) {
				$clean_key = sanitize_key( (string) $key );
				if ( '' !== $clean_key && ! $this->is_protected_meta_key( $clean_key ) ) {
					$custom[ $clean_key ] = get_post_meta( $post_id, $clean_key, true );
				}
			}
		}

		if ( function_exists( 'get_fields' ) ) {
			$acf = get_fields( $post_id );
			if ( is_array( $acf ) ) {
				$custom['acf_fields'] = $acf;
			}
		}

		return [
			'post_id'     => $post_id,
			'provider'    => $provider,
			'seo'         => $seo,
			'custom_meta' => $custom,
		];
	}

	/**
	 * Update SEO & custom metadata for a post.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_seo_meta( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		if ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Post not found or permission denied.', 'rickmcp' ) );
		}

		$provider = $this->detect_seo_provider();
		$map      = $this->active_key_map();
		$updated  = [];

		foreach ( [ 'seo_title', 'meta_description', 'focus_keyword', 'canonical_url' ] as $field ) {
			if ( isset( $args[ $field ] ) && isset( $map[ $field ] ) ) {
				$val = ( 'canonical_url' === $field )
					? esc_url_raw( (string) $args[ $field ] )
					: sanitize_text_field( (string) $args[ $field ] );
				update_post_meta( $post_id, $map[ $field ], $val );
				$updated[ $field ] = $val;
			}
		}

		if ( isset( $args['noindex'] ) ) {
			if ( 'yoast' === $provider ) {
				update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', ! empty( $args['noindex'] ) ? '1' : '0' );
			} elseif ( 'rankmath' === $provider ) {
				update_post_meta( $post_id, 'rank_math_robots', ! empty( $args['noindex'] ) ? [ 'noindex' ] : [ 'index' ] );
			}
			$updated['noindex'] = ! empty( $args['noindex'] );
		}

		if ( ! empty( $args['custom_meta'] ) && is_array( $args['custom_meta'] ) ) {
			foreach ( $args['custom_meta'] as $key => $value ) {
				$clean_key = sanitize_key( (string) $key );
				if ( '' === $clean_key || $this->is_protected_meta_key( $clean_key ) ) {
					continue;
				}
				if ( function_exists( 'update_field' ) ) {
					update_field( $clean_key, is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $value, $post_id );
				} else {
					update_post_meta( $post_id, $clean_key, is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $value );
				}
				$updated['custom_meta'][ $clean_key ] = true;
			}
		}

		return [
			'post_id'  => $post_id,
			'provider' => $provider,
			'updated'  => $updated,
		];
	}

	private function detect_seo_provider(): string {
		if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Meta' ) ) {
			return 'yoast';
		}
		return 'yoast';
	}

	/**
	 * @return array<string, string>
	 */
	private function active_key_map(): array {
		return 'rankmath' === $this->detect_seo_provider() ? self::RANKMATH_KEYS : self::YOAST_KEYS;
	}

	private function is_protected_meta_key( string $key ): bool {
		return 0 === strpos( $key, '_wp_' ) || 0 === strpos( $key, 'wp_mcp_' );
	}
}
