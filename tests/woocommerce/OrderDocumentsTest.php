<?php
use PHPUnit\Framework\TestCase;

final class OrderDocumentsTest extends TestCase {
    public function test_customer_attachments_keep_purchase_time_terms(): void {
        $previous = get_option('woocommerce_terms_page_id');
        $page = wp_insert_post([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Synthetic terms',
            'post_content' => '<!-- wp:etch/element {"tag":"section"} --><!-- wp:etch/text {"content":"Vilkår ved kjøp: 14 dager."} /--><!-- /wp:etch/element -->',
        ]);
        self::assertGreaterThan(0, $page);
        update_option('woocommerce_terms_page_id', $page);
        $orders = [];
        try {
            self::assertNotFalse(has_action('woocommerce_checkout_create_order', [BIL_WP_Order_Documents::class, 'capture']));
            self::assertNotFalse(has_action('woocommerce_store_api_checkout_order_processed', [BIL_WP_Order_Documents::class, 'capture_store_api']));
            foreach (['goods', 'season', 'mixed', 'invalid'] as $kind) {
                $order = new WC_Order();
                if (in_array($kind, ['goods', 'mixed'], true)) {
                    $item = new WC_Order_Item_Product();
                    $item->set_name('Synthetic goods');
                    $item->set_quantity(1);
                    $order->add_item($item);
                }
                if ($kind !== 'goods') {
                    $ticket = new WC_Order_Item_Product();
                    $ticket->set_name('Synthetic season');
                    $ticket->set_quantity(1);
                    $ticket->add_meta_data(BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, [
                        'ticket_type' => 'season',
                        'season_year' => 2027,
                        'valid_until' => $kind === 'invalid' ? '2027-02-31' : '2027-12-31',
                        'quantity' => 1,
                    ]);
                    $order->add_item($ticket);
                }
                if ($kind === 'mixed') {
                    $order->save();
                    do_action('woocommerce_store_api_checkout_order_processed', $order);
                } else {
                    do_action('woocommerce_checkout_create_order', $order, []);
                    $order->save();
                }
                $orders[$kind] = $order->get_id();
            }

            wp_update_post(['ID' => $page, 'post_content' => '<!-- wp:paragraph --><p>Changed terms</p><!-- /wp:paragraph -->']);
            foreach ($orders as $kind => $id) {
                $order = wc_get_order($id);
                do_action('woocommerce_store_api_checkout_order_processed', $order);
                $record = $order->get_meta('_bil_order_documents', true, 'edit');
                self::assertSame('Vilkår ved kjøp: 14 dager.', $record['terms']);
                self::assertSame($kind !== 'season', $record['form'] !== '');
                $existing = ['existing-attachment.pdf'];
                self::assertSame($existing, apply_filters('woocommerce_email_attachments', $existing, 'new_order', $order));
                self::assertSame($existing, apply_filters('woocommerce_email_attachments', $existing, 'customer_refunded_order', $order));
                $attachments = apply_filters('woocommerce_email_attachments', $existing, 'customer_processing_order', $order);
                self::assertSame($existing[0], $attachments[0]);
                self::assertCount($kind === 'season' ? 2 : 3, $attachments);
                $terms = end($attachments);
                self::assertSame('salgsbetingelser.pdf', basename($terms));
                self::assertStringStartsWith('%PDF-', file_get_contents($terms));
                if ($kind !== 'season') {
                    self::assertStringStartsWith('%PDF-', file_get_contents($attachments[1]));
                    self::assertSame('angreskjema-q-0319b-2023.pdf', basename($attachments[1]));
                }
            }
            $old = new WC_Order();
            self::assertSame([], BIL_WP_Order_Documents::attachments([], 'customer_completed_order', $old));
        } finally {
            foreach ($orders as $id) {
                wc_get_order($id)->delete(true);
            }
            update_option('woocommerce_terms_page_id', $previous);
            wp_delete_post($page, true);
        }
    }

    public function test_unknown_ticket_is_not_assumed_exempt(): void {
        $order = new WC_Order();
        $item = new WC_Order_Item_Product();
        $item->set_name('Unknown virtual item');
        $item->set_quantity(1);
        $item->add_meta_data(BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, ['ticket_type' => 'match']);
        $order->add_item($item);
        self::assertTrue(BIL_WP_Order_Documents::needs_form($order));
    }
}
