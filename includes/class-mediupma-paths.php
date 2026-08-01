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
	 * Base directory name under uploads.
	 *
	 * @var string
	 */
	const BASE_DIRNAME = 'medianest-upload-manager';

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

		$base = trailingslashit( $uploads['basedir'] ) . self::BASE_DIRNAME;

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

		return trailingslashit( $uploads['baseurl'] ) . self::BASE_DIRNAME;
	}

	/**
	 * Normalize and validate a relative path (prevents traversal).
	 *
	 * Allows nested folders (e.g. folder/sub/file.pdf).
	 *
	 * @param string $relative Relative path from base dir.
	 * @return string|\WP_Error
	 */
	public static function sanitize_relative_path( $relative ) {
		$relative = (string) $relative;
		$relative = wp_unslash( $relative );
		$relative = str_replace( '\\', '/', $relative );
		$relative = ltrim( $relative, '/' );

		// Remove any accidental double slashes.
		$relative = preg_replace( '#/+#', '/', $relative );

		// Disallow traversal / absolute.
		if ( '' === $relative || false !== strpos( $relative, '../' ) || 0 === strpos( $relative, '..' ) ) {
			return new \WP_Error( 'mediupma_bad_path', __( 'Invalid path.', 'medianest-upload-manager' ) );
		}

		// Each segment: keep common safe chars.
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

		// Ensure computed path stays inside base.
		if ( 0 !== strpos( $abs, $base_norm ) ) {
			return new \WP_Error( 'mediupma_path_escape', __( 'Path is outside the allowed directory.', 'medianest-upload-manager' ) );
		}

		return $abs;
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
			$rules = "# MediaNest Upload Manager\n";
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
}
