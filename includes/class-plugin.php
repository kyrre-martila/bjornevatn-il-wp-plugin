<?php
if (!defined('ABSPATH')) {
    exit;
}

final class BIL_WP_Plugin {

    public function init(): void {
        add_action('plugins_loaded', [$this, 'boot']);
    }

    public function boot(): void {
        require_once BIL_WP_DIR . 'includes/admin-dashboard.php';
        require_once BIL_WP_DIR . 'includes/admin-menu.php';
        require_once BIL_WP_DIR . 'includes/admin-settings.php';
        require_once BIL_WP_DIR . 'includes/install.php';
        require_once BIL_WP_DIR . 'includes/kampimporter.php';
        require_once BIL_WP_DIR . 'includes/match-sales.php';
        require_once BIL_WP_DIR . 'includes/qr.php';
        require_once BIL_WP_DIR . 'includes/pdf.php';
        require_once BIL_WP_DIR . 'includes/tickets.php';
        require_once BIL_WP_DIR . 'includes/woocommerce-match-product.php';
        require_once BIL_WP_DIR . 'includes/woocommerce-match-tickets.php';
        require_once BIL_WP_DIR . 'includes/woocommerce-season-product.php';
        require_once BIL_WP_DIR . 'includes/woocommerce-season-tickets.php';
        require_once BIL_WP_DIR . 'includes/woocommerce-ticket-cleanup.php';

        bil_wp_register_admin_menu_hooks();
        bil_wp_register_admin_dashboard_hooks();
        bil_wp_register_admin_settings_hooks();
        bil_wp_register_installer();
        bil_wp_register_kampimporter_hooks();
        bil_wp_register_match_sales_hooks();
        bil_wp_register_qr_hooks();
        bil_wp_register_pdf_hooks();
        bil_wp_register_ticket_hooks();
        bil_wp_register_wc_match_product_hooks();
        bil_wp_register_wc_match_ticket_hooks();
        bil_wp_register_wc_season_product_hooks();
        bil_wp_register_wc_season_ticket_hooks();
        bil_wp_register_wc_ticket_cleanup_hooks();
    }
}
