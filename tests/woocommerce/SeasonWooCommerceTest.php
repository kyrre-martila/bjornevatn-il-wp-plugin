<?php
use PHPUnit\Framework\TestCase;

final class SeasonWooCommerceTest extends TestCase {
    public function test_paid_order_lifecycle(): void {
        self::assertTrue(class_exists('WooCommerce'));
        self::assertTrue(BIL_WP_Installer::install());
        $owner = wp_create_user('bil_ticket_owner', wp_generate_password(), 'ticket-owner@example.test');
        $other = wp_create_user('bil_ticket_other', wp_generate_password(), 'ticket-other@example.test');
        self::assertIsInt($owner);
        self::assertIsInt($other);
        $product = new WC_Product_Simple();
        $product->set_name('Synthetic season ticket');
        $product->set_regular_price('100');
        $product->set_virtual(true);
        $product->save();
        $today = current_datetime();
        $year = (int) $today->format('Y');
        $end = $today->modify('+30 days')->format('Y-m-d');
        update_option('bil_settings', [
            'season_product_id' => $product->get_id(),
            'seasons' => [['year' => (string) $year, 'sale_start' => $today->format('Y-m-d'), 'sale_end' => $end, 'valid_until' => $end]],
        ]);
        wp_set_current_user($owner);
        WC()->initialize_session();
        WC()->initialize_cart();
        self::assertNotFalse(has_filter('woocommerce_add_to_cart_validation', [BIL_WP_Season_Checkout::class, 'validate_add']));
        self::assertNotFalse(has_action('woocommerce_payment_complete', [BIL_WP_Paid_Season_Orders::class, 'payment_complete']));
        self::assertNotFalse(has_action('woocommerce_account_bil-tickets_endpoint', [BIL_WP_Ticket_Account::class, 'render']));
        try {
            self::assertTrue($product->is_purchasable());
            $_POST = ['bil_season_year' => (string) $year, 'bil_holders' => ['Test Person']];
            self::assertFalse(apply_filters('woocommerce_add_to_cart_validation', true, $product->get_id(), 2));
            wc_clear_notices();
            $_POST['bil_holders'] = ['Test Person', 'Test Person'];
            self::assertTrue(apply_filters('woocommerce_add_to_cart_validation', true, $product->get_id(), 2));
            $key = WC()->cart->add_to_cart($product->get_id(), 2);
            self::assertIsString($key);
            $_POST['bil_holders'] = ['A', 'B', 'C', 'D'];
            self::assertFalse(apply_filters('woocommerce_add_to_cart_validation', true, $product->get_id(), 4));
            wc_clear_notices();
            $order = wc_create_order(['customer_id' => $owner]);
            self::assertInstanceOf(WC_Order::class, $order);
            WC()->checkout()->create_order_line_items($order, WC()->cart);
            $order->calculate_totals();
            $order->save();
            $id = $order->get_id();
            self::assertTrue(is_wp_error(BIL_WP_Paid_Season_Orders::fulfill($id)));
            self::assertTrue($order->payment_complete('synthetic-transaction'));
            $ids = BIL_WP_Paid_Season_Orders::fulfill($id);
            self::assertIsArray($ids);
            self::assertCount(2, $ids);
            self::assertCount(2, array_unique($ids));
            self::assertSame($ids, BIL_WP_Paid_Season_Orders::fulfill($id));
            foreach ($ids as $ticket) {
                $download = BIL_WP_Ticket_Account::prepare_download((int) $ticket);
                self::assertIsArray($download);
                self::assertStringStartsWith('%PDF-', $download['pdf']);
            }
            wp_set_current_user($other);
            self::assertTrue(is_wp_error(BIL_WP_Ticket_Account::prepare_download((int) $ids[0])));
            wp_set_current_user(0);
            self::assertTrue(is_wp_error(BIL_WP_Ticket_Account::prepare_download((int) $ids[0])));
            wp_set_current_user($owner);
            $order = wc_get_order($id);
            $refund = wc_create_refund(['order_id' => $id, 'amount' => $order->get_total(), 'refund_payment' => false]);
            self::assertInstanceOf(WC_Order_Refund::class, $refund);
            foreach ($ids as $ticket) {
                self::assertTrue(is_wp_error(BIL_WP_Ticket_Account::prepare_download((int) $ticket)));
            }
            self::assertFalse(BIL_WP_Ticket_Account::refunds_enabled());
        } finally {
            $_POST = [];
            WC()->cart->empty_cart();
            wp_set_current_user(0);
        }
    }
}
