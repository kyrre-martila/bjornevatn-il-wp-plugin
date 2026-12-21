<?php
/**
 * Plugin Name: Bjørnevatn IL – WP Plugin
 * Description: Modulært fundament for Bjørnevatn IL.
 * Version: 0.6.11
 * Author: Bjørnevatn Idrettslag
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Text Domain: bjornevatn-il
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BIL_WP_VERSION', '0.6.11' );
define( 'BIL_WP_FILE', __FILE__ );
define( 'BIL_WP_DIR', plugin_dir_path( __FILE__ ) );
require_once BIL_WP_DIR . 'includes/class-plugin.php';
BIL_WP_Plugin::register();
