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
	 * Append chunk to part file using file append (memory efficient).
	 *
	 * @param string $tmp_path       Part file path.
	 * @param string $chunk_path     Uploaded chunk temp path.
	 * @param int    $chunk          Chunk index.
	 * @return true|\WP_Error
	 */
	private function append_chunk( $tmp_path, $chunk_path, $chunk ) {
		if ( 0 === $chunk ) {
			if ( ! copy( $chunk_path, $tmp_path ) ) {
				return new \WP_Error( 'mediupma_write_failed', __( 'Failed to write file.', 'medianest-upload-manager' ) );
			}
			return true;
		}

		$in  = fopen( $chunk_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$out = fopen( $tmp_path, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( false === $in || false === $out ) {
			if ( is_resource( $in ) ) {
				fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			if ( is_resource( $out ) ) {
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			return new \WP_Error( 'mediupma_write_failed', __( 'Failed to write file.', 'medianest-upload-manager' ) );
		}

		while ( ! feof( $in ) ) {
			$buffer = fread( $in, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( false === $buffer ) {
				break;
			}
			fwrite( $out, $buffer ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}

		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return true;
	}

	/**
	 * Handle duplicate file based on settings.
	 *
	 * @param string $abs_final Absolute final path.
	 * @return string|\WP_Error
	 */
	private function handle_duplicate( $abs_final ) {
		if ( ! file_exists( $abs_final ) ) {
			return $abs_final;
		}

		$handling = Settings::get( 'duplicate_handling', 'rename' );

		if ( 'skip' === $handling ) {
			return new \WP_Error( 'mediupma_duplicate', __( 'File already exists.', 'medianest-upload-manager' ) );
		}

		if ( 'overwrite' === $handling ) {
			wp_delete_file( $abs_final );
			return $abs_final;
		}

		$pathinfo  = pathinfo( $abs_final );
		$ext       = isset( $pathinfo['extension'] ) && '' !== $pathinfo['extension'] ? '.' . $pathinfo['extension'] : '';
		return trailingslashit( $pathinfo['dirname'] ) . $pathinfo['filename'] . '-' . gmdate( 'Ymd-His' ) . $ext;
	}

	/**
	 * Handle chunk upload and assemble final file.
	 *
	 * @return void
	 */
	public function handle_upload_chunk() {
		Capabilities::require_ajax( 'upload' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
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

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$chunk  = isset( $_POST['chunk'] ) ? absint( wp_unslash( $_POST['chunk'] ) ) : 0;
		$chunks = isset( $_POST['chunks'] ) ? absint( wp_unslash( $_POST['chunks'] ) ) : 0;

		$target_subdir_raw = isset( $_POST['targetSubdir'] ) ? sanitize_text_field( wp_unslash( $_POST['targetSubdir'] ) ) : '';
		$target_subdir     = trim( str_replace( '\\', '/', $target_subdir_raw ), " \t\n\r\0\x0B/" );

		if ( '' === $target_subdir ) {
			$default = Settings::get( 'default_target_folder', '' );
			$target_subdir = is_string( $default ) ? trim( $default, '/' ) : '';
		}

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

		$relative = '' !== $target_subdir ? $target_subdir . '/' . $original_name : $original_name;

		Hooks::before_upload( $relative );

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

		$append = $this->append_chunk( $tmp_path, $file['tmp_name'], $chunk );
		if ( is_wp_error( $append ) ) {
			wp_send_json_error( array( 'message' => $append->get_error_message() ), 500 );
		}

		$is_last = ( 0 === $chunks ) ? true : ( $chunk === ( $chunks - 1 ) );

		if ( ! $is_last ) {
			wp_send_json_success( array( 'message' => __( 'Chunk received.', 'medianest-upload-manager' ) ) );
		}

		if ( $max_bytes > 0 && file_exists( $tmp_path ) ) {
			$assembled_size = filesize( $tmp_path );
			if ( false !== $assembled_size && (int) $assembled_size > $max_bytes ) {
				wp_delete_file( $tmp_path );
				wp_send_json_error( array( 'message' => __( 'File exceeds maximum upload size.', 'medianest-upload-manager' ) ), 400 );
			}
		}

		$content_check = File_Validator::validate_upload( $tmp_path, $original_name );
		if ( is_wp_error( $content_check ) ) {
			wp_delete_file( $tmp_path );
			wp_send_json_error( array( 'message' => $content_check->get_error_message() ), 400 );
		}

		$abs_final = $this->handle_duplicate( $abs_final );
		if ( is_wp_error( $abs_final ) ) {
			wp_delete_file( $tmp_path );
			wp_send_json_error( array( 'message' => $abs_final->get_error_message() ), 409 );
		}

		if ( ! rename( $tmp_path, $abs_final ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $tmp_path );
			wp_send_json_error( array( 'message' => __( 'Failed to finalize file.', 'medianest-upload-manager' ) ), 500 );
		}

		$relative_done = Paths::relative_from_abs( $abs_final );
		if ( is_wp_error( $relative_done ) ) {
			$relative_done = $relative;
		}

		Hooks::after_upload( $relative_done );

		wp_send_json_success(
			array(
				'message'  => __( 'Upload completed.', 'medianest-upload-manager' ),
				'relative' => $relative_done,
			)
		);
	}
}
