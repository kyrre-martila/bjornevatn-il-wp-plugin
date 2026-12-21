<?php
use PHPUnit\Framework\TestCase;

final class SeasonWooCommerceTest extends TestCase {
    public function test_account_navigation_and_native_templates(): void {
        $items = [
            'dashboard' => 'Dashboard', 'orders' => 'Orders', 'downloads' => 'Downloads',
            'edit-address' => 'Addresses', 'edit-account' => 'Account', 'customer-logout' => 'Log out',
        ];
        self::assertSame([
            'dashboard' => 'Mine billetter', 'orders' => 'Mine kjøp',
            'edit-account' => 'Min profil',
        ], BIL_WP_Ticket_Account::menu_items($items));
        self::assertSame('Addresses', BIL_WP_Ticket_Account::menu_items(['edit-address' => 'Addresses'])['edit-address']);
        self::assertSame(['billing' => 'Adresse'], BIL_WP_Ticket_Account::address_titles(['billing' => 'Billing address']));
        self::assertSame(['billing' => 'Billing', 'shipping' => 'Shipping'], BIL_WP_Ticket_Account::address_titles(['billing' => 'Billing', 'shipping' => 'Shipping']));
        self::assertNotFalse(has_action('woocommerce_account_content', [BIL_WP_Ticket_Account::class, 'logout_link']));
        self::assertNotFalse(has_action('woocommerce_after_edit_account_form', [BIL_WP_Ticket_Account::class, 'profile_addresses']));
        self::assertSame('native.php', BIL_WP_Ticket_Account::account_template('native.php', 'myaccount/form-login.php'));
        self::assertSame('native.php', BIL_WP_Ticket_Account::account_template('native.php', 'myaccount/form-edit-account.php'));
        $previous = get_current_user_id();
        wp_set_current_user(0);
        try {
            self::assertSame('native.php', BIL_WP_Ticket_Account::account_template('native.php', 'myaccount/dashboard.php'));
            self::assertSame('native.php', BIL_WP_Ticket_Account::account_template('native.php', 'myaccount/orders.php', ['has_orders' => false]));
        } finally {
            wp_set_current_user($previous);
        }
    }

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
            'season_sale_end' => $today->format('Y') . '-12-31',
            'next_season_sale_start' => '',
        ]);
        wp_set_current_user($owner);
        WC()->initialize_session();
        WC()->initialize_cart();
        self::assertNotFalse(has_filter('woocommerce_add_to_cart_validation', [BIL_WP_Season_Checkout::class, 'validate_add']));
        self::assertNotFalse(has_action('woocommerce_payment_complete', [BIL_WP_Paid_Season_Orders::class, 'payment_complete']));
        self::assertNotFalse(has_action('woocommerce_account_bil-tickets_endpoint', [BIL_WP_Ticket_Account::class, 'render']));
        try {
            $empty = wc_get_template_html('myaccount/dashboard.php', ['current_user' => wp_get_current_user()]);
            self::assertStringContainsString('Du har ingen billetter eller sesongkort ennå.', $empty);
            self::assertStringContainsString('Kjøp billetter', $empty);
            self::assertStringContainsString(esc_url(home_url('/billetter/')), $empty);
            self::assertStringNotContainsString('name="ticket_id"', $empty);
            ob_start();
            BIL_WP_Ticket_Account::logout_link();
            $logout = ob_get_clean();
            self::assertStringContainsString(esc_url(wc_get_account_endpoint_url('customer-logout')), $logout);
            self::assertStringContainsString(wp_create_nonce('customer-logout'), $logout);
            $orders = wc_get_template_html('myaccount/orders.php', ['has_orders' => false]);
            self::assertStringContainsString('<h2>Mine kjøp</h2>', $orders);
            self::assertStringContainsString('class="bil-account-empty"', $orders);
            self::assertStringContainsString('Du har ingen kjøp ennå.', $orders);
            self::assertStringContainsString('Gå til nettbutikken', $orders);
            self::assertStringContainsString(esc_url(wc_get_page_permalink('shop')), $orders);
            self::assertSame('native.php', BIL_WP_Ticket_Account::account_template('native.php', 'myaccount/orders.php', ['has_orders' => true]));

            global $wp;
            $previous_query_vars = $wp->query_vars;
            $previous_post = $_POST;
            $previous_shipping = get_option('woocommerce_ship_to_countries');
            update_option('woocommerce_ship_to_countries', 'disabled');
            add_filter('woocommerce_is_account_page', '__return_true');
            try {
                $wp->query_vars[WC()->query->get_query_vars()['edit-account']] = '';
                $_POST = [];
                $profile = wc_get_template_html('myaccount/form-edit-account.php', ['user' => wp_get_current_user()]);
                self::assertStringContainsString('<h2>Min profil</h2>', $profile);
                self::assertStringContainsString('<details class="bil-account-password"><summary>Endre passord</summary>', $profile);
                self::assertStringContainsString('name="account_display_name"', $profile);
                $panel_start = strpos($profile, '<details class="bil-account-password"');
                $panel_end = strpos($profile, '</details>', $panel_start);
                self::assertIsInt($panel_end);
                $panel = substr($profile, $panel_start, $panel_end - $panel_start);
                self::assertStringContainsString('name="password_current"', $panel);
                self::assertStringContainsString('name="password_1"', $panel);
                self::assertStringContainsString('name="password_2"', $panel);
                self::assertStringContainsString('Nåværende passord', $panel);
                self::assertStringNotContainsString('name="save-account-details-nonce"', $panel);
                self::assertStringContainsString('name="save-account-details-nonce"', substr($profile, $panel_end));
                self::assertStringContainsString('Du har ikke registrert en adresse ennå.', $profile);
                self::assertStringContainsString('Legg til adresse', $profile);
                self::assertTrue(strpos($profile, '<h2>Adresse</h2>') < strpos($profile, 'Adressen brukes automatisk'));
                $_POST = ['save_account_details' => 'Save changes'];
                $submitted = wc_get_template_html('myaccount/form-edit-account.php', ['user' => wp_get_current_user()]);
                self::assertStringContainsString('<details class="bil-account-password" open>', $submitted);
                $wp->query_vars = [];
                self::assertSame('original', BIL_WP_Ticket_Account::account_text('original', 'Add %s'));
            } finally {
                $_POST = $previous_post;
                $wp->query_vars = $previous_query_vars;
                update_option('woocommerce_ship_to_countries', $previous_shipping);
                remove_filter('woocommerce_is_account_page', '__return_true');
            }
            self::assertTrue($product->is_purchasable());
            $this->assert_ticket_display_totals($product);
            $data = ['title' => $product->get_name()];
            self::assertSame($data + ['bil_ticket' => ['season_year' => $year]], apply_filters('etch/dynamic_data/post', $data, $product->get_id()));
            self::assertSame($data, apply_filters('etch/dynamic_data/post', $data, 0));
            $settings = get_option('bil_settings');
            update_option('bil_settings', array_merge($settings, ['next_season_sale_start' => $today->format('Y-m-d')]));
            try {
                self::assertTrue(BIL_WP_Ticket_Sale::season_selection()['show_picker']);
                self::assertSame($data, apply_filters('etch/dynamic_data/post', $data, $product->get_id()));
                update_option('bil_settings', array_merge($settings, ['season_sale_end' => '', 'next_season_sale_start' => $today->format('Y-m-d')]));
                self::assertSame($data + ['bil_ticket' => ['season_year' => $year + 1]], apply_filters('etch/dynamic_data/post', $data, $product->get_id()));
                update_option('bil_settings', array_merge($settings, ['season_sale_end' => '', 'next_season_sale_start' => '']));
                self::assertSame($data, apply_filters('etch/dynamic_data/post', $data, $product->get_id()));
            } finally {
                update_option('bil_settings', $settings);
            }
            self::assertSame('', BIL_WP_Season_Checkout::stock_html('Available', $product));
            $ordinary = new WC_Product_Simple();
            self::assertSame('Available', BIL_WP_Season_Checkout::stock_html('Available', $ordinary));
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
            $dashboard = wc_get_template_html('myaccount/dashboard.php', ['current_user' => wp_get_current_user()]);
            self::assertStringContainsString('Mine billetter', $dashboard);
            self::assertStringContainsString('Test Person', $dashboard);
            self::assertStringContainsString('bil-account-ticket__status--active', $dashboard);
            self::assertStringContainsString('name="ticket_id"', $dashboard);
            self::assertStringContainsString('name="_wpnonce"', $dashboard);
            self::assertSame(BIL_WP_DIR . 'includes/templates/account-dashboard.php', apply_filters('wc_get_template', 'native.php', 'myaccount/dashboard.php'));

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

    public function test_match_bound_purchase_and_download(): void {
        self::assertTrue(BIL_WP_Installer::install());
        // The test bootstrap loads WordPress before registering the plugin's init hooks.
        BIL_WP_Football::register();
        BIL_WP_Match_Sales::register();
        self::assertTrue(post_type_exists('bil_match'));
        self::assertTrue(post_type_exists('bil_ticket_match'));
        self::assertNotFalse(has_action('pre_get_posts', [BIL_WP_Match_Sales::class, 'active_query']));
        $owner = wp_create_user('bil_match_owner', wp_generate_password(), 'match-owner@example.test');
        self::assertIsInt($owner);
        $match = wp_insert_post(['post_type' => 'bil_match', 'post_status' => 'publish', 'post_title' => 'Synthetic home match']);
        self::assertGreaterThan(0, $match);
        update_post_meta($match, 'bil_match_home', 'Bjørnevatn');
        update_post_meta($match, 'bil_match_away', 'Synthetic visitor');
        update_post_meta($match, 'bil_match_venue', 'Synthetic stadium');
        update_post_meta($match, 'bil_match_competition', 'Synthetic league');
        $kickoff = time() + 3600;
        update_post_meta($match, 'bil_match_start', $kickoff);
        $sale = wp_insert_post(['post_type' => 'bil_ticket_match', 'post_status' => 'publish', 'post_title' => 'Synthetic sale', 'post_parent' => $match]);
        self::assertGreaterThan(0, $sale);
        $product = new WC_Product_Simple();
        $product->set_name('Synthetic match ticket');
        $product->set_status('publish');
        $product->set_regular_price('100');
        $product->set_virtual(true);
        $product->set_catalog_visibility('hidden');
        $product->save();
        update_option('bil_settings', ['match_product_id' => $product->get_id(), 'match_sale_days' => 5]);
        wp_set_current_user($owner);
        WC()->initialize_session();
        WC()->initialize_cart();
        try {
            self::assertTrue($product->is_purchasable());
            self::assertTrue($product->is_in_stock());
            self::assertSame($match, BIL_WP_Match_Sales::active_match($sale));
            $query = new WP_Query([
                'post_type' => 'bil_ticket_match', 'post_status' => 'publish',
                'bil_active_ticket_sales' => true, 'post__in' => [0], 'fields' => 'ids',
            ]);
            self::assertContains($sale, $query->posts);
            self::assertSame('Bjørnevatn', get_post_meta($sale, 'bil_match_home', true));
            $purchaseUrl = get_post_meta($sale, 'bil_ticket_purchase_url', true);
            $this->assert_match_product_route($purchaseUrl, $product, $sale);
            self::assertNull(BIL_WP_Match_Sales::active_match($sale, $kickoff));
            self::assertNull(BIL_WP_Ticket_Sale::match_snapshot($match, 1, ['Test Person']));
            $_POST = ['bil_holders' => ['Test Person']];
            self::assertFalse(apply_filters('woocommerce_add_to_cart_validation', true, $product->get_id(), 1));
            wc_clear_notices();
            $_POST['bil_ticket_sale_id'] = (string) $sale;
            self::assertFalse(apply_filters('woocommerce_add_to_cart_validation', true, $product->get_id(), 2));
            wc_clear_notices();
            $_POST['bil_holders'] = ['Test Person', 'Alexandria Kristine Østergård'];
            self::assertTrue(apply_filters('woocommerce_add_to_cart_validation', true, $product->get_id(), 2));
            self::assertIsString(WC()->cart->add_to_cart($product->get_id(), 2));
            update_post_meta($match, 'bil_match_start', time() + 10 * DAY_IN_SECONDS);
            BIL_WP_Season_Checkout::validate_cart();
            self::assertGreaterThan(0, wc_notice_count('error'));
            wc_clear_notices();
            update_post_meta($match, 'bil_match_start', $kickoff);
            $order = wc_create_order(['customer_id' => $owner]);
            self::assertInstanceOf(WC_Order::class, $order);
            WC()->checkout()->create_order_line_items($order, WC()->cart);
            $order->calculate_totals();
            $order->save();
            $item = array_values($order->get_items())[0];
            $snapshot = $item->get_meta(BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, true, 'edit');
            self::assertSame('match', $snapshot['ticket_type']);
            self::assertSame($match, $snapshot['match_id']);
            self::assertTrue(is_wp_error(BIL_WP_Paid_Season_Orders::fulfill($order->get_id())));
            self::assertTrue($order->payment_complete('synthetic-match-payment'));
            $ids = BIL_WP_Paid_Season_Orders::fulfill($order->get_id());
            self::assertIsArray($ids);
            self::assertCount(2, array_unique($ids));
            self::assertSame($ids, BIL_WP_Paid_Season_Orders::fulfill($order->get_id()));
            $download = BIL_WP_Ticket_Account::prepare_download((int) $ids[0]);
            self::assertIsArray($download);
            self::assertStringStartsWith('%PDF-', $download['pdf']);
            // Exercise actual generated PDF bytes for long names on the same paid match.
            update_post_meta($match, 'bil_match_home', 'Bjørnevatn Hesseng Kirkenes Idrettslag Fotballforening');
            update_post_meta($match, 'bil_match_away', 'Nordlys Fotballklubb Sør Varanger Idrettsforening Senior');
            $long = BIL_WP_Ticket_Account::prepare_download((int) $ids[1]);
            self::assertIsArray($long);
            self::assertStringStartsWith('%PDF-', $long['pdf']);
            $fixtureDir = getenv('BIL_PDF_TEST_DIR');
            if ($fixtureDir !== false && $fixtureDir !== '') {
                self::assertDirectoryExists($fixtureDir);
                self::assertSame(strlen($download['pdf']), file_put_contents($fixtureDir . '/match-normal.pdf', $download['pdf']));
                self::assertSame(strlen($long['pdf']), file_put_contents($fixtureDir . '/match-long.pdf', $long['pdf']));
            }
            wp_set_current_user(0);
            self::assertTrue(is_wp_error(BIL_WP_Ticket_Account::prepare_download((int) $ids[0])));
        } finally {
            $_POST = [];
            WC()->cart->empty_cart();
            wp_set_current_user(0);
        }
    }

    private function assert_match_product_route(string $url, WC_Product $product, int $sale): void {
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $args);
        self::assertSame((string) $sale, $args['bil_ticket_sale_id'] ?? null);
        self::assertArrayNotHasKey('bil_match', $args);

        // Exercise real WordPress request parsing with a plain product route.
        // The old bil_match key is a public CPT query var and hijacks this route.
        $oldGet = $_GET;
        $oldPost = $_POST;
        $oldServer = $_SERVER;
        $oldProduct = $GLOBALS['product'] ?? null;
        try {
            $_GET = array_merge($args, ['post_type' => 'product', 'p' => (string) $product->get_id()]);
            $_POST = [];
            $_SERVER['REQUEST_URI'] = '/?' . http_build_query($_GET);
            $_SERVER['PHP_SELF'] = '/index.php';
            $_SERVER['REQUEST_METHOD'] = 'GET';
            unset($_SERVER['PATH_INFO']);
            $request = clone $GLOBALS['wp'];
            self::assertTrue($request->parse_request());
            self::assertSame('product', $request->query_vars['post_type'] ?? null);
            $query = new WP_Query($request->query_vars);
            self::assertTrue($query->is_singular('product'));
            self::assertSame($product->get_id(), $query->get_queried_object_id());

            $GLOBALS['product'] = $product;
            ob_start();
            try {
                BIL_WP_Season_Checkout::render_fields();
            } finally {
                $markup = ob_get_clean();
            }
            self::assertStringContainsString('name="bil_ticket_sale_id" value="' . $sale . '"', $markup);
            self::assertStringContainsString('name="bil_holders[]"', $markup);
            self::assertStringContainsString('Bjørnevatn – Synthetic visitor', $markup);
            $data = ['title' => $product->get_name()];
            $expected = [
                'home' => 'Bjørnevatn',
                'away' => 'Synthetic visitor',
                'kickoff' => wp_date('d.m.Y H:i', (int) get_post_meta((int) get_post_field('post_parent', $sale), 'bil_match_start', true)),
                'venue' => 'Synthetic stadium',
                'competition' => 'Synthetic league',
            ];
            self::assertSame($data + ['bil_ticket' => ['match' => $expected]], apply_filters('etch/dynamic_data/post', $data, $product->get_id()));
            $validGet = $_GET;
            unset($_GET['bil_ticket_sale_id']);
            self::assertSame($data, apply_filters('etch/dynamic_data/post', $data, $product->get_id()));
            foreach (['0', 'not-a-sale', (string) get_post_field('post_parent', $sale), ['1']] as $invalidSale) {
                $_GET['bil_ticket_sale_id'] = $invalidSale;
                self::assertSame($data, apply_filters('etch/dynamic_data/post', $data, $product->get_id()));
            }
            $_GET = $validGet;
            $source = (int) get_post_field('post_parent', $sale);
            $start = get_post_meta($source, 'bil_match_start', true);
            update_post_meta($source, 'bil_match_start', time() + 10 * DAY_IN_SECONDS);
            try {
                self::assertSame($data, apply_filters('etch/dynamic_data/post', $data, $product->get_id()));
            } finally {
                update_post_meta($source, 'bil_match_start', $start);
            }
            $this->assert_ticket_display_totals($product);
        } finally {
            $_GET = $oldGet;
            $_POST = $oldPost;
            $_SERVER = $oldServer;
            $GLOBALS['product'] = $oldProduct;
        }
    }

    private function assert_ticket_display_totals(WC_Product $product): void {
        $previousProduct = $GLOBALS['product'] ?? null;
        $GLOBALS['product'] = $product;
        ob_start();
        try {
            BIL_WP_Season_Checkout::render_fields();
        } finally {
            $markup = ob_get_clean();
            $GLOBALS['product'] = $previousProduct;
        }
        foreach ([1, 2, 5] as $quantity) {
            $expected = html_entity_decode(wp_strip_all_tags(wc_price(wc_get_price_to_display($product, ['qty' => $quantity]))), ENT_QUOTES, 'UTF-8');
            self::assertStringContainsString('data-total-' . $quantity . '="' . esc_attr($expected) . '"', $markup);
        }
    }

    public function test_completed_email_copy_for_physical_order(): void {
        $order = new WC_Order();
        $email = WC()->mailer()->get_emails()['WC_Email_Customer_Completed_Order'];
        $previous = $email->object;
        $email->object = $order;
        try {
            self::assertSame('Ordren din er ferdigbehandlet', $email->get_heading());
            self::assertStringContainsString('ferdigbehandlet', $email->get_subject());
            ob_start();
            BIL_WP_Ticket_Email::information($order, false, false, $email);
            self::assertSame('', ob_get_clean());
            ob_start();
            BIL_WP_Order_Documents::order_information($order, false, false, $email);
            $legal = ob_get_clean();
            self::assertStringContainsString('Angrerett:', $legal);
            self::assertStringContainsString('Reklamasjon og klager:', $legal);
        } finally {
            $email->object = $previous;
        }
    }

    public function test_cod_manual_completion_attaches_to_native_email_once(): void {
        $this->assert_native_ticket_delivery(true);
    }

    public function test_paid_mixed_order_attaches_before_physical_fulfillment(): void {
        $this->assert_native_ticket_delivery(false);
    }

    public function test_match_ticket_attaches_to_native_email_once(): void {
        $this->assert_native_ticket_delivery(false, true);
    }

    private function assert_native_ticket_delivery(bool $cod, bool $matchTicket = false): void {
        global $wpdb;
        $address = $matchTicket ? 'match-mail-owner@example.test' : ($cod ? 'cod-owner@example.test' : 'paid-owner@example.test');
        self::assertTrue(BIL_WP_Installer::install());
        $owner = wp_create_user($matchTicket ? 'bil_match_mail_owner' : ($cod ? 'bil_cod_ticket_owner' : 'bil_paid_ticket_owner'), wp_generate_password(), $address);
        self::assertIsInt($owner);
        $product = new WC_Product_Simple();
        $product->set_name('Synthetic COD season ticket');
        $product->set_regular_price('100');
        $product->set_virtual(true);
        $product->save();
        $order = wc_create_order(['customer_id' => $owner]);
        self::assertInstanceOf(WC_Order::class, $order);
        $order->set_billing_email($address);
        $order->set_payment_method($cod ? 'cod' : 'bacs');
        $item = new WC_Order_Item_Product();
        $item->set_product($product);
        $item->set_quantity(1);
        $item->set_subtotal('100');
        $item->set_total('100');
        $year = (int) current_datetime()->format('Y') + 1;
        $matchId = null;
        if ($matchTicket) {
            $matchId = wp_insert_post(['post_type' => 'bil_match', 'post_status' => 'publish', 'post_title' => 'Synthetic email match']);
            update_post_meta($matchId, 'bil_match_home', 'Bjørnevatn');
            update_post_meta($matchId, 'bil_match_away', 'Synthetic visitor');
            update_post_meta($matchId, 'bil_match_start', time() + 3600);
        }
        $item->add_meta_data(BIL_WP_Ticket_Sale::ORDER_SNAPSHOT_META, [
            'ticket_type' => $matchTicket ? 'match' : 'season',
            'quantity' => 1,
            'holders' => ['Test Person'],
            'match_id' => $matchId,
            'season_year' => $matchTicket ? null : $year,
            'valid_until' => $matchTicket ? null : $year . '-12-31',
        ], true);
        $order->add_item($item);
        $goods = new WC_Product_Simple();
        $goods->set_name('Synthetic physical goods');
        $goods->set_regular_price('30');
        $goods->save();
        $order->add_product($goods, 1);
        $order->calculate_totals();
        $order->save();
        $id = $order->get_id();
        $tickets = static fn () => $wpdb->get_col($wpdb->prepare(
            'SELECT id FROM %i WHERE order_id = %d ORDER BY id',
            BIL_WP_Entitlements::table(),
            $id
        ));
        $deliveries = [];
        $capture = static function ($result, $mail) use (&$deliveries) {
            $pdfs = array_filter((array) $mail['attachments'], static fn ($path) => str_starts_with(basename($path), 'BIL-'));
            if ($pdfs) {
                $deliveries[] = [
                    'to' => $mail['to'],
                    'pdfs' => array_map('file_get_contents', array_values($pdfs)),
                    'subject' => $mail['subject'],
                    'message' => $mail['message'],
                ];
            }
            return true;
        };
        add_filter('pre_wp_mail', $capture, 10, 2);
        try {
            if ($cod) {
                // COD checkout enters processing; even a paid date alone is not sufficient.
                $order->update_status('processing');
                $order->set_date_paid(time());
                $order->save();
                self::assertTrue(is_wp_error(BIL_WP_Paid_Season_Orders::fulfill($id)));
                self::assertSame([], $tickets());
                self::assertSame([], $deliveries);
                $order->update_status('completed');
            } else {
                $order->update_status('on-hold');
                self::assertTrue(is_wp_error(BIL_WP_Paid_Season_Orders::fulfill($id)));
                self::assertSame([], $tickets());
                self::assertSame([], $deliveries);
                self::assertTrue($order->payment_complete('synthetic-paid'));
                self::assertSame('processing', wc_get_order($id)->get_status());
            }
            $ids = $tickets();
            self::assertCount(1, $ids);
            self::assertCount(1, $deliveries);
            // A previously queued fallback is harmless once the native email succeeds.

            // Repeated payment notifications must keep the same entitlement.
            $order->payment_complete();
            self::assertSame($ids, $tickets());
            BIL_WP_Ticket_Email::run($id, 1);
            self::assertCount(1, $deliveries);
            self::assertNotSame(__('Dine sesongkort fra Bjørnevatn IL', 'bjornevatn-il'), $deliveries[0]['subject']);
            self::assertContains($address, (array) $deliveries[0]['to']);
            self::assertCount(1, $deliveries[0]['pdfs']);
            self::assertStringStartsWith('%PDF-', $deliveries[0]['pdfs'][0]);
            self::assertStringContainsString('PDF-vedlegg', $deliveries[0]['message']);
            self::assertStringContainsString('Min side', $deliveries[0]['message']);
            self::assertStringContainsString('Angrerett:', $deliveries[0]['message']);
            if ($cod) {
                self::assertStringContainsString('ferdigbehandlet', $deliveries[0]['subject']);
                self::assertStringContainsString('Ordren din er ferdigbehandlet', $deliveries[0]['message']);
            }
            self::assertSame(
                ['state' => 'sent', 'attempt' => 1],
                wc_get_order($id)->get_meta('_bil_season_ticket_email_state', true, 'edit')
            );
            BIL_WP_Ticket_Email::run($id, 1);
            self::assertCount(1, $deliveries);
            self::assertSame($ids, $tickets());
            if (!$cod) {
                $order->update_status('completed');
                self::assertCount(1, $deliveries);
            }
        } finally {
            remove_filter('pre_wp_mail', $capture, 10);
            as_unschedule_all_actions('bil_send_season_tickets', [$id, 1], 'bil-tickets');
        }
    }
}
