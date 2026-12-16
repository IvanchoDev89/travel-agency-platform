<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.EscapeOutput
// phpcs:disable WordPress.WP.I18n.NonSingularStringLiteralText
// phpcs:disable WordPress.WP.GlobalVariablesOverride
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.Security.NonceVerification
// phpcs:disable WordPress.Security.EscapeOutput
defined('ABSPATH') || exit;

class TAP_Booking {

    /**
     * Allowed booking status transitions (state machine).
     * Keys = current status, values = statuses reachable from it.
     * Filterable via 'tap_booking_status_transitions'.
     */
    public static $transitions = [
        'request'   => ['pending', 'confirmed', 'cancelled'],
        'pending'   => ['confirmed', 'completed', 'cancelled', 'refunded'],
        'confirmed' => ['completed', 'no_show', 'cancelled', 'refunded'],
        'completed' => ['refunded', 'cancelled', 'no_show'],
        'cancelled' => [],
        'refunded'  => [],
        'no_show'   => [],
    ];

    /*
     * Cancellation policy and refund domain.
     *
     * The implementation lives in TAP_Refunds; these wrappers keep the public
     * TAP_Booking API stable for the plugin and for the test suites.
     */








    /**
     * Supported service type slugs (used by settings and policy resolution).
     */
    public static function service_type_slugs() {
        return class_exists('TAP_Service_Types') ? TAP_Service_Types::bookable() : [];
    }

    /**
     * Human readable labels for service types.
     */
    public static function service_type_labels() {
        return [
            'tap_accommodation' => __('Alojamiento', 'travel-agency-platform'),
            'tap_tour'          => __('Tour', 'travel-agency-platform'),
        'tap_experience'    => __('Experience', 'travel-agency-platform'),
            'tap_transport'     => __('Transporte', 'travel-agency-platform'),
            'tap_car_rental'    => __('Alquiler de coches', 'travel-agency-platform'),
            'tap_boat'          => __('Barco', 'travel-agency-platform'),
            'tap_package'       => __('Paquete', 'travel-agency-platform'),
            'tap_equipment'     => __('Equipo', 'travel-agency-platform'),
        ];
    }

    public static function get_booking_fee($subtotal) {
        $type  = get_option('tap_booking_fee_type', 'none');
        $value = floatval(get_option('tap_booking_fee_value', 0));
        if ('none' === $type || $value <= 0) {
            return 0.0;
        }
        if ('fixed' === $type) {
            return round($value, 2);
        }
        if ('percent' === $type) {
            return round($subtotal * ($value / 100), 2);
        }
        return 0.0;
    }

    /**
     * Booking mode of a listing: 'instant' (direct booking + payment) or
     * 'request' (request-to-book: the agency must first accept the request).
     */
    public static function booking_mode($service_type = '', $service_id = 0) {
        $service_id = intval($service_id);
        if ($service_id && get_post_type($service_id) === sanitize_text_field($service_type)) {
            if (get_post_meta($service_id, '_tap_booking_mode', true) === 'request') {
                return 'request';
            }
        }
        return 'instant';
    }

    /**
     * Effective payment-hold window in minutes.
     *
     * An empty option (the default install) used to cast to 0 and disable the
     * expiry entirely while the checkout still showed a countdown. Empty now
     * means "use the 30-minute default"; an explicit 0 keeps the documented
     * ability to disable the hold via the filter.
     */
    public static function payment_hold_minutes() {
        $raw = get_option('tap_payment_hold_minutes', '');
        if ('' === $raw || null === $raw || false === $raw) {
            $minutes = 30;
        } else {
            $minutes = max(0, (int) $raw);
        }
        return (int) apply_filters('tap_payment_hold_minutes', $minutes);
    }

    /**
     * Payment window granted after a request is accepted (minutes).
     *
     * Requests are often accepted hours after they were created, so measuring
     * their hold from created_at left the traveller with an already-expired
     * link. Accepted requests get their own, longer window (24 h by default).
     */
    public static function request_payment_hold_minutes() {
        $raw = get_option('tap_request_payment_hold_minutes', '');
        if ('' === $raw || null === $raw || false === $raw) {
            $minutes = 1440;
        } else {
            $minutes = max(0, (int) $raw);
        }
        return (int) apply_filters('tap_request_payment_hold_minutes', $minutes);
    }

    /**
     * When this booking's payment window started (local MySQL datetime).
     * Legacy bookings without the meta fall back to created_at.
     */
    public static function payment_due_at($booking) {
        if (!$booking) return '';
        $due = (string) TAP_Booking_Meta::get((int) $booking->id, '_tap_payment_due_at', true);
        if ('' !== $due) return $due;
        return (string) ($booking->created_at ?? '');
    }

    /** Effective payment window for this booking, in minutes. */
    public static function payment_window_minutes($booking) {
        if ($booking) {
            $custom = (int) TAP_Booking_Meta::get((int) $booking->id, '_tap_payment_window_minutes', true);
            if ($custom > 0) return $custom;
        }
        return self::payment_hold_minutes();
    }

    /** Unix timestamp when the payment window ends (0 = no expiry). */
    public static function payment_deadline($booking) {
        $window = self::payment_window_minutes($booking);
        if ($window < 1) return 0;
        $start = strtotime(self::payment_due_at($booking));
        if (!$start) return 0;
        return $start + $window * MINUTE_IN_SECONDS;
    }

    /** Seconds left to complete payment; 0 when expired or non-expiring. */
    public static function payment_seconds_left($booking) {
        $deadline = self::payment_deadline($booking);
        if (!$deadline) return 0;
        return max(0, $deadline - current_time('timestamp'));
    }

    /**
     * Start (or restart) the payment window of a booking from now.
     * The optional window is stored so the deadline survives later changes
     * to the global setting.
     */
    public static function start_payment_window($booking_id, $minutes = null) {
        $booking_id = (int) $booking_id;
        if ($booking_id <= 0) return;
        TAP_Booking_Meta::update($booking_id, '_tap_payment_due_at', current_time('mysql'));
        if (null !== $minutes) {
            TAP_Booking_Meta::update($booking_id, '_tap_payment_window_minutes', max(0, (int) $minutes));
        }
    }

    /**
     * Cancel an unpaid booking whose payment window already elapsed.
     *
     * The cron is only a safety net; until it runs, an expired booking would
     * keep holding its slot and the traveller could not rebook the same date.
     * Returns true when this call actually cancelled the booking.
     */
    public static function expire_if_unpaid($booking) {
        if (!$booking || in_array((string) $booking->payment_status, ['paid', 'refunded'], true)) return false;
        if (!in_array($booking->status, ['pending', 'confirmed'], true)) return false;
        $deadline = self::payment_deadline($booking);
        if (!$deadline || current_time('timestamp') <= $deadline) return false;
        $reason = __('La reserva se canceló automáticamente por no completarse el pago dentro del plazo.', 'travel-agency-platform');
        return true === self::apply_cancellation((int) $booking->id, $booking, 'system', 'cancelled', $reason);
    }

    /** Per-request guard: once a resource was swept, don't re-query for it. */
    private static $hold_sweep_memo = [];
    private static $hold_swept_rooms = [];

    /**
     * Release expired unpaid holds immediately (lazy sweep).
     *
     * Availability checks call this right before counting occupancy so an
     * abandoned checkout no longer blocks the next traveller while waiting
     * for cron. Context filters narrow the scan to one room/service; no
     * context sweeps globally (used by the 5-minute cron).
     *
     * Only unpaid/failed holds are swept inline: a partial capture triggers a
     * real gateway refund when cancelled and stays in the cron path.
     *
     * @param int   $limit   Max bookings to expire per call.
     * @param array $context Optional: room_id, room_ids, service_type, service_id.
     * @return int Number of bookings cancelled.
     */
    public static function release_expired_holds($limit = 50, array $context = []) {
        global $wpdb;
        $windows = array_filter(
            [self::payment_hold_minutes(), self::request_payment_hold_minutes()],
            static function ($minutes) { return $minutes > 0; }
        );
        if (!$windows) {
            return 0;
        }
        $rooms = [];
        if (!empty($context['room_ids'])) {
            $rooms = array_values(array_filter(array_map('intval', (array) $context['room_ids'])));
        } elseif (!empty($context['room_id'])) {
            $rooms = [(int) $context['room_id']];
        }
        $service_type = isset($context['service_type']) ? sanitize_key((string) $context['service_type']) : '';
        $service_id = isset($context['service_id']) ? (int) $context['service_id'] : 0;

        if ($rooms) {
            $pending_rooms = array_values(array_diff($rooms, self::$hold_swept_rooms));
            if (!$pending_rooms) {
                return 0;
            }
            $rooms = $pending_rooms;
            foreach ($rooms as $rid) {
                self::$hold_swept_rooms[] = $rid;
            }
        } else {
            $memo_key = ($service_type && $service_id) ? 'svc:' . $service_type . ':' . $service_id : 'global';
            if (!empty(self::$hold_sweep_memo[$memo_key])) {
                return 0;
            }
            // Mark before querying so a concurrent call in the same request
            // does not repeat the scan; failures are harmless (next request retries).
            self::$hold_sweep_memo[$memo_key] = true;
        }

        $shortest = min($windows);
        $cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp') - $shortest * MINUTE_IN_SECONDS);
        $table = $wpdb->prefix . 'tap_bookings';
        $meta_table = $wpdb->prefix . 'tap_booking_meta';

        $where = "b.status IN ('pending','confirmed') AND b.payment_status IN ('pending','failed')";
        $where_params = [];
        if ($rooms) {
            $ph = implode(',', array_fill(0, count($rooms), '%d'));
            $where .= " AND b.room_id IN ({$ph})";
            $where_params = array_merge($where_params, $rooms);
        }
        if ($service_type && $service_id) {
            $where .= ' AND b.service_type = %s AND b.service_id = %d';
            $where_params[] = $service_type;
            $where_params[] = $service_id;
        }
        $params = array_merge($where_params, [$cutoff, $cutoff, max(1, (int) $limit)]);

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT b.id FROM {$table} b
             LEFT JOIN {$meta_table} m ON m.booking_id = b.id AND m.meta_key = '_tap_payment_due_at'
             WHERE {$where}
               AND (
                   (m.meta_value IS NOT NULL AND m.meta_value <> '' AND m.meta_value < %s)
                   OR ((m.meta_value IS NULL OR m.meta_value = '') AND b.created_at < %s)
               )
             ORDER BY b.created_at ASC
             LIMIT %d",
            $params
        ));
        $count = 0;
        foreach ((array) $ids as $id) {
            $booking = self::get_booking((int) $id);
            if (!$booking) {
                continue;
            }
            if (self::expire_if_unpaid($booking)) {
                ++$count;
            }
        }
        return $count;
    }

    /** Cron safety net: sweep all expired unpaid holds. */
    public static function sweep_expired_holds() {
        self::reset_hold_sweep_memo();
        return self::release_expired_holds(200);
    }

    /**
     * A booking is payable once the agency has accepted it (status 'pending'
     * after a request, or a direct instant booking) and no payment was made.
     */
    public static function is_payable($booking) {
        if (!$booking) return false;
        if ('paid' === $booking->payment_status) return false;
        if (!in_array($booking->status, ['pending', 'confirmed'], true)) return false;
        // The client-side countdown is cosmetic; the server is authoritative.
        // Once the payment window elapses, payment must be refused (the cron
        // will cancel the booking shortly after).
        $deadline = self::payment_deadline($booking);
        if ($deadline && current_time('timestamp') > $deadline) {
            return false;
        }
        return true;
    }

    /**
     * Front-end redirect a cancelled/request booking should land on after
     * being created or accepted.
     */
    public static function redirect_target($booking) {
        if ($booking && $booking->status === 'request') {
            return home_url('/booking-detail/?code=' . rawurlencode($booking->booking_code));
        }
        return home_url('/checkout?code=' . rawurlencode($booking->booking_code));
    }

    /**
     * One-click "book again" URL that reopens the same service with the same
     * dates and party size, so an expired/cancelled booking is not a dead end.
     */
    public static function rebook_url($booking) {
        $fallback = home_url('/search-results/');
        if (!$booking || empty($booking->service_id)) return $fallback;
        $permalink = get_permalink((int) $booking->service_id);
        if (!$permalink) return $fallback;
        $args = [];
        if (!empty($booking->check_in))  $args['check_in']  = (string) $booking->check_in;
        if (!empty($booking->check_out)) $args['check_out'] = (string) $booking->check_out;
        $args['adults'] = max(1, (int) $booking->adults);
        if ((int) $booking->children > 0) {
            $args['children'] = (int) $booking->children;
        }
        if ((int) ($booking->slot_id ?? 0) > 0) {
            $args['slot_id'] = (int) $booking->slot_id;
        }
        return add_query_arg($args, $permalink) . '#tap-booking-widget';
    }

    /**
     * Creates a booking from a raw payload and returns its id and code.
     *
     * @param array $data Raw booking payload (service_type, service_id, dates…).
     * @return array{booking_id:int, booking_code:string}|WP_Error
     */
    public static function create($data) {
        global $wpdb;

        // Client-supplied idempotency key: a replayed submit (double click,
        // network retry) returns the booking created the first time instead of
        // creating a duplicate. The key is scoped to the caller (user id or
        // guest email) AND to the payload, so reusing the same key after
        // changing dates/guests can never surface the previous booking.
        $idem = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : '';
        $idem_scope = get_current_user_id()
            ? 'u:' . get_current_user_id()
            : 'g:' . strtolower(sanitize_email((string) ($data['guest_email'] ?? '')));
        $idem_payload = wp_json_encode([
            'service_type' => sanitize_text_field((string) ($data['service_type'] ?? '')),
            'service_id'   => (int) ($data['service_id'] ?? 0),
            'room_id'      => (int) ($data['room_id'] ?? 0),
            'slot_id'      => (int) ($data['slot_id'] ?? 0),
            'check_in'     => sanitize_text_field((string) ($data['check_in'] ?? '')),
            'check_out'    => sanitize_text_field((string) ($data['check_out'] ?? '')),
            'adults'       => (int) ($data['adults'] ?? 1),
            'children'     => (int) ($data['children'] ?? 0),
            'guest_email'  => strtolower(sanitize_email((string) ($data['guest_email'] ?? ''))),
        ]);
        $idem_hash = $idem !== '' ? hash('sha256', $idem . '|' . $idem_scope . '|' . $idem_payload) : '';
        $idem_transient = $idem_hash !== '' ? 'tap_idem_' . $idem_hash : '';
        if ($idem_hash !== '') {
            // Persistent check first: a transient can be evicted or expire, and
            // a duplicate booking would mean the traveler is charged twice.
            global $wpdb;
            $existing_id = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT id FROM ' . $wpdb->prefix . 'tap_bookings WHERE idempotency_key = %s LIMIT 1',
                $idem_hash
            ));
            if (!$existing_id) {
                $replayed = get_transient($idem_transient);
                $existing_id = (int) $replayed;
            }
            if ($existing_id) {
                $existing = self::get_booking($existing_id);
                if ($existing) {
                    return [
                        'booking_id'   => (int) $existing->id,
                        'booking_code' => (string) $existing->booking_code,
                        'status'       => (string) $existing->status,
                        'message'      => __('Booking created successfully', 'travel-agency-platform'),
                    ];
                }
            }
        }

        // High-entropy booking code with a uniqueness retry loop (the column
        // is UNIQUE, so a birthday collision must never resolve to another
        // booking's voucher).
        $booking_code = self::unique_booking_code();
        $agency_id = self::resolve_agency_id($data['service_type'], $data['service_id']);

        if ($agency_id && !TAP_Approval::is_approved($agency_id)) {
            return new WP_Error('agency_pending', __('La agencia que ofrece este servicio aún está en revisión y no puede recibir reservas.', 'travel-agency-platform'));
        }

        // Guest counts are client-supplied: a negative or zero party size would
        // yield a negative price/commission and, for tours, offset the booked
        // SUM to oversell. Require at least one adult and a non-negative child
        // count; the per-service limits (room occupancy, tour capacity) are
        // enforced further down.
        $adults   = intval($data['adults'] ?? 1);
        $children = intval($data['children'] ?? 0);
        if ($adults < 1 || $children < 0) {
            return new WP_Error('invalid_guests', __('El número de huéspedes no es válido.', 'travel-agency-platform'));
        }
        foreach (['check_in', 'check_out'] as $date_field) {
            if (!empty($data[$date_field]) && !self::parse_date($data[$date_field])) {
                return new WP_Error('invalid_date', __('Las fechas no son válidas.', 'travel-agency-platform'));
            }
        }

        // Rooms only exist inside accommodations. Ignore a stray room_id on
        // any other service type: otherwise it would take a room lock and run
        // the whole room-availability gate for a tour/package booking.
        if ('tap_accommodation' !== sanitize_text_field($data['service_type'])) {
            $data['room_id'] = 0;
        }

        // The room is client-supplied and the whole occupancy gate (lock,
        // overlap COUNT, insert) keys on it. Without this check a booking can
        // point at another agency's room to price itself from that room's
        // tariff and, worse, to block its inventory for the chosen dates.
        $room_id = !empty($data['room_id']) ? intval($data['room_id']) : 0;
        if ($room_id) {
            $room        = get_post($room_id);
            $room_parent = $room ? (int) get_post_meta($room_id, '_tap_room_accommodation_id', true) : 0;
            if (!$room || 'tap_room' !== $room->post_type
                || !$room_parent
                || $room_parent !== intval($data['service_id'])) {
                return new WP_Error('room_mismatch', __('La habitación seleccionada no pertenece a este alojamiento.', 'travel-agency-platform'));
            }
        }

        $commission_percent = self::get_agency_commission($agency_id);

        // Currency is ALWAYS derived from the service. A client-supplied value
        // would desync PayPal/Onvo capture validation from the displayed price.
        $svc_type = sanitize_text_field($data['service_type']);
        $prefix = class_exists('TAP_Post_Types') ? TAP_Post_Types::meta_prefix($svc_type) : '';
        $booking_currency = $prefix ? strtoupper((string) get_post_meta((int) $data['service_id'], '_tap_' . $prefix . '_currency', true)) : '';
        if ('' === $booking_currency) { $booking_currency = 'USD'; }

        $total = TAP_Booking_Pricing::calculate_price(
            sanitize_text_field($data['service_type']),
            intval($data['service_id']),
            $data['check_in'] ?? '',
            $data['check_out'] ?? '',
            $adults,
            $children,
            !empty($data['room_id']) ? intval($data['room_id']) : 0,
            !empty($data['slot_id']) ? intval($data['slot_id']) : 0
        );

        // Private tour upgrade (upsell): flat price for the whole group.
        if (!empty($data['private_upgrade']) && 'tap_tour' === sanitize_text_field($data['service_type'])) {
            $private_price = (float) get_post_meta((int) $data['service_id'], '_tap_tour_private_price', true);
            if ($private_price > 0) {
                $total = $private_price;
            }
        }

        // Extras (upsells) selected by the client. Added to the subtotal so
        // the agency earns commission on them too.
        $service_type = sanitize_text_field($data['service_type']);
        $service_id   = intval($data['service_id']);
        $extras_total = 0.0;
        if (class_exists('TAP_Service_Extras')) {
            // Mandatory extras are injected even when the client sends none.
            $effective_extras = TAP_Service_Extras::effective_ids($data['extras'] ?? [], $service_type, $service_id);
            if ($effective_extras) {
                $extras_total = TAP_Service_Extras::total_for(
                    $effective_extras, $adults, $children, $service_type, $service_id
                );
                $data['extras'] = $effective_extras;
            }
        }
        $subtotal = round($total + $extras_total, 2);

        // One shared money calculation drives both this write and the public
        // quote endpoint, so the displayed price is exactly what gets charged.
        $client_id_for_referral = (int) get_current_user_id();
        $money = TAP_Booking_Pricing::money_breakdown(
            $subtotal,
            $subtotal,
            sanitize_text_field($data['service_type']),
            intval($data['service_id']),
            [
                'client_id'      => $client_id_for_referral,
                'referral_code'  => $data['referral_code'] ?? '',
                'guest_email'    => $data['guest_email'] ?? '',
                'coupon_code'    => $data['coupon_code'] ?? '',
                'insurance_plan' => $data['insurance_plan'] ?? '',
            ],
            true,
            $commission_percent
        );
        $booking_fee        = $money['booking_fee'];
        $referral_code      = $money['referral_code'];
        $referral_referrer  = $money['referral_referrer'];
        $referral_discount  = $money['referral_discount'];
        $coupon_code        = $money['coupon_code'];
        $coupon_discount    = $money['coupon_discount'];
        $commission_base    = $money['commission_base'];
        $insurance_premium  = $money['insurance_premium'];
        $commission_percent = $money['commission_percent'];
        $commission_amount  = $money['commission_amount'];
        $total              = $money['total'];

        $nights = 0;
        $d1 = self::parse_date($data['check_in'] ?? '');
        $d2 = self::parse_date($data['check_out'] ?? '');
        if ($d1 && $d2) {
            $night_count = (int) $d1->diff($d2)->days;
            // A same-day tour/experience is not a one-night stay: storing 0
            // keeps vouchers, invoices and emails from showing "Noches: 1".
            $single_day = in_array(sanitize_text_field($data['service_type'] ?? ''), ['tap_tour', 'tap_experience'], true);
            $nights = $night_count > 0 ? $night_count : ($single_day ? 0 : 1);
        }

        $room_check_in = !empty($data['check_in']) ? sanitize_text_field($data['check_in']) : '';
        $room_check_out = !empty($data['check_out']) ? sanitize_text_field($data['check_out']) : '';

        $today = current_time('Y-m-d');
        if ($room_check_in && $room_check_in < $today) {
            return new WP_Error('past_date', __('No puedes reservar para una fecha pasada. Revisa la fecha de inicio.', 'travel-agency-platform'));
        }
        // For single-day services (tours/experiences) check_out may equal check_in.
        $is_tour = in_array(sanitize_text_field($data['service_type'] ?? ''), ['tap_tour', 'tap_experience'], true);
        if (!$is_tour && $room_check_in && $room_check_out && $room_check_out <= $room_check_in) {
            return new WP_Error('bad_range', __('La fecha de salida debe ser posterior a la de entrada.', 'travel-agency-platform'));
        }

        // Guest checkout support: logged-out visitors book with client_id = 0 and
        // their contact data in the guest_* columns (no WordPress account required).
        $client_id = (int) get_current_user_id();
        $guest_email = !empty($data['guest_email']) ? sanitize_email($data['guest_email']) : '';

        if (!$client_id && !is_email($guest_email)) {
            return new WP_Error(
                'guest_email_required',
                __('Debes indicar un correo electrónico válido para completar la reserva.', 'travel-agency-platform')
            );
        }

        // Serialize the availability check + insert per room/tour slot so two
        // simultaneous bookings cannot both pass the COUNT() pre-check and
        // oversell the same dates (advisory MySQL lock, always released).
        $locks = [];
        if (!empty($data['room_id']) && $room_check_in && $room_check_out) {
            $locks[] = 'tap_room_' . intval($data['room_id']);
        }
        if (in_array(sanitize_text_field($data['service_type']), ['tap_tour', 'tap_experience'], true) && !empty($data['check_in'])) {
            $locks[] = 'tap_tour_' . intval($data['service_id']) . '_' . sanitize_text_field($data['check_in']);
        }

        // GET_LOCK returns 1 on success, 0 on timeout and NULL on error. If we
        // cannot take a lock we must NOT fall through unsynchronized (that is
        // exactly the race the lock exists to prevent): release what we hold
        // and ask the caller to retry.
        $acquired = [];
        foreach ($locks as $lock_key) {
            if (1 === (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_key))) {
                $acquired[] = $lock_key;
                continue;
            }
            foreach (array_reverse($acquired) as $held) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $held));
            }
            return new WP_Error('booking_busy', __('No pudimos procesar la reserva en este momento. Intenta nuevamente en unos segundos.', 'travel-agency-platform'));
        }

        $create_error = null;
        $booking_id   = 0;
        $tour_slot_id = 0;
        $slot_booked  = false;
        $coupon_consumed = false;

        // Release expired unpaid holds for this resource before counting
        // occupancy, so a lapsed checkout never blocks the next traveller.
        if (!empty($data['room_id']) && $room_check_in && $room_check_out) {
            self::release_expired_holds(50, ['room_id' => (int) $data['room_id']]);
        } elseif (in_array(sanitize_text_field($data['service_type']), ['tap_tour', 'tap_experience'], true) && !empty($data['check_in'])) {
            self::release_expired_holds(50, [
                'service_type' => sanitize_text_field($data['service_type']),
                'service_id'   => (int) $data['service_id'],
            ]);
        }

        try {
            if (!empty($data['room_id']) && $room_check_in && $room_check_out) {
                $table = $wpdb->prefix . 'tap_bookings';
                $overlap = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM $table
                     WHERE room_id = %d
                       AND status NOT IN ('cancelled', 'refunded', 'request')
                       AND check_in < %s AND check_out > %s",
                    intval($data['room_id']),
                    $room_check_out,
                    $room_check_in
                ));

                $inventory = intval(get_post_meta(intval($data['room_id']), '_tap_room_inventory', true)) ?: 1;
                if (intval($overlap) >= $inventory) {
                    $create_error = new WP_Error('room_unavailable', __('The room is not available for the selected dates.', 'travel-agency-platform'));
                } else {
                    // Blocked nights (tap_daily_pricing) take precedence over the
                    // generic "no availability" message: a range that touches a
                    // blocked date is rejected explicitly as dates_blocked.
                    $blocked_nights = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$wpdb->prefix}tap_daily_pricing
                         WHERE room_id = %d AND date >= %s AND date < %s AND is_blocked = 1",
                        intval($data['room_id']), $room_check_in, $room_check_out
                    ));
                    if ($blocked_nights > 0) {
                        $create_error = new WP_Error('dates_blocked', __('Alguna de las fechas seleccionadas no está disponible para reservar.', 'travel-agency-platform'));
                    } else {
                        $avail = TAP_Booking_Pricing::get_room_availability(intval($data['room_id']), $room_check_in, $room_check_out);
                        if (!$avail['available']) {
                            $create_error = new WP_Error('dates_full', __('No hay disponibilidad para las fechas seleccionadas.', 'travel-agency-platform'));
                        } else {
                        $room_id = intval($data['room_id']);

                        // Occupancy limits (0/empty meta = unlimited, mirroring
                        // the display filter in get_rooms_with_availability).
                        $max_occ = (int) get_post_meta($room_id, '_tap_room_max_occupancy', true);
                        $max_ad  = (int) get_post_meta($room_id, '_tap_room_max_adults', true);
                        $max_ch  = get_post_meta($room_id, '_tap_room_max_children', true);
                        if (($max_occ > 0 && ($adults + $children) > $max_occ)
                            || ($max_ad > 0 && $adults > $max_ad)
                            || ('' !== $max_ch && $children > (int) $max_ch)) {
                            $create_error = new WP_Error('max_occupancy', __('El número de huéspedes supera la capacidad de la habitación.', 'travel-agency-platform'));
                        } elseif (class_exists('TAP_Pricing')) {
                            // Blocked nights live in tap_daily_pricing (per-date
                            // calendar), not in tap_availability: a range containing
                            // a blocked date must never be booked.
                            $range = TAP_Pricing::get_prices_for_range($room_id, $room_check_in, $room_check_out);
                            if (empty($range['available'])) {
                                $create_error = new WP_Error('dates_blocked', __('Alguna de las fechas seleccionadas no está disponible para reservar.', 'travel-agency-platform'));
                            } else {
                                $min_stay = TAP_Pricing::get_max_min_stay_for_range($room_id, $room_check_in, $room_check_out);
                                if ($min_stay > 1 && $nights < $min_stay) {
                                    $create_error = new WP_Error(
                                        'min_stay',
                                        /* translators: %d: número mínimo de noches */
                                        sprintf(__('Esta habitación requiere una estadía mínima de %d noches.', 'travel-agency-platform'), $min_stay)
                                    );
                                }
                            }
                        }
                    }
                    }  // close blocked_nights else
                }
            }

            $is_tour = in_array(sanitize_text_field($data['service_type']), ['tap_tour', 'tap_experience'], true);
            $is_request_mode = (self::booking_mode($data['service_type'], $data['service_id']) === 'request');
            if (!$create_error && $is_tour) {
                $service_type = sanitize_text_field($data['service_type']);
                $service_id = intval($data['service_id']);
                $check_date = !empty($data['check_in']) ? sanitize_text_field($data['check_in']) : '';

                if ('tap_tour' === $service_type && '' === $check_date) {
                    $create_error = new WP_Error('date_required', __('Selecciona una fecha para el tour.', 'travel-agency-platform'));
                }

                // Resolve the slot for instant AND request bookings: a request
                // must remember the chosen departure so acceptance can reserve
                // the exact seat instead of validating a date aggregate only.
                if (!$create_error) {
                    if (!empty($data['slot_id'])) {
                        $tour_slot_id = (int) $data['slot_id'];
                    } elseif ($check_date && class_exists('TAP_Tour_Availability')) {
                        $day_slots = TAP_Tour_Availability::slots_for($service_type, $service_id, $check_date, $check_date);
                        foreach ($day_slots as $sl) {
                            if (!(int) $sl->is_blocked) {
                                $tour_slot_id = (int) $sl->id;
                                break;
                            }
                        }
                    }
                }

                // Validate slot belongs to this service/date and is not blocked.
                if (!$create_error && $tour_slot_id && class_exists('TAP_Tour_Availability')) {
                    $slot_ok = TAP_Tour_Availability::get_valid_slot_for_service($service_type, $service_id, $check_date, $tour_slot_id, false);
                    if (!$slot_ok) {
                        $create_error = new WP_Error('slot_invalid', __('El horario seleccionado no es válido para este tour o fecha.', 'travel-agency-platform'));
                    }
                }

                // Validate min_people / max_per_booking / max_people and the
                // capacity of the chosen departure (or the legacy date pool
                // when the tour has no slot rows at all).
                if (!$create_error) {
                    $min_people = (int) get_post_meta($service_id, $service_type === 'tap_experience' ? '_tap_exp_min_people' : '_tap_tour_min_people', true);
                    $max_per_booking = (int) get_post_meta($service_id, $service_type === 'tap_experience' ? '_tap_exp_max_per_booking' : '_tap_tour_max_per_booking', true);
                    $max_people = (int) get_post_meta($service_id, $service_type === 'tap_experience' ? '_tap_exp_max_people' : '_tap_tour_max_people', true);

                    if ($min_people > 0 && $adults < $min_people) {
                        $create_error = new WP_Error('min_people', sprintf(__('Este tour requiere un mínimo de %d personas.', 'travel-agency-platform'), $min_people));
                    } elseif ($max_per_booking > 0 && ($adults + $children) > $max_per_booking) {
                        $create_error = new WP_Error('max_per_booking', sprintf(__('Máximo %d personas por reserva.', 'travel-agency-platform'), $max_per_booking));
                    } elseif ($max_people > 0 && ($adults + $children) > $max_people) {
                        $create_error = new WP_Error('max_people', sprintf(__('La capacidad máxima del tour es %d personas.', 'travel-agency-platform'), $max_people));
                    } elseif ($tour_slot_id && class_exists('TAP_Tour_Availability')) {
                        if (!TAP_Tour_Availability::is_available($tour_slot_id, $adults + $children)) {
                            $slot = TAP_Tour_Availability::get_slot($tour_slot_id);
                            if ($slot && (int) $slot->is_blocked) {
                                $create_error = new WP_Error('slot_blocked', __('Esta fecha está bloqueada.', 'travel-agency-platform'));
                            } else {
                                $create_error = new WP_Error('tour_full', __('El tour está completo para esta fecha/horario. Elige otra fecha.', 'travel-agency-platform'));
                            }
                        }
                    } elseif (class_exists('TAP_Tour_Availability')) {
                        // No slot resolved: only a tour without any slot rows
                        // may fall back to the legacy date+capacity pool. If the
                        // tour has a slot ledger, a date without rows means the
                        // operator did not schedule that departure.
                        $has_ledger = TAP_Tour_Availability::has_slots($service_type, $service_id);
                        if (!$has_ledger) {
                            $slots = self::tour_slots($service_id, $check_date, $service_type);
                            $guests = $adults + $children;
                            if ($slots['booked'] + $guests > $slots['capacity']) {
                                $create_error = new WP_Error('tour_full', sprintf(__('El tour está completo para la fecha seleccionada. Quedan %d cupos y solicitaste %d.', 'travel-agency-platform'), $slots['remaining'], $guests));
                            }
                        } else {
                            $create_error = new WP_Error('no_slot', __('No hay horarios disponibles para esta fecha.', 'travel-agency-platform'));
                        }
                    }
                }
            }

            if (!$create_error) {
                // Commit the coupon only now: every availability, date and
                // price gate has passed and the row is about to be written.
                // A failed booking must never burn a use, and the conditional
                // UPDATE closes the validate/increment race.
                if ($coupon_discount > 0 && '' !== $coupon_code && class_exists('TAP_Coupons')) {
                    if (!TAP_Coupons::consume($coupon_code, $subtotal)) {
                        $create_error = new WP_Error('coupon_unavailable', __('El cupón ya no está disponible. Retíralo e intenta de nuevo.', 'travel-agency-platform'));
                    } else {
                        $coupon_consumed = true;
                    }
                }
            }

            if (!$create_error) {
                $result = $wpdb->insert(
                $wpdb->prefix . 'tap_bookings',
                [
                    'booking_code'      => $booking_code,
                    'idempotency_key'   => $idem_hash ?: null,
                    'agency_id'         => $agency_id,
                    'client_id'         => $client_id,
                    'service_type'      => sanitize_text_field($data['service_type']),
                    'service_id'        => intval($data['service_id']),
                    'room_id'           => !empty($data['room_id']) ? intval($data['room_id']) : null,
                    'slot_id'           => !empty($tour_slot_id) ? (int) $tour_slot_id : 0,
                    'package_id'        => !empty($data['package_id']) ? intval($data['package_id']) : null,
                    'check_in'          => !empty($data['check_in']) ? sanitize_text_field($data['check_in']) : null,
                    'check_out'         => !empty($data['check_out']) ? sanitize_text_field($data['check_out']) : null,
                    'adults'            => $adults,
                    'children'          => $children,
                    'nights'            => $nights,
                    'total_amount'      => $total,
                    'currency'          => $booking_currency,
                    'booking_fee'       => $booking_fee,
                    'commission_base'   => $commission_base,
                    'insurance_premium' => $insurance_premium,
                    'commission_amount' => $commission_amount,
                    'commission_percent'=> $commission_percent,
                    'price_breakdown'   => wp_json_encode([
                        'subtotal'          => $subtotal,
                        'referral_discount' => $referral_discount,
                        'coupon_code'       => $coupon_code,
                        'coupon_discount'   => $coupon_discount,
                        'commission_base'   => $commission_base,
                        'insurance_premium' => $insurance_premium,
                        'platform_fee'      => $booking_fee,
                        'commission'        => $commission_amount,
                        'total'             => $total,
                    ]),
                    'status'            => self::booking_mode($data['service_type'], $data['service_id']) === 'request' ? 'request' : 'pending',
                    'payment_status'    => 'pending',
                    'notes'             => !empty($data['notes']) ? sanitize_textarea_field($data['notes']) : '',
                    'guest_name'        => !empty($data['guest_name']) ? sanitize_text_field($data['guest_name']) : null,
                    'guest_email'       => !empty($data['guest_email']) ? sanitize_email($data['guest_email']) : null,
                    'guest_phone'       => !empty($data['guest_phone']) ? sanitize_text_field($data['guest_phone']) : null,
                    'utm_source'        => !empty($data['utm_source']) ? sanitize_text_field($data['utm_source']) : (isset($_GET['utm_source']) ? sanitize_text_field(wp_unslash($_GET['utm_source'])) : null),
                    'utm_medium'        => !empty($data['utm_medium']) ? sanitize_text_field($data['utm_medium']) : (isset($_GET['utm_medium']) ? sanitize_text_field(wp_unslash($_GET['utm_medium'])) : null),
                    'utm_campaign'      => !empty($data['utm_campaign']) ? sanitize_text_field($data['utm_campaign']) : (isset($_GET['utm_campaign']) ? sanitize_text_field(wp_unslash($_GET['utm_campaign'])) : null),
                    'created_at'        => current_time('mysql'),
                ]
				);

				if ($result === false) {
                    // A concurrent request may have won the idempotency UNIQUE
                    // key: return its booking instead of reporting a failure.
                    $winner = $idem_hash ? (int) $wpdb->get_var($wpdb->prepare(
                        'SELECT id FROM ' . $wpdb->prefix . 'tap_bookings WHERE idempotency_key = %s LIMIT 1',
                        $idem_hash
                    )) : 0;
                    if ($winner) {
                        if ($coupon_consumed) {
                            TAP_Coupons::release_used($coupon_code);
                            $coupon_consumed = false;
                        }
                        $existing = self::get_booking($winner);
                        return [
                            'booking_id'   => (int) $existing->id,
                            'booking_code' => (string) $existing->booking_code,
                            'status'       => (string) $existing->status,
                            'message'      => __('Booking created successfully', 'travel-agency-platform'),
                        ];
                    }
                    $create_error = new WP_Error('booking_error', __('Could not create booking', 'travel-agency-platform'));
                } else {
                    $booking_id = $wpdb->insert_id;
                    self::forget_booking($booking_id);

                    // Direct bookings are payable immediately; the window is
                    // measured from creation. Request bookings get theirs when
                    // the agency accepts (update_status()).
                    if ($booking_id && !$is_request_mode) {
                        self::start_payment_window($booking_id);
                    }

                    // Reserve the departure seat for instant bookings. Request
                    // bookings keep the slot id but consume no seat until the
                    // agency accepts them (update_status() books it then).
                    if ($booking_id && !empty($tour_slot_id) && class_exists('TAP_Tour_Availability')) {
                        if ($is_request_mode) {
                            TAP_Booking_Meta::update($booking_id, '_tap_slot_booked', '0');
                        } else {
                            $slot_booked = TAP_Tour_Availability::book_slot($tour_slot_id, $adults + $children);
                            if (!$slot_booked) {
                                // Slot filled between selection and booking — cancel the booking.
                                $wpdb->update($wpdb->prefix . 'tap_bookings', ['status' => 'cancelled', 'cancel_reason' => __('El horario seleccionado se llenó. Por favor selecciona otro horario.', 'travel-agency-platform')], ['id' => $booking_id], ['%s', '%s'], ['%d']);
                                self::forget_booking($booking_id);
                                $create_error = new WP_Error('slot_full', __('El horario seleccionado ya no tiene cupos disponibles. Por favor selecciona otro horario.', 'travel-agency-platform'));
                            } else {
                                TAP_Booking_Meta::update($booking_id, '_tap_slot_booked', '1');
                            }
                        }
                    }

                    // Referral attribution (B2C growth loop).
                    if ($booking_id && class_exists('TAP_Customer_Referrals') && $referral_code && $referral_referrer) {
                        TAP_Customer_Referrals::on_booking_created($booking_id, $client_id_for_referral, $referral_code, $referral_referrer, $referral_discount);
                    }

                    // Persist selected extras (upsells) on the booking.
                    if ($booking_id && !empty($data['extras']) && is_array($data['extras'])) {
                        TAP_Booking_Meta::update($booking_id, '_tap_booking_extras', implode(',', array_map('intval', (array) $data['extras'])));
                    }

                    // Transport: auto-create trip and link to booking.
                    if ($booking_id && 'tap_transport' === sanitize_text_field($data['service_type']) && class_exists('TAP_Transport_Trips')) {
                        $vehicle_id = (int) get_post_meta((int) $data['service_id'], '_tap_trans_vehicle_id', true);
                        $route_id = (int) get_post_meta((int) $data['service_id'], '_tap_trans_route_id', true);
                        $driver_id = $vehicle_id ? (int) get_post_meta($vehicle_id, 'driver_id', true) : 0;
                        // If vehicle has driver assigned, use it.
                        if ($vehicle_id) {
                            $v = TAP_Transport_Vehicles::get($vehicle_id);
                            if ($v && $v->driver_id) $driver_id = (int) $v->driver_id;
                        }
                        $departure = !empty($data['check_in']) ? sanitize_text_field($data['check_in']) . ' ' . (get_post_meta((int) $data['service_id'], '_tap_trans_departure_time', true) ?: '08:00') : '';
                        if ($departure) {
                            $trip_id = TAP_Transport_Trips::create([
                                'service_id' => (int) $data['service_id'],
                                'vehicle_id' => $vehicle_id ?: null,
                                'driver_id' => $driver_id ?: null,
                                'route_id' => $route_id ?: null,
                                'departure_time' => $departure,
                                'status' => 'scheduled',
                            ]);
                            if ($trip_id) {
                                $wpdb->update($wpdb->prefix . 'tap_bookings', ['trip_id' => $trip_id], ['id' => $booking_id], ['%d'], ['%d']);
                                self::forget_booking($booking_id);
                                TAP_Transport_Trips::add_passenger($trip_id, $booking_id, !empty($data['guest_name']) ? sanitize_text_field($data['guest_name']) : 'Passenger');
                            }
                        }
                    }

                    // Affiliate attribution (external partners).
                    if ($booking_id && class_exists('TAP_Affiliates')) {
                        $aff_code = TAP_Affiliates::active_code();
                        if ($aff_code) {
                            TAP_Affiliates::on_booking_created($booking_id, $aff_code);
                            TAP_Booking_Meta::update($booking_id, '_tap_affiliate_code', $aff_code);
                        }
                    }

                    // Line items are NOT written from client input: a booking
                    // covers a single service whose authoritative amount is the
                    // server-computed total_amount/subtotal above, and there is
                    // no server-side cart to validate per-item prices. Trusting
                    // caller-supplied unit_price/subtotal would let a client
                    // forge the voucher breakdown. Internal callers that need
                    // line items must write them from server-derived prices.
                }
            }
        } finally {
            foreach (array_reverse($locks) as $lock_key) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_key));
            }
        }

        if (!$create_error && $total <= 0) {
            // Checked after availability/date gates so an unavailable date
            // still reports the specific reason (dates_blocked, tour_full…)
            // instead of hiding it behind the generic "no price" message.
            $create_error = new WP_Error('no_price', __('Este servicio no tiene precio publicado. Consulta con la agencia antes de reservar.', 'travel-agency-platform'));
        }
        if ($create_error && $slot_booked && class_exists('TAP_Tour_Availability')) {
            // Only undo a slot we actually incremented. Releasing after a
            // failed book_slot() stole capacity from another reservation.
            TAP_Tour_Availability::release_slot($tour_slot_id, $adults + $children);
        }
        if ($create_error) {
            if ($coupon_consumed) {
                // The booking was not created (or was immediately cancelled by
                // a slot/price failure): give the coupon use back.
                TAP_Coupons::release_used($coupon_code);
            }
            return $create_error;
        }

        do_action('tap_booking_created', $booking_id, $data);

        if ($idem_transient !== '') {
            set_transient($idem_transient, (int) $booking_id, 10 * MINUTE_IN_SECONDS);
        }

        // Only auto-confirm when the listing accepts direct bookings. A
        // request-to-book listing must await the agency's approval; skipping
        // this would bypass the request workflow entirely.
        if (get_option('tap_booking_auto_confirm', '0') === '1'
            && self::booking_mode($data['service_type'], $data['service_id']) !== 'request') {
            self::update_status($booking_id, 'confirmed');
        }

        return [
            'booking_id'   => $booking_id,
            'booking_code' => $booking_code,
            'status'       => $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}tap_bookings WHERE id = %d", $booking_id)) ?: 'pending',
            'message'      => __('Booking created successfully', 'travel-agency-platform'),
        ];
    }

    public static function cancel_stale_bookings() {
        global $wpdb;
        $table  = $wpdb->prefix . 'tap_bookings';

        // 1. Release payment holds: unpaid pending bookings whose own payment
        //    window has elapsed are cancelled and their slots freed.
        //    Requests accepted hours later have a fresh, longer window, so the
        //    SQL cutoff uses the shortest configured window as a superset and
        //    the per-booking deadline (is_payable) makes the final call.
        $windows = array_filter(
            [self::payment_hold_minutes(), self::request_payment_hold_minutes()],
            static function ($minutes) { return $minutes > 0; }
        );
        if ($windows) {
            $shortest = min($windows);
            $hold_cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp') - $shortest * MINUTE_IN_SECONDS);
            $hold_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM $table
                  WHERE status IN ('pending','confirmed')
                    AND payment_status NOT IN ('paid','refunded')
                    AND created_at < %s",
                $hold_cutoff
            ));
            foreach ($hold_ids as $id) {
                $booking = self::get_booking((int) $id);
                if (!$booking) continue;
                // Still inside this booking's own payment window (for example
                // a request accepted a few minutes ago): keep it alive.
                if (self::is_payable($booking)) continue;
                self::expire_if_unpaid($booking);
            }
        }

        // 2. Cancel stale bookings (request/pending) older than the configured
        //    hours (default 24h).
        $hours  = (int) apply_filters('tap_stale_booking_hours', get_option('tap_stale_booking_hours', 24));
        if ($hours < 1) return;

        $cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp') - $hours * HOUR_IN_SECONDS);

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM $table WHERE status IN ('pending', 'request') AND created_at < %s",
            $cutoff
        ));

        foreach ($ids as $id) {
            $booking = self::get_booking((int) $id);
            if (!$booking) {
                continue;
            }
            // A request accepted hours after creation carries a fresh payment
            // window; the hold step above owns its expiry. Without this guard
            // the 24h stale rule cancelled it immediately after acceptance.
            if ('pending' === $booking->status && 'paid' !== $booking->payment_status
                && '' !== (string) TAP_Booking_Meta::get((int) $id, '_tap_payment_due_at', true)) {
                continue;
            }
            $reason = ('request' === $booking->status)
                ? __('La agencia no respondió a tu solicitud dentro del plazo y se canceló automáticamente.', 'travel-agency-platform')
                : __('La reserva se canceló automáticamente por no confirmarse dentro del plazo.', 'travel-agency-platform');
            if ('paid' === $booking->payment_status) {
                self::update_status((int) $id, 'cancelled', $reason);
            } else {
                self::apply_cancellation((int) $id, $booking, 'system', 'cancelled', $reason);
            }
        }
    }

    public static function tour_slots($service_id, $date = '', $service_type = 'tap_tour') {
        global $wpdb;
        $service_type = sanitize_text_field($service_type ?: 'tap_tour');
        // Use the same capacity fallback as the slot ledger. Legacy tours with
        // no `_tap_tour_capacity` used to collapse to one seat, so almost every
        // booking failed with "quedan 1 cupos".
        $cap = class_exists('TAP_Tour_Availability')
            ? TAP_Tour_Availability::service_capacity((int) $service_id, $service_type)
            : max(1, (int) get_post_meta($service_id, ('tap_experience' === $service_type ? '_tap_exp_' : '_tap_tour_') . 'capacity', true));
        $booked = 0;
        if ($date) {
            $booked = intval($wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(adults + children), 0) FROM {$wpdb->prefix}tap_bookings WHERE service_type = %s AND service_id = %d AND check_in = %s AND status NOT IN ('cancelled', 'refunded', 'request')",
                $service_type, $service_id, $date
            )));
        }
        return [
            'capacity'  => $cap,
            'booked'    => $booked,
            'remaining' => max(0, $cap - $booked),
        ];
    }

    public static function client_cancel_request($booking_id, $user_id = 0, $guest_email = '', $booking_code = '') {
        global $wpdb;
        $user_id = $user_id ?: get_current_user_id();

        $booking = null;
        if ($user_id) {
            // Logged-in: the numeric id is a fine handle for the owner.
            $booking = self::get_booking($booking_id);
            if (!$booking) {
                return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'));
            }
            if ((int) $booking->client_id !== (int) $user_id) {
                return new WP_Error('forbidden', __('No tienes permiso para cancelar esta reserva.', 'travel-agency-platform'));
            }
        } else {
            // Guest flow. The printed booking code is high entropy and
            // unguessable, so it is the preferred handle; a numeric id alone
            // (enumerable) is never enough on its own.
            $guest_email = sanitize_email($guest_email);
            $booking_code = sanitize_text_field((string) $booking_code);
            if ($booking_code) {
                $booking = self::get_booking_by_code($booking_code);
                if (!$booking) {
                    return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'));
                }
                $booking_id = (int) $booking->id;
            } else {
                $booking = self::get_booking($booking_id);
                if (!$booking) {
                    return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'));
                }
            }
            if ((int) $booking->client_id !== 0) {
                return new WP_Error('no_user', __('Debes iniciar sesión.', 'travel-agency-platform'));
            }
            if (!$guest_email || strcasecmp($guest_email, (string) $booking->guest_email) !== 0) {
                return new WP_Error('no_email', __('Debes verificar el correo de la reserva para cancelarla.', 'travel-agency-platform'));
            }
        }

        if (!in_array($booking->status, ['pending', 'confirmed', 'request'], true)) {
            return new WP_Error('bad_status', __('Esta reserva ya no puede cancelarse.', 'travel-agency-platform'));
        }
        if ($booking->check_in && $booking->check_in < current_time('Y-m-d')) {
            return new WP_Error('started', __('La reserva ya comenzó.', 'travel-agency-platform'));
        }

        return self::apply_cancellation($booking_id, $booking, 'client');
    }

    /**
     * Whether a booking actually consumed a seat in the slot ledger.
     *
     * Request-mode bookings store the chosen slot id but do not increment
     * `booked` until acceptance. New bookings carry `_tap_slot_booked` = 0/1;
     * legacy bookings without the flag are assumed to have consumed a seat so
     * cancellations keep freeing the capacity they took.
     */
    private static function slot_was_booked($booking_id) {
        $flag = TAP_Booking_Meta::get((int) $booking_id, '_tap_slot_booked', true);
        return '' === $flag || '1' === (string) $flag;
    }

    /** Release the seat once, only when this booking actually holds it. */
    private static function release_booking_slot($booking_id, $booking) {
        $slot_id = (int) ($booking->slot_id ?? 0);
        if (!$slot_id || !class_exists('TAP_Tour_Availability')) {
            return;
        }
        if (!self::slot_was_booked($booking_id)) {
            return;
        }
        $seats = max(1, (int) ($booking->adults ?? 1) + (int) ($booking->children ?? 0));
        TAP_Tour_Availability::release_slot($slot_id, $seats);
        TAP_Booking_Meta::update((int) $booking_id, '_tap_slot_booked', '0');
    }

    /**
     * Shared cancellation side-effects used by client and agency flows:
     * applies the policy penalty, flips payment_status to refunded when a
     * refund is actually due, voids any outstanding commission and fires the
     * lifecycle hook. Callers are responsible for ownership/business guards.
     *
     * @param string $target_status 'cancelled' (default) or 'refunded'. When
     *                              'refunded' is requested but no money was
     *                              actually returned, the booking falls back
     *                              to 'cancelled' to keep the ledger honest.
     */
    private static function apply_cancellation($booking_id, $booking, $cancelled_by, $target_status = 'cancelled', $reason = '') {
        global $wpdb;
        $prev_status = $booking->status;

        // CAS: atomically claim the cancellation so a concurrent client+agency
        // cancel (or a double click) can only ever execute the refund path once.
        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}tap_bookings SET status = 'cancelled', cancel_requested_at = %s, cancelled_by = %s WHERE id = %d AND status = %s",
            current_time('mysql'),
            $cancelled_by,
            (int) $booking_id,
            $prev_status
        ));
        if (!$claimed) {
            return new WP_Error('bad_status', __('Esta reserva ya no puede cancelarse.', 'travel-agency-platform'));
        }
        self::forget_booking((int) $booking_id);

        // Only the request that won the CAS may give the seat back. Releasing
        // before the claim let two concurrent cancellations return the same
        // slot twice and inflate available capacity. Request bookings that
        // never consumed a seat are skipped by release_booking_slot().
        self::release_booking_slot((int) $booking_id, $booking);

        $refund = TAP_Refunds::cancellation_refund($booking);

        // Money that actually reached us. Legacy/manual paid bookings may not
        // carry amount_paid, so fall back to the total. Anything else can only
        // be refunded up to what was really captured: a partial payment must
        // not promise the policy percentage of the full total (the gateway has
        // no such funds to reverse), and it used to skip the refund entirely.
        $paid_amount = (float) ($booking->amount_paid ?? 0);
        if ('paid' === $booking->payment_status && $paid_amount <= 0) {
            $paid_amount = (float) $booking->total_amount;
        }
        $refundable = in_array($booking->payment_status, ['paid', 'partial'], true)
            ? round(min((float) $refund['refund_amount'], $paid_amount), 2)
            : 0.0;

        // Refund the money for real before marking the ledger as refunded.
        // When the gateway refund fails the booking stays cancelled but the
        // payment_status remains 'paid' and _tap_refund_error/_tap_refund_pending
        // record why so the nightly cron can retry and reconcile. The pending
        // marker is written before the gateway call so a fatal mid-refund is
        // still reconcilable.
        $refund_success = true;
        if ($refundable > 0) {
            TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
            $refund_result = TAP_Refunds::execute_refund($booking_id, $booking, $refundable);
            if (is_wp_error($refund_result)) {
                $refund_success = false;
            } else {
                TAP_Booking_Meta::delete($booking_id, '_tap_refund_pending');
            }
        }

        $money_returned = $refundable > 0 && $refund_success;
        $final_status   = ('refunded' === $target_status)
            ? ($money_returned ? 'refunded' : 'cancelled')
            : 'cancelled';

        $new_amount_paid = $money_returned
            ? round(max(0.0, $paid_amount - $refundable), 2)
            : $paid_amount;

        $wpdb->update(
            $wpdb->prefix . 'tap_bookings',
            [
                'status'               => $final_status,
                'cancel_requested_at'  => current_time('mysql'),
                'cancelled_by'         => $cancelled_by,
                'cancel_reason'        => $reason !== '' ? $reason : null,
                'cancellation_policy'  => $refund['policy'],
                'refund_amount'        => $refundable,
                'refund_percent'       => $refund['refund_percent'],
                'refunded_at'          => $money_returned ? current_time('mysql') : null,
                'amount_paid'          => $new_amount_paid,
            ],
            ['id' => $booking_id]
        );
        self::forget_booking((int) $booking_id);

        if ($money_returned) {
            self::update_payment_status($booking_id, 'refunded');
            // The gateway is recorded at capture time: never assume PayPal
            // (Onvo has its own refund id and webhook evidence).
            $gateway = (string) TAP_Booking_Meta::get($booking_id, '_tap_payment_gateway', true);
            $gateway = in_array($gateway, ['paypal', 'onvo'], true) ? $gateway : 'paypal';
            do_action('tap_payment_refunded', $booking_id, $gateway, TAP_Booking_Meta::get($booking_id, '_tap_' . $gateway . '_refund_id', true));
        }

        // A cancelled booking must never keep earning commission; force so even
        // already-paid commissions stop accruing value for this booking.
        self::void_commission($booking_id, true);

        do_action('tap_booking_status_updated', $booking_id, $final_status, $prev_status);
        do_action('tap_booking_cancelled', $booking_id, $booking);
        return true;
    }

    /**
     * Agency back-office booking operations (Fase 16 / T9).
     * Acts on a booking owned by the caller's agency. Supported ops:
     *   confirm   request|pending -> confirmed
     *   complete  confirmed        -> completed
     *   mark_paid pending          -> paid  (triggers commission earning)
     *   cancel    request|pending|confirmed -> cancelled with policy penalty
     */
    public static function agency_booking_action($booking_id, $action, $user_id = 0, $reason = '') {
        global $wpdb;
        $user_id = $user_id ?: get_current_user_id();
        $user    = get_userdata($user_id);
        if (!$user) {
            return new WP_Error('no_user', __('Debes iniciar sesión.', 'travel-agency-platform'));
        }

        $booking = self::get_booking(intval($booking_id));
        if (!$booking) {
            return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'));
        }

        $is_admin = user_can($user, 'manage_options');
        // Employees act with the same booking operations as the agency admin
        // (confirm/complete/cancel) once they are mapped to the booking's
        // agency; mark_paid below stays platform-admin only.
        $user_agency = (int) self::get_agency_for_user($user_id);
        if (!$is_admin && !$user_agency) {
            return new WP_Error('no_agency', __('Solo cuentas de agencia pueden operar reservas.', 'travel-agency-platform'));
        }
        if (!$is_admin && (int) $booking->agency_id !== $user_agency) {
            return new WP_Error('forbidden', __('No tienes permiso sobre esta reserva.', 'travel-agency-platform'));
        }

        switch ($action) {
            case 'confirm':
                $r = self::update_status($booking->id, 'confirmed');
                if (!is_wp_error($r) && class_exists('TAP_Audit_Log')) {
                    TAP_Audit_Log::log('booking_confirmed', 'booking', $booking->id, null, (int) $booking->agency_id, $user_id);
                }
                return $r;
            case 'complete':
                $r = self::update_status($booking->id, 'completed');
                if (!is_wp_error($r) && class_exists('TAP_Audit_Log')) {
                    TAP_Audit_Log::log('booking_completed', 'booking', $booking->id, null, (int) $booking->agency_id, $user_id);
                }
                return $r;
            case 'mark_paid':
                if (!$is_admin) {
                    return new WP_Error('forbidden', __('No tienes permiso sobre esta reserva.', 'travel-agency-platform'));
                }
                if (!in_array($booking->status, ['confirmed', 'completed'], true)) {
                    return new WP_Error('bad_status', __('Invalid status', 'travel-agency-platform'));
                }
                if (!in_array($booking->payment_status, ['pending', 'partial', 'failed', 'paid'], true)) {
                    return new WP_Error('invalid_status', __('Invalid payment status', 'travel-agency-platform'));
                }
                if ('paid' === $booking->payment_status) {
                    return true;
                }
                // A real gateway capture for less than the total cannot be
                // turned into "fully paid" by clicking a button: that would
                // earn agency commission on money the platform never received.
                $online_capture = (string) TAP_Booking_Meta::get($booking->id, '_tap_paypal_capture_id', true)
                    || (string) TAP_Booking_Meta::get($booking->id, '_tap_onvo_payment_intent_id', true);
                if ($online_capture && (float) ($booking->amount_paid ?? 0) < (float) $booking->total_amount - 0.005) {
                    return new WP_Error(
                        'partial_online_payment',
                        __('Esta reserva tiene un cobro online parcial; usa «Liquidar resto offline» con el comprobante.', 'travel-agency-platform')
                    );
                }
                global $wpdb;
                $updated = $wpdb->update(
                    $wpdb->prefix . 'tap_bookings',
                    ['payment_status' => 'paid', 'amount_paid' => round((float) $booking->total_amount, 2)],
                    ['id' => $booking->id, 'status' => $booking->status, 'payment_status' => $booking->payment_status]
                );
                if (1 !== $updated) {
                    return new WP_Error('payment_update_failed', __('Invalid payment status', 'travel-agency-platform'));
                }
                self::forget_booking((int) $booking->id);
                do_action('tap_payment_completed', $booking->id, 'office', '');
                if (class_exists('TAP_Audit_Log')) {
                    TAP_Audit_Log::log('booking_marked_paid', 'booking', $booking->id, null, (int) $booking->agency_id, $user_id);
                }
                return true;
            case 'settle_offline':
                // Explicit evidence-backed settlement of an outstanding balance
                // (cash / bank transfer). Only platform admins may certify that
                // the remaining money actually reached the platform.
                if (!$is_admin) {
                    return new WP_Error('forbidden', __('No tienes permiso sobre esta reserva.', 'travel-agency-platform'));
                }
                if (!in_array($booking->status, ['confirmed', 'completed'], true)) {
                    return new WP_Error('bad_status', __('Invalid status', 'travel-agency-platform'));
                }
                if (!in_array($booking->payment_status, ['pending', 'partial', 'failed'], true)) {
                    return new WP_Error('invalid_status', __('Invalid payment status', 'travel-agency-platform'));
                }
                if ('' === trim((string) $reason)) {
                    return new WP_Error('reason_required', __('Indica el comprobante de la liquidación offline.', 'travel-agency-platform'));
                }
                $paid_before = round((float) ($booking->amount_paid ?? 0), 2);
                $total       = round((float) $booking->total_amount, 2);
                if ($paid_before >= $total - 0.005) {
                    return new WP_Error('nothing_to_settle', __('La reserva ya está pagada por completo.', 'travel-agency-platform'));
                }
                global $wpdb;
                $updated = $wpdb->update(
                    $wpdb->prefix . 'tap_bookings',
                    ['payment_status' => 'paid', 'amount_paid' => $total],
                    ['id' => $booking->id, 'status' => $booking->status, 'payment_status' => $booking->payment_status]
                );
                if (1 !== $updated) {
                    return new WP_Error('payment_update_failed', __('Invalid payment status', 'travel-agency-platform'));
                }
                self::forget_booking((int) $booking->id);
                TAP_Booking_Meta::update($booking->id, '_tap_offline_settlement', wp_json_encode([
                    'paid_before' => $paid_before,
                    'added'       => round($total - $paid_before, 2),
                    'total'       => $total,
                    'currency'    => (string) ($booking->currency ?? 'USD'),
                    'actor'       => (int) $user_id,
                    'reason'      => sanitize_text_field($reason),
                    'recorded_at' => current_time('mysql'),
                ], JSON_UNESCAPED_UNICODE));
                do_action('tap_payment_completed', $booking->id, 'offline', '');
                if (class_exists('TAP_Audit_Log')) {
                    TAP_Audit_Log::log('booking_offline_settlement', 'booking', $booking->id, $reason, (int) $booking->agency_id, $user_id);
                }
                return true;

            case 'no_show':
                // The traveler did not arrive. No gateway refund is involved:
                // the agency records it for its own operations and reporting.
                if (!in_array($booking->status, ['confirmed', 'completed'], true)) {
                    return new WP_Error('bad_status', __('Solo se pueden marcar como no show reservas confirmadas.', 'travel-agency-platform'));
                }
                if (!$booking->check_in || $booking->check_in > current_time('Y-m-d')) {
                    return new WP_Error('not_due', __('La reserva aún no ha llegado a la fecha de check-in.', 'travel-agency-platform'));
                }
                $wpdb->update(
                    $wpdb->prefix . 'tap_bookings',
                    ['status' => 'no_show'],
                    ['id' => $booking->id, 'status' => $booking->status]
                );
                self::forget_booking((int) $booking->id);
                do_action('tap_booking_status_updated', $booking->id, 'no_show', $booking->status);
                if (class_exists('TAP_Audit_Log')) {
                    TAP_Audit_Log::log('booking_no_show', 'booking', $booking->id, $reason, (int) $booking->agency_id, $user_id);
                }
                return true;
            case 'reject':
                // Rejecting a request-to-book is not a cancellation of a paid
                // service: no gateway refund is involved, so agency staff may
                // do it and the reason is recorded for the traveler.
                if ('request' !== $booking->status) {
                    return new WP_Error('bad_status', __('Solo se pueden rechazar solicitudes pendientes.', 'travel-agency-platform'));
                }
                global $wpdb;
                $wpdb->update(
                    $wpdb->prefix . 'tap_bookings',
                    [
                        'status' => 'cancelled',
                        'cancel_reason' => $reason !== '' ? $reason : __('Solicitud rechazada por la agencia.', 'travel-agency-platform'),
                    ],
                    ['id' => $booking->id, 'status' => 'request']
                );
                self::forget_booking((int) $booking->id);
                do_action('tap_booking_status_updated', $booking->id, 'cancelled', 'request');
                if (class_exists('TAP_Emails_Send')) {
                    TAP_Emails_Send::send_user_status_update($booking->id, 'cancelled', 'request');
                }
                if (class_exists('TAP_Audit_Log')) {
                    TAP_Audit_Log::log('booking_request_rejected', 'booking', $booking->id, $reason, (int) $booking->agency_id, $user_id);
                }
                return true;
            case 'cancel':
                if (!in_array($booking->status, ['pending', 'confirmed', 'request'], true)) {
                    return new WP_Error('bad_status', __('Esta reserva ya no puede cancelarse.', 'travel-agency-platform'));
                }
                // A booking with captured money (full or partial) cannot be
                // cancelled by agency staff: cancelling it triggers a real
                // gateway refund, which only platform managers may authorise
                // (same rule as the legacy endpoint in TAP_Ajax::update_booking_status).
                if (self::payment_has_captured_money($booking->payment_status) && !$is_admin) {
                    return new WP_Error('paid_cancel', __('Solo los administradores pueden cancelar reservas con pagos recibidos.', 'travel-agency-platform'));
                }
                if ($booking->check_in && $booking->check_in < current_time('Y-m-d')) {
                    return new WP_Error('started', __('La reserva ya comenzó.', 'travel-agency-platform'));
                }
                $r = self::apply_cancellation($booking->id, $booking, $is_admin ? 'admin' : 'agency', 'cancelled', $reason);
                if (!is_wp_error($r) && class_exists('TAP_Audit_Log')) {
                    TAP_Audit_Log::log('booking_cancelled', 'booking', $booking->id, $reason, (int) $booking->agency_id, $user_id);
                }
                return $r;
            default:
                return new WP_Error('invalid_action', __('Operación inválida.', 'travel-agency-platform'));
        }
    }

    /** True when real money was captured for this payment status. */
    public static function payment_has_captured_money($payment_status) {
        return in_array((string) $payment_status, ['paid', 'partial'], true);
    }

    /** Gateway recorded at capture time for a booking ('paypal' fallback). */
    public static function booking_gateway($booking_id) {
        $gateway = (string) TAP_Booking_Meta::get((int) $booking_id, '_tap_payment_gateway', true);
        if (in_array($gateway, ['paypal', 'onvo'], true)) {
            return $gateway;
        }
        if ((string) TAP_Booking_Meta::get((int) $booking_id, '_tap_onvo_payment_intent_id', true)) {
            return 'onvo';
        }
        return 'paypal';
    }

    public static function update_status($booking_id, $status, $reason = '') {
        global $wpdb;

        $valid_statuses = ['pending', 'request', 'confirmed', 'cancelled', 'completed', 'refunded'];
        if (!in_array($status, $valid_statuses, true)) {
            return new WP_Error('invalid_status', __('Invalid status', 'travel-agency-platform'));
        }

        $prev = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}tap_bookings WHERE id = %d", $booking_id));
        $booking = $prev ? self::get_booking($booking_id) : null;
        if (!$booking) {
            return new WP_Error('not_found', __('Booking not found', 'travel-agency-platform'));
        }

        if ($status === $prev) {
            return true;
        }

        $transitions = apply_filters('tap_booking_status_transitions', self::$transitions);
        $allowed = $transitions[$prev] ?? [];
        if (!in_array($status, $allowed, true)) {
            return new WP_Error(
                'invalid_transition',
                sprintf(
                    /* translators: 1: estado actual de la reserva, 2: estado solicitado */
                    __('No se puede pasar el estado de "%1$s" a "%2$s".', 'travel-agency-platform'),
                    $prev,
                    $status
                )
            );
        }

        // A funded, completed booking must never be side-stepped to 'cancelled':
        // the only valid destination is 'refunded' so the money goes back
        // through the gateway. Unfunded completed bookings may still cancel.
        if ('completed' === $prev && 'cancelled' === $status && self::payment_has_captured_money($booking->payment_status)) {
            return new WP_Error('paid_completed', __('Una reserva pagada y completada no puede cancelarse: debe reembolsarse (estado "refunded").', 'travel-agency-platform'));
        }

        // Money-aware cancellation: a booking that captured money (a full or a
        // partial payment) must never be cancelled on paper without returning
        // the client's money first. This routes the whole cancellation (policy
        // refund + ledger + commission voiding) through apply_cancellation()
        // so no caller can skip the refund. Only platform operators may do it.
        if (in_array($status, ['cancelled', 'refunded'], true) && self::payment_has_captured_money($booking->payment_status)) {
            if (is_user_logged_in()) {
                $actor_uid = get_current_user_id();
                if (!user_can($actor_uid, 'manage_options') && !user_can($actor_uid, 'tap_manage_bookings')) {
                    return new WP_Error('paid_cancel', __('Solo los administradores pueden cancelar reservas con pagos recibidos.', 'travel-agency-platform'));
                }
            }
            // Record who actually triggered it: the legacy AJAX endpoint routes
            // here too, and a cron (no current user) stays 'system'.
            $actor = 'system';
            if (is_user_logged_in()) {
                $actor = (user_can(get_current_user_id(), 'manage_options') || user_can(get_current_user_id(), 'tap_manage_bookings')) ? 'admin' : 'agency';
            }
            return self::apply_cancellation($booking_id, $booking, $actor, $status, $reason);
        }

        // A request-mode tour consumes no seats until the agency accepts it
        // (tour_slots() excludes 'request'), so the capacity must be
        // re-counted at the moment it becomes a counted booking — otherwise
        // three accepted requests oversell a four-seat tour. The same
        // per-tour lock as create() serialises concurrent accepts.
        $tour_lock = null;
        if ('request' === $prev && in_array($status, ['pending', 'confirmed'], true)
            && 'tap_accommodation' === $booking->service_type && (int) ($booking->room_id ?? 0)
            && $booking->check_in && $booking->check_out) {
            // Requests do not hold rooms either. Recount under the same room
            // lock used at creation before this request becomes a real booking.
            $lock = 'tap_room_' . (int) $booking->room_id;
            if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock))) {
                return new WP_Error('booking_busy', __('No pudimos procesar la reserva en este momento. Intenta nuevamente en unos segundos.', 'travel-agency-platform'));
            }
            $tour_lock = $lock;
            $overlap = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}tap_bookings
                  WHERE room_id = %d
                    AND status NOT IN ('cancelled', 'refunded', 'request')
                    AND check_in < %s AND check_out > %s",
                (int) $booking->room_id,
                (string) $booking->check_out,
                (string) $booking->check_in
            ));
            $inventory = intval(get_post_meta((int) $booking->room_id, '_tap_room_inventory', true)) ?: 1;
            if ($overlap >= $inventory) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $tour_lock));
                $tour_lock = null;
                return new WP_Error('room_unavailable', __('The room is not available for the selected dates.', 'travel-agency-platform'));
            }
        }
        $accepted_slot_id = 0;
        $accepted_seats   = 0;
        if ('request' === $prev && in_array($status, ['pending', 'confirmed'], true)
            && in_array($booking->service_type, ['tap_tour', 'tap_experience'], true) && $booking->check_in) {
            $guests  = max(1, (int) $booking->adults + (int) $booking->children);
            $lock    = 'tap_tour_' . (int) $booking->service_id . '_' . $booking->check_in;
            if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock))) {
                return new WP_Error('booking_busy', __('No pudimos procesar la reserva en este momento. Intenta nuevamente en unos segundos.', 'travel-agency-platform'));
            }
            $tour_lock = $lock;
            $slot_id = (int) ($booking->slot_id ?? 0);
            if ($slot_id && class_exists('TAP_Tour_Availability')) {
                // The request stored the exact departure: reserve that seat
                // atomically instead of trusting a date-wide aggregate.
                $slot = TAP_Tour_Availability::get_valid_slot_for_service((string) $booking->service_type, (int) $booking->service_id, (string) $booking->check_in, $slot_id, false);
                if (!$slot) {
                    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $tour_lock));
                    return new WP_Error('slot_invalid', __('El horario solicitado ya no está disponible para este tour o fecha.', 'travel-agency-platform'));
                }
                if (!TAP_Tour_Availability::is_available($slot_id, $guests)) {
                    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $tour_lock));
                    $slot_row = TAP_Tour_Availability::get_slot($slot_id);
                    if ($slot_row && (int) $slot_row->is_blocked) {
                        return new WP_Error('slot_blocked', __('Esta fecha está bloqueada.', 'travel-agency-platform'));
                    }
                    return new WP_Error('tour_full', __('El horario solicitado ya no tiene cupos disponibles. Contacta al cliente para ofrecer otra fecha u horario.', 'travel-agency-platform'));
                }
                if (!TAP_Tour_Availability::book_slot($slot_id, $guests)) {
                    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $tour_lock));
                    return new WP_Error('tour_full', __('El horario solicitado ya no tiene cupos disponibles. Contacta al cliente para ofrecer otra fecha u horario.', 'travel-agency-platform'));
                }
                $accepted_slot_id = $slot_id;
                $accepted_seats   = $guests;
            } else {
                // Legacy request without a slot id: validate the date pool.
                if ('tap_tour' === $booking->service_type) {
                    $slots = self::tour_slots((int) $booking->service_id, (string) $booking->check_in, (string) $booking->service_type);
                    if ($slots['booked'] + $guests > $slots['capacity']) {
                        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $tour_lock));
                        return new WP_Error(
                            'tour_full',
                            /* translators: 1: cupos ocupados, 2: capacidad del tour */
                            sprintf(__('El tour ya no tiene cupos disponibles para la fecha seleccionada (%1$d de %2$d ocupados).', 'travel-agency-platform'), $slots['booked'] + $guests, $slots['capacity'])
                        );
                    }
                }
            }
        }

        $data = ['status' => $status];
        if (in_array($status, ['cancelled', 'refunded'], true) && $reason !== '') {
            $data['cancel_reason'] = $reason;
        }
        // CAS: only the writer that still sees the state we validated may
        // change it. Releasing a slot before this UPDATE let concurrent
        // cancellations return the same seat more than once.
        $changed = $wpdb->update(
            $wpdb->prefix . 'tap_bookings',
            $data,
            ['id' => $booking_id, 'status' => $prev]
        );
        if (1 !== $changed) {
            if ($accepted_slot_id && class_exists('TAP_Tour_Availability')) {
                TAP_Tour_Availability::release_slot($accepted_slot_id, $accepted_seats);
            }
            if (null !== $tour_lock) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $tour_lock));
            }
            return new WP_Error('lost_race', __('La reserva cambió en otra petición.', 'travel-agency-platform'));
        }
        // The CAS won: the request now owns the seat it just reserved.
        if ($accepted_slot_id) {
            TAP_Booking_Meta::update((int) $booking_id, '_tap_slot_booked', '1');
        }
        // An accepted request becomes payable now, not when it was created:
        // its payment window starts today and lasts the request hold window.
        if ('request' === $prev && in_array($status, ['pending', 'confirmed'], true)) {
            self::start_payment_window((int) $booking_id, self::request_payment_hold_minutes());
        }
        // Release tour slot on cancellation only after winning the CAS
        // (unpaid bookings; paid ones are released in apply_cancellation()).
        if (in_array($status, ['cancelled', 'refunded'], true) && 'paid' !== $booking->payment_status) {
            self::release_booking_slot((int) $booking_id, $booking);
        }
        if (null !== $tour_lock) {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $tour_lock));
        }

        // Cancelling / refunding a booking voids any still-owed commission.
        if (in_array($status, ['cancelled', 'refunded'], true)) {
            self::void_commission($booking_id, true);
        }

        // Transport: cancel trip if no remaining passengers.
        if (in_array($status, ['cancelled', 'refunded'], true) && class_exists('TAP_Transport_Trips')) {
            $trip_id = (int) ($booking->trip_id ?? 0);
            if ($trip_id) {
                $passengers = TAP_Transport_Trips::passengers($trip_id);
                $remaining = 0;
                foreach ($passengers as $ps) {
                    if ((int) $ps->booking_id !== $booking_id) $remaining++;
                }
                if ($remaining === 0) {
                    TAP_Transport_Trips::set_status($trip_id, 'cancelled');
                }
            }
        }

        self::forget_booking((int) $booking_id);
        do_action('tap_booking_status_updated', $booking_id, $status, $prev);

        return true;
    }

    /**
     * Nightly reconciliation for refunds that failed at the gateway. Finds
     * paid-but-cancelled bookings flagged with a refund error and retries the
     * gateway refund; on success the ledger marks the payment refunded.
     */
    public static function retry_pending_refunds() {
        global $wpdb;

        $rows = $wpdb->get_results(
            "SELECT id FROM {$wpdb->prefix}tap_bookings
             WHERE payment_status IN ('paid','partial') AND status IN ('cancelled', 'refunded')
             ORDER BY updated_at ASC LIMIT 50"
        );
        $ids = array_map('intval', wp_list_pluck((array) $rows, 'id'));

        // Auto-refunds (duplicate capture, capture for a cancelled booking,
        // currency mismatch) can be flagged on rows that were never marked
        // paid, so they need their own candidate query.
        $meta_table = $wpdb->prefix . 'tap_booking_meta';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $meta_table))) {
            $auto_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT booking_id FROM {$meta_table} WHERE meta_key = %s LIMIT 50",
                '_tap_auto_refund'
            ));
            $ids = array_merge($ids, array_map('intval', (array) $auto_ids));
        }
        $auto_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 50",
            '_tap_auto_refund'
        ));
        $ids = array_merge($ids, array_map('intval', (array) $auto_ids));
        $ids = array_slice(array_unique($ids), 0, 100);

        foreach ($ids as $booking_id) {
            $booking_id = (int) $booking_id;
            $booking    = self::get_booking($booking_id);
            if (!$booking) {
                continue;
            }

            // A pending automatic refund has its own reference and amount
            // (usually a full capture that never became a booking payment).
            $auto_raw = TAP_Booking_Meta::get($booking_id, '_tap_auto_refund', true);
            $auto     = is_array($auto_raw) ? $auto_raw : json_decode((string) $auto_raw, true);
            if (is_array($auto) && !empty($auto['reference'])) {
                if ('' === (string) TAP_Booking_Meta::get($booking_id, '_tap_refund_error', true)) {
                    TAP_Booking_Meta::delete($booking_id, '_tap_auto_refund');
                    continue;
                }
                $gateway  = strtolower((string) ($auto['gateway'] ?? 'paypal'));
                $currency = (string) ($auto['currency'] ?? ($booking->currency ?: 'USD'));
                if ('onvo' === $gateway) {
                    if (!class_exists('TAP_Onvo') || !TAP_Onvo::is_ready()) {
                        continue;
                    }
                    $auto_result = TAP_Onvo::refund($auto['reference'], null, $currency);
                } else {
                    if (!class_exists('TAP_PayPal') || !TAP_PayPal::is_ready()) {
                        continue;
                    }
                    $auto_result = TAP_PayPal::refund_capture($auto['reference'], null, $currency);
                }
                if (is_wp_error($auto_result)) {
                    continue;
                }
                $auto_status = is_array($auto_result) ? strtolower((string) ($auto_result['status'] ?? '')) : '';
                if (in_array($auto_status, ['failed', 'cancelled', 'canceled', 'denied'], true)) {
                    continue;
                }
                $auto_refund_id = is_array($auto_result) ? ($auto_result['refund_id'] ?? $auto_result['id'] ?? '') : '';
                if ('' !== (string) $auto_refund_id) {
                    TAP_Booking_Meta::update($booking_id, 'onvo' === $gateway ? '_tap_onvo_refund_id' : '_tap_paypal_refund_id', $auto_refund_id);
                }
                TAP_Booking_Meta::delete($booking_id, '_tap_auto_refund');
                TAP_Booking_Meta::delete($booking_id, '_tap_refund_pending');
                TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '');
                continue;
            }

            if (!$booking || !TAP_Booking_Meta::get($booking_id, '_tap_refund_error', true)) {
                continue;
            }

            $amount = (float) ($booking->refund_amount ?? 0);
            if ($amount <= 0) {
                $amount = TAP_Refunds::cancellation_refund($booking)['refund_amount'];
            }
            if ($amount <= 0) {
                continue;
            }

            $result = TAP_Refunds::execute_refund($booking_id, $booking, $amount);
            if (is_wp_error($result)) {
                continue;
            }

            TAP_Booking_Meta::delete($booking_id, '_tap_refund_pending');
            TAP_Booking_Meta::delete($booking_id, '_tap_refund_error');
            self::update_payment_status($booking_id, 'refunded');
            $wpdb->update(
                $wpdb->prefix . 'tap_bookings',
                ['refunded_at' => current_time('mysql')],
                ['id' => $booking_id]
            );
            self::forget_booking($booking_id);
            do_action('tap_payment_refunded', $booking_id, self::booking_gateway($booking_id), TAP_Booking_Meta::get($booking_id, '_tap_' . self::booking_gateway($booking_id) . '_refund_id', true));
            do_action('tap_booking_refund_retried', $booking_id);
        }
    }

    /**
     * Commission can only become payable once the client has actually paid.
     * Called on successful payment capture.
     */
    public static function mark_commission_owed($booking_id) {
        if (class_exists('TAP_Money_State')) {
            return TAP_Money_State::transition_commission($booking_id, 'owed', 'payment_completed');
        }
        global $wpdb;
        $booking_id = intval($booking_id);
        if (!$booking_id) { return false; }
        $current = $wpdb->get_var($wpdb->prepare(
            "SELECT commission_status FROM {$wpdb->prefix}tap_bookings WHERE id = %d", $booking_id
        ));
        if (in_array($current, ['owed', 'waiting'], true)) {
            $wpdb->update($wpdb->prefix . 'tap_bookings', ['commission_status' => 'owed'], ['id' => $booking_id]);
            self::forget_booking($booking_id);
        }
        return true;
    }

    /**
     * Revert a booking's commission to void when it can no longer be collected,
     * but never touch commissions already settled or frozen by a dispute.
     *
     * NOTE: commission_amount is intentionally left untouched so the voided
     * amount stays visible in the "cancelled commissions" audit views
     * (TAP_Dashboard_Money totals, agency panel). Consumers that report
     * commission MUST therefore filter on the status: reporting uses
     * `commission_status <> 'void'` over active bookings (TAP_Booking_Stats,
     * TAP_Dashboard_Content), while settlement uses the stricter
     * `commission_status = 'owed' AND payment_status = 'paid'` (TAP_Payouts).
     *
     * @param bool $force When true, also voids 'paid' commissions (used when a
     *                    paid booking is cancelled/refunded so the commission
     *                    stops accruing; a pending payout covering this booking
     *                    reconciles its amount against the still-eligible set
     *                    when TAP_Payouts::complete() runs).
     */
    public static function void_commission($booking_id, $force = false) {
        $booking_id = intval($booking_id);
        if (!$booking_id) { return false; }
        $booking = self::get_booking($booking_id);
        if (!$booking) { return false; }
        $current = (string) ($booking->commission_status ?? 'waiting');
        $targets = ['owed', 'waiting'];
        if ($force) { $targets[] = 'paid'; }
        if (!in_array($current, $targets, true)) { return false; }
        if (class_exists('TAP_Money_State')) {
            $res = TAP_Money_State::transition_commission($booking_id, 'void', $force ? 'forced' : 'cancelled');
            return !is_wp_error($res);
        }
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'tap_bookings', ['commission_status' => 'void'], ['id' => $booking_id]);
        self::forget_booking($booking_id);
        return true;
    }

    /**
     * Auto-complete bookings whose stay has already ended so the flow
     * (reviews, settlement) can move on without manual agency action.
     */
    public static function complete_past_bookings() {
        if (get_option('tap_booking_auto_complete', '1') !== '1') {
            return;
        }
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}tap_bookings
             WHERE status = 'confirmed' AND payment_status = 'paid'
               AND check_out IS NOT NULL AND check_out < %s",
            current_time('Y-m-d')
        ));

        foreach ($ids as $id) {
            self::update_status(intval($id), 'completed');
        }
    }

    /**
     * Whether a booking's commission is payable right now
     * (paid by the client and not cancelled/refunded).
     */
    public static function is_commission_payable($booking) {
        if (!$booking) return false;
        if ($booking->commission_status !== 'owed') return false;
        if ($booking->payment_status !== 'paid') return false;
        return !in_array($booking->status, ['cancelled', 'refunded'], true);
    }

    /**
     * Updates the payment status of a booking.
     *
     * @return true|WP_Error
     */
    public static function update_payment_status($booking_id, $payment_status) {
        $valid_statuses = ['pending', 'paid', 'partial', 'refunded', 'failed'];
        if (!in_array($payment_status, $valid_statuses, true)) {
            return new WP_Error('invalid_status', __('Invalid payment status', 'travel-agency-platform'));
        }
        if (class_exists('TAP_Money_State')) {
            return TAP_Money_State::transition_payment($booking_id, $payment_status, 'manual/agent');
        }
        if (!self::get_booking((int) $booking_id)) {
            return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'));
        }
        global $wpdb;
        $updated = $wpdb->update(
            $wpdb->prefix . 'tap_bookings',
            ['payment_status' => $payment_status],
            ['id' => $booking_id]
        );
        return false === $updated
            ? new WP_Error('db_error', __('No se pudo actualizar el estado del pago.', 'travel-agency-platform'))
            : true;
    }

    /** Captures recorded for a booking (gateway, reference, amount, refunded). */
    public static function payment_captures($booking_id) {
        $raw = TAP_Booking_Meta::get((int) $booking_id, '_tap_payment_captures', true);
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** Append or update one gateway capture in the booking's capture ledger. */
    private static function record_payment_capture($booking_id, $method, $reference, $amount, $currency) {
        $reference = trim((string) $reference);
        $amount    = round((float) $amount, 2);
        $method    = strtolower((string) $method);
        if ('' === $reference || $amount <= 0 || !in_array($method, ['paypal', 'onvo'], true)) {
            return;
        }
        $captures = self::payment_captures($booking_id);
        $found    = false;
        foreach ($captures as &$capture) {
            if (isset($capture['gateway'], $capture['reference'])
                && $capture['gateway'] === $method
                && (string) $capture['reference'] === $reference) {
                $capture['amount']   = $amount;
                $capture['currency'] = strtoupper((string) $currency);
                $found = true;
                break;
            }
        }
        unset($capture);
        if (!$found) {
            $captures[] = [
                'gateway'  => $method,
                'reference' => $reference,
                'amount'   => $amount,
                'currency' => strtoupper((string) $currency),
                'refunded' => 0.0,
            ];
        }
        TAP_Booking_Meta::update((int) $booking_id, '_tap_payment_captures', $captures);
    }

    /** Record that part (or all) of one stored capture was refunded. */
    public static function mark_payment_capture_refunded($booking_id, $reference, $amount) {
        $reference = trim((string) $reference);
        $amount    = round((float) $amount, 2);
        if ('' === $reference || $amount <= 0) {
            return;
        }
        $captures = self::payment_captures($booking_id);
        $changed  = false;
        foreach ($captures as &$capture) {
            if (isset($capture['reference']) && (string) $capture['reference'] === $reference) {
                $capture['refunded'] = round((float) ($capture['refunded'] ?? 0) + $amount, 2);
                $changed = true;
                break;
            }
        }
        unset($capture);
        if ($changed) {
            TAP_Booking_Meta::update((int) $booking_id, '_tap_payment_captures', $captures);
        }
    }

    /** Store the gateway reference a later refund needs (PayPal capture / Onvo intent). */
    private static function store_capture_reference($booking_id, $method, $reference) {
        $reference = trim((string) $reference);
        if ('' === $reference) {
            return;
        }
        if ('onvo' === strtolower((string) $method)) {
            TAP_Booking_Meta::update((int) $booking_id, '_tap_onvo_payment_intent_id', $reference);
            return;
        }
        TAP_Booking_Meta::update((int) $booking_id, '_tap_paypal_capture_id', $reference);
    }

    /** The reference already on file for a gateway (PayPal capture / Onvo intent). */
    private static function stored_gateway_reference($booking_id, $method) {
        if ('onvo' === strtolower((string) $method)) {
            return (string) TAP_Booking_Meta::get($booking_id, '_tap_onvo_payment_intent_id', true);
        }
        return (string) TAP_Booking_Meta::get($booking_id, '_tap_paypal_capture_id', true);
    }

    /**
     * Record a captured online payment (PayPal capture completed).
     *
     * Atomic + idempotent: the row update only succeeds when the booking is
     * still unpaid, so a replayed webhook, ajax retry or booker double click
     * can never mark an already paid booking as paid again or re-fire the
     * 'tap_payment_completed' event (which re-earns the agency commission).
     *
     * @return true|WP_Error true when the booking is now fully paid; WP_Error
     *                       with a machine-readable code (not_found,
     *                       auto_refunded, already_paid, currency_mismatch,
     *                       partial, lost_race) otherwise.
     */
    public static function record_paid_capture($booking_id, $method, $capture_id = '', $details = null) {
        global $wpdb;

        $booking = self::get_booking((int) $booking_id);
        if (!$booking) {
            return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'));
        }

        // A charge arriving for a booking that the system already cancelled
        // means real money hit PayPal for a dead reservation: give it back
        // immediately instead of swallowing the capture.
        if (in_array($booking->status, ['cancelled', 'refunded'], true)) {
            if ($capture_id) {
                self::auto_refund_capture(
                    (int) $booking_id,
                    $capture_id,
                    __('La reserva fue cancelada antes de procesar la captura; el pago fue reembolsado automáticamente.', 'travel-agency-platform'),
                    $method
                );
            }
            return new WP_Error('auto_refunded', __('La reserva ya no existe: el pago fue reembolsado automáticamente.', 'travel-agency-platform'));
        }

        if (in_array($booking->payment_status, ['paid', 'refunded'], true)) {
            // A different capture/intent for an already funded booking is
            // money the traveller is owed: return it instead of keeping it.
            // The same reference is a benign replay of the recorded payment.
            $reference = trim((string) $capture_id);
            if ('' !== $reference && in_array(strtolower((string) $method), ['paypal', 'onvo'], true)) {
                $stored = self::stored_gateway_reference($booking_id, $method);
                if ('' === $stored || $stored !== $reference) {
                    self::auto_refund_capture(
                        (int) $booking_id,
                        $reference,
                        __('Se recibió un pago adicional para una reserva ya pagada; el pago fue reembolsado automáticamente.', 'travel-agency-platform'),
                        $method,
                        false
                    );
                    return new WP_Error('auto_refunded', __('Esta reserva ya estaba pagada; el pago adicional fue reembolsado automáticamente.', 'travel-agency-platform'));
                }
            }
            return new WP_Error('already_paid', __('Esta reserva ya tiene un pago registrado.', 'travel-agency-platform'));
        }

        $table = $wpdb->prefix . 'tap_bookings';

        // Compare the new capture against the outstanding balance, not the
        // full total: a partial payment already on file reduces what this
        // capture must cover. The checkout itself charges remaining_amount().
        $already_paid = self::amount_already_paid($booking);
        $expected = round((float) $booking->total_amount - $already_paid, 2);
        if ($expected <= 0) { $expected = round((float) $booking->total_amount, 2); }
        $captured = self::capture_amount($details);
        if ($captured) {
            // Charges are created in the service/booking currency, which can
            // differ from the site's display currency. Comparing against the
            // display currency auto-refunded perfectly valid payments.
            $booking_currency = !empty($booking->currency) ? (string) $booking->currency : 'USD';
            $currency_ok = empty($captured['currency_code'])
                || strtoupper((string) $captured['currency_code']) === strtoupper($booking_currency);
            if (!$currency_ok) {
                self::auto_refund_capture(
                    (int) $booking_id,
                    $capture_id,
                    __('La moneda del pago capturado no coincide con la moneda configurada; el pago fue reembolsado automáticamente.', 'travel-agency-platform'),
                    $method
                );
                $wpdb->update($table, ['payment_status' => 'failed'], ['id' => (int) $booking_id, 'payment_status' => $booking->payment_status]);
                self::forget_booking((int) $booking_id);
                do_action('tap_payment_failed', (int) $booking_id, $method, $capture_id);
                return new WP_Error('currency_mismatch', __('La moneda del pago no coincide; el pago fue reembolsado automáticamente.', 'travel-agency-platform'));
            }

            if (null !== $captured['value'] && $captured['value'] < $expected - 0.005) {
                // Partial capture (funding shortfall / rounding): record the
                // details but keep the booking unpaid — no full commission —
                // unless the accumulated sum already covers the remainder.
                $paid_so_far = round((float) ($booking->amount_paid ?? 0) + $captured['value'], 2);
                if ($paid_so_far >= $expected - 0.005) {
                    // amount_paid is cumulative across partial captures: keep
                    // the previous payments plus this one, not just the balance.
                    $completed = $wpdb->update(
                        $table,
                        ['payment_status' => 'paid', 'amount_paid' => $paid_so_far],
                        ['id' => (int) $booking_id, 'payment_status' => $booking->payment_status]
                    );
                    if (1 !== $completed) {
                        return new WP_Error('lost_race', __('El pago se registró en otra petición.', 'travel-agency-platform'));
                    }
                    self::forget_booking((int) $booking_id);
                    if ($capture_id) {
                        self::store_capture_reference((int) $booking_id, $method, $capture_id);
                    }
                    if ($captured && null !== $captured['value']) {
                        self::record_payment_capture((int) $booking_id, $method, $capture_id, $captured['value'], $captured['currency_code'] ?? '');
                    }
                    if (null !== $details) {
                        $payload = is_string($details) ? $details : wp_json_encode($details, JSON_UNESCAPED_UNICODE);
                        TAP_Booking_Meta::update((int) $booking_id, '_tap_payment_details', $payload);
                        $breakdown = self::capture_breakdown($details);
                        if ($breakdown) {
                            if (null !== $breakdown['fee']) { TAP_Booking_Meta::update((int) $booking_id, '_tap_processor_fee', round($breakdown['fee'], 2)); }
                            if (null !== $breakdown['net']) { TAP_Booking_Meta::update((int) $booking_id, '_tap_net_received', round($breakdown['net'], 2)); }
                            TAP_Booking_Meta::update((int) $booking_id, '_tap_payment_gateway', (string) $method);
                        }
                    }
                    self::update_status((int) $booking_id, 'confirmed');
                    do_action('tap_payment_completed', (int) $booking_id, $method, $capture_id);
                    return true;
                }
                $wpdb->update(
                    $table,
                    ['payment_status' => 'partial', 'amount_paid' => $paid_so_far],
                    ['id' => (int) $booking_id, 'payment_status' => $booking->payment_status]
                );
                self::forget_booking((int) $booking_id);
                if ($capture_id) {
                    self::store_capture_reference((int) $booking_id, $method, $capture_id);
                }
                if ($captured && null !== $captured['value']) {
                    self::record_payment_capture((int) $booking_id, $method, $capture_id, $captured['value'], $captured['currency_code'] ?? '');
                }
                if (null !== $details) {
                    $payload = is_string($details) ? $details : wp_json_encode($details, JSON_UNESCAPED_UNICODE);
                    TAP_Booking_Meta::update((int) $booking_id, '_tap_payment_details', $payload);
                }
                return new WP_Error('partial', __('Pago parcial recibido; la reserva aún no está pagada por completo.', 'travel-agency-platform'));
            }
        }

        // A capture above the agreed amount is real money the traveler is owed.
        // Do not silently absorb the surplus into the booking ledger: record
        // it so an operator can return it.
        if ($captured && null !== $captured['value'] && $captured['value'] > $expected + 0.005) {
            $surplus = round($captured['value'] - $expected, 2);
            TAP_Booking_Meta::update((int) $booking_id, '_tap_overpayment', wp_json_encode([
                'captured'   => round($captured['value'], 2),
                'expected'   => $expected,
                'surplus'    => $surplus,
                'capture_id' => (string) $capture_id,
                'gateway'    => (string) $method,
                'recorded_at'=> current_time('mysql'),
            ], JSON_UNESCAPED_UNICODE));
            do_action('tap_payment_overpaid', (int) $booking_id, (string) $method, (string) $capture_id, $surplus);
        }

        // Never absorb a surplus into the ledger: the overpayment is recorded
        // separately for manual return, so amount_paid stays at the agreed
        // total. Otherwise keep the cumulative sum of all partial captures.
        $overpaid = $captured && null !== $captured['value']
            && (float) $captured['value'] > $expected + 0.005;
        $total_paid = $overpaid
            ? round((float) $booking->total_amount, 2)
            : ($captured && null !== $captured['value']
                ? round($already_paid + (float) $captured['value'], 2)
                : round((float) $booking->total_amount, 2));
        $updated = $wpdb->update(
            $table,
            ['payment_status' => 'paid', 'amount_paid' => $total_paid],
            ['id' => (int) $booking_id, 'payment_status' => $booking->payment_status]
        );
        if (1 !== $updated) {
            return new WP_Error('lost_race', __('El pago se registró en otra petición.', 'travel-agency-platform'));
        }
        self::forget_booking((int) $booking_id);

        self::update_status((int) $booking_id, 'confirmed');
        if ($capture_id) {
            self::store_capture_reference((int) $booking_id, $method, $capture_id);
        }
        if ($captured && null !== $captured['value']) {
            self::record_payment_capture((int) $booking_id, $method, $capture_id, $captured['value'], $captured['currency_code'] ?? '');
        }
        if (null !== $details) {
            $payload = is_string($details) ? $details : wp_json_encode($details, JSON_UNESCAPED_UNICODE);
            TAP_Booking_Meta::update((int) $booking_id, '_tap_payment_details', $payload);
            $breakdown = self::capture_breakdown($details);
            if ($breakdown) {
                if (null !== $breakdown['fee']) { TAP_Booking_Meta::update((int) $booking_id, '_tap_processor_fee', round($breakdown['fee'], 2)); }
                if (null !== $breakdown['net']) { TAP_Booking_Meta::update((int) $booking_id, '_tap_net_received', round($breakdown['net'], 2)); }
                TAP_Booking_Meta::update((int) $booking_id, '_tap_payment_gateway', (string) $method);
            }
        }
        do_action('tap_payment_completed', (int) $booking_id, $method, $capture_id);
        return true;
    }

    /** Extract PayPal's real fee/net from a capture breakdown, when present. */
    public static function capture_breakdown($details) {
        if (!is_string($details) && !is_object($details) && !is_array($details)) { return null; }
        // Normalize nested arrays and objects in one step.
        $details = json_decode(wp_json_encode($details));
        if (!is_object($details)) { return null; }
        $capture = $details;
        if (isset($details->purchase_units) && is_array($details->purchase_units) && isset($details->purchase_units[0]->payments->captures[0])) {
            $capture = $details->purchase_units[0]->payments->captures[0];
        }
        $b = $capture->seller_receivable_breakdown ?? null;
        if (!is_object($b) && !is_array($b)) { return null; }
        $b = (object) $b;
        $fee = isset($b->paypal_fee->value) ? (float) $b->paypal_fee->value : null;
        $net = isset($b->net_amount->value) ? (float) $b->net_amount->value : null;
        if (null === $fee && null === $net) { return null; }
        return ['fee' => $fee, 'net' => $net];
    }

    /**
     * Extract captured {value, currency_code} from either a full capture
     * response (AJAX) or a webhook capture resource.
     */
    public static function capture_amount($details) {
        if (is_string($details)) {
            $details = json_decode($details);
        }
        if (!is_object($details) && !is_array($details)) {
            return null;
        }
        // Normalize nested arrays (the Onvo webhook builds its amount this
        // way) so ->value reads work uniformly.
        $details = json_decode(wp_json_encode($details));
        if (!is_object($details)) {
            return null;
        }

        if (isset($details->amount) && isset($details->amount->value)) {
            return [
                'value'         => (float) $details->amount->value,
                'currency_code' => $details->amount->currency_code ?? '',
            ];
        }
        if (isset($details->purchase_units) && is_array($details->purchase_units) && isset($details->purchase_units[0])) {
            $capture = $details->purchase_units[0]->payments->captures[0] ?? null;
            if ($capture && isset($capture->amount) && isset($capture->amount->value)) {
                return [
                    'value'         => (float) $capture->amount->value,
                    'currency_code' => $capture->amount->currency_code ?? '',
                ];
            }
        }
        return null;
    }

    /**
     * Commission is earned on the service actually delivered. When part of the
     * charge is refunded, reduce it proportionally to the retained total.
     * The original figure is kept in postmeta (and in the frozen invoice) as
     * evidence, so repeated webhook deliveries cannot shrink it twice.
     */
    public static function prorate_commission_after_refund($booking_id, $refund_amount) {
        global $wpdb;
        $booking = self::get_booking((int) $booking_id);
        $refund_amount = round((float) $refund_amount, 2);
        if (!$booking || $refund_amount <= 0) { return false; }
        $total = (float) $booking->total_amount;
        if ($total <= 0) { return false; }

        $original = (float) TAP_Booking_Meta::get($booking->id, '_tap_commission_original', true);
        if ($original <= 0) {
            $original = round((float) ($booking->commission_amount ?? 0), 2);
            if ($original <= 0) { return false; }
            TAP_Booking_Meta::update($booking->id, '_tap_commission_original', $original);
        }

        $ratio = max(0.0, 1.0 - ($refund_amount / $total));
        $new   = round($original * $ratio, 2);
        $current = round((float) ($booking->commission_amount ?? 0), 2);
        if (abs($new - $current) < 0.005) { return false; }

        $wpdb->update($wpdb->prefix . 'tap_bookings', ['commission_amount' => $new], ['id' => (int) $booking->id]);
        self::forget_booking((int) $booking->id);
        TAP_Booking_Meta::update($booking->id, '_tap_commission_prorated', wp_json_encode([
            'original'     => $original,
            'refunded'     => $refund_amount,
            'new'          => $new,
            'recorded_at'  => current_time('mysql'),
        ], JSON_UNESCAPED_UNICODE));
        if (class_exists('TAP_Audit_Log')) {
            TAP_Audit_Log::log('commission_prorated', 'booking', (int) $booking->id, $new . '/' . $original, (int) ($booking->agency_id ?? 0), get_current_user_id());
        }
        do_action('tap_commission_prorated', (int) $booking->id, $original, $new, $refund_amount);
        return true;
    }

    /**
     * Immediately return a capture that should never have been charged. Keeps
     * a record and flags the booking for nightly reconciliation when the
     * gateway refund itself fails.
     */
    private static function auto_refund_capture($booking_id, $capture_id, $reason, $method = 'paypal', $store_reference = true) {
        $booking_id = (int) $booking_id;
        $capture_id = trim((string) $capture_id);
        $method     = strtolower((string) $method);
        $booking    = self::get_booking($booking_id);
        $currency   = $booking && !empty($booking->currency) ? (string) $booking->currency : 'USD';

        if ('' === $capture_id) {
            $msg = '[auto_refund] booking#' . $booking_id . ' missing capture_id: ' . (string) $reason;
            if (function_exists('error_log')) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('TAP ' . $msg);
            }
            TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '[' . (string) $reason . '] Missing capture_id; manual review required.');
            TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
            return;
        }

        // Persist the attempt before calling the gateway: a fatal or timeout
        // mid-refund must remain reconcilable by the nightly retry.
        TAP_Booking_Meta::update($booking_id, '_tap_auto_refund', wp_json_encode([
            'gateway'    => in_array($method, ['paypal', 'onvo'], true) ? $method : 'paypal',
            'reference'  => $capture_id,
            'currency'   => $currency,
            'reason'     => (string) $reason,
            'recorded_at'=> current_time('mysql'),
        ], JSON_UNESCAPED_UNICODE));

        if ('onvo' === $method) {
            if ($store_reference) {
                TAP_Booking_Meta::update($booking_id, '_tap_onvo_payment_intent_id', $capture_id);
            }
            if (!class_exists('TAP_Onvo') || !TAP_Onvo::is_ready()) {
                $msg = '[auto_refund] booking#' . $booking_id . ' Onvo not available for intent ' . $capture_id . ': ' . (string) $reason;
                if (function_exists('error_log')) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('TAP ' . $msg);
                }
                TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '[' . (string) $reason . '] Onvo not available; manual refund required for intent ' . $capture_id);
                TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
                return;
            }
            $result = TAP_Onvo::refund($capture_id, null, $currency);
        } else {
            if ($store_reference) {
                TAP_Booking_Meta::update($booking_id, '_tap_paypal_capture_id', $capture_id);
            }
            if (!class_exists('TAP_PayPal') || !TAP_PayPal::is_ready()) {
                $msg = '[auto_refund] booking#' . $booking_id . ' PayPal not available for capture ' . $capture_id . ': ' . (string) $reason;
                if (function_exists('error_log')) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('TAP ' . $msg);
                }
                TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '[' . (string) $reason . '] PayPal not available; manual refund required for capture ' . $capture_id);
                TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
                return;
            }
            $result = TAP_PayPal::refund_capture($capture_id, null, $currency);
        }

        if (is_wp_error($result)) {
            $msg = '[auto_refund] booking#' . $booking_id . ' refund failed for ' . $capture_id . ': ' . $result->get_error_message();
            if (function_exists('error_log')) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('TAP ' . $msg);
            }
            TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '[' . (string) $reason . '] ' . $result->get_error_message());
            TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
            return;
        }

        $status = is_array($result) ? strtolower((string) ($result['status'] ?? '')) : '';
        if (in_array($status, ['failed', 'cancelled', 'canceled', 'denied'], true)) {
            $msg = '[auto_refund] booking#' . $booking_id . ' refund status ' . $status . ' for ' . $capture_id;
            if (function_exists('error_log')) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('TAP ' . $msg);
            }
            TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '[' . (string) $reason . '] Refund status: ' . $status);
            TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
            return;
        }

        $refund_id = is_array($result) ? ($result['refund_id'] ?? $result['id'] ?? '') : '';
        if ('' !== (string) $refund_id) {
            TAP_Booking_Meta::update($booking_id, 'onvo' === $method ? '_tap_onvo_refund_id' : '_tap_paypal_refund_id', $refund_id);
        }
        TAP_Booking_Meta::delete($booking_id, '_tap_auto_refund');
        // Success must mirror TAP_Refunds::execute_refund(): clear the error so
        // the nightly retry cron (retry_pending_refunds) never refunds this
        // capture a second time.
        TAP_Booking_Meta::delete($booking_id, '_tap_refund_pending');
        TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '');
    }

    /**
     * Booking reads always hit the database. A per-request memo was tried
     * and reverted: writers outside this class (direct $wpdb updates in
     * other modules, themes or filters) cannot be enumerated reliably, and
     * serving a stale row to the money-state machine or the ledger is a
     * correctness bug worth far more than the 1–3 queries saved.
     * forget_booking() remains as a no-op-safe invalidation hook for any
     * future caller-managed caching.
     */
    private static $booking_memo = [];
    private static $booking_code_memo = [];

    /** Allow a fresh lazy sweep within the same request (e.g. meta changes). */
    public static function reset_hold_sweep_memo() {
        self::$hold_sweep_memo = [];
        self::$hold_swept_rooms = [];
    }

    /** Kept for call-site compatibility; reads are always fresh. */
    public static function forget_booking($booking_id = 0) {
        self::reset_hold_sweep_memo();
        if (!$booking_id) {
            self::$booking_memo = [];
            self::$booking_code_memo = [];
            return;
        }
        $booking_id = (int) $booking_id;
        unset(self::$booking_memo[$booking_id]);
        foreach (self::$booking_code_memo as $code => $memo_row) {
            if ($memo_row && (int) $memo_row->id === $booking_id) {
                unset(self::$booking_code_memo[$code]);
            }
        }
    }

    public static function get_booking($booking_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_bookings WHERE id = %d",
            $booking_id
        ));
    }

    public static function get_booking_by_code($code) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_bookings WHERE booking_code = %s",
            $code
        ));
    }

    public static function get_latest_bookings($limit = 8) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_bookings ORDER BY created_at DESC LIMIT %d",
            $limit
        ));
    }

    /** Service types that accept a verified review from a client. */
    public static function reviewable_types() {
        return ['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment'];
    }

    /**
     * "type:id" markers of services the given user already reviewed. Cached
     * per request so the bookings list does not re-query per row.
     *
     * @return string[]
     */
    public static function reviewed_markers($user_id) {
        static $cache = [];
        $user_id = (int) $user_id;
        if (isset($cache[$user_id])) {
            return $cache[$user_id];
        }
        global $wpdb;
        $cache[$user_id] = $wpdb->get_col($wpdb->prepare(
            "SELECT CONCAT(service_type, ':', service_id) FROM {$wpdb->prefix}tap_reviews WHERE user_id = %d",
            $user_id
        ));
        return $cache[$user_id];
    }

    /** True when the client can still post a verified review for this booking. */
    public static function can_review_booking($booking, $markers = null) {
        $markers = (null === $markers) ? self::reviewed_markers(get_current_user_id()) : $markers;
        return 'completed' === $booking->status
            && in_array($booking->service_type, self::reviewable_types(), true)
            && get_post($booking->service_id)
            && !in_array($booking->service_type . ':' . $booking->service_id, $markers, true);
    }

    /** True when the client is allowed to cancel this booking. */
    public static function can_cancel_booking($booking) {
        return in_array($booking->status, ['pending', 'confirmed', 'request'], true)
            && (!$booking->check_in || $booking->check_in >= current_time('Y-m-d'));
    }

    /** True when the given user owns or manages the booking (client, admin or its agency). */
    public static function user_can_manage_booking($user_id, $booking) {
        $booking = (object) $booking;
        $user_id = (int) $user_id;
        $can = (int) $booking->client_id === $user_id || user_can($user_id, 'manage_options');
        if (!$can && !empty($booking->agency_id)) {
            $agency = self::get_agency_for_user($user_id);
            $can = $agency && (int) $agency === (int) $booking->agency_id;
        }
        return $can;
    }

    /** Strict date parser: malformed client input must never throw a fatal. */
    public static function parse_date($value) {
        $value = trim((string) $value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) { return null; }
        $date = DateTime::createFromFormat('Y-m-d', $value);
        $errors = DateTime::getLastErrors();
        if (!$date || ($errors && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }
        return $date;
    }

    /** Amount already paid toward this booking (partial captures included). */
    public static function amount_already_paid($booking) {
        $paid = (float) ($booking->amount_paid ?? 0);
        if ($paid <= 0 && 'paid' === (string) ($booking->payment_status ?? '')) {
            // Legacy rows were paid before amount_paid was persisted.
            return round((float) ($booking->total_amount ?? 0), 2);
        }
        return round($paid, 2);
    }

    /** Outstanding balance the client still owes for this booking. */
    public static function remaining_amount($booking) {
        return round(max(0.0, (float) $booking->total_amount - self::amount_already_paid($booking)), 2);
    }

    public static function get_client_bookings($user_id, $limit = 20, $offset = 0) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_bookings WHERE client_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $user_id,
            $limit,
            $offset
        ));
    }

    public static function get_agency_bookings($agency_id, $limit = 20, $offset = 0) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_bookings WHERE agency_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $agency_id,
            $limit,
            $offset
        ));
    }

    public static function get_booking_items($booking_id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_booking_items WHERE booking_id = %d",
            $booking_id
        ));
    }

    /**
     * Items for many bookings in one query, grouped by booking id (empty arrays
     * for bookings with no rows). Avoids the per-booking query in listing loops.
     *
     * @return array<int,array<int,object>>
     */
    public static function get_booking_items_for(array $booking_ids) {
        global $wpdb;
        $ids = [];
        foreach ($booking_ids as $id) {
            $id = (int) $id;
            if ($id > 0) $ids[$id] = $id;
        }
        if (!$ids) return [];
        $in = implode(',', $ids);
        $rows = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}tap_booking_items WHERE booking_id IN ({$in}) ORDER BY booking_id ASC, id ASC"
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->booking_id][] = $row;
        }
        return $out;
    }

    public static function get_agency_bookings_count($agency_id) {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}tap_bookings WHERE agency_id = %d",
            $agency_id
        ));
    }

    public static function get_client_bookings_count($user_id) {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}tap_bookings WHERE client_id = %d",
            $user_id
        ));
    }

    public static function generate_booking_code() {
        // 12 chars + date ≈ 71 bits of entropy (vs the old 24-bit md5 prefix).
        $prefix = 'TAP';
        $timestamp = strtoupper(wp_generate_password(12, false, false));
        return $prefix . '-' . $timestamp . '-' . gmdate('ymd');
    }

    /**
     * Returns a booking code that is not already used. UNIQUE constraint on
     * booking_code makes a race safe; here we only pre-empt the common case.
     */
    private static function unique_booking_code() {
        global $wpdb;
        for ($i = 0; $i < 8; $i++) {
            $code = self::generate_booking_code();
            $used = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}tap_bookings WHERE booking_code = %s LIMIT 1",
                $code
            ));
            if (!$used) {
                return $code;
            }
        }
        return self::generate_booking_code();
    }

    private static function resolve_agency_id($service_type, $service_id) {
        $meta_key = TAP_Post_Types::agency_meta_key($service_type);

        if ($meta_key) {
            $agency_id = get_post_meta($service_id, $meta_key, true);
            if ($agency_id) return intval($agency_id);
        }

        return 0;
    }

    public static function get_agency_commission($agency_id) {
        $agency_id = (int) $agency_id;
        if (!$agency_id) return 10;

        $base = null;
        if (class_exists('TAP_Subscriptions')) {
            $rate = TAP_Subscriptions::commission_rate_for_agency($agency_id);
            if ($rate !== null) {
                $base = (float) $rate;
            }
        }
        if (null === $base) {
            $commission = get_post_meta($agency_id, '_tap_agency_commission', true);
            if ($commission) {
                $base = floatval($commission);
            } else {
                $default = get_option('tap_commission_default', '');
                $base = (is_numeric($default) && (float) $default >= 0) ? (float) $default : 10;
            }
        }

        // Tiered commission by monthly paid booking volume: growing agencies
        // pay LESS (a loyalty incentive). Thresholds/discounts/floor are
        // configurable under Travel Platform -> Settings -> General.
        $count = self::monthly_paid_bookings($agency_id);
        $tier2_min      = max(0, (float) get_option('tap_volume_tier2_min', 11));
        $tier3_min      = max(0, (float) get_option('tap_volume_tier3_min', 31));
        $tier2_discount = max(0, (float) get_option('tap_volume_tier2_discount', 1));
        $tier3_discount = max(0, (float) get_option('tap_volume_tier3_discount', 2));
        $floor_pct      = max(0, min(100, (float) get_option('tap_volume_floor_pct', 50)));
        $discount = 0.0;
        if ($count >= $tier3_min) {
            $discount = $tier3_discount;
        } elseif ($count >= $tier2_min) {
            $discount = $tier2_discount;
        }
        $rate = $base - $discount;
        $floor = $base * ($floor_pct / 100);
        if ($rate < $floor) {
            $rate = $floor;
        }
        if ($rate > 25) {
            $rate = 25;
        }
        return $rate;
    }

    /** Count paid bookings for an agency in the last 30 days. */
    public static function monthly_paid_bookings($agency_id) {
        global $wpdb;
        $agency_id = (int) $agency_id;
        if (!$agency_id) return 0;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}tap_bookings WHERE agency_id = %d AND payment_status = 'paid' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            $agency_id
        ));
    }


    /**
     * Find the tap_agency post linked to a WordPress user.
     *
     * Resolution order: the agency owner (`_tap_agency_user_id` post meta on
     * the agency), then an agency employee (`_tap_agency_id` user meta written
     * when the agency admin adds them to the team).
     */
    public static function get_agency_for_user($user_id = null) {
        if (!$user_id) $user_id = get_current_user_id();
        if (!$user_id) return 0;

        $posts = get_posts([
            'post_type'      => 'tap_agency',
            'post_status'    => 'any',
            'meta_key'       => '_tap_agency_user_id',
            'meta_value'     => $user_id,
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);
        if ($posts) {
            return intval($posts[0]);
        }

        // Employee fallback: staff users carry the agency in their user meta.
        $staff_agency = (int) get_user_meta($user_id, '_tap_agency_id', true);
        if ($staff_agency > 0 && 'tap_agency' === get_post_type($staff_agency)) {
            return $staff_agency;
        }

        // Recovery for agency-role users whose agency lost the owner link
        // (legacy rows, agencies created by hand from wp-admin). Without this
        // they are locked out of their own panel. Match by authorship and heal
        // the missing `_tap_agency_user_id` so later calls take the fast path.
        $user = get_userdata($user_id);
        if ($user && array_intersect(['tap_agency_admin', 'tap_agency_employee'], (array) $user->roles)) {
            $owned = get_posts([
                'post_type'      => 'tap_agency',
                'post_status'    => ['publish', 'draft', 'pending', 'private', 'future'],
                'author'         => $user_id,
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'orderby'        => 'ID',
                'order'          => 'ASC',
            ]);
            if ($owned) {
                $agency_id = (int) $owned[0];
                if ('' === (string) get_post_meta($agency_id, '_tap_agency_user_id', true)) {
                    update_post_meta($agency_id, '_tap_agency_user_id', $user_id);
                }
                return $agency_id;
            }
        }

        return 0;
    }

    /**
     * Staff users (employees) mapped to an agency via the `_tap_agency_id`
     * user meta. The agency owner is not part of this list.
     *
     * @return array<int, WP_User>
     */
    public static function get_staff_for_agency($agency_id) {
        $agency_id = (int) $agency_id;
        if (!$agency_id) {
            return [];
        }
        return get_users([
            'meta_key'   => '_tap_agency_id',
            'meta_value' => $agency_id,
            'number'     => 100,
            'orderby'    => 'display_name',
        ]);
    }
}
