<?php
defined('ABSPATH') || exit;

/**
 * Commerce handlers: PayPal order creation and capture for bookings,\n * subscriptions and promotions, plus the subscription and promotion requests\n * themselves. Real money, so it lives apart from the listing write handlers.
 */
class TAP_Ajax_Commerce {
    public static function promo_request() {
        check_ajax_referer( 'tap_front_dash_nonce', 'nonce' );
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => __( 'Authentication required', 'travel-agency-platform' ) ] );
        }
        // Promoting a listing spends real money: only the agency admin may do it.
        $agency = self::plan_contractor();
        if ( is_wp_error( $agency ) ) {
            wp_send_json_error( [ 'message' => $agency->get_error_message() ] );
        }
        $listing_id = isset( $_POST['listing_id'] ) ? intval( $_POST['listing_id'] ) : 0;
        $months     = isset( $_POST['months'] ) ? max(1, intval( $_POST['months'] )) : 1;
        if ( ! $listing_id || ! class_exists( 'TAP_Promotions' ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid listing.', 'travel-agency-platform' ) ] );
        }
        if ( (int) TAP_Promotions::agency_of_listing( $listing_id ) !== (int) $agency ) {
            wp_send_json_error( [ 'message' => __( 'You can only promote your own listings.', 'travel-agency-platform' ) ] );
        }
        $result = TAP_Promotions::request( $agency, $listing_id, $months );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [ 'message' => $result->get_error_message() ] );
        }
        wp_send_json_success( [
            'message' => __( 'Solicitud de destacado enviada. Un administrador confirmará el pago para activarlo.', 'travel-agency-platform' ),
            'status'  => 'pending',
            'promo_id' => (int) $result,
        ] );
    }


    public static function current_agency_for( $user_id ) {
        if ( user_can( $user_id, 'manage_options' ) ) {
            return null;
        }
        return TAP_Booking::get_agency_for_user( $user_id );
    }


    /**
     * Agency the caller is allowed to contract a plan for, or WP_Error.
     *
     * Paying for a plan is an admin action, so team employees are turned away
     * even though they do resolve an agency. The capability check runs before
     * any payment-configuration or plan lookup so an unauthorised caller never
     * learns whether PayPal is set up.
     *
     * @return int|WP_Error Agency post ID.
     */
    private static function plan_contractor() {
        if ( ! class_exists( 'TAP_Roles' ) || ! TAP_Roles::can_manage_agency_panel( wp_get_current_user() ) ) {
            return new WP_Error( 'not_plan_admin', __( 'Solo el administrador de la agencia puede contratar un plan.', 'travel-agency-platform' ) );
        }
        $agency = self::current_agency_for( get_current_user_id() );
        if ( ! $agency ) {
            return new WP_Error( 'no_agency', __( 'Only agencies can subscribe to a plan.', 'travel-agency-platform' ) );
        }
        return (int) $agency;
    }


    /**
     * PayPal failure surfaced to the buyer.
     *
     * Token and transport errors carry cURL/HTTP internals that mean nothing
     * to an agency admin; log those and hand back a message they can act on.
     * Everything else (an explicit "order not found", a declined capture) keeps
     * PayPal's own wording, because that is what the caller needs to see.
     *
     * @param WP_Error $error Original error.
     * @return WP_Error Error with a buyer-facing message.
     */
    private static function payment_error(WP_Error $error) {
        if (!in_array($error->get_error_code(), ['paypal_token_error', 'paypal_order_error'], true)) {
            return $error;
        }
        $code = $error->get_error_code();
        $details = $error->get_error_message();
        if (function_exists('error_log')) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('TAP PayPal subscription failure: code=' . $code . ' msg_hash=' . md5($error->get_error_message()));
        }
        return new WP_Error(
            $error->get_error_code(),
            __( 'No pudimos conectar con PayPal. Inténtalo de nuevo en unos minutos; si persiste, contacta con soporte.', 'travel-agency-platform' ),
            ['details' => $details]
        );
    }


    public static function capture_promo_paypal() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Authentication required', 'travel-agency-platform')]);
        }
        $paypal_order_id = sanitize_text_field(wp_unslash($_POST['paypal_order_id'] ?? ''));
        if (!$paypal_order_id) {
            wp_send_json_error(['message' => __('Invalid order', 'travel-agency-platform')]);
        }

        $order = TAP_Payment::resolve_order($paypal_order_id);
        if (!$order || 'promotion' !== $order->object_type) {
            wp_send_json_error(['message' => __('Order not found', 'travel-agency-platform')]);
        }
        // The capture must belong to the caller's agency — holding a foreign
        // order id must not activate somebody else's promotion.
        $promo_agency = class_exists('TAP_Promotions') ? TAP_Promotions::agency_for_promo((int) $order->object_id) : 0;
        if (!$promo_agency || $promo_agency !== (int) self::current_agency_for(get_current_user_id())) {
            wp_send_json_error(['message' => __('Order not found', 'travel-agency-platform')]);
        }

        $result = TAP_PayPal::capture_order($paypal_order_id);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        if ($result['capture_status'] === 'COMPLETED') {
            // Mirror the webhook guard: never activate on a mismatched or
            // unproven captured amount, whichever path reports the capture.
            if (!TAP_Payment::captured_amount_matches((float) $order->amount, $result['full_response'] ?? null)) {
                TAP_Payment::record_order($paypal_order_id, 'promotion', (int) $order->object_id, $order->amount, 'mismatch', $result['capture_id']);
                wp_send_json_error(['message' => __('El monto capturado no coincide con la orden. Contacta a soporte.', 'travel-agency-platform')]);
            }
            TAP_Payment::record_order($paypal_order_id, 'promotion', (int) $order->object_id, $order->amount, 'completed', $result['capture_id']);
            TAP_Payment::confirm_promotion_payment((int) $order->object_id, 'paypal', $result['capture_id']);
            wp_send_json_success([
                'message' => __('Pago recibido. Tu listing está destacado.', 'travel-agency-platform'),
                'status'  => 'active',
            ]);
        }

        wp_send_json_error(['message' => __('The payment could not be completed.', 'travel-agency-platform')]);
    }


    public static function promo_request_paypal() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Authentication required', 'travel-agency-platform')]);
        }
        if (!TAP_PayPal::is_ready()) {
            wp_send_json_error(['message' => __('Online payment is not configured.', 'travel-agency-platform')]);
        }
        // Promoting a listing spends real money: only the agency admin may do it.
        $agency = self::plan_contractor();
        if (is_wp_error($agency)) {
            wp_send_json_error(['message' => $agency->get_error_message()]);
        }
        $listing_id = isset($_POST['listing_id']) ? intval($_POST['listing_id']) : 0;
        $months     = isset($_POST['months']) ? max(1, min(24, intval($_POST['months']))) : 1;
        if (!$listing_id || !class_exists('TAP_Promotions')) {
            wp_send_json_error(['message' => __('Invalid listing.', 'travel-agency-platform')]);
        }
        if ((int) TAP_Promotions::agency_of_listing($listing_id) !== (int) $agency) {
            wp_send_json_error(['message' => __('You can only promote your own listings.', 'travel-agency-platform')]);
        }

        $promo_id = TAP_Promotions::request($agency, $listing_id, $months);
        if (is_wp_error($promo_id)) {
            wp_send_json_error(['message' => $promo_id->get_error_message()]);
        }

        $amount = round(TAP_Promotions::get_price() * $months, 2);
        $result = TAP_PayPal::create_order_generic(
            $amount,
            /* translators: 1: número de meses de destacado, 2: ID del listado */
            sprintf(__('Destacado %d mes(es) — listing #%d', 'travel-agency-platform'), $months, $listing_id),
            'PROMO-' . $promo_id,
            'promotion',
            (int) $promo_id
        );

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success([
            'order_id' => $result['order_id'],
            'message'  => __('Completa el pago con PayPal para activar el destacado.', 'travel-agency-platform'),
        ]);
    }


    public static function capture_subscription_paypal() {
        check_ajax_referer('tap_plan_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Authentication required', 'travel-agency-platform')]);
        }
        $paypal_order_id = sanitize_text_field(wp_unslash($_POST['paypal_order_id'] ?? ''));
        if (!$paypal_order_id) {
            wp_send_json_error(['message' => __('Invalid order', 'travel-agency-platform')]);
        }

        $order = TAP_Payment::resolve_order($paypal_order_id);
        if (!$order || 'subscription' !== $order->object_type) {
            wp_send_json_error(['message' => __('Order not found', 'travel-agency-platform')]);
        }
        // Tanda C (C14): the capture must belong to the caller's agency —
        // anyone holding a foreign order id must not activate it.
        $sub_agency = class_exists('TAP_Subscriptions') ? TAP_Subscriptions::agency_for_subscription((int) $order->object_id) : 0;
        if (!$sub_agency || $sub_agency !== (int) self::current_agency_for(get_current_user_id())) {
            wp_send_json_error(['message' => __('Order not found', 'travel-agency-platform')]);
        }

        $result = TAP_PayPal::capture_order($paypal_order_id);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => self::payment_error($result)->get_error_message()]);
        }

        if ($result['capture_status'] === 'COMPLETED') {
            // Mirror the webhook guard: never activate on a mismatched or
            // unproven captured amount, whichever path reports the capture.
            if (!TAP_Payment::captured_amount_matches((float) $order->amount, $result['full_response'] ?? null)) {
                TAP_Payment::record_order($paypal_order_id, 'subscription', (int) $order->object_id, $order->amount, 'mismatch', $result['capture_id']);
                wp_send_json_error(['message' => __('El monto capturado no coincide con la orden. Contacta a soporte.', 'travel-agency-platform')]);
            }
            TAP_Payment::record_order($paypal_order_id, 'subscription', (int) $order->object_id, $order->amount, 'completed', $result['capture_id']);
            TAP_Payment::confirm_subscription_payment((int) $order->object_id, 'paypal', $result['capture_id']);
            wp_send_json_success([
                'message' => __('Pago recibido. Tu plan está activo.', 'travel-agency-platform'),
                'status'  => 'paid',
            ]);
        }

        wp_send_json_error(['message' => __('The payment could not be completed.', 'travel-agency-platform')]);
    }


    public static function subscribe_paypal() {
        check_ajax_referer('tap_plan_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Authentication required', 'travel-agency-platform')]);
        }
        $agency = self::plan_contractor();
        if (is_wp_error($agency)) {
            wp_send_json_error(['message' => $agency->get_error_message()]);
        }
        if (!TAP_PayPal::is_ready()) {
            wp_send_json_error(['message' => __('Online payment is not configured.', 'travel-agency-platform')]);
        }
        $plan_id = isset($_POST['plan_id']) ? intval($_POST['plan_id']) : 0;
        $plan    = class_exists('TAP_Subscriptions') ? TAP_Subscriptions::get_plan($plan_id) : null;
        if (!$plan || !(int) $plan->is_active || (float) $plan->price_monthly <= 0) {
            wp_send_json_error(['message' => __('Invalid plan.', 'travel-agency-platform')]);
        }

        $sub_id = TAP_Subscriptions::subscribe($agency, $plan_id);
        if (is_wp_error($sub_id)) {
            wp_send_json_error(['message' => $sub_id->get_error_message()]);
        }

        $result = TAP_PayPal::create_order_generic(
            (float) $plan->price_monthly,
            /* translators: %s: nombre del plan */
            sprintf(__('%s — suscripción mensual (agencia)', 'travel-agency-platform'), $plan->name),
            'SUB-' . $sub_id,
            'subscription',
            (int) $sub_id
        );

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => self::payment_error($result)->get_error_message()]);
        }

        wp_send_json_success([
            'order_id' => $result['order_id'],
            'message'  => __('Completa el pago con PayPal para activar tu plan.', 'travel-agency-platform'),
        ]);
    }


    public static function agency_subscribe() {
        check_ajax_referer('tap_plan_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Authentication required', 'travel-agency-platform')]);
        }
        $agency = self::plan_contractor();
        if (is_wp_error($agency)) {
            wp_send_json_error(['message' => $agency->get_error_message()]);
        }
        $plan_id = isset($_POST['plan_id']) ? intval($_POST['plan_id']) : 0;
        if (!$plan_id) {
            wp_send_json_error(['message' => __('Invalid plan.', 'travel-agency-platform')]);
        }
        // The agency agreement is a condition of contracting a plan.
        if (class_exists('TAP_Legal') && !TAP_Legal::agency_current((int) $agency)) {
            wp_send_json_error(['message' => __('Debes aceptar el contrato de agencia antes de contratar un plan.', 'travel-agency-platform')]);
        }
        $result = TAP_Subscriptions::subscribe($agency, $plan_id);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }
        wp_send_json_success([
            'message' => __('Subscription requested. An administrator will confirm the payment to activate your plan.', 'travel-agency-platform'),
            'status'  => 'pending',
        ]);
    }


    public static function capture_paypal_order() {
        check_ajax_referer('tap_nonce', 'nonce');

        $paypal_order_id = sanitize_text_field(wp_unslash($_POST['paypal_order_id'] ?? ''));
        if (!$paypal_order_id) {
            wp_send_json_error(['message' => __('Invalid PayPal order', 'travel-agency-platform')]);
        }

        global $wpdb;
        if (class_exists('TAP_Payment')) {
            $booking_id = (int) TAP_Payment::find_booking_by_order($paypal_order_id);
        } else {
            $booking_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT booking_id FROM {$wpdb->prefix}tap_booking_meta WHERE meta_key = '_tap_paypal_order_id' AND meta_value = %s LIMIT 1",
                $paypal_order_id
            ));
            if (!$booking_id) {
                $booking_id = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_tap_paypal_order_id' AND meta_value = %s LIMIT 1",
                    $paypal_order_id
                ));
            }
        }

        if (!$booking_id) {
            wp_send_json_error(['message' => __('Booking not found', 'travel-agency-platform')]);
        }

        $booking = TAP_Booking::get_booking($booking_id);
        $uid = get_current_user_id();
        $owner_ok = $uid && $booking && (int) $booking->client_id === $uid;
        $guest_ok = !$uid && $booking && (int) $booking->client_id === 0 && TAP_Guest_Checkout::get_guest_pay_token($booking->booking_code);
        if (!$booking || (!$owner_ok && !$guest_ok)) {
            wp_send_json_error(['message' => __('Booking not found', 'travel-agency-platform')]);
        }

        // Never capture for a reservation that is no longer active: the client
        // is still taken to PayPal's approval, but their money must not reach
        // us for a dead booking (a capture that slips through this guard is
        // auto-refunded by record_paid_capture).
        if (in_array($booking->status, ['cancelled', 'refunded'], true)) {
            wp_send_json_error(['message' => __('La reserva ya no está vigente; el pago no será procesado.', 'travel-agency-platform')]);
        }

        // Idempotency: a booking already marked paid must not be captured or
        // processed again (protects against retries and double clicks).
        if ('paid' === $booking->payment_status) {
            wp_send_json_success([
                'status'       => 'COMPLETED',
                'capture_id'   => TAP_Booking_Meta::get($booking_id, '_tap_paypal_capture_id', true),
                'booking_id'   => $booking_id,
                'message'      => __('Payment completed successfully!', 'travel-agency-platform'),
            ]);
        }

        // Only capture payments that are still owed (never a refunded booking).
        if (!in_array($booking->payment_status, ['pending', 'partial', 'failed'], true)) {
            wp_send_json_error(['message' => __('Payment status does not allow capture', 'travel-agency-platform')]);
        }
        // A request-to-book listing must be accepted before any money moves;
        // record_paid_capture() would otherwise confirm it and skip the agency.
        if (!TAP_Booking::is_payable($booking)) {
            $msg = in_array($booking->status, ['cancelled', 'refunded'], true)
                ? __('Esta reserva fue cancelada y ya no puede pagarse.', 'travel-agency-platform')
                : __('Esta solicitud aún no ha sido aceptada por la agencia. Cuando sea confirmada podrás pagar.', 'travel-agency-platform');
            wp_send_json_error(['message' => $msg]);
        }

        $result = TAP_PayPal::capture_order($paypal_order_id);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        if ($booking_id && $result['capture_status'] === 'COMPLETED') {
            // Receipts, agency notification and the owed commission all hang off
            // this single event (mark_commission_owed subscribes at priority 20).
            // Never report success if the booking could not be recorded as paid.
            $recorded = TAP_Booking::record_paid_capture(
                $booking_id,
                'paypal',
                $result['capture_id'],
                $result['full_response'] ?? null
            );
            if (is_wp_error($recorded)) {
                wp_send_json_error(['message' => $recorded->get_error_message()]);
            }
        }

        wp_send_json_success([
            'status'       => $result['status'],
            'capture_id'   => $result['capture_id'],
            'booking_id'   => $booking_id,
            'message'      => __('Payment completed successfully!', 'travel-agency-platform'),
        ]);
    }


    public static function create_paypal_order() {
        check_ajax_referer('tap_nonce', 'nonce');

        $booking_id = intval($_POST['booking_id'] ?? 0);
        if (!$booking_id) {
            wp_send_json_error(['message' => __('Invalid booking', 'travel-agency-platform')]);
        }

        $booking = TAP_Booking::get_booking($booking_id);
        if (!$booking) {
            wp_send_json_error(['message' => __('Booking not found', 'travel-agency-platform')]);
        }

        $uid = get_current_user_id();
        $owner_ok = $uid && (int) $booking->client_id === $uid;
        $guest_ok = !$uid && (int) $booking->client_id === 0 && TAP_Guest_Checkout::get_guest_pay_token($booking->booking_code);
        if (!$owner_ok && !$guest_ok) {
            wp_send_json_error(['message' => __('Booking not found', 'travel-agency-platform')]);
        }

        if ($booking->payment_status === 'paid') {
            wp_send_json_error(['message' => __('Booking already paid', 'travel-agency-platform')]);
        }

        // Required waivers must be signed with the current text before any
        // money is captured.
        if (class_exists('TAP_Waiver')
            && TAP_Waiver::is_required($booking->service_type, (int) $booking->service_id)
            && !TAP_Waiver::has_valid((int) $booking->id)) {
            wp_send_json_error(['message' => __('Firma el descargo de responsabilidad antes de pagar.', 'travel-agency-platform')]);
        }
        // Digital contracts are a payment condition: no current acceptance,
        // no charge. This mirrors the waiver gate above.
        if (class_exists('TAP_Legal') && !TAP_Legal::booking_current((int) $booking->id)) {
            wp_send_json_error(['message' => __('Acepta los términos y condiciones antes de pagar.', 'travel-agency-platform')]);
        }

        if (!TAP_Booking::is_payable($booking)) {
            // Distinguish a cancelled/refunded booking from one still awaiting
            // the agency, so the message matches what the client sees on screen.
            $msg = in_array($booking->status, ['cancelled', 'refunded'], true)
                ? __('Esta reserva fue cancelada y ya no puede pagarse.', 'travel-agency-platform')
                : __('Esta solicitud aún no ha sido aceptada por la agencia. Cuando sea confirmada podrás pagar.', 'travel-agency-platform');
            wp_send_json_error(['message' => $msg]);
        }

        $return_url = home_url('/checkout?code=' . $booking->booking_code . '&status=success');
        $cancel_url = home_url('/checkout?code=' . $booking->booking_code . '&status=cancel');

        $result = TAP_PayPal::create_order($booking_id, $return_url, $cancel_url);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success($result);
    }

    /**
     * Create an Onvo hosted checkout session for a booking.
     */
    public static function create_onvo_checkout() {
        check_ajax_referer('tap_nonce', 'nonce');

        $booking_id = intval($_POST['booking_id'] ?? 0);
        if (!$booking_id) {
            wp_send_json_error(['message' => __('Invalid booking', 'travel-agency-platform')]);
        }

        $booking = TAP_Booking::get_booking($booking_id);
        if (!$booking) {
            wp_send_json_error(['message' => __('Booking not found', 'travel-agency-platform')]);
        }

        $uid = get_current_user_id();
        $owner_ok = $uid && (int) $booking->client_id === $uid;
        $guest_ok = !$uid && (int) $booking->client_id === 0 && TAP_Guest_Checkout::get_guest_pay_token($booking->booking_code);
        if (!$owner_ok && !$guest_ok) {
            wp_send_json_error(['message' => __('Booking not found', 'travel-agency-platform')]);
        }

        if ($booking->payment_status === 'paid') {
            wp_send_json_error(['message' => __('Booking already paid', 'travel-agency-platform')]);
        }

        // Required waivers must be signed with the current text before any
        // money is captured.
        if (class_exists('TAP_Waiver')
            && TAP_Waiver::is_required($booking->service_type, (int) $booking->service_id)
            && !TAP_Waiver::has_valid((int) $booking->id)) {
            wp_send_json_error(['message' => __('Firma el descargo de responsabilidad antes de pagar.', 'travel-agency-platform')]);
        }
        // Digital contracts are a payment condition: no current acceptance,
        // no charge. This mirrors the waiver gate above.
        if (class_exists('TAP_Legal') && !TAP_Legal::booking_current((int) $booking->id)) {
            wp_send_json_error(['message' => __('Acepta los términos y condiciones antes de pagar.', 'travel-agency-platform')]);
        }

        if (!TAP_Booking::is_payable($booking)) {
            // Distinguish a cancelled/refunded booking from one still awaiting
            // the agency, so the message matches what the client sees on screen.
            $msg = in_array($booking->status, ['cancelled', 'refunded'], true)
                ? __('Esta reserva fue cancelada y ya no puede pagarse.', 'travel-agency-platform')
                : __('Esta solicitud aún no ha sido aceptada por la agencia. Cuando sea confirmada podrás pagar.', 'travel-agency-platform');
            wp_send_json_error(['message' => $msg]);
        }

        if (!class_exists('TAP_Onvo') || !TAP_Onvo::is_ready()) {
            wp_send_json_error(['message' => __('Onvo Pay is not configured.', 'travel-agency-platform')]);
        }

        $service = get_post($booking->service_id);
        $service_name = $service ? $service->post_title : __('Travel Service', 'travel-agency-platform');

        $return_url = home_url('/checkout?code=' . $booking->booking_code . '&status=success');
        $cancel_url = home_url('/checkout?code=' . $booking->booking_code . '&status=cancel');

        // Use the booking's frozen currency, not the service's current meta
        // currency (which may have changed since creation) nor the display
        // currency (e.g. $240 USD showing as ₡240 CRC).
        $currency = !empty($booking->currency) ? (string) $booking->currency : '';
        if ('' === $currency) {
            $prefix = class_exists('TAP_Post_Types') ? TAP_Post_Types::meta_prefix($booking->service_type) : '';
            $currency = $prefix ? (string) get_post_meta($booking->service_id, '_tap_' . $prefix . '_currency', true) : '';
        }
        if ('' === $currency) $currency = 'USD';
        $remaining = TAP_Booking::remaining_amount($booking);

        $line_items = [[
            'quantity'   => 1,
            'unitAmount' => TAP_Onvo::to_minor_units($remaining, $currency),
            'currency'   => strtoupper($currency),
            'description' => sprintf(__('Booking %s - %s', 'travel-agency-platform'), $booking->booking_code, $service_name),
        ],];

        $result = TAP_Onvo::create_checkout_session($line_items, $return_url, $cancel_url, '', [
            'booking_id'   => $booking->id,
            'booking_code' => $booking->booking_code,
        ]);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        // Store the session/intent reference AND a ledger row at creation.
        // The webhook later receives a different id (the payment intent), so
        // resolving only from the intent used to be circular and the booking
        // stayed unpaid after a successful charge.
        if (is_object($result) && !empty($result->id)) {
            TAP_Booking_Meta::update($booking_id, '_tap_onvo_checkout_session_id', (string) $result->id);
            TAP_Booking_Meta::update($booking_id, '_tap_onvo_expected_amount', $remaining);
            TAP_Payment::record_order((string) $result->id, 'booking', (int) $booking_id, $remaining, 'pending');
        }

        // Extract redirect URL from result.
        $redirect_url = '';
        if (is_object($result)) {
            $redirect_url = $result->url ?? ($result->redirectUrl ?? ($result->checkoutUrl ?? ''));
        }

        if (empty($redirect_url)) {
            wp_send_json_error(['message' => __('Could not create Onvo checkout session.', 'travel-agency-platform')]);
        }

        wp_send_json_success(['redirect_url' => $redirect_url]);
    }
}
