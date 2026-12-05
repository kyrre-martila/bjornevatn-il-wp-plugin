<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_wc_season_ticket_hooks(): void {
    if (!class_exists('WooCommerce')) {
        return;
    }

    add_action('woocommerce_order_status_completed', 'bil_wp_wc_season_generate_tickets');
}

function bil_wp_wc_season_generate_tickets(int $order_id): void {
    if (!function_exists('wc_get_order') || !function_exists('wc_get_product_id_by_sku')) {
        return;
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order) {
        return;
    }

    $product_id = (int) wc_get_product_id_by_sku('BIL-SEASON');
    if (!$product_id) {
        return;
    }

    foreach ($order->get_items('line_item') as $item) {
        if (!$item instanceof WC_Order_Item_Product) {
            continue;
        }

        if ((int) $item->get_product_id() !== $product_id) {
            continue;
        }

        $season_year = (int) $item->get_meta('bil_season_year', true);
        if (!$season_year) {
            continue;
        }

        $attendee_names = bil_wp_wc_season_extract_attendee_names($order, $item);
        if (!$attendee_names) {
            continue;
        }

        foreach ($attendee_names as $attendee_name) {
            if (bil_wp_wc_season_ticket_exists($order_id, $season_year, $attendee_name)) {
                continue;
            }

            bil_wp_wc_season_create_ticket($order, $product_id, $season_year, $attendee_name);
        }
    }
}

function bil_wp_wc_season_extract_attendee_names(WC_Order $order, WC_Order_Item_Product $item): array {
    $raw_names = $item->get_meta('Navn på eier', true);

    if (is_array($raw_names)) {
        $names = array_map('bil_wp_wc_season_sanitize_attendee', $raw_names);
    } else {
        $names = [bil_wp_wc_season_sanitize_attendee((string) $raw_names)];
    }

    $names = array_values(array_filter($names, static function (string $name): bool {
        return $name !== '';
    }));

    if ($names) {
        return $names;
    }

    $billing_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    if ($billing_name === '') {
        return [];
    }

    return [$billing_name];
}

function bil_wp_wc_season_sanitize_attendee(string $name): string {
    return sanitize_text_field(trim($name));
}

function bil_wp_wc_season_ticket_exists(int $order_id, int $season_year, string $attendee_name): bool {
    $attendee_name = sanitize_text_field($attendee_name);
    $posts = get_posts([
        'post_type' => BIL_CPT_TICKET,
        'posts_per_page' => 1,
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => BIL_META_ORDER_ID,
                'value' => (string) $order_id,
                'compare' => '=',
            ],
            [
                'key' => BIL_META_OWNER_NAME,
                'value' => $attendee_name,
                'compare' => '=',
            ],
            [
                'key' => BIL_META_TYPE,
                'value' => 'sesongkort',
                'compare' => '=',
            ],
            [
                'key' => BIL_META_SEASON_YEAR,
                'value' => (string) $season_year,
                'compare' => '=',
            ],
        ],
    ]);

    return !empty($posts);
}

function bil_wp_wc_season_create_ticket(WC_Order $order, int $product_id, int $season_year, string $attendee_name): int {
    $order_id = $order->get_id();
    $author_id = (int) $order->get_user_id();
    $ticket_code = bil_wp_wc_season_generate_ticket_code($order_id);
    $safe_attendee_name = sanitize_text_field($attendee_name);

    $ticket_id = wp_insert_post([
        'post_type' => BIL_CPT_TICKET,
        'post_status' => 'publish',
        'post_title' => sprintf('Sesongkort – %s', $safe_attendee_name),
        'post_author' => $author_id,
    ]);

    if (is_wp_error($ticket_id) || !$ticket_id) {
        return 0;
    }

    update_post_meta($ticket_id, BIL_META_TYPE, 'sesongkort');
    update_post_meta($ticket_id, BIL_META_OWNER_NAME, $safe_attendee_name);
    update_post_meta($ticket_id, BIL_META_CODE, $ticket_code);
    update_post_meta($ticket_id, BIL_META_ORDER_ID, (string) $order_id);
    update_post_meta($ticket_id, BIL_META_PRODUCT_ID, (string) $product_id);
    update_post_meta($ticket_id, BIL_META_SEASON_YEAR, (string) $season_year);

    return (int) $ticket_id;
}

function bil_wp_wc_season_generate_ticket_code(int $order_id): string {
    $random = strtoupper(wp_generate_password(4, false, false));
    return sprintf('BIL-SEASON-%d-%s', $order_id, $random);
}

}
