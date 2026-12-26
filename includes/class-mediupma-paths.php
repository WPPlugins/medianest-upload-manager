<?php
/**
 * Upload paths utilities.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Paths {
	/**
	 * Default base directory name under uploads.
	 *
	 * @var string
	 */
	const BASE_DIRNAME = 'medianest-upload-manager';

	/**
	 * Meta key for tracking imported source path.
	 *
	 * @var string
	 */
	const SOURCE_META_KEY = '_mediupma_source_relative';

	/**
	 * Option flag for one-time private storage migration.
	 *
	 * @var string
	 */
	const MIGRATED_OPTION = 'mediupma_private_storage_migrated';

	/**
	 * Get configured base folder name.
	 *
	 * @return string
	 */
	public static function folder_name() {
		if ( class_exists( __NAMESPACE__ . '\\Settings' ) ) {
			return Settings::base_folder_name();
		}
		return self::BASE_DIRNAME;
	}

	/**
	 * Get the base absolute directory path (ensure it exists).
	 *
	 * Staging files live in a private directory whenever possible so Nginx/Apache
	 * cannot serve them as public uploads.
	 *
	 * @return string|\WP_Error
	 */
	public static function base_dir() {
		$private = self::private_base_dir();
		if ( is_string( $private ) && '' !== $private ) {
			self::ensure_directory( $private );
			self::maybe_migrate_legacy_files( $private );
			self::harden_directory( $private );
			self::harden_legacy_public_dir();

			if ( ! is_dir( $private ) || ! wp_is_writable( $private ) ) {
				return new \WP_Error( 'mediupma_upload_dir_unwritable', __( 'Upload directory is not writable.', 'medianest-upload-manager' ) );
			}

			return $private;
		}

		$legacy = self::legacy_public_dir( true );
		if ( is_wp_error( $legacy ) ) {
			return $legacy;
		}

		self::harden_directory( $legacy );

		if ( ! is_dir( $legacy ) || ! wp_is_writable( $legacy ) ) {
			return new \WP_Error( 'mediupma_upload_dir_unwritable', __( 'Upload directory is not writable.', 'medianest-upload-manager' ) );
		}

		return $legacy;
	}

	/**
	 * Get the public uploads URL for the legacy staging folder.
	 *
	 * Direct file URLs are no longer used for serving; this remains for path checks.
	 *
	 * @return string|\WP_Error
	 */
	public static function base_url() {
		$uploads = wp_upload_dir( null, false );

		if ( ! empty( $uploads['error'] ) ) {
			return new \WP_Error( 'mediupma_upload_url_error', $uploads['error'] );
		}

		return trailingslashit( $uploads['baseurl'] ) . self::folder_name();
	}

	/**
	 * Legacy public staging directory under uploads.
	 *
	 * @param bool $create Whether to create the directory.
	 * @return string|\WP_Error
	 */
	public static function legacy_public_dir( $create = false ) {
		$uploads = wp_upload_dir( null, false );

		if ( ! empty( $uploads['error'] ) ) {
			return new \WP_Error( 'mediupma_upload_dir_error', $uploads['error'] );
		}

		$base = trailingslashit( $uploads['basedir'] ) . self::folder_name();

		if ( $create && ! file_exists( $base ) ) {
			wp_mkdir_p( $base );
		}

		return $base;
	}

	/**
	 * Private storage directory outside the web root when writable.
	 *
	 * @return string Empty string when private storage is unavailable.
	 */
	public static function private_base_dir() {
		$abspath = wp_normalize_path( untrailingslashit( ABSPATH ) );
		$parent  = wp_normalize_path( dirname( $abspath ) );

		if ( '' === $parent || $parent === $abspath ) {
			return '';
		}

		$slug = 'mediupma-private-' . substr( hash( 'sha256', $abspath . ( defined( 'AUTH_KEY' ) ? AUTH_KEY : 'mediupma' ) ), 0, 16 );
		$dir  = trailingslashit( $parent ) . $slug . '/' . self::folder_name();
		$dir  = wp_normalize_path( $dir );

		if ( self::path_is_inside( $dir, $abspath ) ) {
			return '';
		}

		if ( ! self::ensure_directory( dirname( $dir ) ) ) {
			return '';
		}

		if ( ! self::ensure_directory( $dir ) ) {
			return '';
		}

		if ( ! wp_is_writable( $dir ) ) {
			return '';
		}

		return $dir;
	}

	/**
	 * Normalize and validate a relative path (prevents traversal).
	 *
	 * @param string $relative Relative path from base dir.
	 * @return string|\WP_Error
	 */
	public static function sanitize_relative_path( $relative ) {
		$relative = (string) $relative;
		$relative = wp_unslash( $relative );
		$relative = str_replace( '\\', '/', $relative );
		$relative = ltrim( $relative, '/' );
		$relative = preg_replace( '#/+#', '/', $relative );

		if ( '' === $relative || false !== strpos( $relative, '../' ) || 0 === strpos( $relative, '..' ) ) {
			return new \WP_Error( 'mediupma_bad_path', __( 'Invalid path.', 'medianest-upload-manager' ) );
		}

		$parts = explode( '/', $relative );
		$clean = array();
		foreach ( $parts as $part ) {
			$part = sanitize_file_name( $part );
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return new \WP_Error( 'mediupma_bad_path_segment', __( 'Invalid path segment.', 'medianest-upload-manager' ) );
			}
			$clean[] = $part;
		}

		return implode( '/', $clean );
	}

	/**
	 * Get absolute file path for a relative path under base dir.
	 *
	 * @param string $relative Relative path.
	 * @return string|\WP_Error
	 */
	public static function abs_path_from_relative( $relative ) {
		$base = self::base_dir();
		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$relative = self::sanitize_relative_path( $relative );
		if ( is_wp_error( $relative ) ) {
			return $relative;
		}

		$abs       = wp_normalize_path( trailingslashit( $base ) . $relative );
		$base_norm = wp_normalize_path( trailingslashit( $base ) );

		if ( 0 !== strpos( $abs, $base_norm ) ) {
			return new \WP_Error( 'mediupma_path_escape', __( 'Path is outside the allowed directory.', 'medianest-upload-manager' ) );
		}

		return $abs;
	}

	/**
	 * Get relative path from absolute path.
	 *
	 * @param string $abs Absolute path.
	 * @return string|\WP_Error
	 */
	public static function relative_from_abs( $abs ) {
		$base = self::base_dir();
		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$abs       = wp_normalize_path( $abs );
		$base_norm = wp_normalize_path( trailingslashit( $base ) );

		if ( 0 !== strpos( $abs, $base_norm ) ) {
			return new \WP_Error( 'mediupma_path_escape', __( 'Path is outside the allowed directory.', 'medianest-upload-manager' ) );
		}

		return ltrim( str_replace( $base_norm, '', $abs ), '/' );
	}

	/**
	 * Get an authenticated URL for a relative path.
	 *
	 * @param string $relative Relative path.
	 * @return string|\WP_Error
	 */
	public static function url_from_relative( $relative ) {
		$relative = self::sanitize_relative_path( $relative );
		if ( is_wp_error( $relative ) ) {
			return $relative;
		}

		return add_query_arg(
			array(
				'action'   => 'mediupma_serve_file',
				'relative' => $relative,
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Directory used for in-progress chunk uploads.
	 *
	 * @return string|\WP_Error
	 */
	public static function chunks_dir() {
		$base = self::base_dir();
		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$dir = trailingslashit( $base ) . '.chunks';
		if ( ! self::ensure_directory( $dir ) ) {
			return new \WP_Error( 'mediupma_chunks_unwritable', __( 'Upload directory is not writable.', 'medianest-upload-manager' ) );
		}

		self::harden_directory( $dir );
		return $dir;
	}

	/**
	 * Add protection files to reduce listing, execution, and direct-download risk.
	 *
	 * @param string $dir Absolute directory path.
	 * @return void
	 */
	public static function harden_directory( $dir ) {
		if ( ! is_string( $dir ) || '' === $dir || ! is_dir( $dir ) ) {
			return;
		}

		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		$htaccess = trailingslashit( $dir ) . '.htaccess';
		$rules    = "# MediaNest Upload Manager\n";
		$rules   .= "<IfModule mod_authz_core.c>\n";
		$rules   .= "  Require all denied\n";
		$rules   .= "</IfModule>\n";
		$rules   .= "<IfModule !mod_authz_core.c>\n";
		$rules   .= "  Order allow,deny\n";
		$rules   .= "  Deny from all\n";
		$rules   .= "</IfModule>\n";
		self::write_protection_file( $htaccess, $rules );

		$web_config  = trailingslashit( $dir ) . 'web.config';
		$config_xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
		$config_xml .= "<configuration>\n";
		$config_xml .= "  <system.webServer>\n";
		$config_xml .= "    <authorization>\n";
		$config_xml .= "      <deny users=\"*\" />\n";
		$config_xml .= "    </authorization>\n";
		$config_xml .= "  </system.webServer>\n";
		$config_xml .= "</configuration>\n";
		self::write_protection_file( $web_config, $config_xml );
	}

	/**
	 * Get a WP_Filesystem instance.
	 *
	 * @return \WP_Filesystem_Base|\WP_Error
	 */
	public static function filesystem() {
		global $wp_filesystem;

		if ( $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return $wp_filesystem;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		$ok = \WP_Filesystem();
		if ( ! $ok || ! ( $wp_filesystem instanceof \WP_Filesystem_Base ) ) {
			return new \WP_Error( 'mediupma_filesystem_unavailable', __( 'Filesystem unavailable.', 'medianest-upload-manager' ) );
		}

		return $wp_filesystem;
	}

	/**
	 * Remove an empty directory using WP_Filesystem.
	 *
	 * @param string $dir Absolute directory path.
	 * @return bool
	 */
	public static function remove_directory( $dir ) {
		$fs = self::filesystem();
		if ( is_wp_error( $fs ) || ! is_string( $dir ) || '' === $dir ) {
			return false;
		}

		return (bool) $fs->rmdir( $dir, false );
	}

	/**
	 * Move an uploaded temp file to a destination path.
	 *
	 * @param string $tmp_name    Temporary uploaded file path.
	 * @param string $destination Destination absolute path.
	 * @return bool
	 */
	public static function move_uploaded_file( $tmp_name, $destination ) {
		if ( ! is_string( $tmp_name ) || '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			return false;
		}

		$fs = self::filesystem();
		if ( is_wp_error( $fs ) ) {
			return false;
		}

		return (bool) $fs->move( $tmp_name, $destination, true );
	}

	/**
	 * Ensure base directory exists (activation helper).
	 *
	 * @return void
	 */
	public static function ensure_base_dir() {
		$base = self::base_dir();
		if ( ! is_wp_error( $base ) ) {
			self::harden_directory( $base );
			self::harden_legacy_public_dir();
		}
	}

	/**
	 * Delete staging directories on uninstall if configured.
	 *
	 * @return void
	 */
	public static function maybe_delete_on_uninstall() {
		if ( ! Settings::get( 'uninstall_delete_files', false ) ) {
			return;
		}

		$private = self::private_base_dir();
		if ( is_string( $private ) && is_dir( $private ) ) {
			self::delete_directory_recursive( $private );
			$parent = dirname( $private );
			if ( is_dir( $parent ) ) {
				self::remove_directory( $parent );
			}
		}

		$legacy = self::legacy_public_dir( false );
		if ( ! is_wp_error( $legacy ) && is_dir( $legacy ) ) {
			self::delete_directory_recursive( $legacy );
		}

		delete_option( self::MIGRATED_OPTION );
	}

	/**
	 * Whether a filename is an internal protection/temp file.
	 *
	 * @param string $name Basename.
	 * @return bool
	 */
	public static function is_internal_name( $name ) {
		$name = (string) $name;
		return in_array( $name, array( 'index.php', '.htaccess', 'web.config', '.chunks' ), true ) || (bool) preg_match( '/\.part$/', $name );
	}

	/**
	 * Recursively delete a directory.
	 *
	 * @param string $dir Directory path.
	 * @return void
	 */
	private static function delete_directory_recursive( $dir ) {
		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $entries ) ) {
			return;
		}

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$path = trailingslashit( $dir ) . $entry;
			if ( is_dir( $path ) ) {
				self::delete_directory_recursive( $path );
			} else {
				wp_delete_file( $path );
			}
		}

		self::remove_directory( $dir );
	}

	/**
	 * Create a directory if needed.
	 *
	 * @param string $dir Absolute directory.
	 * @return bool
	 */
	private static function ensure_directory( $dir ) {
		if ( ! is_string( $dir ) || '' === $dir ) {
			return false;
		}

		if ( is_dir( $dir ) ) {
			return true;
		}

		return (bool) wp_mkdir_p( $dir );
	}

	/**
	 * Whether a path is inside another path.
	 *
	 * @param string $path   Candidate path.
	 * @param string $parent Parent path.
	 * @return bool
	 */
	private static function path_is_inside( $path, $parent ) {
		$path   = strtolower( wp_normalize_path( $path ) );
		$parent = strtolower( trailingslashit( wp_normalize_path( $parent ) ) );
		return 0 === strpos( trailingslashit( $path ), $parent ) || $path === untrailingslashit( $parent );
	}

	/**
	 * Write a protection file when missing or outdated.
	 *
	 * @param string $path     File path.
	 * @param string $contents File contents.
	 * @return void
	 */
	private static function write_protection_file( $path, $contents ) {
		$current = file_exists( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
		if ( $current === $contents ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $path, $contents );
	}

	/**
	 * Keep a deny-all stub in the old public uploads folder.
	 *
	 * @return void
	 */
	private static function harden_legacy_public_dir() {
		$legacy = self::legacy_public_dir( true );
		if ( is_wp_error( $legacy ) ) {
			return;
		}
		self::harden_directory( $legacy );
	}

	/**
	 * Move leftover public staging files into private storage.
	 *
	 * @param string $private_dir Private destination.
	 * @return void
	 */
	private static function maybe_migrate_legacy_files( $private_dir ) {
		$legacy = self::legacy_public_dir( false );
		if ( is_wp_error( $legacy ) || ! is_dir( $legacy ) ) {
			update_option( self::MIGRATED_OPTION, 1, false );
			return;
		}

		$legacy_norm  = wp_normalize_path( $legacy );
		$private_norm = wp_normalize_path( $private_dir );
		if ( $legacy_norm === $private_norm ) {
			return;
		}

		self::move_legacy_contents( $legacy, $private_dir );
		update_option( self::MIGRATED_OPTION, 1, false );
	}

	/**
	 * Recursively move user files from the public folder to private storage.
	 *
	 * @param string $source Source directory.
	 * @param string $dest   Destination directory.
	 * @return void
	 */
	private static function move_legacy_contents( $source, $dest ) {
		$entries = @scandir( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $entries ) ) {
			return;
		}

		if ( ! is_dir( $dest ) ) {
			wp_mkdir_p( $dest );
		}

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry || self::is_internal_name( $entry ) ) {
				continue;
			}

			$from = trailingslashit( $source ) . $entry;
			$to   = trailingslashit( $dest ) . $entry;

			if ( is_dir( $from ) ) {
				self::move_legacy_contents( $from, $to );
				$left = @scandir( $from ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$left = is_array( $left ) ? array_diff( $left, array( '.', '..', 'index.php', '.htaccess', 'web.config' ) ) : array();
				if ( empty( $left ) ) {
					wp_delete_file( trailingslashit( $from ) . 'index.php' );
					wp_delete_file( trailingslashit( $from ) . '.htaccess' );
					wp_delete_file( trailingslashit( $from ) . 'web.config' );
					self::remove_directory( $from );
				}
				continue;
			}

			if ( ! is_file( $from ) ) {
				continue;
			}

			if ( file_exists( $to ) ) {
				wp_delete_file( $from );
				continue;
			}

			$moved = @rename( $from, $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! $moved && copy( $from, $to ) ) {
				wp_delete_file( $from );
			}
		}
	}
}
