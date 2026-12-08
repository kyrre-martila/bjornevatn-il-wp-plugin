<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_wc_match_ticket_hooks(): void {
    if (!class_exists('WooCommerce')) {
        return;
    }

    add_action('woocommerce_order_status_completed', 'bil_wp_wc_match_generate_tickets');
}

function bil_wp_wc_match_generate_tickets(int $order_id): void {
    if (!function_exists('wc_get_order') || !function_exists('wc_get_product_id_by_sku')) {
        return;
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order) {
        return;
    }

    $product_id = (int) wc_get_product_id_by_sku('BIL-MATCH');
    if (!$product_id) {
        return;
    }

    $tickets_created = false;
    $items_updated = false;
    foreach ($order->get_items('line_item') as $item) {
        if (!$item instanceof WC_Order_Item_Product) {
            continue;
        }

        if ((int) $item->get_product_id() !== $product_id) {
            continue;
        }

        $match_sale_id = (int) $item->get_meta('billettsalg_kamp_id', true);
        if (!$match_sale_id) {
            continue;
        }

        $attendee_names = bil_wp_wc_match_extract_attendee_names($order, $item);
        if (!$attendee_names) {
            continue;
        }

        foreach ($attendee_names as $attendee_name) {
            if (bil_wp_wc_match_ticket_exists($order_id, $match_sale_id, $attendee_name)) {
                continue;
            }

            $ticket_id = bil_wp_wc_match_create_ticket($order, $product_id, $match_sale_id, $attendee_name, $item);
            if ($ticket_id) {
                $tickets_created = true;
            }
        }

        $item->update_meta_data('bil_wp_tickets_generated', '1');
        $items_updated = true;
    }

    if ($tickets_created) {
        $order->update_meta_data('bil_wp_match_tickets_generated', '1');
    }

    if ($tickets_created || $items_updated) {
        $order->save();
    }
}

function bil_wp_wc_match_extract_attendee_names(WC_Order $order, WC_Order_Item_Product $item): array {
    $raw_names = $item->get_meta('Navn på eier', true);

    if (is_array($raw_names)) {
        $names = array_map('bil_wp_wc_match_sanitize_attendee', $raw_names);
    } else {
        $names = [bil_wp_wc_match_sanitize_attendee((string) $raw_names)];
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

function bil_wp_wc_match_sanitize_attendee(string $name): string {
    return sanitize_text_field(trim($name));
}

function bil_wp_wc_match_ticket_exists(int $order_id, int $match_sale_id, string $attendee_name): bool {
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
                'key' => BIL_META_MATCH_SALE_ID,
                'value' => (string) $match_sale_id,
                'compare' => '=',
            ],
            [
                'key' => BIL_META_OWNER_NAME,
                'value' => $attendee_name,
                'compare' => '=',
            ],
            [
                'key' => BIL_META_TYPE,
                'value' => 'enkeltkamp',
                'compare' => '=',
            ],
        ],
    ]);

    return !empty($posts);
}

function bil_wp_wc_match_create_ticket(WC_Order $order, int $product_id, int $match_sale_id, string $attendee_name, WC_Order_Item_Product $item): int {
    $order_id = $order->get_id();
    $author_id = (int) $order->get_user_id();
    $ticket_code = bil_wp_wc_match_generate_ticket_code($order_id);
    $safe_attendee_name = sanitize_text_field($attendee_name);

    $ticket_id = wp_insert_post([
        'post_type' => BIL_CPT_TICKET,
        'post_status' => 'publish',
        'post_title' => sprintf('Kampbillett – %s', $safe_attendee_name),
        'post_author' => $author_id,
    ]);

    if (is_wp_error($ticket_id) || !$ticket_id) {
        return 0;
    }

    update_post_meta($ticket_id, BIL_META_TYPE, 'enkeltkamp');
    update_post_meta($ticket_id, BIL_META_OWNER_NAME, $safe_attendee_name);
    update_post_meta($ticket_id, BIL_META_CODE, $ticket_code);
    update_post_meta($ticket_id, BIL_META_ORDER_ID, (string) $order_id);
    update_post_meta($ticket_id, BIL_META_PRODUCT_ID, (string) $product_id);
    update_post_meta($ticket_id, BIL_META_MATCH_SALE_ID, (string) $match_sale_id);

    $match_label = bil_wp_wc_match_get_match_label($match_sale_id, $item);
    if ($match_label !== '') {
        update_post_meta($ticket_id, 'kamp_label', $match_label);
    }

    return (int) $ticket_id;
}

function bil_wp_wc_match_generate_ticket_code(int $order_id): string {
    $random = strtoupper(wp_generate_password(4, false, false));
    return sprintf('BIL-MATCH-%d-%s', $order_id, $random);
}

function bil_wp_wc_match_get_match_label(int $match_sale_id, WC_Order_Item_Product $item): string {
    if (function_exists('bil_wp_wc_match_format_label')) {
        $label = bil_wp_wc_match_format_label($match_sale_id);
        if ($label !== '') {
            return $label;
        }
    }

    $label = $item->get_meta('Kamp', true);
    if (is_string($label)) {
        return trim($label);
    }

    return '';
}

}
