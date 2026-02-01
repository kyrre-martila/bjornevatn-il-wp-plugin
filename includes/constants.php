<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * CPT-er
 */
define('BIL_CPT_TICKET', 'billett');
define('BIL_CPT_MATCH_SALE', 'billettsalg_kamp');

/**
 * Ticket meta
 */
define('BIL_META_OWNER_NAME', 'eier_navn');
define('BIL_META_CODE', 'unik_kode');
define('BIL_META_TYPE', 'billett_type');
define('BIL_META_ORDER_ID', 'ordre_id');
define('BIL_META_PRODUCT_ID', 'produkt_id');
define('BIL_META_PDF_GENERATED', 'pdf_generert');
define('BIL_META_PDF_ATTACHMENT_ID', 'pdf_attachment_id');
define('BIL_META_SEASON_YEAR', 'sesong_aar');
define('BIL_META_MATCH_SALE_ID', 'billettsalg_kamp_id');

/**
 * Match sale meta
 */
define('BIL_META_MS_TIME', 'billettsalg_tidspunkt');
define('BIL_META_MS_PLACE', 'billettsalg_sted');
define('BIL_META_MS_HOME', 'billettsalg_hjemmelag');
define('BIL_META_MS_AWAY', 'billettsalg_motstander');
define('BIL_META_MS_SRC_MATCH_ID', 'fotballkamp_id');

/**
 * Plugin options
 */
define('BIL_OPT_SEASON_PRODUCT_ID', 'bil_product_season_id');
define('BIL_OPT_MATCH_PRODUCT_ID', 'bil_product_match_id');
define('BIL_OPT_CLUB_NAME', 'bil_club_name');
define('BIL_OPT_CLUB_LOGO_URL', 'bil_club_logo_url');
define('BIL_OPT_SEASON_YEAR_CURRENT', 'bil_season_year_current');
define('BIL_OPT_SEASON_YEAR_NEXT_ENABLED', 'bil_season_year_next_enabled');
