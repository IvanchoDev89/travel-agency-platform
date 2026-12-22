<?php
/**
 * Sync the /preguntas-frecuentes/ page body from tools/faq-page-content.php.
 *
 * Usage:
 *   wp --path=<wordpress> eval-file tools/sync-faq-page.php
 *   TAP_FAQ_DRY_RUN=1 wp --path=<wordpress> eval-file tools/sync-faq-page.php
 */
if (!defined('ABSPATH') || !function_exists('wp_update_post')) {
    fwrite(STDERR, "Run this through WP-CLI: wp eval-file tools/sync-faq-page.php\n");
    return;
}

$tap_dry_run = (bool) getenv('TAP_FAQ_DRY_RUN');
$tap_page = get_page_by_path('preguntas-frecuentes');
if (!$tap_page instanceof WP_Post) {
    echo "page not found: preguntas-frecuentes\n";
    return;
}

$tap_html = require __DIR__ . '/faq-page-content.php';
if ($tap_page->post_content === $tap_html) {
    echo "[faq] unchanged (#{$tap_page->ID})\n";
    return;
}

echo ($tap_dry_run ? '[dry-run] ' : '') . "update: preguntas-frecuentes (#{$tap_page->ID}, " . strlen($tap_html) . " bytes)\n";
if ($tap_dry_run) {
    return;
}

$tap_admin = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ids']);
if ($tap_admin) {
    wp_set_current_user((int) $tap_admin[0]);
}
$tap_res = wp_update_post(['ID' => $tap_page->ID, 'post_content' => $tap_html], true);
echo is_wp_error($tap_res) ? ('[faq] error: ' . $tap_res->get_error_message() . "\n") : "[faq] updated\n";
