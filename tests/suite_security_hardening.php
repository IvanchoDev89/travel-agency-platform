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
    $_POST['nonce'] = wp_create_nonce('tap_front_dash_nonce');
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

/* --- 12) Leaflet JS loads in the footer on archives (never blocks <head>) ---- */
$main_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/travel-agency-platform.php');
tap_t_assert(false !== strpos($main_src, "assets/leaflet/leaflet.js', [], '1.9.4', true"), 'leaflet.js is enqueued for the footer');
tap_t_assert(false === strpos($main_src, "assets/leaflet/leaflet.js', [], '1.9.4', false"), 'leaflet.js is never enqueued in the head');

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
