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
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-file-server.php';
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
		File_Server::instance();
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
		add_action( 'mediupma_delete_staging_file', array( $this, 'delete_staging_file' ) );
		add_action( 'init', array( $this, 'bootstrap_security' ), 5 );
	}

	/**
	 * Prepare private storage, role caps, and imported attachment paths.
	 *
	 * @return void
	 */
	public function bootstrap_security() {
		Capabilities::sync_access_caps();
		Paths::ensure_base_dir();
		Importer::relocate_imported_attachments();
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
		require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-hooks.php';

		Capabilities::register();
		Capabilities::sync_access_caps();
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
		delete_option( 'mediupma_activity_log' );
		delete_option( 'mediupma_import_map' );
		delete_option( 'mediupma_private_storage_migrated' );
		delete_option( 'mediupma_attachments_relocated' );
	}
}
