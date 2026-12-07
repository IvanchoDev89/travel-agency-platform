<?php
/**
 * suite_tour_quality.php — tour wizard honesty, capacity coherence and extras.
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$base = dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/';
$wizard = (string) file_get_contents($base . 'includes/class-tour-wizard-steps.php');
$meta = (string) file_get_contents($base . 'includes/class-metaboxes.php');
$avail = (string) file_get_contents($base . 'includes/class-tour-availability.php');
$booking = (string) file_get_contents($base . 'includes/class-booking.php');

/* --- 1) phantom fields removed ------------------------------------------------ */
foreach (['price_senior', 'price_student', 'deposit_pct', 'booking_cutoff'] as $field) {
    tap_t_assert(false === strpos($wizard, '_tap_tour_' . $field), 'wizard no longer offers ' . $field);
    tap_t_assert(false === strpos($meta, "'_tap_tour_" . $field . "'"), 'metabox no longer offers ' . $field);
}

/* --- 2) wizard progress has 5 real steps ------------------------------------- */
$service = wp_insert_post([
    'post_type' => 'tap_tour', 'post_status' => 'publish',
    'post_title' => 'Tour Calidad ' . $sfx, 'post_content' => 'Descripción de prueba ' . $sfx,
]);
update_post_meta($service, '_tap_tour_price_adult', 100);
update_post_meta($service, '_tap_tour_capacity', 5);
update_post_meta($service, '_tap_tour_duration_days', 1);
update_post_meta($service, '_tap_tour_meeting_point', 'Punto de encuentro');
update_post_meta($service, '_tap_tour_itinerary', "09:00|Inicio|Presentación\n11:00|Tour|Recorrido");
update_post_meta($service, '_tap_tour_includes', 'Guía');
update_post_meta($service, '_tap_cancellation_policy', 'moderate');
update_post_meta($service, '_tap_seo_title', 'SEO ' . $sfx);
TAP_Tour_Availability::create_slot([
    'service_type' => 'tap_tour', 'service_id' => (int) $service,
    'date' => gmdate('Y-m-d', strtotime('+30 days')), 'price' => 100, 'capacity' => 5,
]);
$progress = TAP_Tour_Wizard_Steps::tour_wizard_progress((int) $service);
tap_t_assert(5 === count($progress['items']), 'wizard reports five steps');
tap_t_assert(isset($progress['items'][5]) && 'Publicar' === $progress['items'][5]['label'], 'fifth step is Publish');
tap_t_assert(100 === (int) $progress['percent'], 'published tour with SEO is 100% complete');
$preview = TAP_Tour_Wizard_Steps::render_step_publish((int) $service);
foreach (['Precio niño', 'Capacidad por salida', 'Extras'] as $label) {
    tap_t_assert(false !== strpos($preview, $label), 'publish preview shows ' . $label);
}

/* --- 3) capacity coherence ---------------------------------------------------- */
tap_t_assert(false !== strpos($wizard, '_tap_tour_overbooking_pct'), 'overbooking is configurable in the wizard');
tap_t_assert(false !== strpos($avail, 'validate_capacity'), 'slot capacity cannot drop below booked seats');
update_post_meta($service, '_tap_tour_overbooking_pct', 20);
$legacy = TAP_Booking::tour_slots((int) $service);
tap_t_assert(6 === $legacy['capacity'], 'legacy capacity count applies overbooking (5 + 20% = 6)');
delete_post_meta($service, '_tap_tour_overbooking_pct');
$slot = TAP_Tour_Availability::create_slot([
    'service_type' => 'tap_tour', 'service_id' => (int) $service,
    'date' => gmdate('Y-m-d', strtotime('+40 days')), 'price' => 100, 'capacity' => 2,
]);
TAP_Tour_Availability::book_slot((int) $slot, 2);
tap_t_assert(false === TAP_Tour_Availability::update_slot($slot, ['capacity' => 1]), 'shrinking capacity below booked is refused');
tap_t_assert(true === TAP_Tour_Availability::update_slot($slot, ['capacity' => 4]), 'valid capacity change succeeds');

/* --- 4) mandatory extras are charged ----------------------------------------- */
$extra = TAP_Service_Extras::create([
    'service_type' => 'tap_tour', 'service_id' => (int) $service,
    'name' => 'Extra obligatorio ' . $sfx, 'price' => 20,
    'is_per_person' => 0, 'is_required' => 1,
]);
tap_t_assert(in_array((int) $extra, TAP_Service_Extras::required_ids('tap_tour', (int) $service), true), 'extra is marked required');
tap_t_assert([(int) $extra] === TAP_Service_Extras::effective_ids([], 'tap_tour', (int) $service), 'required extra is injected when client sends none');
$selector = TAP_Service_Extras::render_selector('tap_tour', (int) $service);
tap_t_assert(false !== strpos($selector, 'checked disabled'), 'required extra appears checked and disabled');
tap_t_assert(false !== strpos($selector, 'name="extras[]"'), 'required extra is submitted via a hidden input');

$created = TAP_Booking::create([
    'service_type' => 'tap_tour', 'service_id' => (int) $service,
    'adults' => 2, 'guest_email' => 'quality-' . strtolower($sfx) . '@example.test',
    'check_in' => gmdate('Y-m-d', strtotime('+30 days')),
]);
tap_t_assert(!is_wp_error($created), 'booking created without selecting any extra');
if (!is_wp_error($created)) {
    $booking_row = TAP_Booking::get_booking((int) $created['booking_id']);
    tap_t_assert(abs(220.0 - (float) $booking_row->total_amount) < 0.01, 'mandatory extra is included in the charged total');
}

/* --- cleanup ------------------------------------------------------------------ */
$wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => is_wp_error($created) ? 0 : (int) $created['booking_id']]);
$wpdb->delete(TAP_Service_Extras::table(), ['id' => $extra]);
$wpdb->delete(TAP_Tour_Availability::table(), ['service_id' => (int) $service]);
wp_delete_post($service, true);
tap_t_cleanup_test_consents();
tap_t_finish();
