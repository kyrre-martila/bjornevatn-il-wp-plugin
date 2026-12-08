<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_qr_hooks(): void {
    add_action('admin_post_bil_wp_generate_ticket_qr', 'bil_wp_handle_generate_ticket_qr');
    add_action('admin_notices', 'bil_wp_qr_admin_notice');
    add_action('admin_menu', 'bil_wp_register_scan_menu');
    add_action('admin_enqueue_scripts', 'bil_wp_enqueue_scan_assets');
    add_action('wp_ajax_bil_wp_validate_ticket_code', 'bil_wp_ajax_validate_ticket_code');
}

function bil_wp_qr_get_attachment_url(string $attachment_id): string {
    if (!$attachment_id) {
        return '';
    }

    $url = wp_get_attachment_url((int) $attachment_id);
    if (!$url) {
        return '';
    }

    return $url;
}

function bil_wp_handle_generate_ticket_qr(): void {
    $ticket_id = isset($_GET['ticket_id']) ? absint($_GET['ticket_id']) : 0;
    $nonce = isset($_GET['bil_wp_qr_nonce']) ? sanitize_text_field(wp_unslash($_GET['bil_wp_qr_nonce'])) : '';

    if (!$ticket_id || !$nonce || !wp_verify_nonce($nonce, 'bil_wp_generate_ticket_qr')) {
        bil_wp_qr_redirect_with_status($ticket_id, 'error');
    }

    if (!current_user_can('edit_post', $ticket_id)) {
        bil_wp_qr_redirect_with_status($ticket_id, 'error');
    }

    $result = bil_wp_qr_generate_for_ticket($ticket_id, true);

    if (is_wp_error($result)) {
        bil_wp_qr_redirect_with_status($ticket_id, 'error');
    }

    bil_wp_qr_redirect_with_status($ticket_id, 'success');
}

function bil_wp_qr_redirect_with_status(int $ticket_id, string $status): void {
    $redirect = $ticket_id ? get_edit_post_link($ticket_id, 'raw') : admin_url('edit.php?post_type=' . BIL_CPT_TICKET);
    if (!$redirect) {
        $redirect = admin_url('edit.php?post_type=' . BIL_CPT_TICKET);
    }

    wp_safe_redirect(add_query_arg('bil_qr', $status, $redirect));
    exit;
}

function bil_wp_qr_admin_notice(): void {
    if (!isset($_GET['bil_qr'])) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->post_type !== BIL_CPT_TICKET) {
        return;
    }

    $status = sanitize_text_field(wp_unslash($_GET['bil_qr']));
    if ($status === 'success') {
        echo '<div class="notice notice-success is-dismissible"><p>QR-kode generert.</p></div>';
        return;
    }

    if ($status === 'error') {
        echo '<div class="notice notice-error"><p>Kunne ikke generere QR-kode. Kontroller at billetten har påkrevde data.</p></div>';
    }
}

function bil_wp_qr_generate_for_ticket(int $ticket_id, bool $force_regen = true) {
    $ticket = get_post($ticket_id);
    if (!$ticket || $ticket->post_type !== BIL_CPT_TICKET) {
        return new WP_Error('bil_wp_qr_invalid_ticket', 'Invalid ticket.');
    }

    $ticket_code = bil_wp_ticket_get_meta($ticket_id, BIL_META_CODE);
    if ($ticket_code === '') {
        return new WP_Error('bil_wp_qr_missing_code', 'Ticket code missing.');
    }

    if (!bil_wp_qr_load_library()) {
        return new WP_Error('bil_wp_qr_missing_library', 'QR library not available.');
    }

    if ($force_regen) {
        bil_wp_qr_delete_previous_qr($ticket_id);
    }

    $uploads = wp_upload_dir();
    if (!empty($uploads['error'])) {
        return new WP_Error('bil_wp_qr_upload_error', 'Upload directory not available.');
    }

    $base_dir = trailingslashit($uploads['basedir']) . 'billetter/qr/';
    $base_url = trailingslashit($uploads['baseurl']) . 'billetter/qr/';

    if (!wp_mkdir_p($base_dir)) {
        return new WP_Error('bil_wp_qr_dir', 'Unable to create QR directory.');
    }

    $filename = sanitize_file_name($ticket_code) . '.png';
    $file_path = trailingslashit($base_dir) . $filename;

    $rendered = bil_wp_qr_render_png($ticket_code, $file_path);
    if (!$rendered) {
        return new WP_Error('bil_wp_qr_render_failed', 'Failed to render QR.');
    }

    $filetype = wp_check_filetype($filename, null);
    $attachment = [
        'guid' => trailingslashit($base_url) . $filename,
        'post_mime_type' => $filetype['type'] ?: 'image/png',
        'post_title' => sanitize_text_field($ticket_code),
        'post_content' => '',
        'post_status' => 'inherit',
    ];

    $attachment_id = wp_insert_attachment($attachment, $file_path, $ticket_id);
    if (is_wp_error($attachment_id) || !$attachment_id) {
        return new WP_Error('bil_wp_qr_attachment_failed', 'Unable to create attachment.');
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    $attach_data = wp_generate_attachment_metadata($attachment_id, $file_path);
    if (is_wp_error($attach_data)) {
        return new WP_Error('bil_wp_qr_attachment_meta', 'Unable to generate attachment metadata.');
    }

    wp_update_attachment_metadata($attachment_id, $attach_data);
    update_post_meta($ticket_id, BIL_META_QR_ATTACHMENT_ID, (string) $attachment_id);

    return $attachment_id;
}

function bil_wp_qr_delete_previous_qr(int $ticket_id): void {
    $attachment_id = get_post_meta($ticket_id, BIL_META_QR_ATTACHMENT_ID, true);
    if ($attachment_id) {
        wp_delete_attachment((int) $attachment_id, true);
    }

    delete_post_meta($ticket_id, BIL_META_QR_ATTACHMENT_ID);
}

function bil_wp_qr_load_library(): bool {
    if (class_exists('QRCode')) {
        return true;
    }

    $path = BIL_WP_DIR . 'includes/qr-lib/qrcode.php';
    if (file_exists($path)) {
        require_once $path;
    }

    return class_exists('QRCode');
}

function bil_wp_qr_render_png(string $code, string $filepath): bool {
    if (!bil_wp_qr_load_library()) {
        return false;
    }

    $qr = new QRCode();
    $qr->addData($code);
    $qr->make();
    $image = $qr->createImage(6, 2);

    $saved = imagepng($image, $filepath);
    imagedestroy($image);

    return (bool) $saved;
}

function bil_wp_register_scan_menu(): void {
    add_submenu_page(
        'bjornevatn-il',
        'Scan billetter',
        'Scan billetter',
        'manage_options',
        'bil-wp-scan',
        'bil_wp_render_scan_page'
    );
}

function bil_wp_render_scan_page(): void {
    echo '<div class="wrap bil-wp-scan-wrap">';
    echo '<h1>Scan billetter</h1>';
    echo '<div class="bil-wp-scan-layout">';
    echo '<div class="bil-wp-scan-camera">';
    echo '<video id="bil-wp-scan-video" playsinline></video>';
    echo '<canvas id="bil-wp-scan-canvas" class="bil-wp-scan-canvas"></canvas>';
    echo '<div class="bil-wp-scan-helper">Hold QR-koden foran kameraet.</div>';
    echo '</div>';
    echo '<div class="bil-wp-scan-panel">';
    echo '<div id="bil-wp-scan-status" class="bil-wp-scan-status neutral">Klar til skanning</div>';
    echo '<div id="bil-wp-scan-details" class="bil-wp-scan-details">Ingen skanning enda.</div>';
    echo '<button type="button" id="bil-wp-scan-force" class="button button-primary" style="display:none;">Godkjenn likevel</button>';
    echo '</div>';
    echo '</div>';
    echo '</div>';

    echo '<style>';
    echo '.bil-wp-scan-wrap{max-width:1200px;}';
    echo '.bil-wp-scan-layout{display:flex;flex-wrap:wrap;gap:24px;}';
    echo '.bil-wp-scan-camera{flex:1 1 420px;min-width:280px;background:#111;border-radius:12px;padding:12px;color:#fff;position:relative;}';
    echo '.bil-wp-scan-camera video{width:100%;border-radius:8px;background:#000;}';
    echo '.bil-wp-scan-canvas{display:none;}';
    echo '.bil-wp-scan-helper{margin-top:12px;font-size:14px;opacity:0.8;}';
    echo '.bil-wp-scan-panel{flex:1 1 320px;min-width:260px;display:flex;flex-direction:column;gap:16px;}';
    echo '.bil-wp-scan-status{font-size:20px;font-weight:700;padding:16px;border-radius:12px;text-align:center;}';
    echo '.bil-wp-scan-status.neutral{background:#f1f1f1;color:#111;}';
    echo '.bil-wp-scan-status.valid{background:#1f9d55;color:#fff;}';
    echo '.bil-wp-scan-status.already_scanned{background:#f59e0b;color:#111;}';
    echo '.bil-wp-scan-status.not_found,.bil-wp-scan-status.error{background:#dc2626;color:#fff;}';
    echo '.bil-wp-scan-details{background:#fff;border:1px solid #e5e5e5;border-radius:12px;padding:16px;font-size:14px;line-height:1.5;}';
    echo '@media (max-width: 782px){.bil-wp-scan-layout{flex-direction:column;} .bil-wp-scan-status{font-size:18px;}}';
    echo '</style>';
}

function bil_wp_enqueue_scan_assets(string $hook): void {
    if ($hook !== 'bjornevatn-il_page_bil-wp-scan') {
        return;
    }

    wp_enqueue_script(
        'bil-wp-jsqr',
        BIL_WP_URL . 'assets/js/jsqr.js',
        [],
        BIL_WP_VERSION,
        true
    );

    wp_enqueue_script(
        'bil-wp-scan',
        BIL_WP_URL . 'assets/js/bil-wp-scan.js',
        ['bil-wp-jsqr'],
        BIL_WP_VERSION,
        true
    );

    wp_localize_script('bil-wp-scan', 'bilWpScan', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('bil_wp_scan'),
    ]);
}

function bil_wp_ajax_validate_ticket_code(): void {
    if (!current_user_can('manage_options')) {
        wp_send_json(['status' => 'error', 'message' => 'Access denied.'], 403);
    }

    check_ajax_referer('bil_wp_scan', 'nonce');

    $code = isset($_POST['code']) ? sanitize_text_field(wp_unslash($_POST['code'])) : '';
    $force = isset($_POST['force']) ? absint($_POST['force']) : 0;

    if ($code === '') {
        wp_send_json(['status' => 'error', 'message' => 'Missing code.'], 400);
    }

    $tickets = get_posts([
        'post_type' => BIL_CPT_TICKET,
        'posts_per_page' => 1,
        'post_status' => 'any',
        'meta_key' => BIL_META_CODE,
        'meta_value' => $code,
        'fields' => 'ids',
    ]);

    if (!$tickets) {
        wp_send_json(['status' => 'not_found', 'code' => $code]);
    }

    $ticket_id = (int) $tickets[0];
    $scan_count = (int) get_post_meta($ticket_id, BIL_META_SCAN_COUNT, true);

    if ($scan_count > 0 && !$force) {
        $response = bil_wp_build_scan_response($ticket_id, $scan_count);
        $response['status'] = 'already_scanned';
        wp_send_json($response);
    }

    $scan_count = $scan_count + 1;
    $now = current_time('mysql');

    update_post_meta($ticket_id, BIL_META_SCAN_COUNT, (string) $scan_count);

    $first_scanned = get_post_meta($ticket_id, BIL_META_FIRST_SCANNED_AT, true);
    if ($first_scanned === '') {
        update_post_meta($ticket_id, BIL_META_FIRST_SCANNED_AT, $now);
    }

    update_post_meta($ticket_id, BIL_META_LAST_SCANNED_AT, $now);
    update_post_meta($ticket_id, BIL_META_LAST_SCANNED_BY, (string) get_current_user_id());

    $response = bil_wp_build_scan_response($ticket_id, $scan_count);
    $response['status'] = 'valid';
    wp_send_json($response);
}

function bil_wp_build_scan_response(int $ticket_id, int $scan_count): array {
    $owner_name = bil_wp_ticket_get_meta($ticket_id, BIL_META_OWNER_NAME);
    $ticket_type = bil_wp_ticket_get_meta($ticket_id, BIL_META_TYPE);
    $ticket_code = bil_wp_ticket_get_meta($ticket_id, BIL_META_CODE);

    return [
        'status' => 'valid',
        'ticket' => [
            'id' => $ticket_id,
            'owner_name' => $owner_name,
            'ticket_type' => $ticket_type,
            'code' => $ticket_code,
        ],
        'scan' => [
            'count' => $scan_count,
            'first_scanned_at' => (string) get_post_meta($ticket_id, BIL_META_FIRST_SCANNED_AT, true),
            'last_scanned_at' => (string) get_post_meta($ticket_id, BIL_META_LAST_SCANNED_AT, true),
            'last_scanned_by' => (string) get_post_meta($ticket_id, BIL_META_LAST_SCANNED_BY, true),
        ],
    ];
}

}
