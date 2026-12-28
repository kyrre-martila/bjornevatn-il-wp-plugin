<?php
use PHPUnit\Framework\TestCase;

final class RentalWooCommerceTest extends TestCase {
    public function test_account_mobile_validation_and_storage(): void {
        $previous = $_POST;
        $id = wp_insert_user(['user_login' => 'bil-phone-' . wp_generate_uuid4(), 'user_pass' => wp_generate_password()]);
        self::assertIsInt($id);
        try {
            $_POST = ['register' => '1'];
            self::assertTrue(BIL_WP_Ticket_Account::validate_registration_phone(new WP_Error())->has_errors());
            $_POST['bil_phone'] = 'invalid';
            self::assertTrue(BIL_WP_Ticket_Account::validate_registration_phone(new WP_Error())->has_errors());
            $_POST['bil_phone'] = '+47 900 00 000';
            self::assertFalse(BIL_WP_Ticket_Account::validate_registration_phone(new WP_Error())->has_errors());
            BIL_WP_Ticket_Account::save_phone($id);
            self::assertSame('+47 900 00 000', get_user_meta($id, 'billing_phone', true));
            $_POST = [];
            self::assertFalse(BIL_WP_Ticket_Account::validate_registration_phone(new WP_Error())->has_errors());
            self::assertTrue(BIL_WP_Ticket_Account::validate_profile_phone(new WP_Error())->has_errors());
        } finally {
            $_POST = $previous;
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($id);
        }
    }

    public function test_ordinary_invoice_heading_is_unchanged(): void {
        $order = new WC_Order();
        self::assertSame('Original', BIL_WP_Rental::payment_email_heading('Original', $order));
    }

    public function test_rate_start_restrictions_and_legacy_defaults(): void {
        $friday = new DateTimeImmutable('2027-01-15 16:00:00', wp_timezone());
        $rate = ['days' => [5], 'first_hour' => 15, 'last_hour' => 18];
        self::assertTrue(BIL_WP_Rental::rate_allows_start($rate, $friday->getTimestamp()));
        self::assertFalse(BIL_WP_Rental::rate_allows_start($rate, $friday->modify('+1 day')->getTimestamp()));
        self::assertFalse(BIL_WP_Rental::rate_allows_start($rate, $friday->modify('-2 hours')->getTimestamp()));
        self::assertFalse(BIL_WP_Rental::rate_allows_start($rate, $friday->modify('+1 minute')->getTimestamp()));
        self::assertTrue(BIL_WP_Rental::rate_allows_start([], $friday->modify('+1 day')->getTimestamp()));
        self::assertTrue(BIL_WP_Rental::rate_allows_period(['mode' => 'hourly'], $friday->getTimestamp(), $friday->modify('+8 hours')->getTimestamp()));
        self::assertFalse(BIL_WP_Rental::rate_allows_period(['mode' => 'hourly'], $friday->getTimestamp(), $friday->modify('+9 hours')->getTimestamp()));
        self::assertTrue(BIL_WP_Rental::rate_allows_period(['mode' => 'fixed', 'hours' => 48], $friday->getTimestamp(), $friday->modify('+48 hours')->getTimestamp()));
        $row = ['name' => 'Weekend', 'mode' => 'fixed', 'hours' => '48', 'price' => '7000', 'days' => ['', '5'], 'first_hour' => '15', 'last_hour' => '18'];
        $rates = BIL_WP_Rental::normalize_rates([$row]);
        self::assertSame([5], $rates[0]['days']);
        self::assertSame(700000, $rates[0]['price_ore']);
        $row['days'] = [''];
        self::assertNull(BIL_WP_Rental::normalize_rates([$row]));
        $row['days'] = ['5'];
        $row['first_hour'] = '19';
        self::assertNull(BIL_WP_Rental::normalize_rates([$row]));
    }

    public function test_booking_selection_and_owned_hold_rendering(): void {
        self::assertTrue(BIL_WP_Installer::install());
        if (!post_type_exists(BIL_WP_Rental::TYPE)) {
            BIL_WP_Rental::register();
        }
        $previous = get_option('bil_rental_settings', false);
        $holds = get_option('bil_rental_holds', false);
        $query = $_GET;
        $cookies = $_COOKIE;
        $user = get_current_user_id();
        $previousPost = $GLOBALS['post'] ?? null;
        $customer = null;
        $page = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Rental booking test page'], true);
        self::assertIsInt($page);
        $GLOBALS['post'] = get_post($page);
        $product = new WC_Product_Simple();
        $product->set_name('Booking UI fixture');
        $product->set_status('publish');
        $product->set_virtual(true);
        $product->set_catalog_visibility('hidden');
        $product->set_sold_individually(true);
        $product->save();
        try {
            wp_set_current_user(0);
            $day = current_datetime()->modify('+90 days')->setTime(16, 0);
            $start = $day->getTimestamp();
            $end = $start + 2 * HOUR_IN_SECONDS;
            $settings = ['product_id' => $product->get_id(), 'buffer_hours' => 0, 'rates' => [
                ['name' => 'Hourly fixture', 'mode' => 'hourly', 'hours' => 1, 'price_ore' => 30000, 'first_hour' => 16, 'last_hour' => 16],
                ['name' => 'Weekend fixture', 'mode' => 'fixed', 'hours' => 48, 'price_ore' => 480000, 'first_hour' => 16, 'last_hour' => 16],
            ]];
            update_option('bil_rental_settings', $settings);
            delete_option('bil_rental_holds');
            unset($_COOKIE['bil_rental_hold']);
            $_GET = ['bil_day' => $day->format('Y-m-d'), 'bil_rate' => '0', 'bil_start' => (string) $start, 'bil_end' => (string) $end];
            $html = BIL_WP_Rental::form_shortcode();
            self::assertStringContainsString('id="bil-rental-start"', $html);
            self::assertStringContainsString('id="bil-rental-end"', $html);
            self::assertSame(2, substr_count($html, "selected='selected'"));
            self::assertStringContainsString('bil-rental-rate--selected', $html);
            self::assertStringContainsString('bil-rental-summary__price">600 kr', $html);
            self::assertStringContainsString('value="bil_hold_rental"', $html);
            $_GET['bil_rate'] = '1';
            $_GET['bil_end'] = (string) ($start + 48 * HOUR_IN_SECONDS);
            $html = BIL_WP_Rental::form_shortcode();
            self::assertStringContainsString('id="bil-rental-start"', $html);
            self::assertStringNotContainsString('id="bil-rental-end"', $html);
            self::assertStringContainsString('48 timer', $html);
            self::assertStringContainsString('bil-rental-summary__price">' . esc_html(number_format_i18n(4800, 0) . ' kr'), $html);
            self::assertStringContainsString('value="bil_hold_rental"', $html);
            $_GET['bil_rate'] = '0';
            $_GET['bil_end'] = (string) $end;
            $token = str_repeat('d', 64);
            $hold = ['start' => $start, 'end' => $end, 'rate' => 0,
                'version' => hash('sha256', (string) wp_json_encode([$settings['product_id'], $settings['rates']])),
                'expires' => time() + 1800, 'return' => home_url('/')];
            update_option('bil_rental_holds', [hash('sha256', $token) => $hold], false);
            $_COOKIE['bil_rental_hold'] = $token;
            $html = BIL_WP_Rental::form_shortcode();
            self::assertStringContainsString('bil-rental-countdown', $html);
            self::assertStringNotContainsString('id="bil-rental-start"', $html);
            self::assertStringNotContainsString('id="bil-rental-end"', $html);
            self::assertStringNotContainsString('value="bil_hold_rental"', $html);
            self::assertStringContainsString('value="bil_cancel_hold"', $html);
            self::assertStringNotContainsString('form="bil-rental-request"', $html);
            self::assertStringContainsString('redirect_to=', $html);
            self::assertGreaterThan(strpos($html, 'redirect_to='), strpos($html, 'value="bil_cancel_hold"'));
            $customer = wp_insert_user(['user_login' => 'rental_ui_' . wp_generate_password(12, false), 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
            self::assertIsInt($customer);
            wp_set_current_user($customer);
            $html = BIL_WP_Rental::form_shortcode();
            self::assertStringContainsString('id="bil-rental-request"', $html);
            self::assertStringContainsString('value="bil_request_rental"', $html);
            self::assertStringContainsString('value="bil_cancel_hold"', $html);
            self::assertStringContainsString('</form><div class="bil-rental-actions"><button', $html);
            self::assertStringContainsString('type="submit" form="bil-rental-request"', $html);
            self::assertGreaterThan(strpos($html, 'form="bil-rental-request"'), strpos($html, 'value="bil_cancel_hold"'));
            wp_set_current_user(0);
            $_GET['bil_day'] = $day->modify('+1 day')->format('Y-m-d');
            $html = BIL_WP_Rental::form_shortcode();
            self::assertStringContainsString('id="bil-rental-start"', $html);
            self::assertStringNotContainsString('bil-rental-countdown', $html);
            $_GET['bil_day'] = $day->format('Y-m-d');
            unset($_GET['bil_start'], $_GET['bil_end']);
            self::assertStringContainsString('id="bil-rental-start"', BIL_WP_Rental::form_shortcode());
            self::assertSame($hold, get_option('bil_rental_holds')[hash('sha256', $token)]);
            $_COOKIE['bil_rental_hold'] = str_repeat('e', 64);
            $_GET['bil_start'] = (string) $start;
            $_GET['bil_end'] = (string) $end;
            $html = BIL_WP_Rental::form_shortcode();
            self::assertStringNotContainsString('bil-rental-countdown', $html);
            self::assertStringNotContainsString('value="bil_hold_rental"', $html);
        } finally {
            $_GET = $query;
            $_COOKIE = $cookies;
            wp_set_current_user($user);
            if (is_int($customer)) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($customer);
            }
            $product->delete(true);
            $GLOBALS['post'] = $previousPost;
            wp_delete_post($page, true);
            foreach (['bil_rental_settings' => $previous, 'bil_rental_holds' => $holds] as $option => $value) {
                if (false === $value) {
                    delete_option($option);
                } else {
                    update_option($option, $value);
                }
            }
        }
    }

    public function test_overlap_boundaries_and_buffer(): void {
        self::assertTrue(BIL_WP_Rental::overlaps(100, 200, 150, 250, 0));
        self::assertFalse(BIL_WP_Rental::overlaps(100, 200, 200, 300, 0));
        self::assertTrue(BIL_WP_Rental::overlaps(100, 200, 200, 300, 10));
        self::assertFalse(BIL_WP_Rental::overlaps(100, 200, 210, 300, 10));
        self::assertFalse(BIL_WP_Rental::overlaps(200, 300, 100, 200, 10, false, true));
        self::assertFalse(BIL_WP_Rental::overlaps(100, 200, 200, 300, 10, true, false));
        self::assertTrue(BIL_WP_Rental::overlaps(100, 200, 200, 300, 10, false, true));
        self::assertTrue(BIL_WP_Rental::overlaps(200, 300, 100, 200, 10, true, false));
        self::assertFalse(BIL_WP_Rental::overlaps(100, 200, 200, 300, 10, true, true));
        self::assertTrue(BIL_WP_Rental::overlaps(100, 201, 200, 300, 10, true, true));
    }

    public function test_active_hold_blocks_other_browsers_and_expiry_releases_period(): void {
        self::assertTrue(BIL_WP_Installer::install());
        if (!post_type_exists(BIL_WP_Rental::TYPE)) {
            BIL_WP_Rental::register();
        }
        $previous = get_option('bil_rental_holds', false);
        $settings = get_option('bil_rental_settings', false);
        $cookies = $_COOKIE;
        $token = str_repeat('a', 64);
        $key = hash('sha256', $token);
        $start = time() + 30 * DAY_IN_SECONDS;
        $end = $start + HOUR_IN_SECONDS;
        $hold = ['start' => $start, 'end' => $end, 'rate' => 0, 'version' => str_repeat('b', 64), 'expires' => time() + 1800, 'return' => home_url('/?bil_day=2027-01-12')];
        try {
            update_option('bil_rental_settings', ['buffer_hours' => 0]);
            update_option('bil_rental_holds', [$key => $hold], false);
            unset($_COOKIE['bil_rental_hold']);
            self::assertFalse(BIL_WP_Rental::available($start, $end));
            self::assertFalse(BIL_WP_Rental::available($start, $end, 0, false, true));
            self::assertTrue(BIL_WP_Rental::available($end, $end + HOUR_IN_SECONDS));
            self::assertSame(home_url('/'), BIL_WP_Rental::resume_booking(home_url('/')));
            $_COOKIE['bil_rental_hold'] = str_repeat('c', 64);
            self::assertFalse(BIL_WP_Rental::available($start, $end, 0, false, true));
            $_COOKIE['bil_rental_hold'] = $token;
            self::assertTrue(BIL_WP_Rental::available($start, $end, 0, false, true));
            self::assertFalse(BIL_WP_Rental::available($start, $end));
            self::assertSame($hold['return'], BIL_WP_Rental::resume_booking(home_url('/')));
            $hold['expires'] = time() - 1;
            update_option('bil_rental_holds', [$key => $hold], false);
            self::assertTrue(BIL_WP_Rental::available($start, $end));
            self::assertSame(home_url('/'), BIL_WP_Rental::resume_booking(home_url('/')));
            $hold['expires'] = time() + 1800;
            update_option('bil_rental_holds', [$key => $hold], false);
            delete_option('bil_rental_holds');
            self::assertTrue(BIL_WP_Rental::available($start, $end));
        } finally {
            $_COOKIE = $cookies;
            foreach (['bil_rental_holds' => $previous, 'bil_rental_settings' => $settings] as $option => $value) {
                if (false === $value) {
                    delete_option($option);
                } else {
                    update_option($option, $value);
                }
            }
        }
    }

    public function test_admin_rental_list_links_to_protected_detail_page(): void {
        self::assertTrue(BIL_WP_Installer::install());
        if (!post_type_exists(BIL_WP_Rental::TYPE)) {
            BIL_WP_Rental::register();
        }
        require_once ABSPATH . 'wp-admin/includes/screen.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
        $previous = get_current_user_id();
        // Foundation tests restore pre-install roles while leaving the schema installed.
        // Use a dedicated staff fixture with the actual domain capability.
        $staff = wp_insert_user([
            'user_login' => 'rental_staff_' . wp_generate_password(12, false),
            'user_pass' => wp_generate_password(),
            'role' => 'subscriber',
        ]);
        self::assertIsInt($staff);
        self::assertGreaterThan(0, $staff);
        get_user_by('id', $staff)->add_cap('bil_manage_settings');
        $screen = get_current_screen();
        $previousGet = $_GET;
        $customer = wp_insert_user([
            'user_login' => 'rental_review_' . wp_generate_password(12, false),
            'user_pass' => wp_generate_password(),
            'user_email' => 'review@example.test',
            'display_name' => 'review@example.test',
            'role' => 'subscriber',
        ]);
        self::assertIsInt($customer);
        self::assertGreaterThan(0, $customer);
        $id = wp_insert_post(['post_type' => BIL_WP_Rental::TYPE, 'post_status' => 'bil_r_requested', 'post_author' => $customer, 'post_title' => 'Weekend review fixture'], true);
        self::assertIsInt($id);
        self::assertGreaterThan(0, $id);
        $capture = static function (callable $render): string {
            ob_start();
            try {
                $render();
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        try {
            update_user_meta($customer, 'billing_first_name', 'Test');
            update_user_meta($customer, 'billing_last_name', 'Customer');
            update_user_meta($customer, 'billing_phone', '12345678');
            $start = current_datetime()->modify('+60 days')->setTime(10, 0);
            update_post_meta($id, '_bil_rental_customer_id', $customer);
            update_post_meta($id, '_bil_rental_start', $start->getTimestamp());
            update_post_meta($id, '_bil_rental_end', $start->modify('+48 hours')->getTimestamp());
            update_post_meta($id, '_bil_rental_customer_note', 'Review purpose');
            update_post_meta($id, '_bil_rental_price_ore', 700000);
            wp_set_current_user($staff);
            set_current_screen('edit-bil_rental');
            self::assertTrue(BIL_WP_Installer::ready());
            self::assertTrue(current_user_can('bil_manage_settings'));
            self::assertFalse(current_user_can('edit_post', $id));
            $columns = apply_filters('manage_bil_rental_posts_columns', ['title' => 'Title']);
            self::assertSame(['bil_rental_name', 'bil_rental_start', 'bil_rental_end', 'bil_rental_status'], array_keys($columns));
            self::assertSame('bil_rental_name', apply_filters('list_table_primary_column', 'title', 'edit-bil_rental'));
            $list = $capture(static function () use ($columns, $id): void {
                foreach (array_keys($columns) as $column) {
                    do_action('manage_bil_rental_posts_custom_column', $column, $id);
                }
            });
            self::assertStringContainsString('Test Customer', $list);
            self::assertStringContainsString('page=bil-rental-detail', $list);
            self::assertStringContainsString('rental_id=' . $id, $list);
            self::assertStringContainsString(wp_date('d.m.Y H:i', $start->getTimestamp()), $list);
            self::assertStringContainsString(wp_date('d.m.Y H:i', $start->modify('+48 hours')->getTimestamp()), $list);
            self::assertStringContainsString(BIL_WP_Rental::statuses()['bil_r_requested'], $list);
            self::assertStringNotContainsString('12345678', $list);
            self::assertStringNotContainsString('review@example.test', $list);
            self::assertStringNotContainsString('Review purpose', $list);
            self::assertStringNotContainsString('<form', $list);
            $_GET = ['rental_id' => (string) $id];
            $html = $capture(static fn () => BIL_WP_Rental::admin_detail_page());
            self::assertStringContainsString('Test Customer', $html);
            self::assertStringContainsString('12345678', $html);
            self::assertSame(1, substr_count($html, 'review@example.test'));
            self::assertStringContainsString('Review purpose', $html);
            self::assertStringContainsString('value="bil_update_rental"', $html);
            self::assertStringContainsString('value="bil_decide_rental"', $html);
            self::assertStringContainsString('value="' . wp_create_nonce('bil_decide_rental_' . $id) . '"', $html);
            self::assertStringContainsString('value="approve"', $html);
            self::assertStringContainsString('value="reject"', $html);
            self::assertStringNotContainsString('value="delete"', $html);
            $_GET = ['month' => $start->format('Y-m')];
            $calendar = $capture(static fn () => BIL_WP_Rental::calendar_page());
            self::assertStringContainsString('Weekend review fixture', $calendar);
            self::assertStringContainsString('rental_id=' . $id, $calendar);
            self::assertStringNotContainsString('bil_decide_rental', $calendar);
            self::assertStringNotContainsString('12345678', $calendar);
            wp_set_current_user($customer);
            self::assertFalse(current_user_can('bil_manage_settings'));
            self::assertSame('', $capture(static fn () => BIL_WP_Rental::admin_column('bil_rental_name', $id)));
            $_GET = ['rental_id' => (string) $id];
            $die = static fn () => static function ($message, $title, $args): void {
                throw new RuntimeException((string) $args['response']);
            };
            add_filter('wp_die_handler', $die);
            try {
                $capture(static fn () => BIL_WP_Rental::admin_detail_page());
                self::fail('Customer could access rental administration');
            } catch (RuntimeException $error) {
                self::assertSame('403', $error->getMessage());
            } finally {
                remove_filter('wp_die_handler', $die);
            }
            wp_set_current_user($staff);
            wp_update_post(['ID' => $id, 'post_status' => 'bil_r_unpaid']);
            $html = $capture(static fn () => BIL_WP_Rental::admin_detail_page());
            self::assertStringNotContainsString('value="approve"', $html);
            self::assertStringContainsString('name="payment_checked" value="1" required', $html);
        } finally {
            wp_set_current_user($previous);
            $GLOBALS['current_screen'] = $screen;
            $_GET = $previousGet;
            wp_delete_post($id, true);
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($customer);
            wp_delete_user($staff);
        }
    }

    public function test_manual_rental_edit_and_external_payment_without_order(): void {
        self::assertTrue(BIL_WP_Installer::install());
        if (!post_type_exists(BIL_WP_Rental::TYPE)) {
            BIL_WP_Rental::register();
        }
        $previous = get_current_user_id();
        $staff = wp_insert_user(['user_login' => 'rental_manual_' . wp_generate_password(12, false), 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
        self::assertIsInt($staff);
        get_user_by('id', $staff)->add_cap('bil_manage_settings');
        $ids = [];
        $start = current_datetime()->modify('+400 days')->setTime(10, 0);
        $end = $start->modify('+12 hours');
        $format = static fn ($date) => $date->format('Y-m-d\TH:i');
        $ordersBefore = wc_get_orders(['limit' => 1, 'paginate' => true])->total;
        try {
            wp_set_current_user($staff);
            $created = BIL_WP_Abilities::execute('rental-create', [
                'kind' => 'bil_r_unpaid', 'title' => 'Manual customer', 'note' => 'Internal',
                'start' => $format($start), 'end' => $format($end), 'price_ore' => 300000,
                'manual_email' => 'manual@example.test', 'manual_phone' => '12345678',
                'rate_name' => 'Day rental', 'customer_note' => 'Fixture',
            ]);
            self::assertIsArray($created, is_wp_error($created) ? $created->get_error_message() : '');
            $id = $ids[] = $created['id'];
            self::assertSame('bil_r_unpaid', $created['status']);
            self::assertSame('300000', $created['price_ore']);
            self::assertSame('manual@example.test', $created['manual_email']);
            self::assertEmpty($created['order_id']);
            self::assertFalse(BIL_WP_Rental::available($start->getTimestamp(), $end->getTimestamp()));
            $otherStart = $start->modify('+30 days');
            $otherEnd = $otherStart->modify('+12 hours');
            $block = BIL_WP_Rental::create_manual('bil_r_blocked', 'Other booking', '', $otherStart->getTimestamp(), $otherEnd->getTimestamp());
            self::assertIsInt($block);
            $ids[] = $block;
            $overlap = BIL_WP_Abilities::execute('rental-update', ['id' => $id, 'start' => $format($otherStart), 'end' => $format($otherEnd), 'price_ore' => 123]);
            self::assertInstanceOf(WP_Error::class, $overlap);
            self::assertSame('bil_rental_overlap', $overlap->get_error_code());
            self::assertSame('300000', get_post_meta($id, '_bil_rental_price_ore', true));
            $newStart = $start->modify('+10 days');
            $newEnd = $newStart->modify('+12 hours');
            self::assertInstanceOf(WP_Error::class, BIL_WP_Rental::update_details($id, ['price_ore' => -1]));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Rental::update_details($id, ['start' => $format($newEnd), 'end' => $format($newStart)]));
            // A failed write must roll back preceding metadata changes.
            $failPrice = static fn ($check, $postId, $key) => $postId === $id && $key === '_bil_rental_price_ore' ? false : $check;
            add_filter('update_post_metadata', $failPrice, 10, 3);
            try {
                self::assertInstanceOf(WP_Error::class, BIL_WP_Rental::update_details($id, ['start' => $format($newStart), 'end' => $format($newEnd), 'price_ore' => 400000]));
            } finally {
                remove_filter('update_post_metadata', $failPrice, 10);
            }
            self::assertSame((string) $start->getTimestamp(), get_post_meta($id, '_bil_rental_start', true));
            $updated = BIL_WP_Abilities::execute('rental-update', ['id' => $id, 'start' => $format($newStart), 'end' => $format($newEnd), 'price_ore' => 400000, 'note' => 'Edited']);
            self::assertIsArray($updated, is_wp_error($updated) ? $updated->get_error_message() : '');
            self::assertSame('400000', $updated['price_ore']);
            self::assertSame('Edited', $updated['internal_note']);
            self::assertTrue(BIL_WP_Rental::available($start->getTimestamp(), $end->getTimestamp()));
            self::assertFalse(BIL_WP_Rental::available($newStart->getTimestamp(), $newEnd->getTimestamp()));
            // Linked (even unpaid) orders must not have their agreed terms mutated.
            update_post_meta($id, '_bil_rental_order_id', 123);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Rental::update_details($id, ['price_ore' => 500000]));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Rental::update_details($id, ['paid_external' => true]));
            delete_post_meta($id, '_bil_rental_order_id');
            wp_set_current_user(0);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Rental::update_details($id, ['paid_external' => true]));
            wp_set_current_user($staff);
            $paid = BIL_WP_Abilities::execute('rental-update', ['id' => $id, 'paid_external' => true]);
            self::assertIsArray($paid, is_wp_error($paid) ? $paid->get_error_message() : '');
            self::assertSame('bil_r_confirmed', $paid['status']);
            self::assertSame($staff, $paid['external_payment']['by']);
            self::assertGreaterThan(0, $paid['external_payment']['at']);
            self::assertEmpty($paid['order_id']);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Rental::update_details($id, ['price_ore' => 500000]));
            self::assertTrue(BIL_WP_Rental::update_details($id, ['note' => 'Paid note']));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Rental::cancel_manual($id));
            self::assertSame($id, BIL_WP_Rental::cancel_manual($id, true));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Rental::delete_record($id));
            $direct = BIL_WP_Rental::create_manual('bil_r_unpaid', 'Already paid', '', $start->getTimestamp(), $end->getTimestamp(), ['price_ore' => 10000, 'paid_external' => true]);
            self::assertIsInt($direct);
            $ids[] = $direct;
            self::assertSame('bil_r_confirmed', get_post_status($direct));
            self::assertEmpty(get_post_meta($direct, '_bil_rental_order_id', true));
            self::assertSame($ordersBefore, wc_get_orders(['limit' => 1, 'paginate' => true])->total);
        } finally {
            foreach ($ids as $id) {
                wp_delete_post($id, true);
            }
            wp_set_current_user($previous);
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($staff);
        }
    }

    public function test_requested_rental_blocks_until_rejected(): void {
        self::assertTrue(BIL_WP_Installer::install());
        if (!post_type_exists(BIL_WP_Rental::TYPE)) {
            BIL_WP_Rental::register();
        }
        $start = time() + 60 * DAY_IN_SECONDS;
        $end = $start + HOUR_IN_SECONDS;
        $id = wp_insert_post(['post_type' => BIL_WP_Rental::TYPE, 'post_status' => 'bil_r_requested', 'post_title' => 'Pending fixture'], true);
        self::assertIsInt($id);
        self::assertGreaterThan(0, $id);
        try {
            update_post_meta($id, '_bil_rental_start', $start);
            update_post_meta($id, '_bil_rental_end', $end);
            self::assertFalse(BIL_WP_Rental::available($start, $end));
            self::assertTrue(BIL_WP_Rental::available($start, $end, $id));
            wp_update_post(['ID' => $id, 'post_status' => 'bil_r_rejected']);
            self::assertTrue(BIL_WP_Rental::available($start, $end));
        } finally {
            wp_delete_post($id, true);
        }
    }

    public function test_only_matching_unpaid_rental_order_can_be_paid(): void {
        self::assertTrue(BIL_WP_Installer::install());
        if (!post_type_exists(BIL_WP_Rental::TYPE)) {
            BIL_WP_Rental::register();
        }
        $id = wp_insert_post(['post_type' => BIL_WP_Rental::TYPE, 'post_status' => 'bil_r_unpaid', 'post_title' => 'Synthetic rental'], true);
        self::assertIsInt($id);
        self::assertGreaterThan(0, $id);
        $order = new WC_Order();
        try {
            $order->set_created_via('bil_rental');
            $order->set_currency('NOK');
            $order->set_total('100');
            $order->set_customer_id(1);
            $order->update_meta_data('_bil_rental_id', $id);
            $order->save();
            $statuses = ['pending', 'failed'];
            self::assertSame([], BIL_WP_Rental::payment_statuses($statuses, $order));
            update_post_meta($id, '_bil_rental_order_id', $order->get_id());
            update_post_meta($id, '_bil_rental_customer_id', 1);
            update_post_meta($id, '_bil_rental_price_ore', 10000);
            self::assertSame($statuses, BIL_WP_Rental::payment_statuses($statuses, $order));
            $order->set_total('101');
            self::assertSame([], BIL_WP_Rental::payment_statuses($statuses, $order));
            $order->set_total('100');
            $order->set_customer_id(2);
            self::assertSame([], BIL_WP_Rental::payment_statuses($statuses, $order));
            $order->set_customer_id(1);
            BIL_WP_Rental::confirm_paid_order($order->get_id());
            self::assertSame('bil_r_unpaid', get_post_status($id));
            $order->set_date_paid(time());
            $order->set_status('processing');
            $order->save();
            BIL_WP_Rental::confirm_paid_order($order->get_id());
            self::assertSame('bil_r_confirmed', get_post_status($id));
            BIL_WP_Rental::confirm_paid_order($order->get_id());
            self::assertSame('bil_r_confirmed', get_post_status($id));
            wp_update_post(['ID' => $id, 'post_status' => 'bil_r_cancelled']);
            self::assertSame([], BIL_WP_Rental::payment_statuses($statuses, $order));
            self::assertSame($statuses, BIL_WP_Rental::payment_statuses($statuses, new WC_Order()));
        } finally {
            $order->delete(true);
            wp_delete_post($id, true);
        }
    }

    public function test_account_only_displays_own_rentals_without_internal_notes(): void {
        self::assertTrue(BIL_WP_Installer::install());
        if (!post_type_exists(BIL_WP_Rental::TYPE)) {
            BIL_WP_Rental::register();
        }
        $previous = get_current_user_id();
        $users = [];
        $records = [];
        try {
            foreach (['owner', 'other'] as $name) {
                $user = wp_insert_user(['user_login' => 'rental_' . $name . '_' . wp_generate_password(12, false), 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
                self::assertIsInt($user);
                self::assertGreaterThan(0, $user);
                $users[] = $user;
                $record = wp_insert_post(['post_type' => BIL_WP_Rental::TYPE, 'post_status' => 'bil_r_requested', 'post_author' => $user, 'post_title' => 'Rental fixture ' . $name], true);
                self::assertIsInt($record);
                self::assertGreaterThan(0, $record);
                $records[] = $record;
                update_post_meta($record, '_bil_rental_customer_id', $user);
                update_post_meta($record, '_bil_rental_start', time() + 86400);
                update_post_meta($record, '_bil_rental_end', time() + 90000);
                update_post_meta($record, '_bil_rental_internal_note', 'Private fixture note');
            }
            wp_set_current_user($users[0]);
            ob_start();
            try {
                BIL_WP_Rental::render_account();
                $html = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            self::assertStringContainsString('Rental fixture owner', $html);
            self::assertStringNotContainsString('Rental fixture other', $html);
            self::assertStringNotContainsString('Private fixture note', $html);
        } finally {
            wp_set_current_user($previous);
            foreach ($records as $record) {
                wp_delete_post($record, true);
            }
            require_once ABSPATH . 'wp-admin/includes/user.php';
            foreach ($users as $user) {
                wp_delete_user($user);
            }
        }
    }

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
                $controller->add_to_cart(['id' => $rental->get_id(), 'quantity' => 1]);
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
