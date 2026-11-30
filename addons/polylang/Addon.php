<?php
/**
 * RickMCP Add-on: Polylang Multilingual.
 *
 * @package WpMcp\Addons\Packages\Polylang
 */

namespace WpMcp\Addons\Packages\Polylang;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Polylang languages and post/product translation mappings.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'polylang';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'POLYLANG_VERSION' ) || function_exists( 'pll_languages_list' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_polylang_list_languages',
			[
				'module'      => 'addons',
				'title'       => 'Polylang: List Languages',
				'description' => 'List configured Polylang language slugs, locales, and default language.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_languages' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_polylang_get_translations',
			[
				'module'      => 'addons',
				'title'       => 'Polylang: Get Post Translations',
				'description' => 'Retrieve current language and linked translation post IDs for any post, page, or product.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_translations' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_polylang_link_translations',
			[
				'module'      => 'addons',
				'title'       => 'Polylang: Link Translated Posts',
				'description' => 'Assign language slugs and link translated post IDs together (e.g. {"en": 12, "fa": 18}).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'translations' ],
					'properties' => [
						'translations' => [ 'type' => 'object', 'description' => 'Map of lang_slug => post_id' ],
					],
				],
				'callback'    => [ $this, 'tool_link_translations' ],
			]
		);
	}

	/**
	 * List Polylang languages.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_languages(): array {
		$slugs   = function_exists( 'pll_languages_list' ) ? pll_languages_list() : [];
		$default = function_exists( 'pll_default_language' ) ? pll_default_language() : '';

		return [
			'default_language' => $default,
			'languages'        => $slugs,
		];
	}

	/**
	 * Get translations for a post.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_get_translations( array $args ): array {
		$post_id = absint( $args['post_id'] ?? 0 );
		return [
			'post_id'      => $post_id,
			'language'     => function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post_id ) : '',
			'translations' => function_exists( 'pll_get_post_translations' ) ? pll_get_post_translations( $post_id ) : [],
		];
	}

	/**
	 * Link translations across languages.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_link_translations( array $args ) {
		$map = is_array( $args['translations'] ?? null ) ? $args['translations'] : [];
		if ( count( $map ) < 2 ) {
			return new \WP_Error( 'wp_mcp_polylang_min_two', __( 'Provide at least two language => post_id entries to link.', 'rickmcp' ) );
		}

		$clean = [];
		foreach ( $map as $lang => $pid ) {
			$clean_lang = sanitize_key( (string) $lang );
			$clean_pid  = absint( $pid );
			if ( '' !== $clean_lang && $clean_pid > 0 ) {
				$clean[ $clean_lang ] = $clean_pid;
				if ( function_exists( 'pll_set_post_language' ) ) {
					pll_set_post_language( $clean_pid, $clean_lang );
				}
			}
		}

		if ( function_exists( 'pll_save_post_translations' ) ) {
			pll_save_post_translations( $clean );
		}

		return [
			'linked'       => true,
			'translations' => $clean,
		];
	}
}
