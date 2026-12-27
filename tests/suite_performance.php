<?php
/**
 * suite_performance.php — regression guards for the admin performance pass.
 * FUNCTIONAL: real renders/DB rows, not just source-string assertions.
 * Run: wp --path="<site>/app/public" eval-file tests/suite_performance.php
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$orig_uid = get_current_user_id();
$cleanup_users = [];
$cleanup_posts = [];

/* --- 1) agencies_page() must NOT write on a plain GET ----------------------- */
$admin_uid = wp_insert_user([
    'user_login'   => 'tap_perf_' . $sfx,
    'user_pass'    => tap_t_unique_pass(),
    'user_email'   => 'tap_perf_' . $sfx . '@example.test',
    'role'         => 'administrator',
    'display_name' => 'TAP Perf Admin',
]);
tap_t_assert(!is_wp_error($admin_uid) && $admin_uid > 0, 'fixture admin created');
if (!is_wp_error($admin_uid)) { $cleanup_users[] = (int) $admin_uid; }

$agency_post = wp_insert_post([
    'post_type'   => 'tap_agency',
    'post_status' => 'publish',
    'post_title'  => 'PERF-OLD-' . $sfx,
]);
tap_t_assert((int) $agency_post > 0, 'fixture agency post created');
if ((int) $agency_post > 0) {
    $cleanup_posts[] = (int) $agency_post;
    update_post_meta($agency_post, '_tap_agency_user_id', (int) $admin_uid);
    $wpdb->insert($wpdb->prefix . 'tap_agencies', [
        'name'     => 'PERF-OLD-' . $sfx,
        'slug'     => 'perf-old-' . $sfx,
        'user_id'  => (int) $admin_uid,
        'is_active'=> 1,
    ]);
    $row_id = (int) $wpdb->insert_id;
    tap_t_assert($row_id > 0, 'fixture registry row created');

    // Drift: post title changed but registry still has the old value.
    wp_update_post(['ID' => $agency_post, 'post_title' => 'PERF-NEW-' . $sfx]);
    wp_set_current_user((int) $admin_uid);
    ob_start();
    TAP_Dashboard_Content::agencies_page();
    ob_end_clean();
    $name_after_get = $wpdb->get_var($wpdb->prepare(
        "SELECT name FROM {$wpdb->prefix}tap_agencies WHERE id = %d", $row_id
    ));
    tap_t_assert('PERF-OLD-' . $sfx === $name_after_get, 'rendering the agencies page does not sync the registry on GET');

    // The cron/mutation path must still do the reconciliation.
    TAP_Dashboard_Content::sync_agency_registry();
    $name_after_sync = $wpdb->get_var($wpdb->prepare(
        "SELECT name FROM {$wpdb->prefix}tap_agencies WHERE id = %d", $row_id
    ));
    tap_t_assert('PERF-NEW-' . $sfx === $name_after_sync, 'explicit sync still reconciles the registry');

    $wpdb->delete($wpdb->prefix . 'tap_agencies', ['id' => $row_id]);
}

tap_t_assert(
    false !== has_action('tap_agency_registry_hook', ['TAP_Dashboard_Content', 'sync_agency_registry']),
    'registry sync is scheduled via cron hook'
);

/* --- 2) Chart.js: single footer handle, no raw <script src> in body ---------- */
do_action('wp_enqueue_scripts');
$chart_user = get_users(['role' => 'tap_agency_admin', 'number' => 1, 'fields' => 'ids']);
if ($chart_user) {
    wp_set_current_user((int) $chart_user[0]);
    $_GET['seccion'] = 'bo-finances';
    $chart_html = TAP_Front_Dash::render([]);
    unset($_GET['seccion']);
    tap_t_assert(false === strpos($chart_html, 'chart.umd.min.js'), 'agency panels do not inject raw Chart.js script tags');
    $chart = wp_scripts()->registered['tap-chart'] ?? null;
    tap_t_assert($chart && 1 === (int) ($chart->extra['group'] ?? 0), 'Chart.js is registered for the footer');
    tap_t_assert((bool) wp_scripts()->get_data('tap-chart', 'after'), 'chart initializer is attached as inline script');
    wp_set_current_user($orig_uid);
}

/* --- 3) email log retention -------------------------------------------------- */
$log_table = $wpdb->prefix . 'tap_email_log';
$old_id = 0;
$new_id = 0;
$wpdb->insert($log_table, [
    'template_key' => 'tap_perf_old', 'recipient' => 'perf@example.test',
    'subject' => 'old', 'status' => 'sent', 'sent_at' => gmdate('Y-m-d H:i:s', strtotime('-120 days')),
]);
$old_id = (int) $wpdb->insert_id;
$wpdb->insert($log_table, [
    'template_key' => 'tap_perf_new', 'recipient' => 'perf@example.test',
    'subject' => 'new', 'status' => 'sent', 'sent_at' => current_time('mysql'),
]);
$new_id = (int) $wpdb->insert_id;
$deleted = TAP_Email_Templates::prune_log(60);
tap_t_assert($deleted > 0, 'prune_log deletes rows older than the retention window');
tap_t_assert(!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$log_table} WHERE id = %d", $old_id)), 'old email-log row removed');
tap_t_assert((bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$log_table} WHERE id = %d", $new_id)), 'recent email-log row kept');
tap_t_assert(false !== has_action('tap_data_retention_hook'), 'daily data-retention hook is registered');

/* --- 4) map transient purge -------------------------------------------------- */
set_transient('tap_map_data_v9_tap_perf', ['x' => 1], HOUR_IN_SECONDS);
set_transient('tap_services_map_data_v3_tap_perf', ['x' => 1], HOUR_IN_SECONDS);
$ver_before = (int) get_option('tap_map_cache_version', 1);
TAP_Destination_Spots::clear_map_cache();
tap_t_assert((int) get_option('tap_map_cache_version', 1) > $ver_before, 'clearing map cache bumps the version');
tap_t_assert(false === get_transient('tap_map_data_v9_tap_perf'), 'old map transient purged on invalidation');
tap_t_assert(false === get_transient('tap_services_map_data_v3_tap_perf'), 'old services-map transient purged on invalidation');
tap_t_assert(false !== has_action('tap_data_retention_hook'), 'transient sweep shares the daily retention hook');

/* --- 5) cohort retention keeps its shape with one query --------------------- */
$cohort_client = 990000 + wp_rand(1, 9999);
$cohort_ids = [];
$cohort_month = gmdate('Y-m', strtotime('first day of 3 months ago'));
$return_month = gmdate('Y-m', strtotime('first day of 2 months ago'));
$cohort_ids[] = tap_t_seed_booking([
    'booking_code' => 'PERF-COH-' . $sfx,
    'client_id'    => $cohort_client,
    'created_at'   => gmdate('Y-m-d H:i:s', strtotime('first day of 3 months ago')),
]);
$cohort_ids[] = tap_t_seed_booking([
    'booking_code' => 'PERF-COH2-' . $sfx,
    'client_id'    => $cohort_client,
    'created_at'   => gmdate('Y-m-d H:i:s', strtotime('first day of 2 months ago')),
]);
$cohorts = TAP_Analytics::cohort_retention(6);
$mine = null;
foreach ($cohorts as $c) {
    if ($c['cohort'] === $cohort_month) { $mine = $c; break; }
}
tap_t_assert($mine && $mine['size'] >= 1, 'cohort retention finds the seeded client');
tap_t_assert($mine && 5 === count($mine['returns']), 'cohort returns keeps the fixed months-1 key map');
tap_t_assert($mine && ($mine['returns'][$return_month] ?? 0) >= 1, 'returning client is counted in the next month');

/* --- 6) rating priming: one query, correct stats from cache ------------------ */
$rating_post = wp_insert_post([
    'post_type'   => 'tap_tour',
    'post_status' => 'publish',
    'post_title'  => 'TAP rating perf ' . $sfx,
]);
if ((int) $rating_post > 0) {
    $cleanup_posts[] = (int) $rating_post;
    wp_cache_delete('tap_rating_tap_tour_' . (int) $rating_post, 'tap_ratings');
    $wpdb->insert($wpdb->prefix . 'tap_reviews', [
        'service_type' => 'tap_tour', 'service_id' => (int) $rating_post,
        'user_id' => (int) $admin_uid, 'rating' => 4.0, 'is_approved' => 1,
    ]);
    $review_id = (int) $wpdb->insert_id;
    TAP_API::prime_rating_stats([['tap_tour', (int) $rating_post]]);
    $stats = TAP_API::get_rating_stats('tap_tour', (int) $rating_post);
    tap_t_assert(abs((float) $stats['avg'] - 4.0) < 0.01, 'primed rating stats return the real average');
    tap_t_assert(1 === (int) $stats['count'], 'primed rating stats return the real count');
    tap_t_assert(false !== wp_cache_get('tap_rating_tap_tour_' . (int) $rating_post, 'tap_ratings'), 'ratings are cached for the request');
    $wpdb->delete($wpdb->prefix . 'tap_reviews', ['id' => $review_id]);
    wp_cache_delete('tap_rating_tap_tour_' . (int) $rating_post, 'tap_ratings');
}

/* --- 6b) archive hot path: bulk rooms, no live geocoding, 1-query ratings --- */
$acc_perf = wp_insert_post([
    'post_type'   => 'tap_accommodation',
    'post_status' => 'publish',
    'post_title'  => 'TAP acc perf ' . $sfx,
]);
if ((int) $acc_perf > 0) {
    $cleanup_posts[] = (int) $acc_perf;
    update_post_meta($acc_perf, '_tap_acc_city', 'San Jose');
    update_post_meta($acc_perf, '_tap_acc_country', 'Costa Rica');
    delete_post_meta($acc_perf, '_tap_acc_lat');
    delete_post_meta($acc_perf, '_tap_acc_lng');
    delete_post_meta($acc_perf, '_tap_acc_geocoded');

    $room_a = wp_insert_post(['post_type' => 'tap_room', 'post_status' => 'publish', 'post_title' => 'Perf room A ' . $sfx, 'menu_order' => 1]);
    $room_b = wp_insert_post(['post_type' => 'tap_room', 'post_status' => 'publish', 'post_title' => 'Perf room B ' . $sfx, 'menu_order' => 2]);
    foreach ([$room_a, $room_b] as $rid) {
        if ((int) $rid > 0) {
            $cleanup_posts[] = (int) $rid;
            update_post_meta($rid, '_tap_room_accommodation_id', (int) $acc_perf);
        }
    }

    $bulk = TAP_Post_Types::get_accommodation_rooms_bulk([(int) $acc_perf]);
    tap_t_assert(isset($bulk[(int) $acc_perf]) && 2 === count($bulk[(int) $acc_perf]), 'bulk rooms returns every room of the accommodation');
    tap_t_assert($bulk[(int) $acc_perf] == TAP_Post_Types::get_accommodation_rooms((int) $acc_perf), 'bulk rooms matches the per-accommodation helper');

    $http_called = false;
    $block_http = function () use (&$http_called) { $http_called = true; return new WP_Error('blocked', 'blocked'); };
    add_filter('pre_http_request', $block_http);
    $coords = TAP_Post_Types::get_accommodation_coords((int) $acc_perf, false);
    remove_filter('pre_http_request', $block_http);
    tap_t_assert([null, null] === $coords, 'archive coordinate lookup returns no coords instead of guessing');
    tap_t_assert(false === $http_called, 'archive coordinate lookup never geocodes over HTTP');

    $rating_key = 'tap_rating_tap_tour_' . (int) $rating_post;
    wp_cache_delete($rating_key, 'tap_ratings');
    $q0 = $wpdb->num_queries;
    TAP_API::get_rating_stats('tap_tour', (int) $rating_post);
    tap_t_assert(1 === ($wpdb->num_queries - $q0), 'cold rating stats cost exactly one query');
    wp_cache_delete($rating_key, 'tap_ratings');
}

/* --- 7) Spanish admin + mobile layout -------------------------------------- */
$plugin_dir = defined('TAP_PLUGIN_DIR') ? TAP_PLUGIN_DIR : (ABSPATH . 'wp-content/plugins/travel-agency-platform/');

$agency_user = get_users(['role' => 'tap_agency_admin', 'number' => 1, 'fields' => 'ids']);
if ($agency_user) {
    wp_set_current_user((int) $agency_user[0]);
    $_GET['seccion'] = 'bo-operations';
    $ops_html = TAP_Front_Dash::render([]);
    unset($_GET['seccion']);
    tap_t_assert(false !== strpos($ops_html, 'Error de red'), 'agency operations error message is in Spanish');
    tap_t_assert(false === strpos($ops_html, 'Network error'), 'no raw English network error remains');
}

wp_set_current_user((int) $admin_uid);
ob_start();
TAP_Dashboard_Insights::reports_page();
$reports_html = ob_get_clean();
tap_t_assert(false !== strpos($reports_html, 'Tarifas de reserva'), 'reports header uses the translated Booking fees label');
tap_t_assert(false === strpos($reports_html, '>Booking fees<'), 'no raw English Booking fees header remains');

$pricing_css = (string) file_get_contents($plugin_dir . 'assets/css/admin-pricing.css');
tap_t_assert(false !== strpos($pricing_css, '@media (max-width: 640px)'), 'pricing dialog has a mobile breakpoint');
tap_t_assert(false !== strpos($pricing_css, 'min-width: 0'), 'pricing dialog drops the fixed 420px minimum on mobile');
$dash_css = (string) file_get_contents($plugin_dir . 'assets/css/dashboard.css');
$dash_js  = (string) file_get_contents($plugin_dir . 'assets/js/dashboard.js');
tap_t_assert(false !== strpos($dash_css, 'bottom: 12px'), 'onboarding tooltip docks to the bottom on mobile');
tap_t_assert(false !== strpos($dash_js, 'window.innerWidth - tipWidth'), 'onboarding tooltip is clamped to the viewport');
tap_t_assert(file_exists($plugin_dir . 'assets/css/agency-profile.css') && file_exists($plugin_dir . 'assets/js/agency-profile.js'), 'agency profile assets are external files');

/* --- 8) [tap_help_article] renders (was registered with no callback) -------- */
$help_post = wp_insert_post([
    'post_type'   => 'tap_help',
    'post_status' => 'publish',
    'post_title'  => 'PERF Help ' . $sfx,
    'post_content'=> 'Contenido de prueba del artículo.',
]);
if ((int) $help_post > 0) {
    $cleanup_posts[] = (int) $help_post;
    $article_html = do_shortcode('[tap_help_article id="' . (int) $help_post . '"]');
    tap_t_assert(false !== strpos($article_html, 'PERF Help ' . $sfx), 'tap_help_article renders the article by id');
    tap_t_assert(false !== strpos($article_html, 'Volver al centro de soporte'), 'article includes the translated back link');
    $missing_html = do_shortcode('[tap_help_article slug="no-existe-' . $sfx . '"]');
    tap_t_assert(false !== strpos($missing_html, 'Artículo no encontrado.'), 'unknown article shows a translated empty state');
    wp_delete_post($help_post, true);
    $cleanup_posts = array_diff($cleanup_posts, [(int) $help_post]);
}

/* --- 9) public query bounds ------------------------------------------------- */
// REST agency directory accepts pagination and caps the page size.
$perf_ag = wp_insert_post([
    'post_type'   => 'tap_agency',
    'post_status' => 'publish',
    'post_title'  => 'PERF Agency ' . $sfx,
]);
if ((int) $perf_ag > 0) {
    $cleanup_posts[] = (int) $perf_ag;
    update_post_meta($perf_ag, '_tap_agency_verified', '1');
    update_post_meta($perf_ag, TAP_Approval::STATUS_META, TAP_Approval::APPROVED);
}
for ($i = 2; $i <= 3; $i++) {
    $extra_ag = wp_insert_post([
        'post_type'   => 'tap_agency',
        'post_status' => 'publish',
        'post_title'  => 'PERF Agency ' . $i . ' ' . $sfx,
    ]);
    if ((int) $extra_ag > 0) {
        $cleanup_posts[] = (int) $extra_ag;
        update_post_meta($extra_ag, '_tap_agency_verified', '1');
        update_post_meta($extra_ag, TAP_Approval::STATUS_META, TAP_Approval::APPROVED);
    }
}
$ag_resp = tap_t_rest('GET', '/tap/v1/agencies', ['per_page' => 1, 'page' => 1]);
$ag_data = tap_t_rest_data($ag_resp);
tap_t_assert(is_array($ag_data) && count($ag_data) <= 1, 'agencies REST honors per_page and stays bounded');

$ag_options = TAP_API::agency_options();
tap_t_assert(is_array($ag_options) && isset($ag_options[(int) $perf_ag]) && 'PERF Agency ' . $sfx === $ag_options[(int) $perf_ag], 'agency_options caches lightweight id=>title map');
$agency_cap_cb = static function () { return 2; };
add_filter('tap_agencies_max_limit', $agency_cap_cb);
$dir_html = do_shortcode('[tap_agencies limit="50"]');
remove_filter('tap_agencies_max_limit', $agency_cap_cb);
tap_t_assert(2 === substr_count($dir_html, 'class="tap-agency-card"'), 'agencies directory clamps limit and renders a bounded page');
tap_t_assert(false !== strpos($dir_html, 'tap-agencies-pagination'), 'agencies directory paginates when more agencies exist');

// display_price: lowest positive room price with a single aggregate query.
$perf_acc = wp_insert_post([
    'post_type'   => 'tap_accommodation',
    'post_status' => 'publish',
    'post_title'  => 'PERF Accommodation ' . $sfx,
]);
$perf_room_a = wp_insert_post(['post_type' => 'tap_room', 'post_status' => 'publish', 'post_title' => 'PERF Room A ' . $sfx]);
$perf_room_b = wp_insert_post(['post_type' => 'tap_room', 'post_status' => 'publish', 'post_title' => 'PERF Room B ' . $sfx]);
if ((int) $perf_acc > 0 && (int) $perf_room_a > 0 && (int) $perf_room_b > 0) {
    $cleanup_posts[] = (int) $perf_acc;
    $cleanup_posts[] = (int) $perf_room_a;
    $cleanup_posts[] = (int) $perf_room_b;
    update_post_meta($perf_acc, '_tap_acc_price_per_night', '99');
    update_post_meta($perf_room_a, '_tap_room_accommodation_id', (string) $perf_acc);
    update_post_meta($perf_room_a, '_tap_room_price_per_night', '120');
    update_post_meta($perf_room_b, '_tap_room_accommodation_id', (string) $perf_acc);
    update_post_meta($perf_room_b, '_tap_room_price_per_night', '80');
    tap_t_assert(abs(80.0 - (float) TAP_API::display_price((int) $perf_acc, 'tap_accommodation')) < 0.01, 'display_price finds the lowest positive room price');
}

// Agency profile renders a bounded slice per type but reports the real total.
$prof_ag = wp_insert_post([
    'post_type'   => 'tap_agency',
    'post_status' => 'publish',
    'post_title'  => 'PERF Profile Agency ' . $sfx,
]);
if ((int) $prof_ag > 0) {
    $cleanup_posts[] = (int) $prof_ag;
    for ($i = 1; $i <= 3; $i++) {
        $pt = wp_insert_post([
            'post_type'   => 'tap_tour',
            'post_status' => 'publish',
            'post_title'  => 'PERF Profile Tour ' . $i . ' ' . $sfx,
        ]);
        if ((int) $pt > 0) {
            $cleanup_posts[] = (int) $pt;
            update_post_meta($pt, '_tap_tour_agency_id', (int) $prof_ag);
        }
    }
    $limit_cb = static function () { return 2; };
    add_filter('tap_agency_profile_services_limit', $limit_cb);
    $prof_html = do_shortcode('[tap_agency_profile id="' . (int) $prof_ag . '"]');
    remove_filter('tap_agency_profile_services_limit', $limit_cb);
    tap_t_assert(2 === substr_count($prof_html, 'class="tap-agency-service-card"'), 'agency profile caps rendered services per type');
    tap_t_assert(false !== strpos($prof_html, '<span class="tap-agency-service-group-count">(3)</span>'), 'agency profile group count reports the real total');
}

// Destination spot service groups: bounded preview + exact found_posts total.
$spot_term = wp_insert_term('PERF Spot Term ' . $sfx, 'tap_location');
$spot_term_id = is_wp_error($spot_term) ? 0 : (int) $spot_term['term_id'];
if ($spot_term_id) {
    $perf_spot = wp_insert_post([
        'post_type'   => 'tap_spot',
        'post_status' => 'publish',
        'post_title'  => 'PERF Spot ' . $sfx,
    ]);
    if ((int) $perf_spot > 0) {
        $cleanup_posts[] = (int) $perf_spot;
        TAP_Destination_Spots::set_location_term((int) $perf_spot, $spot_term_id);
        for ($i = 1; $i <= 3; $i++) {
            $spot_svc = wp_insert_post([
                'post_type'   => 'tap_tour',
                'post_status' => 'publish',
                'post_title'  => 'PERF Spot Tour ' . $i . ' ' . $sfx,
            ]);
            if ((int) $spot_svc > 0) {
                $cleanup_posts[] = (int) $spot_svc;
                wp_set_object_terms((int) $spot_svc, [$spot_term_id], 'tap_location');
            }
        }
        $spot_services = TAP_Destination_Spots::services_for_spot((int) $perf_spot, 2);
        $spot_group = $spot_services['groups']['tap_tour'] ?? null;
        tap_t_assert($spot_group && 3 === (int) $spot_group['total'] && 2 === count($spot_group['posts']), 'services_for_spot bounds preview posts and keeps the exact total');
    }
    wp_delete_term($spot_term_id, 'tap_location');
}

// Map data honors the safety cap filter.
$map_cap_cb = static function () { return 1; };
add_filter('tap_map_max_spots', $map_cap_cb);
TAP_Destination_Spots::clear_map_cache();
$capped_map = TAP_Destination_Spots::map_data();
remove_filter('tap_map_max_spots', $map_cap_cb);
TAP_Destination_Spots::clear_map_cache();
tap_t_assert(is_array($capped_map) && count($capped_map) <= 1, 'map_data honors the max spots safety cap');

// Unknown referral codes no longer scan/write every agency.
$ref_ag = wp_insert_post([
    'post_type'   => 'tap_agency',
    'post_status' => 'publish',
    'post_title'  => 'PERF Referral Agency ' . $sfx,
]);
if ((int) $ref_ag > 0) {
    $cleanup_posts[] = (int) $ref_ag;
    tap_t_assert(0 === TAP_Referrals::agency_by_code('ZZZZ' . strtoupper($sfx)), 'unknown referral code resolves to 0');
    tap_t_assert('' === (string) get_post_meta((int) $ref_ag, '_tap_agency_referral_code', true), 'unknown referral lookup does not write codes across agencies');
}

/* --- cleanup ---------------------------------------------------------------- */
tap_t_cleanup_bookings($cohort_ids);
$wpdb->delete($log_table, ['id' => $old_id]);
$wpdb->delete($log_table, ['id' => $new_id]);
delete_transient('tap_map_data_v9_tap_perf');
delete_transient('tap_services_map_data_v3_tap_perf');
wp_set_current_user($orig_uid);
foreach ($cleanup_posts as $pid) { wp_delete_post($pid, true); }
foreach ($cleanup_users as $uid) { wp_delete_user($uid); }

// --- public performance snapshots (real measurement, opt-in) -----------------
$perf_src = (string) file_get_contents(WP_PLUGIN_DIR . '/travel-agency-platform/includes/class-perf-budget.php');
tap_t_assert(false !== strpos($perf_src, 'public_snapshots'), 'performance profiler supports public pages');
tap_t_assert(false !== strpos($perf_src, 'tap_public_perf'), 'public snapshots are persisted');
tap_t_assert(false !== strpos($perf_src, "apply_filters('tap_perf_record_public'"), 'public snapshots are opt-in (no DB write on every public request)');
$snaps = TAP_Perf_Budget::public_snapshots();
tap_t_assert(is_array($snaps), 'public snapshots are readable');

tap_t_finish();
