<?php
/**
 * TAP_Emails_Send — Message composition and delivery.
 *
 * Builds the HTML body of every notification (context, service labels,
 * contact resolution, the shared table/row markup) and hands the finished
 * message to wp_mail. TAP_Emails keeps the event handlers that decide
 * *when* to send; this class owns *how* the message is built and sent.
 *
 * @package TravelAgencyPlatform
 * @since 1.5.17
 */
defined('ABSPATH') || exit;

class TAP_Emails_Send {

    /** Localized booking status → label map. Source strings are Spanish. */
    public static function status_labels() {
        return class_exists('TAP_Labels') ? TAP_Labels::booking_statuses() : [];
    }

    public static function payment_labels() {
        return class_exists('TAP_Labels') ? TAP_Labels::payment_statuses() : [];
    }

    public static function status_label($status) {
        $labels = self::status_labels();
        return $labels[$status] ?? $status;
    }


    public static function payment_label($status) {
        $labels = self::payment_labels();
        return $labels[$status] ?? $status;
    }


    public static function info_template($headline, $intro) {
        $primary = '#0d9488';
        $bg      = '#f1f5f9';
        $card    = '#ffffff';
        $text    = '#0f172a';
        $muted   = '#64748b';

        return '<!DOCTYPE html><html><body style="margin:0;padding:0;background-color:' . $bg . ';font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:' . $bg . ';padding:32px 16px;">
          <tr><td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:' . $card . ';border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.06);">
              <tr><td style="background-color:' . $primary . ';padding:24px 32px;">
                <div style="color:#ffffff;font-size:22px;font-weight:700;letter-spacing:-0.01em;">Travel Agency</div>
              </td></tr>
              <tr><td style="padding:32px;">
                <h1 style="font-size:22px;color:' . $text . ';margin:0 0 12px;line-height:1.3;">' . esc_html($headline) . '</h1>
                <p style="font-size:15px;color:' . $muted . ';line-height:1.6;margin:0;">' . $intro . '</p>
                <p style="font-size:12px;color:' . $muted . ';line-height:1.5;margin:24px 0 0;">' . __('Este es un correo automático. Por favor no respondas a este mensaje.', 'travel-agency-platform') . '</p>
              </td></tr>
              <tr><td style="background-color:' . $bg . ';padding:16px 32px;text-align:center;font-size:12px;color:' . $muted . ';">© ' . gmdate('Y') . ' Travel Agency Platform</td></tr>
            </table>
          </td></tr>
        </table></body></html>';
    }

    /* ===== Senders ===== */


    public static function send_user_confirmation($booking_id) {
        $booking = TAP_Booking::get_booking($booking_id);
        if (!$booking) return;

        list($email, $name) = self::client_contact($booking);
        if (!$email) return;

        $ctx = self::build_context($booking);
        $cal_html = self::calendar_links_html($booking);
        $ics = self::calendar_ics($booking);
        $ics_file = self::write_ics_temp($booking->booking_code, $ics);

        // Guest-friendly links: view the voucher with their email and create
        // an account that will own this booking. Logged-in users already have
        // "Mis reservas", so keep their email clean.
        $guest_links = '';
        if ((int) $booking->client_id === 0 && is_email((string) $email)) {
            $voucher_url = home_url('/booking-detail/?code=' . rawurlencode($booking->booking_code) . '&email=' . rawurlencode((string) $email));
            $register_url = home_url('/register/?email=' . rawurlencode((string) $email) . '&booking=' . rawurlencode($booking->booking_code));
            $guest_links = '<p>'
                . sprintf(
                    /* translators: %s: enlace al voucher */
                    __('Puedes ver tu reserva y tu voucher en cualquier momento: <a href="%s" style="color:#0d9488;">ver mi reserva</a>.', 'travel-agency-platform'),
                    esc_url($voucher_url)
                )
                . '<br>'
                . sprintf(
                    /* translators: %s: enlace para crear cuenta */
                    __('¿Quieres crear una cuenta para gestionar todas tus reservas? <a href="%s" style="color:#0d9488;">Crear mi cuenta</a>.', 'travel-agency-platform'),
                    esc_url($register_url)
                )
                . '</p>';
        }

        if ($booking->status === 'request') {
            /* translators: %s: código de la reserva */
            $subject = sprintf(__('Solicitud de reserva %s recibida', 'travel-agency-platform'), $booking->booking_code);
            $intro = __('La agencia revisará tu solicitud y te avisaremos por correo cuando sea aceptada. No se realizará ningún cobro hasta entonces.', 'travel-agency-platform') . $cal_html . $guest_links;
            $body = self::template(
                /* translators: %s: nombre del cliente */
                sprintf(__('¡Gracias %s! Hemos recibido tu solicitud.', 'travel-agency-platform'), $name),
                $intro,
                $ctx,
                'request'
            );
            self::send($email, $subject, $body, $ics_file ? [$ics_file] : []);
            if ($ics_file) { @unlink($ics_file); }
            return;
        }

        /* translators: %s: código de la reserva */
        $subject = sprintf(__('Reserva %s recibida', 'travel-agency-platform'), $booking->booking_code);
        $intro = __('Estamos procesando tu solicitud. En breve recibirás la confirmación una vez el pago sea verificado.', 'travel-agency-platform') . $cal_html . $guest_links;
        $body = self::template(
            /* translators: %s: nombre del cliente */
            sprintf(__('¡Gracias %s! Tu reserva ha sido recibida.', 'travel-agency-platform'), $name),
            $intro,
            $ctx,
            'pending'
        );

        self::send($email, $subject, $body, $ics_file ? [$ics_file] : []);
        if ($ics_file) { @unlink($ics_file); }
    }


    public static function send_user_status_update($booking_id, $status, $prev = '') {
        $booking = TAP_Booking::get_booking($booking_id);
        if (!$booking) return;

        list($email, $name) = self::client_contact($booking);
        if (!$email) return;

        $ctx = self::build_context($booking);
        $label = self::status_label($status);

        $headline = [
            'confirmed' => __('¡Tu reserva ha sido confirmada!', 'travel-agency-platform'),
            'cancelled' => __('Tu reserva ha sido cancelada', 'travel-agency-platform'),
            'completed' => __('Tu reserva se ha completado', 'travel-agency-platform'),
            'refunded'  => __('Tu reserva ha sido reembolsada', 'travel-agency-platform'),
        /* translators: %s: estado de la reserva */
        ][$status] ?? sprintf(__('Estado de tu reserva: %s', 'travel-agency-platform'), $label);

        $intro = [
            'confirmed' => __('Todo está listo. Tu estancia ha sido confirmada por la agencia.', 'travel-agency-platform'),
            'cancelled' => __('Lamentablemente tu reserva ha sido cancelada. Si realizaste un pago, el reembolso se procesará según la política de cancelación.', 'travel-agency-platform'),
            'completed' => __('Esperamos que hayas disfrutado tu viaje. Te invitamos a dejar una reseña.', 'travel-agency-platform'),
            'refunded'  => __('El monto pagado ha sido reembolsado a tu cuenta.', 'travel-agency-platform'),
        ][$status] ?? '';

        // Guest bookings verify ownership with their email; embedding it in
        // the checkout link takes them straight to the payment buttons instead
        // of stopping at the verification form.
        $guest_checkout_query = 'code=' . rawurlencode($booking->booking_code);
        if ((int) $booking->client_id === 0 && is_email((string) $booking->guest_email)) {
            $guest_checkout_query .= '&email=' . rawurlencode((string) $booking->guest_email);
        }
        $checkout_url = home_url('/checkout?' . $guest_checkout_query);

        if ($status === 'pending' && $prev === 'request') {
            $headline = __('¡Tu solicitud fue aceptada!', 'travel-agency-platform');
            $pay_window = TAP_Booking::payment_window_minutes($booking);
            $pay_deadline = $pay_window > 0
                ? '<br><br>' . sprintf(
                    /* translators: %s: tiempo disponible para pagar (por ejemplo "24 horas") */
                    __('Tienes %s para completar el pago. Si el plazo vence, la reserva se cancela y el cupo se libera.', 'travel-agency-platform'),
                    esc_html(human_time_diff(0, $pay_window * MINUTE_IN_SECONDS))
                )
                : '';
            $intro = sprintf(
                /* translators: %s: enlace de pago */
                __('La agencia aceptó tu solicitud de reserva. Completa el pago para confirmar: <a href="%s" style="color:#0d9488;">Pagar ahora</a>.', 'travel-agency-platform'),
                esc_url($checkout_url)
            ) . $pay_deadline;
        } elseif ($status === 'cancelled' && $prev === 'request') {
            $headline = __('Solicitud rechazada', 'travel-agency-platform');
            $intro = __('La agencia no pudo aceptar tu solicitud de reserva. No se realizó ningún cobro. Contacta a la agencia o prueba con otras fechas.', 'travel-agency-platform');
        } elseif ($status === 'cancelled' && (float) ($booking->refund_amount ?? 0) > 0
                  && in_array($booking->payment_status, ['paid', 'refunded', 'partial'], true)) {
            // Only claim a refund was applied when money actually reached the
            // traveller: legacy rows can carry a policy refund_amount for a
            // booking that was never paid (amount_paid = 0).
            $intro .= '<br><br>' . sprintf(
                /* translators: %s: importe reembolsado */
                __('Reembolso aplicado según la política de cancelación: %s.', 'travel-agency-platform'),
                esc_html(TAP_Currency::fmt((float) $booking->refund_amount))
            );
        } elseif ($status === 'cancelled' && !empty($booking->cancellation_policy)) {
            $policies = TAP_Refunds::cancellation_policies();
            $intro .= '<br><br>' . sprintf(
                /* translators: %s: nombre de la política de cancelación */
                __('Política aplicada: %s.', 'travel-agency-platform'),
                esc_html($policies[$booking->cancellation_policy] ?? $booking->cancellation_policy)
            );
        }

        /* translators: 1: código de la reserva, 2: nuevo estado de la reserva */
        $subject = sprintf(__('Actualización de reserva %s: %s', 'travel-agency-platform'), $booking->booking_code, $label);
        $attachments = [];
        if ($status === 'confirmed') {
            $intro .= self::calendar_links_html($booking);
            $ics = self::calendar_ics($booking);
            $ics_file = self::write_ics_temp($booking->booking_code, $ics);
            if ($ics_file) { $attachments[] = $ics_file; }
        }

        $body = self::template($headline, $intro, $ctx, $status);

        self::send($email, $subject, $body, $attachments);
        foreach ($attachments as $f) { @unlink($f); }
    }


    public static function send_payment_receipt($booking_id) {
        $booking = TAP_Booking::get_booking($booking_id);
        if (!$booking) return;

        list($email, $name) = self::client_contact($booking);
        if (!$email) return;

        $ctx = self::build_context($booking);
        $ctx['payment_status'] = __('Pagada', 'travel-agency-platform');
        /* translators: %s: código de la reserva */
        $subject = sprintf(__('Pago recibido para la reserva %s', 'travel-agency-platform'), $booking->booking_code);
        $body = self::template(
            __('¡Pago confirmado!', 'travel-agency-platform'),
            __('Hemos recibido tu pago correctamente. Tu reserva ha sido confirmada y los detalles están a continuación.', 'travel-agency-platform'),
            $ctx,
            'confirmed'
        );

        self::send($email, $subject, $body);
    }

    /** Notify a traveller / agency owner that someone started following them. */
    public static function send_new_follower($target_user_id, $follower_user_id, $profile_url = '') {
        $target   = get_userdata((int) $target_user_id);
        $follower = get_userdata((int) $follower_user_id);
        if (!$target || !$follower) {
            return false;
        }
        $follower_name = (string) ($follower->display_name ?: __('Un viajero', 'travel-agency-platform'));
        $follower_url = (class_exists('TAP_Social_Profiles') ? TAP_Social_Profiles::public_url((int) $follower->ID) : '');
        $title = __('Nuevo seguidor', 'travel-agency-platform');
        $body_short = sprintf(/* translators: %s: follower name */ __('%s empezó a seguirte.', 'travel-agency-platform'), $follower_name);
        // Push first when the visitor has a subscription and did not opt out.
        if (class_exists('TAP_Push') && TAP_Push::is_ready() && TAP_Push::for_user((int) $target->ID)) {
            $prefs = get_user_meta((int) $target->ID, '_tap_push_prefs', true);
            if (!is_array($prefs) || empty($prefs) || in_array('followers', $prefs, true)) {
                $pushed = (int) TAP_Push::send((int) $target->ID, $title, $body_short, $profile_url ?: home_url('/mi-cuenta/'), 'followers');
                if ($pushed > 0) {
                    return true;
                }
            }
        }
        if (!is_email($target->user_email)) {
            return false;
        }
        /* translators: %s: follower name */
        $subject = sprintf(__('Nuevo seguidor: %s', 'travel-agency-platform'), $follower_name);
        $body = '<p>' . sprintf(/* translators: %s: user name */ esc_html__('Hola %s,', 'travel-agency-platform'), esc_html($target->display_name)) . '</p>'
            . '<p>' . sprintf(/* translators: 1: follower name, 2: site name */ esc_html__('%1$s empezó a seguirte en %2$s.', 'travel-agency-platform'), esc_html($follower_name), esc_html(get_bloginfo('name'))) . '</p>';
        if ('' !== $follower_url) {
            $body .= '<p><a href="' . esc_url($follower_url) . '">' . esc_html__('Ver su perfil público', 'travel-agency-platform') . '</a></p>';
        }
        if ('' !== (string) $profile_url) {
            $body .= '<p><a href="' . esc_url((string) $profile_url) . '">' . esc_html__('Ver mi perfil', 'travel-agency-platform') . '</a></p>';
        }
        $body .= '<p><a href="' . esc_url(home_url('/mi-cuenta/?seccion=profile')) . '">' . esc_html__('Gestionar mi perfil público', 'travel-agency-platform') . '</a></p>';
        return (bool) self::send_templated('new_follower', $target->user_email, [
            'follower_name' => $follower_name,
            'user_name'     => $target->display_name,
            'profile_url'   => $follower_url,
        ], $subject, $body);
    }

    /** Notify a referrer that they earned points. */
    public static function send_referral_reward($referrer_user_id, $points, $booking_id) {
        $referrer_user_id = (int) $referrer_user_id;
        $user = get_userdata($referrer_user_id);
        if (!$user || !is_email($user->user_email)) {
            return false;
        }
        $booking = TAP_Booking::get_booking($booking_id);
        $code = $booking ? (string) TAP_Booking_Meta::get($booking_id, '_tap_referral_code', true) : '';
        /* translators: %d: puntos ganados */
        $subject = sprintf(__('¡Ganaste %d puntos por referir un viaje!', 'travel-agency-platform'), (int) $points);
        $body = '<p>' . sprintf(
            /* translators: %s: nombre del usuario */
            esc_html__('Hola %s,', 'travel-agency-platform'),
            esc_html($user->display_name)
        ) . '</p>'
        . '<p>' . sprintf(
            /* translators: 1: puntos, 2: código de reserva */
            esc_html__('Has ganado %1$d puntos porque un amigo reservó usando tu código de referido (reserva %2$s). Puedes canjearlos en tu próxima reserva.', 'travel-agency-platform'),
            (int) $points,
            $booking ? esc_html($booking->booking_code) : ''
        ) . '</p>'
        . '<p><a href="' . esc_url(home_url('/invita-y-gana/')) . '">' . esc_html__('Ver mi panel de referidos', 'travel-agency-platform') . '</a></p>';
        return self::send($user->user_email, $subject, $body);
    }


    public static function send_admin_notification($booking_id) {
        $admin_email = get_option('admin_email');
        if (!$admin_email) return;
        self::send_agency_notification($booking_id, $admin_email);
    }


    public static function send_agency_notification($booking_id, $to) {
        $booking = TAP_Booking::get_booking($booking_id);
        if (!$booking) return;

        $ctx = self::build_context($booking, true);
        if ($booking->status === 'request') {
            /* translators: 1: código de la reserva, 2: tipo de servicio */
            $subject = sprintf(__('[Nueva solicitud] %s — %s', 'travel-agency-platform'), $booking->booking_code, $booking->service_type);
            $body = self::template(
                __('Nueva solicitud de reserva', 'travel-agency-platform'),
                /* translators: 1: código de la reserva, 2: importe total de la reserva */
                sprintf(__('Tienes una nueva solicitud de reserva (<strong>%s</strong>) por un total de <strong>%s</strong>. Revisa el panel para aceptarla o rechazarla.', 'travel-agency-platform'),
                    $booking->booking_code,
                    self::money($booking->total_amount)),
                $ctx,
                'request',
                true
            );
            self::send($to, $subject, $body);
            return;
        }

        /* translators: 1: código de la reserva, 2: tipo de servicio */
        $subject = sprintf(__('[Nueva reserva] %s — %s', 'travel-agency-platform'), $booking->booking_code, $booking->service_type);
        $body = self::template(
            __('Nueva reserva recibida', 'travel-agency-platform'),
            /* translators: 1: código de la reserva, 2: importe total de la reserva */
            sprintf(__('Se ha registrado una nueva reserva (<strong>%s</strong>) por un total de <strong>%s</strong>. Revisa el panel para gestionarla.', 'travel-agency-platform'),
                $booking->booking_code,
                self::money($booking->total_amount)),
            $ctx,
            $booking->status,
            true
        );

        self::send($to, $subject, $body);
    }


    public static function send_subscription_paid($agency_id, $plan_name, $until) {
        $to = self::get_agency_email($agency_id);
        if (!$to) return;
        /* translators: %s: nombre del plan */
        $subject = sprintf(__('[Plan activado] %s', 'travel-agency-platform'), $plan_name);
        $heading = __('Tu plan está activo', 'travel-agency-platform');
        $body = '<!DOCTYPE html><html><body style="margin:0;padding:0;background-color:#f1f5f9;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;padding:32px 16px;">
          <tr><td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:#ffffff;border-radius:16px;overflow:hidden;">
              <tr><td style="background-color:#0d9488;padding:24px 32px;">
                <div style="color:#ffffff;font-size:22px;font-weight:700;">Travel Agency</div>
              </td></tr>
              <tr><td style="padding:32px;">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#16a34a;margin-bottom:8px;">' . esc_html__('Suscripción', 'travel-agency-platform') . '</div>
                <h1 style="font-size:22px;color:#0f172a;margin:0 0 8px;line-height:1.3;">' . esc_html($heading) . '</h1>
                <p style="font-size:15px;color:#64748b;line-height:1.6;margin:0 0 24px;">' .
                    /* translators: 1: nombre del plan, 2: fecha de vencimiento del plan */
                    sprintf(esc_html__('Se confirmó el pago de tu suscripción al plan <strong>%s</strong>. Tu plan es válido hasta el <strong>%s</strong>. Gracias por confiar en la plataforma.', 'travel-agency-platform'),
                        esc_html($plan_name),
                        esc_html($until)) . '</p>
                <p style="font-size:13px;color:#94a3b8;margin:0;">' . esc_html__('Travel Agency Platform', 'travel-agency-platform') . '</p>
              </td></tr>
            </table>
          </td></tr>
        </table></body></html>';
        self::send($to, $subject, $body);
    }


    public static function send_promo_active($agency_id, $listing_title, $until, $amount) {
        $to = self::get_agency_email($agency_id);
        if (!$to) return;
        $subject = __('[Destacado activado] Tu listado está promocionado', 'travel-agency-platform');
        $heading = __('Tu listado ahora es destacado', 'travel-agency-platform');
        $body = '<!DOCTYPE html><html><body style="margin:0;padding:0;background-color:#f1f5f9;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;padding:32px 16px;">
          <tr><td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:#ffffff;border-radius:16px;overflow:hidden;">
              <tr><td style="background-color:#0d9488;padding:24px 32px;">
                <div style="color:#ffffff;font-size:22px;font-weight:700;">Travel Agency</div>
              </td></tr>
              <tr><td style="padding:32px;">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#16a34a;margin-bottom:8px;">' . esc_html__('Promoción', 'travel-agency-platform') . '</div>
                <h1 style="font-size:22px;color:#0f172a;margin:0 0 8px;line-height:1.3;">' . esc_html($heading) . '</h1>
                <p style="font-size:15px;color:#64748b;line-height:1.6;margin:0 0 24px;">' .
                    sprintf(
                        /* translators: 1: nombre del listado, 2: fecha de fin de la promoción, 3: importe pagado */
                        esc_html__('Se confirmó el pago de tu promoción para <strong>%s</strong>. El listado estará destacado hasta el <strong>%s</strong> (monto: %s).', 'travel-agency-platform'),
                        esc_html($listing_title ?: __('su listado', 'travel-agency-platform')),
                        esc_html($until),
                        esc_html(self::money($amount))
                    ) . '</p>
                <p style="font-size:13px;color:#94a3b8;margin:0;">' . esc_html__('Travel Agency Platform', 'travel-agency-platform') . '</p>
              </td></tr>
            </table>
          </td></tr>
        </table></body></html>';
        self::send($to, $subject, $body);
    }

    /* ===== Helpers ===== */

    /* =========================================================
     * Orphaned-hook notifications (Fase 4 / T4)
     * ========================================================= */


    public static function send_payment_reminder($booking) {
        list($email, $name) = self::client_contact($booking);
        if (!$email) {
            return false;
        }
        /* translators: %s: código de la reserva */
        $subject = sprintf(__('Recordatorio de pago — reserva %s', 'travel-agency-platform'), $booking->booking_code);
        // Guests re-verify with ?email= (the 30-min pay token may have expired).
        list($rem_email) = self::client_contact($booking);
        $resume_url = home_url('/checkout?code=' . rawurlencode($booking->booking_code));
        if ($rem_email) {
            $resume_url .= '&email=' . rawurlencode($rem_email);
        }
        $body = self::template(
            /* translators: %s: nombre del cliente */
            sprintf(__('Hola %s, tu reserva está esperando pago', 'travel-agency-platform'), $name),
            sprintf(
                /* translators: %s: enlace de pago */
                __('Tienes una reserva pendiente de pago. Completa el pago para mantenerla confirmada: <a href="%s" style="color:#0d9488;">Pagar ahora</a>.', 'travel-agency-platform'),
                esc_url($resume_url)
            ),
            self::build_context($booking),
            'pending'
        );
        return self::send($email, $subject, $body);
    }


    public static function send_prearrival_msg($booking) {
        list($email, $name) = self::client_contact($booking);
        if (!$email) {
            return false;
        }
        $ctx = self::build_context($booking);
        /* translators: %s: código de la reserva */
        $subject = sprintf(__('Tu viaje comienza muy pronto — %s', 'travel-agency-platform'), $booking->booking_code);
        $body = self::template(
            /* translators: %s: nombre del cliente */
            sprintf(__('¡Hola %s! Tu viaje está por comenzar', 'travel-agency-platform'), $name),
            sprintf(
                /* translators: 1: nombre del servicio, 2: fecha de llegada, 3: código de la reserva, 4: enlace al voucher */
                __('Tu estancia en <strong>%s</strong> comienza el <strong>%s</strong>. Ten a mano el código <strong>%s</strong> y tu <a href="%s" style="color:#0d9488;">voucher</a> para el check-in.', 'travel-agency-platform'),
                esc_html($ctx['service_name']),
                esc_html($ctx['check_in']),
                esc_html($booking->booking_code),
                esc_url(home_url('/booking-detail/?code=' . rawurlencode($booking->booking_code)))
            ),
            $ctx,
            'confirmed'
        );
        return self::send($email, $subject, $body);
    }


    public static function send_review_request($booking) {
        list($email, $name) = self::client_contact($booking);
        if (!$email) {
            return false;
        }
        $review_url = add_query_arg(
            ['tap_review' => $booking->booking_code, 'tap_review_id' => (int) $booking->id],
            get_permalink($booking->service_id)
        );
        $service = self::get_service_name($booking);
        /* translators: %s: nombre del servicio */
        $subject = sprintf(__('¿Cómo fue tu experiencia en %s?', 'travel-agency-platform'), $service);
        $body = self::info_template(
            __('Gracias por viajar con nosotros', 'travel-agency-platform'),
            sprintf(
                /* translators: 1: nombre del cliente, 2: nombre del servicio */
                __('¡Hola %s! Esperamos que hayas disfrutado tu estancia en <strong>%s</strong>. Tu opinión ayuda a otros viajeros: <a href="%s" style="color:#0d9488;">Deja tu reseña</a>.', 'travel-agency-platform'),
                esc_html($name),
                esc_html($service),
                esc_url($review_url)
            )
        );
        return self::send($email, $subject, $body);
    }


    public static function send_expiry_warning($agency_id, $type, $label, $until) {
        $to = self::get_agency_email($agency_id);
        if (!$to) {
            return false;
        }
        $date = self::format_date($until);
        if ('subscription' === $type) {
            $headline = __('Tu plan está por vencer', 'travel-agency-platform');
            $intro = sprintf(
                /* translators: 1: nombre del plan, 2: fecha de vencimiento */
                __('Tu suscripción al plan <strong>%s</strong> finaliza el <strong>%s</strong>. Renueva para no perder el acceso a sus funciones.', 'travel-agency-platform'),
                esc_html($label),
                esc_html($date)
            );
            $subject = __('Tu plan está por vencer', 'travel-agency-platform');
        } else {
            $headline = __('Tu destacado está por vencer', 'travel-agency-platform');
            $intro = sprintf(
                /* translators: 1: nombre del listado, 2: fecha de fin de la promoción */
                __('El servicio <strong>%s</strong> dejará de estar destacado el <strong>%s</strong>. Puedes renovar su promoción desde tu panel de agencia.', 'travel-agency-platform'),
                esc_html($label),
                esc_html($date)
            );
            $subject = __('Tu promoción está por vencer', 'travel-agency-platform');
        }
        return self::send($to, $subject, self::info_template($headline, $intro));
    }


    public static function send($to, $subject, $body, $attachments = []) {
        $body .= TAP_Privacy::email_footer();
        $headers = [];
        if (method_exists('TAP_Emails', 'set_html_content_type')) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
        }
        $result = (bool) wp_mail($to, $subject, $body, $headers, $attachments);
        if (class_exists('TAP_Email_Templates')) {
            TAP_Email_Templates::log(null, $to, $subject, $result ? 'sent' : 'failed');
        }
        return $result;
    }

    /**
     * Send an email using a DB template if available, with variable replacement.
     * Falls back to the provided subject/body if no template exists.
     */
    public static function send_templated($key, $to, $vars = [], $fallback_subject = '', $fallback_body = '', $attachments = []) {
        $rendered = null;
        if (class_exists('TAP_Email_Templates')) {
            $rendered = TAP_Email_Templates::render($key, $vars);
        }
        $subject = $rendered ? $rendered['subject'] : $fallback_subject;
        $body = $rendered ? $rendered['body'] : $fallback_body;
        $body .= TAP_Privacy::email_footer();
        $headers = [];
        if (method_exists('TAP_Emails', 'set_html_content_type')) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
        }
        $result = (bool) wp_mail($to, $subject, $body, $headers, $attachments);
        if (class_exists('TAP_Email_Templates')) {
            TAP_Email_Templates::log($key, $to, $subject, $result ? 'sent' : 'failed');
        }
        return $result;
    }


    public static function money($amount) {
        return TAP_Currency::fmt((float) $amount);
    }


    public static function get_agency_email($agency_id) {
        if (!$agency_id) return '';

        $email = get_post_meta($agency_id, '_tap_agency_email', true);
        if (is_email($email)) return $email;

        global $wpdb;
        $agency_user = get_post_meta($agency_id, '_tap_agency_user_id', true);
        if ($agency_user) {
            $email = $wpdb->get_var($wpdb->prepare(
                "SELECT email FROM {$wpdb->prefix}tap_agencies WHERE user_id = %d AND is_active = 1",
                $agency_user
            ));
        } else {
            $email = $wpdb->get_var($wpdb->prepare(
                "SELECT email FROM {$wpdb->prefix}tap_agencies WHERE id = %d AND is_active = 1",
                $agency_id
            ));
        }

        if (is_email($email)) return $email;

        if ($agency_user) {
            $user = get_userdata($agency_user);
            if ($user && is_email($user->user_email)) return $user->user_email;
        }

        return '';
    }


    public static function get_service_name($booking) {
        if ($booking->room_id) {
            return get_the_title($booking->room_id);
        }
        return get_the_title($booking->service_id) ?: $booking->service_type;
    }


    public static function client_contact($booking) {
        $client = get_userdata($booking->client_id);
        if ($client && is_email($client->user_email)) {
            return [$client->user_email, $client->display_name];
        }
        $guest_email = sanitize_email($booking->guest_email);
        if (is_email($guest_email)) {
            return [$guest_email, $booking->guest_name ?: __('Estimado cliente', 'travel-agency-platform')];
        }
        return ['', ''];
    }


    private static function write_ics_temp($code, $content) {
        $dir = get_temp_dir();
        if (!is_writable($dir)) {
            $dir = sys_get_temp_dir();
        }
        $file = rtrim($dir, '/\\') . '/booking-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $code) . '.ics';
        if (false === file_put_contents($file, $content)) {
            return '';
        }
        return $file;
    }

    private static function format_date($date) {
        if (!$date) return '—';
        return date_i18n(get_option('date_format'), strtotime($date));
    }

    /**
     * Build calendar event data for a booking (title, start/end datetimes,
     * location and description). Used by the .ics generator and the
     * Google/Outlook deep links.
     *
     * @param object $booking Booking row.
     * @return array<string,mixed>
     */
    public static function calendar_event_data($booking) {
        $title = self::get_service_name($booking) ?: __('Reserva', 'travel-agency-platform');

        $start_ts = $booking->check_in ? strtotime($booking->check_in) : time();
        // Try to refine the start time from the tour slot.
        $slot = null;
        if (!empty($booking->slot_id) && class_exists('TAP_Tour_Availability')) {
            $slot = TAP_Tour_Availability::get_slot((int) $booking->slot_id);
        }
        if ($slot && !empty($slot->time_slot)) {
            $t = substr((string) $slot->time_slot, 0, 5);
            $parts = explode(':', $t);
            if (count($parts) === 2) {
                $start_ts = strtotime($booking->check_in . ' ' . $t . ':00');
            }
        } elseif ($booking->service_type === 'tap_tour') {
            $start_ts = strtotime($booking->check_in . ' 08:00:00');
        }

        $is_tour = in_array($booking->service_type, ['tap_tour', 'tap_experience'], true);
        $is_acc  = ($booking->service_type === 'tap_accommodation');

        if ($is_tour) {
            $end_ts = $slot && !empty($slot->time_end)
                ? strtotime($booking->check_in . ' ' . substr((string) $slot->time_end, 0, 5) . ':00')
                : $start_ts + (8 * 3600);
        } elseif ($is_acc) {
            $end_ts = $booking->check_out ? strtotime($booking->check_out . ' 11:00:00') : $start_ts + (24 * 3600);
        } else {
            $end_ts = $start_ts + (2 * 3600);
        }
        if ($end_ts <= $start_ts) {
            $end_ts = $start_ts + 3600;
        }

        $location = '';
        if ($booking->service_type === 'tap_tour') {
            $location = (string) get_post_meta((int) $booking->service_id, '_tap_tour_meeting_point', true);
            if ('' === $location) {
                $location = (string) get_post_meta((int) $booking->service_id, '_tap_tour_departure_city', true);
            }
        } elseif ($booking->service_type === 'tap_accommodation') {
            $location = (string) get_post_meta((int) $booking->service_id, '_tap_acc_address', true);
        }

        $desc = sprintf(
            /* translators: 1: booking code, 2: number of guests */
            __("Reserva %1\$s\nHuéspedes: %2\$d", 'travel-agency-platform'),
            $booking->booking_code,
            (int) $booking->adults + (int) $booking->children
        );
        if ($booking->agency_id) {
            $agency = get_post($booking->agency_id);
            if ($agency) {
                $desc .= '\n' . sprintf(__('Operada por: %s', 'travel-agency-platform'), $agency->post_title);
            }
        }

        return [
            'title'       => $title,
            'start'       => gmdate('Ymd\THis\Z', $start_ts),
            'start_local' => wp_date('Y-m-d\TH:i:s', $start_ts),
            'end'         => gmdate('Ymd\THis\Z', $end_ts),
            'end_local'   => wp_date('Y-m-d\TH:i:s', $end_ts),
            'start_ts'    => $start_ts,
            'end_ts'      => $end_ts,
            'location'    => $location,
            'description' => $desc,
        ];
    }

    /**
     * Generate an iCalendar (.ics) file body for a booking.
     *
     * @param object $booking Booking row.
     * @return string
     */
    public static function calendar_ics($booking) {
        $ev = self::calendar_event_data($booking);
        $uid = $booking->booking_code . '@travel-agency-platform';
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Travel Agency Platform//Booking//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . $uid,
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . $ev['start'],
            'DTEND:' . $ev['end'],
            'SUMMARY:' . self::ics_escape($ev['title']),
            'DESCRIPTION:' . self::ics_escape($ev['description']),
            'LOCATION:' . self::ics_escape($ev['location']),
            'STATUS:CONFIRMED',
            'END:VEVENT',
            'END:VCALENDAR',
        ];
        return implode("\r\n", $lines) . "\r\n";
    }

    private static function ics_escape($text) {
        $text = str_replace(["\\", ";", ",", "\n"], ["\\\\", "\;", "\,", "\\n"], (string) $text);
        return $text;
    }

    /**
     * HTML block with "Add to calendar" links (Google, Outlook, .ics download).
     *
     * @param object $booking Booking row.
     * @param string $download_url URL to download the .ics file (optional).
     * @return string
     */
    public static function calendar_links_html($booking, $download_url = '') {
        $ev = self::calendar_event_data($booking);
        $title = rawurlencode($ev['title']);
        $details = rawurlencode($ev['description']);
        $location = rawurlencode($ev['location']);
        $start = $ev['start'];
        $end = $ev['end'];

        $google = 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=' . $title
            . '&dates=' . $start . '/' . $end
            . '&details=' . $details
            . '&location=' . $location;
        $outlook = 'https://outlook.live.com/calendar/0/deeplink/compose?subject=' . $title
            . '&startdt=' . rawurlencode($ev['start_local'])
            . '&enddt=' . rawurlencode($ev['end_local'])
            . '&body=' . $details
            . '&location=' . $location;

        $html = '<div style="margin:16px 0;padding:12px 16px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;">';
        $html .= '<div style="font-size:13px;font-weight:700;color:#0f172a;margin-bottom:8px;">' . esc_html__('Añadir a tu calendario', 'travel-agency-platform') . '</div>';
        $html .= '<div style="display:flex;flex-wrap:wrap;gap:8px;">';
        $html .= '<a href="' . esc_url($google) . '" target="_blank" rel="noopener" style="display:inline-block;padding:8px 14px;border-radius:8px;background:#0d9488;color:#fff;text-decoration:none;font-size:13px;font-weight:600;">' . esc_html__('Google Calendar', 'travel-agency-platform') . '</a>';
        $html .= '<a href="' . esc_url($outlook) . '" target="_blank" rel="noopener" style="display:inline-block;padding:8px 14px;border-radius:8px;background:#0078d4;color:#fff;text-decoration:none;font-size:13px;font-weight:600;">' . esc_html__('Outlook', 'travel-agency-platform') . '</a>';
        if ($download_url) {
            $html .= '<a href="' . esc_url($download_url) . '" style="display:inline-block;padding:8px 14px;border-radius:8px;background:#475569;color:#fff;text-decoration:none;font-size:13px;font-weight:600;">' . esc_html__('Descargar .ics (Apple/otros)', 'travel-agency-platform') . '</a>';
        }
        $html .= '</div></div>';
        return $html;
    }


    private static function build_context($booking, $include_client = false) {
        $ctx = [
            'booking_code'     => $booking->booking_code,
            'service_name'     => self::get_service_name($booking),
            'service_type'     => self::service_type_label($booking->service_type),
            'check_in'         => self::format_date($booking->check_in),
            'check_out'        => self::format_date($booking->check_out),
            'nights'           => (int) $booking->nights,
            'adults'           => (int) $booking->adults,
            'children'         => (int) $booking->children,
            'total'            => self::money($booking->total_amount),
            'status'           => self::status_label($booking->status),
            'payment_status'   => self::payment_label($booking->payment_status),
            'notes'            => $booking->notes ? nl2br(esc_html($booking->notes)) : '',
            'management_url'   => admin_url('admin.php?page=tap-bookings'),
            'voucher_url'      => home_url('/booking-detail/?code=' . rawurlencode($booking->booking_code)),
            'is_tour'          => in_array($booking->service_type, ['tap_tour', 'tap_experience'], true),
        ];

        if ($include_client || $booking->service_id) {
            list($client_email, $client_name) = self::client_contact($booking);
            $ctx['client'] = $client_name ?: __('Cliente', 'travel-agency-platform');
            $ctx['client_email'] = $client_email;
        }

        return $ctx;
    }


    private static function service_type_label($type) {
        $labels = [
            'tap_accommodation' => __('Alojamiento', 'travel-agency-platform'),
            'tap_room'          => __('Habitación', 'travel-agency-platform'),
            'tap_tour'          => __('Tour', 'travel-agency-platform'),
            'tap_transport'     => __('Transporte', 'travel-agency-platform'),
            'tap_car_rental'    => __('Alquiler de auto', 'travel-agency-platform'),
            'tap_boat'          => __('Barco', 'travel-agency-platform'),
            'tap_package'       => __('Paquete', 'travel-agency-platform'),
            'tap_equipment'     => __('Equipo', 'travel-agency-platform'),
        ];
        return $labels[$type] ?? $type;
    }


    private static function template($headline, $intro, $ctx, $status = 'pending', $is_agency = false) {
        $primary  = '#0d9488';
        $bg       = '#f1f5f9';
        $card     = '#ffffff';
        $text     = '#0f172a';
        $muted    = '#64748b';
        $border   = '#e2e8f0';
        $status_color = '#d97706';
        if (in_array($status, ['confirmed', 'completed'], true)) $status_color = '#16a34a';
        if (in_array($status, ['cancelled', 'refunded'], true)) $status_color = '#dc2626';

        $rows = '';
        $rows .= self::row(__('Código', 'travel-agency-platform'), esc_html($ctx['booking_code']));
        $rows .= self::row(__('Servicio', 'travel-agency-platform'), esc_html($ctx['service_name']));
        $rows .= self::row(__('Tipo', 'travel-agency-platform'), esc_html($ctx['service_type']));
        if (empty($ctx['is_tour'])) {
            $rows .= self::row(__('Check-in', 'travel-agency-platform'), esc_html($ctx['check_in']));
            $rows .= self::row(__('Check-out', 'travel-agency-platform'), esc_html($ctx['check_out']));
            $rows .= self::row(__('Noches', 'travel-agency-platform'), (string) $ctx['nights']);
        } else {
            $rows .= self::row(__('Fecha', 'travel-agency-platform'), esc_html($ctx['check_in']));
        }
        $rows .= self::row(__('Huéspedes', 'travel-agency-platform'), sprintf('%d adultos, %d niños', $ctx['adults'], $ctx['children']));
        $rows .= self::row(__('Total', 'travel-agency-platform'), '<strong style="color:' . $primary . '">' . esc_html($ctx['total']) . '</strong>');

        if (!empty($ctx['client'])) {
            $rows .= self::row(__('Cliente', 'travel-agency-platform'), esc_html($ctx['client']));
            if (!empty($ctx['client_email'])) {
                $rows .= self::row(__('Email', 'travel-agency-platform'), esc_html($ctx['client_email']));
            }
        }

        if (!empty($ctx['notes'])) {
            $rows .= self::row(__('Notas', 'travel-agency-platform'), $ctx['notes']);
        }

        $cta = '';
        if ($is_agency) {
            $cta = '<tr><td align="center" style="padding:24px 0 0;"><a href="' . esc_url($ctx['management_url']) . '" style="background-color:' . $primary . ';color:#ffffff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-block;">' . __('Gestionar reserva', 'travel-agency-platform') . '</a></td></tr>';
        } elseif (!empty($ctx['voucher_url'])) {
            $cta = '<tr><td align="center" style="padding:24px 0 0;"><a href="' . esc_url($ctx['voucher_url']) . '" style="background-color:' . $primary . ';color:#ffffff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-block;">' . __('Ver detalle y voucher', 'travel-agency-platform') . '</a></td></tr>';
        }

        return '<!DOCTYPE html><html><body style="margin:0;padding:0;background-color:' . $bg . ';font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:' . $bg . ';padding:32px 16px;">
          <tr><td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:' . $card . ';border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.06);">
              <tr><td style="background-color:' . $primary . ';padding:24px 32px;">
                <div style="color:#ffffff;font-size:22px;font-weight:700;letter-spacing:-0.01em;">Travel Agency</div>
              </td></tr>
              <tr><td style="padding:32px;">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:' . $status_color . ';margin-bottom:8px;">' . ($is_agency ? __('Notificación interna', 'travel-agency-platform') . ' · ' : '') . esc_html($ctx['status']) . ' · ' . esc_html($ctx['payment_status']) . '</div>
                <h1 style="font-size:22px;color:' . $text . ';margin:0 0 8px;line-height:1.3;">' . esc_html($headline) . '</h1>
                <p style="font-size:15px;color:' . $muted . ';line-height:1.6;margin:0 0 24px;">' . $intro . '</p>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid ' . $border . ';border-radius:12px;border-collapse:collapse;">
                  ' . $rows . '
                </table>
                ' . $cta . '
                <p style="font-size:12px;color:' . $muted . ';line-height:1.5;margin:24px 0 0;">' . __('Este es un correo automático. Por favor no respondas a este mensaje.', 'travel-agency-platform') . '</p>
              </td></tr>
              <tr><td style="background-color:' . $bg . ';padding:16px 32px;text-align:center;font-size:12px;color:' . $muted . ';">© ' . gmdate('Y') . ' Travel Agency Platform</td></tr>
            </table>
          </td></tr>
        </table></body></html>';
    }


    private static function row($label, $value) {
        return '<tr>
          <td style="padding:12px 16px;border-bottom:1px solid #eef2f7;font-size:13px;color:#94a3b8;width:35%;background:#f8fafc;">' . $label . '</td>
          <td style="padding:12px 16px;border-bottom:1px solid #eef2f7;font-size:14px;color:#0f172a;">' . $value . '</td>
        </tr>';
    }
}
