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
		add_action( 'wp_ajax_mediupma_admin_upload', array( $this, 'handle_admin_upload' ) );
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
	public function handle_duplicate( $abs_final ) {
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
		$chunk     = isset( $_POST['chunk'] ) ? absint( wp_unslash( $_POST['chunk'] ) ) : 0;
		$chunks    = isset( $_POST['chunks'] ) ? absint( wp_unslash( $_POST['chunks'] ) ) : 0;
		$upload_id = isset( $_POST['uploadId'] ) ? preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) wp_unslash( $_POST['uploadId'] ) ) : '';

		$target_subdir_raw = isset( $_POST['targetSubdir'] ) ? sanitize_text_field( wp_unslash( $_POST['targetSubdir'] ) ) : '';
		$target_subdir     = trim( str_replace( '\\', '/', $target_subdir_raw ), " \t\n\r\0\x0B/" );

		if ( '' === $target_subdir ) {
			$default = Settings::get( 'default_target_folder', '' );
			$target_subdir = is_string( $default ) ? trim( $default, '/' ) : '';
		}

		$original_name = isset( $_POST['name'] ) ? sanitize_file_name( (string) wp_unslash( $_POST['name'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' === $upload_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid upload session.', 'medianest-upload-manager' ) ), 400 );
		}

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

		if ( '' !== $target_subdir ) {
			$target_check = Paths::sanitize_relative_path( $target_subdir );
			if ( is_wp_error( $target_check ) ) {
				wp_send_json_error( array( 'message' => $target_check->get_error_message() ), 400 );
			}
			$target_subdir = $target_check;
		}

		$relative = '' !== $target_subdir ? $target_subdir . '/' . $original_name : $original_name;
		$session  = $this->resolve_chunk_session( $upload_id, $chunk, $chunks, $original_name, $relative );
		if ( is_wp_error( $session ) ) {
			wp_send_json_error( array( 'message' => $session->get_error_message() ), 400 );
		}

		Hooks::before_upload( $relative );

		$abs_final = Paths::abs_path_from_relative( $relative );
		if ( is_wp_error( $abs_final ) ) {
			$this->cleanup_chunk_session( $upload_id, $session );
			wp_send_json_error( array( 'message' => $abs_final->get_error_message() ), 400 );
		}

		$dir_final = dirname( $abs_final );
		if ( ! file_exists( $dir_final ) ) {
			wp_mkdir_p( $dir_final );
		}
		Paths::harden_directory( $dir_final );

		if ( ! is_dir( $dir_final ) || ! wp_is_writable( $dir_final ) ) {
			$this->cleanup_chunk_session( $upload_id, $session );
			wp_send_json_error( array( 'message' => __( 'Target directory not writable.', 'medianest-upload-manager' ) ), 500 );
		}

		$tmp_path = (string) $session['part'];

		$append = $this->append_chunk( $tmp_path, $file['tmp_name'], $chunk );
		if ( is_wp_error( $append ) ) {
			$this->cleanup_chunk_session( $upload_id, $session );
			wp_send_json_error( array( 'message' => $append->get_error_message() ), 500 );
		}

		$session['next_chunk'] = $chunk + 1;
		$this->store_chunk_session( $upload_id, $session );

		$is_last = ( 0 === $chunks ) ? true : ( $chunk === ( $chunks - 1 ) );

		if ( ! $is_last ) {
			wp_send_json_success( array( 'message' => __( 'Chunk received.', 'medianest-upload-manager' ) ) );
		}

		if ( $max_bytes > 0 && file_exists( $tmp_path ) ) {
			$assembled_size = filesize( $tmp_path );
			if ( false !== $assembled_size && (int) $assembled_size > $max_bytes ) {
				$this->cleanup_chunk_session( $upload_id, $session );
				wp_send_json_error( array( 'message' => __( 'File exceeds maximum upload size.', 'medianest-upload-manager' ) ), 400 );
			}
		}

		$content_check = File_Validator::validate_upload( $tmp_path, $original_name );
		if ( is_wp_error( $content_check ) ) {
			$this->cleanup_chunk_session( $upload_id, $session );
			wp_send_json_error( array( 'message' => $content_check->get_error_message() ), 400 );
		}

		$abs_final = $this->handle_duplicate( $abs_final );
		if ( is_wp_error( $abs_final ) ) {
			$this->cleanup_chunk_session( $upload_id, $session );
			wp_send_json_error( array( 'message' => $abs_final->get_error_message() ), 409 );
		}

		if ( ! rename( $tmp_path, $abs_final ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			$this->cleanup_chunk_session( $upload_id, $session );
			wp_send_json_error( array( 'message' => __( 'Failed to finalize file.', 'medianest-upload-manager' ) ), 500 );
		}

		delete_transient( $this->chunk_session_key( $upload_id ) );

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

	/**
	 * Handle non-chunked admin uploads such as folder upload.
	 *
	 * @return void
	 */
	public function handle_admin_upload() {
		Capabilities::require_ajax( 'upload' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file = isset( $_FILES['file'] ) ? $_FILES['file'] : null;
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file provided.', 'medianest-upload-manager' ) ), 400 );
		}

		$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$target = isset( $_POST['targetSubdir'] ) ? sanitize_text_field( wp_unslash( $_POST['targetSubdir'] ) ) : '';

		$result = $this->store_simple_upload( $file, $name, $target );
		if ( is_wp_error( $result ) ) {
			$status = ( 'mediupma_duplicate' === $result->get_error_code() ) ? 409 : 400;
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Save a non-chunked upload into a target folder.
	 *
	 * @param array<string, mixed> $file   Uploaded file array.
	 * @param string               $name   Sanitized filename.
	 * @param string               $target Target subdirectory.
	 * @return array<string, string>|\WP_Error
	 */
	public function store_simple_upload( $file, $name, $target ) {
		$filetype = File_Validator::validate_filename( $name );
		if ( is_wp_error( $filetype ) ) {
			return $filetype;
		}

		$content_check = File_Validator::validate_upload( $file['tmp_name'], $name );
		if ( is_wp_error( $content_check ) ) {
			return $content_check;
		}

		$max_bytes = wp_max_upload_size();
		if ( $max_bytes > 0 && isset( $file['size'] ) && (int) $file['size'] > $max_bytes ) {
			return new \WP_Error( 'mediupma_too_large', __( 'File exceeds maximum upload size.', 'medianest-upload-manager' ) );
		}

		$target = trim( str_replace( '\\', '/', (string) $target ), '/' );
		if ( '' !== $target ) {
			$target_check = Paths::sanitize_relative_path( $target );
			if ( is_wp_error( $target_check ) ) {
				return $target_check;
			}
			$target = $target_check;
		}

		$relative = '' !== $target ? $target . '/' . $name : $name;
		$abs      = Paths::abs_path_from_relative( $relative );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}

		$dir = dirname( $abs );
		wp_mkdir_p( $dir );
		Paths::harden_directory( $dir );

		if ( file_exists( $abs ) ) {
			$abs = $this->handle_duplicate( $abs );
			if ( is_wp_error( $abs ) ) {
				return $abs;
			}
			$relative = Paths::relative_from_abs( $abs );
			if ( is_wp_error( $relative ) ) {
				return $relative;
			}
		}

		if ( ! Paths::move_uploaded_file( $file['tmp_name'], $abs ) ) {
			return new \WP_Error( 'mediupma_save_failed', __( 'Failed to save file.', 'medianest-upload-manager' ) );
		}

		Hooks::after_upload( $relative );

		return array(
			'message'  => __( 'Upload completed.', 'medianest-upload-manager' ),
			'relative' => $relative,
		);
	}

	/**
	 * Create or validate a chunk upload session.
	 *
	 * @param string $upload_id     Client upload ID.
	 * @param int    $chunk         Chunk index.
	 * @param int    $chunks        Total chunks.
	 * @param string $original_name File name.
	 * @param string $relative      Relative destination.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function resolve_chunk_session( $upload_id, $chunk, $chunks, $original_name, $relative ) {
		$key     = $this->chunk_session_key( $upload_id );
		$session = get_transient( $key );

		if ( 0 === (int) $chunk ) {
			$chunks_dir = Paths::chunks_dir();
			if ( is_wp_error( $chunks_dir ) ) {
				return $chunks_dir;
			}

			$part = trailingslashit( $chunks_dir ) . hash( 'sha256', get_current_user_id() . '|' . $upload_id ) . '.part';
			if ( file_exists( $part ) ) {
				wp_delete_file( $part );
			}

			$session = array(
				'user_id'    => get_current_user_id(),
				'name'       => $original_name,
				'relative'   => $relative,
				'chunks'     => (int) $chunks,
				'next_chunk' => 0,
				'part'       => $part,
			);
			$this->store_chunk_session( $upload_id, $session );
			return $session;
		}

		if ( ! is_array( $session ) ) {
			return new \WP_Error( 'mediupma_bad_session', __( 'Invalid upload session.', 'medianest-upload-manager' ) );
		}

		if ( (int) $session['user_id'] !== get_current_user_id() ) {
			return new \WP_Error( 'mediupma_bad_session', __( 'Invalid upload session.', 'medianest-upload-manager' ) );
		}

		if ( (string) $session['name'] !== (string) $original_name || (string) $session['relative'] !== (string) $relative ) {
			return new \WP_Error( 'mediupma_bad_session', __( 'Invalid upload session.', 'medianest-upload-manager' ) );
		}

		if ( (int) $session['next_chunk'] !== (int) $chunk ) {
			return new \WP_Error( 'mediupma_bad_session', __( 'Invalid upload session.', 'medianest-upload-manager' ) );
		}

		if ( empty( $session['part'] ) || ! is_string( $session['part'] ) ) {
			return new \WP_Error( 'mediupma_bad_session', __( 'Invalid upload session.', 'medianest-upload-manager' ) );
		}

		return $session;
	}

	/**
	 * Persist chunk session.
	 *
	 * @param string               $upload_id Upload ID.
	 * @param array<string, mixed> $session   Session data.
	 * @return void
	 */
	private function store_chunk_session( $upload_id, $session ) {
		set_transient( $this->chunk_session_key( $upload_id ), $session, 12 * HOUR_IN_SECONDS );
	}

	/**
	 * Delete chunk session and temp file.
	 *
	 * @param string                    $upload_id Upload ID.
	 * @param array<string, mixed>|null $session   Session data.
	 * @return void
	 */
	private function cleanup_chunk_session( $upload_id, $session ) {
		if ( is_array( $session ) && ! empty( $session['part'] ) && is_string( $session['part'] ) && file_exists( $session['part'] ) ) {
			wp_delete_file( $session['part'] );
		}
		delete_transient( $this->chunk_session_key( $upload_id ) );
	}

	/**
	 * Transient key for a chunk session.
	 *
	 * @param string $upload_id Upload ID.
	 * @return string
	 */
	private function chunk_session_key( $upload_id ) {
		return 'mediupma_chunk_' . get_current_user_id() . '_' . md5( (string) $upload_id );
	}
}
