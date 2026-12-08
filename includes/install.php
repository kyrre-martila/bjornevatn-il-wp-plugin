<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_installer(): void {
    add_action('admin_init', 'bil_wp_maybe_setup_woocommerce');
}

function bil_wp_maybe_setup_woocommerce(): void {
    if (!is_admin()) {
        return;
    }

    if (!current_user_can('manage_options')) {
        return;
    }

    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', 'bil_wp_woocommerce_missing_notice');
        return;
    }

    bil_wp_ensure_option(BIL_OPT_SEASON_YEAR_CURRENT, bil_wp_default_season_year());

    $season_product_id = bil_wp_ensure_product_by_sku(
        'BIL-SEASON',
        'Sesongkort'
    );
    if ($season_product_id) {
        update_option(BIL_OPT_SEASON_PRODUCT_ID, $season_product_id, false);
    }

    $match_product_id = bil_wp_ensure_product_by_sku(
        'BIL-MATCH',
        'Kampbillett'
    );
    if ($match_product_id) {
        update_option(BIL_OPT_MATCH_PRODUCT_ID, $match_product_id, false);
    }
}

function bil_wp_woocommerce_missing_notice(): void {
    if (!current_user_can('manage_options')) {
        return;
    }

    echo '<div class="notice notice-warning is-dismissible">';
    echo '<p><strong>Bjørnevatn IL:</strong> WooCommerce er påkrevd for billettsalgsfunksjoner. Installer og aktiver WooCommerce.</p>';
    echo '</div>';
}

function bil_wp_default_season_year(): int {
    return (int) gmdate('Y') + 1;
}

function bil_wp_ensure_option(string $option_name, $default_value): void {
    $existing = get_option($option_name, null);
    if (null === $existing) {
        update_option($option_name, $default_value, false);
    }
}

function bil_wp_ensure_product_by_sku(string $sku, string $name): int {
    $product_id = wc_get_product_id_by_sku($sku);

    if ($product_id) {
        bil_wp_update_product_for_sku($product_id, $sku);
        return (int) $product_id;
    }

    $product_id = wp_insert_post([
        'post_title' => $name,
        'post_status' => 'publish',
        'post_type' => 'product',
    ]);

    if (is_wp_error($product_id) || !$product_id) {
        return 0;
    }

    bil_wp_update_product_for_sku($product_id, $sku);

    $product = wc_get_product($product_id);
    if ($product) {
        $product->set_catalog_visibility('visible');
        $product->set_virtual(true);
        $product->set_regular_price('');
        $product->save();
    }

    return (int) $product_id;
}

function bil_wp_update_product_for_sku(int $product_id, string $sku): void {
    update_post_meta($product_id, '_sku', $sku);
    update_post_meta($product_id, '_virtual', 'yes');
}

}
