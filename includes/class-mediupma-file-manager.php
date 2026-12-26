<?php
/**
 * File management: delete, rename, move.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class File_Manager {
	/**
	 * Singleton.
	 *
	 * @var File_Manager|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return File_Manager
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_mediupma_delete_item', array( $this, 'ajax_delete_item' ) );
		add_action( 'wp_ajax_mediupma_rename_item', array( $this, 'ajax_rename_item' ) );
		add_action( 'wp_ajax_mediupma_move_item', array( $this, 'ajax_move_item' ) );
	}

	/**
	 * Delete a file or empty folder.
	 *
	 * @param string $relative Relative path.
	 * @return true|\WP_Error
	 */
	public static function delete_item( $relative ) {
		$relative = ltrim( wp_normalize_path( (string) $relative ), '/' );
		if ( '' === $relative ) {
			return new \WP_Error( 'mediupma_bad_path', __( 'Invalid path.', 'medianest-upload-manager' ) );
		}

		$abs = Paths::abs_path_from_relative( $relative );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}

		if ( ! file_exists( $abs ) ) {
			return new \WP_Error( 'mediupma_not_found', __( 'File not found.', 'medianest-upload-manager' ) );
		}

		Hooks::before_delete( $relative );

		if ( is_dir( $abs ) ) {
			$entries = @scandir( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$entries = is_array( $entries ) ? array_diff( $entries, array( '.', '..', 'index.php', '.htaccess', 'web.config' ) ) : array();
			if ( ! empty( $entries ) ) {
				return new \WP_Error( 'mediupma_not_empty', __( 'Folder is not empty.', 'medianest-upload-manager' ) );
			}
			wp_delete_file( trailingslashit( $abs ) . 'index.php' );
			wp_delete_file( trailingslashit( $abs ) . '.htaccess' );
			wp_delete_file( trailingslashit( $abs ) . 'web.config' );
			if ( ! Paths::remove_directory( $abs ) ) {
				return new \WP_Error( 'mediupma_delete_failed', __( 'Failed to delete folder.', 'medianest-upload-manager' ) );
			}
		} else {
			if ( ! wp_delete_file( $abs ) ) {
				return new \WP_Error( 'mediupma_delete_failed', __( 'Failed to delete file.', 'medianest-upload-manager' ) );
			}
		}

		Hooks::after_delete( $relative );
		return true;
	}

	/**
	 * Rename a file or folder.
	 *
	 * @param string $relative Relative path.
	 * @param string $new_name New basename.
	 * @return string|\WP_Error New relative path.
	 */
	public static function rename_item( $relative, $new_name ) {
		$relative = ltrim( wp_normalize_path( (string) $relative ), '/' );
		$new_name = sanitize_file_name( (string) $new_name );

		if ( '' === $relative || '' === $new_name ) {
			return new \WP_Error( 'mediupma_bad_path', __( 'Invalid path.', 'medianest-upload-manager' ) );
		}

		$abs = Paths::abs_path_from_relative( $relative );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}

		if ( ! file_exists( $abs ) ) {
			return new \WP_Error( 'mediupma_not_found', __( 'File not found.', 'medianest-upload-manager' ) );
		}

		if ( is_file( $abs ) ) {
			$filetype = File_Validator::validate_filename( $new_name );
			if ( is_wp_error( $filetype ) ) {
				return $filetype;
			}
		}

		$new_abs      = trailingslashit( dirname( $abs ) ) . $new_name;
		$new_abs      = wp_normalize_path( $new_abs );
		$new_relative = Paths::relative_from_abs( $new_abs );

		if ( is_wp_error( $new_relative ) ) {
			return $new_relative;
		}

		if ( file_exists( $new_abs ) ) {
			return new \WP_Error( 'mediupma_exists', __( 'A file with that name already exists.', 'medianest-upload-manager' ) );
		}

		if ( ! rename( $abs, $new_abs ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			return new \WP_Error( 'mediupma_rename_failed', __( 'Failed to rename.', 'medianest-upload-manager' ) );
		}

		Activity_Log::log( 'rename', $relative . ' -> ' . $new_relative );
		return $new_relative;
	}

	/**
	 * Move a file or folder to a target directory.
	 *
	 * @param string $relative     Relative path.
	 * @param string $target_dir   Target directory relative path.
	 * @return string|\WP_Error New relative path.
	 */
	public static function move_item( $relative, $target_dir ) {
		$relative   = ltrim( wp_normalize_path( (string) $relative ), '/' );
		$target_dir = trim( wp_normalize_path( (string) $target_dir ), '/' );

		$abs = Paths::abs_path_from_relative( $relative );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}

		if ( ! file_exists( $abs ) ) {
			return new \WP_Error( 'mediupma_not_found', __( 'File not found.', 'medianest-upload-manager' ) );
		}

		$basename = basename( $abs );
		$new_rel  = '' !== $target_dir ? $target_dir . '/' . $basename : $basename;
		$new_abs  = Paths::abs_path_from_relative( $new_rel );

		if ( is_wp_error( $new_abs ) ) {
			return $new_abs;
		}

		$dir = dirname( $new_abs );
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		Paths::harden_directory( $dir );

		if ( file_exists( $new_abs ) ) {
			return new \WP_Error( 'mediupma_exists', __( 'Destination already exists.', 'medianest-upload-manager' ) );
		}

		if ( ! rename( $abs, $new_abs ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			return new \WP_Error( 'mediupma_move_failed', __( 'Failed to move.', 'medianest-upload-manager' ) );
		}

		Activity_Log::log( 'move', $relative . ' -> ' . $new_rel );
		return $new_rel;
	}

	/**
	 * AJAX: delete item.
	 *
	 * @return void
	 */
	public function ajax_delete_item() {
		Capabilities::require_ajax( 'delete' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$relative = isset( $_POST['relative'] ) ? sanitize_text_field( wp_unslash( $_POST['relative'] ) ) : '';
		$result   = self::delete_item( $relative );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( array( 'message' => __( 'Deleted successfully.', 'medianest-upload-manager' ) ) );
	}

	/**
	 * AJAX: rename item.
	 *
	 * @return void
	 */
	public function ajax_rename_item() {
		Capabilities::require_ajax( 'delete' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$relative = isset( $_POST['relative'] ) ? sanitize_text_field( wp_unslash( $_POST['relative'] ) ) : '';
		$new_name = isset( $_POST['newName'] ) ? sanitize_text_field( wp_unslash( $_POST['newName'] ) ) : '';

		$result = self::rename_item( $relative, $new_name );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'message'  => __( 'Renamed successfully.', 'medianest-upload-manager' ),
				'relative' => $result,
			)
		);
	}

	/**
	 * AJAX: move item.
	 *
	 * @return void
	 */
	public function ajax_move_item() {
		Capabilities::require_ajax( 'delete' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$relative   = isset( $_POST['relative'] ) ? sanitize_text_field( wp_unslash( $_POST['relative'] ) ) : '';
		$target_dir = isset( $_POST['targetDir'] ) ? sanitize_text_field( wp_unslash( $_POST['targetDir'] ) ) : '';

		$result = self::move_item( $relative, $target_dir );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'message'  => __( 'Moved successfully.', 'medianest-upload-manager' ),
				'relative' => $result,
			)
		);
	}
}
