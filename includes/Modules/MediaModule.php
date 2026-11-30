<?php
/**
 * Media Library & SSRF-Safe Remote Image Sideload Module.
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
 * Manages WordPress media items, Alt Text SEO metadata, and safe URL sideloading.
 */
class MediaModule implements ModuleInterface {

	public function get_id(): string {
		return 'media';
	}

	public function is_available(): bool {
		return true;
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_list_media',
			[
				'module'      => $this->get_id(),
				'title'       => 'List Media Library Assets',
				'description' => 'Search WordPress Media Library items including missing Alt Text filters.',
				'capability'  => 'upload_files',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'search'           => [ 'type' => 'string' ],
						'missing_alt_only' => [ 'type' => 'boolean', 'default' => false ],
						'per_page'         => [ 'type' => 'integer', 'default' => 25, 'maximum' => 100 ],
					],
				],
				'callback'    => [ $this, 'tool_list_media' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_upload_media_from_url',
			[
				'module'      => $this->get_id(),
				'title'       => 'Upload Media from Public URL',
				'description' => 'Safely download an image from a public HTTP/HTTPS URL (SSRF-guarded) into WordPress Media Library.',
				'capability'  => 'upload_files',
				'risk_tier'   => 'standard',
				'annotations' => [ 'openWorldHint' => true ],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'url' ],
					'properties' => [
						'url'      => [ 'type' => 'string' ],
						'title'    => [ 'type' => 'string' ],
						'alt_text' => [ 'type' => 'string' ],
						'post_id'  => [ 'type' => 'integer', 'default' => 0 ],
					],
				],
				'callback'    => [ $this, 'tool_upload_media_from_url' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_update_media_meta',
			[
				'module'      => $this->get_id(),
				'title'       => 'Update Media Title & Alt Text',
				'description' => 'Update attachment title, caption, description, and Alt Text for accessibility and SEO.',
				'capability'  => 'upload_files',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [
					'type'    => 'post_meta',
					'id'      => absint( $args['attachment_id'] ?? 0 ),
					'context' => [ 'keys' => [ '_wp_attachment_image_alt' ] ],
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'attachment_id' ],
					'properties' => [
						'attachment_id' => [ 'type' => 'integer' ],
						'title'         => [ 'type' => 'string' ],
						'alt_text'      => [ 'type' => 'string' ],
						'caption'       => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_update_media_meta' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_upload_media_base64',
			[
				'module'      => $this->get_id(),
				'title'       => 'Upload Image from Base64 Payload',
				'description' => 'Upload a validated raster image (PNG/JPG/GIF/WebP) from base64 data directly into WordPress Media Library.',
				'capability'  => 'upload_files',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'filename', 'data_base64' ],
					'properties' => [
						'filename'    => [ 'type' => 'string' ],
						'data_base64' => [ 'type' => 'string' ],
						'title'       => [ 'type' => 'string' ],
						'alt_text'    => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_upload_media_base64' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_bulk_audit_alt_text',
			[
				'module'      => $this->get_id(),
				'title'       => 'Bulk Update Media Alt Texts',
				'description' => 'Batch-update Alt Text on multiple attachment IDs for SEO & accessibility.',
				'capability'  => 'upload_files',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'items' ],
					'properties' => [
						'items' => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'required'   => [ 'attachment_id', 'alt_text' ],
								'properties' => [
									'attachment_id' => [ 'type' => 'integer' ],
									'alt_text'      => [ 'type' => 'string' ],
								],
							],
						],
					],
				],
				'callback'    => [ $this, 'tool_bulk_audit_alt_text' ],
			]
		);
	}

	/**
	 * List media attachments.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_media( array $args ): array {
		$query_args = [
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => max( 1, min( 100, absint( $args['per_page'] ?? 25 ) ) ),
		];

		if ( ! empty( $args['search'] ) ) {
			$query_args['s'] = sanitize_text_field( (string) $args['search'] );
		}

		if ( ! empty( $args['missing_alt_only'] ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Intentional bounded query for attachments missing alt text.
			$query_args['meta_query'] = [
				'relation' => 'OR',
				[
					'key'     => '_wp_attachment_image_alt',
					'compare' => 'NOT EXISTS',
				],
				[
					'key'   => '_wp_attachment_image_alt',
					'value' => '',
				],
			];
		}

		$query = new \WP_Query( $query_args );
		$items = [];

		foreach ( $query->posts as $att ) {
			if ( ! $att instanceof \WP_Post ) {
				continue;
			}
			$items[] = [
				'id'       => (int) $att->ID,
				'title'    => $att->post_title,
				'mime'     => $att->post_mime_type,
				'url'      => wp_get_attachment_url( $att->ID ),
				'alt_text' => (string) get_post_meta( $att->ID, '_wp_attachment_image_alt', true ),
			];
		}

		return [ 'items' => $items ];
	}

	/**
	 * Download and sideload a remote image URL with strict SSRF protection.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_upload_media_from_url( array $args ) {
		$url   = esc_url_raw( (string) ( $args['url'] ?? '' ) );
		$valid = Guard::validate_remote_url( $url );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		if ( ! function_exists( 'media_sideload_image' ) && defined( 'ABSPATH' ) ) {
			if ( file_exists( ABSPATH . 'wp-admin/includes/media.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
		}

		$post_id = absint( $args['post_id'] ?? 0 );
		$title   = sanitize_text_field( (string) ( $args['title'] ?? '' ) );

		$att_id = media_sideload_image( $url, $post_id, $title, 'id' );
		if ( is_wp_error( $att_id ) ) {
			return $att_id;
		}

		if ( ! empty( $args['alt_text'] ) ) {
			update_post_meta( (int) $att_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $args['alt_text'] ) );
		}

		return [
			'id'  => (int) $att_id,
			'url' => wp_get_attachment_url( (int) $att_id ),
		];
	}

	/**
	 * Update attachment metadata.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_media_meta( array $args ) {
		$att_id = absint( $args['attachment_id'] ?? 0 );
		$post   = get_post( $att_id );

		if ( ! $post instanceof \WP_Post || 'attachment' !== $post->post_type ) {
			return new \WP_Error( 'wp_mcp_media_not_found', __( 'Attachment not found.', 'rickmcp' ) );
		}

		$update = [ 'ID' => $att_id ];
		if ( isset( $args['title'] ) ) {
			$update['post_title'] = sanitize_text_field( (string) $args['title'] );
		}
		if ( isset( $args['caption'] ) ) {
			$update['post_excerpt'] = sanitize_textarea_field( (string) $args['caption'] );
		}

		if ( count( $update ) > 1 ) {
			wp_update_post( wp_slash( $update ) );
		}

		if ( isset( $args['alt_text'] ) ) {
			update_post_meta( $att_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $args['alt_text'] ) );
		}

		return [
			'id'       => $att_id,
			'updated'  => true,
			'alt_text' => (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true ),
		];
	}

	/**
	 * Upload an image from validated Base64 bytes (strictly allows PNG/JPEG/GIF/WebP).
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_upload_media_base64( array $args ) {
		$raw_b64 = (string) ( $args['data_base64'] ?? '' );
		if ( false !== strpos( $raw_b64, ',' ) ) {
			[ , $raw_b64 ] = explode( ',', $raw_b64, 2 );
		}

		$bytes = base64_decode( $raw_b64, true );
		if ( ! is_string( $bytes ) || '' === $bytes ) {
			return new \WP_Error( 'wp_mcp_invalid_base64', __( 'Invalid base64 image data.', 'rickmcp' ) );
		}

		$settings = \WpMcp\Plugin::get_settings();
		$max_mb   = max( 1, (int) ( $settings['max_upload_size_mb'] ?? 10 ) );
		if ( strlen( $bytes ) > ( $max_mb * 1024 * 1024 ) ) {
			return new \WP_Error(
				'wp_mcp_file_too_large',
				sprintf(
					/* translators: %d: maximum file size in megabytes */
					__( 'Upload exceeds maximum allowed size of %d MB.', 'rickmcp' ),
					$max_mb
				)
			);
		}

		$info    = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$allowed = [
			'image/png'  => 'png',
			'image/jpeg' => 'jpg',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		];

		if ( ! is_array( $info ) || empty( $info['mime'] ) || ! isset( $allowed[ $info['mime'] ] ) ) {
			return new \WP_Error( 'wp_mcp_invalid_image_type', __( 'Only validated PNG, JPEG, GIF, or WebP raster images are allowed.', 'rickmcp' ) );
		}

		$allowed_mimes_str  = (string) ( $settings['allowed_mime_types'] ?? 'image/jpeg,image/png,image/webp,image/gif' );
		$allowed_mimes_list = array_values( array_filter( array_map( 'trim', explode( ',', $allowed_mimes_str ) ) ) );
		if ( ! empty( $allowed_mimes_list ) && ! in_array( $info['mime'], $allowed_mimes_list, true ) ) {
			return new \WP_Error(
				'wp_mcp_mime_not_allowed',
				sprintf(
					/* translators: %s: MIME type */
					__( 'MIME type "%s" is not permitted by RickMCP media upload settings.', 'rickmcp' ),
					$info['mime']
				)
			);
		}

		$ext      = $allowed[ $info['mime'] ];
		$base     = sanitize_file_name( pathinfo( (string) ( $args['filename'] ?? 'image' ), PATHINFO_FILENAME ) ) ?: 'wp-mcp-upload';
		$filename = $base . '.' . $ext;
		$upload   = function_exists( 'wp_upload_bits' ) ? wp_upload_bits( $filename, null, $bytes ) : [ 'error' => 'wp_upload_bits unavailable' ];

		if ( ! empty( $upload['error'] ) ) {
			return new \WP_Error( 'wp_mcp_upload_failed', (string) $upload['error'] );
		}

		$att_id = wp_insert_attachment(
			[
				'post_mime_type' => $info['mime'],
				'post_title'     => sanitize_text_field( (string) ( $args['title'] ?? $base ) ),
				'post_status'    => 'inherit',
			],
			$upload['file']
		);

		if ( is_wp_error( $att_id ) ) {
			return $att_id;
		}

		if ( ! empty( $args['alt_text'] ) ) {
			update_post_meta( (int) $att_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $args['alt_text'] ) );
		}

		return [
			'id'   => (int) $att_id,
			'url'  => $upload['url'] ?? '',
			'mime' => $info['mime'],
		];
	}

	/**
	 * Batch update Alt Text across attachments.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_bulk_audit_alt_text( array $args ): array {
		$items   = is_array( $args['items'] ?? null ) ? $args['items'] : [];
		$updated = [];

		foreach ( $items as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$aid = absint( $row['attachment_id'] ?? 0 );
			$alt = sanitize_text_field( (string) ( $row['alt_text'] ?? '' ) );
			if ( $aid > 0 && '' !== $alt && get_post( $aid ) ) {
				update_post_meta( $aid, '_wp_attachment_image_alt', $alt );
				$updated[] = $aid;
			}
		}

		return [
			'updated_count' => count( $updated ),
			'updated_ids'   => $updated,
		];
	}
}
