<?php
/**
 * Authenticated staging file delivery.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class File_Server {
	/**
	 * Singleton.
	 *
	 * @var File_Server|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return File_Server
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_mediupma_serve_file', array( $this, 'serve_file' ) );
		add_action( 'template_redirect', array( $this, 'block_legacy_public_request' ) );
	}

	/**
	 * Serve a staging file to authorized users only.
	 *
	 * @return void
	 */
	public function serve_file() {
		if ( ! Capabilities::can( 'view' ) ) {
			status_header( 403 );
			exit;
		}

		$relative = isset( $_GET['relative'] ) ? sanitize_text_field( wp_unslash( $_GET['relative'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::output_file( $relative );
	}

	/**
	 * If a legacy public staging URL reaches WordPress, deny it.
	 *
	 * @return void
	 */
	public function block_legacy_public_request() {
		$base_url = Paths::base_url();
		if ( is_wp_error( $base_url ) ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$base_path   = (string) wp_parse_url( $base_url, PHP_URL_PATH );

		if ( '' === $path || '' === $base_path ) {
			return;
		}

		$path      = untrailingslashit( rawurldecode( $path ) );
		$base_path = untrailingslashit( rawurldecode( $base_path ) );

		if ( $path === $base_path || 0 === strpos( $path . '/', $base_path . '/' ) ) {
			status_header( 403 );
			nocache_headers();
			exit;
		}
	}

	/**
	 * Output a validated staging file.
	 *
	 * @param string $relative Relative path.
	 * @return void
	 */
	public static function output_file( $relative ) {
		$relative = Paths::sanitize_relative_path( $relative );
		if ( is_wp_error( $relative ) ) {
			status_header( 400 );
			exit;
		}

		$basename = basename( $relative );
		if ( Paths::is_internal_name( $basename ) ) {
			status_header( 403 );
			exit;
		}

		$abs = Paths::abs_path_from_relative( $relative );
		if ( is_wp_error( $abs ) || ! is_file( $abs ) || ! is_readable( $abs ) ) {
			status_header( 404 );
			exit;
		}

		$filetype = File_Validator::validate_file( $abs );
		$mime     = ( ! is_wp_error( $filetype ) && ! empty( $filetype['type'] ) ) ? $filetype['type'] : 'application/octet-stream';
		$size     = filesize( $abs );

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: inline; filename="' . rawurlencode( $basename ) . '"' );
		if ( false !== $size ) {
			header( 'Content-Length: ' . (string) $size );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $abs );
		exit;
	}
}
