<?php
/**
 * Plugin Name: MediaNest Upload Manager
 * Description: Upload files into a dedicated uploads subfolder, browse the directory structure in wp-admin, and import files into the Media Library.
 * Version: 1.1.1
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

define( 'MEDIUPMA_VERSION', '1.1.1' );
define( 'MEDIUPMA_PLUGIN_FILE', __FILE__ );
define( 'MEDIUPMA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MEDIUPMA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once MEDIUPMA_PLUGIN_DIR . 'includes/class-mediupma-plugin.php';

/**
 * Boot plugin.
 *
 * @return void
 */
function mediupma_boot() {
	Mediupma\Plugin::instance();
}
add_action( 'plugins_loaded', 'mediupma_boot' );
