<?php
/**
 * Outbound Event-Driven Webhook Dispatcher.
 *
 * @package WpMcp\Events
 */

namespace WpMcp\Events;

use WpMcp\Plugin;
use WpMcp\Security\Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispatches signed HMAC-SHA256 webhooks on WordPress, WooCommerce, and MCP events.
 */
class WebhookDispatcher {

	/**
	 * Register WordPress & WooCommerce event listeners.
	 */
	public function register_hooks(): void {
		add_action( 'wp_mcp_after_tool_execute', [ $this, 'on_tool_executed' ], 10, 4 );
		add_action( 'transition_post_status', [ $this, 'on_post_status_transition' ], 10, 3 );
		add_action( 'wp_insert_comment', [ $this, 'on_new_comment' ], 10, 2 );
		add_action( 'woocommerce_new_order', [ $this, 'on_woo_new_order' ], 10, 1 );
	}

	/**
	 * Handle MCP tool execution event.
	 *
	 * @param array<string, mixed> $tool         Tool metadata.
	 * @param array<string, mixed> $args         Tool arguments.
	 * @param mixed                $result       Tool result.
	 * @param array<string, mixed> $auth_context Auth metadata.
	 */
	public function on_tool_executed( array $tool, array $args, $result, array $auth_context ): void {
		$this->dispatch(
			'wp_mcp_tool_executed',
			[
				'tool_name' => (string) ( $tool['name'] ?? '' ),
				'module'    => (string) ( $tool['module'] ?? '' ),
				'risk_tier' => (string) ( $tool['risk_tier'] ?? 'safe' ),
				'user_id'   => (int) ( $auth_context['user_id'] ?? 0 ),
			]
		);
	}

	/**
	 * Handle post published event.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post object.
	 */
	public function on_post_status_transition( string $new_status, string $old_status, $post ): void {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof \WP_Post ) {
			return;
		}
		if ( 'revision' === $post->post_type || 'auto-draft' === $post->post_status ) {
			return;
		}

		$this->dispatch(
			'wp_post_published',
			[
				'post_id'   => (int) $post->ID,
				'post_type' => $post->post_type,
				'title'     => $post->post_title,
				'permalink' => get_permalink( $post->ID ),
			]
		);
	}

	/**
	 * Handle new comment event.
	 *
	 * @param int         $comment_id Comment ID.
	 * @param \WP_Comment $comment    Comment object.
	 */
	public function on_new_comment( int $comment_id, $comment ): void {
		$this->dispatch(
			'wp_new_comment',
			[
				'comment_id' => $comment_id,
				'post_id'    => is_object( $comment ) ? (int) ( $comment->comment_post_ID ?? 0 ) : 0,
				'author'     => is_object( $comment ) ? (string) ( $comment->comment_author ?? '' ) : '',
			]
		);
	}

	/**
	 * Handle new WooCommerce order event.
	 *
	 * @param int $order_id Order ID.
	 */
	public function on_woo_new_order( int $order_id ): void {
		$this->dispatch(
			'woo_new_order',
			[
				'order_id' => $order_id,
			]
		);
	}

	/**
	 * Dispatch a signed JSON webhook if enabled and subscribed.
	 *
	 * @param string               $event   Event slug.
	 * @param array<string, mixed> $payload Event data.
	 * @param bool                 $force   Bypass enabled/event subscription checks (for test button).
	 * @return array<string, mixed>|\WP_Error
	 */
	public function dispatch( string $event, array $payload, bool $force = false ) {
		$settings = Plugin::get_settings();

		if ( ! $force && empty( $settings['outbound_webhooks_enabled'] ) ) {
			return [ 'sent' => false, 'reason' => 'disabled' ];
		}

		$url = trim( (string) ( $settings['outbound_webhook_url'] ?? '' ) );
		if ( '' === $url ) {
			return new \WP_Error( 'wp_mcp_missing_webhook_url', __( 'Outbound webhook URL is not configured.', 'rickmcp' ) );
		}

		$valid = Guard::validate_remote_url( $url );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$subscribed = is_array( $settings['outbound_webhook_events'] ?? null ) ? $settings['outbound_webhook_events'] : [];
		if ( ! $force && ! in_array( $event, $subscribed, true ) ) {
			return [ 'sent' => false, 'reason' => 'event_not_subscribed' ];
		}

		$body_array = [
			'event'     => $event,
			'site_url'  => home_url(),
			'timestamp' => gmdate( 'c' ),
			'payload'   => $payload,
		];
		$body       = (string) wp_json_encode( $body_array );
		$secret     = (string) ( $settings['outbound_webhook_secret'] ?? '' );
		$signature  = '' !== $secret ? 'sha256=' . hash_hmac( 'sha256', $body, $secret ) : '';

		$headers = [
			'Content-Type'      => 'application/json',
			'X-RickMCP-Event'   => $event,
		];
		if ( '' !== $signature ) {
			$headers['X-RickMCP-Signature'] = $signature;
		}

		if ( function_exists( 'wp_remote_post' ) ) {
			$res = wp_remote_post(
				$url,
				[
					'timeout'  => 5,
					'blocking' => $force,
					'headers'  => $headers,
					'body'     => $body,
				]
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}

		return [
			'sent'      => true,
			'event'     => $event,
			'signature' => $signature,
		];
	}
}
