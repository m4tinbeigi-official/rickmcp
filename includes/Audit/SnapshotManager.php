<?php
/**
 * Pre-mutation state snapshot capture and 1-click rollback engine.
 *
 * @package WpMcp\Audit
 */

namespace WpMcp\Audit;

use WpMcp\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captures snapshots prior to updates/deletions and restores them on rollback.
 */
class SnapshotManager {

	/**
	 * Capture pre-mutation state for a supported WordPress object.
	 *
	 * @param string               $target_type Object type (post, product, option, post_meta, menu).
	 * @param string|int           $target_id   Object ID or option name.
	 * @param array<string, mixed> $context     Extra metadata (e.g., meta keys).
	 * @return array<string, mixed>|null
	 */
	public function capture( string $target_type, $target_id, array $context = [] ): ?array {
		$settings = Plugin::get_settings();
		if ( empty( $settings['enable_snapshots'] ) ) {
			return null;
		}

		switch ( $target_type ) {
			case 'post':
			case 'product':
				$post = get_post( (int) $target_id, ARRAY_A );
				if ( ! is_array( $post ) ) {
					return null;
				}
				return [
					'target_type' => $target_type,
					'target_id'   => (int) $target_id,
					'post'        => $post,
					'meta'        => get_post_meta( (int) $target_id ),
					'captured_at' => gmdate( 'Y-m-d H:i:s' ),
				];

			case 'option':
				$option_name = sanitize_key( (string) $target_id );
				$sentinel    = '__wp_mcp_missing_option__';
				$value       = get_option( $option_name, $sentinel );
				return [
					'target_type' => 'option',
					'target_id'   => $option_name,
					'existed'     => ( $sentinel !== $value ),
					'value'       => ( $sentinel !== $value ) ? $value : null,
					'captured_at' => gmdate( 'Y-m-d H:i:s' ),
				];

			case 'post_meta':
				$post_id = (int) $target_id;
				$keys    = is_array( $context['keys'] ?? null ) ? $context['keys'] : [];
				$meta    = [];
				foreach ( $keys as $key ) {
					$key          = (string) $key;
					$meta[ $key ] = get_post_meta( $post_id, $key, true );
				}
				return [
					'target_type' => 'post_meta',
					'target_id'   => $post_id,
					'meta'        => $meta,
					'captured_at' => gmdate( 'Y-m-d H:i:s' ),
				];

			default:
				return null;
		}
	}

	/**
	 * Restore state from a previously captured snapshot.
	 *
	 * @param array<string, mixed> $snapshot Snapshot array.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function restore( array $snapshot ) {
		$target_type = (string) ( $snapshot['target_type'] ?? '' );

		switch ( $target_type ) {
			case 'post':
			case 'product':
				$post_data = $snapshot['post'] ?? null;
				if ( ! is_array( $post_data ) || empty( $post_data['ID'] ) ) {
					return new \WP_Error( 'wp_mcp_invalid_snapshot', __( 'Snapshot does not contain valid post data.', 'rickmcp' ) );
				}

				$post_id = (int) $post_data['ID'];
				$existing = get_post( $post_id );

				if ( $existing ) {
					$res = wp_update_post( wp_slash( $post_data ), true );
				} else {
					$insert_data = $post_data;
					unset( $insert_data['ID'] );
					$res = wp_insert_post( wp_slash( $insert_data ), true );
				}

				if ( is_wp_error( $res ) ) {
					return $res;
				}

				$restored_id = is_int( $res ) ? $res : $post_id;
				$meta        = is_array( $snapshot['meta'] ?? null ) ? $snapshot['meta'] : [];

				if ( function_exists( 'get_post_meta' ) && function_exists( 'delete_post_meta' ) ) {
					$current_meta = get_post_meta( $restored_id );
					if ( is_array( $current_meta ) ) {
						foreach ( array_keys( $current_meta ) as $existing_key ) {
							if ( ! array_key_exists( $existing_key, $meta ) ) {
								delete_post_meta( $restored_id, (string) $existing_key );
							}
						}
					}
				}

				foreach ( $meta as $meta_key => $values ) {
					$key_str = (string) $meta_key;
					if ( is_array( $values ) ) {
						if ( function_exists( 'delete_post_meta' ) && function_exists( 'add_post_meta' ) ) {
							delete_post_meta( $restored_id, $key_str );
							foreach ( $values as $val ) {
								add_post_meta( $restored_id, $key_str, maybe_unserialize( $val ) );
							}
						} elseif ( array_key_exists( 0, $values ) ) {
							update_post_meta( $restored_id, $key_str, maybe_unserialize( $values[0] ) );
						}
					}
				}

				return [
					'restored'    => true,
					'target_type' => $target_type,
					'target_id'   => $restored_id,
				];

			case 'option':
				$option_name = sanitize_key( (string) ( $snapshot['target_id'] ?? '' ) );
				if ( '' === $option_name ) {
					return new \WP_Error( 'wp_mcp_invalid_snapshot', __( 'Missing option name in snapshot.', 'rickmcp' ) );
				}

				if ( empty( $snapshot['existed'] ) ) {
					delete_option( $option_name );
				} else {
					update_option( $option_name, $snapshot['value'] ?? '' );
				}

				return [
					'restored'    => true,
					'target_type' => 'option',
					'target_id'   => $option_name,
				];

			case 'post_meta':
				$post_id = (int) ( $snapshot['target_id'] ?? 0 );
				$meta    = is_array( $snapshot['meta'] ?? null ) ? $snapshot['meta'] : [];
				foreach ( $meta as $key => $val ) {
					if ( '' === $val || null === $val ) {
						delete_post_meta( $post_id, (string) $key );
					} else {
						update_post_meta( $post_id, (string) $key, $val );
					}
				}

				return [
					'restored'    => true,
					'target_type' => 'post_meta',
					'target_id'   => $post_id,
				];

			default:
				return new \WP_Error( 'wp_mcp_unsupported_rollback', __( 'This action type does not support automatic rollback.', 'rickmcp' ) );
		}
	}
}
