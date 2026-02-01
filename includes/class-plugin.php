<?php
if (!defined('ABSPATH')) {
    exit;
}

final class BIL_WP_Plugin {

    public function init(): void {
        add_action('plugins_loaded', [$this, 'boot']);
    }

    public function boot(): void {
        require_once BIL_WP_DIR . 'includes/install.php';

        bil_wp_register_installer();
    }
}
