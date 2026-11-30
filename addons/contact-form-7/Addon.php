<?php
/**
 * RickMCP Add-on: Contact Form 7.
 *
 * @package WpMcp\Addons\Packages\ContactForm7
 */

namespace WpMcp\Addons\Packages\ContactForm7;

use WpMcp\Addons\AddonInterface;
use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes Contact Form 7 inspection, creation, and template updates.
 */
class Addon implements AddonInterface {

	public function get_slug(): string {
		return 'contact-form-7';
	}

	public function is_target_plugin_active(): bool {
		return defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm' );
	}

	public function register( Registry $registry ): void {
		$registry->register_tool(
			'wp_mcp_cf7_list_forms',
			[
				'module'      => 'addons',
				'title'       => 'Contact Form 7: List Forms',
				'description' => 'List all Contact Form 7 forms with IDs, titles, and shortcodes.',
				'capability'  => 'wpcf7_read_contact_forms',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
				'callback'    => [ $this, 'tool_list_forms' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_cf7_get_form',
			[
				'module'      => 'addons',
				'title'       => 'Contact Form 7: Get Form Template & Mail',
				'description' => 'Retrieve Contact Form 7 markup (_form) and mail configuration (_mail).',
				'capability'  => 'wpcf7_read_contact_forms',
				'risk_tier'   => 'safe',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'form_id' ],
					'properties' => [
						'form_id' => [ 'type' => 'integer' ],
					],
				],
				'callback'    => [ $this, 'tool_get_form' ],
			]
		);

		$registry->register_tool(
			'wp_mcp_cf7_save_form',
			[
				'module'      => 'addons',
				'title'       => 'Contact Form 7: Create or Update Form',
				'description' => 'Create or update a Contact Form 7 form template and mail settings with rollback snapshot.',
				'capability'  => 'wpcf7_edit_contact_forms',
				'risk_tier'   => 'standard',
				'snapshot'    => static fn( array $args ): ?array => ! empty( $args['form_id'] ) ? [
					'type' => 'post',
					'id'   => absint( $args['form_id'] ),
				] : null,
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'title', 'form_template' ],
					'properties' => [
						'form_id'       => [ 'type' => 'integer' ],
						'title'         => [ 'type' => 'string' ],
						'form_template' => [ 'type' => 'string' ],
						'mail_to'       => [ 'type' => 'string' ],
						'mail_subject'  => [ 'type' => 'string' ],
					],
				],
				'callback'    => [ $this, 'tool_save_form' ],
			]
		);
	}

	/**
	 * List CF7 forms.
	 *
	 * @return array<string, mixed>
	 */
	public function tool_list_forms(): array {
		$query = new \WP_Query(
			[
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
			]
		);

		$forms = [];
		foreach ( $query->posts as $p ) {
			if ( ! $p instanceof \WP_Post ) {
				continue;
			}
			$forms[] = [
				'id'        => (int) $p->ID,
				'title'     => $p->post_title,
				'shortcode' => sprintf( '[contact-form-7 id="%d" title="%s"]', $p->ID, esc_attr( $p->post_title ) ),
			];
		}

		return [ 'forms' => $forms ];
	}

	/**
	 * Get single CF7 form.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_get_form( array $args ) {
		$form_id = absint( $args['form_id'] ?? 0 );
		$post    = get_post( $form_id );

		if ( ! $post instanceof \WP_Post || 'wpcf7_contact_form' !== $post->post_type ) {
			return new \WP_Error( 'wp_mcp_cf7_not_found', __( 'Contact Form 7 form not found.', 'rickmcp' ) );
		}

		return [
			'id'            => $form_id,
			'title'         => $post->post_title,
			'form_template' => get_post_meta( $form_id, '_form', true ),
			'mail'          => get_post_meta( $form_id, '_mail', true ),
		];
	}

	/**
	 * Create or update a CF7 form.
	 *
	 * @param array<string, mixed> $args Input args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function tool_save_form( array $args ) {
		$form_id = absint( $args['form_id'] ?? 0 );
		$title   = sanitize_text_field( (string) ( $args['title'] ?? 'Contact Form' ) );
		$tpl     = wp_kses_post( (string) ( $args['form_template'] ?? '' ) );

		if ( $form_id > 0 ) {
			wp_update_post( [ 'ID' => $form_id, 'post_title' => $title ] );
		} else {
			$form_id = (int) wp_insert_post(
				[
					'post_title'  => $title,
					'post_type'   => 'wpcf7_contact_form',
					'post_status' => 'publish',
				]
			);
		}

		update_post_meta( $form_id, '_form', $tpl );

		$mail = get_post_meta( $form_id, '_mail', true );
		$mail = is_array( $mail ) ? $mail : [];
		if ( ! empty( $args['mail_to'] ) ) {
			$mail['recipient'] = sanitize_email( (string) $args['mail_to'] );
		}
		if ( ! empty( $args['mail_subject'] ) ) {
			$mail['subject'] = sanitize_text_field( (string) $args['mail_subject'] );
		}
		if ( ! empty( $mail ) ) {
			update_post_meta( $form_id, '_mail', $mail );
		}

		return [
			'id'        => $form_id,
			'title'     => $title,
			'shortcode' => sprintf( '[contact-form-7 id="%d" title="%s"]', $form_id, esc_attr( $title ) ),
		];
	}
}
