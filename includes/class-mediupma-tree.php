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
	 * Capability.
	 *
	 * @var string
	 */
	const CAPABILITY = 'upload_files';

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
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'medianest-upload-manager' ) ), 403 );
		}

		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		$base = Paths::base_dir();
		if ( is_wp_error( $base ) ) {
			wp_send_json_error( array( 'message' => $base->get_error_message() ), 500 );
		}

		$tree = $this->scan_dir_to_tree( $base, $base );

		wp_send_json_success(
			array(
				'tree' => $tree,
			)
		);
	}

	/**
	 * Scan directory to a nested array tree.
	 *
	 * @param string $dir Current absolute dir.
	 * @param string $base Base absolute dir.
	 * @return array
	 */
	private function scan_dir_to_tree( $dir, $base ) {
		$items = array();

		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $entries ) ) {
			return $items;
		}

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$abs = trailingslashit( $dir ) . $entry;
			$abs = wp_normalize_path( $abs );

			// Skip temp chunks and hardening files from the browser UI.
			if ( is_file( $abs ) && ( preg_match( '/\.part$/', $abs ) || in_array( $entry, array( 'index.php', '.htaccess' ), true ) ) ) {
				continue;
			}

			if ( is_dir( $abs ) ) {
				$items[] = array(
					'type'     => 'folder',
					'name'     => $entry,
					'children' => $this->scan_dir_to_tree( $abs, $base ),
				);
			} elseif ( is_file( $abs ) ) {
				$relative = ltrim( str_replace( wp_normalize_path( trailingslashit( $base ) ), '', $abs ), '/' );
				$items[]  = array(
					'type'     => 'file',
					'name'     => $entry,
					'relative' => $relative,
					'size'     => filesize( $abs ),
					'mtime'    => filemtime( $abs ),
				);
			}
		}

		// Sort: folders first, then files; alphabetical.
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
}
