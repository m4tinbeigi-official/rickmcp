<?php
/**
 * WordPress.org-Compliant Modular Add-on Manager for popular WordPress plugins.
 *
 * Manages bundled plugin adapters exclusively from the read-only plugin `addons/`
 * directory without writing or executing PHP files in `wp-content/uploads/`.
 *
 * @package WpMcp\Addons
 */

namespace WpMcp\Addons;

use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages installation state, activation, and removal of bundled RickMCP add-ons.
 */
class AddonManager {

	/**
	 * Option key tracking installed and active state per add-on slug:
	 * [ slug => [ 'installed' => bool, 'active' => bool ] ].
	 */
	public const STATE_OPTION = 'wp_mcp_addons_state';

	/**
	 * Option key tracking which bundled add-on slugs have been auto-seeded once.
	 */
	public const SEEDED_OPTION = 'wp_mcp_addons_seeded_slugs';

	/**
	 * Resolve bundled add-ons directory inside the plugin package.
	 */
	public function get_bundled_dir(): string {
		return trailingslashit( WP_MCP_PATH ) . 'addons';
	}

	/**
	 * Seed any newly introduced bundled add-ons as installed and active by default.
	 */
	public function seed_bundled_addons(): void {
		$bundled      = $this->scan_directory( $this->get_bundled_dir() );
		$seeded_slugs = get_option( self::SEEDED_OPTION, [] );
		$seeded_slugs = is_array( $seeded_slugs ) ? $seeded_slugs : [];
		$state        = $this->get_state();
		$changed      = false;

		foreach ( $bundled as $slug => $manifest ) {
			if ( in_array( $slug, $seeded_slugs, true ) ) {
				continue;
			}
			$seeded_slugs[] = $slug;
			if ( ! isset( $state[ $slug ] ) ) {
				$state[ $slug ] = [
					'installed' => true,
					'active'    => true,
				];
			}
			$changed = true;
		}

		if ( $changed ) {
			update_option( self::STATE_OPTION, $state, false );
			update_option( self::SEEDED_OPTION, array_values( array_unique( $seeded_slugs ) ), false );
		}
	}

	/**
	 * Boot active installed add-ons onto the MCP Registry.
	 */
	public function boot_active_addons( Registry $registry ): void {
		$this->seed_bundled_addons();

		$bundled = $this->scan_directory( $this->get_bundled_dir() );
		$state   = $this->get_state();

		foreach ( $bundled as $slug => $manifest ) {
			$entry = $state[ $slug ] ?? [ 'installed' => false, 'active' => false ];
			if ( empty( $entry['installed'] ) || empty( $entry['active'] ) ) {
				continue;
			}

			$instance = $this->instantiate_addon( $this->get_bundled_dir() . '/' . $slug, $manifest );
			if ( null === $instance ) {
				continue;
			}

			if ( $instance->is_target_plugin_active() ) {
				$instance->register( $registry );
			}
		}
	}

	/**
	 * Return full catalog of bundled add-ons with installed, active, and target plugin status.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list_addons(): array {
		$this->seed_bundled_addons();

		$bundled = $this->scan_directory( $this->get_bundled_dir() );
		$state   = $this->get_state();
		$slugs   = array_keys( $bundled );
		sort( $slugs );

		$items = [];
		foreach ( $slugs as $slug ) {
			$manifest     = $bundled[ $slug ];
			$entry        = $state[ $slug ] ?? [ 'installed' => false, 'active' => false ];
			$is_installed = ! empty( $entry['installed'] );
			$is_active    = $is_installed && ! empty( $entry['active'] );

			$target_active = false;
			$instance      = $this->instantiate_addon( $this->get_bundled_dir() . '/' . $slug, $manifest );
			if ( $instance ) {
				$target_active = $instance->is_target_plugin_active();
			}

			$items[] = [
				'slug'                 => $slug,
				'name'                 => (string) ( $manifest['name'] ?? $slug ),
				'version'              => (string) ( $manifest['version'] ?? '1.0.0' ),
				'author'               => (string) ( $manifest['author'] ?? 'Rick Sanchez' ),
				'category'             => (string) ( $manifest['category'] ?? 'General' ),
				'target_plugin'        => (string) ( $manifest['target_plugin'] ?? '' ),
				'description'          => (string) ( $manifest['description'] ?? '' ),
				'tools'                => is_array( $manifest['tools'] ?? null ) ? $manifest['tools'] : [],
				'installed'            => $is_installed,
				'active'               => $is_active,
				'bundled'              => true,
				'target_plugin_active' => $target_active,
			];
		}

		return $items;
	}

	/**
	 * Toggle an installed add-on active or inactive.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function set_addon_active( string $slug, bool $active ) {
		$slug    = $this->sanitize_slug( $slug );
		$bundled = $this->scan_directory( $this->get_bundled_dir() );
		$state   = $this->get_state();

		if ( ! isset( $bundled[ $slug ] ) || empty( $state[ $slug ]['installed'] ) ) {
			return new \WP_Error( 'wp_mcp_addon_not_installed', __( 'Add-on is not installed.', 'rickmcp' ) );
		}

		$state[ $slug ]['active'] = $active;
		update_option( self::STATE_OPTION, $state, false );

		return [
			'slug'   => $slug,
			'active' => $active,
		];
	}

	/**
	 * Install and activate a bundled add-on.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function install_bundled( string $slug ) {
		$slug    = $this->sanitize_slug( $slug );
		$bundled = $this->scan_directory( $this->get_bundled_dir() );

		if ( ! isset( $bundled[ $slug ] ) ) {
			return new \WP_Error( 'wp_mcp_addon_not_found', __( 'Bundled add-on not found.', 'rickmcp' ) );
		}

		$state          = $this->get_state();
		$state[ $slug ] = [
			'installed' => true,
			'active'    => true,
		];
		update_option( self::STATE_OPTION, $state, false );

		return [
			'slug'      => $slug,
			'installed' => true,
			'active'    => true,
		];
	}

	/**
	 * Uninstall (remove) an add-on from the active site configuration.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function uninstall( string $slug ) {
		$slug    = $this->sanitize_slug( $slug );
		$bundled = $this->scan_directory( $this->get_bundled_dir() );
		$state   = $this->get_state();

		if ( ! isset( $bundled[ $slug ] ) || empty( $state[ $slug ]['installed'] ) ) {
			return new \WP_Error( 'wp_mcp_addon_not_installed', __( 'Add-on is not installed.', 'rickmcp' ) );
		}

		$state[ $slug ] = [
			'installed' => false,
			'active'    => false,
		];
		update_option( self::STATE_OPTION, $state, false );

		return [
			'slug'        => $slug,
			'uninstalled' => true,
		];
	}

	/**
	 * Load normalized state map from options.
	 *
	 * @return array<string, array{installed: bool, active: bool}>
	 */
	private function get_state(): array {
		$raw = get_option( self::STATE_OPTION, [] );
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$normalized = [];
		foreach ( $raw as $slug => $val ) {
			if ( is_bool( $val ) ) {
				$normalized[ (string) $slug ] = [
					'installed' => true,
					'active'    => $val,
				];
			} elseif ( is_array( $val ) ) {
				$normalized[ (string) $slug ] = [
					'installed' => ! empty( $val['installed'] ),
					'active'    => ! empty( $val['active'] ),
				];
			}
		}

		return $normalized;
	}

	/**
	 * Scan bundled add-ons directory for valid addon.json manifests.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function scan_directory( string $base_dir ): array {
		if ( ! is_dir( $base_dir ) ) {
			return [];
		}

		$items   = scandir( $base_dir );
		$catalog = [];

		if ( ! is_array( $items ) ) {
			return [];
		}

		foreach ( $items as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$slug = $this->sanitize_slug( $entry );
			if ( '' === $slug || $slug !== $entry ) {
				continue;
			}
			$manifest_path = $base_dir . '/' . $entry . '/addon.json';
			if ( ! file_exists( $manifest_path ) ) {
				continue;
			}
			$decoded = json_decode( (string) file_get_contents( $manifest_path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_array( $decoded ) && ! empty( $decoded['entry_class'] ) ) {
				$decoded['slug']  = $slug;
				$catalog[ $slug ] = $decoded;
			}
		}

		return $catalog;
	}

	/**
	 * Safely load and instantiate an AddonInterface class from the bundled add-ons directory.
	 *
	 * @param array<string, mixed> $manifest Parsed addon.json.
	 */
	private function instantiate_addon( string $dir, array $manifest ): ?AddonInterface {
		$entry_file  = basename( (string) ( $manifest['entry_file'] ?? 'Addon.php' ) );
		$entry_class = (string) ( $manifest['entry_class'] ?? '' );
		$full_path   = $dir . '/' . $entry_file;

		if ( '' === $entry_class || ! file_exists( $full_path ) ) {
			return null;
		}

		if ( ! class_exists( $entry_class, false ) ) {
			require_once $full_path;
		}

		if ( ! class_exists( $entry_class, false ) ) {
			return null;
		}

		$obj = new $entry_class();
		return $obj instanceof AddonInterface ? $obj : null;
	}

	private function sanitize_slug( string $slug ): string {
		$clean = preg_replace( '/[^a-z0-9\-]/', '', strtolower( $slug ) );
		return is_string( $clean ) ? $clean : '';
	}
}
