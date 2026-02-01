<?php
/**
 * Plugin Name: Bjørnevatn IL – WP Plugin
 * Description: Felles WordPress-plugin for Bjørnevatn IL. Billetter, kampintegrasjoner og klubbfunksjoner.
 * Version: 0.1.0
 * Author: Bjørnevatn Idrettslag
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Plugin-konstanter
define('BIL_WP_VERSION', '0.1.0');
define('BIL_WP_FILE', __FILE__);
define('BIL_WP_DIR', plugin_dir_path(__FILE__));
define('BIL_WP_URL', plugin_dir_url(__FILE__));

// Last core
require_once BIL_WP_DIR . 'includes/constants.php';
require_once BIL_WP_DIR . 'includes/class-plugin.php';

// Start plugin
function bil_wp_run_plugin(): void {
    $plugin = new BIL_WP_Plugin();
    $plugin->init();
}
bil_wp_run_plugin();
