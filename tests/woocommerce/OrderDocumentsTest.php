<?php
use PHPUnit\Framework\TestCase;

final class OrderDocumentsTest extends TestCase {
    public function test_customer_order_information_and_attachments(): void {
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
            self::assertNotFalse(has_action('woocommerce_email_customer_details', [BIL_WP_Order_Documents::class, 'order_information']));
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
            $email = WC()->mailer()->get_emails()['WC_Email_Customer_Processing_Order'];
            $html = null;
            $plain = null;
            foreach ($orders as $kind => $id) {
                $order = wc_get_order($id);
                do_action('woocommerce_store_api_checkout_order_processed', $order);
                $record = $order->get_meta('_bil_order_documents', true, 'edit');
                self::assertSame(['form'], array_keys($record));
                self::assertSame($kind !== 'season', $record['form'] !== '');
                $existing = ['existing-attachment.pdf'];
                self::assertSame($existing, apply_filters('woocommerce_email_attachments', $existing, 'new_order', $order));
                self::assertSame($existing, apply_filters('woocommerce_email_attachments', $existing, 'customer_refunded_order', $order));
                $attachments = apply_filters('woocommerce_email_attachments', $existing, 'customer_processing_order', $order);
                self::assertSame($existing[0], $attachments[0]);
                self::assertCount($kind === 'season' ? 1 : 2, $attachments);
                ob_start();
                BIL_WP_Order_Documents::order_information($order, false, false, $email);
                $notice = ob_get_clean();
                self::assertStringContainsString('Ved billettkjøp:', $notice);
                self::assertStringContainsString('Angreskjema følger med ved slike kjøp.', $notice);
                self::assertStringContainsString('Salgsbetingelser', $notice);
                self::assertStringContainsString('14 dager', $notice);
                self::assertStringNotContainsString('Changed terms', $notice);
                $html ??= $notice;
                self::assertSame($html, $notice);
                ob_start();
                BIL_WP_Order_Documents::order_information($order, false, true, $email);
                $notice = ob_get_clean();
                self::assertStringContainsString('Ved billettkjøp:', $notice);
                self::assertStringNotContainsString('<div', $notice);
                $plain ??= $notice;
                self::assertSame($plain, $notice);
                ob_start();
                BIL_WP_Order_Documents::order_information($order, true, false, $email);
                self::assertSame('', ob_get_clean());
                if ($kind !== 'season') {
                    self::assertStringStartsWith('%PDF-', file_get_contents($attachments[1]));
                    self::assertSame('angreskjema-q-0319b-2023.pdf', basename($attachments[1]));
                }
            }
            // Previewing attachments does not mark them sent; only successful customer transport does.
            $mixed = wc_get_order($orders['mixed']);
            $mixed->set_billing_email('mixed@example.test');
            $mixed->save();
            $email->object = $mixed;
            $paths = BIL_WP_Order_Documents::attachments([], $email->id, $mixed);
            $failed = BIL_WP_Order_Documents::mail_callback(static fn () => false, $email);
            self::assertFalse($failed('mixed@example.test', 'Test', '', '', $paths));
            self::assertCount(1, BIL_WP_Order_Documents::attachments([], $email->id, wc_get_order($mixed->get_id())));
            $sent = BIL_WP_Order_Documents::mail_callback(static fn () => true, $email);
            self::assertTrue($sent('mixed@example.test', 'Test', '', '', $paths));
            self::assertSame([], BIL_WP_Order_Documents::attachments([], 'customer_completed_order', wc_get_order($mixed->get_id())));

            // Old checkout metadata is not overwritten or rendered as a new PDF.
            $old = wc_get_order($orders['season']);
            $old->update_meta_data('_bil_order_documents', [
                'terms' => 'Historic terms',
                'form' => '',
            ]);
            $old->save_meta_data();
            BIL_WP_Order_Documents::capture_store_api($old);
            self::assertSame('Historic terms', wc_get_order($old->get_id())->get_meta('_bil_order_documents', true, 'edit')['terms']);
            self::assertSame([], BIL_WP_Order_Documents::attachments([], 'customer_completed_order', $old));

            // Orders without the checkout snapshot still get the form for ordinary goods.
            $manual = new WC_Order();
            $goods = new WC_Order_Item_Product();
            $goods->set_name('Manual goods');
            $goods->set_quantity(1);
            $manual->add_item($goods);
            self::assertCount(1, BIL_WP_Order_Documents::attachments([], 'customer_completed_order', $manual));
            $admin = WC()->mailer()->get_emails()['WC_Email_New_Order'];
            ob_start();
            BIL_WP_Order_Documents::order_information($old, false, false, $admin);
            self::assertSame('', ob_get_clean());
        } finally {
            foreach ($orders as $id) {
                wc_get_order($id)->delete(true);
            }
            update_option('woocommerce_terms_page_id', $previous);
            wp_delete_post($page, true);
        }
    }

    public function test_new_account_email_uses_email_login_without_renaming_user(): void {
        $password = wp_generate_password();
        $id = wp_create_user('bil_login_fixture', $password, 'login-fixture@example.test');
        self::assertIsInt($id);
        $user = get_user_by('id', $id);
        $email = WC()->mailer()->get_emails()['WC_Email_Customer_New_Account'];
        $email->user_login = $user->user_login;
        self::assertTrue(apply_filters('woocommerce_email_enabled_customer_new_account', true, $user, $email));
        self::assertSame('login-fixture@example.test', $email->user_login);
        self::assertSame('bil_login_fixture', get_user_by('id', $id)->user_login);
        self::assertSame($id, wp_authenticate('login-fixture@example.test', $password)->ID);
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
