<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_admin_settings_hooks(): void {
    add_action('admin_menu', 'bil_wp_register_admin_settings_menu');
}

function bil_wp_register_admin_settings_menu(): void {
    add_submenu_page(
        'bjornevatn-il',
        'Innstillinger',
        'Innstillinger',
        'manage_options',
        'bjornevatn-il-settings',
        'bil_wp_render_admin_settings_page'
    );
}

function bil_wp_render_admin_settings_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }

    $current_year = (int) wp_date('Y', current_time('timestamp'));
    $defaults = [
        BIL_OPT_CLUB_NAME => 'Bjørnevatn IL',
        BIL_OPT_CLUB_LOGO_URL => '',
        BIL_OPT_SEASON_YEAR_CURRENT => $current_year,
        BIL_OPT_SEASON_YEAR_NEXT_ENABLED => 0,
    ];

    $notice = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bil_settings_submit'])) {
        $nonce = isset($_POST['bil_wp_settings_nonce']) ? sanitize_text_field(wp_unslash($_POST['bil_wp_settings_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'bil_wp_save_settings')) {
            $notice = '<div class="notice notice-error"><p>Kunne ikke lagre innstillingene. Prøv igjen.</p></div>';
        } else {
            $club_name = isset($_POST['bil_club_name']) ? sanitize_text_field(wp_unslash($_POST['bil_club_name'])) : '';
            if ($club_name === '') {
                $club_name = $defaults[BIL_OPT_CLUB_NAME];
            }

            $logo_url = isset($_POST['bil_club_logo_url']) ? esc_url_raw(wp_unslash($_POST['bil_club_logo_url'])) : '';
            $season_year = isset($_POST['bil_season_year_current']) ? absint($_POST['bil_season_year_current']) : $defaults[BIL_OPT_SEASON_YEAR_CURRENT];
            if ($season_year <= 0) {
                $season_year = $defaults[BIL_OPT_SEASON_YEAR_CURRENT];
            }

            $next_enabled = isset($_POST['bil_season_year_next_enabled']) ? 1 : 0;

            update_option(BIL_OPT_CLUB_NAME, $club_name);
            update_option(BIL_OPT_CLUB_LOGO_URL, $logo_url);
            update_option(BIL_OPT_SEASON_YEAR_CURRENT, $season_year);
            update_option(BIL_OPT_SEASON_YEAR_NEXT_ENABLED, $next_enabled);

            $notice = '<div class="notice notice-success is-dismissible"><p>Innstillinger lagret.</p></div>';
        }
    }

    $club_name = get_option(BIL_OPT_CLUB_NAME, $defaults[BIL_OPT_CLUB_NAME]);
    $club_logo_url = get_option(BIL_OPT_CLUB_LOGO_URL, $defaults[BIL_OPT_CLUB_LOGO_URL]);
    $season_year_current = get_option(BIL_OPT_SEASON_YEAR_CURRENT, $defaults[BIL_OPT_SEASON_YEAR_CURRENT]);
    $season_year_current = is_numeric($season_year_current) ? (int) $season_year_current : $defaults[BIL_OPT_SEASON_YEAR_CURRENT];
    $season_year_next_enabled = (int) get_option(BIL_OPT_SEASON_YEAR_NEXT_ENABLED, $defaults[BIL_OPT_SEASON_YEAR_NEXT_ENABLED]) === 1;

    $start_year = $current_year - 1;
    $end_year = $current_year + 3;

    echo '<div class="wrap">';
    echo '<h1>Innstillinger</h1>';
    echo $notice;
    echo '<form method="post">';
    wp_nonce_field('bil_wp_save_settings', 'bil_wp_settings_nonce');
    echo '<table class="form-table" role="presentation">';

    echo '<tr>';
    echo '<th scope="row"><label for="bil_club_name">Klubbnavn</label></th>';
    echo '<td><input name="bil_club_name" id="bil_club_name" type="text" class="regular-text" value="' . esc_attr((string) $club_name) . '"></td>';
    echo '</tr>';

    echo '<tr>';
    echo '<th scope="row"><label for="bil_club_logo_url">Logo URL</label></th>';
    echo '<td>';
    echo '<input name="bil_club_logo_url" id="bil_club_logo_url" type="text" class="regular-text" value="' . esc_attr((string) $club_logo_url) . '">';
    if (!empty($club_logo_url)) {
        echo '<div style="margin-top: 10px;">';
        echo '<img src="' . esc_url($club_logo_url) . '" alt="" style="max-width: 180px; height: auto;">';
        echo '</div>';
    }
    echo '</td>';
    echo '</tr>';

    echo '<tr>';
    echo '<th scope="row"><label for="bil_season_year_current">Inneværende sesongår</label></th>';
    echo '<td>';
    echo '<select name="bil_season_year_current" id="bil_season_year_current">';
    for ($year = $start_year; $year <= $end_year; $year++) {
        printf(
            '<option value="%1$d" %2$s>%1$d</option>',
            (int) $year,
            selected($season_year_current, $year, false)
        );
    }
    echo '</select>';
    echo '</td>';
    echo '</tr>';

    echo '<tr>';
    echo '<th scope="row">Aktiver forhåndssalg for neste sesong</th>';
    echo '<td>';
    echo '<label for="bil_season_year_next_enabled">';
    echo '<input name="bil_season_year_next_enabled" id="bil_season_year_next_enabled" type="checkbox" value="1" ' . checked($season_year_next_enabled, true, false) . '>';
    echo ' Aktiver forhåndssalg';
    echo '</label>';
    echo '<p class="description">Når aktivert vises også neste sesong i sesongvalget på Sesongkort.</p>';
    echo '</td>';
    echo '</tr>';

    echo '</table>';
    echo '<p class="submit"><input type="submit" name="bil_settings_submit" id="submit" class="button button-primary" value="Lagre endringer"></p>';
    echo '</form>';
    echo '</div>';
}

}
