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
	 * @return string|\WP_Error
	 */
	public static function base_dir() {
		$uploads = wp_upload_dir( null, false );

		if ( ! empty( $uploads['error'] ) ) {
			return new \WP_Error( 'mediupma_upload_dir_error', $uploads['error'] );
		}

		$base = trailingslashit( $uploads['basedir'] ) . self::folder_name();

		if ( ! file_exists( $base ) ) {
			wp_mkdir_p( $base );
		}

		self::harden_directory( $base );

		if ( ! is_dir( $base ) || ! wp_is_writable( $base ) ) {
			return new \WP_Error( 'mediupma_upload_dir_unwritable', __( 'Upload directory is not writable.', 'medianest-upload-manager' ) );
		}

		return $base;
	}

	/**
	 * Get the base URL.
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
	 * Get public URL for a relative path.
	 *
	 * @param string $relative Relative path.
	 * @return string|\WP_Error
	 */
	public static function url_from_relative( $relative ) {
		$base_url = self::base_url();
		if ( is_wp_error( $base_url ) ) {
			return $base_url;
		}

		$relative = self::sanitize_relative_path( $relative );
		if ( is_wp_error( $relative ) ) {
			return $relative;
		}

		$parts           = explode( '/', $relative );
		$encoded_parts   = array_map( 'rawurlencode', $parts );
		$encoded_relative = implode( '/', $encoded_parts );

		return trailingslashit( $base_url ) . $encoded_relative;
	}

	/**
	 * Add index.php and .htaccess to reduce directory listing and PHP execution risk.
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
		if ( ! file_exists( $htaccess ) ) {
			$rules  = "# MediaNest Upload Manager\n";
			$rules .= "<FilesMatch \"\\.(php|phtml|php3|php4|php5|phps|pl|py|jsp|asp|sh|cgi)$\">\n";
			$rules .= "  <IfModule mod_authz_core.c>\n";
			$rules .= "    Require all denied\n";
			$rules .= "  </IfModule>\n";
			$rules .= "  <IfModule !mod_authz_core.c>\n";
			$rules .= "    Order allow,deny\n";
			$rules .= "    Deny from all\n";
			$rules .= "  </IfModule>\n";
			$rules .= "</FilesMatch>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $htaccess, $rules );
		}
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
		}
	}

	/**
	 * Delete entire staging directory on uninstall if configured.
	 *
	 * @return void
	 */
	public static function maybe_delete_on_uninstall() {
		if ( ! Settings::get( 'uninstall_delete_files', false ) ) {
			return;
		}

		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return;
		}

		$base = wp_normalize_path( trailingslashit( $uploads['basedir'] ) . self::folder_name() );
		if ( ! is_dir( $base ) ) {
			return;
		}

		self::delete_directory_recursive( $base );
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

		@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
