<?php
/**
 * Main plugin class.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Plugin constructor.
	 */
	private function __construct() {
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-paths.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-file-validator.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-admin.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-uploader.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-tree.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-importer.php';

		Admin::instance();
		Uploader::instance();
		Tree::instance();
		Importer::instance();
	}
}
