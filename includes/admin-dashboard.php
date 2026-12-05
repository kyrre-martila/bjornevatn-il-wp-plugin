<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_admin_dashboard_hooks(): void {
    add_action('admin_menu', 'bil_wp_register_admin_dashboard_menu');
}

function bil_wp_register_admin_dashboard_menu(): void {
    add_submenu_page(
        'bjornevatn-il',
        'Dashboard',
        'Dashboard',
        'manage_options',
        'bjornevatn-il',
        'bil_wp_render_admin_dashboard'
    );
}

function bil_wp_render_admin_dashboard(): void {
    if (!current_user_can('manage_options')) {
        return;
    }

    $woo_active = class_exists('WooCommerce');
    $season_product_id = bil_wp_wc_season_get_product_id();
    $match_product_id = bil_wp_wc_match_get_product_id();
    $season_year = get_option(BIL_OPT_SEASON_YEAR_CURRENT, (int) wp_date('Y', current_time('timestamp')));
    $season_year = is_numeric($season_year) ? (int) $season_year : (int) wp_date('Y', current_time('timestamp'));
    $presale_enabled = (int) get_option(BIL_OPT_SEASON_YEAR_NEXT_ENABLED, 0) === 1;

    echo '<div class="wrap">';
    echo '<h1>Bjørnevatn IL</h1>';

    echo '<div class="card" style="max-width: 720px; margin-bottom: 20px;">';
    echo '<h2>Status</h2>';
    echo '<ul>';
    echo '<li>WooCommerce: ' . esc_html($woo_active ? 'Aktiv' : 'Ikke aktiv') . '</li>';
    echo '<li>Sesongprodukt (BIL-SEASON): ' . esc_html($season_product_id ? 'Funnet' : 'Ikke funnet') . '</li>';
    echo '<li>Kampprodukt (BIL-MATCH): ' . esc_html($match_product_id ? 'Funnet' : 'Ikke funnet') . '</li>';
    echo '<li>Inneværende sesongår: ' . esc_html((string) $season_year) . '</li>';
    echo '<li>Forhåndssalg aktivert: ' . esc_html($presale_enabled ? 'Ja' : 'Nei') . '</li>';
    echo '</ul>';
    echo '</div>';

    echo '<div class="card" style="max-width: 720px;">';
    echo '<h2>Quick links</h2>';
    echo '<p>';
    printf(
        '<a class="button button-primary" href="%s">Billetter</a> ',
        esc_url(admin_url('edit.php?post_type=' . BIL_CPT_TICKET))
    );
    printf(
        '<a class="button" href="%s">Kampbillettsalg</a> ',
        esc_url(admin_url('edit.php?post_type=' . BIL_CPT_MATCH_SALE))
    );
    if ($woo_active) {
        printf(
            '<a class="button" href="%s">Produkter</a>',
            esc_url(admin_url('edit.php?post_type=product'))
        );
    }
    echo '</p>';
    echo '</div>';
    echo '</div>';
}

}
