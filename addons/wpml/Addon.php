<?php
/**
 * RickMCP Add-on: WPML Multilingual.
 *
 * @package WpMcp\Addons\Packages\Wpml
 */

namespace WpMcp\Addons\Packages\Wpml;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes WPML languages and post translation lookup via official WPML filters.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'wpml';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'ICL_SITEPRESS_VERSION' ) || class_exists( 'SitePress' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_wpml_list_languages',
			[
				'module'      => 'addons',
				'title'       => 'WPML: List Active Languages',
				'description' => 'List configured WPML active languages, locales, and default language.',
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
			'wp_mcp_wpml_get_post_translations',
			[
				'module'      => 'addons',
				'title'       => 'WPML: Get Post Translation Details',
				'description' => 'Retrieve WPML language code, TRID, and translated post IDs for any post.',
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
	}

	/**
	 * List active WPML languages.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_languages(): array {
		$langs   = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );
		$default = apply_filters( 'wpml_default_language', null );
		return [
			'default_language' => $default,
			'languages'        => is_array( $langs ) ? $langs : [],
		];
	}

	/**
	 * Get translation group details for a post.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_get_translations( array $args ): array {
		$pid     = absint( $args['post_id'] ?? 0 );
		$pt      = get_post_type( $pid ) ?: 'post';
		$details = apply_filters( 'wpml_post_language_details', null, $pid );
		$trid    = apply_filters( 'wpml_element_trid', null, $pid, 'post_' . $pt );
		$trans   = $trid ? apply_filters( 'wpml_get_element_translations', null, $trid, 'post_' . $pt ) : [];

		return [
			'post_id'      => $pid,
			'language'     => is_array( $details ) ? $details : [],
			'trid'         => $trid,
			'translations' => is_array( $trans ) ? $trans : [],
		];
	}
}
