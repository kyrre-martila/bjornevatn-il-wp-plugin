<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

/*
 * Plugin Snippet: WP Kampimporter v.0.30
 * Importerer kommende kamper fra fotball.no (FIKS)
 */

// == CPT og Taksonomi ==
add_action('init', function () {
    register_post_type('fotballkamp', [
        'labels' => [
            'name' => 'Fotballkamper',
            'singular_name' => 'Fotballkamp'
        ],
        'public' => true,
        'show_ui' => true,
        'show_in_menu' => 'bjornevatn-il',
        'menu_icon' => 'dashicons-calendar-alt',
        'supports' => ['title'],
        'show_in_rest' => true
    ]);

    register_taxonomy('fotballkamp_lag', 'fotballkamp', [
        'labels' => [
            'name' => 'Lag',
            'singular_name' => 'Lag'
        ],
        'public' => true,
        'show_ui' => true,
        'show_in_rest' => true
    ]);
});

// == Trim lagnavn (KRITISK) ==
function kampimporter_trim_lagnavn($navn) {
    $navn = trim($navn);
    $navn = preg_replace('/\s*[-\xE2\x80\x93]\s*$/u', '', $navn);
    $navn = preg_replace('/\b([GJ]\d{1,2}) (\d)\b/u', '$1-$2', $navn);
    return $navn;
}

// == Import ==
function kampimporter_hent() {
    $fiks_id = get_option('wp_kampimport_fiks_id');
    if (!$fiks_id) return 0;

    // Slett tidligere importerte kamper
    $importerte = get_posts([
        'post_type' => 'fotballkamp',
        'numberposts' => -1,
        'meta_key' => 'kamp_importert',
        'meta_value' => '1'
    ]);
    foreach ($importerte as $post) {
        wp_delete_post($post->ID, true);
    }

    $ical = @file_get_contents("https://www.fotball.no/footballapi/Calendar/GetCalendarForClub?clubId=$fiks_id");
    if (!$ical) return 0;

    preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ical, $matches);
    $importert = 0;

    foreach ($matches[1] as $event) {
        preg_match('/DTSTART.*:(\d{8}T\d{6})/', $event, $m1);
        if (!$m1) continue;

        $tidspunkt = DateTime::createFromFormat('Ymd\THis', $m1[1], new DateTimeZone('Europe/Oslo'));
        if (!$tidspunkt || $tidspunkt < new DateTime('now', new DateTimeZone('Europe/Oslo'))) continue;

        preg_match('/SUMMARY:(.+)/', $event, $m2);
        preg_match('/LOCATION:(.+)/', $event, $m3);
        if (!$m2) continue;

        if (!preg_match('/(.+?) [-\xE2\x80\x93] (.+)/u', trim($m2[1]), $lag)) continue;

        $hjemmelag = kampimporter_trim_lagnavn($lag[1]);
        $bortelag  = kampimporter_trim_lagnavn($lag[2]);

        $title = $hjemmelag . ' – ' . $bortelag . ' (' . $tidspunkt->format('d.m.Y H:i') . ')';

        $post_id = wp_insert_post([
            'post_type' => 'fotballkamp',
            'post_title' => $title,
            'post_status' => 'publish'
        ]);

        if (!is_wp_error($post_id)) {
            update_post_meta($post_id, 'kamp_tidspunkt', $tidspunkt->format('Y-m-d H:i:s'));
            update_post_meta($post_id, 'kamp_sted', trim($m3[1] ?? ''));
            update_post_meta($post_id, 'kamp_hjemmelag', $hjemmelag);
            update_post_meta($post_id, 'kamp_bortelag', $bortelag);
            update_post_meta($post_id, 'kamp_importert', '1');
        }

        $importert++;
    }

    return $importert;
}

function bil_wp_register_kampimporter_hooks(): void {
    add_action('admin_menu', 'bil_wp_register_kampimporter_menu');
    add_action('admin_post_bil_wp_run_kampimport', 'bil_wp_handle_kampimport');
}

function bil_wp_register_kampimporter_menu(): void {
    add_submenu_page(
        'bjornevatn-il',
        'Kampimport',
        'Kampimport',
        'manage_options',
        'bil-wp-kampimport',
        'bil_wp_render_kampimport_page'
    );
}

function bil_wp_render_kampimport_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }

    $notice = '';
    if (isset($_GET['bil_kampimport']) && $_GET['bil_kampimport'] === 'success') {
        $count = isset($_GET['count']) ? absint($_GET['count']) : 0;
        $notice = '<div class="notice notice-success is-dismissible"><p>Import fullført. Antall kamper importert: ' . esc_html((string) $count) . '.</p></div>';
    } elseif (isset($_GET['bil_kampimport']) && $_GET['bil_kampimport'] === 'error') {
        $notice = '<div class="notice notice-error"><p>Kunne ikke importere kamper. Sjekk FIKS ID og prøv igjen.</p></div>';
    }

    $fiks_id = get_option('wp_kampimport_fiks_id', '');

    echo '<div class="wrap">';
    echo '<h1>Kampimport</h1>';
    echo $notice;
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="bil_wp_run_kampimport">';
    wp_nonce_field('bil_wp_run_kampimport', 'bil_wp_kampimport_nonce');

    echo '<table class="form-table" role="presentation">';
    echo '<tr>';
    echo '<th scope="row"><label for="bil_wp_kampimport_fiks_id">FIKS klubb-ID</label></th>';
    echo '<td><input name="bil_wp_kampimport_fiks_id" id="bil_wp_kampimport_fiks_id" type="text" class="regular-text" value="' . esc_attr((string) $fiks_id) . '"></td>';
    echo '</tr>';
    echo '</table>';

    echo '<p class="submit"><button type="submit" class="button button-primary">Importer nå</button></p>';
    echo '</form>';
    echo '</div>';
}

function bil_wp_handle_kampimport(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Ikke tilgang.');
    }

    $nonce = isset($_POST['bil_wp_kampimport_nonce']) ? sanitize_text_field(wp_unslash($_POST['bil_wp_kampimport_nonce'])) : '';
    if (!$nonce || !wp_verify_nonce($nonce, 'bil_wp_run_kampimport')) {
        wp_safe_redirect(add_query_arg('bil_kampimport', 'error', wp_get_referer() ?: admin_url('admin.php?page=bil-wp-kampimport')));
        exit;
    }

    $fiks_id = isset($_POST['bil_wp_kampimport_fiks_id']) ? sanitize_text_field(wp_unslash($_POST['bil_wp_kampimport_fiks_id'])) : '';
    update_option('wp_kampimport_fiks_id', $fiks_id);

    $count = kampimporter_hent();
    if ($count > 0) {
        $redirect = add_query_arg(
            [
                'bil_kampimport' => 'success',
                'count' => $count,
            ],
            admin_url('admin.php?page=bil-wp-kampimport')
        );
    } else {
        $redirect = add_query_arg('bil_kampimport', 'error', admin_url('admin.php?page=bil-wp-kampimport'));
    }

    wp_safe_redirect($redirect);
    exit;
}

}
