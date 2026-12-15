<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
defined('ABSPATH') || exit;

/**
 * Travel insurance: plans, quotes, issuance, commission.
 */
class TAP_Travel_Insurance {

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_travel_insurance';
    }

    /** Available plans. */
    public static function plans() {
        return [
            'basic'    => ['label' => __('Básico', 'travel-agency-platform'), 'price_pct' => 3.0, 'coverage' => __('Cobertura médica básica, cancelación por enfermedad.', 'travel-agency-platform')],
            'standard' => ['label' => __('Estándar', 'travel-agency-platform'), 'price_pct' => 5.0, 'coverage' => __('Médica, cancelación, equipaje, vuelos.', 'travel-agency-platform')],
            'premium'  => ['label' => __('Premium', 'travel-agency-platform'), 'price_pct' => 8.0, 'coverage' => __('Cobertura completa: médica, cancelación, equipaje, vuelos, aventura.', 'travel-agency-platform')],
        ];
    }

    /** Quote a premium for a booking amount. */
    public static function quote($plan, $amount) {
        $plans = self::plans();
        if (!isset($plans[$plan])) return 0;
        $pct = (float) $plans[$plan]['price_pct'];
        return round((float) $amount * $pct / 100, 2);
    }

    /**
     * Issue (or idempotently return) the policy for a booking.
     *
     * One policy per booking: the first record wins, later calls return it.
     * A booking that has not been paid gets a 'quoted' record only — the
     * policy becomes 'issued' when the traveler actually pays (see
     * on_payment_completed), so unpaid/abandoned bookings never mint
     * issued policies or commission.
     */
    public static function issue($booking_id, $plan) {
        global $wpdb;
        $booking_id = (int) $booking_id;
        $booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}tap_bookings WHERE id = %d", $booking_id));
        if (!$booking) return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'));
        $plan = sanitize_key((string) $plan);
        if (!isset(self::plans()[$plan])) return new WP_Error('invalid_plan', __('Plan inválido.', 'travel-agency-platform'));

        $lock = class_exists('TAP_Payouts') ? TAP_Payouts::acquire_lock('insurance_issue', $booking_id) : '';
        if (class_exists('TAP_Payouts') && '' === $lock) {
            return new WP_Error('busy', __('La póliza se está procesando. Inténtalo de nuevo.', 'travel-agency-platform'));
        }
        try {
            $existing = self::for_booking($booking_id);
            if ($existing) {
                if ('paid' === (string) ($booking->payment_status ?? '') && 'issued' !== (string) $existing->status) {
                    $wpdb->update(self::table(), ['status' => 'issued', 'issued_at' => current_time('mysql')], ['id' => (int) $existing->id]);
                }
                return (int) $existing->id;
            }

            // Use the premium frozen at booking time. Recalculating it from
            // the total (which already contains the premium) produced a
            // policy amount different from what the traveler actually paid.
            // The recalculation fallback is kept only for legacy paid rows
            // created before the premium column existed.
            $paid = 'paid' === (string) ($booking->payment_status ?? '');
            $premium = round((float) ($booking->insurance_premium ?? 0), 2);
            if ($premium <= 0 && $paid) {
                $premium = round((float) self::quote($plan, (float) ($booking->commission_base ?? $booking->total_amount)), 2);
            }
            if ($premium <= 0) return new WP_Error('invalid_plan', __('Plan inválido.', 'travel-agency-platform'));

            // Commission for platform (20% of premium).
            $commission = round($premium * 0.20, 2);

            $wpdb->insert(self::table(), [
                'booking_id' => $booking_id,
                'plan'       => $plan,
                'provider'   => 'internal',
                'premium'    => $premium,
                'commission' => $commission,
                'status'     => $paid ? 'issued' : 'quoted',
                'issued_at'  => $paid ? current_time('mysql') : null,
            ]);
            $id = (int) $wpdb->insert_id;
            if (!$id) {
                return new WP_Error('db_error', __('No se pudo emitir la póliza.', 'travel-agency-platform'));
            }

            // Generate policy number.
            $policy = 'POL-' . gmdate('Ymd') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
            $wpdb->update(self::table(), ['policy_number' => $policy], ['id' => $id]);

            return $id;
        } finally {
            if ('' !== $lock) {
                TAP_Payouts::release_lock($lock);
            }
        }
    }

    /** Activate a quoted policy once the booking is actually paid. */
    public static function on_payment_completed($booking_id) {
        $existing = self::for_booking((int) $booking_id);
        if ($existing) {
            self::issue((int) $booking_id, (string) $existing->plan);
        }
    }

    /** Get insurance for a booking. */
    public static function for_booking($booking_id) {
        global $wpdb;
        $t = self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE booking_id = %d", (int) $booking_id));
    }

    /** Render insurance options for checkout (shortcode/helper). */
    public static function render_options($booking_id) {
        $booking_id = (int) $booking_id;
        ob_start();
        ?>
        <div class="tap-insurance-options" style="margin:16px 0;padding:16px;border:1px solid var(--tap-border);border-radius:var(--tap-radius-lg);background:var(--tap-surface-muted);">
            <h4 style="margin:0 0 8px;"><?php esc_html_e('Seguro de viaje', 'travel-agency-platform'); ?></h4>
            <p style="margin:0 0 12px;font-size:var(--tap-text-sm);color:var(--tap-neutral-500);"><?php esc_html_e('Protege tu viaje con un seguro. Selecciona un plan:', 'travel-agency-platform'); ?></p>
            <?php foreach (self::plans() as $key => $plan): ?>
                <label style="display:flex;align-items:flex-start;gap:8px;margin-bottom:8px;cursor:pointer;">
                    <input type="radio" name="insurance_plan" value="<?php echo esc_attr($key); ?>">
                    <span>
                        <strong><?php echo esc_html($plan['label']); ?></strong>
                        — <?php echo esc_html($plan['coverage']); ?>
                        <br><small style="color:var(--tap-primary-dark);font-weight:600;"><?php echo esc_html(TAP_Currency::fmt(self::quote($key, 100))); ?> por cada 100 de monto</small>
                    </span>
                </label>
            <?php endforeach; ?>
            <label style="display:flex;align-items:center;gap:8px;margin-top:8px;">
                <input type="radio" name="insurance_plan" value="" checked>
                <span><?php esc_html_e('Sin seguro', 'travel-agency-platform'); ?></span>
            </label>
        </div>
        <?php
        return ob_get_clean();
    }

    /** Init: REST endpoint to issue insurance. */
    public static function init() {
        add_action('rest_api_init', function () {
            register_rest_route('tap/v1', '/insurance/issue', [
                'methods'             => 'POST',
                'callback'            => [__CLASS__, 'rest_issue'],
                'permission_callback' => function () {
                    return is_user_logged_in();
                },
            ]);
        });
        add_action('tap_booking_created', [__CLASS__, 'on_booking_created'], 10, 2);
        add_action('tap_payment_completed', [__CLASS__, 'on_payment_completed'], 40, 1);
    }

    public static function on_booking_created($booking_id, $data) {
        if (empty($data['insurance_plan'])) return;
        $plan = sanitize_key($data['insurance_plan']);
        if (!isset(self::plans()[$plan])) return;
        self::issue((int) $booking_id, $plan);
    }

    public static function rest_issue($request) {
        $params = $request->get_params();
        $booking_id = absint($params['booking_id'] ?? 0);
        $plan       = sanitize_key($params['plan'] ?? '');
        if (!$booking_id || !isset(self::plans()[$plan])) {
            return new WP_Error('invalid', __('Datos inválidos.', 'travel-agency-platform'), ['status' => 400]);
        }
        // Ownership check: only the booking owner or the agency/admin may issue.
        global $wpdb;
        $booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}tap_bookings WHERE id = %d", $booking_id));
        if (!$booking) {
            return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'), ['status' => 404]);
        }
        $uid = get_current_user_id();
        $is_admin = current_user_can('manage_options');
        $is_owner = ((int) $booking->client_id === $uid);
        $agency = $booking->agency_id ? TAP_Booking::get_agency_for_user($uid) : 0;
        $is_agency = $agency && (int) $agency === (int) $booking->agency_id;
        if (!$is_admin && !$is_owner && !$is_agency) {
            return new WP_Error('forbidden', __('No tienes permiso para esta reserva.', 'travel-agency-platform'), ['status' => 403]);
        }
        // A policy can only be issued against money actually received: an
        // unpaid booking must never mint an issued policy (or its
        // commission) through this endpoint.
        if ('paid' !== (string) ($booking->payment_status ?? '')) {
            return new WP_Error('unpaid_booking', __('La póliza solo puede emitirse para reservas pagadas.', 'travel-agency-platform'), ['status' => 402]);
        }
        $id = self::issue($booking_id, $plan);
        if (is_wp_error($id)) {
            return $id;
        }
        return rest_ensure_response(['id' => $id, 'policy' => 'POL-' . gmdate('Ymd') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT)]);
    }
}
