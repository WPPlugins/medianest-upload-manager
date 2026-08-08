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

			if ( is_file( $abs ) && ( preg_match( '/\.part$/', $abs ) || in_array( $entry, array( 'index.php', '.htaccess' ), true ) ) ) {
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

		self::$import_map = array();

		$query = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'meta_key'       => Paths::SOURCE_META_KEY,
			)
		);

		foreach ( $query->posts as $attachment_id ) {
			$source = get_post_meta( (int) $attachment_id, Paths::SOURCE_META_KEY, true );
			if ( ! is_string( $source ) || '' === $source ) {
				continue;
			}

			$edit_link = get_edit_post_link( (int) $attachment_id, 'raw' );
			self::$import_map[ $source ] = array(
				'attachmentId' => (int) $attachment_id,
				'editLink'     => is_string( $edit_link ) ? esc_url_raw( $edit_link ) : '',
			);
		}

		return self::$import_map;
	}
}
