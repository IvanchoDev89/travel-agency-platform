<?php
/**
 * suite_booking_browser.php — reproduce exactly the POST a browser sends from
 * [tap_booking_form] for a tour: quote first, then tap_booking_create with
 * form.serialize() fields (tour_date, tour_slot, slot_id, hidden dates...).
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$orig_uid = get_current_user_id();
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ids']);
$admin_id = (int) ($admins[0] ?? 0);
if ($admin_id) { wp_set_current_user($admin_id); }

$GLOBALS['bb_die'] = null;
$bb_factory = function () {
    return function ($message = '') {
        $GLOBALS['bb_die'] = $message;
        throw new RuntimeException('bb_die');
    };
};
$bb_run = function ($fn) use ($bb_factory) {
    $GLOBALS['bb_die'] = null;
    $filters = ['wp_die_ajax_handler', 'wp_die_json_handler', 'wp_die_rest_handler', 'wp_die_handler'];
    foreach ($filters as $filter) { add_filter($filter, $bb_factory); }
    add_filter('wp_doing_ajax', '__return_true');
    ob_start();
    try { $fn(); } catch (RuntimeException $e) { /* wp_send_json */ }
    $out = trim(ob_get_clean());
    foreach ($filters as $filter) { remove_filter($filter, $bb_factory); }
    remove_filter('wp_doing_ajax', '__return_true');
    $json = json_decode($out, true);
    return is_array($json) ? $json : ['raw' => $out];
};

/* --- fixture: agency + tour + slot ------------------------------------------ */
$agency_id = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'Browser Agencia ' . $sfx]);
update_post_meta($agency_id, '_tap_agency_user_id', $admin_id);
TAP_Approval::approve($agency_id);
$tour_id = wp_insert_post([
    'post_type' => 'tap_tour', 'post_status' => 'publish',
    'post_title' => 'Tour Browser ' . $sfx, 'post_content' => 'Prueba de reserva real.',
]);
update_post_meta($tour_id, '_tap_tour_agency_id', $agency_id);
update_post_meta($tour_id, '_tap_tour_price_adult', 100);
update_post_meta($tour_id, '_tap_tour_price_child', 50);
update_post_meta($tour_id, '_tap_tour_capacity', 4);
$date = gmdate('Y-m-d', strtotime('+50 days'));
$slot_id = TAP_Tour_Availability::create_slot([
    'service_type' => 'tap_tour', 'service_id' => (int) $tour_id,
    'date' => $date, 'price' => 100, 'capacity' => 4,
]);

/* --- render the real shortcode form ------------------------------------------ */
$form = do_shortcode('[tap_booking_form service_type="tap_tour" service_id="' . (int) $tour_id . '"]');
tap_t_assert(false !== strpos($form, 'tap_booking_create'), 'shortcode renders the booking form');
tap_t_assert(false !== strpos($form, 'tap_tour_date_'), 'tour form renders the date selector');
tap_t_assert(false !== strpos($form, 'name="tour_slot"'), 'tour form renders the slot selector');
tap_t_assert(false !== strpos($form, 'id="tap-tour-slots-data-'), 'tour form embeds slot data');
// Extract the JSON the browser reads.
preg_match('/<script type="application\/json" id="tap-tour-slots-data-\d+">(.*?)<\/script>/s', $form, $m);
$slots_data = isset($m[1]) ? json_decode($m[1], true) : [];
tap_t_assert(isset($slots_data[$date]) && count($slots_data[$date]) === 1, 'slot JSON contains the test slot');

/* --- quote POST (exact params the JS sends) ---------------------------------- */
wp_set_current_user(0); // guest traveler, as in a real public page
$_POST = [
    'action' => 'tap_calculate_booking_total',
    'service_type' => 'tap_tour',
    'service_id' => (int) $tour_id,
    'check_in' => $date,
    'check_out' => $date,
    'adults' => '2',
    'children' => '1',
    'slot_id' => (string) $slot_id,
    'insurance_plan' => '',
    'nonce' => wp_create_nonce('tap_nonce'),
];
$_REQUEST = $_POST;
$quote_res = $bb_run(function () { TAP_Ajax_Public::calculate_booking_total(); });
$quote = is_array($quote_res['data'] ?? null) ? $quote_res['data'] : $quote_res;
tap_t_assert(isset($quote['total']) && (float) $quote['total'] > 0, 'AJAX quote returned a positive total: ' . json_encode($quote_res));

/* --- booking POST: form.serialize() + total_amount + nonce ------------------- */
$guest_email = 'bb-' . $sfx . '@example.test';
$_POST = [
    'action' => 'tap_booking_create',
    'service_type' => 'tap_tour',
    'service_id' => (int) $tour_id,
    'referral_code' => '',
    'idempotency_key' => 'browser-' . $sfx,
    'guest_name' => 'Viajero Browser',
    'guest_email' => $guest_email,
    'guest_phone' => '8888-0000',
    'tour_date' => $date,
    'tour_slot' => (string) $slot_id,
    'slot_id' => (string) $slot_id,
    'check_in' => $date,
    'check_out' => $date,
    'adults' => '2',
    'children' => '1',
    'notes' => 'Reserva desde formulario',
    'tap_privacy_consent' => '1',
    'total_amount' => $quote['total'] ?? '0',
    'nonce' => wp_create_nonce('tap_nonce'),
];
$_REQUEST = $_POST;
$book_res = $bb_run(function () { TAP_Ajax::create_booking(); });
$data = is_array($book_res['data'] ?? null) ? $book_res['data'] : $book_res;
tap_t_assert(!empty($data['booking_id']), 'browser-style booking created: ' . json_encode($book_res));
$booking_id = (int) ($data['booking_id'] ?? 0);
if ($booking_id) {
    $row = TAP_Booking::get_booking($booking_id);
    tap_t_assert(abs((float) ($quote['total'] ?? 0) - (float) $row->total_amount) < 0.01, 'browser total matches quote');
    tap_t_assert(0 === (int) $row->client_id && $row->guest_email === $guest_email, 'guest booking stored with contact data');
}

/* --- cleanup ---------------------------------------------------------------- */
$_POST = [];
$_REQUEST = [];
if ($booking_id) { $wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $booking_id]); }
$wpdb->delete(TAP_Tour_Availability::table(), ['service_id' => (int) $tour_id]);
wp_delete_post($tour_id, true);
wp_delete_post($agency_id, true);
tap_t_cleanup_test_consents();
wp_set_current_user($orig_uid);
tap_t_finish();
