<?php
/**
 * suite_security_hardening.php — audit hardening regressions (F-01..F-12).
 * FUNCTIONAL: core REST visibility, public meta whitelist, insurance
 * issuance, push ownership, lead IP handling, rate limits, forum likes,
 * invoice path containment and endpoint inventory completeness.
 * Run: wp --path="<site>/app/public" eval-file tests/suite_security_hardening.php
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$orig_uid = get_current_user_id();
$cleanup_posts = [];
$cleanup_bookings = [];
$cleanup_users = [];
$server_backup = [
    'REMOTE_ADDR' => $_SERVER['REMOTE_ADDR'] ?? null,
    'HTTP_HOST' => $_SERVER['HTTP_HOST'] ?? null,
    'HTTP_X_FORWARDED_FOR' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
];

/* --- 1) core CPT REST respects agency approval (F-01) ----------------------- */
$mk_agency_tour = static function ($status) use ($sfx, &$cleanup_posts) {
    $agency = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'SH Agency ' . $status . ' ' . $sfx]);
    if (!$agency || is_wp_error($agency)) {
        return [0, 0];
    }
    $cleanup_posts[] = (int) $agency;
    update_post_meta($agency, TAP_Approval::STATUS_META, $status);
    update_post_meta($agency, TAP_Approval::ACTIVE_META, $status === TAP_Approval::APPROVED ? '1' : '0');
    $tour = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => 'SH Tour ' . $status . ' ' . $sfx]);
    if (!$tour || is_wp_error($tour)) {
        return [$agency, 0];
    }
    $cleanup_posts[] = (int) $tour;
    update_post_meta($tour, '_tap_tour_agency_id', (int) $agency);
    update_post_meta($tour, '_tap_tour_is_active', '1');
    return [(int) $agency, (int) $tour];
};
list($pending_agency, $pending_tour) = $mk_agency_tour(TAP_Approval::PENDING);
list($approved_agency, $approved_tour) = $mk_agency_tour(TAP_Approval::APPROVED);
tap_t_assert($pending_tour > 0 && $approved_tour > 0, 'REST guard fixtures created');

$dispatch = static function ($method, $route) {
    $req = new WP_REST_Request($method, $route);
    $res = apply_filters('rest_pre_dispatch', null, new stdClass(), $req, new WP_REST_Server());
    return $res;
};
wp_set_current_user(0);
$res = $dispatch('GET', '/wp/v2/tap_tour/' . $pending_tour);
tap_t_assert(is_wp_error($res) && 404 === (int) $res->get_error_data()['status'], 'anonymous cannot read a pending agency tour via core REST');
$res = $dispatch('GET', '/wp/v2/tap_tour/' . $approved_tour);
tap_t_assert(null === $res, 'anonymous can read an approved agency tour via core REST');
$res = $dispatch('GET', '/wp/v2/tap_tour');
tap_t_assert(is_wp_error($res) && in_array((int) $res->get_error_data()['status'], [401, 403], true), 'anonymous cannot list the core tour collection');
$res = $dispatch('GET', '/wp/v2/tap_agency/' . $pending_agency);
tap_t_assert(is_wp_error($res) && 404 === (int) $res->get_error_data()['status'], 'anonymous cannot read a pending agency via core REST');
$admin = tap_t_make_admin();
if ($admin) {
    $cleanup_users[] = $admin;
    wp_set_current_user($admin);
    $res = $dispatch('GET', '/wp/v2/tap_tour/' . $pending_tour);
    tap_t_assert(null === $res, 'platform admin can read any post via core REST');
    wp_set_current_user(0);
}

/* --- 2) public service meta is allowlisted (F-02) --------------------------- */
$meta_fn = new ReflectionMethod('TAP_API', 'get_all_meta');
$meta_fn->setAccessible(true);
update_post_meta($approved_tour, '_tap_tour_capacity', 12);
update_post_meta($approved_tour, '_tap_tour_overbooking_pct', 25);
update_post_meta($approved_tour, '_tap_tour_commission_test', 99);
update_post_meta($approved_tour, '_tap_tour_supplier_cost', 42);
$pub_meta = $meta_fn->invoke(null, $approved_tour, '_tap_tour');
tap_t_assert(isset($pub_meta['capacity']), 'public meta includes descriptive fields');
tap_t_assert(!isset($pub_meta['overbooking_pct']), 'public meta hides overbooking internals');
tap_t_assert(!isset($pub_meta['commission_test']), 'public meta hides commission fields');
tap_t_assert(!isset($pub_meta['supplier_cost']), 'public meta hides supplier cost fields');

/* --- 3) insurance: quoted until paid, one policy per booking (F-03) -------- */
$owner = tap_t_make_subscriber();
if ($owner) {
    $cleanup_users[] = $owner;
}
$ins_booking = tap_t_seed_booking([
    'booking_code' => 'SH-INS-' . $sfx, 'client_id' => (int) $owner,
    'total_amount' => 100, 'commission_base' => 100, 'insurance_premium' => 5,
    'payment_status' => 'pending', 'status' => 'confirmed', 'agency_id' => 0,
]);
$cleanup_bookings[] = $ins_booking;
$ins_id = TAP_Travel_Insurance::issue($ins_booking, 'basic');
$row = TAP_Travel_Insurance::for_booking($ins_booking);
tap_t_assert($ins_id > 0 && $row && 'quoted' === $row->status, 'unpaid booking gets a quoted (not issued) policy');
$again_id = TAP_Travel_Insurance::issue($ins_booking, 'premium');
tap_t_assert((int) $again_id === (int) $ins_id, 'second issue returns the same policy (idempotent)');
$count_ins = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . TAP_Travel_Insurance::table() . ' WHERE booking_id = %d', $ins_booking));
tap_t_assert(1 === $count_ins, 'exactly one insurance row per booking');

wp_set_current_user((int) $owner);
$req = new WP_REST_Request('POST', '/tap/v1/insurance/issue');
$req->set_param('booking_id', $ins_booking);
$req->set_param('plan', 'basic');
$rest_res = TAP_Travel_Insurance::rest_issue($req);
tap_t_assert(is_wp_error($rest_res) && 'unpaid_booking' === $rest_res->get_error_code(), 'REST issue refuses an unpaid booking');
wp_set_current_user(0);

$wpdb->update($wpdb->prefix . 'tap_bookings', ['payment_status' => 'paid'], ['id' => $ins_booking]);
TAP_Travel_Insurance::on_payment_completed($ins_booking);
$row = TAP_Travel_Insurance::for_booking($ins_booking);
tap_t_assert($row && 'issued' === $row->status, 'policy activates when the booking is paid');
wp_set_current_user((int) $owner);
$req = new WP_REST_Request('POST', '/tap/v1/insurance/issue');
$req->set_param('booking_id', $ins_booking);
$req->set_param('plan', 'premium');
$rest_res = TAP_Travel_Insurance::rest_issue($req);
tap_t_assert(!is_wp_error($rest_res) && (int) ($rest_res->get_data()['id'] ?? 0) === (int) $ins_id, 'REST issue on a paid booking returns the same policy');
wp_set_current_user(0);
$wpdb->delete(TAP_Travel_Insurance::table(), ['booking_id' => $ins_booking]);

/* --- 4) push subscriptions are owner-bound (F-04) --------------------------- */
$user_a = tap_t_make_subscriber();
$user_b = tap_t_make_subscriber();
if ($user_a && $user_b) {
    $cleanup_users[] = $user_a;
    $cleanup_users[] = $user_b;
    $endpoint = 'https://www.google.com/tap-sh-test-' . $sfx;
    $wpdb->insert(TAP_Push::table(), [
        'user_id' => $user_a, 'endpoint' => $endpoint,
        'p256dh' => 'key-a', 'auth' => 'auth-a', 'user_agent' => '',
    ]);
    wp_set_current_user($user_b);
    $hijack = TAP_Push::subscribe($user_b, $endpoint, 'key-b', 'auth-b');
    tap_t_assert(0 === (int) $hijack, 'another user cannot hijack an endpoint subscription');
    $still_a = (int) $wpdb->get_var($wpdb->prepare('SELECT user_id FROM ' . TAP_Push::table() . ' WHERE endpoint = %s', $endpoint));
    tap_t_assert($still_a === (int) $user_a, 'endpoint stays bound to its owner');
    $req = new WP_REST_Request('POST', '/tap/v1/push/unsubscribe');
    $req->set_param('endpoint', $endpoint);
    $unsub_b = TAP_Push::rest_unsubscribe($req);
    tap_t_assert(false === ($unsub_b->get_data()['ok'] ?? true), 'another user cannot unsubscribe someone else endpoint');
    wp_set_current_user($user_a);
    $unsub_a = TAP_Push::rest_unsubscribe($req);
    tap_t_assert(true === ($unsub_a->get_data()['ok'] ?? false), 'owner can unsubscribe their endpoint');
    wp_set_current_user(0);
    $wpdb->delete(TAP_Push::table(), ['endpoint' => $endpoint]);
}

/* --- 5) lead client IP ignores spoofed forwarding headers (F-05) ------------ */
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.99';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$ip_fn = new ReflectionMethod('TAP_Leads', 'client_ip');
$ip_fn->setAccessible(true);
tap_t_assert('203.0.113.9' === $ip_fn->invoke(null), 'lead client_ip uses REMOTE_ADDR, not X-Forwarded-For');

/* --- 6) rate-limit key ignores Host; counting still works (F-08) ------------ */
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$_SERVER['HTTP_HOST'] = 'one.example.test';
$key_one = TAP_Rate_Limit::key('sh_test', 'x');
$_SERVER['HTTP_HOST'] = 'two.example.test';
$key_two = TAP_Rate_Limit::key('sh_test', 'x');
tap_t_assert($key_one === $key_two, 'rate-limit bucket does not rotate with the Host header');
delete_transient($key_one);
tap_t_assert(false === TAP_Rate_Limit::too_many('sh_test', 2, MINUTE_IN_SECONDS, 'x'), 'rate limit allows request 1');
tap_t_assert(false === TAP_Rate_Limit::too_many('sh_test', 2, MINUTE_IN_SECONDS, 'x'), 'rate limit allows request 2');
tap_t_assert(true === TAP_Rate_Limit::too_many('sh_test', 2, MINUTE_IN_SECONDS, 'x'), 'rate limit blocks request 3');
delete_transient($key_one);

/* --- 7) forum likes are deduped per IP (F-06) -------------------------------- */
$wpdb->insert(TAP_Forum::table(), [
    'destination_id' => 0, 'user_id' => (int) $owner, 'post_type' => 'tip',
    'title' => 'SH forum', 'content' => 'SH like fixture', 'status' => 'approved', 'likes' => 0,
]);
$forum_id = (int) $wpdb->insert_id;
$die_factory = function () {
    return function ($m = '') {
        throw new RuntimeException('sh_die');
    };
};
$run_like = static function () use ($die_factory, $forum_id) {
    add_filter('wp_die_json_handler', $die_factory);
    add_filter('wp_die_ajax_handler', $die_factory);
    add_filter('wp_doing_ajax', '__return_true');
    $_POST['nonce'] = wp_create_nonce('tap_forum_like');
    $_POST['id'] = $forum_id;
    $_REQUEST['nonce'] = $_POST['nonce'];
    $_REQUEST['id'] = $forum_id;
    $_SERVER['REMOTE_ADDR'] = '203.0.113.11';
    ob_start();
    try {
        TAP_Forum::ajax_like();
    } catch (RuntimeException $e) {
        // wp_send_json_* terminated the request as expected.
    }
    ob_end_clean();
    remove_filter('wp_die_json_handler', $die_factory);
    remove_filter('wp_die_ajax_handler', $die_factory);
    remove_filter('wp_doing_ajax', '__return_true');
};
wp_set_current_user(0);
$run_like();
$run_like();
$likes = (int) $wpdb->get_var($wpdb->prepare('SELECT likes FROM ' . TAP_Forum::table() . ' WHERE id = %d', $forum_id));
tap_t_assert(1 === $likes, 'repeated like from the same IP counts once');
$wpdb->delete(TAP_Forum::table(), ['id' => $forum_id]);
delete_transient('tap_like_' . md5('203.0.113.11|' . $forum_id));

/* --- 8) endpoint inventory covers every AJAX action (F-11) ------------------ */
$inv_issues = TAP_Endpoint_Inventory::issues();
tap_t_assert(is_array($inv_issues), 'endpoint inventory evaluates');
$undeclared = array_filter((array) $inv_issues, static function ($i) {
    return false !== strpos((string) ($i['detail'] ?? ''), 'sin declarar');
});
tap_t_assert(0 === count($undeclared), 'no undeclared AJAX endpoints remain');
$inv_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-endpoint-inventory.php');
tap_t_assert(false === strpos($inv_src, 'tap_payout_request_'), 'inventory no longer references stale lock names');

/* --- 9) invoice download derives the canonical path only (F-12) ------------- */
$inv_src2 = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-invoices.php');
tap_t_assert(false !== strpos($inv_src2, 'realpath($target'), 'agency PDF download resolves the canonical path with realpath containment');

/* --- 10) public catalog cache and deferred invoice PDF (performance) ------- */
TAP_API::flush_catalog_cache();
$wpdb->num_queries = 0;
TAP_API::get_services();
$cold_queries = (int) $wpdb->num_queries;
$wpdb->num_queries = 0;
TAP_API::get_services();
$warm_queries = (int) $wpdb->num_queries;
tap_t_assert($cold_queries > 20, 'cold catalog build hits the database (' . $cold_queries . ' queries)');
tap_t_assert($warm_queries <= 5, 'warm catalog is served from cache (' . $warm_queries . ' queries)');

$wpdb->num_queries = 0;
$types_first = TAP_Destination_Spots::used_types();
$first_type_queries = (int) $wpdb->num_queries;
$wpdb->num_queries = 0;
$types_second = TAP_Destination_Spots::used_types();
tap_t_assert($types_first === $types_second, 'cached used_types returns the same payload');
tap_t_assert((int) $wpdb->num_queries <= $first_type_queries, 'used_types second call does not re-query terms');

$pdf_booking = tap_t_seed_booking([
    'booking_code' => 'SH-PDF-' . $sfx, 'total_amount' => 100, 'amount_paid' => 100,
    'payment_status' => 'paid', 'status' => 'confirmed', 'guest_email' => '',
]);
$cleanup_bookings[] = $pdf_booking;
$inv_id = TAP_Invoices::issue($pdf_booking);
tap_t_assert((int) $inv_id > 0, 'invoice issued');
$pdf_url_now = (string) $wpdb->get_var($wpdb->prepare('SELECT pdf_url FROM ' . TAP_Invoices::table() . ' WHERE id = %d', $inv_id));
tap_t_assert('' === $pdf_url_now, 'PDF generation is deferred out of the payment path');
tap_t_assert(false !== wp_next_scheduled('tap_invoice_pdf_hook', [(int) $inv_id]), 'deferred PDF job is scheduled');
TAP_Invoices::handle_generate_pdf((int) $inv_id);
$pdf_url_after = (string) $wpdb->get_var($wpdb->prepare('SELECT pdf_url FROM ' . TAP_Invoices::table() . ' WHERE id = %d', $inv_id));
tap_t_assert('' !== $pdf_url_after, 'deferred PDF job renders and stores the URL');
wp_clear_scheduled_hook('tap_invoice_pdf_hook', [(int) $inv_id]);
$wpdb->delete(TAP_Invoices::table(), ['id' => (int) $inv_id]);
TAP_API::flush_catalog_cache();

/* --- 11) listing counts use one grouped query when cold --------------------- */
delete_transient('tap_listing_counts');
$wpdb->num_queries = 0;
$counts = TAP_Dashboard::listing_counts();
tap_t_assert((int) $wpdb->num_queries <= 8, 'cold listing_counts stays within a small query budget (' . (int) $wpdb->num_queries . ')');
$sum_parts = 0;
foreach ($counts as $k => $v) {
    if ('total_services' !== $k && is_numeric($v)) {
        $sum_parts += (int) $v;
    }
}
tap_t_assert((int) ($counts['total_services'] ?? -1) === $sum_parts, 'grouped listing counts reconcile with the total');

/* --- 12) Leaflet loads on demand (never on page load, never in <head>) ------ */
$main_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/travel-agency-platform.php');
$map_js_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/assets/js/public-map.js');
tap_t_assert(false === strpos($main_src, "assets/leaflet/leaflet.js', [], '1.9.4'"), 'leaflet.js is not enqueued on every archive view');
tap_t_assert(false !== strpos($map_js_src, 'withLeaflet'), 'public-map.js owns the on-demand Leaflet loader');
tap_t_assert(false !== strpos($map_js_src, 'leaflet/leaflet.markercluster.js'), 'the loader chains the cluster plugin after Leaflet');

/* --- 12b) hardened headers also reach wp-login.php --------------------------- */
tap_t_assert(false !== strpos($main_src, "add_action('login_init', ['TAP_Security_Headers', 'send'])"), 'security headers are sent on wp-login.php too (send_headers does not fire there)');

/* --- 12c) REST headers, users sitemap and private uploads deny ---------------- */
tap_t_assert(false !== has_action('rest_api_init', ['TAP_Security_Headers', 'send']), 'security headers are also sent on REST responses');
tap_t_assert(false !== has_filter('wp_sitemaps_add_provider', ['TAP_Site_Hardening', 'remove_users_sitemap']), 'the users sitemap provider is filtered out');
tap_t_assert(false === TAP_Site_Hardening::remove_users_sitemap('provider', 'users'), 'remove_users_sitemap drops the users provider');
tap_t_assert('provider' === TAP_Site_Hardening::remove_users_sitemap('provider', 'posts'), 'remove_users_sitemap keeps other providers');
$infra_nginx = (string) file_get_contents(dirname(__DIR__) . '/infra/nginx/site.conf.hbs');
tap_t_assert(false !== strpos($infra_nginx, 'location ^~ /wp-content/uploads/tap-private/'), 'reference nginx denies the private uploads directory');
tap_t_assert(false !== strpos($infra_nginx, 'location = /xmlrpc.php'), 'reference nginx denies xmlrpc.php');
$infra_nginx_conf = (string) file_get_contents(dirname(__DIR__) . '/infra/nginx/nginx.conf.hbs');
tap_t_assert(false !== strpos($infra_nginx_conf, 'application/x-javascript'), 'reference nginx compresses JS served as application/x-javascript');
tap_t_assert(false !== has_filter('registration_errors', ['TAP_Login_Guard', 'limit_registration']), 'registration errors filter is hooked');
$reg_prev_post = $_POST;
$_POST['tap_hp_register'] = 'http://spam.example';
$reg_errors = TAP_Login_Guard::limit_registration(new WP_Error(), 'bot', 'bot@example.test');
$_POST = $reg_prev_post;
tap_t_assert(in_array('tap_register_honeypot', $reg_errors->get_error_codes(), true), 'registration honeypot is rejected');
$reg_ip = $_SERVER['REMOTE_ADDR'] ?? null;
$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
$reg_key = TAP_Rate_Limit::key('register', '');
global $wpdb;
$wpdb->delete($wpdb->options, ['option_name' => '_transient_' . $reg_key]);
$wpdb->delete($wpdb->options, ['option_name' => '_transient_timeout_' . $reg_key]);
$reg_last = null;
for ($reg_i = 1; $reg_i <= 6; $reg_i++) {
    $reg_last = TAP_Login_Guard::limit_registration(new WP_Error(), 'u' . $reg_i, 'u' . $reg_i . '@example.test');
}
tap_t_assert(in_array('tap_register_throttled', $reg_last->get_error_codes(), true), 'public registration is throttled per IP');
$wpdb->delete($wpdb->options, ['option_name' => '_transient_' . $reg_key]);
$wpdb->delete($wpdb->options, ['option_name' => '_transient_timeout_' . $reg_key]);
if (null === $reg_ip) { unset($_SERVER['REMOTE_ADDR']); } else { $_SERVER['REMOTE_ADDR'] = $reg_ip; }

/* --- 13) audit priority-1 fixes (F-02/F-04/F-05/F-06) ---------------------- */
$search_req = new WP_REST_Request('GET', '/wp/v2/search');
$search_req->set_param('subtype', 'tap_tour');
wp_set_current_user(0);
$search_guard = apply_filters('rest_pre_dispatch', null, new stdClass(), $search_req, new WP_REST_Server());
tap_t_assert(is_wp_error($search_guard), 'anonymous core REST search cannot query platform post types');
$search_req_any = new WP_REST_Request('GET', '/wp/v2/search');
$search_guard_any = apply_filters('rest_pre_dispatch', null, new stdClass(), $search_req_any, new WP_REST_Server());
tap_t_assert(is_wp_error($search_guard_any), 'anonymous core REST search without subtype is blocked');
$search_req_post = new WP_REST_Request('GET', '/wp/v2/search');
$search_req_post->set_param('subtype', 'post');
$search_guard_post = apply_filters('rest_pre_dispatch', null, new stdClass(), $search_req_post, new WP_REST_Server());
tap_t_assert(null === $search_guard_post, 'core REST search stays available for unrelated post types');

$draft_tour = wp_insert_post([
    'post_type'   => 'tap_tour',
    'post_status' => 'draft',
    'post_title'  => 'SH Draft iCal ' . $sfx,
]);
if ($draft_tour) {
    $cleanup_posts[] = (int) $draft_tour;
    $captured_die = false;
    $die_handler = static function () {
        return static function () {
            throw new RuntimeException('sh_die_captured');
        };
    };
    add_filter('wp_die_handler', $die_handler);
    ob_start();
    try {
        TAP_ICal::export('tap_tour', (int) $draft_tour);
    } catch (RuntimeException $e) {
        $captured_die = 'sh_die_captured' === $e->getMessage();
    }
    ob_end_clean();
    remove_filter('wp_die_handler', $die_handler);
    tap_t_assert($captured_die, 'iCal export rejects draft/non-public posts');
}

$anon_att = wp_insert_post([
    'post_type'   => 'attachment',
    'post_status' => 'inherit',
    'post_title'  => 'SH Zero-author attachment ' . $sfx,
    'post_author' => 0,
]);
if ($anon_att) {
    $cleanup_posts[] = (int) $anon_att;
    wp_set_current_user(0);
    tap_t_assert(false === TAP_Agency_Media::owns_attachment((int) $anon_att), 'anonymous cannot manage a zero-author attachment');
    if (!empty($admin)) {
        wp_set_current_user((int) $admin);
        tap_t_assert(true === TAP_Agency_Media::owns_attachment((int) $anon_att), 'platform admin can manage a zero-author attachment');
        wp_set_current_user(0);
    }
}

$legal_blank = (object) ['client_id' => 0, 'guest_email' => '', 'booking_code' => 'SH-LEGAL-' . $sfx];
tap_t_assert(false === TAP_Legal::can_accept_booking($legal_blank, 0, ''), 'legal acceptance rejects blank guest email without token');
$legal_guest = (object) ['client_id' => 0, 'guest_email' => 'guest-' . strtolower($sfx) . '@example.test', 'booking_code' => 'SH-LEGAL-G-' . $sfx];
tap_t_assert(false === TAP_Legal::can_accept_booking($legal_guest, 0, 'wrong-' . strtolower($sfx) . '@example.test'), 'legal acceptance rejects a non-matching guest email');
tap_t_assert(true === TAP_Legal::can_accept_booking($legal_guest, 0, $legal_guest->guest_email), 'legal acceptance accepts a matching guest email');
if (!empty($admin)) {
    $legal_owner = (object) ['client_id' => (int) $admin, 'guest_email' => '', 'booking_code' => 'SH-LEGAL-O-' . $sfx];
    tap_t_assert(true === TAP_Legal::can_accept_booking($legal_owner, (int) $admin, ''), 'booking owner may accept their own terms');
}

/* --- 14) audit priority-2 fixes (F-07..F-12) -------------------------------- */
$p2_ajax = static function ($fn) {
    $handler = static function () {
        throw new RuntimeException('sh_p2_die');
    };
    $filters = ['wp_die_ajax_handler', 'wp_die_json_handler', 'wp_die_rest_handler', 'wp_die_handler'];
    foreach ($filters as $filter) {
        add_filter($filter, $handler);
    }
    add_filter('wp_doing_ajax', '__return_true');
    ob_start();
    try {
        $fn();
    } catch (RuntimeException $e) {
        // wp_send_json_* terminated the request as expected.
    }
    $out = trim(ob_get_clean());
    foreach ($filters as $filter) {
        remove_filter($filter, $handler);
    }
    remove_filter('wp_doing_ajax', '__return_true');
    $json = json_decode($out, true);
    return is_array($json) ? $json : ['raw' => $out];
};

/* F-07: public pricing/rooms/slots/quote reject non-visible listings. */
$p2_hidden_acc = wp_insert_post([
    'post_type' => 'tap_accommodation', 'post_status' => 'publish',
    'post_title' => 'SH Hidden Acc ' . $sfx,
]);
if ($p2_hidden_acc) {
    $cleanup_posts[] = (int) $p2_hidden_acc;
    update_post_meta($p2_hidden_acc, '_tap_acc_agency_id', (int) $pending_agency);
}
$p2_hidden_room = wp_insert_post([
    'post_type' => 'tap_room', 'post_status' => 'publish',
    'post_title' => 'SH Hidden Room ' . $sfx,
]);
if ($p2_hidden_room) {
    $cleanup_posts[] = (int) $p2_hidden_room;
    update_post_meta($p2_hidden_room, '_tap_room_accommodation_id', (int) $p2_hidden_acc);
    update_post_meta($p2_hidden_room, '_tap_room_price_per_night', 100);
}
wp_set_current_user(0);
$_SERVER['REMOTE_ADDR'] = '203.0.113.41';
$p2_nonce = wp_create_nonce('tap_nonce');
$p2_date = gmdate('Y-m-d', strtotime('+20 days'));
$_POST = [
    'nonce' => $p2_nonce, 'service_type' => 'tap_tour', 'service_id' => (int) $pending_tour,
    'date' => $p2_date,
];
$_REQUEST = $_POST;
$p2_slots = $p2_ajax(static function () { TAP_Ajax_Public::get_tour_slots(); });
tap_t_assert(empty($p2_slots['success']), 'public tour slots reject listings from pending agencies');

$_POST = [
    'nonce' => $p2_nonce, 'service_type' => 'tap_tour', 'service_id' => (int) $pending_tour,
    'check_in' => $p2_date, 'check_out' => gmdate('Y-m-d', strtotime('+21 days')), 'adults' => 1,
];
$_REQUEST = $_POST;
$p2_quote = $p2_ajax(static function () { TAP_Ajax_Public::calculate_booking_total(); });
tap_t_assert(empty($p2_quote['success']), 'public quote rejects listings from pending agencies');

$_POST = [
    'nonce' => $p2_nonce, 'year' => (int) gmdate('Y', strtotime('+20 days')),
    'month' => (int) gmdate('m', strtotime('+20 days')), 'room_id' => (int) $p2_hidden_room,
];
$_REQUEST = $_POST;
$p2_pricing = $p2_ajax(static function () { TAP_Ajax_Public::get_public_pricing(); });
tap_t_assert(empty($p2_pricing['success']), 'public pricing rejects rooms of pending agencies');

$_POST = ['nonce' => $p2_nonce, 'accommodation_id' => (int) $p2_hidden_acc];
$_REQUEST = $_POST;
$p2_rooms = $p2_ajax(static function () { TAP_Ajax_Public::get_rooms(); });
tap_t_assert(empty($p2_rooms['success']), 'public room lookup rejects accommodations from pending agencies');

/* F-08: forum flagged content is not auto-approved; likes require approved post. */
$p2_forum_rows = [];
$wpdb->insert(TAP_Forum::table(), [
    'destination_id' => 0, 'user_id' => (int) $owner, 'post_type' => 'tip',
    'title' => 'SH pending forum', 'content' => 'SH pending fixture',
    'status' => 'pending', 'mod_status' => 'review', 'likes' => 0,
]);
$p2_forum_pending = (int) $wpdb->insert_id;
if ($p2_forum_pending) {
    $p2_forum_rows[] = $p2_forum_pending;
}
wp_set_current_user(0);
$_SERVER['REMOTE_ADDR'] = '203.0.113.42';
delete_transient(TAP_Rate_Limit::key('forum_like', 'p' . $p2_forum_pending));
$_POST = ['nonce' => wp_create_nonce('tap_forum_like'), 'id' => $p2_forum_pending];
$_REQUEST = $_POST;
$p2_like_pending = $p2_ajax(static function () { TAP_Forum::ajax_like(); });
$p2_pending_likes = (int) $wpdb->get_var($wpdb->prepare('SELECT likes FROM ' . TAP_Forum::table() . ' WHERE id = %d', $p2_forum_pending));
tap_t_assert(empty($p2_like_pending['success']) && 0 === $p2_pending_likes, 'forum likes reject pending/non-approved posts');

$p2_forum_user = tap_t_make_subscriber();
if ($p2_forum_user) {
    $cleanup_users[] = (int) $p2_forum_user;
    wp_set_current_user((int) $p2_forum_user);
    $_SERVER['REMOTE_ADDR'] = '203.0.113.43';
    delete_transient(TAP_Rate_Limit::key('forum_submit', 'u' . (int) $p2_forum_user));
    $_POST = [
        'nonce' => wp_create_nonce('tap_forum_submit'), 'destination_id' => 0,
        'post_type' => 'tip', 'title' => 'SH link review',
        'content' => 'Mira este enlace https://example.test/promo para más información',
    ];
    $_REQUEST = $_POST;
    $p2_submit = $p2_ajax(static function () { TAP_Forum::ajax_submit(); });
    $p2_new_forum = (int) ($p2_submit['data']['id'] ?? 0);
    if ($p2_new_forum) {
        $p2_forum_rows[] = $p2_new_forum;
    }
    $p2_mod = (string) $wpdb->get_var($wpdb->prepare('SELECT mod_status FROM ' . TAP_Forum::table() . ' WHERE id = %d', $p2_new_forum));
    $p2_status = (string) $wpdb->get_var($wpdb->prepare('SELECT status FROM ' . TAP_Forum::table() . ' WHERE id = %d', $p2_new_forum));
    tap_t_assert($p2_new_forum > 0 && 'review' === $p2_mod && 'pending' === $p2_status, 'forum posts flagged review stay pending for moderation');

    $p2_limit_key = TAP_Rate_Limit::key('forum_submit', 'u' . (int) $p2_forum_user);
    set_transient($p2_limit_key, 10, HOUR_IN_SECONDS);
    $_POST = [
        'nonce' => wp_create_nonce('tap_forum_submit'), 'destination_id' => 0,
        'post_type' => 'tip', 'title' => 'SH throttled', 'content' => 'Contenido normal de prueba',
    ];
    $_REQUEST = $_POST;
    $p2_throttled = $p2_ajax(static function () { TAP_Forum::ajax_submit(); });
    tap_t_assert(empty($p2_throttled['success']), 'forum submissions are rate limited');
    delete_transient($p2_limit_key);
    foreach ($p2_forum_rows as $p2_row_id) {
        delete_transient(TAP_Rate_Limit::key('forum_like', 'p' . $p2_row_id));
    }
    wp_set_current_user(0);
}

/* F-09: ARCO requests are throttled and the form carries a honeypot. */
$_SERVER['REMOTE_ADDR'] = '203.0.113.44';
delete_transient(TAP_Rate_Limit::key('privacy_request'));
$p2_priv_allowed = 0;
for ($p2_i = 0; $p2_i < 5; $p2_i++) {
    $p2_email = 'sh_priv_' . $p2_i . '_' . $sfx . '@example.test';
    if (!TAP_Privacy::request_rate_limited($p2_email)) {
        $p2_priv_allowed++;
    }
    delete_transient(TAP_Rate_Limit::key('privacy_request_email', md5($p2_email)));
}
tap_t_assert(5 === $p2_priv_allowed, 'ARCO endpoint allows five requests per IP window');
tap_t_assert(true === TAP_Privacy::request_rate_limited('sh_priv_overflow_' . $sfx . '@example.test'), 'ARCO endpoint throttles the sixth request');
delete_transient(TAP_Rate_Limit::key('privacy_request'));
$priv_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-privacy.php');
tap_t_assert(false !== strpos($priv_src, 'name="tap_hp"'), 'ARCO form includes a honeypot field');
tap_t_assert(false !== strpos($priv_src, 'self::request_rate_limited($email)'), 'ARCO handler applies the rate limiter');

/* F-11: SSRF helpers fail closed and Push pins the validated IP on POST. */
tap_t_assert(is_wp_error(TAP_ICal_Import::pinned_request('GET', 'http://127.0.0.1/secret')), 'pinned HTTP request rejects loopback');
tap_t_assert(is_wp_error(TAP_ICal_Import::pinned_request('GET', 'ftp://example.com/x')), 'pinned HTTP request rejects non-http schemes');
$ical_import_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-ical-import.php');
tap_t_assert(false !== strpos($ical_import_src, "function pinned_request") && false !== strpos($ical_import_src, "'CURLOPT_RESOLVE'"), 'iCal fetches require cURL IP pinning');
tap_t_assert(false !== strpos($ical_import_src, 'unsafe_transport'), 'iCal fetch fails closed without cURL');
$push_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-push.php');
tap_t_assert(false !== strpos($push_src, "TAP_ICal_Import::pinned_request('POST'"), 'push POST pins the validated endpoint IP');

/* F-12: missing webhook amounts never activate payments; unknown events are ignored. */
$p2_pp_booking = tap_t_seed_booking([
    'booking_code' => 'SH-NOAMT-' . $sfx, 'total_amount' => 50,
    'payment_status' => 'pending', 'status' => 'pending', 'commission_status' => 'waiting',
]);
$cleanup_bookings[] = $p2_pp_booking;
$p2_pp_order = 'ORD-SH-NOAMT-' . $sfx;
TAP_Payment::record_order($p2_pp_order, 'booking', $p2_pp_booking, 50, 'created');
$p2_capture_handler = new ReflectionMethod('TAP_Payment', 'handle_capture_completed');
$p2_capture_handler->setAccessible(true);
$p2_capture_handler->invoke(null, (object) ['resource' => (object) [
    'id' => 'CAP-SH-NOAMT-' . $sfx,
    'supplementary_data' => (object) ['related_ids' => (object) ['order_id' => $p2_pp_order]],
]]);
$p2_pp_row = TAP_Booking::get_booking($p2_pp_booking);
$p2_pp_mismatch = json_decode((string) TAP_Booking_Meta::get($p2_pp_booking, '_tap_payment_mismatch', true), true);
$p2_pp_ledger = TAP_Payment::resolve_order($p2_pp_order);
tap_t_assert($p2_pp_row && 'pending' === $p2_pp_row->payment_status, 'PayPal capture without amount never marks a booking paid');
tap_t_assert(is_array($p2_pp_mismatch) && 'missing_capture_amount' === ($p2_pp_mismatch['reason'] ?? ''), 'PayPal missing amount is flagged for review');
tap_t_assert($p2_pp_ledger && 'mismatch' === $p2_pp_ledger->status, 'PayPal missing amount order is not marked completed');

$p2_onvo_booking = tap_t_seed_booking([
    'booking_code' => 'SH-ONVONOAMT-' . $sfx, 'total_amount' => 50,
    'payment_status' => 'pending', 'status' => 'pending', 'commission_status' => 'waiting',
]);
$cleanup_bookings[] = $p2_onvo_booking;
TAP_Booking_Meta::update($p2_onvo_booking, '_tap_onvo_expected_amount', 50);
$p2_onvo_handler = new ReflectionMethod('TAP_Payment', 'handle_onvo_payment_succeeded');
$p2_onvo_handler->setAccessible(true);
$p2_onvo_ok = $p2_onvo_handler->invoke(null, (object) [
    'id' => 'pi-sh-noamt-' . $sfx, 'currency' => 'USD',
    'metadata' => (object) ['booking_id' => $p2_onvo_booking],
]);
$p2_onvo_row = TAP_Booking::get_booking($p2_onvo_booking);
$p2_onvo_mismatch = json_decode((string) TAP_Booking_Meta::get($p2_onvo_booking, '_tap_payment_mismatch', true), true);
tap_t_assert(true === $p2_onvo_ok && $p2_onvo_row && 'pending' === $p2_onvo_row->payment_status, 'Onvo intent without amount does not mark a booking paid');
tap_t_assert(is_array($p2_onvo_mismatch) && 'missing_amount' === ($p2_onvo_mismatch['reason'] ?? ''), 'Onvo missing amount is flagged for review');

$p2_known_pp = new ReflectionMethod('TAP_Payment', 'is_known_paypal_event');
$p2_known_pp->setAccessible(true);
$p2_known_onvo = new ReflectionMethod('TAP_Payment', 'is_known_onvo_event');
$p2_known_onvo->setAccessible(true);
tap_t_assert(true === $p2_known_pp->invoke(null, 'PAYMENT.CAPTURE.COMPLETED')
    && false === $p2_known_pp->invoke(null, 'BILLING.SUBSCRIPTION.CREATED'), 'PayPal webhook classifies unsupported events');
tap_t_assert(true === $p2_known_onvo->invoke(null, 'payment_intent.succeeded')
    && false === $p2_known_onvo->invoke(null, 'invoice.created'), 'Onvo webhook classifies unsupported events');
$payment_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-payment.php');
tap_t_assert(false !== strpos($payment_src, 'ignored unsupported event'), 'unsupported provider events are acknowledged instead of retried forever');

foreach ($p2_forum_rows as $p2_row_id) {
    $wpdb->delete(TAP_Forum::table(), ['id' => (int) $p2_row_id]);
}
if (!empty($p2_pp_order)) {
    $wpdb->delete(TAP_Payment::orders_table(), ['paypal_order_id' => $p2_pp_order]);
}
$_POST = [];
$_REQUEST = [];

/* --- cleanup ----------------------------------------------------------------- */
foreach (['REMOTE_ADDR', 'HTTP_HOST', 'HTTP_X_FORWARDED_FOR'] as $sk) {
    if (null === $server_backup[$sk]) {
        unset($_SERVER[$sk]);
    } else {
        $_SERVER[$sk] = $server_backup[$sk];
    }
}
tap_t_cleanup_bookings($cleanup_bookings);
foreach ($cleanup_users as $uid) {
    if ($uid) {
        wp_delete_user((int) $uid);
    }
}
foreach ($cleanup_posts as $pid) {
    if ($pid) {
        wp_delete_post((int) $pid, true);
    }
}
wp_set_current_user($orig_uid);
tap_t_finish();
