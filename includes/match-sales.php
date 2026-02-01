<?php
if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_match_sales_hooks(): void {
    add_action('init', 'bil_wp_register_match_sale_cpt');
    add_action('add_meta_boxes', 'bil_wp_register_match_sale_metabox');
    add_action('save_post_' . BIL_CPT_MATCH_SALE, 'bil_wp_save_match_sale_meta');
    add_action('post_submitbox_misc_actions', 'bil_wp_render_match_sale_activation');
    add_action('admin_post_bil_wp_activate_match_sale', 'bil_wp_handle_match_sale_activation');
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
    $active = bil_wp_match_sale_get_meta($post->ID, 'billettsalg_aktiv');

    if ($active === '') {
        $active = '1';
    }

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
        '<label><input type="checkbox" name="billettsalg_aktiv" value="1" %s> Aktiv</label>',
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

    $active = array_key_exists('billettsalg_aktiv', $_POST) ? '1' : '0';
    update_post_meta($post_id, 'billettsalg_aktiv', $active);
}

function bil_wp_render_match_sale_activation(): void {
    if (!post_type_exists('fotballkamp')) {
        return;
    }

    global $post;
    if (!$post || $post->post_type !== 'fotballkamp') {
        return;
    }

    if (!current_user_can('edit_post', $post->ID)) {
        return;
    }

    $existing_id = bil_wp_get_match_sale_id_for_match($post->ID);
    echo '<div class="misc-pub-section">';

    if ($existing_id) {
        $edit_link = get_edit_post_link($existing_id, '');
        echo '<span style="color: #2e7d32; font-weight: 600;">Billettsalg aktivert</span><br>';
        printf(
            '<a class="button" href="%s">Gå til billettkamp</a>',
            esc_url($edit_link)
        );
        echo '</div>';
        return;
    }

    $activate_url = wp_nonce_url(
        add_query_arg(
            [
                'action' => 'bil_wp_activate_match_sale',
                'post_id' => $post->ID,
            ],
            admin_url('admin-post.php')
        ),
        'bil_wp_activate_match_sale'
    );

    printf(
        '<a class="button" href="%s">Aktiver billettsalg</a>',
        esc_url($activate_url)
    );
    echo '</div>';
}

function bil_wp_handle_match_sale_activation(): void {
    if (!post_type_exists('fotballkamp')) {
        wp_safe_redirect(admin_url());
        exit;
    }

    $post_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
    $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

    if (!$post_id || !wp_verify_nonce($nonce, 'bil_wp_activate_match_sale')) {
        wp_die('Ugyldig forespørsel.');
    }

    if (!current_user_can('edit_post', $post_id)) {
        wp_die('Du har ikke tilgang til å aktivere billettsalg.');
    }

    if (get_post_type($post_id) !== 'fotballkamp') {
        wp_safe_redirect(admin_url());
        exit;
    }

    $existing_id = bil_wp_get_match_sale_id_for_match($post_id);
    if ($existing_id) {
        wp_safe_redirect(get_edit_post_link($existing_id, ''));
        exit;
    }

    $match_title = get_the_title($post_id);
    if ($match_title === '') {
        $match_title = 'Billettsalg kamp';
    }

    $new_id = wp_insert_post([
        'post_type' => BIL_CPT_MATCH_SALE,
        'post_status' => 'draft',
        'post_title' => $match_title,
    ]);

    if (is_wp_error($new_id) || !$new_id) {
        wp_die('Kunne ikke opprette billettsalg.');
    }

    $source_meta = [
        BIL_META_MS_TIME => 'kamp_tidspunkt',
        BIL_META_MS_PLACE => 'kamp_sted',
        BIL_META_MS_HOME => 'kamp_hjemmelag',
        BIL_META_MS_AWAY => 'kamp_bortelag',
    ];

    foreach ($source_meta as $target_key => $source_key) {
        $value = get_post_meta($post_id, $source_key, true);
        if ($value === '' || is_array($value)) {
            continue;
        }

        update_post_meta($new_id, $target_key, sanitize_text_field((string) $value));
    }

    update_post_meta($new_id, BIL_META_MS_SRC_MATCH_ID, (string) $post_id);
    update_post_meta($new_id, 'billettsalg_aktiv', '1');

    wp_safe_redirect(get_edit_post_link($new_id, ''));
    exit;
}

function bil_wp_get_match_sale_id_for_match(int $match_id): int {
    $posts = get_posts([
        'post_type' => BIL_CPT_MATCH_SALE,
        'posts_per_page' => 1,
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => BIL_META_MS_SRC_MATCH_ID,
                'value' => (string) $match_id,
                'compare' => '=',
            ],
        ],
    ]);

    if (!$posts) {
        return 0;
    }

    return (int) $posts[0];
}
