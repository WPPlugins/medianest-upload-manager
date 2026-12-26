<?php
/**
 * Import files from staging into Media Library.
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
		add_action( 'wp_ajax_mediupma_import_bulk', array( $this, 'ajax_import_bulk' ) );
		add_action( 'wp_ajax_mediupma_import_folder', array( $this, 'ajax_import_folder' ) );
	}

	/**
	 * Import a single file.
	 *
	 * @param string               $relative Relative path.
	 * @param array<string, mixed> $options  Import options.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function import_file( $relative, $options = array() ) {
		$relative = ltrim( wp_normalize_path( (string) $relative ), '/' );
		if ( '' === $relative || false !== strpos( $relative, '../' ) ) {
			return new \WP_Error( 'mediupma_bad_path', __( 'Invalid file path.', 'medianest-upload-manager' ) );
		}

		$existing = Tree::get_import_status( $relative );
		if ( ! empty( $existing['attachmentId'] ) && empty( $options['force'] ) ) {
			return new \WP_Error(
				'mediupma_already_imported',
				__( 'File already imported into Media Library.', 'medianest-upload-manager' ),
				array( 'attachmentId' => (int) $existing['attachmentId'] )
			);
		}

		$abs = Paths::abs_path_from_relative( $relative );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}

		if ( ! file_exists( $abs ) || ! is_file( $abs ) ) {
			return new \WP_Error( 'mediupma_not_found', __( 'File not found.', 'medianest-upload-manager' ) );
		}

		$filetype = File_Validator::validate_file( $abs );
		if ( is_wp_error( $filetype ) ) {
			return $filetype;
		}

		Hooks::before_import( $relative );

		$destination = Settings::get( 'import_destination', 'staging' );
		if ( ! empty( $options['destination'] ) ) {
			$destination = sanitize_key( (string) $options['destination'] );
		}

		$moved = self::move_to_wp_uploads( $abs, basename( $abs ) );
		if ( is_wp_error( $moved ) ) {
			return $moved;
		}

		$attachment_path = $moved['path'];
		$attachment_url  = $moved['url'];

		if ( 'wp_standard' === $destination ) {
			wp_delete_file( $abs );
		}

		$title = pathinfo( $abs, PATHINFO_FILENAME );
		if ( Settings::get( 'auto_title_from_filename', true ) ) {
			$title = sanitize_text_field( str_replace( array( '-', '_' ), ' ', $title ) );
		}

		$attachment = array(
			'post_mime_type' => $filetype['type'],
			'post_title'     => $title,
			'post_content'   => '',
			'post_status'    => 'inherit',
			'guid'           => $attachment_url,
		);

		$attachment = Hooks::import_attachment_args( $attachment, $relative );

		$attachment_id = wp_insert_attachment( $attachment, $attachment_path, 0, true );
		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		update_post_meta( $attachment_id, Paths::SOURCE_META_KEY, $relative );

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$metadata = wp_generate_attachment_metadata( $attachment_id, $attachment_path );
		if ( is_array( $metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		Tree::remember_import( $relative, $attachment_id );
		Hooks::after_import( $attachment_id, $relative );

		self::maybe_schedule_staging_delete( $relative );

		$edit_link = get_edit_post_link( $attachment_id, 'raw' );

		return array(
			'attachmentId' => $attachment_id,
			'editLink'     => is_string( $edit_link ) ? esc_url_raw( $edit_link ) : '',
			'url'          => esc_url_raw( (string) wp_get_attachment_url( $attachment_id ) ),
			'message'      => __( 'Imported into Media Library.', 'medianest-upload-manager' ),
		);
	}

	/**
	 * Bulk import multiple files.
	 *
	 * @param string[]             $relatives Relative paths.
	 * @param array<string, mixed> $options   Options.
	 * @return array<string, mixed>
	 */
	public static function import_bulk( $relatives, $options = array() ) {
		$results = array(
			'success' => array(),
			'failed'  => array(),
			'skipped' => array(),
		);

		if ( ! is_array( $relatives ) ) {
			return $results;
		}

		foreach ( $relatives as $relative ) {
			$relative = sanitize_text_field( (string) $relative );
			if ( '' === $relative ) {
				continue;
			}

			$result = self::import_file( $relative, $options );
			if ( is_wp_error( $result ) ) {
				if ( 'mediupma_already_imported' === $result->get_error_code() ) {
					$results['skipped'][] = array(
						'relative' => $relative,
						'message'  => $result->get_error_message(),
					);
				} else {
					$results['failed'][] = array(
						'relative' => $relative,
						'message'  => $result->get_error_message(),
					);
				}
				continue;
			}

			$results['success'][] = array_merge( array( 'relative' => $relative ), $result );
		}

		return $results;
	}

	/**
	 * Copy already-imported staging attachments into public Media Library folders.
	 *
	 * Staging files are private, so attachments must not keep pointing at them.
	 *
	 * @return void
	 */
	public static function relocate_imported_attachments() {
		if ( get_option( 'mediupma_attachments_relocated', false ) ) {
			return;
		}

		$map = get_option( Tree::IMPORT_MAP_OPTION, array() );
		if ( ! is_array( $map ) || empty( $map ) ) {
			$map = array();
			$attachment_ids = get_posts(
				array(
					'post_type'              => 'attachment',
					'post_status'            => 'inherit',
					'posts_per_page'         => 500,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time relocation of imported staging files.
					'meta_key'               => Paths::SOURCE_META_KEY,
				)
			);
			foreach ( $attachment_ids as $attachment_id ) {
				$source = get_post_meta( (int) $attachment_id, Paths::SOURCE_META_KEY, true );
				if ( is_string( $source ) && '' !== $source ) {
					$map[ $source ] = array( 'attachmentId' => (int) $attachment_id );
				}
			}
		}

		$folder  = Paths::folder_name();
		$uploads = wp_upload_dir( null, false );
		$basedir = empty( $uploads['error'] ) ? wp_normalize_path( $uploads['basedir'] ) : '';
		$pending = false;

		foreach ( $map as $relative => $entry ) {
			$attachment_id = isset( $entry['attachmentId'] ) ? (int) $entry['attachmentId'] : 0;
			if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
				continue;
			}

			$attached          = wp_normalize_path( (string) get_post_meta( $attachment_id, '_wp_attached_file', true ) );
			$relative_attached = $attached;
			if ( '' !== $basedir && 0 === stripos( $attached, $basedir ) ) {
				$relative_attached = ltrim( substr( $attached, strlen( $basedir ) ), '/' );
			}

			$in_staging = ( 0 === strpos( $relative_attached, $folder . '/' ) || $relative_attached === $folder || false !== stripos( $attached, '/' . $folder . '/' ) );
			if ( ! $in_staging ) {
				continue;
			}

			$abs = Paths::abs_path_from_relative( is_string( $relative ) ? $relative : basename( $relative_attached ) );
			if ( is_wp_error( $abs ) || ! is_file( $abs ) ) {
				$pending = true;
				continue;
			}

			$moved = self::move_to_wp_uploads( $abs, basename( $abs ) );
			if ( is_wp_error( $moved ) ) {
				$pending = true;
				continue;
			}

			update_attached_file( $attachment_id, $moved['path'] );
			global $wpdb;
			$wpdb->update(
				$wpdb->posts,
				array( 'guid' => $moved['url'] ),
				array( 'ID' => $attachment_id ),
				array( '%s' ),
				array( '%d' )
			);
			clean_post_cache( $attachment_id );

			require_once ABSPATH . 'wp-admin/includes/image.php';
			$metadata = wp_generate_attachment_metadata( $attachment_id, $moved['path'] );
			if ( is_array( $metadata ) ) {
				wp_update_attachment_metadata( $attachment_id, $metadata );
			}
		}

		if ( ! $pending ) {
			update_option( 'mediupma_attachments_relocated', 1, false );
		}
	}

	/**
	 * Copy file to standard WordPress uploads directory.
	 *
	 * @param string $abs_path Source absolute path.
	 * @param string $filename Filename.
	 * @return array{path: string, url: string}|\WP_Error
	 */
	private static function move_to_wp_uploads( $abs_path, $filename ) {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return new \WP_Error( 'mediupma_upload_dir_error', $uploads['error'] );
		}

		$dest_path = trailingslashit( $uploads['path'] ) . wp_unique_filename( $uploads['path'], $filename );
		$dest_path = wp_normalize_path( $dest_path );

		if ( ! copy( $abs_path, $dest_path ) ) {
			return new \WP_Error( 'mediupma_copy_failed', __( 'Failed to copy file to Media Library folder.', 'medianest-upload-manager' ) );
		}

		$subdir = ltrim( str_replace( wp_normalize_path( $uploads['basedir'] ), '', $dest_path ), '/' );

		return array(
			'path' => $dest_path,
			'url'  => trailingslashit( $uploads['baseurl'] ) . str_replace( '%2F', '/', rawurlencode( $subdir ) ),
		);
	}

	/**
	 * Schedule staging file deletion after import if configured.
	 *
	 * @param string $relative Relative path.
	 * @return void
	 */
	private static function maybe_schedule_staging_delete( $relative ) {
		$days = (int) Settings::get( 'auto_delete_after_import_days', 0 );
		if ( $days <= 0 ) {
			return;
		}

		wp_schedule_single_event(
			time() + ( $days * DAY_IN_SECONDS ),
			'mediupma_delete_staging_file',
			array( $relative )
		);
	}

	/**
	 * AJAX: import single file.
	 *
	 * @return void
	 */
	public function ajax_import_file() {
		Capabilities::require_ajax( 'import' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$relative = isset( $_POST['relative'] ) ? sanitize_text_field( wp_unslash( $_POST['relative'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$destination = isset( $_POST['destination'] ) ? sanitize_key( wp_unslash( $_POST['destination'] ) ) : '';

		$options = array();
		if ( '' !== $destination ) {
			$options['destination'] = $destination;
		}

		$result = self::import_file( $relative, $options );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: bulk import.
	 *
	 * @return void
	 */
	public function ajax_import_bulk() {
		Capabilities::require_ajax( 'import' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		$relatives = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		if ( isset( $_POST['relatives'] ) && is_string( $_POST['relatives'] ) ) {
			$decoded = json_decode( sanitize_textarea_field( wp_unslash( $_POST['relatives'] ) ), true );
			$items   = is_array( $decoded ) ? $decoded : array( sanitize_text_field( wp_unslash( $_POST['relatives'] ) ) );
			foreach ( $items as $rel ) {
				if ( ! is_scalar( $rel ) ) {
					continue;
				}
				$rel = sanitize_text_field( (string) $rel );
				if ( '' !== $rel ) {
					$relatives[] = $rel;
				}
			}
		} elseif ( isset( $_POST['relatives'] ) && is_array( $_POST['relatives'] ) ) {
			$items = map_deep( wp_unslash( $_POST['relatives'] ), 'sanitize_text_field' );
			foreach ( $items as $rel ) {
				if ( is_string( $rel ) && '' !== $rel ) {
					$relatives[] = $rel;
				}
			}
		}

		if ( empty( $relatives ) ) {
			wp_send_json_error( array( 'message' => __( 'No files selected.', 'medianest-upload-manager' ) ), 400 );
		}

		$results = self::import_bulk( $relatives );
		wp_send_json_success( $results );
	}

	/**
	 * AJAX: import entire folder.
	 *
	 * @return void
	 */
	public function ajax_import_folder() {
		Capabilities::require_ajax( 'import' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$folder_relative = isset( $_POST['relative'] ) ? sanitize_text_field( wp_unslash( $_POST['relative'] ) ) : '';

		$base = Paths::base_dir();
		if ( is_wp_error( $base ) ) {
			wp_send_json_error( array( 'message' => $base->get_error_message() ), 500 );
		}

		$folder_abs = '' !== $folder_relative ? Paths::abs_path_from_relative( $folder_relative ) : $base;
		if ( is_wp_error( $folder_abs ) || ! is_dir( $folder_abs ) ) {
			wp_send_json_error( array( 'message' => __( 'Folder not found.', 'medianest-upload-manager' ) ), 404 );
		}

		$tree = Tree::build_tree( $folder_abs, $base );
		$files = array();
		foreach ( $tree as $node ) {
			$files = array_merge( $files, Tree::collect_files_from_node( $node ) );
		}

		if ( empty( $files ) ) {
			wp_send_json_error( array( 'message' => __( 'No importable files in folder.', 'medianest-upload-manager' ) ), 400 );
		}

		$results = self::import_bulk( $files );
		wp_send_json_success( $results );
	}
}
