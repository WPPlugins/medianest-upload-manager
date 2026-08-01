<?php
/**
 * Chunked uploader (Plupload -> admin-ajax).
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Uploader {
	/**
	 * Singleton.
	 *
	 * @var Uploader|null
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
	 * @return Uploader
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_mediupma_upload_chunk', array( $this, 'handle_upload_chunk' ) );
	}

	/**
	 * Get filesystem instance.
	 *
	 * @return \WP_Filesystem_Base|\WP_Error
	 */
	private function filesystem() {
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
	 * Handle chunk upload and assemble final file.
	 *
	 * @return void
	 */
	public function handle_upload_chunk() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Permission denied.', 'medianest-upload-manager' ) ),
				403
			);
		}

		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File upload; validated below with is_uploaded_file, size, error code.
		$file = isset( $_FILES['file'] ) ? $_FILES['file'] : null;
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_string( $file['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file provided.', 'medianest-upload-manager' ) ), 400 );
		}

		if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			wp_send_json_error( array( 'message' => __( 'Upload failed.', 'medianest-upload-manager' ) ), 400 );
		}

		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid upload.', 'medianest-upload-manager' ) ), 400 );
		}

		$max_bytes = wp_max_upload_size();
		if ( $max_bytes > 0 && isset( $file['size'] ) && (int) $file['size'] > $max_bytes ) {
			wp_send_json_error( array( 'message' => __( 'File exceeds maximum upload size.', 'medianest-upload-manager' ) ), 400 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by check_ajax_referer() above; inputs sanitized below.
		$chunk  = isset( $_POST['chunk'] ) ? absint( wp_unslash( $_POST['chunk'] ) ) : 0;
		$chunks = isset( $_POST['chunks'] ) ? absint( wp_unslash( $_POST['chunks'] ) ) : 0;

		$target_subdir_raw = isset( $_POST['targetSubdir'] ) ? sanitize_text_field( wp_unslash( $_POST['targetSubdir'] ) ) : '';
		$target_subdir     = trim( str_replace( '\\', '/', $target_subdir_raw ), " \t\n\r\0\x0B/" );

		$original_name = isset( $_POST['name'] ) ? sanitize_file_name( (string) wp_unslash( $_POST['name'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' === $original_name ) {
			$original_name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		}
		if ( '' === $original_name ) {
			wp_send_json_error( array( 'message' => __( 'Invalid file name.', 'medianest-upload-manager' ) ), 400 );
		}

		$filetype = File_Validator::validate_filename( $original_name );
		if ( is_wp_error( $filetype ) ) {
			wp_send_json_error( array( 'message' => $filetype->get_error_message() ), 400 );
		}

		$relative = $original_name;
		if ( '' !== $target_subdir ) {
			$relative = $target_subdir . '/' . $original_name;
		}

		$abs_final = Paths::abs_path_from_relative( $relative );
		if ( is_wp_error( $abs_final ) ) {
			wp_send_json_error( array( 'message' => $abs_final->get_error_message() ), 400 );
		}

		$dir_final = dirname( $abs_final );
		if ( ! file_exists( $dir_final ) ) {
			wp_mkdir_p( $dir_final );
		}
		Paths::harden_directory( $dir_final );
		if ( ! is_dir( $dir_final ) || ! wp_is_writable( $dir_final ) ) {
			wp_send_json_error( array( 'message' => __( 'Target directory not writable.', 'medianest-upload-manager' ) ), 500 );
		}

		$tmp_path = $abs_final . '.part';

		$fs = $this->filesystem();
		if ( is_wp_error( $fs ) ) {
			wp_send_json_error( array( 'message' => $fs->get_error_message() ), 500 );
		}

		$chunk_contents = $fs->get_contents( $file['tmp_name'] );
		if ( false === $chunk_contents ) {
			wp_send_json_error( array( 'message' => __( 'Failed to read upload.', 'medianest-upload-manager' ) ), 500 );
		}

		if ( 0 === $chunk ) {
			$ok = $fs->put_contents( $tmp_path, $chunk_contents, FS_CHMOD_FILE );
		} else {
			$existing = $fs->exists( $tmp_path ) ? $fs->get_contents( $tmp_path ) : '';
			if ( false === $existing ) {
				wp_send_json_error( array( 'message' => __( 'Failed to write file.', 'medianest-upload-manager' ) ), 500 );
			}
			$ok = $fs->put_contents( $tmp_path, $existing . $chunk_contents, FS_CHMOD_FILE );
		}

		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'Failed to write file.', 'medianest-upload-manager' ) ), 500 );
		}

		$is_last = ( 0 === $chunks ) ? true : ( $chunk === ( $chunks - 1 ) );

		if ( $is_last ) {
			if ( $max_bytes > 0 && file_exists( $tmp_path ) ) {
				$assembled_size = filesize( $tmp_path );
				if ( false !== $assembled_size && (int) $assembled_size > $max_bytes ) {
					$fs->delete( $tmp_path );
					wp_send_json_error( array( 'message' => __( 'File exceeds maximum upload size.', 'medianest-upload-manager' ) ), 400 );
				}
			}

			$content_check = File_Validator::validate_upload( $tmp_path, $original_name );
			if ( is_wp_error( $content_check ) ) {
				$fs->delete( $tmp_path );
				wp_send_json_error( array( 'message' => $content_check->get_error_message() ), 400 );
			}

			// Atomic-ish final rename.
			if ( file_exists( $abs_final ) ) {
				// If file exists, suffix with timestamp.
				$pathinfo = pathinfo( $abs_final );
				$suffix   = '-' . gmdate( 'Ymd-His' );
				$ext      = isset( $pathinfo['extension'] ) && '' !== $pathinfo['extension'] ? '.' . $pathinfo['extension'] : '';
				$abs_final = trailingslashit( $pathinfo['dirname'] ) . $pathinfo['filename'] . $suffix . $ext;
			}

			$ok = $fs->move( $tmp_path, $abs_final, true );
			if ( ! $ok ) {
				wp_send_json_error( array( 'message' => __( 'Failed to finalize file.', 'medianest-upload-manager' ) ), 500 );
			}

			$base = Paths::base_dir();
			$base = is_wp_error( $base ) ? '' : wp_normalize_path( trailingslashit( $base ) );

			$relative_done = $base ? ltrim( str_replace( $base, '', wp_normalize_path( $abs_final ) ), '/' ) : $relative;

			wp_send_json_success(
				array(
					'message'  => __( 'Upload completed.', 'medianest-upload-manager' ),
					'relative' => $relative_done,
				)
			);
		}

		wp_send_json_success(
			array(
				'message' => __( 'Chunk received.', 'medianest-upload-manager' ),
			)
		);
	}
}
