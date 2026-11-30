<?php
/**
 * Installable, removable, and toggleable Add-on Manager for popular WordPress plugins.
 *
 * @package WpMcp\Addons
 */

namespace WpMcp\Addons;

use WpMcp\Mcp\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages bundled and uploaded plugin add-ons inside an isolated runtime directory.
 */
class AddonManager {

	/**
	 * Option key tracking active/inactive state of installed add-ons.
	 */
	public const STATE_OPTION = 'wp_mcp_addons_state';

	/**
	 * Option key tracking which bundled add-on slugs have been auto-seeded once.
	 */
	public const SEEDED_OPTION = 'wp_mcp_addons_seeded_slugs';

	/**
	 * Resolve bundled read-only catalog directory inside the plugin.
	 */
	public function get_bundled_dir(): string {
		return trailingslashit( WP_MCP_PATH ) . 'addons';
	}

	/**
	 * Resolve runtime directory where installed add-ons live (allowing install/delete).
	 */
	public function get_installed_dir(): string {
		$base = WP_CONTENT_DIR . '/uploads/wp-mcp-addons';

		if ( function_exists( 'wp_upload_dir' ) ) {
			$upload = wp_upload_dir();
			if ( ! empty( $upload['basedir'] ) ) {
				$base = trailingslashit( (string) $upload['basedir'] ) . 'wp-mcp-addons';
			}
		}

		/**
		 * Filter the directory path used to store installed WP-MCP add-ons.
		 *
		 * @param string $base Absolute directory path.
		 */
		return rtrim( (string) apply_filters( 'wp_mcp_addons_dir', $base ), '/\\' );
	}

	/**
	 * Seed any newly introduced bundled add-ons into the installed add-ons directory once.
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
			$this->copy_directory(
				$this->get_bundled_dir() . '/' . $slug,
				$this->get_installed_dir() . '/' . $slug
			);
			$seeded_slugs[] = $slug;
			if ( ! array_key_exists( $slug, $state ) ) {
				$state[ $slug ] = true;
			}
			$changed = true;
		}

		if ( $changed ) {
			$this->ensure_protection_files();
			update_option( self::STATE_OPTION, $state, false );
			update_option( self::SEEDED_OPTION, array_values( array_unique( $seeded_slugs ) ), false );
		}
	}

	/**
	 * Boot active installed add-ons onto the MCP Registry.
	 */
	public function boot_active_addons( Registry $registry ): void {
		$this->seed_bundled_addons();

		$installed = $this->scan_directory( $this->get_installed_dir() );
		$state     = $this->get_state();

		foreach ( $installed as $slug => $manifest ) {
			if ( empty( $state[ $slug ] ) ) {
				continue;
			}

			$instance = $this->instantiate_addon( $this->get_installed_dir() . '/' . $slug, $manifest );
			if ( null === $instance ) {
				continue;
			}

			if ( $instance->is_target_plugin_active() ) {
				$instance->register( $registry );
			}
		}
	}

	/**
	 * Return full catalog combining installed runtime add-ons and available bundled add-ons.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list_addons(): array {
		$this->seed_bundled_addons();

		$bundled   = $this->scan_directory( $this->get_bundled_dir() );
		$installed = $this->scan_directory( $this->get_installed_dir() );
		$state     = $this->get_state();
		$slugs     = array_values( array_unique( array_merge( array_keys( $bundled ), array_keys( $installed ) ) ) );
		sort( $slugs );

		$items = [];
		foreach ( $slugs as $slug ) {
			$is_installed = isset( $installed[ $slug ] );
			$is_bundled   = isset( $bundled[ $slug ] );
			$manifest     = $is_installed ? $installed[ $slug ] : $bundled[ $slug ];
			$is_active    = $is_installed && ! empty( $state[ $slug ] );

			$target_active = false;
			$dir           = $is_installed ? ( $this->get_installed_dir() . '/' . $slug ) : ( $this->get_bundled_dir() . '/' . $slug );
			$instance      = $this->instantiate_addon( $dir, $manifest );
			if ( $instance ) {
				$target_active = $instance->is_target_plugin_active();
			}

			$items[] = [
				'slug'                 => $slug,
				'name'                 => (string) ( $manifest['name'] ?? $slug ),
				'version'              => (string) ( $manifest['version'] ?? '1.0.0' ),
				'author'               => (string) ( $manifest['author'] ?? 'WP-MCP' ),
				'category'             => (string) ( $manifest['category'] ?? 'General' ),
				'target_plugin'        => (string) ( $manifest['target_plugin'] ?? '' ),
				'description'          => (string) ( $manifest['description'] ?? '' ),
				'tools'                => is_array( $manifest['tools'] ?? null ) ? $manifest['tools'] : [],
				'installed'            => $is_installed,
				'active'               => $is_active,
				'bundled'              => $is_bundled,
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
		$slug      = $this->sanitize_slug( $slug );
		$installed = $this->scan_directory( $this->get_installed_dir() );

		if ( ! isset( $installed[ $slug ] ) ) {
			return new \WP_Error( 'wp_mcp_addon_not_installed', __( 'Add-on is not installed.', 'wp-mcp' ) );
		}

		$state          = $this->get_state();
		$state[ $slug ] = $active;
		update_option( self::STATE_OPTION, $state, false );

		return [
			'slug'   => $slug,
			'active' => $active,
		];
	}

	/**
	 * Install a bundled add-on into the installed add-ons directory.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function install_bundled( string $slug ) {
		$slug    = $this->sanitize_slug( $slug );
		$bundled = $this->scan_directory( $this->get_bundled_dir() );

		if ( ! isset( $bundled[ $slug ] ) ) {
			return new \WP_Error( 'wp_mcp_addon_not_found', __( 'Bundled add-on not found.', 'wp-mcp' ) );
		}

		$src = $this->get_bundled_dir() . '/' . $slug;
		$dst = $this->get_installed_dir() . '/' . $slug;

		$copied = $this->copy_directory( $src, $dst );
		if ( ! $copied ) {
			return new \WP_Error( 'wp_mcp_addon_install_failed', __( 'Could not write add-on files to disk.', 'wp-mcp' ) );
		}

		$this->ensure_protection_files();
		$state          = $this->get_state();
		$state[ $slug ] = true;
		update_option( self::STATE_OPTION, $state, false );

		return [
			'slug'      => $slug,
			'installed' => true,
			'active'    => true,
		];
	}

	/**
	 * Install a custom add-on package from an uploaded ZIP archive with strict validation.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function install_from_zip( string $zip_path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new \WP_Error( 'wp_mcp_zip_unavailable', __( 'PHP ZipArchive extension is required.', 'wp-mcp' ) );
		}

		if ( ! file_exists( $zip_path ) ) {
			return new \WP_Error( 'wp_mcp_zip_missing', __( 'Uploaded ZIP file not found.', 'wp-mcp' ) );
		}

		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			return new \WP_Error( 'wp_mcp_zip_invalid', __( 'Unable to open ZIP archive.', 'wp-mcp' ) );
		}

		$manifest_json = null;
		$root_prefix   = '';
		$entries       = [];

		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );
			if ( false !== strpos( $name, '..' ) || 0 === strpos( $name, '/' ) || false !== strpos( $name, '\\' ) ) {
				$zip->close();
				return new \WP_Error( 'wp_mcp_zip_unsafe', __( 'Unsafe file path detected inside add-on archive.', 'wp-mcp' ) );
			}
			$entries[] = $name;
			if ( 'addon.json' === $name || preg_match( '#^[^/]+/addon\.json$#', $name ) ) {
				$manifest_json = $zip->getFromIndex( $i );
				$root_prefix   = false !== strpos( $name, '/' ) ? substr( $name, 0, strpos( $name, '/' ) + 1 ) : '';
			}
		}

		if ( ! is_string( $manifest_json ) ) {
			$zip->close();
			return new \WP_Error( 'wp_mcp_missing_manifest', __( 'Archive does not contain a valid addon.json manifest.', 'wp-mcp' ) );
		}

		$manifest = json_decode( $manifest_json, true );
		if ( ! is_array( $manifest ) || empty( $manifest['slug'] ) || empty( $manifest['entry_class'] ) ) {
			$zip->close();
			return new \WP_Error( 'wp_mcp_invalid_manifest', __( 'addon.json must define slug and entry_class.', 'wp-mcp' ) );
		}

		$slug = $this->sanitize_slug( (string) $manifest['slug'] );
		if ( '' === $slug ) {
			$zip->close();
			return new \WP_Error( 'wp_mcp_invalid_slug', __( 'Invalid add-on slug.', 'wp-mcp' ) );
		}

		$target_dir = $this->get_installed_dir() . '/' . $slug;
		if ( is_dir( $target_dir ) ) {
			$this->delete_directory( $target_dir );
		}
		if ( ! is_dir( $target_dir ) && ! mkdir( $target_dir, 0755, true ) && ! is_dir( $target_dir ) ) {
			$zip->close();
			return new \WP_Error( 'wp_mcp_mkdir_failed', __( 'Could not create target add-on directory.', 'wp-mcp' ) );
		}

		foreach ( $entries as $idx => $entry_name ) {
			if ( '' !== $root_prefix && 0 !== strpos( $entry_name, $root_prefix ) ) {
				continue;
			}
			$rel = substr( $entry_name, strlen( $root_prefix ) );
			if ( '' === $rel || '/' === substr( $rel, -1 ) ) {
				continue;
			}
			$dest_file = $target_dir . '/' . $rel;
			$dest_dir  = dirname( $dest_file );
			if ( ! is_dir( $dest_dir ) ) {
				mkdir( $dest_dir, 0755, true );
			}
			$contents = $zip->getFromIndex( $idx );
			if ( false !== $contents ) {
				file_put_contents( $dest_file, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}

		$zip->close();
		$this->ensure_protection_files();

		$state          = $this->get_state();
		$state[ $slug ] = true;
		update_option( self::STATE_OPTION, $state, false );

		return [
			'slug'      => $slug,
			'installed' => true,
			'active'    => true,
		];
	}

	/**
	 * Delete / uninstall an add-on package physically from the installed directory.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function uninstall( string $slug ) {
		$slug       = $this->sanitize_slug( $slug );
		$target_dir = $this->get_installed_dir() . '/' . $slug;

		if ( ! is_dir( $target_dir ) ) {
			return new \WP_Error( 'wp_mcp_addon_not_installed', __( 'Add-on is not installed.', 'wp-mcp' ) );
		}

		$this->delete_directory( $target_dir );

		$state = $this->get_state();
		unset( $state[ $slug ] );
		update_option( self::STATE_OPTION, $state, false );

		return [
			'slug'        => $slug,
			'uninstalled' => true,
		];
	}

	/**
	 * Load active/inactive boolean map from options.
	 *
	 * @return array<string, bool>
	 */
	private function get_state(): array {
		$state = get_option( self::STATE_OPTION, [] );
		return is_array( $state ) ? $state : [];
	}

	/**
	 * Scan an add-ons directory for valid addon.json manifests.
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
	 * Safely load and instantiate an AddonInterface class from a validated addon directory.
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

	private function copy_directory( string $src, string $dst ): bool {
		if ( ! is_dir( $src ) ) {
			return false;
		}
		if ( ! is_dir( $dst ) && ! mkdir( $dst, 0755, true ) && ! is_dir( $dst ) ) {
			return false;
		}

		$items = scandir( $src );
		if ( ! is_array( $items ) ) {
			return false;
		}

		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$s = $src . '/' . $item;
			$d = $dst . '/' . $item;
			if ( is_dir( $s ) ) {
				$this->copy_directory( $s, $d );
			} else {
				copy( $s, $d );
			}
		}

		return true;
	}

	private function delete_directory( string $dir ): bool {
		if ( ! is_dir( $dir ) ) {
			return false;
		}
		$items = scandir( $dir );
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				if ( '.' === $item || '..' === $item ) {
					continue;
				}
				$path = $dir . '/' . $item;
				if ( is_dir( $path ) ) {
					$this->delete_directory( $path );
				} else {
					@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
			}
		}
		return @rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Place index.php and .htaccess inside wp-mcp-addons to block direct web access.
	 */
	private function ensure_protection_files(): void {
		$dir = $this->get_installed_dir();
		if ( ! is_dir( $dir ) ) {
			@mkdir( $dir, 0755, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( is_dir( $dir ) ) {
			if ( ! file_exists( $dir . '/index.php' ) ) {
				@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			if ( ! file_exists( $dir . '/.htaccess' ) ) {
				@file_put_contents( $dir . '/.htaccess', "Deny from all\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}
}
