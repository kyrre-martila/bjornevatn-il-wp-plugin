<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_ticket_hooks(): void {
    add_action('init', 'bil_wp_register_ticket_cpt');
    add_action('add_meta_boxes', 'bil_wp_register_ticket_metabox');
    add_action('save_post_' . BIL_CPT_TICKET, 'bil_wp_save_ticket_meta');
    add_action('admin_notices', 'bil_wp_ticket_admin_notice');
}

function bil_wp_register_ticket_cpt(): void {
    $labels = [
        'name' => 'Billetter',
        'singular_name' => 'Billett',
        'add_new' => 'Legg til ny',
        'add_new_item' => 'Legg til ny billett',
        'edit_item' => 'Rediger billett',
        'new_item' => 'Ny billett',
        'view_item' => 'Vis billett',
        'search_items' => 'Søk billetter',
        'not_found' => 'Ingen billetter funnet',
        'not_found_in_trash' => 'Ingen billetter funnet i papirkurven',
        'all_items' => 'Alle billetter',
        'menu_name' => 'Billetter',
        'name_admin_bar' => 'Billett',
    ];

    register_post_type(BIL_CPT_TICKET, [
        'labels' => $labels,
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => 'bjornevatn-il',
        'menu_icon' => 'dashicons-tickets-alt',
        'supports' => ['title'],
        'has_archive' => false,
        'rewrite' => false,
    ]);
}

function bil_wp_register_ticket_metabox(): void {
    add_meta_box(
        'bil_wp_ticket_details',
        'Billettdetaljer',
        'bil_wp_render_ticket_metabox',
        BIL_CPT_TICKET,
        'normal',
        'default'
    );
}

function bil_wp_render_ticket_metabox(WP_Post $post): void {
    wp_nonce_field('bil_wp_ticket_save', 'bil_wp_ticket_nonce');

    $owner_name = bil_wp_ticket_get_meta($post->ID, BIL_META_OWNER_NAME);
    $ticket_code = bil_wp_ticket_get_meta($post->ID, BIL_META_CODE);
    $ticket_type = bil_wp_ticket_get_meta($post->ID, BIL_META_TYPE);
    $order_id = bil_wp_ticket_get_meta($post->ID, BIL_META_ORDER_ID);
    $product_id = bil_wp_ticket_get_meta($post->ID, BIL_META_PRODUCT_ID);
    $match_sale_id = bil_wp_ticket_get_meta($post->ID, BIL_META_MATCH_SALE_ID);
    $season_year = bil_wp_ticket_get_meta($post->ID, BIL_META_SEASON_YEAR);
    $match_label = bil_wp_ticket_get_meta($post->ID, 'kamp_label');
    $pdf_attachment_id = bil_wp_ticket_get_meta($post->ID, BIL_META_PDF_ATTACHMENT_ID);
    $qr_attachment_id = bil_wp_ticket_get_meta($post->ID, BIL_META_QR_ATTACHMENT_ID);
    $pdf_url = bil_wp_ticket_get_pdf_url($pdf_attachment_id);
    $qr_url = bil_wp_qr_get_attachment_url($qr_attachment_id);
    $match_link = '';
    $match_notice = '';

    if ($match_sale_id !== '') {
        $match_post = get_post((int) $match_sale_id);
        if ($match_post && $match_post->post_type === BIL_CPT_MATCH_SALE) {
            $match_link = get_edit_post_link((int) $match_sale_id, '');
        } else {
            $match_notice = 'Kildekamp finnes ikke';
        }
    }

    echo '<table class="form-table" role="presentation">';
    echo '<tbody>';

    bil_wp_ticket_render_text_row('eier_navn', 'Eiernavn', $owner_name, false);
    bil_wp_ticket_render_text_row('unik_kode', 'Unik kode', $ticket_code, true);
    bil_wp_ticket_render_text_row('billett_type', 'Billettype', $ticket_type, false);
    bil_wp_ticket_render_number_row('ordre_id', 'Ordre-ID', $order_id, true);
    bil_wp_ticket_render_number_row('produkt_id', 'Produkt-ID', $product_id, true);
    bil_wp_ticket_render_number_row('sesong_aar', 'Sesongår', $season_year, true);
    echo '<tr>';
    echo '<th scope="row"><label for="billettsalg_kamp_id">Billettsalg kamp</label></th>';
    echo '<td>';
    printf(
        '<input name="billettsalg_kamp_id" id="billettsalg_kamp_id" type="number" class="regular-text" value="%s" readonly>',
        esc_attr($match_sale_id)
    );
    if ($match_link) {
        printf(
            ' <a class="button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
            esc_url($match_link),
            esc_html__('Åpne billettsalg', 'bjornevatn-il')
        );
    } elseif ($match_notice) {
        printf(' <span class="description">%s</span>', esc_html($match_notice));
    }
    echo '</td>';
    echo '</tr>';
    bil_wp_ticket_render_text_row('kamp_label', 'Kamp', $match_label, true);
    bil_wp_ticket_render_number_row('pdf_attachment_id', 'PDF attachment ID', $pdf_attachment_id, true, $pdf_url);
    bil_wp_ticket_render_pdf_actions($post->ID, $pdf_url !== '');
    bil_wp_ticket_render_number_row('qr_attachment_id', 'QR attachment ID', $qr_attachment_id, true, $qr_url);
    bil_wp_ticket_render_qr_actions($post->ID, $qr_url !== '');

    echo '</tbody>';
    echo '</table>';
}

function bil_wp_ticket_render_text_row(string $name, string $label, string $value, bool $readonly): void {
    printf(
        '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input name="%1$s" id="%1$s" type="text" class="regular-text" value="%3$s" %4$s></td></tr>',
        esc_attr($name),
        esc_html($label),
        esc_attr($value),
        $readonly ? 'readonly' : ''
    );
}

function bil_wp_ticket_render_number_row(string $name, string $label, string $value, bool $readonly, string $link_url = ''): void {
    echo '<tr>';
    printf('<th scope="row"><label for="%1$s">%2$s</label></th>', esc_attr($name), esc_html($label));
    echo '<td>';
    printf(
        '<input name="%1$s" id="%1$s" type="number" class="regular-text" value="%2$s" %3$s>',
        esc_attr($name),
        esc_attr($value),
        $readonly ? 'readonly' : ''
    );

    if ($link_url) {
        printf(
            ' <a class="button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
            esc_url($link_url),
            esc_html__('Åpne billett (PDF)', 'bjornevatn-il')
        );
    }

    echo '</td>';
    echo '</tr>';
}

function bil_wp_ticket_render_pdf_actions(int $post_id, bool $has_pdf): void {
    $action_url = wp_nonce_url(
        add_query_arg(
            [
                'action' => 'bil_wp_generate_ticket_pdf',
                'ticket_id' => $post_id,
            ],
            admin_url('admin-post.php')
        ),
        'bil_wp_generate_ticket_pdf',
        'bil_wp_pdf_nonce'
    );

    echo '<tr>';
    echo '<th scope="row">PDF</th>';
    echo '<td>';

    if ($has_pdf) {
        $pdf_attachment_id = bil_wp_ticket_get_meta($post_id, BIL_META_PDF_ATTACHMENT_ID);
        $pdf_url = bil_wp_ticket_get_pdf_url($pdf_attachment_id);
        if ($pdf_url) {
            printf(
                '<a class="button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a> ',
                esc_url($pdf_url),
                esc_html__('Åpne billett (PDF)', 'bjornevatn-il')
            );
        }

        printf(
            '<a class="button" href="%1$s">%2$s</a>',
            esc_url($action_url),
            esc_html__('Regenerer PDF', 'bjornevatn-il')
        );
    } else {
        printf(
            '<a class="button button-primary" href="%1$s">%2$s</a>',
            esc_url($action_url),
            esc_html__('Generer PDF', 'bjornevatn-il')
        );
    }

    echo '</td>';
    echo '</tr>';
}

function bil_wp_ticket_render_qr_actions(int $post_id, bool $has_qr): void {
    $action_url = wp_nonce_url(
        add_query_arg(
            [
                'action' => 'bil_wp_generate_ticket_qr',
                'ticket_id' => $post_id,
            ],
            admin_url('admin-post.php')
        ),
        'bil_wp_generate_ticket_qr',
        'bil_wp_qr_nonce'
    );

    echo '<tr>';
    echo '<th scope="row">QR</th>';
    echo '<td>';

    if ($has_qr) {
        $qr_attachment_id = bil_wp_ticket_get_meta($post_id, BIL_META_QR_ATTACHMENT_ID);
        $qr_url = bil_wp_qr_get_attachment_url($qr_attachment_id);
        if ($qr_url) {
            printf(
                '<a class="button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a> ',
                esc_url($qr_url),
                esc_html__('Åpne QR', 'bjornevatn-il')
            );
        }

        printf(
            '<a class="button" href="%1$s">%2$s</a>',
            esc_url($action_url),
            esc_html__('Regenerer QR', 'bjornevatn-il')
        );
    } else {
        printf(
            '<a class="button button-primary" href="%1$s">%2$s</a>',
            esc_url($action_url),
            esc_html__('Generer QR', 'bjornevatn-il')
        );
    }

    echo '</td>';
    echo '</tr>';
}

function bil_wp_ticket_admin_notice(): void {
    if (!isset($_GET['bil_pdf'])) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->post_type !== BIL_CPT_TICKET) {
        return;
    }

    $status = sanitize_text_field(wp_unslash($_GET['bil_pdf']));
    if ($status === 'success') {
        echo '<div class="notice notice-success is-dismissible"><p>PDF generert.</p></div>';
        return;
    }

    if ($status === 'error') {
        echo '<div class="notice notice-error"><p>Kunne ikke generere PDF. Kontroller at DomPDF er tilgjengelig og at billetten har påkrevde data.</p></div>';
    }
}

function bil_wp_ticket_get_meta(int $post_id, string $key): string {
    $value = get_post_meta($post_id, $key, true);
    if (is_array($value)) {
        return '';
    }

    return (string) $value;
}

function bil_wp_ticket_get_pdf_url(string $attachment_id): string {
    if (!$attachment_id) {
        return '';
    }

    $url = wp_get_attachment_url((int) $attachment_id);
    if (!$url) {
        return '';
    }

    return $url;
}

function bil_wp_save_ticket_meta(int $post_id): void {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (!isset($_POST['bil_wp_ticket_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bil_wp_ticket_nonce'])), 'bil_wp_ticket_save')) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $editable_fields = [
        BIL_META_OWNER_NAME => 'eier_navn',
        BIL_META_TYPE => 'billett_type',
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
}

}
