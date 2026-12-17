<?php
/**
 * suite_discovery.php — public directory, map cache and featured guards.
 * FUNCTIONAL: real REST output and real hook registration.
 * Run: wp --path="<site>/app/public" eval-file tests/suite_discovery.php
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$cleanup_posts = [];
$plugin = defined('TAP_PLUGIN_DIR') ? TAP_PLUGIN_DIR : ABSPATH . 'wp-content/plugins/travel-agency-platform/';

/* --- 1) REST agencies includes legacy approved agencies ---------------------- */
$legacy = wp_insert_post([
    'post_type' => 'tap_agency', 'post_status' => 'publish',
    'post_title' => 'TAP legacy agency ' . $sfx,
]);
if ((int) $legacy > 0) {
    $cleanup_posts[] = (int) $legacy;
    update_post_meta($legacy, '_tap_agency_verified', '1');
    update_post_meta($legacy, TAP_Approval::STATUS_META, TAP_Approval::APPROVED);
    // Deliberately DO NOT set ACTIVE_META: that was the bug.
    delete_post_meta($legacy, TAP_Approval::ACTIVE_META);

    if (!did_action('rest_api_init')) { do_action('rest_api_init'); }
    $resp = tap_t_rest('GET', '/tap/v1/agencies');
    $data = tap_t_rest_data($resp);
    $ids = array_map(static function ($a) { return (int) ($a['id'] ?? 0); }, (array) $data);
    tap_t_assert(in_array((int) $legacy, $ids, true), 'legacy agency without ACTIVE_META appears in REST directory');
}

/* --- 2) map cache purged on approval changes -------------------------------- */
tap_t_assert(false !== has_action('tap_agency_approved', ['TAP_Destination_Spots', 'clear_map_cache']), 'map cache purged when an agency is approved');
tap_t_assert(false !== has_action('tap_agency_rejected', ['TAP_Destination_Spots', 'clear_map_cache']), 'map cache purged when an agency is rejected');

/* --- 3) Leaflet CSS is enqueued before the shortcode renders ---------------- */
$main_src = (string) file_get_contents($plugin . 'travel-agency-platform.php');
$search_src = (string) file_get_contents($plugin . 'includes/class-shortcode-search.php');
tap_t_assert(false !== strpos($main_src, "strpos((string) \$post->post_content, 'tap_destinations_map')"), 'Leaflet CSS is enqueued in wp_enqueue_scripts');
tap_t_assert(false === strpos($search_src, "wp_enqueue_style('tap-leaflet'"), 'map shortcode no longer enqueues CSS too late');

/* --- 4) featured shortcode honours promotion expiry ------------------------- */
tap_t_assert(false !== strpos($search_src, 'TAP_Promotions::featured_ids($types)'), 'featured shortcode uses the expiry-aware promotion helper');

/* --- 5) archive search actually filters -------------------------------------- */
$match_title = 'TAP ARCHIVO MATCH ' . $sfx;
$other_title = 'TAP ARCHIVO OTHER ' . $sfx;
foreach ([$match_title, $other_title] as $title) {
    $p = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => $title]);
    update_post_meta($p, '_tap_tour_is_active', '1');
    $cleanup_posts[] = (int) $p;
}
$_GET['s'] = 'ARCHIVO MATCH';
$archive_html = TAP_Shortcode_Search::services_list(['type' => 'tap_tour', 'limit' => 12]);
unset($_GET['s']);
tap_t_assert(false !== strpos($archive_html, $match_title), 'archive search includes the matching service');
tap_t_assert(false === strpos($archive_html, $other_title), 'archive search excludes non-matching services');

/* --- 5b) search result cache is versioned and invalidated on new posts ------ */
$_GET = ['keyword' => 'ARCHIVO MATCH'];
$search_first = TAP_Shortcode_Search::search_results([]);
$search_second = TAP_Shortcode_Search::search_results([]);
tap_t_assert(false !== strpos($search_first, $match_title), 'search renders matching service on first call');
tap_t_assert(false !== strpos($search_second, $match_title), 'cached search renders matching service on repeat call');
tap_t_assert(false === strpos($search_second, $other_title), 'cached search keeps excluding non-matching services');
$late_title = 'TAP ARCHIVO LATE ' . $sfx;
$late_post = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => $late_title . ' ARCHIVO MATCH']);
update_post_meta($late_post, '_tap_tour_is_active', '1');
$cleanup_posts[] = (int) $late_post;
$search_third = TAP_Shortcode_Search::search_results([]);
unset($_GET['keyword']);
tap_t_assert(false !== strpos($search_third, $late_title), 'catalog change invalidates cached search IDs');

/* --- 6) search pagination, hold timer and a11y wiring ----------------------- */
$search_src = (string) file_get_contents($plugin . 'includes/class-shortcode-search.php');
$booking_src = (string) file_get_contents($plugin . 'includes/class-shortcode-booking.php');
$ajax_pub_src = (string) file_get_contents($plugin . 'includes/class-ajax-public.php');
$public_js = (string) file_get_contents($plugin . 'assets/js/public.js');
tap_t_assert(false === strpos($search_src, "intval(\$atts['per_page']) * count(\$types)"), 'search no longer caps results at a hard-coded page size');
tap_t_assert(false !== strpos($search_src, 'paginate_links('), 'search renders pagination links');
tap_t_assert(false !== strpos($search_src, '-listbox'), 'autocomplete listbox id is unique per form');
tap_t_assert(false !== strpos($search_src, "class=\"tap-card-carousel-slide\" aria-label="), 'carousel links have an accessible name');
tap_t_assert(false !== strpos($booking_src, 'TAP_Booking::payment_seconds_left($booking)'), 'hold timer uses the booking payment deadline');
tap_t_assert(false !== strpos($booking_src, 'data-seconds-left'), 'hold timer gets a server-computed deadline');
tap_t_assert(false !== strpos($ajax_pub_src, 'TAP_Approval::exclude_from_query($acc_args'), 'autocomplete respects agency approval');

/* --- cleanup ----------------------------------------------------------------- */
foreach ($cleanup_posts as $pid) { wp_delete_post($pid, true); }
tap_t_finish();
