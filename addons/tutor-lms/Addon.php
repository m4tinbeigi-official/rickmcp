<?php
/**
 * RickMCP Add-on: Tutor LMS.
 *
 * @package WpMcp\Addons\Packages\TutorLms
 */

namespace WpMcp\Addons\Packages\TutorLms;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes Tutor LMS courses, topics, lessons, and student counts.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'tutor-lms';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'TUTOR_VERSION' ) || function_exists( 'tutor_utils' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_tutor_list_courses',
			[
				'module'      => 'addons',
				'title'       => 'Tutor LMS: List Courses',
				'description' => 'List published or draft Tutor LMS courses with enrollment counts.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'limit' => [ 'type' => 'integer', 'default' => 25, 'maximum' => 100 ],
					],
				],
				'callback'    => [ $this, 'tool_list_courses' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_tutor_course_summary',
			[
				'module'      => 'addons',
				'title'       => 'Tutor LMS: Get Course Structure & Stats',
				'description' => 'Inspect a Tutor LMS course curriculum structure and enrolled student count.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'course_id' ],
					'properties' => [
						'course_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_course_summary' ],
			]
		);
	}

	/**
	 * List Tutor LMS courses.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>
	 */
	public function tool_list_courses( array $args ): array {
		$course_pt = function_exists( 'tutor' ) && isset( tutor()->course_post_type ) ? tutor()->course_post_type : 'courses';
		$query     = new \WP_Query(
			[
				'post_type'      => $course_pt,
				'post_status'    => 'any',
				'posts_per_page' => max( 1, min( 100, absint( $args['limit'] ?? 25 ) ) ),
			]
		);

		$courses = [];
		foreach ( $query->posts as $p ) {
			if ( ! $p instanceof \WP_Post ) {
				continue;
			}
			$enrolled = function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'count_enrolled_users_by_course' )
				? (int) tutor_utils()->count_enrolled_users_by_course( $p->ID )
				: 0;
			$courses[] = [
				'id'               => (int) $p->ID,
				'title'            => $p->post_title,
				'status'           => $p->post_status,
				'enrolled_students'=> $enrolled,
			];
		}

		return [ 'courses' => $courses ];
	}

	/**
	 * Inspect a Tutor LMS course summary.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_course_summary( array $args ) {
		$cid  = absint( $args['course_id'] ?? 0 );
		$post = get_post( $cid );
		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'wp_mcp_tutor_not_found', __( 'Tutor LMS course not found.', 'rickmcp' ) );
		}

		$topics   = function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'get_topics' ) ? tutor_utils()->get_topics( $cid ) : null;
		$enrolled = function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'count_enrolled_users_by_course' )
			? (int) tutor_utils()->count_enrolled_users_by_course( $cid )
			: 0;

		return [
			'course_id'         => $cid,
			'title'             => $post->post_title,
			'status'            => $post->post_status,
			'enrolled_students' => $enrolled,
			'topic_count'       => ( $topics && isset( $topics->posts ) ) ? count( $topics->posts ) : 0,
		];
	}
}
