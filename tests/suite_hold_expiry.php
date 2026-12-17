<?php
/**
 * suite_hold_expiry.php — 30-minute payment hold expiry regressions.
 * FUNCTIONAL: expired unpaid holds release immediately on availability checks
 * and booking creation (rooms + tour slots), auto-confirmed unpaid rows
 * expire too, and the 5-minute cron sweep is wired.
 * Run: wp --path="<site>/app/public" eval-file tests/suite_hold_expiry.php
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$orig_uid = get_current_user_id();
$cleanup_posts = [];
$cleanup_bookings = [];
$cleanup_slots = [];

$agency = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'Hold Agency ' . $sfx]);
$cleanup_posts[] = (int) $agency;
update_post_meta($agency, TAP_Approval::STATUS_META, TAP_Approval::APPROVED);
update_post_meta($agency, TAP_Approval::ACTIVE_META, '1');
update_post_meta($agency, '_tap_agency_commission', 10);

$acc = wp_insert_post(['post_type' => 'tap_accommodation', 'post_status' => 'publish', 'post_title' => 'Hold Acc ' . $sfx]);
$cleanup_posts[] = (int) $acc;
update_post_meta($acc, '_tap_acc_agency_id', (int) $agency);
update_post_meta($acc, '_tap_acc_is_active', '1');
update_post_meta($acc, '_tap_acc_currency', 'USD');

$room = wp_insert_post(['post_type' => 'tap_room', 'post_status' => 'publish', 'post_title' => 'Hold Room ' . $sfx]);
$cleanup_posts[] = (int) $room;
update_post_meta($room, '_tap_room_accommodation_id', (int) $acc);
update_post_meta($room, '_tap_room_inventory', 1);
update_post_meta($room, '_tap_room_price_per_night', 100);
update_post_meta($room, '_tap_room_is_active', '1');

$in = gmdate('Y-m-d', strtotime('+30 days'));
$out = gmdate('Y-m-d', strtotime('+32 days'));

/* --- 1) expired unpaid room hold releases on availability check + rebook --- */
wp_set_current_user(0);
$first = TAP_Booking::create([
    'service_type' => 'tap_accommodation', 'service_id' => (int) $acc, 'room_id' => (int) $room,
    'check_in' => $in, 'check_out' => $out, 'adults' => 1, 'children' => 0,
    'guest_name' => 'Hold One', 'guest_email' => 'hold1-' . $sfx . '@example.test',
]);
tap_t_assert(!is_wp_error($first) && !empty($first['booking_id']), 'first room hold created');
$first_id = is_wp_error($first) ? 0 : (int) $first['booking_id'];
if ($first_id) {
    $cleanup_bookings[] = $first_id;
    $avail_held = TAP_Booking_Pricing::get_room_availability((int) $room, $in, $out);
    tap_t_assert(!$avail_held['available'], 'unpaid hold blocks the room while the window is active');
    // Expire the hold (40 minutes past due, 30-minute window).
    TAP_Booking_Meta::update($first_id, '_tap_payment_due_at', date('Y-m-d H:i:s', current_time('timestamp') - 40 * MINUTE_IN_SECONDS));
    TAP_Booking_Meta::update($first_id, '_tap_payment_window_minutes', 30);
    $avail_after = TAP_Booking_Pricing::get_room_availability((int) $room, $in, $out);
    tap_t_assert($avail_after['available'], 'expired hold is released on the next availability check');
    $row = TAP_Booking::get_booking($first_id);
    tap_t_assert($row && 'cancelled' === $row->status, 'expired hold is marked cancelled');
}
$second = TAP_Booking::create([
    'service_type' => 'tap_accommodation', 'service_id' => (int) $acc, 'room_id' => (int) $room,
    'check_in' => $in, 'check_out' => $out, 'adults' => 1, 'children' => 0,
    'guest_name' => 'Hold Two', 'guest_email' => 'hold2-' . $sfx . '@example.test',
]);
tap_t_assert(!is_wp_error($second) && !empty($second['booking_id']), 'next traveller can book after the expired hold is released');
if (!is_wp_error($second) && !empty($second['booking_id'])) {
    $cleanup_bookings[] = (int) $second['booking_id'];
}

/* --- 2) auto-confirmed unpaid rows also expire ----------------------------- */
TAP_Booking::sweep_expired_holds();
$confirmed_hold = tap_t_seed_booking([
    'booking_code' => 'HOLD-CONF-' . $sfx, 'agency_id' => (int) $agency,
    'service_type' => 'tap_accommodation', 'service_id' => (int) $acc,
    'check_in' => $in, 'check_out' => $out,
    'total_amount' => 100, 'status' => 'confirmed', 'payment_status' => 'pending',
    'created_at' => date('Y-m-d H:i:s', current_time('timestamp') - 2 * HOUR_IN_SECONDS),
]);
$cleanup_bookings[] = $confirmed_hold;
TAP_Booking_Meta::update($confirmed_hold, '_tap_payment_due_at', date('Y-m-d H:i:s', current_time('timestamp') - 40 * MINUTE_IN_SECONDS));
TAP_Booking_Meta::update($confirmed_hold, '_tap_payment_window_minutes', 30);
TAP_Booking::sweep_expired_holds();
tap_t_assert('cancelled' === TAP_Booking::get_booking($confirmed_hold)->status, 'auto-confirmed unpaid hold expires via the sweep');
$fresh_confirmed = tap_t_seed_booking([
    'booking_code' => 'HOLD-FRESH-' . $sfx, 'agency_id' => (int) $agency,
    'total_amount' => 100, 'status' => 'confirmed', 'payment_status' => 'pending',
]);
$cleanup_bookings[] = $fresh_confirmed;
TAP_Booking::sweep_expired_holds();
tap_t_assert('confirmed' === TAP_Booking::get_booking($fresh_confirmed)->status, 'fresh confirmed hold is kept during its window');

/* --- 3) expired tour slot holds free their seats immediately --------------- */
$tour = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => 'Hold Tour ' . $sfx]);
$cleanup_posts[] = (int) $tour;
update_post_meta($tour, '_tap_tour_agency_id', (int) $agency);
update_post_meta($tour, '_tap_tour_price_adult', 100);
update_post_meta($tour, '_tap_tour_is_active', '1');
update_post_meta($tour, '_tap_tour_capacity', 10);
$tour_date = gmdate('Y-m-d', strtotime('+35 days'));
$slot_id = TAP_Tour_Availability::create_slot([
    'service_type' => 'tap_tour', 'service_id' => (int) $tour,
    'date' => $tour_date, 'time_slot' => '09:00:00', 'capacity' => 2,
]);
if ($slot_id) {
    $cleanup_slots[] = (int) $slot_id;
    $tour_booking = TAP_Booking::create([
        'service_type' => 'tap_tour', 'service_id' => (int) $tour, 'slot_id' => (int) $slot_id,
        'check_in' => $tour_date, 'check_out' => $tour_date, 'adults' => 2, 'children' => 0,
        'guest_name' => 'Tour Hold', 'guest_email' => 'tourhold-' . $sfx . '@example.test',
    ]);
    tap_t_assert(!is_wp_error($tour_booking), 'tour slot hold created');
    if (!is_wp_error($tour_booking)) {
        $tour_booking_id = (int) $tour_booking['booking_id'];
        $cleanup_bookings[] = $tour_booking_id;
        tap_t_assert(2 === (int) TAP_Tour_Availability::get_slot((int) $slot_id)->booked, 'slot seats held before expiry');
        TAP_Booking_Meta::update($tour_booking_id, '_tap_payment_due_at', date('Y-m-d H:i:s', current_time('timestamp') - 40 * MINUTE_IN_SECONDS));
        TAP_Booking_Meta::update($tour_booking_id, '_tap_payment_window_minutes', 30);
        $slots = TAP_Tour_Availability::slots_for('tap_tour', (int) $tour, $tour_date, $tour_date);
        $slot_row = TAP_Tour_Availability::get_slot((int) $slot_id);
        tap_t_assert($slot_row && 0 === (int) $slot_row->booked, 'expired tour hold releases its seats on slot lookup');
        $rebook = TAP_Booking::create([
            'service_type' => 'tap_tour', 'service_id' => (int) $tour, 'slot_id' => (int) $slot_id,
            'check_in' => $tour_date, 'check_out' => $tour_date, 'adults' => 2, 'children' => 0,
            'guest_name' => 'Tour Next', 'guest_email' => 'tournext-' . $sfx . '@example.test',
        ]);
        tap_t_assert(!is_wp_error($rebook), 'next traveller can book the freed tour seats');
        if (!is_wp_error($rebook)) {
            $cleanup_bookings[] = (int) $rebook['booking_id'];
        }
    }
} else {
    tap_t_assert(false, 'tour slot fixture created');
}

/* --- 4) 5-minute cron sweep wiring + centralized hook cleanup -------------- */
tap_t_assert((bool) has_action('tap_hold_sweep_hook', ['TAP_Booking', 'sweep_expired_holds']), '5-minute hold sweep hook is wired');
$schedules = apply_filters('cron_schedules', []);
tap_t_assert(isset($schedules['tap_every_5min']) && 300 === (int) $schedules['tap_every_5min']['interval'], 'tap_every_5min schedule registered at 300s');
$hooked = TAP_Installer::scheduled_hooks();
tap_t_assert(in_array('tap_outbox_process_hook', $hooked, true) && in_array('tap_money_reconcile_hook', $hooked, true), 'deactivate/uninstall hook list covers outbox and money reconciliation');
tap_t_assert(in_array('tap_hold_sweep_hook', $hooked, true), 'deactivate/uninstall hook list covers the hold sweep');

/* --- 5) daily price edits invalidate the public catalog cache --------------- */
$ver_before = (int) get_option('tap_api_cache_ver', 1);
$cell_date = gmdate('Y-m-d', strtotime('+45 days'));
TAP_Pricing::save_cell((int) $room, $cell_date, 150, null, 0, '');
$ver_after = (int) get_option('tap_api_cache_ver', 1);
tap_t_assert($ver_after > $ver_before, 'saving a daily price bumps the public catalog cache version');
$wpdb->delete($wpdb->prefix . 'tap_daily_pricing', ['room_id' => (int) $room, 'date' => $cell_date]);

/* --- cleanup --------------------------------------------------------------- */
wp_set_current_user($orig_uid);
foreach ($cleanup_slots as $sid) {
    TAP_Tour_Availability::delete_slot((int) $sid);
}
tap_t_cleanup_bookings($cleanup_bookings);
foreach ($cleanup_posts as $pid) {
    if ($pid) {
        wp_delete_post((int) $pid, true);
    }
}
tap_t_finish();
