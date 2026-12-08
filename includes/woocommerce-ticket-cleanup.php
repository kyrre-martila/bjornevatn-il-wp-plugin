<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_wc_ticket_cleanup_hooks(): void {
    if (!class_exists('WooCommerce')) {
        return;
    }

    add_action('woocommerce_order_status_changed', 'bil_wp_wc_cleanup_tickets_on_status_change', 10, 3);
    add_action('before_delete_post', 'bil_wp_wc_cleanup_tickets_on_order_delete');
}

function bil_wp_wc_cleanup_tickets_on_status_change(int $order_id, string $from, string $to): void {
    if ($from !== 'completed' || $to === 'completed') {
        return;
    }

    bil_wp_wc_delete_tickets_for_order($order_id);
}

function bil_wp_wc_cleanup_tickets_on_order_delete(int $post_id): void {
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'shop_order') {
        return;
    }

    bil_wp_wc_delete_tickets_for_order($post_id);
}

function bil_wp_wc_delete_tickets_for_order(int $order_id): void {
    if (!post_type_exists(BIL_CPT_TICKET)) {
        return;
    }

    $tickets = get_posts([
        'post_type' => BIL_CPT_TICKET,
        'posts_per_page' => -1,
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => BIL_META_ORDER_ID,
                'value' => (string) $order_id,
                'compare' => '=',
            ],
        ],
    ]);

    foreach ($tickets as $ticket_id) {
        wp_delete_post((int) $ticket_id, true);
    }
}

}
