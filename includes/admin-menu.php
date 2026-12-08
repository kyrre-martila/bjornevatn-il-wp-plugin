<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_admin_menu(): void {
    add_menu_page(
        'Bjørnevatn IL',
        'Bjørnevatn IL',
        'manage_options',
        'bjornevatn-il',
        'bil_wp_render_admin_menu_page',
        'dashicons-shield-alt',
        25
    );
}

function bil_wp_render_admin_menu_page(): void {
    if (function_exists('bil_wp_render_admin_dashboard')) {
        bil_wp_render_admin_dashboard();
        return;
    }

    echo '<div class="wrap">';
    echo '<h1>Bjørnevatn IL</h1>';
    echo '</div>';
}

function bil_wp_register_admin_menu_hooks(): void {
    add_action('admin_menu', 'bil_wp_register_admin_menu');
}

}
