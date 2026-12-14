<?php
defined('ABSPATH') || exit;

/**
 * Cancellation policy and refund domain: policy lookup per service, the refund\n * percentage table, the amount a client is entitled to, the idempotent refund\n * execution and the summary shown to the client. TAP_Booking keeps delegating\n * wrappers so no caller changes.
 */
class TAP_Refunds {
    public static function refund_summary($booking) {
        $info = self::cancellation_refund($booking);
        $policies = self::cancellation_policies();
        $label = $policies[$info['policy']] ?? $info['policy'];
        $line = sprintf(
            /* translators: %s: nombre de la política de cancelación */
            __('Política de cancelación: %s', 'travel-agency-platform'),
            $label
        );
        $refund = isset($booking->refund_amount) && (float) $booking->refund_amount > 0
            ? floatval($booking->refund_amount)
            : $info['refund_amount'];
        if ($refund > 0) {
            $line .= ' · ' . sprintf(
                /* translators: 1: importe reembolsado, 2: porcentaje reembolsado */
                __('Reembolso: %s (remaining %d%%)', 'travel-agency-platform'),
                TAP_Currency::fmt($refund),
                $info['refund_percent']
            );
        } else {
            $line .= ' · ' . __('Sin reembolso', 'travel-agency-platform');
        }
        return $line;
    }


    public static function execute_refund($booking_id, $booking = null, $amount = null) {
        $booking_id = intval($booking_id);
        if (!$booking) {
            $booking = TAP_Booking::get_booking($booking_id);
        }
        if (!$booking) {
            return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'));
        }
        // Partial payments are real captured money too: refusing to refund them
        // marked bookings as refunded without ever calling the gateway.
        if (!in_array($booking->payment_status, ['paid', 'partial'], true)) {
            return true;
        }

        $refund_amount = $amount !== null ? round((float) $amount, 2) : round((float) ($booking->refund_amount ?? 0), 2);
        // Cap: never refund more than what was actually paid.
        $paid = round((float) ($booking->amount_paid ?? 0), 2);
        if ($paid > 0 && $refund_amount > $paid) {
            $refund_amount = $paid;
        }
        if ($refund_amount <= 0) {
            TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '');
            return true;
        }

        // Captures recorded per gateway. A booking paid through several
        // partial PayPal captures must refund each capture within its own
        // remaining balance; using only the last capture id could not refund
        // the full amount and could target the wrong capture.
        $captures = [];
        foreach (TAP_Booking::payment_captures($booking_id) as $capture) {
            if (!is_array($capture) || 'paypal' !== strtolower((string) ($capture['gateway'] ?? ''))) {
                continue;
            }
            $reference = trim((string) ($capture['reference'] ?? ''));
            $remaining = round((float) ($capture['amount'] ?? 0) - (float) ($capture['refunded'] ?? 0), 2);
            if ('' !== $reference && $remaining > 0) {
                $captures[] = ['reference' => $reference, 'remaining' => $remaining];
            }
        }
        $capture_id     = (string) TAP_Booking_Meta::get($booking_id, '_tap_paypal_capture_id', true);
        $onvo_intent_id = (string) TAP_Booking_Meta::get($booking_id, '_tap_onvo_payment_intent_id', true);
        if (!$captures && '' !== $capture_id) {
            // Legacy row: only the last capture id was stored, so the whole
            // paid amount is attributed to it.
            $captures[] = ['reference' => $capture_id, 'remaining' => $paid > 0 ? $paid : $refund_amount];
        }

        $currency  = !empty($booking->currency) ? (string) $booking->currency : 'USD';
        $reference = $captures ? implode('|', wp_list_pluck($captures, 'reference')) : $onvo_intent_id;

        if ('' === $reference) {
            // Payment was not captured online (office/cash/manual): nothing to
            // reverse at the gateway. Treat it as an offline refund.
            TAP_Booking_Meta::delete($booking_id, '_tap_refund_error');
            return true;
        }

        // Never send the same refund twice: the nightly retry can run after a
        // gateway call whose success marker was lost to a fatal. A different
        // partial amount produces a different hash and is still allowed.
        $refund_hash = hash('sha256', $reference . '|'
            . number_format($refund_amount, 2, '.', '') . '|' . $currency);
        if (TAP_Booking_Meta::get($booking_id, '_tap_refund_executed_hash', true) === $refund_hash) {
            TAP_Booking_Meta::delete($booking_id, '_tap_refund_pending');
            return true;
        }

        if ($captures) {
            // Money already returned from these captures by an earlier,
            // partly failed attempt of this same refund: a retry only has to
            // allocate the rest, so a shortfall up to that amount is complete.
            $previously_refunded = 0.0;
            foreach (TAP_Booking::payment_captures($booking_id) as $stored) {
                if (is_array($stored) && 'paypal' === strtolower((string) ($stored['gateway'] ?? ''))) {
                    $previously_refunded += (float) ($stored['refunded'] ?? 0);
                }
            }
            $remaining_refund = $refund_amount;
            foreach ($captures as $capture) {
                if ($remaining_refund <= 0.005) {
                    break;
                }
                $part = round(min($remaining_refund, $capture['remaining']), 2);
                if ($part <= 0) {
                    continue;
                }
                $part_result = TAP_PayPal::refund_capture($capture['reference'], $part, $currency);
                if (is_wp_error($part_result)) {
                    $err_msg = $part_result->get_error_message();
                    if (function_exists('error_log')) {
                        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                        error_log('TAP execute_refund failed for booking#' . $booking_id . ': ' . $err_msg);
                    }
                    TAP_Booking_Meta::update($booking_id, '_tap_refund_error', $err_msg);
                    TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
                    return $part_result;
                }
                $part_status = is_array($part_result) ? strtolower((string) ($part_result['status'] ?? '')) : '';
                if (in_array($part_status, ['failed', 'cancelled', 'canceled', 'denied'], true)) {
                    $err = new WP_Error('paypal_refund_failed', __('La pasarela no pudo completar el reembolso.', 'travel-agency-platform'));
                    TAP_Booking_Meta::update($booking_id, '_tap_refund_error', $err->get_error_message());
                    TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
                    return $err;
                }
                $remaining_refund = round($remaining_refund - $part, 2);
                $part_refund_id = is_array($part_result) ? ($part_result['refund_id'] ?? $part_result['id'] ?? '') : '';
                if ('' !== (string) $part_refund_id) {
                    // Register every gateway refund id so a later webhook
                    // replay is not applied a second time.
                    TAP_Booking_Meta::add($booking_id, '_tap_paypal_refund_seen', (string) $part_refund_id);
                    TAP_Booking_Meta::update($booking_id, '_tap_paypal_refund_id', $part_refund_id);
                }
                TAP_Booking::mark_payment_capture_refunded($booking_id, $capture['reference'], $part);
            }
            if ($remaining_refund > 0.005 && $remaining_refund > $previously_refunded + 0.005) {
                $err = new WP_Error('refund_allocation', __('El importe reembolsable no coincide con las capturas registradas; se requiere revisión manual.', 'travel-agency-platform'));
                TAP_Booking_Meta::update($booking_id, '_tap_refund_error', $err->get_error_message());
                TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
                return $err;
            }
            TAP_Booking_Meta::update($booking_id, '_tap_refund_executed_hash', $refund_hash);
            TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '');
            TAP_Booking_Meta::delete($booking_id, '_tap_refund_pending');
            return true;
        }

        $refunded = TAP_Onvo::refund($onvo_intent_id, $refund_amount, $currency, $refund_hash);

        if (is_wp_error($refunded)) {
            $err_msg = $refunded->get_error_message();
            if (function_exists('error_log')) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('TAP execute_refund failed for booking#' . $booking_id . ': ' . $err_msg);
            }
            TAP_Booking_Meta::update($booking_id, '_tap_refund_error', $err_msg);
            TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
            return $refunded;
        }

        $refund_status = is_array($refunded)
            ? strtolower((string) ($refunded['status'] ?? ''))
            : (is_object($refunded) ? strtolower((string) ($refunded->status ?? '')) : '');
        if (in_array($refund_status, ['failed', 'cancelled', 'canceled', 'denied'], true)) {
            $err = new WP_Error('onvo_refund_failed', __('La pasarela no pudo completar el reembolso.', 'travel-agency-platform'));
            TAP_Booking_Meta::update($booking_id, '_tap_refund_error', $err->get_error_message());
            TAP_Booking_Meta::update($booking_id, '_tap_refund_pending', current_time('mysql'));
            return $err;
        }

        // Persist the claim only after the gateway confirmed the refund.
        TAP_Booking_Meta::update($booking_id, '_tap_refund_executed_hash', $refund_hash);
        $refund_id = is_array($refunded)
            ? ($refunded['refund_id'] ?? $refunded['id'] ?? '')
            : (is_object($refunded) ? ($refunded->id ?? $refunded->refund_id ?? '') : '');
        TAP_Booking_Meta::update($booking_id, '_tap_onvo_refund_id', $refund_id);
        TAP_Booking_Meta::update($booking_id, '_tap_refund_error', '');
        TAP_Booking_Meta::delete($booking_id, '_tap_refund_pending');
        return true;
    }


    public static function cancellation_refund($booking) {
        $policy = self::cancellation_policy($booking->service_type ?? '', (int) ($booking->service_id ?? 0));

        $days_before = PHP_INT_MAX;
        if (!empty($booking->check_in)) {
            $check_in = strtotime((string) $booking->check_in);
            $days_before = $check_in ? (int) floor(($check_in - strtotime(current_time('Y-m-d'))) / DAY_IN_SECONDS) : PHP_INT_MAX;
            $days_before = max(0, $days_before);
        }

        $pct  = self::refund_percent($policy, $days_before);
        $total = floatval($booking->total_amount ?? 0);
        $paid  = floatval($booking->amount_paid ?? 0);
        // Policy-based refund on the full total.
        $policy_refund = round($total * ($pct / 100), 2);
        // Cap at the amount actually paid (never refund more than captured).
        if ($paid > 0 && $paid < $total) {
            $refund_amount = min($policy_refund, $paid);
        } else {
            $refund_amount = $policy_refund;
        }

        return [
            'policy'         => $policy,
            'days_before'    => $days_before,
            'refund_percent' => $pct,
            'refund_amount'  => round($refund_amount, 2),
        ];
    }


    public static function refund_percent($policy, $days_before) {
        $days_before = intval($days_before);
        switch ($policy) {
            case 'moderate':
                if ($days_before >= 5) return 100;
                if ($days_before >= 2) return 50;
                return 0;
            case 'strict':
                return $days_before >= 7 ? 50 : 0;
            case 'non_refundable':
                return 0;
            case 'flexible':
            default:
                return $days_before >= 1 ? 100 : 0;
        }
    }


    public static function cancellation_policy($service_type = '', $service_id = 0) {
        $service_id = intval($service_id);
        $policies = array_keys(self::cancellation_policies());

        if ($service_id && get_post_type($service_id) === $service_type) {
            $meta = get_post_meta($service_id, '_tap_cancellation_policy', true);
            if ($meta && in_array($meta, $policies, true)) {
                return $meta;
            }
            if ($service_type === 'tap_accommodation') {
                $legacy = get_post_meta($service_id, '_tap_acc_cancellation', true);
                if ($legacy && in_array($legacy, $policies, true)) {
                    return $legacy;
                }
            }
        }

        $opt = $service_type ? get_option('tap_cancel_policy_' . $service_type, '') : '';
        if ($opt && in_array($opt, $policies, true)) {
            return $opt;
        }

        return self::default_cancellation_policy($service_type);
    }


    public static function default_cancellation_policy($service_type = '') {
        $map = [
            'tap_accommodation' => 'flexible',
            'tap_tour'          => 'strict',
            'tap_transport'     => 'moderate',
            'tap_car_rental'    => 'moderate',
            'tap_boat'          => 'strict',
            'tap_package'       => 'strict',
            'tap_equipment'     => 'flexible',
        ];
        return $map[$service_type] ?? 'flexible';
    }


    public static function cancellation_policies() {
        return [
            'flexible'       => __('Flexible — reembolso total hasta 24h antes', 'travel-agency-platform'),
            'moderate'       => __('Moderada — reembolso total 5 días antes, 50% hasta 2 días', 'travel-agency-platform'),
            'strict'         => __('Estricta — 50% de reembolso hasta 7 días antes', 'travel-agency-platform'),
            'non_refundable' => __('No reembolsable', 'travel-agency-platform'),
        ];
    }
}
