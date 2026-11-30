<?php
/**
 * RickMCP Add-on: LearnDash LMS.
 *
 * @package WpMcp\Addons\Packages\LearnDash
 */

namespace WpMcp\Addons\Packages\LearnDash;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages LearnDash courses and lesson structures.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'learndash';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'LEARNDASH_VERSION' ) || class_exists( 'SFWD_LMS' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_learndash_list_courses',
			[
				'module'      => 'addons',
				'title'       => 'LearnDash: List Courses',
				'description' => 'Retrieve all LearnDash courses (sfwd-courses post type) with price and enrollment info.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_courses' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_learndash_get_course_lessons',
			[
				'module'      => 'addons',
				'title'       => 'LearnDash: Get Course Lessons',
				'description' => 'List all lessons belonging to a specific LearnDash course.',
				'capability'  => 'edit_posts',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'course_id' ],
					'properties' => [
						'course_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_course_lessons' ],
			]
		);
	}

	public function tool_list_courses(): array {
		$posts = get_posts(
			[
				'post_type'      => 'sfwd-courses',
				'post_status'    => 'any',
				'posts_per_page' => 100,
			]
		);

		$items = [];
		foreach ( $posts as $p ) {
			$items[] = [
				'id'     => $p->ID,
				'title'  => $p->post_title,
				'status' => $p->post_status,
			];
		}

		return [ 'total' => count( $items ), 'courses' => $items ];
	}

	public function tool_get_course_lessons( array $args ) {
		$course_id = absint( $args['course_id'] ?? 0 );
		if ( 0 === $course_id ) {
			return new \WP_Error( 'wp_mcp_invalid_course_id', __( 'Course ID required.', 'rickmcp' ) );
		}

		$lessons = [];
		if ( function_exists( 'learndash_get_course_lessons_list' ) ) {
			$lessons = learndash_get_course_lessons_list( $course_id );
		} else {
			$posts = get_posts(
				[
					'post_type'      => 'sfwd-lessons',
					'post_status'    => 'any',
					'posts_per_page' => 100,
					'meta_key'       => 'course_id',
					'meta_value'     => $course_id,
				]
			);
			foreach ( $posts as $p ) {
				$lessons[] = [
					'id'    => $p->ID,
					'title' => $p->post_title,
				];
			}
		}

		return [
			'course_id' => $course_id,
			'total'     => count( $lessons ),
			'lessons'   => $lessons,
		];
	}
}
