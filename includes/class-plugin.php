<?php
if (!defined('ABSPATH')) {
    exit;
}

final class BIL_WP_Plugin {

    public function init(): void {
        add_action('plugins_loaded', [$this, 'boot']);
    }

    public function boot(): void {
        // Her kobler vi på moduler etter hvert.
        // Eksempel senere:
        // require_once BIL_WP_DIR . 'modules/install.php';
        // require_once BIL_WP_DIR . 'modules/tickets/season.php';
        // require_once BIL_WP_DIR . 'modules/tickets/match.php';
    }
}
