<?php
/**
 * Directory tree listing for admin UI.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tree {
	/**
	 * Singleton.
	 *
	 * @var Tree|null
	 */
	private static $instance = null;

	/**
	 * Cached import map.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static $import_map = null;

	/**
	 * Option key for cached import map.
	 *
	 * @var string
	 */
	const IMPORT_MAP_OPTION = 'mediupma_import_map';

	/**
	 * Get instance.
	 *
	 * @return Tree
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_mediupma_list_tree', array( $this, 'ajax_list_tree' ) );
	}

	/**
	 * AJAX: list tree.
	 *
	 * @return void
	 */
	public function ajax_list_tree() {
		Capabilities::require_ajax( 'view' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		$base = Paths::base_dir();
		if ( is_wp_error( $base ) ) {
			wp_send_json_error( array( 'message' => $base->get_error_message() ), 500 );
		}

		self::$import_map = null;
		$tree             = self::build_tree( $base, $base );

		wp_send_json_success( array( 'tree' => $tree ) );
	}

	/**
	 * Build directory tree array.
	 *
	 * @param string $dir  Current absolute dir.
	 * @param string $base Base absolute dir.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_tree( $dir, $base ) {
		$items = array();

		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $entries ) ) {
			return $items;
		}

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$abs = wp_normalize_path( trailingslashit( $dir ) . $entry );

			if ( Paths::is_internal_name( $entry ) ) {
				continue;
			}

			if ( is_dir( $abs ) ) {
				$relative = ltrim( str_replace( wp_normalize_path( trailingslashit( $base ) ), '', $abs ), '/' );
				$items[]  = array(
					'type'     => 'folder',
					'name'     => $entry,
					'relative' => $relative,
					'children' => self::build_tree( $abs, $base ),
				);
			} elseif ( is_file( $abs ) ) {
				$relative = ltrim( str_replace( wp_normalize_path( trailingslashit( $base ) ), '', $abs ), '/' );
				$filetype = wp_check_filetype( $entry, File_Validator::allowed_mimes() );
				$url      = Paths::url_from_relative( $relative );
				$import   = self::get_import_status( $relative );

				$items[] = array(
					'type'         => 'file',
					'name'         => $entry,
					'relative'     => $relative,
					'size'         => filesize( $abs ),
					'mtime'        => filemtime( $abs ),
					'mime'         => $filetype['type'] ?? '',
					'url'          => is_wp_error( $url ) ? '' : $url,
					'imported'     => ! empty( $import ),
					'attachmentId' => $import['attachmentId'] ?? 0,
					'editLink'     => $import['editLink'] ?? '',
				);
			}
		}

		usort(
			$items,
			static function ( $a, $b ) {
				if ( $a['type'] !== $b['type'] ) {
					return ( 'folder' === $a['type'] ) ? -1 : 1;
				}
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $items;
	}

	/**
	 * Collect all file relatives from a tree node recursively.
	 *
	 * @param array<string, mixed> $node Tree node.
	 * @return string[]
	 */
	public static function collect_files_from_node( $node ) {
		$files = array();
		if ( ! is_array( $node ) ) {
			return $files;
		}

		if ( isset( $node['type'] ) && 'file' === $node['type'] && ! empty( $node['relative'] ) ) {
			$files[] = (string) $node['relative'];
		}

		if ( ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
			foreach ( $node['children'] as $child ) {
				$files = array_merge( $files, self::collect_files_from_node( $child ) );
			}
		}

		return $files;
	}

	/**
	 * Get import status for a relative path.
	 *
	 * @param string $relative Relative path.
	 * @return array<string, mixed>
	 */
	public static function get_import_status( $relative ) {
		$map = self::import_map();
		return $map[ $relative ] ?? array();
	}

	/**
	 * Build map of imported files.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function import_map() {
		if ( null !== self::$import_map ) {
			return self::$import_map;
		}

		$cached = get_option( self::IMPORT_MAP_OPTION, null );
		if ( is_array( $cached ) ) {
			self::$import_map = self::normalize_import_map( $cached );
			return self::$import_map;
		}

		self::$import_map = self::rebuild_import_map();
		return self::$import_map;
	}

	/**
	 * Remember an imported file so tree status does not need a meta query.
	 *
	 * @param string $relative      Relative path.
	 * @param int    $attachment_id Attachment ID.
	 * @return void
	 */
	public static function remember_import( $relative, $attachment_id ) {
		$relative      = (string) $relative;
		$attachment_id = (int) $attachment_id;
		if ( '' === $relative || $attachment_id <= 0 ) {
			return;
		}

		$map = self::import_map();
		$edit_link = get_edit_post_link( $attachment_id, 'raw' );
		$map[ $relative ] = array(
			'attachmentId' => $attachment_id,
			'editLink'     => is_string( $edit_link ) ? esc_url_raw( $edit_link ) : '',
		);

		self::$import_map = $map;
		update_option( self::IMPORT_MAP_OPTION, $map, false );
	}

	/**
	 * Normalize cached import map entries.
	 *
	 * @param array<string, mixed> $cached Cached map.
	 * @return array<string, array<string, mixed>>
	 */
	private static function normalize_import_map( $cached ) {
		$map = array();
		foreach ( $cached as $relative => $entry ) {
			if ( ! is_string( $relative ) || '' === $relative || ! is_array( $entry ) ) {
				continue;
			}
			$attachment_id = isset( $entry['attachmentId'] ) ? (int) $entry['attachmentId'] : 0;
			if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
				continue;
			}
			$edit_link = get_edit_post_link( $attachment_id, 'raw' );
			$map[ $relative ] = array(
				'attachmentId' => $attachment_id,
				'editLink'     => is_string( $edit_link ) ? esc_url_raw( $edit_link ) : '',
			);
		}
		return $map;
	}

	/**
	 * Rebuild import map from attachment meta for existing sites.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function rebuild_import_map() {
		$map = array();

		$attachment_ids = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => 500,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time rebuild; subsequent reads use the cached option.
				'meta_key'               => Paths::SOURCE_META_KEY,
			)
		);

		foreach ( $attachment_ids as $attachment_id ) {
			$source = get_post_meta( (int) $attachment_id, Paths::SOURCE_META_KEY, true );
			if ( ! is_string( $source ) || '' === $source ) {
				continue;
			}

			$edit_link      = get_edit_post_link( (int) $attachment_id, 'raw' );
			$map[ $source ] = array(
				'attachmentId' => (int) $attachment_id,
				'editLink'     => is_string( $edit_link ) ? esc_url_raw( $edit_link ) : '',
			);
		}

		update_option( self::IMPORT_MAP_OPTION, $map, false );
		return $map;
	}
}
