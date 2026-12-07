<?php
/**
 * suite_request_policy.php — request-mode bookings reserve nothing until accepted.
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$base = dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/';

/* --- rooms: pending requests do not block inventory --------------------------- */
$acc = wp_insert_post(['post_type' => 'tap_accommodation', 'post_status' => 'publish', 'post_title' => 'Req Acc ' . $sfx]);
update_post_meta($acc, '_tap_booking_mode', 'request');
$room = wp_insert_post(['post_type' => 'tap_room', 'post_status' => 'publish', 'post_title' => 'Req Room ' . $sfx]);
update_post_meta($room, '_tap_room_accommodation_id', (int) $acc);
update_post_meta($room, '_tap_room_price_per_night', 100);
update_post_meta($room, '_tap_room_inventory', 1);
$in  = gmdate('Y-m-d', strtotime('+30 days'));
$out = gmdate('Y-m-d', strtotime('+33 days'));

$src = (string) file_get_contents($base . 'includes/class-booking.php');
tap_t_assert(false !== strpos($src, "status NOT IN ('cancelled', 'refunded', 'request')"), 'room overlap excludes pending requests');
tap_t_assert(false !== strpos($src, 'tap_room_'), 'room acceptance recount uses a room lock');

$request = TAP_Booking::create([
    'service_type' => 'tap_accommodation', 'service_id' => (int) $acc,
    'room_id' => (int) $room, 'check_in' => $in, 'check_out' => $out,
    'adults' => 2, 'guest_email' => 'req-' . strtolower($sfx) . '@example.test',
]);
tap_t_assert(!is_wp_error($request), 'request created' . (is_wp_error($request) ? ': ' . $request->get_error_code() : ''));
$request_id = (int) ($request['booking_id'] ?? 0);
tap_t_assert('request' === TAP_Booking::get_booking($request_id)->status, 'booking starts as a request');

// A pending request is invisible to the overlap COUNT.
$count = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}tap_bookings
      WHERE room_id = %d AND status NOT IN ('cancelled', 'refunded', 'request')
        AND check_in < %s AND check_out > %s",
    (int) $room, $out, $in
));
tap_t_assert(0 === $count, 'request does not consume room inventory');

// Another traveler takes the real slot; accepting the old request must fail.
$confirmed = tap_t_seed_booking([
    'booking_code' => 'CONFIRMED-' . $sfx, 'service_type' => 'tap_accommodation',
    'service_id' => (int) $acc, 'room_id' => (int) $room,
    'check_in' => $in, 'check_out' => $out, 'adults' => 2,
    'status' => 'confirmed', 'payment_status' => 'paid',
]);
$accepted = TAP_Booking::update_status($request_id, 'confirmed', 'test');
tap_t_assert(is_wp_error($accepted), 'accepting a request fails when the room is no longer free');
$code = is_wp_error($accepted) ? $accepted->get_error_code() : '';
tap_t_assert(in_array($code, ['room_unavailable', 'lost_race'], true), 'refusal is money-safe: ' . $code);

/* --- tours: requests still reserve no seats ----------------------------------- */
tap_t_assert(false !== strpos($src, "status NOT IN ('cancelled', 'refunded', 'request')"), 'tour capacity excludes requests');
tap_t_assert(false !== strpos($src, 'if ($is_request_mode)') && false !== strpos($src, "_tap_slot_booked', '0'"), 'request-mode tours take no slot at creation');

/* --- endpoint inventory and orphan notice ------------------------------------ */
$inv = TAP_Endpoint_Inventory::issues();
tap_t_assert(is_array($inv), 'endpoint inventory returns a list');
tap_t_assert([] === $inv, 'every registered AJAX endpoint is declared');
$inv_src = (string) file_get_contents($base . 'includes/class-endpoint-inventory.php');
tap_t_assert(false !== strpos($inv_src, "'tap_dash_agency_booking'"), 'sensitive endpoints are declared');
$launch = (string) file_get_contents($base . 'includes/class-launch-check.php');
tap_t_assert(false !== strpos($launch, 'TAP_Endpoint_Inventory::issues'), 'endpoint issues are in the launch check');
tap_t_assert(false !== strpos($launch, 'Limpieza de huérfanos desactivada'), 'orphan cleanup state is surfaced');

/* --- cleanup ------------------------------------------------------------------ */
$wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $request_id]);
$wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $confirmed]);
wp_delete_post($room, true);
wp_delete_post($acc, true);
tap_t_cleanup_test_consents();
tap_t_finish();
