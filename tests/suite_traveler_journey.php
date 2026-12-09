<?php
/**
 * suite_traveler_journey.php — end-to-end simulated traveler on a real tour.
 * Creates an agency + tour, quotes it, books through the real AJAX handlers,
 * pays through the mocked gateway, views the voucher and cancels with refund.
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$orig_uid = get_current_user_id();
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ids']);
$admin_id = (int) ($admins[0] ?? 0);
if ($admin_id) { wp_set_current_user($admin_id); }

/* --- capture wp_send_json responses from the real AJAX handlers -------------- */
$GLOBALS['tj_die_message'] = null;
$tj_factory = function () {
    return function ($message = '') {
        $GLOBALS['tj_die_message'] = $message;
        throw new RuntimeException('tj_die_captured');
    };
};
$tj_run = function ($fn) use ($tj_factory) {
    $GLOBALS['tj_die_message'] = null;
    $filters = ['wp_die_ajax_handler', 'wp_die_json_handler', 'wp_die_rest_handler', 'wp_die_handler'];
    foreach ($filters as $filter) { add_filter($filter, $tj_factory); }
    add_filter('wp_doing_ajax', '__return_true');
    ob_start();
    try { $fn(); } catch (RuntimeException $e) { /* wp_send_json ended the request */ }
    $out = trim(ob_get_clean());
    foreach ($filters as $filter) { remove_filter($filter, $tj_factory); }
    remove_filter('wp_doing_ajax', '__return_true');
    $json = json_decode($out, true);
    return is_array($json) ? $json : [];
};

/* --- 1) agency + tour fixture ------------------------------------------------ */
$agency_id = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'Journey Agencia ' . $sfx]);
update_post_meta($agency_id, '_tap_agency_user_id', $admin_id);
TAP_Approval::approve($agency_id);
$tour_id = wp_insert_post([
    'post_type' => 'tap_tour', 'post_status' => 'publish',
    'post_title' => 'Tour Viajero ' . $sfx,
    'post_content' => 'Una experiencia de prueba integral.',
]);
update_post_meta($tour_id, '_tap_tour_agency_id', $agency_id);
update_post_meta($tour_id, '_tap_tour_price_adult', 100);
update_post_meta($tour_id, '_tap_tour_price_child', 50);
update_post_meta($tour_id, '_tap_tour_capacity', 4);
update_post_meta($tour_id, '_tap_tour_duration_days', 1);
update_post_meta($tour_id, '_tap_tour_itinerary', "09:00|Inicio|Presentación\n11:00|Recorrido|Tour guiado");
update_post_meta($tour_id, '_tap_tour_meeting_point', 'Plaza central');
update_post_meta($tour_id, '_tap_tour_includes', 'Guía certificado');
update_post_meta($tour_id, '_tap_cancellation_policy', 'flexible');
update_post_meta($tour_id, '_tap_seo_title', 'Tour de prueba ' . $sfx);
update_post_meta($tour_id, '_tap_tour_currency', 'USD');

$date = gmdate('Y-m-d', strtotime('+45 days'));
$slot_id = TAP_Tour_Availability::create_slot([
    'service_type' => 'tap_tour', 'service_id' => (int) $tour_id,
    'date' => $date, 'price' => 100, 'capacity' => 4,
]);
$required_extra = TAP_Service_Extras::create([
    'service_type' => 'tap_tour', 'service_id' => (int) $tour_id,
    'name' => 'Seguro obligatorio ' . $sfx, 'price' => 15,
    'is_per_person' => 0, 'is_required' => 1,
]);
tap_t_assert((int) $required_extra > 0 && (int) $slot_id > 0, 'tour, slot and mandatory extra ready');

/* --- 2) traveler quotes the tour -------------------------------------------- */
$client_id = wp_insert_user([
    'user_login' => 'tj_' . $sfx, 'user_pass' => tap_t_unique_pass(),
    'user_email' => 'tj_' . $sfx . '@example.test', 'role' => 'tap_client',
    'display_name' => 'Viajero Prueba',
]);
wp_set_current_user((int) $client_id);
$_POST = [
    'nonce' => wp_create_nonce('tap_nonce'),
    'service_type' => 'tap_tour', 'service_id' => (int) $tour_id,
    'slot_id' => (int) $slot_id, 'adults' => 2, 'children' => 1,
    'check_in' => $date, 'check_out' => $date,
];
$_REQUEST = $_POST;
$quote_res = $tj_run(function () { TAP_Ajax_Public::calculate_booking_total(); });
$quote = is_array($quote_res['data'] ?? null) ? $quote_res['data'] : $quote_res;
tap_t_assert(isset($quote['total']), 'traveler quote returned a total');
tap_t_assert(abs(265.0 - (float) ($quote['total'] ?? 0)) < 0.01, 'quote includes mandatory extra and child price (got ' . ($quote['total'] ?? '?') . ')');

/* --- 3) traveler books through the real AJAX endpoint ----------------------- */
$_POST['total_amount'] = $quote['total'];
$_POST['notes'] = 'Prueba integral ' . $sfx;
$_POST['tap_privacy_consent'] = 1;
$_REQUEST = $_POST;
$book_res = $tj_run(function () { TAP_Ajax::create_booking(); });
$booking_data = is_array($book_res['data'] ?? null) ? $book_res['data'] : $book_res;
tap_t_assert(!empty($booking_data['booking_id']), 'traveler booking created via tap_booking_create');
$booking_id = (int) ($booking_data['booking_id'] ?? 0);
if ($booking_id) {
    $row = TAP_Booking::get_booking($booking_id);
    tap_t_assert(abs((float) $quote['total'] - (float) $row->total_amount) < 0.01, 'charged total equals the quoted total');
    tap_t_assert((int) $row->client_id === (int) $client_id, 'booking belongs to the traveler');
    tap_t_assert(3 === (int) TAP_Tour_Availability::get_slot($slot_id)->booked, 'slot capacity decremented by 3 guests');
    $booking_code = (string) $row->booking_code;
}

/* --- 4) voucher is readable by its owner ------------------------------------ */
if ($booking_id) {
    $_GET = ['code' => $booking_code];
    $voucher = do_shortcode('[tap_booking_detail]');
    tap_t_assert(false !== strpos($voucher, $booking_code), 'traveler can see the voucher by code');
    $_GET = [];
}

/* --- 4b) traveler accepts the digital terms before paying ------------------ */
if ($booking_id) {
    $docs = TAP_Legal::for_context(TAP_Legal::CONTEXT_TRAVELER);
    tap_t_assert(!empty($docs), 'legal catalogue has traveler documents');
    $accept_ids = [];
    foreach ($docs as $doc) {
        $wpdb->insert(TAP_Legal::table_accept(), [
            'document_id' => (int) $doc->id, 'doc_key' => $doc->doc_key,
            'version' => (int) $doc->version, 'document_hash' => $doc->sha256,
            'booking_id' => $booking_id, 'user_id' => (int) $client_id,
            'guest_email' => strtolower((string) TAP_Booking::get_booking($booking_id)->guest_email),
            'context' => TAP_Legal::CONTEXT_TRAVELER, 'signer_name' => 'Viajero Prueba',
            'ip_hash' => hash('sha256', '203.0.113.5' . wp_salt('auth')),
            'ua_hash' => hash('sha256', 'TapJourney/1.0' . wp_salt('auth')),
            'accepted_at' => current_time('mysql'),
        ]);
        $accept_ids[] = (int) $wpdb->insert_id;
    }
    tap_t_assert(true === TAP_Legal::booking_current($booking_id), 'booking has current accepted terms');
}

/* --- 5) pay through the mocked PayPal order + capture ----------------------- */
if ($booking_id) {
    tap_t_guard_paypal_credentials();
    update_option('tap_paypal_client_id', 'tap-e2e-client');
    update_option('tap_paypal_secret', 'tap-e2e-secret');
    tap_t_install_paypal_mock();
    $_POST = [
        'nonce' => wp_create_nonce('tap_nonce'),
        'booking_id' => $booking_id,
    ];
    $_REQUEST = $_POST;
    $order_res = $tj_run(function () { TAP_Ajax_Commerce::create_paypal_order(); });
    $order = is_array($order_res['data'] ?? null) ? $order_res['data'] : $order_res;
    tap_t_assert(!empty($order['order_id']), 'PayPal order created via the real AJAX endpoint');
    $_POST = [
        'nonce' => wp_create_nonce('tap_nonce'),
        'paypal_order_id' => $order['order_id'] ?? '',
    ];
    $_REQUEST = $_POST;
    $capture_res = $tj_run(function () { TAP_Ajax_Commerce::capture_paypal_order(); });
    tap_t_assert(!empty($capture_res['success']), 'capture AJAX reported success: ' . json_encode($capture_res));
    tap_t_assert('COMPLETED' === ($capture_res['data']['status'] ?? ''), 'PayPal capture completed through the real handler');
    $paid_row = TAP_Booking::get_booking($booking_id);
    tap_t_assert('paid' === $paid_row->payment_status, 'payment status is paid');
    tap_t_assert('owed' === $paid_row->commission_status, 'commission became owed after payment');
    tap_t_remove_paypal_mock();
}

/* --- 6) traveler cancels with a policy refund ------------------------------- */
if ($booking_id) {
    tap_t_install_paypal_mock();
    $cancelled = TAP_Booking::client_cancel_request($booking_id, (int) $client_id);
    tap_t_assert(true === $cancelled, 'traveler can cancel the paid booking');
    $final = TAP_Booking::get_booking($booking_id);
    tap_t_assert(in_array($final->status, ['cancelled', 'refunded'], true), 'booking closed after cancellation');
    tap_t_assert(0 === (int) TAP_Tour_Availability::get_slot($slot_id)->booked, 'capacity released on cancellation');
    tap_t_remove_paypal_mock();
}

/* --- cleanup ---------------------------------------------------------------- */
$_POST = [];
$_REQUEST = [];
$_GET = [];
if ($booking_id) { $wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $booking_id]); }
$wpdb->delete(TAP_Payment::orders_table(), ['object_id' => $booking_id]);
$wpdb->delete(TAP_Service_Extras::table(), ['service_id' => (int) $tour_id]);
$wpdb->delete(TAP_Tour_Availability::table(), ['service_id' => (int) $tour_id]);
$wpdb->delete($wpdb->prefix . 'tap_invoices', ['booking_id' => $booking_id]);
$wpdb->delete(TAP_Money_Ledger::table(), ['booking_id' => $booking_id]);
$wpdb->delete(TAP_Legal::table_accept(), ['booking_id' => $booking_id]);
wp_delete_post($tour_id, true);
wp_delete_post($agency_id, true);
wp_delete_user((int) $client_id);
tap_t_cleanup_test_consents();
wp_set_current_user($orig_uid);
tap_t_finish();
