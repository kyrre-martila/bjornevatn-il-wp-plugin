<?php
// Real WordPress, disposable local DB. No fake WP APIs or production requests.
$path = getenv('WP_PATH') ?: '/tmp/bil-wordpress';
if (!is_file($path . '/wp-load.php')) {
    throw new RuntimeException('Run bash tools/setup-wp.sh first.');
}
$_SERVER['HTTP_HOST'] = 'bil.test';
$_SERVER['REQUEST_METHOD'] = 'GET';
define('WP_USE_THEMES', false);
require $path . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once dirname(__DIR__) . '/bjornevatn-il-wp-plugin.php';
BIL_WP_Plugin::boot();
add_filter('wp_die_handler', static fn () => static function ($message, $title = '', $args = []) {
    throw new RuntimeException(strip_tags((string) $message), (int) ($args['response'] ?? 500));
});
