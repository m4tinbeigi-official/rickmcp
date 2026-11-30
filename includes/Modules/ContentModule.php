<?php
/**
 * Content, Gutenberg Block, Taxonomy, Revision, and Comment Management Module.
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
 * Provides comprehensive WordPress content management via MCP.
 */
class ContentModule implements ModuleInterface {

	public function get_id(): string {
		return 'content';
	}

	public function is_available(): bool {
		return true;
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_list_posts',
			[
				'module'      => $this->get_id(),
				'title'       => 'List Posts, Pages & CPTs',
				'description' => 'Search and filter posts, pages, or any Custom Post Type by status, keyword, author, or taxonomy.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_type' => [ 'type' => 'string', 'default' => 'post' ],
						'status'    => [ 'type' => 'string', 'default' => 'any' ],
						'search'    => [ 'type' => 'string' ],
						'per_page'  => [ 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ],
						'page'      => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1 ],
					],
				],
				'callback'    => [ $this, 'tool_list_posts' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_get_post',
			[
				'module'      => $this->get_id(),
				'title'       => 'Get Post Details & Blocks',
				'description' => 'Retrieve full post content, parsed Gutenberg blocks, terms, featured image, and permalink.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_post' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_create_post',
			[
				'module'      => $this->get_id(),
				'title'       => 'Create Post, Page or CPT',
				'description' => 'Create a post, page, or Custom Post Type with HTML or structured Gutenberg blocks, taxonomies, and excerpt.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'title' ],
					'properties' => [
						'title'             => [ 'type' => 'string' ],
						'content'           => [ 'type' => 'string', 'description' => 'HTML or Gutenberg block markup.' ],
						'blocks'            => [ 'type' => 'array', 'description' => 'Optional structured blocks [{blockName, attrs, innerHTML}].' ],
						'excerpt'           => [ 'type' => 'string' ],
						'post_type'         => [ 'type' => 'string', 'default' => 'post' ],
						'status'            => [ 'type' => 'string', 'default' => 'draft' ],
						'slug'              => [ 'type' => 'string' ],
						'categories'        => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
						'tags'              => [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ],
						'featured_media_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_create_post' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_update_post',
			[
				'module'      => $this->get_id(),
				'title'       => 'Update Post, Page or CPT',
				'description' => 'Update an existing post, page, or CPT while automatically recording a rollback snapshot.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [
					'type' => 'post',
					'id'   => absint( $args['post_id'] ?? 0 ),
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id'           => [ 'type' => 'integer' ],
						'title'             => [ 'type' => 'string' ],
						'content'           => [ 'type' => 'string' ],
						'blocks'            => [ 'type' => 'array' ],
						'excerpt'           => [ 'type' => 'string' ],
						'status'            => [ 'type' => 'string' ],
						'slug'              => [ 'type' => 'string' ],
						'featured_media_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_update_post' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_delete_post',
			[
				'module'      => $this->get_id(),
				'title'       => 'Trash or Delete Post',
				'description' => 'Move a post/page to trash or permanently delete it (permanent delete requires dry_run confirmation).',
				'capability'  => 'delete_posts',
				'risk_tier'   => 'bulk',
				'snapshot'    => static fn( array $args ): array => [
					'type' => 'post',
					'id'   => absint( $args['post_id'] ?? 0 ),
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id'            => [ 'type' => 'integer' ],
						'force_delete'       => [ 'type' => 'boolean', 'default' => false ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_delete_post' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_bulk_update_posts',
			[
				'module'      => $this->get_id(),
				'title'       => 'Bulk Update Posts Status/Category',
				'description' => 'Safely update status or assign category across multiple posts with two-phase dry_run preview.',
				'capability'  => 'edit_others_posts',
				'risk_tier'   => 'bulk',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_ids' ],
					'properties' => [
						'post_ids'           => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
						'new_status'         => [ 'type' => 'string' ],
						'add_category_id'    => [ 'type' => 'integer' ],
						'dry_run'            => [ 'type' => 'boolean', 'default' => true ],
						'confirmation_token' => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_bulk_update_posts' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_manage_taxonomies',
			[
				'module'      => $this->get_id(),
				'title'       => 'Manage Taxonomies & Terms',
				'description' => 'List or create terms in categories, tags, product_cat, or custom taxonomies.',
				'capability'  => 'manage_categories',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'action', 'taxonomy' ],
					'properties' => [
						'action'      => [ 'type' => 'string', 'enum' => [ 'list', 'create' ] ],
						'taxonomy'    => [ 'type' => 'string', 'default' => 'category' ],
						'name'        => [ 'type' => 'string' ],
						'slug'        => [ 'type' => 'string' ],
						'description' => [ 'type' => 'string' ],
						'parent_id'   => [ 'type' => 'integer', 'default' => 0 ],
					],
				],
				'callback'    => [ $this, 'tool_manage_taxonomies' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_moderate_comments',
			[
				'module'      => $this->get_id(),
				'title'       => 'List & Moderate Comments',
				'description' => 'List pending/approved comments, change status (approve, hold, spam, trash), or post an official reply.',
				'capability'  => 'moderate_comments',
				'risk_tier'   => 'standard',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'action' ],
					'properties' => [
						'action'     => [ 'type' => 'string', 'enum' => [ 'list', 'set_status', 'reply' ] ],
						'comment_id' => [ 'type' => 'integer' ],
						'status'     => [ 'type' => 'string', 'enum' => [ 'approve', 'hold', 'spam', 'trash' ] ],
						'reply_text' => [ 'type' => 'string' ],
						'per_page'   => [ 'type' => 'integer', 'default' => 20 ],
					],
				],
				'callback'    => [ $this, 'tool_moderate_comments' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_list_revisions',
			[
				'module'      => $this->get_id(),
				'title'       => 'List Post Revisions',
				'description' => 'Inspect saved revision history for any post or page.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_list_revisions' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_set_post_featured_image',
			[
				'module'      => $this->get_id(),
				'title'       => 'Set or Remove Post Featured Image',
				'description' => 'Assign an attachment ID as featured image (thumbnail) or remove thumbnail from a post.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): array => [
					'type' => 'post',
					'id'   => absint( $args['post_id'] ?? 0 ),
				],
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'post_id' ],
					'properties' => [
						'post_id'  => [ 'type' => 'integer' ],
						'media_id' => [ 'type' => 'integer', 'description' => 'Attachment ID to set, or 0/omit if remove=true.' ],
						'remove'   => [ 'type' => 'boolean', 'default' => false, 'description' => 'Set to true to remove featured image.' ],
					],
				],
				'callback'    => [ $this, 'tool_set_featured_image' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_restore_revision',
			[
				'module'      => $this->get_id(),
				'title'       => 'Restore Post Revision',
				'description' => 'Restore a post or page to a previous WordPress revision ID (captures pre-restore snapshot).',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'high',
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false ],
				'snapshot'    => static function ( array $args ): array {
					$rev = function_exists( 'wp_get_post_revision' ) ? wp_get_post_revision( absint( $args['revision_id'] ?? 0 ) ) : null;
					return [
						'type' => 'post',
						'id'   => $rev ? (int) $rev->post_parent : 0,
					];
				},
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'revision_id' ],
					'properties' => [
						'revision_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_restore_revision' ],
			]
		);

		$registry->register_resource_template(
			'wordpress://posts/{id}',
			[
				'module'      => $this->get_id(),
				'name'        => 'WordPress Post by ID',
				'description' => 'Retrieve full content, Gutenberg blocks, and metadata for a specific post by ID.',
				'mimeType'    => 'application/json',
				'capability'  => 'edit_posts',
				'callback'    => function ( array $params ) {
					$post_id = absint( $params['id'] ?? 0 );
					return $this->tool_get_post( [ 'post_id' => $post_id ] );
				},
			]
		);

		$registry->register_prompt(
			'seo_content_audit',
			[
				'description' => 'Audit recent WordPress posts for content gaps, readability, and missing SEO metadata.',
				'arguments'   => [
					[ 'name' => 'post_type', 'description' => 'Target post type (default post)', 'required' => false ],
				],
				'callback'    => static function ( array $args ): array {
					$pt = sanitize_key( (string) ( $args['post_type'] ?? 'post' ) ) ?: 'post';
					return [
						[
							'role'    => 'user',
							'content' => [
								'type' => 'text',
								'text' => sprintf(
									'Use wp_mcp_list_posts (post_type="%s") and wp_mcp_get_seo_meta to audit published content. Summarize missing SEO titles, meta descriptions, thin content, and propose concrete improvements.',
									$pt
								),
							],
						],
					];
				},
			]
		);
	}

	/**
	 * List posts, pages, or custom post types.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_posts( array $args ) {
		$post_type = sanitize_key( (string) ( $args['post_type'] ?? 'post' ) );
		if ( ! Guard::is_post_type_allowed( $post_type ) ) {
			return new \WP_Error( 'wp_mcp_post_type_forbidden', __( 'Access to this post type is blocked by allowed_post_types policy.', 'rickmcp' ) );
		}
		$status    = sanitize_key( (string) ( $args['status'] ?? 'any' ) );
		$per_page  = max( 1, min( 100, absint( $args['per_page'] ?? 20 ) ) );
		$page      = max( 1, absint( $args['page'] ?? 1 ) );

		$query_args = [
			'post_type'      => $post_type,
			'post_status'    => $status,
			'posts_per_page' => $per_page,
			'paged'          => $page,
		];

		if ( ! empty( $args['search'] ) ) {
			$query_args['s'] = sanitize_text_field( (string) $args['search'] );
		}

		$query = new \WP_Query( $query_args );
		$items = [];

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$items[] = [
				'id'        => (int) $post->ID,
				'title'     => $post->post_title,
				'slug'      => $post->post_name,
				'post_type' => $post->post_type,
				'status'    => $post->post_status,
				'date'      => $post->post_date_gmt,
				'permalink' => get_permalink( $post->ID ),
			];
		}

		return [
			'total' => (int) $query->found_posts,
			'page'  => $page,
			'items' => $items,
		];
	}

	/**
	 * Fetch full post payload and parsed Gutenberg blocks.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_post( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$post    = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		if ( ! Guard::is_post_type_allowed( $post->post_type ) ) {
			return new \WP_Error( 'wp_mcp_post_type_forbidden', __( 'Access to this post type is blocked by allowed_post_types policy.', 'rickmcp' ) );
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Cannot access this post.', 'rickmcp' ) );
		}

		$blocks = function_exists( 'parse_blocks' ) ? parse_blocks( $post->post_content ) : [];

		return [
			'id'                => (int) $post->ID,
			'title'             => $post->post_title,
			'content'           => $post->post_content,
			'blocks'            => $blocks,
			'excerpt'           => $post->post_excerpt,
			'post_type'         => $post->post_type,
			'status'            => $post->post_status,
			'slug'              => $post->post_name,
			'author'            => (int) $post->post_author,
			'featured_media_id' => (int) get_post_thumbnail_id( $post->ID ),
			'permalink'         => get_permalink( $post->ID ),
			'modified_gmt'      => $post->post_modified_gmt,
		];
	}

	/**
	 * Create a new post/page/CPT.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_create_post( array $args ) {
		$post_type = sanitize_key( (string) ( $args['post_type'] ?? 'post' ) );
		if ( ! Guard::is_post_type_allowed( $post_type ) ) {
			return new \WP_Error( 'wp_mcp_post_type_forbidden', __( 'Creating this post type is blocked by allowed_post_types policy.', 'rickmcp' ) );
		}
		$status    = sanitize_key( (string) ( $args['status'] ?? 'draft' ) );

		$settings        = \WpMcp\Plugin::get_settings();
		$policy_enforced = false;
		if ( ! empty( $settings['enforce_draft_only'] ) && 'draft' !== $status && 'pending' !== $status ) {
			$status          = 'draft';
			$policy_enforced = true;
		}

		if ( 'publish' === $status && ! current_user_can( 'publish_posts' ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'User cannot publish posts.', 'rickmcp' ) );
		}

		$content = $this->resolve_content_or_blocks( $args );

		$post_arr = [
			'post_title'   => sanitize_text_field( (string) $args['title'] ),
			'post_content' => wp_kses_post( $content ),
			'post_excerpt' => sanitize_textarea_field( (string) ( $args['excerpt'] ?? '' ) ),
			'post_type'    => $post_type,
			'post_status'  => $status,
			'post_author'  => get_current_user_id(),
		];

		if ( ! empty( $args['slug'] ) ) {
			$post_arr['post_name'] = sanitize_title( (string) $args['slug'] );
		}

		if ( ! empty( $args['categories'] ) && is_array( $args['categories'] ) ) {
			$post_arr['post_category'] = array_map( 'absint', $args['categories'] );
		}

		$post_id = wp_insert_post( wp_slash( $post_arr ), true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( ! empty( $args['tags'] ) && is_array( $args['tags'] ) ) {
			wp_set_post_tags( $post_id, array_map( 'sanitize_text_field', $args['tags'] ) );
		}

		if ( ! empty( $args['featured_media_id'] ) ) {
			set_post_thumbnail( $post_id, absint( $args['featured_media_id'] ) );
		}

		$out = [
			'id'        => (int) $post_id,
			'status'    => get_post_status( $post_id ),
			'permalink' => get_permalink( $post_id ),
		];
		if ( $policy_enforced ) {
			$out['draft_policy_enforced'] = true;
			$out['notice']                = __( 'Status was forced to draft by RickMCP security policy.', 'rickmcp' );
		}
		return $out;
	}

	/**
	 * Update an existing post/page/CPT.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_update_post( array $args ) {
		$post_id = absint( $args['post_id'] ?? 0 );
		$post    = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		if ( ! Guard::is_post_type_allowed( $post->post_type ) ) {
			return new \WP_Error( 'wp_mcp_post_type_forbidden', __( 'Access to this post type is blocked by allowed_post_types policy.', 'rickmcp' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Cannot edit this post.', 'rickmcp' ) );
		}

		$update = [ 'ID' => $post_id ];

		if ( isset( $args['title'] ) ) {
			$update['post_title'] = sanitize_text_field( (string) $args['title'] );
		}
		if ( isset( $args['content'] ) || isset( $args['blocks'] ) ) {
			$update['post_content'] = wp_kses_post( $this->resolve_content_or_blocks( $args ) );
		}
		if ( isset( $args['excerpt'] ) ) {
			$update['post_excerpt'] = sanitize_textarea_field( (string) $args['excerpt'] );
		}
		if ( isset( $args['status'] ) ) {
			$status = sanitize_key( (string) $args['status'] );
			if ( 'publish' === $status && ! current_user_can( 'publish_posts' ) ) {
				return new \WP_Error( 'wp_mcp_forbidden', __( 'User cannot publish posts.', 'rickmcp' ) );
			}
			$update['post_status'] = $status;
		}
		if ( isset( $args['slug'] ) ) {
			$update['post_name'] = sanitize_title( (string) $args['slug'] );
		}

		$updated = wp_update_post( wp_slash( $update ), true );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		if ( ! empty( $args['featured_media_id'] ) ) {
			set_post_thumbnail( $post_id, absint( $args['featured_media_id'] ) );
		}

		return [
			'id'        => $post_id,
			'updated'   => true,
			'status'    => get_post_status( $post_id ),
			'permalink' => get_permalink( $post_id ),
		];
	}

	/**
	 * Trash or permanently delete a post (guarded by two-phase dry_run when force_delete is true).
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_delete_post( array $args, Guard $guard ) {
		$post_id      = absint( $args['post_id'] ?? 0 );
		$force_delete = ! empty( $args['force_delete'] );
		$post         = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		if ( ! Guard::is_post_type_allowed( $post->post_type ) ) {
			return new \WP_Error( 'wp_mcp_post_type_forbidden', __( 'Access to this post type is blocked by allowed_post_types policy.', 'rickmcp' ) );
		}

		if ( ! current_user_can( 'delete_post', $post_id ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Cannot delete this post.', 'rickmcp' ) );
		}

		$preview = [
			'post_id'      => $post_id,
			'title'        => $post->post_title,
			'post_type'    => $post->post_type,
			'force_delete' => $force_delete,
		];

		$gate = $guard->check_two_phase( 'wp_mcp_delete_post', $args, $preview, $force_delete );
		if ( null !== $gate ) {
			return $gate;
		}

		$deleted = wp_delete_post( $post_id, $force_delete );
		if ( ! $deleted ) {
			return new \WP_Error( 'wp_mcp_delete_failed', __( 'Failed to delete post.', 'rickmcp' ) );
		}

		return [
			'id'           => $post_id,
			'deleted'      => true,
			'force_delete' => $force_delete,
		];
	}

	/**
	 * Bulk update post statuses or categories with two-phase Dry-Run.
	 *
	 * @param array<string, mixed> $args  Input args.
	 * @param Guard                $guard Policy guard.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_bulk_update_posts( array $args, Guard $guard ) {
		$ids        = array_values( array_filter( array_map( 'absint', (array) ( $args['post_ids'] ?? [] ) ) ) );
		$new_status = isset( $args['new_status'] ) ? sanitize_key( (string) $args['new_status'] ) : '';
		$cat_id     = absint( $args['add_category_id'] ?? 0 );

		if ( empty( $ids ) ) {
			return new \WP_Error( 'wp_mcp_empty_ids', __( 'Provide at least one post_id.', 'rickmcp' ) );
		}

		$affected = [];
		foreach ( $ids as $pid ) {
			$post = get_post( $pid );
			if ( $post instanceof \WP_Post && current_user_can( 'edit_post', $pid ) ) {
				$affected[] = [
					'id'             => $pid,
					'title'          => $post->post_title,
					'current_status' => $post->post_status,
					'new_status'     => '' !== $new_status ? $new_status : $post->post_status,
				];
			}
		}

		$gate = $guard->check_two_phase(
			'wp_mcp_bulk_update_posts',
			$args,
			[
				'matched_count'   => count( $affected ),
				'add_category_id' => $cat_id,
				'posts'           => $affected,
			]
		);
		if ( null !== $gate ) {
			return $gate;
		}

		$updated_ids = [];
		foreach ( $affected as $item ) {
			$pid = (int) $item['id'];
			if ( '' !== $new_status ) {
				wp_update_post(
					[
						'ID'          => $pid,
						'post_status' => $new_status,
					]
				);
			}
			if ( $cat_id > 0 ) {
				wp_set_post_categories( $pid, [ $cat_id ], true );
			}
			$updated_ids[] = $pid;
		}

		return [
			'updated_count' => count( $updated_ids ),
			'updated_ids'   => $updated_ids,
		];
	}

	/**
	 * List or create taxonomy terms.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_manage_taxonomies( array $args ) {
		$action   = sanitize_key( (string) ( $args['action'] ?? 'list' ) );
		$taxonomy = sanitize_key( (string) ( $args['taxonomy'] ?? 'category' ) );

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return new \WP_Error( 'wp_mcp_invalid_taxonomy', __( 'Taxonomy does not exist.', 'rickmcp' ) );
		}

		if ( 'create' === $action ) {
			$name = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
			if ( '' === $name ) {
				return new \WP_Error( 'wp_mcp_missing_term_name', __( 'Term name is required.', 'rickmcp' ) );
			}

			$res = wp_insert_term(
				$name,
				$taxonomy,
				[
					'slug'        => sanitize_title( (string) ( $args['slug'] ?? $name ) ),
					'description' => sanitize_textarea_field( (string) ( $args['description'] ?? '' ) ),
					'parent'      => absint( $args['parent_id'] ?? 0 ),
				]
			);

			if ( is_wp_error( $res ) ) {
				return $res;
			}

			return [
				'created'  => true,
				'term_id'  => (int) $res['term_id'],
				'taxonomy' => $taxonomy,
			];
		}

		$terms = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 100,
			]
		);

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$list = [];
		foreach ( $terms as $term ) {
			$list[] = [
				'term_id' => (int) $term->term_id,
				'name'    => $term->name,
				'slug'    => $term->slug,
				'count'   => (int) $term->count,
				'parent'  => (int) $term->parent,
			];
		}

		return [
			'taxonomy' => $taxonomy,
			'terms'    => $list,
		];
	}

	/**
	 * List, moderate, or reply to WordPress comments.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_moderate_comments( array $args ) {
		$action = sanitize_key( (string) ( $args['action'] ?? 'list' ) );

		if ( 'list' === $action ) {
			$comments = get_comments(
				[
					'number' => max( 1, min( 100, absint( $args['per_page'] ?? 20 ) ) ),
					'status' => isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'all',
				]
			);

			$out = [];
			foreach ( $comments as $c ) {
				$out[] = [
					'comment_id' => (int) $c->comment_ID,
					'post_id'    => (int) $c->comment_post_ID,
					'author'     => $c->comment_author,
					'content'    => $c->comment_content,
					'approved'   => $c->comment_approved,
					'date'       => $c->comment_date_gmt,
				];
			}
			return [ 'comments' => $out ];
		}

		$comment_id = absint( $args['comment_id'] ?? 0 );
		$comment    = get_comment( $comment_id );
		if ( ! $comment ) {
			return new \WP_Error( 'wp_mcp_comment_not_found', __( 'Comment not found.', 'rickmcp' ) );
		}

		if ( 'set_status' === $action ) {
			$status = sanitize_key( (string) ( $args['status'] ?? 'approve' ) );
			$ok     = wp_set_comment_status( $comment_id, $status );
			return [ 'comment_id' => $comment_id, 'status' => $status, 'updated' => (bool) $ok ];
		}

		if ( 'reply' === $action ) {
			$reply = sanitize_textarea_field( (string) ( $args['reply_text'] ?? '' ) );
			if ( '' === $reply ) {
				return new \WP_Error( 'wp_mcp_empty_reply', __( 'Reply text is required.', 'rickmcp' ) );
			}
			$user     = wp_get_current_user();
			$reply_id = wp_insert_comment(
				[
					'comment_post_ID'      => (int) $comment->comment_post_ID,
					'comment_parent'       => $comment_id,
					'comment_content'      => $reply,
					'comment_author'       => $user->display_name ?: 'Admin',
					'comment_author_email' => $user->user_email ?: '',
					'user_id'              => get_current_user_id(),
					'comment_approved'     => 1,
				]
			);

			return [ 'reply_comment_id' => (int) $reply_id, 'parent_id' => $comment_id ];
		}

		return new \WP_Error( 'wp_mcp_invalid_action', __( 'Unsupported comment action.', 'rickmcp' ) );
	}

	/**
	 * List saved revisions for a post.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_revisions( array $args ): array {
		$post_id   = absint( $args['post_id'] ?? 0 );
		$revisions = wp_get_post_revisions( $post_id );
		$out       = [];

		foreach ( $revisions as $rev ) {
			$out[] = [
				'revision_id' => (int) $rev->ID,
				'author_id'   => (int) $rev->post_author,
				'title'       => $rev->post_title,
				'date_gmt'    => $rev->post_modified_gmt,
			];
		}

		return [ 'post_id' => $post_id, 'revisions' => $out ];
	}

	/**
	 * Convert structured Gutenberg blocks array to block serialization markup when provided.
	 *
	 * @param array<string, mixed> $args Input args.
	 */
	private function resolve_content_or_blocks( array $args ): string {
		if ( ! empty( $args['blocks'] ) && is_array( $args['blocks'] ) ) {
			if ( function_exists( 'serialize_blocks' ) ) {
				return serialize_blocks( $args['blocks'] );
			}

			$chunks = [];
			foreach ( $args['blocks'] as $blk ) {
				if ( ! is_array( $blk ) ) {
					continue;
				}
				$name  = sanitize_text_field( (string) ( $blk['blockName'] ?? 'core/paragraph' ) );
				$attrs = ! empty( $blk['attrs'] ) && is_array( $blk['attrs'] ) ? ' ' . wp_json_encode( $blk['attrs'] ) : '';
				$html  = (string) ( $blk['innerHTML'] ?? '' );
				$chunks[] = sprintf( "<!-- wp:%s%s -->\n%s\n<!-- /wp:%s -->", $name, $attrs, $html, $name );
			}
			return implode( "\n\n", $chunks );
		}

		return (string) ( $args['content'] ?? '' );
	}

	/**
	 * Assign or remove featured image for a post.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_set_featured_image( array $args ) {
		$post_id  = absint( $args['post_id'] ?? 0 );
		$media_id = absint( $args['media_id'] ?? 0 );
		$remove   = ! empty( $args['remove'] );

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'wp_mcp_post_not_found', __( 'Post not found.', 'rickmcp' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Cannot edit this post.', 'rickmcp' ) );
		}

		if ( $remove || 0 === $media_id ) {
			delete_post_thumbnail( $post_id );
			return [
				'post_id'           => $post_id,
				'featured_media_id' => 0,
				'message'           => __( 'Featured image removed successfully.', 'rickmcp' ),
			];
		}

		$media = get_post( $media_id );
		if ( ! $media || 'attachment' !== $media->post_type ) {
			return new \WP_Error( 'wp_mcp_invalid_media', __( 'Specified media_id is not a valid attachment.', 'rickmcp' ) );
		}

		set_post_thumbnail( $post_id, $media_id );

		return [
			'post_id'           => $post_id,
			'featured_media_id' => $media_id,
			'thumbnail_url'     => wp_get_attachment_image_url( $media_id, 'full' ) ?: '',
			'message'           => __( 'Featured image updated successfully.', 'rickmcp' ),
		];
	}

	/**
	 * Restore a post to a previous revision.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_restore_revision( array $args ) {
		$revision_id = absint( $args['revision_id'] ?? 0 );
		$revision    = function_exists( 'wp_get_post_revision' ) ? wp_get_post_revision( $revision_id ) : get_post( $revision_id );

		if ( ! $revision || 'revision' !== $revision->post_type ) {
			return new \WP_Error( 'wp_mcp_revision_not_found', __( 'Revision not found.', 'rickmcp' ) );
		}

		$parent_id = (int) $revision->post_parent;
		if ( ! current_user_can( 'edit_post', $parent_id ) ) {
			return new \WP_Error( 'wp_mcp_forbidden', __( 'Cannot edit parent post.', 'rickmcp' ) );
		}

		if ( ! function_exists( 'wp_restore_post_revision' ) ) {
			return new \WP_Error( 'wp_mcp_restore_unavailable', __( 'wp_restore_post_revision() unavailable in this runtime.', 'rickmcp' ) );
		}

		$restored_id = wp_restore_post_revision( $revision_id );
		if ( ! $restored_id || is_wp_error( $restored_id ) ) {
			return new \WP_Error( 'wp_mcp_restore_failed', __( 'Failed to restore revision.', 'rickmcp' ) );
		}

		return [
			'post_id'     => (int) $restored_id,
			'revision_id' => $revision_id,
			'restored'    => true,
		];
	}
}
