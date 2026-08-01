<?php
/**
 * Import a file from the dedicated uploads subfolder into Media Library.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Importer {
	/**
	 * Singleton.
	 *
	 * @var Importer|null
	 */
	private static $instance = null;

	/**
	 * Capability.
	 *
	 * @var string
	 */
	const CAPABILITY = 'upload_files';

	/**
	 * Get instance.
	 *
	 * @return Importer
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_mediupma_import_file', array( $this, 'ajax_import_file' ) );
	}

	/**
	 * AJAX: import file into media library.
	 *
	 * @return void
	 */
	public function ajax_import_file() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'medianest-upload-manager' ) ), 403 );
		}

		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked above.
		$relative_raw = isset( $_POST['relative'] ) ? sanitize_text_field( wp_unslash( $_POST['relative'] ) ) : '';
		$relative     = ltrim( wp_normalize_path( $relative_raw ), '/' );
		if ( '' === $relative || false !== strpos( $relative, '../' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid file path.', 'medianest-upload-manager' ) ), 400 );
		}
		$abs = Paths::abs_path_from_relative( $relative );

		if ( is_wp_error( $abs ) ) {
			wp_send_json_error( array( 'message' => $abs->get_error_message() ), 400 );
		}

		if ( ! file_exists( $abs ) || ! is_file( $abs ) ) {
			wp_send_json_error( array( 'message' => __( 'File not found.', 'medianest-upload-manager' ) ), 404 );
		}

		$filetype = File_Validator::validate_file( $abs );
		if ( is_wp_error( $filetype ) ) {
			wp_send_json_error( array( 'message' => $filetype->get_error_message() ), 400 );
		}

		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			wp_send_json_error( array( 'message' => $uploads['error'] ), 500 );
		}

		$base_dir = Paths::base_dir();
		$base_url = Paths::base_url();

		if ( is_wp_error( $base_dir ) || is_wp_error( $base_url ) ) {
			$msg = is_wp_error( $base_dir ) ? $base_dir->get_error_message() : $base_url->get_error_message();
			wp_send_json_error( array( 'message' => $msg ), 500 );
		}

		// Create attachment pointing at existing file (no copy).
		$type = $filetype['type'];

		$url = trailingslashit( $base_url ) . str_replace( '%2F', '/', rawurlencode( $relative ) );

		$attachment = array(
			'post_mime_type' => $type,
			'post_title'     => sanitize_text_field( pathinfo( $abs, PATHINFO_FILENAME ) ),
			'post_content'   => '',
			'post_status'    => 'inherit',
			'guid'           => $url,
		);

		$attachment_id = wp_insert_attachment( $attachment, $abs, 0, true );
		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ), 500 );
		}

		// Ensure meta is generated (images etc.).
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$metadata = wp_generate_attachment_metadata( $attachment_id, $abs );
		if ( is_array( $metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		$edit_link = get_edit_post_link( $attachment_id, 'raw' );
		$edit_link = is_string( $edit_link ) ? esc_url_raw( $edit_link ) : '';

		wp_send_json_success(
			array(
				'attachmentId' => $attachment_id,
				'editLink'     => $edit_link,
				'url'          => esc_url_raw( (string) wp_get_attachment_url( $attachment_id ) ),
				'message'      => __( 'Imported into Media Library.', 'medianest-upload-manager' ),
			)
		);
	}
}
