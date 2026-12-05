<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_match_sales_hooks(): void {
    add_action('init', 'bil_wp_register_match_sale_cpt');
    add_action('add_meta_boxes', 'bil_wp_register_match_sale_metabox');
    add_action('add_meta_boxes_fotballkamp', 'bil_wp_register_kamp_sales_metabox');
    add_action('save_post_' . BIL_CPT_MATCH_SALE, 'bil_wp_save_match_sale_meta');
    add_action('save_post_fotballkamp', 'bil_wp_ensure_match_key_on_save', 10, 2);
    add_action('admin_post_bil_wp_activate_match_sales', 'bil_wp_handle_activate_match_sales');
    add_action('admin_post_bil_wp_deactivate_match_sales', 'bil_wp_handle_deactivate_match_sales');
    add_action('admin_post_bil_wp_activate_match_sale', 'bil_wp_handle_activate_match_sales');
    add_action('load-edit.php', 'bil_wp_backfill_kamp_match_keys_on_list');
    add_filter('manage_fotballkamp_posts_columns', 'bil_wp_add_kamp_sales_column');
    add_action('manage_fotballkamp_posts_custom_column', 'bil_wp_render_kamp_sales_column', 10, 2);
}

function bil_wp_register_match_sale_cpt(): void {
    $labels = [
        'name' => 'Billettsalg per kamp',
        'singular_name' => 'Billettsalg kamp',
        'add_new' => 'Legg til ny',
        'add_new_item' => 'Legg til nytt billettsalg',
        'edit_item' => 'Rediger billettsalg',
        'new_item' => 'Nytt billettsalg',
        'view_item' => 'Vis billettsalg',
        'search_items' => 'Søk billettsalg',
        'not_found' => 'Ingen billettsalg funnet',
        'not_found_in_trash' => 'Ingen billettsalg funnet i papirkurven',
        'all_items' => 'Alle billettsalg',
        'menu_name' => 'Billettsalg kamp',
        'name_admin_bar' => 'Billettsalg kamp',
    ];

    register_post_type(BIL_CPT_MATCH_SALE, [
        'labels' => $labels,
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => 'bjornevatn-il',
        'supports' => ['title'],
        'has_archive' => false,
        'rewrite' => false,
    ]);
}

function bil_wp_register_match_sale_metabox(): void {
    add_meta_box(
        'bil_wp_match_sale_details',
        'Kampdetaljer',
        'bil_wp_render_match_sale_metabox',
        BIL_CPT_MATCH_SALE,
        'normal',
        'default'
    );
}

function bil_wp_render_match_sale_metabox(WP_Post $post): void {
    wp_nonce_field('bil_wp_match_sale_save', 'bil_wp_match_sale_nonce');

    $time = bil_wp_match_sale_get_meta($post->ID, BIL_META_MS_TIME);
    $place = bil_wp_match_sale_get_meta($post->ID, BIL_META_MS_PLACE);
    $home = bil_wp_match_sale_get_meta($post->ID, BIL_META_MS_HOME);
    $away = bil_wp_match_sale_get_meta($post->ID, BIL_META_MS_AWAY);
    $source_match_id = bil_wp_match_sale_get_meta($post->ID, BIL_META_MS_SRC_MATCH_ID);
    $active = bil_wp_get_sales_active_value($post->ID);

    echo '<table class="form-table" role="presentation">';
    echo '<tbody>';

    bil_wp_match_sale_render_text_row('billettsalg_tidspunkt', 'Tidspunkt', $time);
    bil_wp_match_sale_render_text_row('billettsalg_sted', 'Sted', $place);
    bil_wp_match_sale_render_text_row('billettsalg_hjemmelag', 'Hjemmelag', $home);
    bil_wp_match_sale_render_text_row('billettsalg_motstander', 'Motstander', $away);

    echo '<tr>';
    echo '<th scope="row">Tilgjengelig for billettsalg</th>';
    echo '<td>';
    printf(
        '<label><input type="checkbox" name="billettsalg_active" value="1" %s> Aktiv</label>',
        checked('1', $active, false)
    );
    echo '</td>';
    echo '</tr>';

    if ($source_match_id !== '') {
        echo '<tr>';
        echo '<th scope="row"><label for="fotballkamp_id">Fotballkamp ID</label></th>';
        printf(
            '<td><input name="fotballkamp_id" id="fotballkamp_id" type="text" class="regular-text" value="%s" readonly></td>',
            esc_attr($source_match_id)
        );
        echo '</tr>';
    }

    echo '</tbody>';
    echo '</table>';
}

function bil_wp_match_sale_render_text_row(string $name, string $label, string $value): void {
    printf(
        '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input name="%1$s" id="%1$s" type="text" class="regular-text" value="%3$s"></td></tr>',
        esc_attr($name),
        esc_html($label),
        esc_attr($value)
    );
}

function bil_wp_match_sale_get_meta(int $post_id, string $key): string {
    $value = get_post_meta($post_id, $key, true);
    if (is_array($value)) {
        return '';
    }

    return (string) $value;
}

function bil_wp_save_match_sale_meta(int $post_id): void {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (!isset($_POST['bil_wp_match_sale_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bil_wp_match_sale_nonce'])), 'bil_wp_match_sale_save')) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $editable_fields = [
        BIL_META_MS_TIME => 'billettsalg_tidspunkt',
        BIL_META_MS_PLACE => 'billettsalg_sted',
        BIL_META_MS_HOME => 'billettsalg_hjemmelag',
        BIL_META_MS_AWAY => 'billettsalg_motstander',
    ];

    foreach ($editable_fields as $meta_key => $post_key) {
        if (!array_key_exists($post_key, $_POST)) {
            continue;
        }

        $value = sanitize_text_field(wp_unslash($_POST[$post_key]));
        if ($value === '') {
            delete_post_meta($post_id, $meta_key);
            continue;
        }

        update_post_meta($post_id, $meta_key, $value);
    }

    $active = array_key_exists('billettsalg_active', $_POST) || array_key_exists('billettsalg_aktiv', $_POST) ? '1' : '0';
    bil_wp_set_sales_active($post_id, $active === '1');
}

function bil_wp_register_kamp_sales_metabox(): void {
    add_meta_box(
        'bil_wp_kamp_sales_status',
        'Billettsalg',
        'bil_wp_render_kamp_sales_metabox',
        'fotballkamp',
        'side',
        'high'
    );
}

function bil_wp_render_kamp_sales_metabox(WP_Post $post): void {
    if (!current_user_can('manage_options')) {
        echo '<p>Du har ikke tilgang til å endre billettsalg.</p>';
        return;
    }

    $match_key = bil_wp_ensure_match_key_for_kamp($post->ID);
    $sales_post = $match_key ? bil_wp_get_sales_by_match_key($match_key) : null;
    $active = $sales_post ? bil_wp_is_sales_active($sales_post->ID) : false;
    $status_label = $active ? 'Aktiv' : 'Ikke aktiv';
    $status_color = $active ? '#2e7d32' : '#6c757d';

    printf(
        '<p><span style="display:inline-block;padding:2px 8px;border-radius:12px;background:%s;color:#fff;font-weight:600;">%s</span></p>',
        esc_attr($status_color),
        esc_html($status_label)
    );

    if ($active && $sales_post) {
        $deactivate_url = bil_wp_build_kamp_sales_action_url('bil_wp_deactivate_match_sales', $post->ID);
        $edit_link = get_edit_post_link($sales_post->ID, '');
        printf(
            '<p><a class="button button-secondary" href="%s">Deaktiver billettsalg</a></p>',
            esc_url($deactivate_url)
        );
        if ($edit_link) {
            printf(
                '<p><a href="%s">Åpne billettsalg</a></p>',
                esc_url($edit_link)
            );
        }
        return;
    }

    $activate_url = bil_wp_build_kamp_sales_action_url('bil_wp_activate_match_sales', $post->ID);
    printf(
        '<p><a class="button button-primary" href="%s">Aktiver billettsalg</a></p>',
        esc_url($activate_url)
    );
}

function bil_wp_build_kamp_sales_action_url(string $action, int $kamp_id): string {
    $url = add_query_arg(
        [
            'action' => $action,
            'kamp_id' => $kamp_id,
        ],
        admin_url('admin-post.php')
    );

    return wp_nonce_url($url, $action);
}

function bil_wp_add_kamp_sales_column(array $columns): array {
    $columns['bil_wp_sales_status'] = 'Billettsalg';
    return $columns;
}

function bil_wp_render_kamp_sales_column(string $column, int $post_id): void {
    if ($column !== 'bil_wp_sales_status') {
        return;
    }

    $match_key = bil_wp_ensure_match_key_for_kamp($post_id);
    $sales_post = $match_key ? bil_wp_get_sales_by_match_key($match_key) : null;
    $active = $sales_post ? bil_wp_is_sales_active($sales_post->ID) : false;

    echo $active ? '<strong style="color:#2e7d32;">Aktiv</strong>' : '<span style="color:#6c757d;">Ikke aktiv</span>';

    if (!$active) {
        $activate_url = bil_wp_build_kamp_sales_action_url('bil_wp_activate_match_sales', $post_id);
        printf(
            '<br><a href="%s">Aktiver</a>',
            esc_url($activate_url)
        );
    }
}

function bil_wp_handle_activate_match_sales(): void {
    bil_wp_handle_match_sales_request(true);
}

function bil_wp_handle_deactivate_match_sales(): void {
    bil_wp_handle_match_sales_request(false);
}

function bil_wp_handle_match_sales_request(bool $activate): void {
    if (!post_type_exists('fotballkamp')) {
        wp_safe_redirect(admin_url());
        exit;
    }

    $kamp_id = isset($_GET['kamp_id']) ? absint($_GET['kamp_id']) : 0;
    $action = $activate ? 'bil_wp_activate_match_sales' : 'bil_wp_deactivate_match_sales';
    $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

    if (!$kamp_id || !wp_verify_nonce($nonce, $action)) {
        wp_die('Ugyldig forespørsel.');
    }

    if (!current_user_can('manage_options')) {
        wp_die('Du har ikke tilgang til å endre billettsalg.');
    }

    if (get_post_type($kamp_id) !== 'fotballkamp') {
        wp_safe_redirect(admin_url());
        exit;
    }

    if ($activate) {
        $result = bil_wp_create_or_update_sales_from_kamp($kamp_id, true);
        $status = is_wp_error($result) ? 'error' : 'activated';
    } else {
        $match_key = bil_wp_ensure_match_key_for_kamp($kamp_id);
        $sales_post = $match_key ? bil_wp_get_sales_by_match_key($match_key) : null;
        if ($sales_post) {
            bil_wp_set_sales_active($sales_post->ID, false);
            $status = 'deactivated';
        } else {
            $status = 'error';
        }
    }

    $redirect_url = add_query_arg(
        ['bil_sales' => $status],
        get_edit_post_link($kamp_id, '')
    );
    wp_safe_redirect($redirect_url ? $redirect_url : admin_url());
    exit;
}

function bil_wp_get_match_key_from_kamp(int $kamp_id) {
    $home = get_post_meta($kamp_id, 'kamp_hjemmelag', true);
    $away = get_post_meta($kamp_id, 'kamp_bortelag', true);
    $time = get_post_meta($kamp_id, 'kamp_tidspunkt', true);

    if ($home === '' || $away === '' || $time === '' || is_array($home) || is_array($away) || is_array($time)) {
        return false;
    }

    $timestamp = strtotime((string) $time);
    if (!$timestamp) {
        return false;
    }

    $normalized = strtolower((string) $home) . '|' . strtolower((string) $away) . '|' . date('Y-m-d H:i', $timestamp);

    return md5($normalized);
}

function bil_wp_ensure_match_key_on_save(int $post_id, WP_Post $post): void {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if ($post->post_type !== 'fotballkamp') {
        return;
    }

    if (wp_is_post_revision($post_id)) {
        return;
    }

    bil_wp_ensure_match_key_for_kamp($post_id);
}

function bil_wp_ensure_match_key_for_kamp(int $kamp_id): string {
    $existing = get_post_meta($kamp_id, BIL_META_MS_MATCH_KEY, true);
    if ($existing !== '' && !is_array($existing)) {
        return (string) $existing;
    }

    $match_key = bil_wp_get_match_key_from_kamp($kamp_id);
    if ($match_key) {
        update_post_meta($kamp_id, BIL_META_MS_MATCH_KEY, $match_key);
        return $match_key;
    }

    return '';
}

function bil_wp_backfill_kamp_match_keys_on_list(): void {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->base !== 'edit' || $screen->post_type !== 'fotballkamp') {
        return;
    }

    $posts = get_posts([
        'post_type' => 'fotballkamp',
        'posts_per_page' => 50,
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => BIL_META_MS_MATCH_KEY,
                'compare' => 'NOT EXISTS',
            ],
        ],
    ]);

    if (!$posts) {
        return;
    }

    foreach ($posts as $kamp_id) {
        bil_wp_ensure_match_key_for_kamp((int) $kamp_id);
    }
}

function bil_wp_get_sales_by_match_key(string $match_key): ?WP_Post {
    $posts = get_posts([
        'post_type' => BIL_CPT_MATCH_SALE,
        'posts_per_page' => 1,
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'meta_query' => [
            [
                'key' => BIL_META_MS_MATCH_KEY,
                'value' => $match_key,
                'compare' => '=',
            ],
        ],
    ]);

    if (!$posts) {
        return null;
    }

    return $posts[0] instanceof WP_Post ? $posts[0] : get_post((int) $posts[0]);
}

function bil_wp_create_or_update_sales_from_kamp(int $kamp_id, bool $activate = true) {
    $match_key = bil_wp_ensure_match_key_for_kamp($kamp_id);
    if ($match_key === '') {
        return new WP_Error('bil_wp_missing_match_key', 'Mangler nødvendig kampdata for match key.');
    }

    $existing_ids = get_posts([
        'post_type' => BIL_CPT_MATCH_SALE,
        'posts_per_page' => -1,
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => BIL_META_MS_MATCH_KEY,
                'value' => $match_key,
                'compare' => '=',
            ],
        ],
    ]);

    $sales_id = $existing_ids ? (int) $existing_ids[0] : 0;
    if (!$sales_id) {
        $match_title = get_the_title($kamp_id);
        if ($match_title === '') {
            $match_title = 'Billettsalg kamp';
        }

        $sales_id = wp_insert_post([
            'post_type' => BIL_CPT_MATCH_SALE,
            'post_status' => 'draft',
            'post_title' => $match_title,
        ]);

        if (is_wp_error($sales_id) || !$sales_id) {
            return new WP_Error('bil_wp_create_sales_failed', 'Kunne ikke opprette billettsalg.');
        }
    }

    $source_meta = [
        BIL_META_MS_TIME => 'kamp_tidspunkt',
        BIL_META_MS_PLACE => 'kamp_sted',
        BIL_META_MS_HOME => 'kamp_hjemmelag',
        BIL_META_MS_AWAY => 'kamp_bortelag',
    ];

    foreach ($source_meta as $target_key => $source_key) {
        $value = get_post_meta($kamp_id, $source_key, true);
        if ($value === '' || is_array($value)) {
            continue;
        }

        update_post_meta($sales_id, $target_key, sanitize_text_field((string) $value));
    }

    update_post_meta($sales_id, BIL_META_MS_MATCH_KEY, $match_key);
    update_post_meta($sales_id, BIL_META_MS_SRC_MATCH_ID, (string) $kamp_id);

    if ($activate) {
        bil_wp_set_sales_active($sales_id, true);
    }

    if ($existing_ids) {
        foreach ($existing_ids as $existing_id) {
            $existing_id = (int) $existing_id;
            if ($existing_id !== $sales_id) {
                bil_wp_set_sales_active($existing_id, false);
            }
        }
    }

    return $sales_id;
}

function bil_wp_set_sales_active(int $sales_id, bool $active): void {
    $active_value = $active ? '1' : '0';
    update_post_meta($sales_id, BIL_META_MS_ACTIVE, $active_value);
    update_post_meta($sales_id, 'billettsalg_aktiv', $active_value);
}

function bil_wp_get_sales_active_value(int $sales_id): string {
    $active = get_post_meta($sales_id, BIL_META_MS_ACTIVE, true);
    if ($active === '' || is_array($active)) {
        $active = get_post_meta($sales_id, 'billettsalg_aktiv', true);
    }

    if ($active === '' || is_array($active)) {
        return '0';
    }

    return (string) $active;
}

function bil_wp_is_sales_active(int $sales_id): bool {
    return bil_wp_get_sales_active_value($sales_id) === '1';
}

function bil_wp_get_active_match_sales(): array {
    if (!post_type_exists(BIL_CPT_MATCH_SALE)) {
        return [];
    }

    $query = new WP_Query([
        'post_type' => BIL_CPT_MATCH_SALE,
        'posts_per_page' => -1,
        'post_status' => 'publish',
        'orderby' => 'meta_value',
        'meta_key' => BIL_META_MS_TIME,
        'meta_type' => 'DATETIME',
        'order' => 'ASC',
        'meta_query' => [
            'relation' => 'OR',
            [
                'key' => BIL_META_MS_ACTIVE,
                'value' => '1',
                'compare' => '=',
            ],
            [
                'key' => 'billettsalg_aktiv',
                'value' => '1',
                'compare' => '=',
            ],
        ],
    ]);

    if (empty($query->posts)) {
        return [];
    }

    return $query->posts;
}

}
