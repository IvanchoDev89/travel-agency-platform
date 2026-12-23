<?php
/**
 * suite_agency_quality.php — agency quality score (rating/reliability/response).
 * FUNCTIONAL: real bookings, reviews and stored meta.
 * Run: wp --path="<site>/app/public" eval-file tests/suite_agency_quality.php
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();

$agency = wp_insert_post([
    'post_type'   => 'tap_agency',
    'post_status' => 'publish',
    'post_title'  => 'QUALITY-' . $sfx,
]);
tap_t_assert($agency > 0, 'agency fixture created');

$service = wp_insert_post([
    'post_type'   => 'tap_tour',
    'post_status' => 'publish',
    'post_title'  => 'QUALITY tour ' . $sfx,
]);
$now = current_time('mysql');
$old = gmdate('Y-m-d H:i:s', current_time('timestamp') - 3 * DAY_IN_SECONDS);

$booking_ids = [];
$booking_ids[] = tap_t_seed_booking(['agency_id' => $agency, 'service_type' => 'tap_tour', 'service_id' => $service, 'status' => 'completed', 'created_at' => $now]);
$booking_ids[] = tap_t_seed_booking(['agency_id' => $agency, 'service_type' => 'tap_tour', 'service_id' => $service, 'status' => 'confirmed', 'created_at' => $now]);
$booking_ids[] = tap_t_seed_booking(['agency_id' => $agency, 'service_type' => 'tap_tour', 'service_id' => $service, 'status' => 'cancelled', 'cancelled_by' => 'agency', 'created_at' => $now]);
$booking_ids[] = tap_t_seed_booking(['agency_id' => $agency, 'service_type' => 'tap_tour', 'service_id' => $service, 'status' => 'cancelled', 'cancelled_by' => 'client', 'created_at' => $now]);
$booking_ids[] = tap_t_seed_booking(['agency_id' => $agency, 'service_type' => 'tap_tour', 'service_id' => $service, 'status' => 'request', 'created_at' => $old]);
$booking_ids[] = tap_t_seed_booking(['agency_id' => $agency, 'service_type' => 'tap_tour', 'service_id' => $service, 'status' => 'pending', 'created_at' => $old]);

$wpdb->insert($wpdb->prefix . 'tap_reviews', [
    'service_type' => 'tap_tour',
    'service_id'   => $service,
    'user_id'      => 0,
    'rating'       => 5,
    'is_approved'  => 1,
]);
$review_id = (int) $wpdb->insert_id;
tap_t_assert($review_id > 0, 'review fixture created');

$data = TAP_Agency_Quality::compute($agency);
tap_t_assert(is_array($data), 'compute returns the components');
tap_t_assert(40 === (int) round($data['rating']), 'five-star review gives the full rating component');
tap_t_assert(abs($data['reliability'] - 25) < 0.01, 'reliability discounts agency cancellations (got ' . $data['reliability'] . ')');
tap_t_assert(abs($data['responsiveness'] - 20) < 0.01, 'stale requests cost responsiveness points');
tap_t_assert(85 === $data['score'], 'score combines the three components (' . $data['score'] . ')');
tap_t_assert(85 === (int) TAP_Agency_Quality::get($agency)['score'], 'score is stored in post meta');

$neutral = wp_insert_post([
    'post_type'   => 'tap_agency',
    'post_status' => 'publish',
    'post_title'  => 'QUALITY neutral ' . $sfx,
]);
$neutral_data = TAP_Agency_Quality::compute($neutral);
tap_t_assert(84 === $neutral_data['score'], 'agency without history gets a neutral score (' . $neutral_data['score'] . ')');

tap_t_assert(TAP_Agency_Quality::run_all() >= 2, 'run_all computes every published agency');

/* --- cleanup --- */
foreach ($booking_ids as $booking_id) {
    $wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $booking_id]);
}
$wpdb->delete($wpdb->prefix . 'tap_reviews', ['id' => $review_id]);
wp_delete_post($agency, true);
wp_delete_post($neutral, true);
wp_delete_post($service, true);

tap_t_finish();
