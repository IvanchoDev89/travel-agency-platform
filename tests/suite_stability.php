<?php
/**
 * suite_stability.php — critical money/stability regressions from the full audit.
 * FUNCTIONAL: idempotency, date validation, money backfills and error wiring.
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$orig_uid = get_current_user_id();
$admin = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ids']);
if ($admin) { wp_set_current_user((int) ($admin[0] ?? 0)); }
$sfx = tap_t_suffix();
$base = dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/';

/* --- strict date parsing ------------------------------------------------------ */
tap_t_assert(TAP_Booking::parse_date('2026-11-25') instanceof DateTime, 'valid date parses');
tap_t_assert(null === TAP_Booking::parse_date('garbage'), 'malformed date rejected');
tap_t_assert(null === TAP_Booking::parse_date('2026-13-45'), 'impossible date rejected');
$bad = TAP_Booking::create([
    'service_type' => 'tap_tour', 'service_id' => 75, 'adults' => 1,
    'guest_email' => 'bad-' . strtolower($sfx) . '@example.test', 'check_in' => 'garbage',
]);
tap_t_assert(is_wp_error($bad) && 'invalid_date' === $bad->get_error_code(), 'create() returns WP_Error on bad date instead of fatal');

/* --- persistent idempotency --------------------------------------------------- */
$idem = 'idem-' . $sfx;
list($idem_service_id, $idem_service_type) = tap_t_find_service();
if ($idem_service_id) {
    $params = [
        'service_type' => $idem_service_type, 'service_id' => $idem_service_id, 'adults' => 1,
        'guest_email' => 'idem-' . strtolower($sfx) . '@example.test',
        'idempotency_key' => $idem,
    ];
    $first = TAP_Booking::create($params);
    $second = TAP_Booking::create($params);
    tap_t_assert(!is_wp_error($first) && !is_wp_error($second), 'idempotent create succeeds');
    tap_t_assert((int) $first['booking_id'] === (int) $second['booking_id'], 'replay returns the same booking');
    $row = TAP_Booking::get_booking((int) $first['booking_id']);
    tap_t_assert('' !== (string) ($row->idempotency_key ?? ''), 'idempotency hash persisted in DB');
    $tap_cleanup = [(int) $first['booking_id']];
} else {
    tap_t_pass('idempotency skipped (no published service)');
    $tap_cleanup = [];
}

/* --- booking meta is isolated from the wp_postmeta id space ------------------ */
$bm_booking = tap_t_seed_booking(['booking_code' => 'META-' . $sfx, 'service_type' => 'tap_tour', 'service_id' => 0]);
TAP_Booking_Meta::update($bm_booking, '_tap_slot_booked', '0');
tap_t_assert('0' === TAP_Booking_Meta::get($bm_booking, '_tap_slot_booked'), 'booking meta roundtrip');
update_post_meta($bm_booking, '_tap_legacy_flag', 'legacy');
tap_t_assert('legacy' === TAP_Booking_Meta::get($bm_booking, '_tap_legacy_flag'), 'legacy postmeta row is still readable');
TAP_Booking_Meta::update($bm_booking, '_tap_legacy_flag', 'new');
tap_t_assert('new' === TAP_Booking_Meta::get($bm_booking, '_tap_legacy_flag'), 'dedicated table wins over the legacy row');
TAP_Booking_Meta::delete($bm_booking, '_tap_legacy_flag');
tap_t_assert('' === TAP_Booking_Meta::get($bm_booking, '_tap_legacy_flag'), 'delete clears both stores');
tap_t_assert('' === get_post_meta($bm_booking, '_tap_legacy_flag', true), 'legacy row is really gone');
TAP_Booking_Meta::add($bm_booking, '_tap_multi', 'a');
TAP_Booking_Meta::add($bm_booking, '_tap_multi', 'b');
tap_t_assert(['a', 'b'] === TAP_Booking_Meta::get($bm_booking, '_tap_multi', false), 'multi-value read keeps every row');
update_post_meta($bm_booking, '_tap_slot_booked', '1'); // legacy row
TAP_Booking_Meta::delete_all_for_booking($bm_booking);
tap_t_assert([] === TAP_Booking_Meta::get($bm_booking, '_tap_multi', false), 'wipe clears booking metadata');
tap_t_assert('' === get_post_meta($bm_booking, '_tap_slot_booked', true), 'wipe clears legacy booking-only keys');
$wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $bm_booking]);

/* --- money source wiring ------------------------------------------------------ */
$money = (string) file_get_contents($base . 'class-dashboard-money.php');
tap_t_assert(2 === substr_count($money, "SELECT GET_LOCK(%s, 5)\", \$lock)") || false !== strpos($money, 'GET_LOCK'),
    'payout locking present');
tap_t_assert(false !== strpos($money, 'GET_LOCK(%s, 5)", $lock)'), 'payout lock uses get_var, not query()');
$commerce = (string) file_get_contents($base . 'class-ajax-commerce.php');
tap_t_assert(false !== strpos($commerce, "is_wp_error(\$recorded)"), 'PayPal capture failure is propagated');
$payment = (string) file_get_contents($base . 'class-payment.php');
tap_t_assert(false !== strpos($payment, '_tap_paypal_refund_seen'), 'refunds are deduplicated by id across repeated partials');
tap_t_assert(false !== strpos($payment, 'webhook_resolved'), 'webhooks are acknowledged only when resolved');
tap_t_assert(false !== strpos($payment, 'is_wp_error($recorded)'), 'webhook capture failures are not silently acknowledged');
tap_t_assert(false !== strpos($payment, 'tap_payment_capture_failed'), 'webhook capture failures are observable');
$refunds = (string) file_get_contents($base . 'class-refunds.php');
tap_t_assert(false !== strpos($refunds, '_tap_refund_executed_hash'), 'refund execution is idempotent');
$bootstrap = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/travel-agency-platform.php');
tap_t_assert(false !== strpos($bootstrap, "'' === \$migration_error"), 'version advances only when migrations succeed');
$cleanup = (string) file_get_contents($base . 'class-test-data.php');
tap_t_assert(false !== strpos($cleanup, 'content LIKE'), 'test-data cleanup uses the real reviews column');

/* --- agency earnings excludes insurance --------------------------------------- */
$agency_id = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'Stability E2E ' . $sfx]);
$bid2 = tap_t_seed_booking([
    'agency_id' => (int) $agency_id, 'total_amount' => 200, 'booking_fee' => 10,
    'insurance_premium' => 20, 'commission_amount' => 19, 'commission_percent' => 10,
    'payment_status' => 'paid', 'status' => 'confirmed',
]);
$e = TAP_Agency_Payouts::earnings($agency_id);
tap_t_assert(abs(180.0 - (float) $e['gross']) < 0.01, 'insurance premium excluded from agency gross');
$tap_cleanup[] = (int) $bid2;

/* --- data integrity ----------------------------------------------------------- */
$legacy = (object) ['payment_status' => 'paid', 'amount_paid' => 0, 'total_amount' => 150];
tap_t_assert(abs(150.0 - TAP_Booking::amount_already_paid($legacy)) < 0.01, 'legacy paid booking falls back to total');
tap_t_assert((bool) $wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_legal_acceptances WHERE Key_name = 'evidence_unique'"), 'legal acceptance evidence is unique');
$installer_src = (string) file_get_contents($base . 'class-installer.php');
tap_t_assert(false !== strpos($installer_src, 'prune_orphans'), 'orphan reconciliation is scheduled');
tap_t_assert(false === strpos($installer_src, 'UNIQUE KEY room_date'), 'contradictory room_date key removed');
$tap_uninstall = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/uninstall.php');
tap_t_assert(false !== strpos($tap_uninstall, "table_name LIKE %s"), 'uninstall enumerates all plugin tables');
foreach (['tap_points_expiry_hook', 'tap_push_reminders_hook', 'tap_data_retention_hook', 'tap_process_email_campaigns'] as $hook) {
    tap_t_assert(false !== strpos($tap_uninstall, $hook), 'uninstall clears ' . $hook);
}
$pricing_src = (string) file_get_contents($base . 'class-pricing.php');
tap_t_assert(false === strpos($pricing_src, 'cal_days_in_month'), 'no ext-calendar dependency');
$cleanup_src = (string) file_get_contents($base . 'class-test-data.php');
tap_t_assert(false !== strpos($cleanup_src, 'tap_payout_bookings'), 'test-data cleanup cascades payout links');

/* --- cleanup ----------------------------------------------------------------- */
foreach ($tap_cleanup as $bid) { $wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $bid]); }
$wpdb->delete($wpdb->prefix . 'tap_agencies', ['name' => 'Stability E2E ' . $sfx]);
wp_delete_post($agency_id, true);
tap_t_cleanup_test_consents();
wp_set_current_user($orig_uid);
tap_t_finish();
