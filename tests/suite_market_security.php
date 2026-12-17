<?php
/**
 * suite_market_security.php — market/financial logic hardening regressions.
 * FUNCTIONAL: coupon consumption, funded-cancellation authorization, multi-
 * capture refunds, Onvo duplicate-intent refunds, PayPal refund-webhook
 * validation, affiliate/referral refund clawbacks.
 * Run: wp --path="<site>/app/public" eval-file tests/suite_market_security.php
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$orig_uid = get_current_user_id();
$cleanup_bookings = [];
$cleanup_posts = [];
$cleanup_users = [];
$cleanup_coupons = [];
$cleanup_affiliates = [];
$orig_onvo_secret = get_option('tap_onvo_secret_key', '');
$orig_pp_client = get_option('tap_paypal_client_id', '');
$orig_pp_secret = get_option('tap_paypal_secret', '');

function ms_make_agency_admin() {
    $suffix = wp_generate_password(6, false);
    $uid = wp_insert_user([
        'user_login' => 'ms_agency_' . $suffix,
        'user_pass'  => wp_generate_password(12, false),
        'user_email' => 'ms_agency_' . $suffix . '@example.test',
        'role'       => 'tap_agency_admin',
    ]);
    if (is_wp_error($uid) || !$uid) {
        return [0, 0];
    }
    $aid = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'MS Agency ' . $suffix]);
    if (!$aid || is_wp_error($aid)) {
        wp_delete_user($uid);
        return [0, 0];
    }
    update_post_meta($aid, '_tap_agency_user_id', (int) $uid);
    return [(int) $uid, (int) $aid];
}

/* --- 1) coupon use is atomic and only consumed by a real booking ------------ */
$coupon_id = TAP_Coupons::create([
    'code' => 'MS' . strtoupper($sfx), 'discount_type' => 'percent',
    'discount_value' => 10, 'max_uses' => 1, 'is_active' => 1,
]);
$cleanup_coupons[] = (int) $coupon_id;
$tour_posts = get_posts(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => 'x', 'posts_per_page' => 1, 'fields' => 'ids']);
$some_tour = $tour_posts ? (int) $tour_posts[0] : 75;
$money = TAP_Booking_Pricing::money_breakdown(200, 200, 'tap_tour', $some_tour, ['coupon_code' => 'MS' . strtoupper($sfx)], true);
tap_t_assert((float) $money['coupon_discount'] > 0, 'quote applies the coupon discount');
tap_t_assert(0 === (int) TAP_Coupons::get($coupon_id)->used_count, 'quote/money_breakdown never consumes the coupon');
tap_t_assert(true === TAP_Coupons::consume('MS' . strtoupper($sfx), 200), 'first atomic consume succeeds');
tap_t_assert(1 === (int) TAP_Coupons::get($coupon_id)->used_count, 'consume increments exactly once');
tap_t_assert(false === TAP_Coupons::consume('MS' . strtoupper($sfx), 200), 'exhausted coupon cannot be consumed again (no race overrun)');
tap_t_assert(1 === (int) TAP_Coupons::get($coupon_id)->used_count, 'failed consume does not increment');
tap_t_assert(true === TAP_Coupons::release_used('MS' . strtoupper($sfx)), 'release_used returns the failed-booking use');
tap_t_assert(0 === (int) TAP_Coupons::get($coupon_id)->used_count, 'released use is available again');

// A booking that fails validation must not burn the coupon; a created one must.
$svc = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => 'MS Tour ' . $sfx]);
if ((int) $svc > 0) {
    $cleanup_posts[] = (int) $svc;
    update_post_meta($svc, '_tap_tour_price_adult', 100);
    wp_set_current_user(0);
    $failed = TAP_Booking::create([
        'service_type' => 'tap_tour', 'service_id' => (int) $svc,
        'check_in' => gmdate('Y-m-d', strtotime('-2 days')),
        'check_out' => gmdate('Y-m-d', strtotime('-1 days')),
        'adults' => 1, 'coupon_code' => 'MS' . strtoupper($sfx),
        'guest_email' => 'ms-fail-' . strtolower($sfx) . '@example.test',
    ]);
    tap_t_assert(is_wp_error($failed), 'past-date booking is rejected');
    tap_t_assert(0 === (int) TAP_Coupons::get($coupon_id)->used_count, 'failed booking does not burn the coupon');
    $created = TAP_Booking::create([
        'service_type' => 'tap_tour', 'service_id' => (int) $svc,
        'check_in' => gmdate('Y-m-d', strtotime('+30 days')),
        'check_out' => gmdate('Y-m-d', strtotime('+31 days')),
        'adults' => 1, 'coupon_code' => 'MS' . strtoupper($sfx),
        'guest_email' => 'ms-ok-' . strtolower($sfx) . '@example.test',
    ]);
    if (!is_wp_error($created) && !empty($created['booking_id'])) {
        $cleanup_bookings[] = (int) $created['booking_id'];
        tap_t_assert(1 === (int) TAP_Coupons::get($coupon_id)->used_count, 'created booking consumes the coupon exactly once');
    } else {
        tap_t_assert(false, 'coupon booking created: ' . (is_wp_error($created) ? $created->get_error_message() : 'no id'));
    }
}

/* --- 2) partially funded bookings: agency staff cannot cancel them --------- */
list($agency_uid, $agency_post) = ms_make_agency_admin();
tap_t_assert($agency_uid > 0 && $agency_post > 0, 'agency fixture created');
$cleanup_users[] = $agency_uid;
$cleanup_posts[] = $agency_post;
$admin_uid = tap_t_make_admin();
$cleanup_users[] = $admin_uid;

$partial = tap_t_seed_booking([
    'booking_code' => 'MS-PART-' . $sfx, 'agency_id' => $agency_post,
    'service_type' => 'tap_tour', 'service_id' => 75,
    'total_amount' => 100, 'amount_paid' => 40,
    'payment_status' => 'partial', 'status' => 'confirmed',
    'check_in' => gmdate('Y-m-d', strtotime('+15 days')),
    'check_out' => gmdate('Y-m-d', strtotime('+17 days')),
]);
$cleanup_bookings[] = $partial;
$denied = TAP_Booking::agency_booking_action($partial, 'cancel', $agency_uid);
tap_t_assert(is_wp_error($denied) && 'paid_cancel' === $denied->get_error_code(), 'agency staff cannot cancel a partially paid booking');
$row = TAP_Booking::get_booking($partial);
tap_t_assert('confirmed' === $row->status && 'partial' === $row->payment_status, 'refused partial cancel leaves money/status untouched');

wp_set_current_user($agency_uid);
$denied2 = TAP_Booking::update_status($partial, 'cancelled');
tap_t_assert(is_wp_error($denied2) && 'paid_cancel' === $denied2->get_error_code(), 'update_status refuses agency-funded cancellation for non-operators');
wp_set_current_user(0);

$admin_cancel = TAP_Booking::agency_booking_action($partial, 'cancel', $admin_uid);
$row = TAP_Booking::get_booking($partial);
tap_t_assert(true === $admin_cancel && 'refunded' === $row->payment_status, 'platform admin cancelling a partial booking refunds the captured part');
tap_t_assert(abs((float) $row->amount_paid) < 0.01 && abs((float) $row->refund_amount - 40.0) < 0.01, 'partial cancellation refunds only the amount paid');

// The generic state machine (cron/system) also routes partials through money.
$partial_sys = tap_t_seed_booking([
    'booking_code' => 'MS-PARTSYS-' . $sfx,
    'total_amount' => 100, 'amount_paid' => 30,
    'payment_status' => 'partial', 'status' => 'confirmed',
    'check_in' => gmdate('Y-m-d', strtotime('+15 days')),
]);
$cleanup_bookings[] = $partial_sys;
wp_set_current_user(0);
$sys_res = TAP_Booking::update_status($partial_sys, 'cancelled');
$row = TAP_Booking::get_booking($partial_sys);
tap_t_assert(true === $sys_res && 'refunded' === $row->payment_status, 'system update_status(cancelled) refunds a partial payment instead of skipping it');
tap_t_assert(abs((float) $row->refund_amount - 30.0) < 0.01, 'system partial refund is capped at captured money');

/* --- 3) PayPal: several partial captures are refunded per capture ---------- */
tap_t_guard_paypal_credentials();
update_option('tap_paypal_client_id', 'tap-e2e-client');
update_option('tap_paypal_secret', 'tap-e2e-secret');
$multi = tap_t_seed_booking([
    'booking_code' => 'MS-MULTI-' . $sfx,
    'total_amount' => 100, 'amount_paid' => 100, 'currency' => 'USD',
    'payment_status' => 'paid', 'status' => 'confirmed',
]);
$cleanup_bookings[] = $multi;
TAP_Booking_Meta::update($multi, '_tap_payment_captures', [
    ['gateway' => 'paypal', 'reference' => 'CAP-MS-1-' . $sfx, 'amount' => 40.0, 'currency' => 'USD', 'refunded' => 0.0],
    ['gateway' => 'paypal', 'reference' => 'CAP-MS-2-' . $sfx, 'amount' => 60.0, 'currency' => 'USD', 'refunded' => 0.0],
]);
tap_t_install_paypal_mock();
$exec = TAP_Refunds::execute_refund($multi, null, 100);
$refund_calls = [];
foreach ((array) ($GLOBALS['tap_pp_log'] ?? []) as $entry) {
    if (preg_match('#/v2/payments/captures/([^/]+)/refund$#', (string) $entry['url'], $mm)) {
        $refund_calls[] = ['capture' => $mm[1], 'body' => json_decode((string) ($entry['args']['body'] ?? ''), true)];
    }
}
tap_t_assert(true === $exec, 'multi-capture refund executes');
tap_t_assert(2 === count($refund_calls), 'both PayPal captures are refunded (not only the last)');
tap_t_assert(
    isset($refund_calls[0]) && abs((float) ($refund_calls[0]['body']['amount']['value'] ?? 0) - 40.0) < 0.01
    && isset($refund_calls[1]) && abs((float) ($refund_calls[1]['body']['amount']['value'] ?? 0) - 60.0) < 0.01,
    'refund allocation respects each capture balance'
);
$captures_after = TAP_Booking::payment_captures($multi);
tap_t_assert(
    abs((float) ($captures_after[0]['refunded'] ?? -1) - 40.0) < 0.01 && abs((float) ($captures_after[1]['refunded'] ?? -1) - 60.0) < 0.01,
    'capture ledger records each refunded share'
);
$again = TAP_Refunds::execute_refund($multi, null, 100);
$refund_calls_again = 0;
foreach ((array) ($GLOBALS['tap_pp_log'] ?? []) as $entry) {
    if (preg_match('#/refund$#', (string) $entry['url'])) {
        $refund_calls_again++;
    }
}
tap_t_assert(true === $again && 2 === $refund_calls_again, 'replayed multi-capture refund is a no-op');
tap_t_remove_paypal_mock();

// A failure on the second capture must be resumable: the retry refunds only
// the capture that has not been returned yet, not the full amount again.
$retry_booking = tap_t_seed_booking([
    'booking_code' => 'MS-MULTIRETRY-' . $sfx,
    'total_amount' => 100, 'amount_paid' => 100, 'currency' => 'USD',
    'payment_status' => 'paid', 'status' => 'confirmed',
]);
$cleanup_bookings[] = $retry_booking;
TAP_Booking_Meta::update($retry_booking, '_tap_payment_captures', [
    ['gateway' => 'paypal', 'reference' => 'CAP-RT-1-' . $sfx, 'amount' => 40.0, 'currency' => 'USD', 'refunded' => 0.0],
    ['gateway' => 'paypal', 'reference' => 'CAP-RT-2-' . $sfx, 'amount' => 60.0, 'currency' => 'USD', 'refunded' => 0.0],
]);
$GLOBALS['ms_pp_fail_second'] = true;
$ms_pp_mock = static function ($pre, $args, $url) {
    $json = static function ($d) {
        return ['headers' => [], 'body' => wp_json_encode($d), 'response' => ['code' => 200], 'cookies' => [], 'filename' => null];
    };
    if (strpos((string) $url, '/v1/oauth2/token') !== false) {
        return $json(['access_token' => 'tok-test', 'expires_in' => 3600]);
    }
    if (preg_match('#/captures/(CAP-RT-2-[^/]+)/refund$#', (string) $url) && !empty($GLOBALS['ms_pp_fail_second'])) {
        $GLOBALS['ms_pp_fail_second'] = false;
        return new WP_Error('http_fail', 'second capture declined once');
    }
    if (preg_match('#/refund$#', (string) $url)) {
        $GLOBALS['ms_pp_calls'] = ($GLOBALS['ms_pp_calls'] ?? 0) + 1;
        return $json(['id' => 'REF-RT-' . wp_generate_password(4, false), 'status' => 'COMPLETED', 'amount' => ['value' => '1.00', 'currency_code' => 'USD']]);
    }
    return new WP_Error('no_route', 'no mock route');
};
$GLOBALS['ms_pp_calls'] = 0;
add_filter('pre_http_request', $ms_pp_mock, 10, 3);
$first_try = TAP_Refunds::execute_refund($retry_booking, null, 100);
tap_t_assert(is_wp_error($first_try) && 1 === (int) $GLOBALS['ms_pp_calls'], 'first multi-capture attempt refunds the first capture then fails');
$second_try = TAP_Refunds::execute_refund($retry_booking, null, 100);
tap_t_assert(true === $second_try && 2 === (int) $GLOBALS['ms_pp_calls'], 'retry refunds only the remaining capture');
$caps_retry = TAP_Booking::payment_captures($retry_booking);
tap_t_assert(abs((float) ($caps_retry[0]['refunded'] ?? -1) - 40.0) < 0.01 && abs((float) ($caps_retry[1]['refunded'] ?? -1) - 60.0) < 0.01, 'resumed refund completes the capture ledger exactly once');
remove_filter('pre_http_request', $ms_pp_mock, 10);

/* --- 4) Onvo: duplicate intent refund + deterministic idempotency key ------ */
update_option('tap_onvo_secret_key', 'onvo_test_msvalue12345678901234567890');
$GLOBALS['ms_onvo_log'] = [];
$onvo_mock = static function ($pre, $args, $url) {
    $GLOBALS['ms_onvo_log'][] = ['url' => $url, 'args' => $args];
    return ['headers' => [], 'body' => wp_json_encode([
        'id' => 're_ms_' . wp_generate_password(6, false),
        'status' => 'succeeded', 'amount' => 10000, 'currency' => 'USD',
    ]), 'response' => ['code' => 201], 'cookies' => [], 'filename' => null];
};
add_filter('pre_http_request', $onvo_mock, 10, 3);
$onvo_refund_calls = static function () {
    $out = [];
    foreach ((array) ($GLOBALS['ms_onvo_log'] ?? []) as $entry) {
        if (false !== strpos((string) $entry['url'], '/refunds')) {
            $out[] = $entry;
        }
    }
    return $out;
};

$onvo_booking = tap_t_seed_booking([
    'booking_code' => 'MS-ONVO-' . $sfx, 'total_amount' => 100,
    'payment_status' => 'pending', 'status' => 'confirmed',
]);
$cleanup_bookings[] = $onvo_booking;
TAP_Booking_Meta::update($onvo_booking, '_tap_onvo_expected_amount', 100);
$onvo_handler = new ReflectionMethod('TAP_Payment', 'handle_onvo_payment_succeeded');
$onvo_handler->setAccessible(true);
$mk_intent = static function ($id) use ($onvo_booking) {
    return (object) [
        'id' => $id, 'amount' => 10000, 'currency' => 'USD',
        'metadata' => (object) ['booking_id' => $onvo_booking],
    ];
};
tap_t_assert(true === $onvo_handler->invoke(null, $mk_intent('pi_ms_' . $sfx)), 'first Onvo intent recorded');
$row = TAP_Booking::get_booking($onvo_booking);
tap_t_assert('paid' === $row->payment_status && abs((float) $row->amount_paid - 100.0) < 0.01, 'Onvo capture marks booking paid');
$stored_caps = TAP_Booking::payment_captures($onvo_booking);
tap_t_assert(1 === count($stored_caps) && 'pi_ms_' . $sfx === ($stored_caps[0]['reference'] ?? ''), 'Onvo intent stored as the capture reference');
tap_t_assert(true === $onvo_handler->invoke(null, $mk_intent('pi_ms_' . $sfx)), 'replayed Onvo intent is acknowledged');
tap_t_assert(1 === count(TAP_Booking::payment_captures($onvo_booking)), 'replayed Onvo intent does not double-record');
tap_t_assert(true === $onvo_handler->invoke(null, $mk_intent('pi_ms_dup_' . $sfx)), 'second Onvo intent for a paid booking is acknowledged');
$calls = $onvo_refund_calls();
tap_t_assert(1 === count($calls), 'duplicate Onvo intent is refunded automatically');
$dup_body = isset($calls[0]) ? json_decode((string) ($calls[0]['args']['body'] ?? ''), true) : [];
tap_t_assert('pi_ms_dup_' . $sfx === ($dup_body['paymentIntentId'] ?? ''), 'duplicate refund targets the extra intent, not the recorded one');
$dup_headers = isset($calls[0]) ? array_change_key_case((array) ($calls[0]['args']['headers'] ?? []), CASE_LOWER) : [];
tap_t_assert(!empty($dup_headers['idempotency-key']), 'Onvo refund sends a deterministic Idempotency-Key');
$row = TAP_Booking::get_booking($onvo_booking);
tap_t_assert('pi_ms_' . $sfx === (string) TAP_Booking_Meta::get($onvo_booking, '_tap_onvo_payment_intent_id', true), 'duplicate refund does not overwrite the recorded intent');
tap_t_assert('paid' === $row->payment_status && abs((float) $row->amount_paid - 100.0) < 0.01, 'paid booking keeps its original payment after duplicate refund');

// Capture arriving for a cancelled booking: retry machinery picks it up too.
$cancelled_onvo = tap_t_seed_booking([
    'booking_code' => 'MS-ONVOCXL-' . $sfx, 'total_amount' => 80,
    'payment_status' => 'pending', 'status' => 'cancelled',
]);
$cleanup_bookings[] = $cancelled_onvo;
TAP_Booking_Meta::update($cancelled_onvo, '_tap_auto_refund', wp_json_encode([
    'gateway' => 'onvo', 'reference' => 'pi_ms_retry_' . $sfx, 'currency' => 'USD',
    'reason' => 'test', 'recorded_at' => current_time('mysql'),
]));
TAP_Booking_Meta::update($cancelled_onvo, '_tap_refund_error', 'pending auto refund');
$before = count($onvo_refund_calls());
TAP_Booking::retry_pending_refunds();
tap_t_assert(count($onvo_refund_calls()) === $before + 1, 'nightly retry completes a pending Onvo auto-refund');
tap_t_assert('' === (string) TAP_Booking_Meta::get($cancelled_onvo, '_tap_auto_refund', true), 'completed auto-refund is cleared from the retry queue');
remove_filter('pre_http_request', $onvo_mock, 10);
update_option('tap_onvo_secret_key', $orig_onvo_secret);

/* --- 5) PayPal refund webhook: amount validated before the id is consumed -- */
$refund_handler = new ReflectionMethod('TAP_Payment', 'handle_capture_refunded');
$refund_handler->setAccessible(true);
$mk_refund_event = static function ($order, $refund_id, $value = null) {
    $resource = (object) [
        'id' => $refund_id,
        'supplementary_data' => (object) ['related_ids' => (object) ['order_id' => $order]],
    ];
    if (null !== $value) {
        $resource->amount = (object) ['value' => $value, 'currency_code' => 'USD'];
    }
    return (object) ['resource' => $resource];
};

$bad_booking = tap_t_seed_booking([
    'booking_code' => 'MS-BADREF-' . $sfx, 'total_amount' => 60, 'amount_paid' => 60,
    'payment_status' => 'paid', 'status' => 'confirmed', 'commission_status' => 'owed',
]);
$cleanup_bookings[] = $bad_booking;
$bad_order = 'ORD-MS-BAD-' . $sfx;
TAP_Payment::record_order($bad_order, 'booking', $bad_booking, 60, 'completed');
$refund_handler->invoke(null, $mk_refund_event($bad_order, 'REF-BAD-' . $sfx, 'not-a-number'));
$row = TAP_Booking::get_booking($bad_booking);
tap_t_assert('paid' === $row->payment_status && abs((float) $row->refund_amount) < 0.01, 'malformed refund amount does not refund the booking');
$seen = (array) TAP_Booking_Meta::get($bad_booking, '_tap_paypal_refund_seen', false);
tap_t_assert(!in_array('REF-BAD-' . $sfx, $seen, true), 'malformed refund does not consume the refund id');
tap_t_assert('' !== (string) TAP_Booking_Meta::get($bad_booking, '_tap_payment_mismatch', true), 'malformed refund is flagged for review');

$over_booking = tap_t_seed_booking([
    'booking_code' => 'MS-OVERREF-' . $sfx, 'total_amount' => 60, 'amount_paid' => 60,
    'payment_status' => 'paid', 'status' => 'confirmed', 'commission_status' => 'owed',
]);
$cleanup_bookings[] = $over_booking;
$over_order = 'ORD-MS-OVER-' . $sfx;
TAP_Payment::record_order($over_order, 'booking', $over_booking, 60, 'completed');
$refund_handler->invoke(null, $mk_refund_event($over_order, 'REF-OVER-' . $sfx, '80.00'));
$row = TAP_Booking::get_booking($over_booking);
tap_t_assert('paid' === $row->payment_status && abs((float) $row->refund_amount) < 0.01, 'over-refund beyond captured money is not booked');
tap_t_assert('' !== (string) TAP_Booking_Meta::get($over_booking, '_tap_payment_mismatch', true), 'over-refund is flagged for review');

$missing_booking = tap_t_seed_booking([
    'booking_code' => 'MS-MISSREF-' . $sfx, 'total_amount' => 60, 'amount_paid' => 60,
    'payment_status' => 'paid', 'status' => 'confirmed', 'commission_status' => 'owed',
]);
$cleanup_bookings[] = $missing_booking;
$missing_order = 'ORD-MS-MISS-' . $sfx;
TAP_Payment::record_order($missing_order, 'booking', $missing_booking, 60, 'completed');
$refund_handler->invoke(null, $mk_refund_event($missing_order, 'REF-MISS-' . $sfx));
$row = TAP_Booking::get_booking($missing_booking);
tap_t_assert('refunded' === $row->payment_status && abs((float) $row->refund_amount - 60.0) < 0.01, 'amount-less refund event derives the remaining captured amount');

$rem_booking = tap_t_seed_booking([
    'booking_code' => 'MS-REMREF-' . $sfx, 'total_amount' => 100, 'amount_paid' => 70, 'refund_amount' => 30,
    'payment_status' => 'paid', 'status' => 'confirmed', 'commission_status' => 'owed',
]);
$cleanup_bookings[] = $rem_booking;
$rem_order = 'ORD-MS-REM-' . $sfx;
TAP_Payment::record_order($rem_order, 'booking', $rem_booking, 100, 'completed');
$refund_handler->invoke(null, $mk_refund_event($rem_order, 'REF-REM-' . $sfx));
$row = TAP_Booking::get_booking($rem_booking);
tap_t_assert('refunded' === $row->payment_status && abs((float) $row->refund_amount - 100.0) < 0.01, 'amount-less second refund closes only the remaining captured balance');

/* --- 6) affiliate commission clawback + payout completion ------------------- */
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ids']);
$real_admin = (int) ($admins[0] ?? 0);
if ($real_admin) {
    $admin_user = get_userdata($real_admin);
    wp_set_current_user($real_admin);
    $wpdb->insert(TAP_Affiliates::table(), [
        'name' => 'MS Aff ' . $sfx, 'email' => $admin_user->user_email,
        'code' => 'MSAFF' . strtoupper(substr($sfx, 0, 6)),
        'commission_pct' => 10, 'cap_per_booking' => 100,
        'status' => 'active', 'tax_form' => 'w9', 'user_id' => $real_admin,
    ]);
    $aff_id = (int) $wpdb->insert_id;
    $cleanup_affiliates[] = $aff_id;
    $aff_booking = tap_t_seed_booking([
        'booking_code' => 'MS-AFF-' . $sfx, 'total_amount' => 100, 'amount_paid' => 100,
        'payment_status' => 'paid', 'status' => 'confirmed',
    ]);
    $cleanup_bookings[] = $aff_booking;
    $wpdb->insert(TAP_Affiliates::conv_table(), [
        'affiliate_id' => $aff_id, 'booking_id' => $aff_booking,
        'commission_amount' => 10, 'status' => 'pending_release',
        'release_at' => gmdate('Y-m-d H:i:s', strtotime('-1 day')),
    ]);
    TAP_Booking_Meta::update($aff_booking, '_tap_affiliate_commission_original', 10);
    $wpdb->update($wpdb->prefix . 'tap_bookings', ['refund_amount' => 50, 'amount_paid' => 50], ['id' => $aff_booking]);
    TAP_Affiliates::on_payment_partially_refunded($aff_booking, 'paypal', 'REF-AFF-PART', 50);
    $conv = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . TAP_Affiliates::conv_table() . ' WHERE booking_id = %d', $aff_booking));
    tap_t_assert($conv && abs((float) $conv->commission_amount - 5.0) < 0.01, 'partial refund prorates affiliate commission');
    TAP_Affiliates::release_pending();
    $conv = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . TAP_Affiliates::conv_table() . ' WHERE booking_id = %d', $aff_booking));
    tap_t_assert($conv && 'released' === $conv->status, 'prorated commission releases after the hold');
    $aff_payout = TAP_Affiliates::request_payout($aff_id, $real_admin);
    tap_t_assert(!is_wp_error($aff_payout) && (int) $aff_payout > 0, 'affiliate payout requested');
    $stats_mid = TAP_Affiliates::stats((int) $aff_id);
    tap_t_assert(abs((float) $stats_mid['released'] - 5.0) < 0.01 && abs((float) $stats_mid['available']) < 0.01, 'requested conversion still counts as released entitlement');
    $aff_done = TAP_Affiliates::complete_payout((int) $aff_payout);
    tap_t_assert(true === $aff_done, 'affiliate payout completes (released balance includes requested conversions)');
    $wpdb->update($wpdb->prefix . 'tap_bookings', ['refund_amount' => 100, 'amount_paid' => 0, 'payment_status' => 'refunded', 'status' => 'refunded'], ['id' => $aff_booking]);
    TAP_Affiliates::on_payment_refunded($aff_booking, 'paypal', 'REF-AFF-FULL');
    $conv = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . TAP_Affiliates::conv_table() . ' WHERE booking_id = %d', $aff_booking));
    tap_t_assert($conv && abs((float) $conv->commission_amount) < 0.01, 'full refund claws back the affiliate commission after payout');
    $stats_end = TAP_Affiliates::stats((int) $aff_id);
    tap_t_assert(abs((float) $stats_end['available']) < 0.01 && (float) $stats_end['released'] - (float) $stats_end['paid'] < -4.99, 'clawed-back payout leaves a negative entitlement offset');
}

/* --- 7) referral points clawback -------------------------------------------- */
$referrer = tap_t_make_subscriber();
if ($referrer > 0) {
    $cleanup_users[] = $referrer;
    $ref_booking = tap_t_seed_booking([
        'booking_code' => 'MS-REF-' . $sfx, 'total_amount' => 100, 'amount_paid' => 100,
        'payment_status' => 'paid', 'status' => 'confirmed',
    ]);
    $cleanup_bookings[] = $ref_booking;
    TAP_Booking_Meta::update($ref_booking, '_tap_referrer_user_id', $referrer);
    TAP_Booking_Meta::update($ref_booking, '_tap_referral_points_original', 100);
    $wpdb->insert(TAP_Customer_Referrals::table(), [
        'referrer_user_id' => $referrer, 'referred_user_id' => $referrer,
        'referral_code' => 'MSREF' . strtoupper($sfx), 'booking_id' => $ref_booking,
        'status' => 'rewarded', 'discount_amount' => 0, 'points_awarded' => 100,
    ]);
    TAP_Loyalty::award($referrer, 100, 'referral', $ref_booking);
    tap_t_assert(100 === (int) TAP_Loyalty::balance($referrer), 'referral points credited');
    TAP_Loyalty::award($referrer, 100, 'referral', $ref_booking);
    tap_t_assert(100 === (int) TAP_Loyalty::balance($referrer), 'duplicate loyalty award is idempotent');

    $wpdb->update($wpdb->prefix . 'tap_bookings', ['refund_amount' => 50, 'amount_paid' => 50], ['id' => $ref_booking]);
    TAP_Customer_Referrals::on_payment_partially_refunded($ref_booking, 'paypal', 'REF-POINTS', 50);
    tap_t_assert(50 === (int) TAP_Loyalty::balance($referrer), 'partial refund claws back half the referral points');
    TAP_Customer_Referrals::on_payment_partially_refunded($ref_booking, 'paypal', 'REF-POINTS', 50);
    tap_t_assert(50 === (int) TAP_Loyalty::balance($referrer), 'replayed partial clawback does not deduct twice');

    $wpdb->update($wpdb->prefix . 'tap_bookings', ['refund_amount' => 100, 'amount_paid' => 0, 'payment_status' => 'refunded', 'status' => 'refunded'], ['id' => $ref_booking]);
    TAP_Customer_Referrals::on_payment_refunded($ref_booking, 'paypal', 'REF-POINTS-FULL');
    tap_t_assert(0 === (int) TAP_Loyalty::balance($referrer), 'full refund claws back all referral points');
}

/* --- 8) finance exceptions read the dedicated meta table; completed payouts
        cannot be settled twice ------------------------------------------------ */
$exc_booking = tap_t_seed_booking([
    'booking_code' => 'MS-EXC-' . $sfx, 'total_amount' => 100,
    'payment_status' => 'paid', 'status' => 'confirmed',
]);
$cleanup_bookings[] = $exc_booking;
TAP_Booking_Meta::update($exc_booking, '_tap_refund_error', 'boom-dedicated-' . $sfx);
$found_exc = false;
foreach ((array) TAP_Finance_Exceptions::issues() as $issue) {
    if ((int) ($issue['booking'] ?? 0) === (int) $exc_booking && false !== strpos((string) ($issue['detail'] ?? ''), 'boom-dedicated')) {
        $found_exc = true;
        break;
    }
}
tap_t_assert($found_exc, 'finance exceptions surface refund errors from the dedicated booking-meta table');

$db_booking = tap_t_seed_booking([
    'booking_code' => 'MS-DBL-' . $sfx, 'total_amount' => 100,
    'commission_amount' => 10, 'commission_status' => 'owed',
    'payment_status' => 'paid', 'status' => 'confirmed',
]);
$cleanup_bookings[] = $db_booking;
$wpdb->insert($wpdb->prefix . 'tap_commission_payments', [
    'agency_id' => (int) TAP_Booking::get_booking($db_booking)->agency_id,
    'amount' => 10, 'booking_ids' => (string) $db_booking,
    'method' => 'bank_transfer', 'source' => 'admin', 'status' => 'completed',
    'paid_at' => current_time('mysql'),
]);
$other_payout = (int) $wpdb->insert_id;
TAP_Payouts::set_links($other_payout, [$db_booking]);
$wpdb->insert($wpdb->prefix . 'tap_commission_payments', [
    'agency_id' => (int) TAP_Booking::get_booking($db_booking)->agency_id,
    'amount' => 10, 'booking_ids' => (string) $db_booking,
    'method' => 'bank_transfer', 'source' => 'agency', 'status' => 'pending',
]);
$pending_payout = (int) $wpdb->insert_id;
TAP_Payouts::set_links($pending_payout, [$db_booking]);
tap_t_assert(true === TAP_Payouts::complete($pending_payout), 'agency-source payout completes');
$pending_row = $wpdb->get_row($wpdb->prepare('SELECT amount FROM ' . $wpdb->prefix . 'tap_commission_payments WHERE id = %d', $pending_payout));
tap_t_assert($pending_row && abs((float) $pending_row->amount) < 0.01, 'booking already in a completed payout is not settled a second time');
tap_t_assert('owed' === TAP_Booking::get_booking($db_booking)->commission_status, 'double-settle guard leaves the commission state untouched for review');
$found_inv = false;
foreach ((array) TAP_Money_Ledger::check_invariants() as $issue) {
    if ((int) ($issue['booking'] ?? 0) === (int) $db_booking && false !== strpos((string) ($issue['type'] ?? ''), 'Payout completado')) {
        $found_inv = true;
        break;
    }
}
tap_t_assert($found_inv, 'ledger invariant flags a completed payout whose booking is still owed');
$wpdb->delete(TAP_Payouts::link_table(), ['payout_id' => $other_payout]);
$wpdb->delete(TAP_Payouts::link_table(), ['payout_id' => $pending_payout]);
$wpdb->delete($wpdb->prefix . 'tap_commission_payments', ['id' => $other_payout]);
$wpdb->delete($wpdb->prefix . 'tap_commission_payments', ['id' => $pending_payout]);

$dm_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-dashboard-money.php');
tap_t_assert(false !== strpos($dm_src, "acquire_lock('commission_payout'"), 'dashboard commission settle uses the centralized payout lock');
tap_t_assert(false === strpos($dm_src, 'tap_payout_request_'), 'stale ad-hoc lock name is gone from commission settlements');

/* --- 9) loyalty redemption cannot double-spend a balance -------------------- */
$loyal_user = tap_t_make_subscriber();
if ($loyal_user > 0) {
    $cleanup_users[] = $loyal_user;
    $wpdb->delete($wpdb->prefix . 'tap_loyalty_points', ['user_id' => $loyal_user]);
    TAP_Loyalty::award($loyal_user, 100, 'booking', 987650);
    $first_redeem = TAP_Loyalty::redeem($loyal_user, 100);
    tap_t_assert(abs((float) $first_redeem - 1.0) < 0.01, 'first redemption spends the awarded points once');
    tap_t_assert(0 === (int) TAP_Loyalty::balance($loyal_user), 'balance is empty after redemption');
    tap_t_assert(0.0 === (float) TAP_Loyalty::redeem($loyal_user, 100), 'second redemption against an empty balance is refused');
    $loyal_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-loyalty.php');
    tap_t_assert(false !== strpos($loyal_src, "acquire_lock('loyalty'"), 'loyalty award/redeem serialize on the per-user lock');
}

/* --- 10) checkout currency is the booking's frozen currency; capture amounts
        are proven before activating sub/promo payments ----------------------- */
tap_t_assert(true === TAP_Payment::captured_amount_matches(10, (object) ['purchase_units' => [[ 'payments' => ['captures' => [[ 'amount' => (object) ['value' => '10.00', 'currency_code' => 'USD'] ]]]]]]), 'matching captured amount accepted');
tap_t_assert(false === TAP_Payment::captured_amount_matches(10, (object) ['purchase_units' => [[ 'payments' => ['captures' => [[ 'amount' => (object) ['value' => '20.00', 'currency_code' => 'USD'] ]]]]]]), 'mismatched captured amount rejected');
tap_t_assert(false === TAP_Payment::captured_amount_matches(10, (object) ['id' => 'CAP-NOAMT']), 'capture without an amount is never a match');

$noamt_order = 'ORD-MS-NOAMT-' . $sfx;
TAP_Payment::record_order($noamt_order, 'subscription', 987655, 10, 'created');
$cap_handler = new ReflectionMethod('TAP_Payment', 'handle_capture_completed');
$cap_handler->setAccessible(true);
$cap_handler->invoke(null, (object) ['resource' => (object) [
    'id' => 'CAP-MS-NOAMT-' . $sfx,
    'supplementary_data' => (object) ['related_ids' => (object) ['order_id' => $noamt_order]],
]]);
$noamt_row = TAP_Payment::resolve_order($noamt_order);
tap_t_assert($noamt_row && 'mismatch' === $noamt_row->status, 'amount-less subscription capture is flagged mismatch, not activated');
$wpdb->delete(TAP_Payment::orders_table(), ['paypal_order_id' => $noamt_order]);

$fx_booking = tap_t_seed_booking([
    'booking_code' => 'MS-FX-' . $sfx, 'total_amount' => 100, 'amount_paid' => 30,
    'currency' => 'EUR', 'payment_status' => 'partial', 'status' => 'confirmed',
]);
$cleanup_bookings[] = $fx_booking;
tap_t_guard_paypal_credentials();
update_option('tap_paypal_client_id', 'tap-e2e-client');
update_option('tap_paypal_secret', 'tap-e2e-secret');
tap_t_install_paypal_mock();
$pp_order = TAP_PayPal::create_order($fx_booking, home_url('/checkout'), home_url('/'));
$pp_body = null;
foreach ((array) ($GLOBALS['tap_pp_log'] ?? []) as $entry) {
    if (preg_match('#/v2/checkout/orders$#', (string) $entry['url'])) {
        $pp_body = json_decode((string) ($entry['args']['body'] ?? ''), true);
    }
}
tap_t_assert(is_array($pp_order) && 'EUR' === ($pp_body['purchase_units'][0]['amount']['currency_code'] ?? ''), 'PayPal order charges the booking currency, not the service current meta');
tap_t_assert(abs(70.0 - (float) ($pp_body['purchase_units'][0]['amount']['value'] ?? 0)) < 0.01, 'PayPal retry order charges only the outstanding balance');
$pp_ledger = !empty($pp_order['order_id']) ? TAP_Payment::resolve_order($pp_order['order_id']) : null;
tap_t_assert($pp_ledger && abs(70.0 - (float) $pp_ledger->amount) < 0.01, 'payment ledger records the charged balance for the retry order');
if (!empty($pp_order['order_id'])) {
    $wpdb->delete(TAP_Payment::orders_table(), ['paypal_order_id' => $pp_order['order_id']]);
}
tap_t_remove_paypal_mock();

$commerce_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-ajax-commerce.php');
tap_t_assert(false !== strpos($commerce_src, "!empty(\$booking->currency)"), 'Onvo checkout uses the booking frozen currency');
tap_t_assert(2 === substr_count($commerce_src, 'captured_amount_matches'), 'both AJAX capture handlers verify the captured amount');

/* --- 11) only active extras of the booked service are ever charged ---------- */
$extra_tour = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => 'MS Extras ' . $sfx]);
if ((int) $extra_tour > 0) {
    $cleanup_posts[] = (int) $extra_tour;
    $ex_active = TAP_Service_Extras::create(['service_type' => 'tap_tour', 'service_id' => (int) $extra_tour, 'name' => 'MS Active', 'price' => 10, 'is_per_person' => 1, 'is_active' => 1]);
    $ex_inactive = TAP_Service_Extras::create(['service_type' => 'tap_tour', 'service_id' => (int) $extra_tour, 'name' => 'MS Inactive', 'price' => 99, 'is_active' => 0]);
    $ex_other = TAP_Service_Extras::create(['service_type' => 'tap_tour', 'service_id' => 999999, 'name' => 'MS Other', 'price' => 77, 'is_active' => 1]);
    $effective = TAP_Service_Extras::effective_ids([$ex_active, $ex_inactive, $ex_other], 'tap_tour', (int) $extra_tour);
    tap_t_assert([$ex_active] === array_map('intval', $effective), 'effective_ids drops inactive and foreign-service extras');
    tap_t_assert(abs(0.0 - TAP_Service_Extras::total_for([$ex_inactive], 1, 0, 'tap_tour', (int) $extra_tour)) < 0.01, 'inactive extra is never charged');
    tap_t_assert(abs(20.0 - TAP_Service_Extras::total_for([$ex_active], 2, 0, 'tap_tour', (int) $extra_tour)) < 0.01, 'active per-service extra is charged once from the memoized list');
    if ($ex_active) {
        TAP_Service_Extras::delete((int) $ex_active);
    }
    if ($ex_inactive) {
        TAP_Service_Extras::delete((int) $ex_inactive);
    }
    if ($ex_other) {
        TAP_Service_Extras::delete((int) $ex_other);
    }
}

/* --- 12) get_booking always reads fresh (memo was reverted: correctness) ---- */
$memo_booking = tap_t_seed_booking([
    'booking_code' => 'MS-MEMO-' . $sfx, 'total_amount' => 100,
    'payment_status' => 'pending', 'status' => 'confirmed', 'commission_status' => 'waiting',
]);
$cleanup_bookings[] = $memo_booking;
$first_read = TAP_Booking::get_booking($memo_booking);
$first_read->total_amount = 9999;
$second_read = TAP_Booking::get_booking($memo_booking);
tap_t_assert(abs(100.0 - (float) $second_read->total_amount) < 0.01, 'caller mutations never leak into later reads');
// An external/direct writer in the same request must be visible immediately:
// this is exactly the scenario a naive memo got wrong (money ledger + CAS).
$wpdb->update($wpdb->prefix . 'tap_bookings', ['payment_status' => 'refunded', 'amount_paid' => 0], ['id' => $memo_booking]);
$fresh = TAP_Booking::get_booking($memo_booking);
tap_t_assert($fresh && 'refunded' === $fresh->payment_status, 'direct external writes are visible on the next read (no stale memo)');
$refused = TAP_Money_State::transition_payment($memo_booking, 'paid', 'test');
tap_t_assert(is_wp_error($refused) && 'invalid_transition' === $refused->get_error_code(), 'money-state machine sees the fresh state and refuses refunded→paid');

/* --- 13) disputed bookings are withheld from agency earnings until resolved -- */
$disp_agency = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'MS Disp ' . $sfx]);
$cleanup_posts[] = (int) $disp_agency;
update_post_meta($disp_agency, '_tap_agency_user_id', (int) $admin_uid);
TAP_Approval::approve($disp_agency);
$disp_booking = tap_t_seed_booking([
    'booking_code' => 'MS-DISP-' . $sfx, 'agency_id' => (int) $disp_agency,
    'service_type' => 'tap_tour', 'service_id' => 75,
    'total_amount' => 100, 'booking_fee' => 0, 'insurance_premium' => 0,
    'commission_amount' => 10, 'commission_percent' => 10, 'commission_status' => 'owed',
    'payment_status' => 'paid', 'status' => 'confirmed',
]);
$cleanup_bookings[] = $disp_booking;
$earn_before = TAP_Agency_Payouts::earnings((int) $disp_agency);
tap_t_assert(abs(90.0 - (float) $earn_before['available']) < 0.01, 'paid booking is available before any dispute');
$disp_id = TAP_Disputes::open((int) $disp_booking, 0, '', 'service_quality', 'Prueba ' . $sfx);
tap_t_assert((int) $disp_id > 0, 'dispute opened on the booking');
$earn_open = TAP_Agency_Payouts::earnings((int) $disp_agency);
tap_t_assert(abs(0.0 - (float) $earn_open['available']) < 0.01 && abs(0.0 - (float) $earn_open['net']) < 0.01, 'open dispute withholds the booking from agency earnings/available');
TAP_Agency_Payouts::save_payout_details((int) $disp_agency, [
    'holder' => 'MS Disp ' . $sfx, 'method' => 'transfer_local',
    'bank' => 'Banco Prueba', 'account_number' => 'CR00-0000-0000', 'currency' => 'USD',
]);
$req_disp = TAP_Agency_Payouts::request((int) $disp_agency, (int) $admin_uid);
tap_t_assert(is_wp_error($req_disp) && 'nothing_to_pay' === $req_disp->get_error_code(), 'agency cannot request payout while the only balance is disputed');
TAP_Disputes::resolve((int) $disp_id, TAP_Disputes::FOR_AGENCY, 'A favor');
$earn_after = TAP_Agency_Payouts::earnings((int) $disp_agency);
tap_t_assert(abs(90.0 - (float) $earn_after['available']) < 0.01, 'resolved dispute restores the balance to the agency');
$wpdb->delete($wpdb->prefix . 'tap_disputes', ['booking_id' => $disp_booking]);
$wpdb->delete($wpdb->prefix . 'tap_agencies', ['user_id' => (int) $admin_uid, 'name' => 'MS Disp ' . $sfx]);

/* --- cleanup ----------------------------------------------------------------- */
foreach ($cleanup_affiliates as $aid) {
    $wpdb->query('DELETE FROM ' . TAP_Affiliates::payout_items_table() . ' WHERE payout_id IN (SELECT id FROM ' . TAP_Affiliates::payouts_table() . ' WHERE affiliate_id = ' . (int) $aid . ')');
    $wpdb->delete(TAP_Affiliates::payouts_table(), ['affiliate_id' => (int) $aid]);
    $wpdb->delete(TAP_Affiliates::conv_table(), ['affiliate_id' => (int) $aid]);
    $wpdb->delete(TAP_Affiliates::clicks_table(), ['affiliate_id' => (int) $aid]);
    $wpdb->delete(TAP_Affiliates::table(), ['id' => (int) $aid]);
}
foreach ($cleanup_coupons as $cid) {
    if ($cid) {
        TAP_Coupons::delete((int) $cid);
    }
}
tap_t_cleanup_bookings($cleanup_bookings);
$wpdb->delete($wpdb->prefix . 'tap_loyalty_points', ['user_id' => (int) ($referrer ?? 0)]);
if (!empty($loyal_user)) {
    $wpdb->delete($wpdb->prefix . 'tap_loyalty_points', ['user_id' => (int) $loyal_user]);
}
$wpdb->query($wpdb->prepare('DELETE FROM ' . TAP_Customer_Referrals::table() . ' WHERE referral_code = %s', 'MSREF' . strtoupper($sfx)));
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
foreach ([$bad_order ?? '', $over_order ?? '', $missing_order ?? '', $rem_order ?? ''] as $oid) {
    if ('' !== $oid) {
        $wpdb->delete(TAP_Payment::orders_table(), ['paypal_order_id' => $oid]);
    }
}
update_option('tap_onvo_secret_key', $orig_onvo_secret);
update_option('tap_paypal_client_id', $orig_pp_client);
update_option('tap_paypal_secret', $orig_pp_secret);
wp_set_current_user($orig_uid);
tap_t_finish();
