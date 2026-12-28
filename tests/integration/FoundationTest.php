<?php
use PHPUnit\Framework\TestCase;

final class FoundationTest extends TestCase {
    private int $admin;
    private array $roles;

    protected function setUp(): void {
        $this->roles = get_option(wp_roles()->role_key);
        $this->admin = (int) get_user_by('login', 'bil_test')->ID;
        wp_set_current_user($this->admin);
        foreach (['bil_schema_version', 'bil_settings', 'bil_migration_error'] as $key) {
            delete_option($key);
        }
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [];
        $_REQUEST = [];
    }

    protected function tearDown(): void {
        update_option(wp_roles()->role_key, $this->roles);
        wp_roles()->for_site();
        wp_set_current_user(0);
        $_POST = [];
        $_REQUEST = [];
    }

    public function test_bil_abilities_reject_non_bil_posts_and_anonymous_access(): void {
        self::assertTrue(BIL_WP_Installer::install());
        $id = wp_insert_post(['post_title' => 'Outside BIL', 'post_type' => 'post', 'post_status' => 'draft']);
        try {
            self::assertFalse(BIL_WP_Abilities::allowed('post-trash', ['id' => $id]));
            self::assertFalse(BIL_WP_Abilities::allowed('post-update', ['id' => $id]));
            wp_set_current_user(0);
            self::assertFalse(BIL_WP_Abilities::allowed('posts-query', ['post_type' => 'bil_rental']));
        } finally {
            wp_set_current_user($this->admin);
            wp_delete_post($id, true);
        }
    }

    public function test_bil_ability_editorial_crud_and_private_field_permissions(): void {
        self::assertTrue(BIL_WP_Installer::install());
        if (!post_type_exists('bil_team')) {
            BIL_WP_Football::register();
        }
        $id = 0;
        $subscriber = wp_insert_user(['user_login' => 'bil_ability_subscriber_' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
        self::assertIsInt($subscriber);
        try {
            $ability = wp_get_ability('bil/post-create');
            self::assertNotNull($ability);
            $created = $ability->execute(['post_type' => 'bil_team', 'fields' => ['title' => 'Ability fixture', 'status' => 'draft']]);
            self::assertIsArray($created);
            $id = $created['id'];
            self::assertSame('bil_team', get_post_type($id));
            self::assertFalse(BIL_WP_Abilities::allowed('post-get', ['id' => 0]));
            $updated = BIL_WP_Abilities::execute('post-update', ['id' => $id, 'fields' => ['meta' => ['_bil_team_spond' => 'SYNTHETIC', 'bil_team_level' => 'youth']]]);
            self::assertIsArray($updated);
            self::assertSame('SYNTHETIC', $updated['meta']['_bil_team_spond']);
            $read = wp_get_ability('bil/post-get');
            self::assertNotNull($read);
            self::assertSame('SYNTHETIC', $read->execute(['id' => $id])['meta']['_bil_team_spond']);
            $list = BIL_WP_Abilities::execute('posts-query', ['post_type' => 'bil_team', 'status' => 'draft', 'search' => 'Ability fixture']);
            self::assertContains($id, array_column($list['items'], 'id'));
            self::assertArrayNotHasKey('meta', $list['items'][0]);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Abilities::execute('post-update', ['id' => $id, 'fields' => ['meta' => ['_bil_rental_order_id' => 42]]]));
            wp_set_current_user($subscriber);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Abilities::execute('post-get', ['id' => $id]));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Abilities::execute('post-trash', ['id' => $id]));
            wp_set_current_user($this->admin);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Abilities::execute('post-delete', ['id' => $id]));
            self::assertSame('trash', BIL_WP_Abilities::execute('post-trash', ['id' => $id])['status']);
            self::assertSame('draft', BIL_WP_Abilities::execute('post-restore', ['id' => $id])['status']);
            self::assertSame('trash', BIL_WP_Abilities::execute('post-trash', ['id' => $id])['status']);
            self::assertTrue(BIL_WP_Abilities::execute('post-delete', ['id' => $id])['deleted']);
            self::assertNull(get_post($id));
        } finally {
            wp_set_current_user($this->admin);
            if ($id && get_post($id)) {
                wp_delete_post($id, true);
            }
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($subscriber);
        }
    }

    public function test_bil_rental_ability_retains_terminal_status_and_protects_orders(): void {
        self::assertTrue(BIL_WP_Installer::install());
        // Installation adds the role capability; refresh WP_User's cached capabilities.
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        self::assertTrue(current_user_can('bil_manage_settings'));
        if (!post_type_exists(BIL_WP_Rental::TYPE)) {
            BIL_WP_Rental::register();
        }
        $id = wp_insert_post(['post_type' => BIL_WP_Rental::TYPE, 'post_status' => 'bil_r_cancelled', 'post_title' => 'Ability rental fixture'], true);
        self::assertIsInt($id);
        try {
            $updated = BIL_WP_Abilities::execute('rental-update', ['id' => $id, 'note' => 'Synthetic note']);
            self::assertIsArray($updated, is_wp_error($updated) ? $updated->get_error_message() : '');
            self::assertSame('Synthetic note', $updated['internal_note']);
            update_post_meta($id, '_bil_rental_order_id', 123);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Abilities::execute('post-trash', ['id' => $id]));
            delete_post_meta($id, '_bil_rental_order_id');
            wp_update_post(['ID' => $id, 'post_status' => 'bil_r_confirmed']);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Abilities::execute('post-trash', ['id' => $id]));
            self::assertSame('bil_r_cancelled', BIL_WP_Abilities::execute('rental-cancel', ['id' => $id])['status']);
            self::assertSame('trash', BIL_WP_Abilities::execute('post-trash', ['id' => $id])['status']);
            self::assertSame('bil_r_cancelled', BIL_WP_Abilities::execute('post-restore', ['id' => $id])['status']);
            self::assertSame('trash', BIL_WP_Abilities::execute('post-trash', ['id' => $id])['status']);
            self::assertTrue(BIL_WP_Abilities::execute('post-delete', ['id' => $id])['deleted']);
            self::assertNull(get_post($id));
        } finally {
            if (get_post($id)) {
                wp_delete_post($id, true);
            }
        }
    }

    public function test_clean_repeated_install_without_woocommerce(): void {
        self::assertFalse(class_exists('WooCommerce'));
        self::assertFalse(BIL_WP_Installer::ready());
        self::assertTrue(BIL_WP_Installer::install());
        self::assertTrue(BIL_WP_Installer::ready());
        self::assertSame(7, (int) get_option('bil_schema_version'));
        self::assertNotSame(BIL_WP_VERSION, (string) get_option('bil_schema_version'));
        self::assertTrue(BIL_WP_Installer::save_settings(['club_name' => 'Synthetic club', 'match_sale_days' => 5, 'season_sale_end' => '', 'next_season_sale_start' => '']));
        self::assertTrue(BIL_WP_Installer::install());
        self::assertSame(['club_name' => 'Synthetic club', 'match_sale_days' => 5, 'season_sale_end' => '', 'next_season_sale_start' => ''], get_option('bil_settings'));
        self::assertFalse(post_type_exists('billett'));
        self::assertTrue(BIL_WP_Plugin::modules()['teams']);
        self::assertTrue(BIL_WP_Plugin::modules()['matches']);
    }

    public function test_actual_activation_callback_without_woocommerce(): void {
        do_action('activate_' . plugin_basename(BIL_WP_FILE), false);
        self::assertTrue(BIL_WP_Installer::ready());
    }

    public function test_failed_first_migration_blocks_writes_and_retry_preserves_checkpoint(): void {
        add_option('bil_settings', 'invalid fixture');
        self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_migration_failed');
        self::assertSame(0, (int) get_option('bil_schema_version', 0));
        self::assertFalse(BIL_WP_Installer::ready());
        self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::save_settings(['club_name' => 'Blocked']), 'bil_schema_unavailable');
        self::assertSame('invalid fixture', get_option('bil_settings'));
        delete_option('bil_settings');
        self::assertTrue(BIL_WP_Installer::install());
        self::assertTrue(BIL_WP_Installer::ready());
        self::assertFalse(get_option('bil_migration_error'));
    }

    public function test_partial_failure_and_retry_start_at_next_version(): void {
        remove_role('administrator'); // Deterministic failure in step 2, after defaults in step 1.
        self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_migration_failed');
        self::assertSame(1, (int) get_option('bil_schema_version'));
        update_option('bil_settings', ['club_name' => 'Preserve completed step']);
        add_role('administrator', 'Administrator', ['read' => true, 'manage_options' => true]);
        self::assertTrue(BIL_WP_Installer::install());
        self::assertSame(['club_name' => 'Preserve completed step'], get_option('bil_settings'));
        self::assertSame(7, (int) get_option('bil_schema_version'));
    }

    public function test_unknown_future_schema_never_downgrades_or_writes(): void {
        update_option('bil_schema_version', 99);
        self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_migration_failed');
        self::assertSame(99, (int) get_option('bil_schema_version'));
        self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::save_settings(['club_name' => 'Blocked']), 'bil_schema_unavailable');
    }

    public function test_malformed_schema_cannot_enable_writes_or_be_silently_reinstalled(): void {
        foreach (['2bad', ['invalid'], -1] as $version) {
            update_option('bil_schema_version', $version);
            self::assertFalse(BIL_WP_Installer::ready());
            self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_migration_failed');
            self::assertEquals($version, get_option('bil_schema_version')); // WP reloads scalar options as strings.
        }
    }

    public function test_role_database_failure_is_not_checkpointed_and_retry_recovers(): void {
        $fail = static fn ($value, $old) => $old;
        add_filter('pre_update_option_' . wp_roles()->role_key, $fail, 10, 2);
        try {
            self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_migration_failed');
            self::assertSame(1, (int) get_option('bil_schema_version'));
            self::assertFalse(BIL_WP_Installer::ready());
        } finally {
            remove_filter('pre_update_option_' . wp_roles()->role_key, $fail);
        }
        self::assertTrue(BIL_WP_Installer::install());
        self::assertTrue(BIL_WP_Installer::ready());
    }

    public function test_competing_connection_cannot_install_or_write_or_release_owner_lock(): void {
        global $wpdb;
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $name = BIL_WP_Installer::lock_name();
        self::assertSame('1', (string) $other->get_var($other->prepare('SELECT GET_LOCK(%s, 0)', $name)));
        try {
            self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_install_busy');
            self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::save_settings(['club_name' => 'Blocked']), 'bil_install_busy');
            self::assertSame(0, (int) get_option('bil_schema_version', 0));
            self::assertSame((string) $other->get_var('SELECT CONNECTION_ID()'), (string) $wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)', $name)));
        } finally {
            $other->close(); // Simulated crashed worker: lock is released without lease stealing.
        }
        // MySQL may process COM_QUIT asynchronously after mysqli::close returns.
        // A retry may legitimately remain busy until the server observes disconnect.
        $deadline = microtime(true) + 2.0;
        do {
            $free = (string) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $name));
            if ($free === '1') { break; }
            usleep(10000);
        } while (microtime(true) < $deadline);
        self::assertSame('1', $free, 'Server did not release the disconnected worker lock');
        self::assertTrue(BIL_WP_Installer::install());
    }

    public function test_exception_releases_lock_and_blocks_nested_install(): void {
        try {
            BIL_WP_Installer::locked(static function () {
                self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_install_busy');
                throw new RuntimeException('synthetic interrupted worker');
            });
            self::fail('Expected exception');
        } catch (RuntimeException $error) {
            self::assertSame('synthetic interrupted worker', $error->getMessage());
        }
        self::assertTrue(BIL_WP_Installer::install());
    }

    public function test_roles_separate_editorial_commercial_and_inspection(): void {
        self::assertTrue(BIL_WP_Installer::install());
        foreach (BIL_WP_Capabilities::roles() as $name => $definition) {
            $role = get_role($name);
            self::assertTrue($role->has_cap('read'));
            self::assertFalse($role->has_cap('manage_options'));
            self::assertFalse($role->has_cap('manage_woocommerce'));
            foreach ($definition[1] as $capability) {
                self::assertTrue($role->has_cap($capability), "$name: $capability");
            }
            self::assertSame($name === 'bil_club_administrator', $role->has_cap('bil_manage_settings'));
        }
        self::assertFalse(get_role('bil_inspector')->has_cap('bil_override_admission'));
        self::assertFalse(get_role('bil_team_editor')->has_cap('bil_manage_tickets'));
        self::assertTrue(get_role('bil_match_editor')->has_cap('bil_edit_matches'));
        self::assertFalse(get_role('bil_match_editor')->has_cap('bil_edit_matchs'));
        self::assertFalse(get_role('editor')->has_cap('bil_manage_settings'));
        self::assertFalse(get_role('subscriber')->has_cap('bil_scan_tickets'));
    }

    public function test_object_permissions_use_mapped_caps_and_type_boundary(): void {
        self::assertTrue(BIL_WP_Installer::install());
        register_post_type('bil_team', ['capabilities' => BIL_WP_Capabilities::editorial('team', 'teams'), 'map_meta_cap' => true]);
        $user = wp_insert_user(['user_login' => 'synthetic_team_editor_' . wp_generate_password(8, false), 'user_pass' => 'test', 'role' => 'bil_team_editor']);
        $post = wp_insert_post(['post_type' => 'bil_team', 'post_title' => 'Synthetic team', 'post_author' => $user, 'post_status' => 'publish']);
        try {
            wp_set_current_user($user);
            self::assertTrue(BIL_WP_Capabilities::can_edit($post, 'bil_team'));
            self::assertFalse(BIL_WP_Capabilities::can_edit($post, 'bil_match'));
            self::assertFalse(BIL_WP_Capabilities::can_edit($post, 'post'));
            self::assertFalse(BIL_WP_Capabilities::can_edit(99999999, 'bil_team'));
            $GLOBALS['post'] = get_post($post);
            self::assertFalse(BIL_WP_Capabilities::can_edit(0, 'bil_team'));
            unset($GLOBALS['post']);
            get_user_by('id', $user)->set_role('bil_inspector');
            wp_set_current_user(0);
            wp_set_current_user($user);
            self::assertFalse(BIL_WP_Capabilities::can_edit($post, 'bil_team'));
        } finally {
            wp_delete_post($post, true);
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($user);
            unregister_post_type('bil_team');
        }
    }

    public function test_all_private_pages_and_actions_reject_unauthorized_users(): void {
        foreach (['settings', 'diagnostics', 'save', 'install'] as $method) {
            wp_set_current_user(0);
            try {
                BIL_WP_Admin::$method();
                self::fail('Anonymous user reached ' . $method);
            } catch (RuntimeException $error) {
                self::assertSame(403, $error->getCode());
            }
        }
    }

    public function test_settings_csrf_method_and_invalid_shape_are_rejected(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        foreach (['GET', 'POST'] as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            try {
                BIL_WP_Admin::save();
                self::fail('Request should have been rejected');
            } catch (RuntimeException $error) {
                self::assertSame($method === 'GET' ? 405 : 403, $error->getCode());
            }
        }
        $_REQUEST['_wpnonce'] = wp_create_nonce('bil_save_settings');
        $_POST['club_name'] = ['invalid'];
        try {
            BIL_WP_Admin::save();
            self::fail('Array accepted');
        } catch (RuntimeException $error) {
            self::assertSame(400, $error->getCode());
        }
        self::assertSame(['club_name' => 'Bjørnevatn IL'], get_option('bil_settings'));
    }

    public function test_diagnostics_and_settings_render_without_woo_and_escape_settings(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        update_option('bil_settings', ['club_name' => '"><script>alert(1)</script>']);
        ob_start();
        BIL_WP_Admin::settings();
        BIL_WP_Admin::diagnostics();
        $html = ob_get_clean();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString(BIL_WP_VERSION, $html);
        self::assertStringContainsString(BIL_WP_Installer::SCHEMA_VERSION . ' / ' . BIL_WP_Installer::SCHEMA_VERSION, $html);
        self::assertStringContainsString('Verv: Aktiv', $html);
        self::assertStringContainsString('Sponsorer: Aktiv', $html);
        self::assertStringContainsString('Ikke installert; ikke påkrevd', $html);
    }

    public function test_settings_tabs_render_separate_forms_and_preserve_rental_settings(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        $query = $_GET;
        $previous = get_option('bil_rental_settings', false);
        $general = get_option('bil_settings');
        $redirect = static function ($location) { throw new RuntimeException($location, 302); };
        try {
            $_GET = [];
            ob_start();
            BIL_WP_Admin::settings();
            $html = ob_get_clean();
            self::assertStringContainsString('tab=general" aria-current="page"', $html);
            self::assertStringContainsString('tab=rental', $html);
            self::assertStringContainsString('value="bil_save_settings"', $html);
            self::assertStringNotContainsString('value="bil_save_rental_settings"', $html);
            $_GET = ['tab' => 'rental'];
            update_option('bil_rental_settings', ['buffer_hours' => 3, 'product_id' => 0, 'rates' => []], false);
            ob_start();
            BIL_WP_Admin::settings();
            $html = ob_get_clean();
            self::assertStringContainsString('tab=rental" aria-current="page"', $html);
            self::assertStringContainsString('value="bil_save_rental_settings"', $html);
            self::assertStringNotContainsString('value="bil_save_settings"', $html);
            self::assertStringContainsString('name="buffer_hours" min="0" max="168" step="1" required value="3"', $html);

            $_POST = ['product_id' => '0', 'buffer_hours' => '2', 'rates' => [
                ['name' => 'Daily fixture', 'mode' => 'fixed', 'hours' => '12', 'price' => '3000', 'days' => ['1'], 'first_hour' => '8', 'last_hour' => '12'],
            ]];
            $_REQUEST['_wpnonce'] = wp_create_nonce('bil_save_rental_settings');
            add_filter('wp_redirect', $redirect);
            try {
                BIL_WP_Rental::save_settings();
                self::fail('Expected redirect');
            } catch (RuntimeException $error) {
                self::assertSame(302, $error->getCode());
                self::assertSame(admin_url('admin.php?page=bil&tab=rental'), $error->getMessage());
            }
            self::assertSame($general, get_option('bil_settings'));
            self::assertSame(2, BIL_WP_Rental::settings()['buffer_hours']);
            self::assertSame(12, BIL_WP_Rental::settings()['rates'][0]['hours']);
            wp_set_current_user(0);
            foreach ([[BIL_WP_Admin::class, 'settings'], [BIL_WP_Rental::class, 'render_settings']] as $method) {
                try {
                    $method();
                    self::fail('Unauthorized rental settings access');
                } catch (RuntimeException $error) {
                    self::assertSame(403, $error->getCode());
                }
            }
        } finally {
            remove_filter('wp_redirect', $redirect);
            $_GET = $query;
            if (false === $previous) {
                delete_option('bil_rental_settings');
            } else {
                update_option('bil_rental_settings', $previous);
            }
        }
    }

    public function test_legacy_entry_points_are_unreachable_even_when_included(): void {
        global $wpdb;
        $before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}");
        $hooks = [];
        foreach (glob(BIL_WP_DIR . 'includes/*.php') as $file) {
            if (basename($file) === 'class-plugin.php') { continue; }
            $source = file_get_contents($file);
            preg_match_all('/add_(?:action|filter)\(\s*[\'\"]([^\'\"]+)/', $source, $matches);
            $hooks = array_merge($hooks, $matches[1]);
            include $file; // Deliberate direct inclusion, importer top-level init included.
        }
        foreach (array_unique($hooks) as $hook) {
            global $wp_filter;
            foreach (($wp_filter[$hook]->callbacks ?? []) as $callbacks) {
                foreach ($callbacks as $callback) {
                    self::assertFalse(is_string($callback['function']) && (str_starts_with($callback['function'], 'bil_wp_') || str_starts_with($callback['function'], 'kampimporter_')), $hook);
                }
            }
        }
        foreach (['admin_post_bil_wp_run_kampimport', 'admin_post_bil_wp_generate_ticket_pdf', 'admin_post_bil_wp_generate_ticket_qr', 'admin_post_bil_wp_activate_match_sales', 'wp_ajax_bil_wp_validate_ticket_code', 'woocommerce_order_status_completed', 'woocommerce_order_status_changed', 'bil_wp_run_kampimport'] as $hook) {
            do_action($hook, 123, 'completed', 'cancelled');
        }
        self::assertFalse(function_exists('kampimporter_hent'));
        self::assertFalse(function_exists('bil_wp_wc_match_generate_tickets'));
        self::assertFalse(function_exists('bil_wp_pdf_generate_for_ticket'));
        self::assertFalse(function_exists('bil_wp_ajax_validate_ticket_code'));
        self::assertSame($before, (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}"));
        self::assertFalse(get_option('bil_wp_match_product_id'));
    }

    public function test_initial_failure_recovery_is_available_before_capability_migration(): void {
        get_role('administrator')->remove_cap('bil_manage_settings');
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        add_option('bil_settings', 'broken fixture');
        self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_migration_failed');
        self::assertSame('activate_plugins', BIL_WP_Admin::capability());
        BIL_WP_Admin::authorize();
        ob_start();
        BIL_WP_Admin::diagnostics();
        $html = ob_get_clean();
        self::assertStringContainsString('bil_install', $html);
        self::assertStringContainsString('prøv igjen', $html);
        delete_option('bil_settings');
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        self::assertSame('bil_manage_settings', BIL_WP_Admin::capability());
    }

    public function test_public_requests_do_not_install_or_repair(): void {
        do_action('init');
        do_action('rest_api_init', rest_get_server());
        self::assertSame(0, (int) get_option('bil_schema_version', 0));
        self::assertFalse(get_option('bil_settings'));
        self::assertFalse(post_type_exists('fotballkamp'));
        self::assertFalse(post_type_exists('billettsalg_kamp'));
    }

    public function test_inspector_and_editor_direct_requests_cannot_access_admin_mutations(): void {
        self::assertTrue(BIL_WP_Installer::install());
        $id = wp_insert_user(['user_login' => 'synthetic_scoped_' . wp_generate_password(8, false), 'user_pass' => 'test', 'role' => 'bil_inspector']);
        try {
            foreach (['bil_inspector', 'bil_admission_supervisor', 'bil_team_editor', 'bil_match_editor', 'bil_sponsor_editor', 'bil_ticket_manager', 'bil_rental_manager', 'subscriber', 'editor'] as $role) {
                get_user_by('id', $id)->set_role($role);
                wp_set_current_user(0);
                wp_set_current_user($id);
                foreach (['settings', 'diagnostics', 'save', 'install'] as $method) {
                    try {
                        BIL_WP_Admin::$method();
                        self::fail("$role reached $method");
                    } catch (RuntimeException $error) {
                        self::assertSame(403, $error->getCode());
                    }
                }
            }
        } finally {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($id);
        }
    }

    public function test_settings_post_sanitizes_saves_and_failed_schema_blocks_handler(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        $_REQUEST['_wpnonce'] = wp_create_nonce('bil_save_settings');
        $_POST = ['club_name' => ' <b>Synthetic club</b> ', 'match_sale_days' => '5', 'season_sale_end' => '', 'next_season_sale_start' => ''];
        $redirect = static function ($location) { throw new RuntimeException($location, 302); };
        add_filter('wp_redirect', $redirect);
        try {
            try {
                BIL_WP_Admin::save();
                self::fail('Expected redirect');
            } catch (RuntimeException $error) {
                self::assertSame(302, $error->getCode());
            }
            self::assertSame(['club_name' => 'Synthetic club', 'match_sale_days' => 5, 'season_sale_end' => '', 'next_season_sale_start' => ''], get_option('bil_settings'));
            update_option('bil_migration_error', 'migration_failed');
            $_POST['club_name'] = 'Blocked';
            try {
                BIL_WP_Admin::save();
                self::fail('Failed schema accepted a write');
            } catch (RuntimeException $error) {
                self::assertSame(503, $error->getCode());
            }
            self::assertSame(['club_name' => 'Synthetic club', 'match_sale_days' => 5, 'season_sale_end' => '', 'next_season_sale_start' => ''], get_option('bil_settings'));
        } finally {
            remove_filter('wp_redirect', $redirect);
        }
    }

    public function test_entitlement_schema_upgrade_and_database_uniqueness(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        $table = BIL_WP_Entitlements::table();
        self::assertTrue(BIL_WP_Entitlements::schema_valid());
        $order = wp_rand(1000000, 999999999);
        $row = [
            'order_id' => $order,
            'order_item_id' => $order,
            'holder_index' => 1,
            'holder_name' => 'Synthetic Same Name',
            'ticket_type' => 'season',
            'season_year' => 2027,
            'valid_until' => '2027-12-31',
            'state' => 'pending',
            'token_hash' => hash('sha256', random_bytes(32)),
            'created_at' => '2026-12-01 12:00:00',
            'updated_at' => '2026-12-01 12:00:00',
        ];
        $old = $wpdb->suppress_errors(true);
        try {
            self::assertSame(1, $wpdb->insert($table, $row));
            // Same holder name is allowed in another paid slot.
            $second = array_replace($row, ['holder_index' => 2, 'token_hash' => hash('sha256', random_bytes(32))]);
            self::assertSame(1, $wpdb->insert($table, $second));
            self::assertFalse($wpdb->insert($table, array_replace($row, ['token_hash' => hash('sha256', random_bytes(32))])));
            self::assertFalse($wpdb->insert($table, array_replace($row, ['holder_index' => 3])));
            // Upgrade/retry is nondestructive, including already existing rows.
            update_option('bil_schema_version', 4);
            self::assertTrue(BIL_WP_Installer::install());
            self::assertSame(7, (int) get_option('bil_schema_version'));
            self::assertSame(2, (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE order_id = %d', $table, $order)));
        } finally {
            $wpdb->delete($table, ['order_id' => $order]);
            $wpdb->suppress_errors($old);
        }
    }

    public function test_entitlement_migration_failure_does_not_checkpoint_and_can_retry(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        update_option('bil_schema_version', 4);
        // Deterministic DDL failure, isolated to the disposable WordPress test database.
        $fail = static function ($query) {
            return str_starts_with($query, 'CREATE TABLE IF NOT EXISTS') && str_contains($query, 'bil_entitlements') ? 'invalid synthetic DDL' : $query;
        };
        $old = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_migration_failed');
            self::assertSame(4, (int) get_option('bil_schema_version'));
            self::assertFalse(BIL_WP_Installer::ready());
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($old);
        }
        self::assertTrue(BIL_WP_Installer::install());
        self::assertTrue(BIL_WP_Entitlements::schema_valid());
        self::assertTrue(BIL_WP_Installer::ready());
    }

    private function synthetic_ticket_line(): array {
        $id = wp_rand(1000000, 999999999);
        return [
            'order_id' => $id,
            'order_item_id' => $id,
            'quantity' => 2,
            'holders' => ['Synthetic Same Name', 'Synthetic Same Name'],
            'ticket_type' => 'season',
            'match_id' => null,
            'season_year' => 2027,
            'valid_until' => '2027-12-31',
        ];
    }

    public function test_pending_reservation_is_idempotent_and_credentials_are_stable(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        $line = $this->synthetic_ticket_line();
        $table = BIL_WP_Entitlements::table();
        try {
            $ids = BIL_WP_Issuance::reserve($line);
            self::assertIsArray($ids);
            self::assertCount(2, $ids);
            self::assertNotSame($ids[0], $ids[1]);
            self::assertSame($ids, BIL_WP_Issuance::reserve($line));
            $token = BIL_WP_Issuance::credential_for($ids[0]);
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $token);
            self::assertNotSame($token, BIL_WP_Issuance::credential_for($ids[1]));
            $row = $wpdb->get_row($wpdb->prepare('SELECT token_hash, state FROM %i WHERE id = %d', $table, $ids[0]), ARRAY_A);
            self::assertSame(hash('sha256', $token), $row['token_hash']);
            self::assertSame('pending', $row['state']);
            $wpdb->update($table, ['state' => 'revoked'], ['id' => $ids[0]]);
            self::assertSame($ids, BIL_WP_Issuance::reserve($line));
            self::assertSame('revoked', $wpdb->get_var($wpdb->prepare('SELECT state FROM %i WHERE id = %d', $table, $ids[0])));
            self::assertNull(BIL_WP_Issuance::credential_for($ids[0]));
            foreach ([
                array_replace($line, ['holders' => ['Different name', 'Synthetic Same Name']]),
                array_replace($line, ['quantity' => 1, 'holders' => ['Synthetic Same Name']]),
                array_replace($line, ['quantity' => 3, 'holders' => ['Synthetic Same Name', 'Synthetic Same Name', 'Extra']]),
                array_replace($line, ['valid_until' => '2028-12-31']),
            ] as $conflict) {
                self::assertInstanceOf(WP_Error::class, BIL_WP_Issuance::reserve($conflict), 'bil_issuance_failed');
            }
            self::assertSame(2, (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE order_id = %d', $table, $line['order_id'])));
        } finally {
            $wpdb->delete($table, ['order_id' => $line['order_id']]);
        }
    }

    public function test_reservation_preserves_unicode_names_and_rejects_changed_snapshot(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        $line = $this->synthetic_ticket_line();
        $line['holders'] = ["Åse O'Neill Ægir", str_repeat('Ø', 30)];
        $table = BIL_WP_Entitlements::table();
        try {
            $ids = BIL_WP_Issuance::reserve($line);
            self::assertIsArray($ids);
            self::assertCount(2, array_unique($ids));
            self::assertSame($line['holders'], $wpdb->get_col($wpdb->prepare(
                'SELECT holder_name FROM %i WHERE order_item_id = %d ORDER BY holder_index', $table, $line['order_item_id']
            )));
            self::assertSame($ids, BIL_WP_Issuance::reserve($line));
            $changed = array_replace($line, ['holders' => ["Ase O'Neill Ægir", $line['holders'][1]]]);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Issuance::reserve($changed), 'bil_issuance_failed');
            self::assertSame($ids, BIL_WP_Issuance::reserve($line));
        } finally {
            $wpdb->delete($table, ['order_id' => $line['order_id']]);
        }
    }

    public function test_ticket_account_policy_blocks_non_active_and_refunded_tickets(): void {
        $line = $this->synthetic_ticket_line();
        $ticket = [
            'order_id' => (string) $line['order_id'],
            'order_item_id' => (string) $line['order_item_id'],
            'holder_index' => '2',
            'holder_name' => $line['holders'][1],
            'season_year' => '2027',
            'valid_until' => '2027-12-31',
            'state' => 'active',
        ];
        $snapshot = $line;
        unset($snapshot['order_id'], $snapshot['order_item_id']);
        self::assertTrue(BIL_WP_Ticket_Account::snapshot_matches($ticket, $snapshot));
        self::assertFalse(BIL_WP_Ticket_Account::snapshot_matches(array_replace($ticket, ['holder_index' => '3']), $snapshot));
        self::assertFalse(BIL_WP_Ticket_Account::snapshot_matches(array_replace($ticket, ['holder_name' => 'Other holder']), $snapshot));
        self::assertFalse(BIL_WP_Ticket_Account::snapshot_matches(array_replace($ticket, ['valid_until' => '2028-12-31']), $snapshot));
        self::assertFalse(BIL_WP_Ticket_Account::snapshot_matches($ticket, $line));
        $clear = ['all' => '', 'lines' => []];
        $status = static fn(array $row, bool $paid = true, array $refund = ['all' => '', 'lines' => []], bool $valid = true, string $today = '2027-12-31') =>
            BIL_WP_Ticket_Account::status_for($row, $paid, $refund, $valid, $today);
        self::assertSame('active', $status($ticket));
        self::assertSame('expired', $status($ticket, true, $clear, true, '2028-01-01'));
        self::assertSame('unavailable', $status($ticket, false));
        self::assertSame('unavailable', $status($ticket, true, $clear, false));
        self::assertSame('review', $status($ticket, true, ['all' => 'review', 'lines' => []]));
        self::assertSame('revoked', $status($ticket, true, ['all' => '', 'lines' => [$line['order_item_id'] => 'revoked']]));
        self::assertSame('active', $status($ticket, true, ['all' => '', 'lines' => [$line['order_item_id'] + 1 => 'review']]));
        foreach (['pending', 'review', 'revoked'] as $state) {
            self::assertSame($state, $status(array_replace($ticket, ['state' => $state])));
        }
    }

    public function test_ticket_email_retry_barrier_and_dormant_hooks(): void {
        self::assertFalse(has_action('bil_send_season_tickets', [BIL_WP_Ticket_Email::class, 'run']));
        self::assertTrue(BIL_WP_Ticket_Email::may_attempt('', 1));
        self::assertFalse(BIL_WP_Ticket_Email::may_attempt('', 0));
        self::assertFalse(BIL_WP_Ticket_Email::may_attempt('', 4));
        self::assertFalse(BIL_WP_Ticket_Email::may_attempt(['state' => 'failed', 'attempt' => 1], 1));
        self::assertTrue(BIL_WP_Ticket_Email::may_attempt(['state' => 'failed', 'attempt' => 1], 2));
        self::assertTrue(BIL_WP_Ticket_Email::may_attempt(['state' => 'failed', 'attempt' => 2], 3));
        self::assertFalse(BIL_WP_Ticket_Email::may_attempt(['state' => 'failed', 'attempt' => 3], 4));
        foreach (['sending', 'sent', 'blocked', 'unexpected'] as $state) {
            self::assertFalse(BIL_WP_Ticket_Email::may_attempt(['state' => $state, 'attempt' => 1], 2));
        }
        self::assertFalse(BIL_WP_Ticket_Email::may_attempt(['state' => 'failed', 'attempt' => -1], 2));
    }

    public function test_ticket_account_is_dormant_and_denies_anonymous_download(): void {
        self::assertFalse(has_action('admin_post_bil_download_ticket', [BIL_WP_Ticket_Account::class, 'download']));
        self::assertFalse(has_action('woocommerce_account_bil-tickets_endpoint', [BIL_WP_Ticket_Account::class, 'render']));
        wp_set_current_user(0);
        self::assertInstanceOf(WP_Error::class, BIL_WP_Ticket_Account::prepare_download(1), 'bil_ticket_access_denied');
    }

    public function test_season_pdf_rejects_pending_and_revoked_entitlements(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        self::assertInstanceOf(WP_Error::class, BIL_WP_Ticket_PDF::render_season_for_entitlement(0), 'bil_pdf_ticket_invalid');
        $line = $this->synthetic_ticket_line();
        $table = BIL_WP_Entitlements::table();
        try {
            $ids = BIL_WP_Issuance::reserve($line);
            self::assertCount(2, $ids);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Ticket_PDF::render_season_for_entitlement($ids[0]), 'bil_pdf_ticket_invalid');
            self::assertTrue(BIL_WP_Issuance::activate_order($line['order_id'], $ids));
            if (!is_readable(BIL_WP_DIR . 'runtime/vendor/autoload.php')) {
                self::assertInstanceOf(WP_Error::class, BIL_WP_Ticket_PDF::render_season_for_entitlement($ids[0]), 'bil_pdf_runtime_missing');
            }
            self::assertSame(['review' => 0, 'revoked' => 2], BIL_WP_Issuance::invalidate_order($line['order_id'], 'revoked', []));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Ticket_PDF::render_season_for_entitlement($ids[0]), 'bil_pdf_ticket_invalid');
        } finally {
            $wpdb->delete($table, ['order_id' => $line['order_id']]);
        }
    }

    public function test_paid_order_activation_requires_complete_set_and_never_reactivates_revoked(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        $line = $this->synthetic_ticket_line();
        $table = BIL_WP_Entitlements::table();
        try {
            $ids = BIL_WP_Issuance::reserve($line);
            self::assertCount(2, $ids);
            $states = static fn() => $wpdb->get_col($wpdb->prepare('SELECT state FROM %i WHERE order_id = %d ORDER BY id', $table, $line['order_id']));
            self::assertFalse(BIL_WP_Issuance::activate_order($line['order_id'], [$ids[0]]));
            self::assertFalse(BIL_WP_Issuance::activate_order($line['order_id'], [$ids[0], $ids[0]]));
            self::assertSame(['pending', 'pending'], $states());
            self::assertTrue(BIL_WP_Issuance::activate_order($line['order_id'], $ids));
            self::assertTrue(BIL_WP_Issuance::activate_order($line['order_id'], array_reverse($ids)));
            self::assertSame(['active', 'active'], $states());
            $wpdb->update($table, ['state' => 'revoked'], ['id' => $ids[0]]);
            self::assertFalse(BIL_WP_Issuance::activate_order($line['order_id'], $ids));
            self::assertSame(['revoked', 'active'], $states());
            self::assertNotSame(BIL_WP_Issuance::season_number(2027, $ids[0]), BIL_WP_Issuance::season_number(2027, $ids[1]));
            self::assertSame('BIL-2027-0001', BIL_WP_Issuance::season_number(2027, 1));
            self::assertSame('BIL-2027-10000', BIL_WP_Issuance::season_number(2027, 10000));
            self::assertFalse(has_action('woocommerce_payment_complete', [BIL_WP_Paid_Season_Orders::class, 'payment_complete']));
        } finally {
            $wpdb->delete($table, ['order_id' => $line['order_id']]);
        }
    }

    public function test_season_refund_cutoff_is_first_eligible_match_or_ten_days(): void {
        $paid = (new DateTimeImmutable('2027-06-09 12:00', wp_timezone()))->getTimestamp();
        $kickoff = (new DateTimeImmutable('2027-06-12 16:00', wp_timezone()))->getTimestamp();
        self::assertSame($kickoff, BIL_WP_Ticket_Sale::season_refund_deadline($paid, $kickoff));
        self::assertTrue(BIL_WP_Ticket_Sale::season_refund_allowed($paid, $kickoff, $kickoff - 1));
        self::assertFalse(BIL_WP_Ticket_Sale::season_refund_allowed($paid, $kickoff, $kickoff));
        self::assertSame($paid + 10 * DAY_IN_SECONDS, BIL_WP_Ticket_Sale::season_refund_deadline($paid, null));
        self::assertSame($paid + 10 * DAY_IN_SECONDS, BIL_WP_Ticket_Sale::season_refund_deadline($paid, $paid + 21 * DAY_IN_SECONDS));
        self::assertFalse(BIL_WP_Ticket_Sale::season_refund_allowed($paid, null, $paid + 10 * DAY_IN_SECONDS));
        self::assertFalse(BIL_WP_Ticket_Sale::season_refund_allowed($paid, $paid - 1, $paid));
        self::assertFalse(BIL_WP_Ticket_Sale::season_refund_allowed($paid, $paid, $paid));
        self::assertFalse(BIL_WP_Ticket_Sale::season_refund_allowed($paid, null, $paid - 1));
        self::assertNull(BIL_WP_Ticket_Sale::season_refund_deadline(0, null));
    }

    public function test_refund_plan_does_not_guess_holder_identity(): void {
        $quantities = [41 => 2, 42 => 1, 43 => 0];
        $plan = static fn($refunds) => BIL_WP_Paid_Season_Orders::refund_plan($quantities, $refunds);
        self::assertSame(['all' => '', 'lines' => [41 => 'review'], 'slots' => []], $plan([['unallocated' => false, 'items' => [41 => 1]]]));
        self::assertSame(['all' => '', 'lines' => [41 => 'revoked', 42 => 'revoked'], 'slots' => []], $plan([
            ['unallocated' => false, 'items' => [41 => 1, 42 => 1]],
            ['unallocated' => false, 'items' => [41 => 1]],
        ]));
        self::assertSame(['all' => '', 'lines' => [43 => 'review'], 'slots' => []], $plan([['unallocated' => false, 'items' => [43 => 1]]]));
        self::assertSame(['all' => 'review', 'lines' => [], 'slots' => []], $plan([['unallocated' => true, 'items' => []]]));
        self::assertSame(['all' => 'review', 'lines' => [42 => 'revoked'], 'slots' => []], $plan([['unallocated' => true, 'items' => [42 => 1]]]));
        self::assertSame(['all' => '', 'lines' => [41 => 'review'], 'slots' => []], $plan([['unallocated' => false, 'items' => [41 => 3]]]));
        self::assertFalse(has_action('woocommerce_order_refunded', [BIL_WP_Paid_Season_Orders::class, 'invalidation_event']));
    }


    public function test_refund_quote_components_preserve_original_paid_amounts(): void {
        $sum = ['net' => 0, 'taxes' => [4 => 0, 9 => 0], 'total' => 0];
        foreach ([1, 2, 3] as $slot) {
            $parts = BIL_WP_Ticket_Sale::slot_refund_components(10001, [4 => 2501, 9 => 501], 3, $slot);
            $sum['net'] += $parts['net'];
            $sum['taxes'][4] += $parts['taxes'][4];
            $sum['taxes'][9] += $parts['taxes'][9];
            $sum['total'] += $parts['total'];
        }
        self::assertSame(['net' => 10001, 'taxes' => [4 => 2501, 9 => 501], 'total' => 13003], $sum);
        self::assertNull(BIL_WP_Ticket_Sale::slot_refund_components(100, [4 => -1], 2, 1));
        self::assertNull(BIL_WP_Ticket_Sale::slot_refund_components(100, [4 => '3'], 2, 1));
        self::assertNull(BIL_WP_Ticket_Sale::slot_refund_components(100, [], 2, 3));
        self::assertNull(BIL_WP_Ticket_Sale::slot_refund_components(PHP_INT_MAX, [4 => 1], 1, 1));
    }

    public function test_self_service_refund_stays_disabled_and_hold_is_exact_and_nonrepeatable(): void {
        global $wpdb;
        self::assertFalse(BIL_WP_Ticket_Account::refunds_enabled());
        self::assertFalse(has_action('admin_post_bil_refund_ticket', [BIL_WP_Ticket_Account::class, 'refund']));
        wp_set_current_user(0);
        self::assertInstanceOf(WP_Error::class, BIL_WP_Ticket_Account::execute_refund(1), 'bil_ticket_refund_denied');
        self::assertTrue(BIL_WP_Installer::install());
        $line = $this->synthetic_ticket_line();
        $table = BIL_WP_Entitlements::table();
        try {
            $ids = BIL_WP_Issuance::reserve($line);
            self::assertCount(2, $ids);
            self::assertFalse(BIL_WP_Issuance::hold_refund_slot($ids[1], $line['order_id'], $line['order_item_id'], 2));
            self::assertTrue(BIL_WP_Issuance::activate_order($line['order_id'], $ids));
            self::assertFalse(BIL_WP_Issuance::hold_refund_slot($ids[1], $line['order_id'], $line['order_item_id'], 1));
            self::assertFalse(BIL_WP_Issuance::hold_refund_slot($ids[1], $line['order_id'] + 1, $line['order_item_id'], 2));
            self::assertTrue(BIL_WP_Issuance::hold_refund_slot($ids[1], $line['order_id'], $line['order_item_id'], 2));
            self::assertFalse(BIL_WP_Issuance::hold_refund_slot($ids[1], $line['order_id'], $line['order_item_id'], 2));
            self::assertSame(['active', 'review'], $wpdb->get_col($wpdb->prepare('SELECT state FROM %i WHERE order_id = %d ORDER BY holder_index', $table, $line['order_id'])));
            self::assertSame(['review' => 0, 'revoked' => 1], BIL_WP_Issuance::invalidate_order($line['order_id'], '', [], [$line['order_item_id'] => [2]]));
            self::assertSame(['active', 'revoked'], $wpdb->get_col($wpdb->prepare('SELECT state FROM %i WHERE order_id = %d ORDER BY holder_index', $table, $line['order_id'])));
        } finally {
            $wpdb->delete($table, ['order_id' => $line['order_id']]);
        }
    }

    public function test_refund_slot_allocation_and_minor_unit_rounding(): void {
        $quantities = [41 => 3, 42 => 2];
        $refund = ['unallocated' => false, 'items' => [41 => 1], 'slots' => [41 => [2]]];
        $plan = BIL_WP_Paid_Season_Orders::refund_plan($quantities, [$refund]);
        self::assertSame(['all' => '', 'lines' => [], 'slots' => [41 => [2]]], $plan);
        $ticket = ['order_item_id' => 41, 'holder_index' => 2, 'state' => 'active', 'valid_until' => '2027-12-31'];
        self::assertSame('revoked', BIL_WP_Ticket_Account::status_for($ticket, true, $plan, true, '2027-06-01'));
        self::assertSame('active', BIL_WP_Ticket_Account::status_for(array_replace($ticket, ['holder_index' => 1]), true, $plan, true, '2027-06-01'));
        self::assertSame('active', BIL_WP_Ticket_Account::status_for(array_replace($ticket, ['order_item_id' => 42]), true, $plan, true, '2027-06-01'));
        $next = array_replace($refund, ['slots' => [41 => [3]]]);
        self::assertSame(['all' => '', 'lines' => [], 'slots' => [41 => [2, 3]]], BIL_WP_Paid_Season_Orders::refund_plan($quantities, [$refund, $next]));
        foreach ([
            array_replace($refund, ['slots' => [41 => [4]]]),
            array_replace($refund, ['slots' => [41 => [1, 2]]]),
            array_replace($refund, ['slots' => [41 => ['2']]]),
        ] as $invalid) {
            self::assertSame(['all' => '', 'lines' => [41 => 'review'], 'slots' => []], BIL_WP_Paid_Season_Orders::refund_plan($quantities, [$invalid]));
        }
        $duplicate = BIL_WP_Paid_Season_Orders::refund_plan($quantities, [$refund, $refund]);
        self::assertSame(['all' => '', 'lines' => [41 => 'review'], 'slots' => [41 => [2]]], $duplicate);
        self::assertSame('review', BIL_WP_Ticket_Account::status_for(array_replace($ticket, ['holder_index' => 1]), true, $duplicate, true, '2027-06-01'));
        self::assertSame([334, 334, 333], array_map(static fn($slot) => BIL_WP_Ticket_Sale::slot_refund_minor(1001, 3, $slot), [1, 2, 3]));
        self::assertSame(0, BIL_WP_Ticket_Sale::slot_refund_minor(0, 5, 5));
        self::assertNull(BIL_WP_Ticket_Sale::slot_refund_minor(100, 3, 4));
        self::assertNull(BIL_WP_Ticket_Sale::slot_refund_minor(-100, 3, 1));
    }

    public function test_explicit_refund_revokes_only_selected_holder(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        $line = $this->synthetic_ticket_line();
        $other = $this->synthetic_ticket_line();
        $table = BIL_WP_Entitlements::table();
        try {
            $ids = BIL_WP_Issuance::reserve($line);
            $other_ids = BIL_WP_Issuance::reserve($other);
            self::assertTrue(BIL_WP_Issuance::activate_order($line['order_id'], $ids));
            self::assertTrue(BIL_WP_Issuance::activate_order($other['order_id'], $other_ids));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Issuance::invalidate_order($line['order_id'], '', [], [$other['order_item_id'] => [1]]), 'bil_invalidation_failed');
            self::assertInstanceOf(WP_Error::class, BIL_WP_Issuance::invalidate_order($line['order_id'], '', [], [$line['order_item_id'] => [3]]), 'bil_invalidation_failed');
            self::assertSame(['review' => 0, 'revoked' => 1], BIL_WP_Issuance::invalidate_order($line['order_id'], '', [], [$line['order_item_id'] => [2]]));
            self::assertNotNull(BIL_WP_Issuance::credential_for($ids[0]));
            self::assertNull(BIL_WP_Issuance::credential_for($ids[1]));
            self::assertNotNull(BIL_WP_Issuance::credential_for($other_ids[0]));
            self::assertSame(['review' => 0, 'revoked' => 0], BIL_WP_Issuance::invalidate_order($line['order_id'], '', [], [$line['order_item_id'] => [2]]));
        } finally {
            $wpdb->delete($table, ['order_id' => $line['order_id']]);
            $wpdb->delete($table, ['order_id' => $other['order_id']]);
        }
    }

    public function test_invalidation_is_order_scoped_monotonic_and_idempotent(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        $line = $this->synthetic_ticket_line();
        $other = $this->synthetic_ticket_line();
        $table = BIL_WP_Entitlements::table();
        try {
            $ids = BIL_WP_Issuance::reserve($line);
            $other_ids = BIL_WP_Issuance::reserve($other);
            self::assertTrue(BIL_WP_Issuance::activate_order($line['order_id'], $ids));
            self::assertTrue(BIL_WP_Issuance::activate_order($other['order_id'], $other_ids));
            self::assertSame(['review' => 2, 'revoked' => 0], BIL_WP_Issuance::invalidate_order($line['order_id'], '', [$line['order_item_id'] => 'review']));
            self::assertNull(BIL_WP_Issuance::credential_for($ids[0]));
            self::assertFalse(BIL_WP_Issuance::activate_order($line['order_id'], $ids));
            self::assertSame(['review' => 0, 'revoked' => 0], BIL_WP_Issuance::invalidate_order($line['order_id'], 'review', []));
            self::assertSame(['review' => 0, 'revoked' => 2], BIL_WP_Issuance::invalidate_order($line['order_id'], 'revoked', []));
            self::assertSame(['review' => 0, 'revoked' => 0], BIL_WP_Issuance::invalidate_order($line['order_id'], 'review', []));
            self::assertSame('revoked', $wpdb->get_var($wpdb->prepare('SELECT state FROM %i WHERE id = %d', $table, $ids[0])));
            self::assertSame('active', $wpdb->get_var($wpdb->prepare('SELECT state FROM %i WHERE id = %d', $table, $other_ids[0])));
        } finally {
            $wpdb->delete($table, ['order_id' => $line['order_id']]);
            $wpdb->delete($table, ['order_id' => $other['order_id']]);
        }
    }

    public function test_holder_name_length_limit(): void {
        $name = 'Kristoffer Alexander Willumsen';
        self::assertSame(30, mb_strlen($name));
        self::assertSame([$name], BIL_WP_Ticket_Sale::normalize_holders(1, [$name]));
        self::assertNull(BIL_WP_Ticket_Sale::normalize_holders(1, [$name . 'a']));
        self::assertSame([str_repeat('Ø', 30)], BIL_WP_Ticket_Sale::normalize_holders(1, [str_repeat('Ø', 30)]));
        self::assertNull(BIL_WP_Ticket_Sale::normalize_holders(1, [str_repeat('Ø', 31)]));
    }

    public function test_issuance_rejects_invalid_input_and_rolls_back_partial_failure(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        $line = $this->synthetic_ticket_line();
        $table = BIL_WP_Entitlements::table();
        foreach ([
            array_replace($line, ['quantity' => 6]),
            array_replace($line, ['holders' => ['One']]),
            array_replace($line, ['holders' => ['One', ['Invalid']]]),
            array_replace($line, ['holders' => ['One', ' ']]),
            array_replace($line, ['match_id' => 12]),
            array_replace($line, ['valid_until' => '2027-02-29']),
        ] as $invalid) {
            self::assertInstanceOf(WP_Error::class, BIL_WP_Issuance::reserve($invalid), 'bil_invalid_snapshot');
        }
        $inserts = 0;
        $fail = static function ($query) use (&$inserts) {
            if (str_starts_with($query, 'INSERT INTO') && str_contains($query, 'bil_entitlements') && ++$inserts === 2) {
                return 'invalid synthetic DML';
            }
            return $query;
        };
        add_filter('query', $fail);
        try {
            self::assertInstanceOf(WP_Error::class, BIL_WP_Issuance::reserve($line), 'bil_issuance_failed');
        } finally {
            remove_filter('query', $fail);
        }
        try {
            self::assertSame(2, $inserts);
            self::assertSame(0, (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE order_id = %d', $table, $line['order_id'])));
            self::assertCount(2, BIL_WP_Issuance::reserve($line));
        } finally {
            $wpdb->delete($table, ['order_id' => $line['order_id']]);
        }
    }

    public function test_missing_credential_key_fails_closed_with_existing_entitlements(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        $line = $this->synthetic_ticket_line();
        $table = BIL_WP_Entitlements::table();
        $key = get_option('bil_ticket_credential_key');
        try {
            $ids = BIL_WP_Issuance::reserve($line);
            self::assertIsArray($ids);
            $token = BIL_WP_Issuance::credential_for($ids[0]);
            delete_option('bil_ticket_credential_key');
            self::assertNull(BIL_WP_Issuance::credential_for($ids[0]));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Issuance::reserve($line), 'bil_issuance_unavailable');
            update_option('bil_schema_version', 5);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Installer::install(), 'bil_migration_failed');
            self::assertSame(5, (int) get_option('bil_schema_version'));
            self::assertFalse(get_option('bil_ticket_credential_key'));
            update_option('bil_ticket_credential_key', $key, false);
            self::assertTrue(BIL_WP_Installer::install());
            self::assertSame($token, BIL_WP_Issuance::credential_for($ids[0]));
        } finally {
            update_option('bil_ticket_credential_key', $key, false);
            $wpdb->delete($table, ['order_id' => $line['order_id']]);
        }
    }

    public function test_season_purchase_selection_and_snapshot_follow_configured_windows(): void {
        self::assertTrue(BIL_WP_Installer::install());
        $first = ['year' => '2027', 'sale_start' => '2026-12-01', 'sale_end' => '2027-11-30', 'valid_until' => '2027-12-31'];
        $next = ['year' => '2028', 'sale_start' => '2027-11-15', 'sale_end' => '2028-08-31', 'valid_until' => '2028-12-31'];
        self::assertTrue(BIL_WP_Installer::save_settings(['season_sale_end' => '2027-11-30', 'next_season_sale_start' => '2027-11-15']));
        self::assertSame([2026, 2027], BIL_WP_Seasons::available_years('2026-11-30'));
        self::assertSame(['years' => [2027], 'default_year' => 2027, 'show_picker' => false, 'in_window' => true], BIL_WP_Ticket_Sale::season_selection('2027-01-01'));
        self::assertSame(['years' => [2027, 2028], 'default_year' => 2028, 'show_picker' => true, 'in_window' => true], BIL_WP_Ticket_Sale::season_selection('2027-11-15'));
        self::assertSame(['years' => [2028], 'default_year' => 2028, 'show_picker' => false, 'in_window' => true], BIL_WP_Ticket_Sale::season_selection('2027-12-01'));
        $snapshot = BIL_WP_Ticket_Sale::season_snapshot(2027, 2, ['Synthetic Same', 'Synthetic Same'], '2027-11-30');
        self::assertSame([
            'ticket_type' => 'season', 'quantity' => 2, 'holders' => ['Synthetic Same', 'Synthetic Same'],
            'match_id' => null, 'season_year' => 2027, 'valid_until' => '2027-12-31',
        ], $snapshot);
        self::assertNull(BIL_WP_Ticket_Sale::season_snapshot(2027, 2, ['Synthetic Same', 'Synthetic Same'], '2027-12-01'));
        self::assertNull(BIL_WP_Ticket_Sale::season_snapshot(2028, 2, ['Only one'], '2027-12-01'));
        self::assertNull(BIL_WP_Ticket_Sale::season_snapshot(2028, 6, array_fill(0, 6, 'Synthetic'), '2027-12-01'));
        self::assertNull(BIL_WP_Ticket_Sale::season_snapshot(2028, 1, [' '], '2027-12-01'));
        self::assertNull(BIL_WP_Ticket_Sale::season_snapshot(2028, 1, [['invalid']], '2027-12-01'));
        self::assertFalse(BIL_WP_Ticket_Sale::is_season_product_candidate(123)); // WooCommerce absent.
    }

    public function test_classic_season_form_selection_rejects_invalid_payloads(): void {
        self::assertTrue(BIL_WP_Installer::install());
        self::assertTrue(BIL_WP_Installer::save_settings(['season_sale_end' => '2027-11-30', 'next_season_sale_start' => '']));
        $date = '2027-01-01';
        $parse = static fn($year, $quantity, $names) => BIL_WP_Season_Checkout::parse_selection($year, $quantity, $names, $date);
        $valid = $parse('2027', '2', ['Synthetic Person', 'Synthetic Person', '', '', '']);
        self::assertSame(['Synthetic Person', 'Synthetic Person'], $valid['holders']);
        self::assertSame('2027-12-31', $valid['valid_until']);
        foreach ([
            ['2027', 2, ['One']], ['2027', 1, ['One', 'Extra']],
            ['2027', 6, array_fill(0, 6, 'Name')], ['2027', 0, []],
            ['2027', '1.5', ['Name']], ['2027', 1, [1 => 'Name']],
            [['2027'], 1, ['Name']], ['2027<script>', 1, ['Name']],
            ['2028', 1, ['Name']], ['2027', 1, [['Name']]],
        ] as [$year, $quantity, $names]) {
            self::assertNull($parse($year, $quantity, $names));
        }
        self::assertNull(BIL_WP_Season_Checkout::parse_selection('2027', 1, ['Name'], '2027-12-01'));
        self::assertFalse(has_filter('woocommerce_add_to_cart_validation', [BIL_WP_Season_Checkout::class, 'validate_add']));
    }

    public function test_season_product_setting_survives_other_settings_and_rejects_unknown_product(): void {
        self::assertTrue(BIL_WP_Installer::install());
        self::assertTrue(BIL_WP_Installer::save_settings(['season_product_id' => 123]));
        self::assertTrue(BIL_WP_Installer::save_settings(['club_name' => 'Changed club']));
        self::assertSame(123, BIL_WP_Ticket_Sale::season_product_id());
        self::assertFalse(BIL_WP_Ticket_Sale::is_season_product_candidate(456));
    }

    public function test_season_windows_overlap_gap_and_rollover(): void {
        self::assertTrue(BIL_WP_Installer::install());
        self::assertSame([], BIL_WP_Seasons::available_years('2027-01-01'));
        self::assertTrue(BIL_WP_Installer::save_settings(['season_sale_end' => '2027-11-30', 'next_season_sale_start' => '2027-11-15']));
        foreach (['2027-01-01' => [2027], '2027-11-15' => [2027, 2028], '2027-11-30' => [2027, 2028], '2027-12-01' => [2028], '2028-01-01' => [2028]] as $date => $expected) {
            self::assertSame($expected, BIL_WP_Seasons::available_years($date));
        }
        self::assertTrue(BIL_WP_Installer::save_settings(['next_season_sale_start' => '2027-12-05']));
        self::assertSame([], BIL_WP_Seasons::available_years('2027-12-01'));
        self::assertSame([2028], BIL_WP_Seasons::available_years('2027-12-05'));
    }

    public function test_season_settings_reject_invalid_shapes_and_dates(): void {
        foreach ([null, [], 'invalid', '2027-02-29', '2027-13-01'] as $invalid) {
            self::assertNull(BIL_WP_Seasons::normalize($invalid));
        }
        self::assertSame('', BIL_WP_Seasons::normalize(''));
    }

    public function test_ticket_settings_render_together_without_woo(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        $row = ['year' => '2027', 'sale_start' => '2026-12-01', 'sale_end' => '2027-08-31', 'valid_until' => '2027-12-31'];
        self::assertTrue(BIL_WP_Installer::save_settings(['season_sale_end' => '2027-08-31', 'next_season_sale_start' => '2027-12-01', 'match_sale_days' => 7]));
        ob_start();
        BIL_WP_Admin::settings();
        $tickets = ob_get_clean();
        self::assertStringContainsString('value="bil_save_settings"', $tickets);
        self::assertStringContainsString('name="next_season_sale_start" type="date" value="2027-12-01"', $tickets);
        self::assertStringContainsString('name="match_sale_days" type="number" min="0" max="365" step="1" required value="7"', $tickets);
        self::assertStringContainsString('name="club_name"', $tickets);
        self::assertStringNotContainsString('name="seasons[', $tickets);
    }

    public function test_season_settings_admin_save_is_atomic_on_invalid_input(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        $_REQUEST['_wpnonce'] = wp_create_nonce('bil_save_settings');
        $row = ['year' => '2027', 'sale_start' => '2026-12-01', 'sale_end' => '2027-08-31', 'valid_until' => '2027-12-31'];
        $_POST = ['match_sale_days' => '7', 'season_sale_end' => '2027-08-31', 'next_season_sale_start' => '2027-12-01', 'season_product_id' => '0', 'club_name' => 'Bjørnevatn IL'];
        $redirect = static function ($location) { throw new RuntimeException($location, 302); };
        add_filter('wp_redirect', $redirect);
        try {
            try {
                BIL_WP_Admin::save();
                self::fail('Expected redirect');
            } catch (RuntimeException $error) {
                self::assertSame(302, $error->getCode());
                self::assertSame(admin_url('admin.php?page=bil'), $error->getMessage());
            }
            self::assertSame('2027-08-31', get_option('bil_settings')['season_sale_end']);
            $expected = ['club_name' => 'Bjørnevatn IL', 'match_sale_days' => 7, 'season_sale_end' => '2027-08-31', 'next_season_sale_start' => '2027-12-01', 'season_product_id' => 0];
            self::assertSame($expected, get_option('bil_settings'));
            foreach ([
                ['match_sale_days' => '8', 'season_sale_end' => 'not a date', 'next_season_sale_start' => ''],
                ['match_sale_days' => '366', 'season_sale_end' => '', 'next_season_sale_start' => ''],
                ['match_sale_days' => '8'],
                ['match_sale_days' => '8', 'season_sale_end' => '', 'next_season_sale_start' => '', 'season_product_id' => '-1'],
            ] as $invalid) {
                $_POST = $invalid + ['club_name' => 'Bjørnevatn IL'];
                try {
                    BIL_WP_Admin::save();
                    self::fail('Invalid settings accepted');
                } catch (RuntimeException $error) {
                    self::assertSame(400, $error->getCode());
                }
                self::assertSame($expected, get_option('bil_settings'));
            }
            // An unrelated nonce must not authorize settings changes.
            $_REQUEST['_wpnonce'] = wp_create_nonce('bil_install');
            $_POST = ['match_sale_days' => '8', 'season_sale_end' => '', 'next_season_sale_start' => ''];
            try {
                BIL_WP_Admin::save();
                self::fail('Wrong nonce accepted');
            } catch (RuntimeException $error) {
                self::assertSame(403, $error->getCode());
            }
            self::assertSame($expected, get_option('bil_settings'));
        } finally {
            remove_filter('wp_redirect', $redirect);
        }
    }


    public function test_ticket_match_copy_is_unique_linked_and_tracks_live_kickoff(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        BIL_WP_Football::register();
        BIL_WP_Match_Sales::register();
        $kickoff = time() + 10 * DAY_IN_SECONDS;
        $match = wp_insert_post([
            'post_type' => 'bil_match',
            'post_title' => 'Synthetic match',
            'post_status' => 'publish',
            'meta_input' => [
                'bil_match_home' => 'Home',
                'bil_match_away' => 'Away',
                'bil_match_start' => $kickoff,
                'bil_match_venue' => 'Stadium',
                'bil_match_competition' => 'League',
            ],
        ], true);
        self::assertIsInt($match);
        $sale = 0;
        try {
            update_post_meta($match, 'bil_match_start', time() - 1);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Match_Sales::create($match), 'bil_match_sale_invalid');
            update_post_meta($match, 'bil_match_start', $kickoff);
            $sale = BIL_WP_Match_Sales::create($match);
            self::assertIsInt($sale);
            self::assertGreaterThan(0, $sale);
            self::assertSame($sale, BIL_WP_Match_Sales::create($match));
            self::assertSame('bil_ticket_match', get_post_type($sale));
            self::assertSame($match, (int) get_post_field('post_parent', $sale));
            self::assertSame('Home – Away', get_the_title($sale));
            self::assertSame('Stadium', get_post_meta($sale, 'bil_match_venue', true));
            self::assertFalse(get_post_type_object('bil_ticket_match')->show_in_rest);
            self::assertFalse(get_post_type_object('bil_ticket_match')->publicly_queryable);
            self::assertFalse(current_user_can(get_post_type_object('bil_ticket_match')->cap->create_posts));
            self::assertSame(5, BIL_WP_Match_Sales::days_for($sale));
            self::assertSame($kickoff, BIL_WP_Match_Sales::window($sale)['end']);
            self::assertTrue(BIL_WP_Installer::save_settings(['match_sale_days' => 7]));
            self::assertSame(7, BIL_WP_Match_Sales::days_for($sale));
            self::assertSame('Bjørnevatn IL', get_option('bil_settings')['club_name']);
            $_POST = ['bil_match_sale_nonce' => wp_create_nonce('bil_match_sale_override_' . $sale), 'bil_sale_days' => '0'];
            BIL_WP_Match_Sales::save_override($sale);
            self::assertSame(0, BIL_WP_Match_Sales::days_for($sale));
            update_post_meta($match, 'bil_match_start', $kickoff + DAY_IN_SECONDS);
            self::assertSame($kickoff + DAY_IN_SECONDS, BIL_WP_Match_Sales::window($sale)['end']);
            self::assertSame($kickoff, (int) get_post_meta($sale, 'bil_match_start', true));
            $_POST['bil_sale_days'] = '';
            BIL_WP_Match_Sales::save_override($sale);
            self::assertSame(7, BIL_WP_Match_Sales::days_for($sale));
            wp_update_post(['ID' => $sale, 'post_parent' => 0]);
            self::assertSame($match, (int) get_post_field('post_parent', $sale));
            wp_set_current_user(0);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Match_Sales::create($match), 'bil_match_sale_denied');
            $_POST['bil_sale_days'] = '1';
            BIL_WP_Match_Sales::save_override($sale);
            self::assertSame(7, BIL_WP_Match_Sales::days_for($sale));
            wp_set_current_user($this->admin);
            $_POST = [];
            wp_update_post(['ID' => $match, 'post_status' => 'draft']);
            self::assertNull(BIL_WP_Match_Sales::window($sale));
        } finally {
            $_POST = [];
            if (is_int($sale) && $sale > 0) {
                wp_delete_post($sale, true);
            }
            wp_delete_post($match, true);
        }
    }


    public function test_purchased_season_refund_uses_only_ticket_matches_and_live_schedule(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        BIL_WP_Football::register();
        BIL_WP_Match_Sales::register();
        $year = (int) wp_date('Y') + 1;
        $paid = (new DateTimeImmutable("$year-06-09 12:00", wp_timezone()))->getTimestamp();
        $kickoff = (new DateTimeImmutable("$year-06-12 16:00", wp_timezone()))->getTimestamp();
        $until = "$year-12-31";
        $ids = [];
        try {
            foreach ([$paid + HOUR_IN_SECONDS, $kickoff] as $start) {
                $id = wp_insert_post(['post_type' => 'bil_match', 'post_status' => 'publish', 'post_title' => 'Refund fixture',
                    'meta_input' => ['bil_match_home' => 'Home', 'bil_match_away' => 'Away', 'bil_match_start' => $start]], true);
                self::assertIsInt($id);
                $ids[] = $id;
            }
            self::assertSame($paid + 10 * DAY_IN_SECONDS, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, $until));
            $sale = BIL_WP_Match_Sales::create($ids[1]);
            self::assertIsInt($sale);
            $ids[] = $sale;
            self::assertSame($kickoff, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, $until));
            self::assertSame($paid + 10 * DAY_IN_SECONDS, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year + 1, ($year + 1) . '-12-31'));
            self::assertSame($kickoff + 1 + 10 * DAY_IN_SECONDS, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($kickoff + 1, $year, $until));
            update_post_meta($ids[1], 'bil_match_start', $kickoff + DAY_IN_SECONDS);
            self::assertSame($kickoff + DAY_IN_SECONDS, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, $until));
            self::assertSame($paid + 10 * DAY_IN_SECONDS, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, "$year-06-10"));
            wp_update_post(['ID' => $sale, 'post_status' => 'draft']);
            self::assertSame($paid + 10 * DAY_IN_SECONDS, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, $until));
            wp_update_post(['ID' => $sale, 'post_status' => 'publish']);
            wp_update_post(['ID' => $ids[1], 'post_status' => 'draft']);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, $until), 'bil_refund_calendar_unavailable');
            self::assertInstanceOf(WP_Error::class, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, "$year-02-30"), 'bil_refund_calendar_unavailable');
        } finally {
            foreach (array_reverse($ids) as $id) {
                wp_delete_post($id, true);
            }
        }
    }

    public function test_elapsed_ticket_kickoff_survives_reschedule_and_sale_withdrawal(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        BIL_WP_Football::register();
        BIL_WP_Match_Sales::register();
        $elapsed = time() - HOUR_IN_SECONDS;
        $paid = $elapsed - HOUR_IN_SECONDS;
        $year = (int) wp_date('Y', $elapsed);
        $until = "$year-12-31";
        $future = time() + 2 * DAY_IN_SECONDS;
        $match = wp_insert_post(['post_type' => 'bil_match', 'post_status' => 'publish', 'post_title' => 'Elapsed fixture',
            'meta_input' => ['bil_match_home' => 'Home', 'bil_match_away' => 'Away', 'bil_match_start' => $future]], true);
        self::assertIsInt($match);
        $sale = 0;
        try {
            $sale = BIL_WP_Match_Sales::create($match);
            self::assertIsInt($sale);
            // Simulate a match whose recorded kickoff has now passed, without sleeping.
            update_post_meta($match, 'bil_match_start', $elapsed);
            self::assertSame($elapsed, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, $until));
            update_post_meta($match, 'bil_match_start', $future);
            self::assertSame($elapsed, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, $until));
            wp_update_post(['ID' => $sale, 'post_status' => 'draft']);
            self::assertSame($elapsed, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($paid, $year, $until));
            self::assertSame($elapsed + 1 + 10 * DAY_IN_SECONDS, BIL_WP_Ticket_Sale::purchased_season_refund_deadline($elapsed + 1, $year, $until));
            wp_set_current_user(0);
            self::assertInstanceOf(WP_Error::class, BIL_WP_Ticket_Account::refund_deadline(1), 'bil_ticket_refund_denied');
        } finally {
            if (is_int($sale) && $sale > 0) {
                wp_delete_post($sale, true);
            }
            wp_delete_post($match, true);
        }
    }



    public function test_admission_eligibility_uses_canonical_match_and_kickoff_date(): void {
        $old = get_option('timezone_string');
        update_option('timezone_string', 'Europe/Oslo');
        try {
            $kickoff = (new DateTimeImmutable('2027-12-31 23:30', wp_timezone()))->getTimestamp();
            $next = (new DateTimeImmutable('2028-01-01 00:30', wp_timezone()))->getTimestamp();
            $card = ['ticket_type' => 'season', 'season_year' => '2027', 'valid_until' => '2027-12-31', 'match_id' => null, 'state' => 'active'];
            self::assertTrue(BIL_WP_Admission::eligible($card, 22, $kickoff));
            self::assertTrue(BIL_WP_Admission::eligible($card, 23, $kickoff));
            self::assertFalse(BIL_WP_Admission::eligible($card, 22, $next));
            self::assertFalse(BIL_WP_Admission::eligible(array_replace($card, ['valid_until' => '2027-12-30']), 22, $kickoff));
            foreach (['pending', 'review', 'revoked'] as $state) {
                self::assertFalse(BIL_WP_Admission::eligible(array_replace($card, ['state' => $state]), 22, $kickoff));
            }
            $match = ['ticket_type' => 'match', 'match_id' => '22', 'season_year' => null, 'valid_until' => null, 'state' => 'active'];
            self::assertTrue(BIL_WP_Admission::eligible($match, 22, $kickoff));
            self::assertFalse(BIL_WP_Admission::eligible($match, 23, $kickoff));
            $line = array_replace($this->synthetic_ticket_line(), ['ticket_type' => 'match', 'match_id' => 22, 'season_year' => null, 'valid_until' => null]);
            $ticket = array_replace($match, ['order_id' => $line['order_id'], 'order_item_id' => $line['order_item_id'], 'holder_index' => 2, 'holder_name' => $line['holders'][1]]);
            unset($line['order_id'], $line['order_item_id']);
            self::assertTrue(BIL_WP_Ticket_Account::snapshot_matches($ticket, $line));
            self::assertFalse(BIL_WP_Ticket_Account::snapshot_matches(array_replace($ticket, ['match_id' => '23']), $line));
            self::assertSame('active', BIL_WP_Ticket_Account::status_for($ticket, true, ['all' => '', 'lines' => [], 'slots' => []], true, '2027-12-31'));
            self::assertSame('revoked', BIL_WP_Ticket_Account::status_for($ticket, true, ['all' => '', 'lines' => [], 'slots' => [$ticket['order_item_id'] => [2]]], true, '2027-12-31'));
        } finally {
            update_option('timezone_string', $old);
        }
    }

    public function test_admission_schema_enforces_one_acceptance_across_connections_and_keeps_attempts(): void {
        global $wpdb;
        self::assertTrue(BIL_WP_Installer::install());
        self::assertTrue(BIL_WP_Admission::schema_valid());
        $line = $this->synthetic_ticket_line();
        $ids = BIL_WP_Issuance::reserve($line);
        self::assertCount(2, $ids);
        $id = $ids[0];
        self::assertTrue(BIL_WP_Issuance::activate_order($line['order_id'], $ids));
        $table = BIL_WP_Admission::table();
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $other->suppress_errors(true);
        $record = ['entitlement_id' => $id, 'match_id' => wp_rand(1000000, 999999999),
            'device_hash' => hash('sha256', 'synthetic device 1'), 'outcome' => 'accepted', 'accepted' => 1, 'scanned_at' => gmdate('Y-m-d H:i:s')];
        try {
            self::assertFalse(BIL_WP_Admission::has_used($id));
            self::assertSame(1, $wpdb->insert($table, $record));
            self::assertTrue(BIL_WP_Admission::has_used($id));
            self::assertFalse(BIL_WP_Issuance::hold_refund_slot($id, $line['order_id'], $line['order_item_id'], 1));
            self::assertFalse(BIL_WP_Admission::has_used($ids[1]));
            // Separate SQL connection cannot accept the same entitlement for the same match.
            self::assertFalse($other->insert($table, array_replace($record, ['device_hash' => hash('sha256', 'synthetic device 2')])));
            self::assertSame(1, $other->insert($table, array_replace($record, ['match_id' => $record['match_id'] + 1])));
            $duplicate = array_replace($record, ['outcome' => 'duplicate', 'accepted' => null]);
            self::assertSame(1, $wpdb->insert($table, $duplicate));
            self::assertSame(1, $other->insert($table, $duplicate));
            self::assertSame('2', (string) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE entitlement_id = %d AND accepted = 1', $table, $id)));
            self::assertSame('4', (string) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE entitlement_id = %d', $table, $id)));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Admission::scan('not-a-session', 'not-a-code'), 'bil_admission_denied');
        } finally {
            $other->close();
            $wpdb->delete($table, ['entitlement_id' => $id]);
            $wpdb->delete(BIL_WP_Entitlements::table(), ['order_id' => $line['order_id']]);
        }
    }

    public function test_scanner_page_stays_dormant_and_checks_exact_route_and_origin(): void {
        self::assertFalse(BIL_WP_Scanner_Page::enabled());
        self::assertFalse(has_action('template_redirect', [BIL_WP_Scanner_Page::class, 'dispatch']));
        $site = static fn($url, $path) => 'https://example.test/sub' . $path;
        add_filter('home_url', $site, 10, 2);
        try {
            self::assertTrue(BIL_WP_Scanner_Page::route_matches('/sub/skann/'));
            self::assertTrue(BIL_WP_Scanner_Page::route_matches('/sub/skann'));
            self::assertFalse(BIL_WP_Scanner_Page::route_matches('/sub/skanner/'));
            self::assertFalse(BIL_WP_Scanner_Page::route_matches('https://evil.test/sub/skann/'));
            self::assertFalse(BIL_WP_Scanner_Page::route_matches('//evil.test/sub/skann/'));
            self::assertTrue(BIL_WP_Scanner_Page::origin_allowed('https://example.test'));
            foreach (['https://example.test.evil.test', 'http://example.test', 'https://example.test:8443', 'null', ''] as $origin) {
                self::assertFalse(BIL_WP_Scanner_Page::origin_allowed($origin));
            }
        } finally {
            remove_filter('home_url', $site, 10);
        }
    }

    public function test_scanner_session_is_match_scoped_revocable_and_rate_limited(): void {
        self::assertTrue(BIL_WP_Installer::install());
        wp_set_current_user(0);
        wp_set_current_user($this->admin);
        BIL_WP_Football::register();
        BIL_WP_Match_Sales::register();
        delete_option('bil_scan_attempts');
        $kickoff = time() + HOUR_IN_SECONDS;
        $match = wp_insert_post(['post_type' => 'bil_match', 'post_status' => 'publish', 'post_title' => 'Scanner fixture',
            'meta_input' => ['bil_match_home' => 'Home', 'bil_match_away' => 'Away', 'bil_match_start' => $kickoff]], true);
        self::assertIsInt($match);
        $sale = 0;
        $tokens = [];
        try {
            $sale = BIL_WP_Match_Sales::create($match);
            self::assertIsInt($sale);
            $code = BIL_WP_Scanner_Access::admin_code($sale);
            self::assertMatchesRegularExpression('/^[2-9A-HJ-NP-Z]{6}$/D', $code);
            self::assertSame(['start' => $kickoff - 2 * HOUR_IN_SECONDS, 'end' => $kickoff + 3 * HOUR_IN_SECONDS], BIL_WP_Scanner_Access::scan_window($kickoff));
            self::assertSame($code, BIL_WP_Scanner_Access::normalize_code(' ' . strtolower($code) . ' '));
            self::assertNull(BIL_WP_Scanner_Access::normalize_code('O0I1A2'));
            wp_set_current_user(0);
            self::assertNull(BIL_WP_Scanner_Access::admin_code($sale));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Scanner_Access::admin_change($sale, 'close'), 'bil_scanner_denied');
            self::assertNull(BIL_WP_Scanner_Access::session('invalid'));
            foreach (['192.0.2.1', '192.0.2.2'] as $address) {
                $token = BIL_WP_Scanner_Access::start_session($code, $address);
                self::assertIsString($token);
                $tokens[] = $token;
                self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $token);
                $session = BIL_WP_Scanner_Access::session($token);
                self::assertSame($sale, $session['sale_id']);
                self::assertSame($match, $session['match_id']);
                self::assertSame($kickoff + 3 * HOUR_IN_SECONDS, $session['expires_at']);
                self::assertNotSame($token, $session['device']);
            }
            self::assertNotSame(BIL_WP_Scanner_Access::session($tokens[0])['device'], BIL_WP_Scanner_Access::session($tokens[1])['device']);
            self::assertTrue(BIL_WP_Scanner_Access::end_session($tokens[1]));
            self::assertNull(BIL_WP_Scanner_Access::session($tokens[1]));
            self::assertNotNull(BIL_WP_Scanner_Access::session($tokens[0]));
            // A midnight/five-minute boundary must not make the rate-limit regression flaky:
            // seed the current bucket at its ceiling, retry once if the wall clock rolls over.
            $blocked = false;
            for ($attempt = 0; $attempt < 2; ++$attempt) {
                $bucket = intdiv(time(), 300);
                update_option('bil_scan_attempts', ['bucket' => $bucket, 'total' => 120, 'addresses' => []], false);
                $result = BIL_WP_Scanner_Access::start_session($code, '192.0.2.3');
                if (intdiv(time(), 300) === $bucket) {
                    self::assertInstanceOf(WP_Error::class, $result, 'bil_scanner_denied');
                    $blocked = true;
                    break;
                }
                if (is_string($result)) {
                    $tokens[] = $result;
                }
            }
            self::assertTrue($blocked);
            delete_option('bil_scan_attempts');
            wp_set_current_user($this->admin);
            self::assertTrue(BIL_WP_Scanner_Access::admin_change($sale, 'rotate'));
            $new_code = BIL_WP_Scanner_Access::admin_code($sale);
            self::assertNotSame($code, $new_code);
            self::assertNull(BIL_WP_Scanner_Access::session($tokens[0]));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Scanner_Access::start_session($code, '192.0.2.1'), 'bil_scanner_denied');
            $token = BIL_WP_Scanner_Access::start_session($new_code, '192.0.2.1');
            self::assertIsString($token);
            $tokens[] = $token;
            update_post_meta($match, 'bil_match_start', $kickoff + DAY_IN_SECONDS);
            self::assertNull(BIL_WP_Scanner_Access::session($token));
            self::assertInstanceOf(WP_Error::class, BIL_WP_Scanner_Access::start_session($new_code, '192.0.2.1'), 'bil_scanner_denied');
            self::assertTrue(BIL_WP_Scanner_Access::admin_change($sale, 'close'));
            self::assertNull(BIL_WP_Scanner_Access::admin_code($sale));
        } finally {
            foreach ($tokens as $token) {
                delete_transient('bil_scan_' . hash('sha256', $token));
            }
            delete_option('bil_scan_attempts');
            if (is_int($sale) && $sale > 0) {
                wp_delete_post($sale, true);
            }
            wp_delete_post($match, true);
        }
    }

    public function test_match_sale_calendar_days_and_invalid_values(): void {
        $original = get_option('timezone_string');
        update_option('timezone_string', 'Europe/Oslo');
        try {
            $kickoff = (new DateTimeImmutable('2027-03-30 16:00', wp_timezone()))->getTimestamp();
            $start = (new DateTimeImmutable('2027-03-25 00:00', wp_timezone()))->getTimestamp();
            self::assertSame($start, BIL_WP_Match_Sales::starts_at($kickoff, 5));
            self::assertSame((new DateTimeImmutable('2027-03-30 00:00', wp_timezone()))->getTimestamp(), BIL_WP_Match_Sales::starts_at($kickoff, 0));
            foreach ([-1, 366, '1.5', '5days', '', [], true] as $invalid) {
                self::assertNull(BIL_WP_Match_Sales::normalize_days($invalid));
            }
        } finally {
            update_option('timezone_string', $original);
        }
    }

    public function test_team_fotball_links(): void {
        BIL_WP_Football::register();
        $team = wp_insert_post(['post_type' => 'bil_team', 'post_status' => 'publish', 'post_title' => 'URL fixture']);
        $url = 'https://www.fotball.no/fotballdata/lag/?fiksId=123';
        try {
            $rows = [['name' => 'Lag 1', 'url' => $url], ['name' => 'Lag 2', 'url' => $url . '4']];
            update_post_meta($team, 'bil_team_fotball_links', $rows);
            self::assertSame($rows, get_post_meta($team, 'bil_team_fotball_links', true));
            self::assertSame('object', get_registered_meta_keys('post', 'bil_team')['bil_team_fotball_links']['show_in_rest']['schema']['items']['type']);
            self::assertSame('', BIL_WP_Football::fotball_url('https://fotball.no.evil.example/'));
            self::assertSame('', BIL_WP_Football::fotball_url('http://www.fotball.no/'));
            self::assertSame('', BIL_WP_Football::fotball_url(''));
            self::assertSame($url, BIL_WP_Football::fotball_url($url));
        } finally {
            wp_delete_post($team, true);
        }
    }

    public function test_team_relationships_from_user_profile_and_cleanup(): void {
        self::assertTrue(BIL_WP_Installer::install());
        BIL_WP_Football::register();
        $user = wp_insert_user(['user_login' => 'relationship_' . wp_generate_password(8, false), 'user_pass' => 'test', 'role' => 'subscriber']);
        $other = wp_insert_user(['user_login' => 'relationship_other_' . wp_generate_password(8, false), 'user_pass' => 'test', 'role' => 'subscriber']);
        $team = wp_insert_post(['post_type' => 'bil_team', 'post_title' => 'Relationship fixture', 'post_status' => 'draft']);
        require_once ABSPATH . 'wp-admin/includes/user.php';
        try {
            update_post_meta($team, 'bil_team_coaches', [$other]);
            $_POST = ['bil_profile_nonce' => wp_create_nonce('bil_profile_save'), 'bil_profile_coaches_present' => '1', 'bil_profile_coaches' => [$team], 'bil_profile_managers_present' => '1', 'bil_profile_managers' => [$team]];
            BIL_WP_Football::save_profile($user);
            self::assertSame([$other, $user], get_post_meta($team, 'bil_team_coaches', true));
            self::assertSame([$user], get_post_meta($team, 'bil_team_managers', true));
            unset($_POST['bil_profile_coaches']);
            BIL_WP_Football::save_profile($user);
            self::assertSame([$other], get_post_meta($team, 'bil_team_coaches', true));
            wp_set_current_user($user);
            $_POST['bil_profile_nonce'] = wp_create_nonce('bil_profile_save');
            $_POST['bil_profile_coaches'] = [$team];
            BIL_WP_Football::save_profile($user);
            self::assertSame([$other], get_post_meta($team, 'bil_team_coaches', true));
            wp_set_current_user($this->admin);
            wp_delete_user($user);
            self::assertSame([], get_post_meta($team, 'bil_team_managers', true));
            self::assertSame([$other], get_post_meta($team, 'bil_team_coaches', true));
        } finally {
            wp_set_current_user($this->admin);
            wp_delete_post($team, true);
            if (get_userdata($user)) { wp_delete_user($user); }
            wp_delete_user($other);
        }
    }

    private static function assertWPError($value, string $code): void {
        self::assertInstanceOf(WP_Error::class, $value);
        self::assertSame($code, $value->get_error_code());
    }
}
