<?php
/**
 * suite_booking_flow.php — Fase C: full booking lifecycle.
 * create -> confirm -> pay -> completed, plus cancel/refund, stale-cancel
 * cron and the booking fee engine. Site-agnostic (discovered service + user).
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$booking_ids = [];
$uid = tap_t_make_subscriber();
tap_t_assert($uid > 0, 'created throwaway client user');

list($service_id, $service_type) = tap_t_find_service(true);
tap_t_assert($service_id > 0 && $service_type !== '', "discovered a published service (id={$service_id}, {$service_type})");

$in  = gmdate('Y-m-d', strtotime('+18 days'));
$out = gmdate('Y-m-d', strtotime('+21 days'));

// 1) create -> pending -> confirm -> pay -> completed ------------------------
wp_set_current_user($uid);
$res = TAP_Booking::create([
    'service_type' => $service_type,
    'service_id'   => $service_id,
    'check_in'     => $in,
    'check_out'    => $out,
    'adults'       => 2,
    'children'     => 0,
    'total_amount' => 120,
    'notes'        => 'fase c flow e2e',
]);
wp_set_current_user(0);
tap_t_assert(!is_wp_error($res) && !empty($res['booking_code']), 'create() returned booking code');
$idA = (int) $res['booking_id'];
$booking_ids[] = $idA;
$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}tap_bookings WHERE id = %d", $idA));
tap_t_assert($row !== null && in_array($row->status, ['pending', 'confirmed'], true), 'booking starts pending (or auto-confirmed)');
tap_t_assert($row !== null && (int) $row->client_id === $uid, 'booking stored for current user');
tap_t_assert($row !== null && abs(strtotime($row->created_at) - strtotime(current_time('mysql'))) < 120, 'create() stamps created_at on the WP-local clock (not the MySQL server tz)');

// get_booking() + get_booking_by_code() roundtrip
tap_t_assert((int) TAP_Booking::get_booking($idA)->id === $idA, 'get_booking returns the row');
$by_code = TAP_Booking::get_booking_by_code($res['booking_code']);
tap_t_assert($by_code !== null && (int) $by_code->id === $idA, 'get_booking_by_code roundtrips');

// confirm
tap_t_assert(true === TAP_Booking::update_status($idA, 'confirmed'), 'update_status(confirmed) ok');
tap_t_assert('confirmed' === $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}tap_bookings WHERE id=%d", $idA)), 'status persisted as confirmed');

// invalid transitions rejected
$bad = TAP_Booking::update_status($idA, 'exploded');
tap_t_assert(is_wp_error($bad) && $bad->get_error_code() === 'invalid_status', 'invalid status rejected');

// pay
tap_t_assert(true === TAP_Booking::update_payment_status($idA, 'paid'), 'update_payment_status(paid) ok');
tap_t_assert('paid' === $wpdb->get_var($wpdb->prepare("SELECT payment_status FROM {$wpdb->prefix}tap_bookings WHERE id=%d", $idA)), 'payment_status persisted as paid');

// complete
tap_t_assert(true === TAP_Booking::update_status($idA, 'completed'), 'update_status(completed) ok');

// 2) cancel on a paid booking -> cancelled + refunded -------------------------
wp_set_current_user($uid);
$resB = TAP_Booking::create([
    'service_type' => $service_type,
    'service_id'   => $service_id,
    'check_in'     => $in,
    'check_out'    => $out,
    'adults'       => 1,
    'total_amount' => 80,
]);
tap_t_assert(!is_wp_error($resB) && !empty($resB['booking_id']), 'second booking created for cancel flow');
$idB = (int) $resB['booking_id'];
$booking_ids[] = $idB;
tap_t_assert(true === TAP_Booking::update_payment_status($idB, 'paid'), 'second booking marked paid');
tap_t_assert(true === TAP_Booking::client_cancel_request($idB, $uid), 'client cancel ok on paid booking');
wp_set_current_user(0);
$cancel_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}tap_bookings WHERE id=%d", $idB));
tap_t_assert($cancel_row && $cancel_row->status === 'cancelled' && $cancel_row->payment_status === 'refunded', 'cancel sets cancelled + refunded');
tap_t_assert($cancel_row && $cancel_row->cancelled_by === 'client' && $cancel_row->cancel_requested_at, 'cancel records cancelled_by/at');
$again = TAP_Booking::client_cancel_request($idB, $uid);
wp_set_current_user(0);
tap_t_assert(is_wp_error($again) && $again->get_error_code() === 'bad_status', 'already-cancelled booking cannot be cancelled again');

// 3) cancel_stale_bookings() cancels only old pending rows --------------------
$old_hours = get_option('tap_stale_booking_hours', 24);
$old_hold = get_option('tap_payment_hold_minutes', null);
update_option('tap_stale_booking_hours', 2);
// The hold window also releases pending holds: a short configured hold would
// cancel the "fresh" 10-minute fixture. Pin it for the assertions.
update_option('tap_payment_hold_minutes', 30);
$stale = $wpdb->insert($wpdb->prefix . 'tap_bookings', [
    'booking_code'      => 'STALE-' . wp_generate_password(6, false),
    'agency_id'         => tap_t_test_agency(),
    'client_id'         => $uid,
    'service_type'      => $service_type,
    'service_id'        => $service_id,
    'check_in'          => $in,
    'check_out'         => $out,
    'adults'            => 1,
    'total_amount'      => 40,
    'commission_amount' => 4,
    'commission_percent'=> 10,
    'status'            => 'pending',
    'created_at'        => date('Y-m-d H:i:s', current_time('timestamp') - 5 * HOUR_IN_SECONDS),
]);
$stale_id = (int) $wpdb->insert_id;
$booking_ids[] = $stale_id;
$fresh = $wpdb->insert($wpdb->prefix . 'tap_bookings', [
    'booking_code'      => 'FRESH-' . wp_generate_password(6, false),
    'agency_id'         => tap_t_test_agency(),
    'client_id'         => $uid,
    'service_type'      => $service_type,
    'service_id'        => $service_id,
    'check_in'          => $in,
    'check_out'         => $out,
    'adults'            => 1,
    'total_amount'      => 40,
    'commission_amount' => 4,
    'commission_percent'=> 10,
    'status'            => 'pending',
    'created_at'        => date('Y-m-d H:i:s', current_time('timestamp') - 10 * MINUTE_IN_SECONDS),
]);
$fresh_id = (int) $wpdb->insert_id;
$booking_ids[] = $fresh_id;
TAP_Booking::cancel_stale_bookings();
tap_t_assert('cancelled' === $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}tap_bookings WHERE id=%d", $stale_id)), 'stale pending booking cancelled');
tap_t_assert('pending' === $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}tap_bookings WHERE id=%d", $fresh_id)), 'recent pending booking kept');

// request-to-book stale rows must auto-cancel too and record a reason
$stale_req = $wpdb->insert($wpdb->prefix . 'tap_bookings', [
    'booking_code'      => 'REQSTALE-' . wp_generate_password(6, false),
    'agency_id'         => tap_t_test_agency(),
    'client_id'         => $uid,
    'service_type'      => $service_type,
    'service_id'        => $service_id,
    'check_in'          => $in,
    'check_out'         => $out,
    'adults'            => 1,
    'total_amount'      => 40,
    'commission_amount' => 4,
    'commission_percent'=> 10,
    'status'            => 'request',
    'created_at'        => date('Y-m-d H:i:s', current_time('timestamp') - 5 * HOUR_IN_SECONDS),
]);
$stale_req_id = (int) $wpdb->insert_id;
$booking_ids[] = $stale_req_id;
TAP_Booking::cancel_stale_bookings();
$req_row = $wpdb->get_row($wpdb->prepare("SELECT status, cancel_reason FROM {$wpdb->prefix}tap_bookings WHERE id=%d", $stale_req_id));
tap_t_assert($req_row && 'cancelled' === $req_row->status, 'stale request-to-book booking auto-cancelled');
tap_t_assert($req_row && !empty($req_row->cancel_reason), 'auto-cancel stores a cancellation reason');

// agency-style decline persists the rejection reason
$decline = $wpdb->insert($wpdb->prefix . 'tap_bookings', [
    'booking_code'      => 'DECL-' . wp_generate_password(6, false),
    'agency_id'         => tap_t_test_agency(),
    'client_id'         => $uid,
    'service_type'      => $service_type,
    'service_id'        => $service_id,
    'check_in'          => $in,
    'check_out'         => $out,
    'adults'            => 1,
    'total_amount'      => 40,
    'commission_amount' => 4,
    'commission_percent'=> 10,
    'status'            => 'request',
    'created_at'        => current_time('mysql'),
]);
$decline_id = (int) $wpdb->insert_id;
$booking_ids[] = $decline_id;
$res = TAP_Booking::update_status($decline_id, 'cancelled', 'Sin disponibilidad en esas fechas');
$dl_row = $wpdb->get_row($wpdb->prepare("SELECT status, cancel_reason FROM {$wpdb->prefix}tap_bookings WHERE id=%d", $decline_id));
tap_t_assert($res === true && $dl_row && 'cancelled' === $dl_row->status, 'request declined via update_status');
tap_t_assert($dl_row && 'Sin disponibilidad en esas fechas' === $dl_row->cancel_reason, 'rejection reason stored and readable');

update_option('tap_stale_booking_hours', $old_hours);
if (null === $old_hold) { delete_option('tap_payment_hold_minutes'); } else { update_option('tap_payment_hold_minutes', $old_hold); }

// 4) booking fee: none / fixed / percent --------------------------------------
$orig_type  = get_option('tap_booking_fee_type', 'none');
$orig_value = get_option('tap_booking_fee_value', 0);
update_option('tap_booking_fee_type', 'none');
update_option('tap_booking_fee_value', 5);
tap_t_assert(TAP_Booking::get_booking_fee(120) === 0.0, 'fee none -> 0');
update_option('tap_booking_fee_type', 'fixed');
tap_t_assert(TAP_Booking::get_booking_fee(120) === 5.0, 'fee fixed 5 -> 5');
update_option('tap_booking_fee_type', 'percent');
update_option('tap_booking_fee_value', 10);
tap_t_assert(TAP_Booking::get_booking_fee(120) === 12.0, 'fee percent 10 -> 12');
update_option('tap_booking_fee_type', $orig_type);
update_option('tap_booking_fee_value', $orig_value);

// 5) Expired hold frees its seat on demand (checkout/voucher), not only cron --
$expire_tour = wp_insert_post([
    'post_type'   => 'tap_tour',
    'post_status' => 'publish',
    'post_title'  => 'Flow Expire E2E',
]);
$expire_slot = 0;
if ($expire_tour && !is_wp_error($expire_tour)) {
    update_post_meta($expire_tour, '_tap_tour_price_adult', 50);
    update_post_meta($expire_tour, '_tap_tour_capacity', 8);
    update_post_meta($expire_tour, '_tap_tour_min_people', 1);
    update_post_meta($expire_tour, '_tap_tour_max_people', 8);
    $expire_date = gmdate('Y-m-d', strtotime('+26 days'));
    $expire_slot = TAP_Tour_Availability::create_slot([
        'service_type' => 'tap_tour',
        'service_id'   => (int) $expire_tour,
        'date'         => $expire_date,
        'time_slot'    => '09:00:00',
        'capacity'     => 6,
        'price'        => 50,
    ]);
    $expire_res = TAP_Booking::create([
        'service_type' => 'tap_tour',
        'service_id'   => (int) $expire_tour,
        'slot_id'      => (int) $expire_slot,
        'check_in'     => $expire_date,
        'check_out'    => $expire_date,
        'adults'       => 2,
        'children'     => 0,
        'guest_name'   => 'Expire Flow',
        'guest_email'  => 'expire-flow-' . wp_generate_password(5, false) . '@example.test',
    ]);
    tap_t_assert(!is_wp_error($expire_res), 'booking with slot created for expiry test');
    if (!is_wp_error($expire_res)) {
        $expire_id = (int) $expire_res['booking_id'];
        $booking_ids[] = $expire_id;
        $booked_before = TAP_Tour_Availability::get_slot($expire_slot);
        tap_t_assert($booked_before && (int) $booked_before->booked === 2, 'slot seats held before expiry');
        TAP_Booking_Meta::update($expire_id, '_tap_payment_due_at', date('Y-m-d H:i:s', current_time('timestamp') - 40 * MINUTE_IN_SECONDS));
        TAP_Booking_Meta::update($expire_id, '_tap_payment_window_minutes', 30);
        $expire_booking = TAP_Booking::get_booking($expire_id);
        tap_t_assert(!TAP_Booking::is_payable($expire_booking), 'expired payment window is not payable');
        tap_t_assert(TAP_Booking::expire_if_unpaid($expire_booking), 'expire_if_unpaid cancels the expired booking');
        $expired_row = TAP_Booking::get_booking($expire_id);
        tap_t_assert($expired_row && 'cancelled' === $expired_row->status, 'expired booking marked cancelled immediately');
        $booked_after = TAP_Tour_Availability::get_slot($expire_slot);
        tap_t_assert($booked_after && (int) $booked_after->booked === 0, 'expired booking releases its seats immediately');
    }
}
if ($expire_slot) {
    TAP_Tour_Availability::delete_slot((int) $expire_slot);
}
if ($expire_tour && !is_wp_error($expire_tour)) {
    wp_delete_post((int) $expire_tour, true);
}

tap_t_cleanup_bookings($booking_ids);
wp_delete_user($uid);
tap_t_finish();