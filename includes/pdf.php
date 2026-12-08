<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_pdf_hooks(): void {
    add_action('admin_post_bil_wp_generate_ticket_pdf', 'bil_wp_handle_generate_ticket_pdf');
}

function bil_wp_handle_generate_ticket_pdf(): void {
    $ticket_id = isset($_GET['ticket_id']) ? absint($_GET['ticket_id']) : 0;
    $nonce = isset($_GET['bil_wp_pdf_nonce']) ? sanitize_text_field(wp_unslash($_GET['bil_wp_pdf_nonce'])) : '';

    if (!$ticket_id || !$nonce || !wp_verify_nonce($nonce, 'bil_wp_generate_ticket_pdf')) {
        bil_wp_pdf_redirect_with_status($ticket_id, 'error');
    }

    if (!current_user_can('edit_post', $ticket_id)) {
        bil_wp_pdf_redirect_with_status($ticket_id, 'error');
    }

    $result = bil_wp_pdf_generate_for_ticket($ticket_id, true);

    if (is_wp_error($result)) {
        bil_wp_pdf_redirect_with_status($ticket_id, 'error');
    }

    bil_wp_pdf_redirect_with_status($ticket_id, 'success');
}

function bil_wp_pdf_generate_for_ticket(int $ticket_id, bool $force_regen = true) {
    $ticket = get_post($ticket_id);
    if (!$ticket || $ticket->post_type !== BIL_CPT_TICKET) {
        return new WP_Error('bil_wp_pdf_invalid_ticket', 'Invalid ticket.');
    }

    $owner_name = bil_wp_ticket_get_meta($ticket_id, BIL_META_OWNER_NAME);
    $ticket_code = bil_wp_ticket_get_meta($ticket_id, BIL_META_CODE);
    $ticket_type = bil_wp_ticket_get_meta($ticket_id, BIL_META_TYPE);
    $season_year = bil_wp_ticket_get_meta($ticket_id, BIL_META_SEASON_YEAR);
    $qr_attachment_id = bil_wp_ticket_get_meta($ticket_id, BIL_META_QR_ATTACHMENT_ID);
    $qr_url = '';
    if ($qr_attachment_id !== '' && function_exists('bil_wp_qr_get_attachment_url')) {
        $qr_url = bil_wp_qr_get_attachment_url($qr_attachment_id);
    }

    if ($owner_name === '' || $ticket_code === '' || $ticket_type === '') {
        return new WP_Error('bil_wp_pdf_missing_meta', 'Required ticket meta missing.');
    }

    if (!bil_wp_pdf_load_dompdf()) {
        return new WP_Error('bil_wp_pdf_missing_dompdf', 'DomPDF not available.');
    }

    if ($force_regen) {
        bil_wp_pdf_delete_previous_pdf($ticket_id);
    }

    $club_name = (string) get_option(BIL_OPT_CLUB_NAME, 'Bjørnevatn IL');
    $club_logo_url = (string) get_option(BIL_OPT_CLUB_LOGO_URL, '');

    $match_id = bil_wp_ticket_get_meta($ticket_id, BIL_META_MATCH_SALE_ID);
    if ($match_id === '') {
        $match_id = bil_wp_ticket_get_meta($ticket_id, 'kamp_id');
    }

    $match_data = [];
    if ($match_id !== '') {
        $match_post = get_post((int) $match_id);
        if ($match_post) {
            $match_data = [
                'home' => (string) get_post_meta($match_post->ID, BIL_META_MS_HOME, true),
                'away' => (string) get_post_meta($match_post->ID, BIL_META_MS_AWAY, true),
                'time' => (string) get_post_meta($match_post->ID, BIL_META_MS_TIME, true),
                'place' => (string) get_post_meta($match_post->ID, BIL_META_MS_PLACE, true),
            ];
        }
    }

    $data = [
        'club_name' => $club_name,
        'club_logo_url' => $club_logo_url,
        'ticket_type' => $ticket_type,
        'owner_name' => $owner_name,
        'ticket_code' => $ticket_code,
        'season_year' => $season_year,
        'match' => $match_data,
        'qr_url' => $qr_url,
    ];

    $html = bil_wp_pdf_render_html($data);

    $options = new Dompdf\Options();
    $options->set('isRemoteEnabled', true);
    $dompdf = new Dompdf\Dompdf($options);
    $dompdf->setPaper('a6', 'portrait');
    $dompdf->loadHtml($html);

    try {
        $dompdf->render();
    } catch (Exception $exception) {
        return new WP_Error('bil_wp_pdf_render_failed', 'Failed to render PDF.');
    }

    $output = $dompdf->output();
    if ($output === '') {
        return new WP_Error('bil_wp_pdf_empty', 'Empty PDF output.');
    }

    $uploads = wp_upload_dir();
    if (!empty($uploads['error'])) {
        return new WP_Error('bil_wp_pdf_upload_error', 'Upload directory not available.');
    }

    $type_folder = bil_wp_pdf_get_type_folder($ticket_type);
    $base_dir = trailingslashit($uploads['basedir']) . 'billetter/' . $type_folder;
    $base_url = trailingslashit($uploads['baseurl']) . 'billetter/' . $type_folder;

    if (!wp_mkdir_p($base_dir)) {
        return new WP_Error('bil_wp_pdf_dir', 'Unable to create PDF directory.');
    }

    $filename = sanitize_file_name($ticket_code) . '.pdf';
    $file_path = trailingslashit($base_dir) . $filename;

    $write_result = file_put_contents($file_path, $output);
    if ($write_result === false) {
        return new WP_Error('bil_wp_pdf_write_failed', 'Failed to write PDF file.');
    }

    $filetype = wp_check_filetype($filename, null);
    $attachment = [
        'guid' => trailingslashit($base_url) . $filename,
        'post_mime_type' => $filetype['type'] ?: 'application/pdf',
        'post_title' => sanitize_text_field($ticket_code),
        'post_content' => '',
        'post_status' => 'inherit',
    ];

    $attachment_id = wp_insert_attachment($attachment, $file_path, $ticket_id);
    if (is_wp_error($attachment_id) || !$attachment_id) {
        return new WP_Error('bil_wp_pdf_attachment_failed', 'Unable to create attachment.');
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    $attach_data = wp_generate_attachment_metadata($attachment_id, $file_path);
    if (is_wp_error($attach_data)) {
        return new WP_Error('bil_wp_pdf_attachment_meta', 'Unable to generate attachment metadata.');
    }

    wp_update_attachment_metadata($attachment_id, $attach_data);

    update_post_meta($ticket_id, BIL_META_PDF_ATTACHMENT_ID, (string) $attachment_id);
    update_post_meta($ticket_id, BIL_META_PDF_GENERATED, '1');

    return $attachment_id;
}

function bil_wp_pdf_load_dompdf(): bool {
    if (class_exists('Dompdf\\Dompdf')) {
        return true;
    }

    $paths = [
        BIL_WP_DIR . 'lib/vendor/autoload.php',
        BIL_WP_DIR . 'lib/dompdf/autoload.inc.php',
        BIL_WP_DIR . 'lib/dompdf/autoload.inc.php',
    ];

    foreach ($paths as $path) {
        if (file_exists($path)) {
            require_once $path;
            break;
        }
    }

    return class_exists('Dompdf\\Dompdf');
}

function bil_wp_pdf_render_html(array $data): string {
    $ticket_type_label = bil_wp_pdf_get_ticket_type_label($data['ticket_type']);
    $owner_name = esc_html($data['owner_name']);
    $ticket_code = esc_html($data['ticket_code']);
    $club_name = esc_html($data['club_name']);
    $club_logo_url = esc_url($data['club_logo_url']);

    $match = $data['match'] ?? [];
    $match_has_data = !empty($match['home']) || !empty($match['away']) || !empty($match['time']) || !empty($match['place']);
    $match_line = '';
    if (!empty($match['home']) || !empty($match['away'])) {
        $match_line = esc_html(trim($match['home'] . ' – ' . $match['away'], ' –'));
    }

    $match_time = '';
    if (!empty($match['time'])) {
        $match_time = bil_wp_pdf_format_datetime($match['time']);
    }

    $season_year = '';
    if (!empty($data['season_year'])) {
        $season_year = esc_html((string) $data['season_year']);
    }

    $logo_html = '';
    if ($club_logo_url) {
        $logo_html = '<div class="logo"><img src="' . $club_logo_url . '" alt=""></div>';
    }

    $html = '<!doctype html>';
    $html .= '<html lang="no">';
    $html .= '<head>'; 
    $html .= '<meta charset="utf-8">';
    $html .= '<style>';
    $html .= 'body{font-family:DejaVu Sans,Arial,sans-serif;font-size:12px;color:#111;margin:0;padding:0;}';
    $html .= '.ticket{border:2px solid #111;padding:14px;box-sizing:border-box;height:100%;}';
    $html .= '.header{text-align:center;margin-bottom:10px;}';
    $html .= '.logo img{max-width:120px;max-height:60px;margin:0 auto 6px;}';
    $html .= '.club{font-size:14px;font-weight:600;}';
    $html .= '.title{font-size:18px;font-weight:700;margin:10px 0;}';
    $html .= '.section{margin:6px 0;}';
    $html .= '.label{font-weight:600;}';
    $html .= '.code{font-size:16px;font-weight:700;letter-spacing:1px;margin-top:8px;}';
    $html .= '.qr{font-size:11px;color:#555;margin-top:4px;}';
    $html .= '.qr-image{margin-top:10px;text-align:center;}';
    $html .= '.qr-image img{max-width:140px;max-height:140px;}';
    $html .= '</style>';
    $html .= '</head>';
    $html .= '<body>';
    $html .= '<div class="ticket">';
    $html .= '<div class="header">' . $logo_html . '<div class="club">' . $club_name . '</div></div>';
    $html .= '<div class="title">' . esc_html($ticket_type_label) . '</div>';
    $html .= '<div class="section"><span class="label">Navn:</span> ' . $owner_name . '</div>';

    if ($match_has_data) {
        if ($match_line) {
            $html .= '<div class="section"><span class="label">Kamp:</span> ' . $match_line . '</div>';
        }
        if ($match_time) {
            $html .= '<div class="section"><span class="label">Dato:</span> ' . esc_html($match_time) . '</div>';
        }
        if (!empty($match['place'])) {
            $html .= '<div class="section"><span class="label">Sted:</span> ' . esc_html($match['place']) . '</div>';
        }
    }

    if ($season_year !== '') {
        $html .= '<div class="section"><span class="label">Sesong:</span> ' . $season_year . '</div>';
    }

    $html .= '<div class="section code">' . $ticket_code . '</div>';
    if (!empty($data['qr_url'])) {
        $html .= '<div class="section qr-image"><img src="' . esc_url($data['qr_url']) . '" alt="QR"></div>';
    } else {
        $html .= '<div class="section qr">QR kommer…</div>';
    }
    $html .= '</div>';
    $html .= '</body>';
    $html .= '</html>';

    return $html;
}

function bil_wp_pdf_delete_previous_pdf(int $ticket_id): void {
    $attachment_id = get_post_meta($ticket_id, BIL_META_PDF_ATTACHMENT_ID, true);
    if ($attachment_id) {
        wp_delete_attachment((int) $attachment_id, true);
    }

    delete_post_meta($ticket_id, BIL_META_PDF_ATTACHMENT_ID);
    delete_post_meta($ticket_id, BIL_META_PDF_GENERATED);
}

function bil_wp_pdf_get_type_folder(string $ticket_type): string {
    $ticket_type = strtolower($ticket_type);

    if (in_array($ticket_type, ['årskort', 'sesongkort'], true)) {
        return 'sesongkort';
    }

    if (in_array($ticket_type, ['kampbillett', 'enkeltkamp'], true)) {
        return 'enkeltkamp';
    }

    return 'annet';
}

function bil_wp_pdf_get_ticket_type_label(string $ticket_type): string {
    $ticket_type = strtolower($ticket_type);

    if (in_array($ticket_type, ['årskort', 'sesongkort'], true)) {
        return 'Sesongkort';
    }

    if (in_array($ticket_type, ['kampbillett', 'enkeltkamp'], true)) {
        return 'Kampbillett';
    }

    return 'Billett';
}

function bil_wp_pdf_format_datetime(string $value): string {
    if (is_numeric($value)) {
        return wp_date('d.m.Y H:i', (int) $value);
    }

    $timestamp = strtotime($value);
    if ($timestamp) {
        return wp_date('d.m.Y H:i', $timestamp);
    }

    return $value;
}

function bil_wp_pdf_redirect_with_status(int $ticket_id, string $status): void {
    if ($ticket_id <= 0) {
        wp_safe_redirect(admin_url('edit.php?post_type=' . BIL_CPT_TICKET));
        exit;
    }

    $redirect_url = add_query_arg(
        [
            'post' => $ticket_id,
            'action' => 'edit',
            'bil_pdf' => $status,
        ],
        admin_url('post.php')
    );

    wp_safe_redirect($redirect_url);
    exit;
}

}
