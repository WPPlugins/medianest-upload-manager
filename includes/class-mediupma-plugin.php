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
		$this->load_dependencies();
		$this->init_modules();
		$this->register_hooks();
	}

	/**
	 * Load class files.
	 *
	 * @return void
	 */
	private function load_dependencies() {
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-paths.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-settings.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-capabilities.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-hooks.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-activity-log.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-file-validator.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-file-manager.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-admin.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-uploader.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-tree.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-importer.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-rest-api.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-frontend.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-blocks.php';
	}

	/**
	 * Initialize modules.
	 *
	 * @return void
	 */
	private function init_modules() {
		Settings::instance();
		Admin::instance();
		Uploader::instance();
		Tree::instance();
		Importer::instance();
		File_Manager::instance();
		Activity_Log::instance();
		Rest_API::instance();
		Frontend::instance();
		Blocks::instance();
	}

	/**
	 * Register global hooks.
	 *
	 * @return void
	 */
	private function register_hooks() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'mediupma_delete_staging_file', array( $this, 'delete_staging_file' ) );
	}

	/**
	 * Load plugin textdomain.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'medianest-upload-manager',
			false,
			dirname( MEDIUPMA_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Delete a staging file on scheduled event.
	 *
	 * @param string $relative Relative path.
	 * @return void
	 */
	public function delete_staging_file( $relative ) {
		File_Manager::delete_item( $relative );
	}

	/**
	 * Plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-paths.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-settings.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-capabilities.php';

		Capabilities::register();
		Paths::ensure_base_dir();

		if ( false === get_option( Settings::OPTION_KEY, false ) ) {
			add_option( Settings::OPTION_KEY, Settings::defaults() );
		}
	}

	/**
	 * Plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'mediupma_delete_staging_file' );
	}

	/**
	 * Plugin uninstall cleanup.
	 *
	 * @return void
	 */
	public static function uninstall() {
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-paths.php';
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-settings.php';

		Paths::maybe_delete_on_uninstall();
		delete_option( Settings::OPTION_KEY );
		delete_option( Activity_Log::OPTION_KEY );
	}
}
