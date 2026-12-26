<?php
/**
 * Plugin Name: MediaNest Upload Manager
 * Description: Upload files into a dedicated uploads subfolder, browse the directory structure in wp-admin, and import files into the Media Library.
 * Version: 2.0.1
 * Author: DilipMorhavadiya
 * Author URI:  https://profiles.wordpress.org/dilip2615/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: medianest-upload-manager
 * Domain Path: /languages
 *
 * @package Mediupma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MEDIUPMA_VERSION' ) ) {
	define( 'MEDIUPMA_VERSION', '2.0.1' );
}

if ( ! defined( 'MEDIUPMA_PLUGIN_BASENAME' ) ) {
	define( 'MEDIUPMA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}

if ( ! defined( 'MEDIUPMA_PLUGIN_FILE' ) ) {
	define( 'MEDIUPMA_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'MEDIUPMA_PLUGIN_DIR' ) ) {
	define( 'MEDIUPMA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'MEDIUPMA_PLUGIN_URL' ) ) {
	define( 'MEDIUPMA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-plugin.php';

register_activation_hook( __FILE__, array( 'Mediupma\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Mediupma\\Plugin', 'deactivate' ) );
register_uninstall_hook( __FILE__, array( 'Mediupma\\Plugin', 'uninstall' ) );

/**
 * Boot plugin.
 *
 * @return void
 */
function mediupma_boot() {
	Mediupma\Plugin::instance();
}
add_action( 'plugins_loaded', 'mediupma_boot' );
