<?php
use PHPUnit\Framework\TestCase;

final class RentalWooCommerceTest extends TestCase {
    public function test_rental_product_is_blocked_in_classic_and_store_api_carts(): void {
        self::assertTrue(BIL_WP_Installer::install());
        if (false === has_filter('woocommerce_is_purchasable', [BIL_WP_Rental::class, 'cart_purchasable'])) {
            BIL_WP_Rental::register();
        }
        $previous = get_option('bil_rental_settings', false);
        $rental = new WC_Product_Simple();
        $rental->set_name('Synthetic clubhouse rental');
        $rental->set_regular_price('100');
        $rental->set_status('publish');
        $rental->set_virtual(true);
        $rental->set_catalog_visibility('hidden');
        $rental->set_sold_individually(true);
        $rental->save();
        $other = new WC_Product_Simple();
        $other->set_name('Synthetic ordinary product');
        $other->set_regular_price('100');
        $other->set_status('publish');
        $other->save();
        WC()->initialize_session();
        WC()->initialize_cart();
        WC()->cart->empty_cart();
        update_option('bil_rental_settings', ['product_id' => $rental->get_id(), 'rates' => []]);
        try {
            self::assertTrue(BIL_WP_Rental::valid_product($rental->get_id()));
            self::assertTrue(BIL_WP_Rental::is_rental_product($rental->get_id()));
            self::assertFalse(BIL_WP_Rental::is_rental_product($other->get_id()));
            self::assertFalse($rental->is_purchasable());
            self::assertTrue($other->is_purchasable());
            self::assertFalse(BIL_WP_Rental::validate_cart_add(true, $rental->get_id(), 1));
            self::assertTrue(BIL_WP_Rental::validate_cart_add(true, $other->get_id(), 1));
            self::assertFalse(WC()->cart->add_to_cart($rental->get_id()));
            self::assertNotFalse(WC()->cart->add_to_cart($other->get_id()));

            // WooCommerce Store API checks the same is_purchasable() boundary.
            $controller = new \Automattic\WooCommerce\StoreApi\Utilities\CartController();
            try {
                $controller->validate_add_to_cart($rental, ['quantity' => 1, 'variation' => [], 'cart_item_data' => []]);
                self::fail('Store API accepted the rental product.');
            } catch (\Automattic\WooCommerce\StoreApi\Exceptions\RouteException $exception) {
                self::assertNotEmpty($exception->getMessage());
            }

            // Simulate an old cart session created before the rental association.
            WC()->cart->cart_contents['legacy-rental'] = [
                'product_id' => $rental->get_id(),
                'variation_id' => 0,
                'quantity' => 1,
                'data' => $rental,
            ];
            wc_clear_notices();
            BIL_WP_Rental::validate_cart_items();
            self::assertTrue(wc_has_notice('Utleie må bestilles og godkjennes før betaling.', 'error'));
        } finally {
            WC()->cart->empty_cart();
            wc_clear_notices();
            if (false === $previous) {
                delete_option('bil_rental_settings');
            } else {
                update_option('bil_rental_settings', $previous);
            }
            $rental->delete(true);
            $other->delete(true);
        }
    }
}
