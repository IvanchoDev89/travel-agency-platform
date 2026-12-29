<?php
defined('ABSPATH') || exit;

/**
 * Dashboard AJAX handlers: the client actions (cancel booking, favourites,\n * delete review, chat) and the agency back-office actions (booking and payout\n * state). Every handler verifies tap_front_dash_nonce. Split out of\n * TAP_Front_Dash so that class keeps only views and routing.
 */
class TAP_Ajax_Dash {
    public static function ajax_chat_send() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $booking_id = absint($_POST['booking_id'] ?? 0);
        $booking = $booking_id ? TAP_Booking::get_booking($booking_id) : null;
        if (!$booking) {
            wp_send_json_error(['message' => __('Reserva no encontrada.', 'travel-agency-platform')], 404);
        }
        if (!TAP_Booking::user_can_manage_booking($user->ID, $booking)) {
            wp_send_json_error(['message' => __('No tienes permiso sobre esta reserva.', 'travel-agency-platform')], 403);
        }
        // Agency-side only: the client of the booking must not be able to post
        // as the agency or clear the agency's unread badge.
        $my_agency = (int) TAP_Booking::get_agency_for_user($user->ID);
        if (!user_can($user, 'manage_options') && (!$my_agency || $my_agency !== (int) $booking->agency_id)) {
            wp_send_json_error(['message' => __('No tienes permiso sobre esta reserva.', 'travel-agency-platform')], 403);
        }

        $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));
        $agency  = (int) TAP_Booking::get_agency_for_user($user->ID);
        if (!$agency) {
            $agency = (int) $booking->agency_id;
        }
        $name = get_the_title($agency);
        $name = $name ?: __('Agencia', 'travel-agency-platform');

        $result = TAP_Chat::send($booking->id, 'agency', $agency, $name, $message);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }
        TAP_Chat::mark_read($booking->id, 'agency');
        $rows = TAP_Chat::messages($booking->id, 200);
        wp_send_json_success(['row' => TAP_Chat::row_markup(end($rows), 'agency')]);
    }


    public static function ajax_chat_unread() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $agency = (int) TAP_Booking::get_agency_for_user($user->ID);
        wp_send_json_success(['total' => $agency ? TAP_Chat::unread_total_for_agency($agency) : 0]);
    }


    public static function ajax_chat_thread() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $booking_id = absint($_POST['booking_id'] ?? 0);
        $booking = $booking_id ? TAP_Booking::get_booking($booking_id) : null;
        if (!$booking) {
            wp_send_json_error(['message' => __('Reserva no encontrada.', 'travel-agency-platform')], 404);
        }
        if (!TAP_Booking::user_can_manage_booking($user->ID, $booking)) {
            wp_send_json_error(['message' => __('No tienes permiso sobre esta reserva.', 'travel-agency-platform')], 403);
        }
        // Agency-side only (same guard as ajax_chat_send): fetching the thread
        // marks the agency's messages read, so clients must not reach it.
        $my_agency = (int) TAP_Booking::get_agency_for_user($user->ID);
        if (!user_can($user, 'manage_options') && (!$my_agency || $my_agency !== (int) $booking->agency_id)) {
            wp_send_json_error(['message' => __('No tienes permiso sobre esta reserva.', 'travel-agency-platform')], 403);
        }

        TAP_Chat::mark_read($booking->id, 'agency');
        $rows = TAP_Chat::messages($booking->id);
        $html = '';
        foreach ($rows as $m) {
            $html .= TAP_Chat::row_markup($m, 'agency');
        }
        wp_send_json_success([
            'html'    => $html,
            'unread'  => 0,
            'count'   => count($rows),
            'last_id' => $rows ? (int) end($rows)->id : 0,
            'booking' => (int) $booking->id,
        ]);
    }


    public static function ajax_agency_booking() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }

        // Agency gate: admins act on any booking; mapped employees (not just
        // agency admins) may operate their own agency's bookings, matching
        // agency_booking_action() and the bulk handler. mark_paid stays
        // platform-admin only inside that function.
        $uid = get_current_user_id();
        if (!current_user_can('manage_options') && !(int) TAP_Booking::get_agency_for_user($uid)) {
            wp_send_json_error(['message' => __('Sin permiso.', 'travel-agency-platform')], 403);
        }
        $booking_id = absint($_POST['booking_id'] ?? 0);
        $op         = sanitize_key(wp_unslash($_POST['op'] ?? ''));
        if (!$booking_id || !$op) {
            wp_send_json_error(['message' => __('Parámetros inválidos.', 'travel-agency-platform')], 400);
        }
        if (!current_user_can('manage_options')) {
            $booking = TAP_Booking::get_booking($booking_id);
            $caller_agency = TAP_Booking::get_agency_for_user($uid);
            if (!$booking || !$caller_agency || (int) $caller_agency !== (int) $booking->agency_id) {
                wp_send_json_error(['message' => __('Sin permiso sobre esta reserva.', 'travel-agency-platform')], 403);
            }
        }

        $reason = sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''));

        $res = TAP_Booking::agency_booking_action($booking_id, $op, 0, $reason);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 400);
        }
        wp_send_json_success(['message' => __('Reserva actualizada.', 'travel-agency-platform'), 'op' => $op]);
    }


    public static function ajax_agency_bulk_booking() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $user = wp_get_current_user();
        $my_agency = (int) TAP_Booking::get_agency_for_user($user->ID);
        if (!$my_agency) {
            wp_send_json_error(['message' => __('Sin agencia vinculada.', 'travel-agency-platform')], 403);
        }

        $ids = isset($_POST['ids']) ? (array) $_POST['ids'] : [];
        $ids = array_values(array_filter(array_map('absint', $ids)));
        $op  = sanitize_key(wp_unslash($_POST['op'] ?? ''));
        if (!$ids || !in_array($op, ['confirm', 'complete', 'cancel'], true)) {
            wp_send_json_error(['message' => __('Parámetros inválidos.', 'travel-agency-platform')], 400);
        }

        $ok = 0;
$fail = 0;
$errs = [];
        foreach ($ids as $bid) {
            global $wpdb;
            $bk = $wpdb->get_row($wpdb->prepare("SELECT agency_id FROM {$wpdb->prefix}tap_bookings WHERE id = %d", $bid));
            if (!$bk || (int) $bk->agency_id !== $my_agency) {
                ++$fail;
$errs[] = $bid;
continue;
            }
            $res = TAP_Booking::agency_booking_action($bid, $op, 0, '');
            if (is_wp_error($res)) { ++$fail;
} else { ++$ok; }
        }
        wp_send_json_success([
            'message' => sprintf(__('Procesadas: %d OK, %d con error.', 'travel-agency-platform'), $ok, $fail),
            'ok'      => $ok,
            'fail'    => $fail,
        ]);
    }

    public static function ajax_agency_profile_save() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $user = wp_get_current_user();
        $agency_id = (int) TAP_Booking::get_agency_for_user($user->ID);
        if (!$agency_id || !class_exists('TAP_Roles') || !TAP_Roles::is_agency_owner($user, $agency_id)) {
            wp_send_json_error(['message' => __('Sin permiso.', 'travel-agency-platform')], 403);
        }

        // Never overwrite unreadable ciphertext (rotated salts/keys).
        if (class_exists('TAP_Agency_Payouts') && !TAP_Agency_Payouts::payout_details_are_decryptable($agency_id)) {
            wp_send_json_error(['message' => __('No se pudieron leer los datos de cobro actuales. Contacta a soporte antes de guardar cambios.', 'travel-agency-platform')], 500);
        }

        $name      = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        if ('' === $name) {
            wp_send_json_error(['message' => __('El nombre de la agencia es obligatorio.', 'travel-agency-platform')], 400);
        }
        $desc      = sanitize_textarea_field(wp_unslash($_POST['description'] ?? ''));
        $email_raw = trim((string) wp_unslash($_POST['email'] ?? ''));
        $email     = sanitize_email($email_raw);
        if ('' !== $email_raw && !is_email($email)) {
            wp_send_json_error(['message' => __('El email de contacto no es válido.', 'travel-agency-platform')], 400);
        }
        $website_raw = trim((string) wp_unslash($_POST['website'] ?? ''));
        $website     = esc_url_raw($website_raw, ['http', 'https']);
        if ('' !== $website_raw && '' === $website) {
            wp_send_json_error(['message' => __('El sitio web debe ser una URL válida (http o https).', 'travel-agency-platform')], 400);
        }
        $phone     = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        $whatsapp  = sanitize_text_field(wp_unslash($_POST['whatsapp'] ?? ''));
        $address   = sanitize_textarea_field(wp_unslash($_POST['address'] ?? ''));
        $city      = sanitize_text_field(wp_unslash($_POST['city'] ?? ''));
        $country   = sanitize_text_field(wp_unslash($_POST['country'] ?? ''));

        $payout_holder = sanitize_text_field(wp_unslash($_POST['payout_holder'] ?? ''));
        $payout_method = sanitize_key(wp_unslash($_POST['payout_method'] ?? ''));
        $allowed_methods = ['transfer_local', 'transfer_international', 'other', ''];
        if (!in_array($payout_method, $allowed_methods, true)) { $payout_method = ''; }
        $payout_bank = sanitize_text_field(wp_unslash($_POST['payout_bank'] ?? ''));
        $payout_account_type = sanitize_text_field(wp_unslash($_POST['payout_account_type'] ?? ''));
        $payout_account_number = preg_replace('/\s+/', ' ', trim(sanitize_text_field(wp_unslash($_POST['payout_account_number'] ?? ''))));
        $payout_iban = strtoupper(preg_replace('/\s+/', '', sanitize_text_field(wp_unslash($_POST['payout_iban'] ?? ''))));
        $payout_swift = strtoupper(preg_replace('/\s+/', '', sanitize_text_field(wp_unslash($_POST['payout_swift'] ?? ''))));
        $payout_currency = strtoupper(sanitize_text_field(wp_unslash($_POST['payout_currency'] ?? '')));
        $payout_notes = sanitize_textarea_field(wp_unslash($_POST['payout_notes'] ?? ''));

        $payout_account_number = function_exists('mb_substr') ? mb_substr($payout_account_number, 0, 64) : substr($payout_account_number, 0, 64);
        if ('' !== $payout_iban && class_exists('TAP_Agency_Payouts') && !TAP_Agency_Payouts::is_valid_iban($payout_iban)) {
            wp_send_json_error(['message' => __('El IBAN no es válido. Revisa los dígitos o déjalo vacío si no aplica.', 'travel-agency-platform')], 400);
        }
        if ('' !== $payout_swift && class_exists('TAP_Agency_Payouts') && !TAP_Agency_Payouts::is_valid_swift($payout_swift)) {
            wp_send_json_error(['message' => __('El código SWIFT/BIC no es válido (8 u 11 caracteres).', 'travel-agency-platform')], 400);
        }
        if ('' !== $payout_currency && class_exists('TAP_Agency_Payouts') && !TAP_Agency_Payouts::is_valid_currency($payout_currency)) {
            wp_send_json_error(['message' => __('La moneda debe ser un código de 3 letras (ej: USD, CRC).', 'travel-agency-platform')], 400);
        }

        $payout_details = [
            'holder'         => $payout_holder,
            'method'         => $payout_method,
            'bank'           => $payout_bank,
            'account_type'   => $payout_account_type,
            'account_number' => $payout_account_number,
            'iban'           => $payout_iban,
            'swift'          => $payout_swift,
            'currency'       => $payout_currency,
            'notes'          => $payout_notes,
        ];
        $payout_before = class_exists('TAP_Agency_Payouts') ? TAP_Agency_Payouts::payout_details($agency_id) : [];
        $payout_meta = [];
        if (class_exists('TAP_Agency_Payouts')) {
            $payout_meta = TAP_Agency_Payouts::encrypted_payout_meta($payout_details);
            if (is_wp_error($payout_meta)) {
                wp_send_json_error(['message' => $payout_meta->get_error_message()], 500);
            }
        }

        $updated = wp_update_post(['ID' => $agency_id, 'post_title' => $name, 'post_content' => $desc], true);
        if (is_wp_error($updated)) {
            wp_send_json_error(['message' => __('No se pudo guardar el perfil.', 'travel-agency-platform')], 500);
        }

        $metas = [
            '_tap_agency_email'    => $email,
            '_tap_agency_phone'    => $phone,
            '_tap_agency_whatsapp' => $whatsapp,
            '_tap_agency_website'  => $website,
            '_tap_agency_address'  => $address,
            '_tap_agency_city'     => $city,
            '_tap_agency_country'  => $country,
        ];
        foreach ($metas as $k => $v) {
            update_post_meta($agency_id, $k, $v);
        }
        foreach ($payout_meta as $k => $v) {
            update_post_meta($agency_id, $k, $v);
        }

        // Sync tap_agencies table using the agency owner's user id.
        global $wpdb;
        $owner_id = (int) get_post_meta($agency_id, '_tap_agency_user_id', true);
        $wpdb->update("{$wpdb->prefix}tap_agencies", [
            'name'    => $name ?: null,
            'email'   => $email,
            'phone'   => $phone,
            'whatsapp'=> $whatsapp,
            'website' => $website,
            'address' => $address,
            'city'    => $city,
            'country' => $country,
        ], ['user_id' => $owner_id ?: (int) $user->ID]);

        if (class_exists('TAP_Audit_Log')) {
            TAP_Audit_Log::log('agency_profile_updated', 'agency', $agency_id, null, $agency_id, $user->ID);
            if ($payout_before !== $payout_details) {
                TAP_Audit_Log::log('agency_payout_details_updated', 'agency', $agency_id, 'Datos de cobro actualizados', $agency_id, $user->ID);
            }
        }

        wp_send_json_success(['message' => __('Perfil actualizado.', 'travel-agency-platform')]);
    }

    public static function ajax_delete_review() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }

        $review_id = absint($_POST['review_id'] ?? 0);
        if (!$review_id) {
            wp_send_json_error(['message' => __('ID inválido.', 'travel-agency-platform')], 400);
        }

        global $wpdb;
        $review = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_reviews WHERE id = %d AND user_id = %d",
            $review_id,
            get_current_user_id()
        ));

        if (!$review) {
            wp_send_json_error(['message' => __('Reseña no encontrada.', 'travel-agency-platform')], 404);
        }

        if (class_exists('TAP_Community')) {
            TAP_Community::on_review_status_changed((int) $review_id, false);
        }
        $wpdb->delete(
            "{$wpdb->prefix}tap_reviews",
            ['id' => $review_id],
            ['%d']
        );

        wp_send_json_success(['message' => __('Reseña eliminada.', 'travel-agency-platform')]);
    }


    public static function ajax_toggle_favorite() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }

        $post_id = absint($_POST['post_id'] ?? 0);
        if (!$post_id || !get_post($post_id)) {
            wp_send_json_error(['message' => __('ID inválido.', 'travel-agency-platform')], 400);
        }

        $user_id    = get_current_user_id();
        $favorites  = get_user_meta($user_id, 'tap_favorites', true);
        $favorites  = is_array($favorites) ? $favorites : [];
        $key = array_search($post_id, $favorites, true);

        if ($key !== false) {
            unset($favorites[$key]);
            $action = 'removed';
        } else {
            $favorites[] = $post_id;
            $action = 'added';
        }

        update_user_meta($user_id, 'tap_favorites', array_values($favorites));

        wp_send_json_success(['action' => $action]);
    }


    public static function ajax_cancel_booking() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }

        $booking_id = absint($_POST['booking_id'] ?? 0);
        if (!$booking_id) {
            wp_send_json_error(['message' => __('ID inválido.', 'travel-agency-platform')], 400);
        }

        // Full cancellation pipeline: ownership guard, policy penalty, real
        // refund when the client already paid, and commission voiding.
        $result = TAP_Booking::client_cancel_request($booking_id, get_current_user_id());

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        wp_send_json_success(['message' => __('Reserva cancelada.', 'travel-agency-platform')]);
    }

    /* ── agency team (employee ↔ agency mapping) ────────────────────── */

    /**
     * Add an existing WP user to the agency staff: grants the
     * tap_agency_employee role and stores `_tap_agency_id` on the user.
     * Core is testable: returns TRUE or a WP_Error, never dies.
     */
    public static function team_add($agency_id, $email) {
        $agency_id = (int) $agency_id;
        if (!$agency_id || 'tap_agency' !== get_post_type($agency_id)) {
            return new WP_Error('bad_agency', __('Agencia no encontrada.', 'travel-agency-platform'));
        }
        $email = sanitize_email($email);
        if (!$email || !is_email($email)) {
            return new WP_Error('bad_email', __('Introduce un email válido.', 'travel-agency-platform'));
        }
        $user = get_user_by('email', $email);
        if (!$user) {
            return new WP_Error('unknown_user', __('No existe ningún usuario con ese email. Debe registrarse primero.', 'travel-agency-platform'));
        }
        if (user_can($user, 'manage_options')) {
            return new WP_Error('is_admin', __('No puedes agregar usuarios administradores de la plataforma.', 'travel-agency-platform'));
        }
        $current = (int) TAP_Booking::get_agency_for_user($user->ID);
        if ($current === $agency_id) {
            // Already linked (owner or staff): idempotent success.
            return true;
        }
        if ($current) {
            return new WP_Error('other_agency', __('Este usuario ya pertenece a otra agencia.', 'travel-agency-platform'));
        }
        $user->add_role('tap_agency_employee');
        update_user_meta($user->ID, '_tap_agency_id', $agency_id);
        return true;
    }

    /**
     * Remove a staff member from the agency: clears `_tap_agency_id` and the
     * employee role. Only actual staff (by meta) can be removed, so the
     * agency owner is never affected. Core is testable: TRUE or WP_Error.
     */
    public static function team_remove($agency_id, $user_id) {
        $agency_id = (int) $agency_id;
        $user_id   = (int) $user_id;
        if (!$agency_id || !$user_id) {
            return new WP_Error('bad_args', __('Parámetros inválidos.', 'travel-agency-platform'));
        }
        // Meta-based guard: the owner maps through the agency post, not this
        // meta, so removing "the owner" is a no-op error by design.
        if ((int) get_user_meta($user_id, '_tap_agency_id', true) !== $agency_id) {
            return new WP_Error('not_staff', __('Este usuario no pertenece a tu equipo.', 'travel-agency-platform'));
        }
        delete_user_meta($user_id, '_tap_agency_id');
        $user = get_userdata($user_id);
        if ($user) {
            $user->remove_role('tap_agency_employee');
        }
        return true;
    }

    public static function ajax_team_add() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $user = wp_get_current_user();
        if (!TAP_Roles::is_agency_admin($user)) {
            wp_send_json_error(['message' => __('Solo el administrador de la agencia gestiona el equipo.', 'travel-agency-platform')], 403);
        }
        $agency = TAP_Booking::get_agency_for_user($user->ID);
        if (!$agency) {
            wp_send_json_error(['message' => __('No tienes una agencia vinculada.', 'travel-agency-platform')], 400);
        }
        $email = sanitize_text_field(wp_unslash($_POST['email'] ?? ''));
        $res   = self::team_add($agency, $email);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 400);
        }
        wp_send_json_success(['message' => __('Empleado agregado al equipo.', 'travel-agency-platform')]);
    }

    public static function ajax_team_remove() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $user = wp_get_current_user();
        if (!TAP_Roles::is_agency_admin($user)) {
            wp_send_json_error(['message' => __('Solo el administrador de la agencia gestiona el equipo.', 'travel-agency-platform')], 403);
        }
        $agency = TAP_Booking::get_agency_for_user($user->ID);
        if (!$agency) {
            wp_send_json_error(['message' => __('No tienes una agencia vinculada.', 'travel-agency-platform')], 400);
        }
        $target = absint($_POST['user_id'] ?? 0);
        $res    = self::team_remove($agency, $target);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 400);
        }
        wp_send_json_success(['message' => __('Empleado quitado del equipo.', 'travel-agency-platform')]);
    }

    public static function ajax_client_profile_save() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $user = wp_get_current_user();
        $name  = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $current = (string) ($_POST['current_password'] ?? '');
        $pass    = (string) ($_POST['password'] ?? '');
        $pass2   = (string) ($_POST['password2'] ?? '');

        if ('' === $name) {
            wp_send_json_error(['message' => __('El nombre es obligatorio.', 'travel-agency-platform')]);
        }
        if (!is_email($email)) {
            wp_send_json_error(['message' => __('Correo electrónico inválido.', 'travel-agency-platform')]);
        }
        // Email uniqueness check (excluding the current user).
        $existing = get_user_by('email', $email);
        if ($existing && (int) $existing->ID !== (int) $user->ID) {
            wp_send_json_error(['message' => __('Ese correo ya está en uso.', 'travel-agency-platform')]);
        }

        $update = ['ID' => $user->ID];
        if ($name !== $user->display_name) {
            $update['display_name'] = $name;
            $update['first_name']   = $name;
        }
        if ($email !== $user->user_email) {
            $update['user_email'] = $email;
        }
        if ('' !== $pass) {
            if ('' === $current) {
                wp_send_json_error(['message' => __('Indica tu contraseña actual para cambiarla.', 'travel-agency-platform')]);
            }
            if (!wp_check_password($current, $user->user_pass, $user->ID)) {
                wp_send_json_error(['message' => __('La contraseña actual no es correcta.', 'travel-agency-platform')]);
            }
            if (strlen($pass) < 8) {
                wp_send_json_error(['message' => __('La contraseña debe tener al menos 8 caracteres.', 'travel-agency-platform')]);
            }
            if ($pass !== $pass2) {
                wp_send_json_error(['message' => __('Las contraseñas no coinciden.', 'travel-agency-platform')]);
            }
            $update['user_pass'] = $pass;
        }

        $res = wp_update_user($update);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }

        wp_send_json_success(['message' => __('Perfil actualizado.', 'travel-agency-platform')]);
    }

    public static function ajax_client_chat_thread() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $booking_id = absint($_POST['booking_id'] ?? 0);
        $booking = $booking_id ? TAP_Booking::get_booking($booking_id) : null;
        if (!$booking) {
            wp_send_json_error(['message' => __('Reserva no encontrada.', 'travel-agency-platform')], 404);
        }
        if (class_exists('TAP_Ajax') && TAP_Ajax::caller_is_agency_member($user->ID)) {
            wp_send_json_error(['message' => __('Usa el panel de la agencia para responder en el chat.', 'travel-agency-platform')], 403);
        }
        list($ok, $name) = TAP_Chat::can_client_chat($booking, $user->ID);
        if (!$ok) {
            wp_send_json_error(['message' => __('No tienes permiso sobre esta reserva.', 'travel-agency-platform')], 403);
        }

        TAP_Chat::mark_read($booking->id, 'client');
        $rows = TAP_Chat::messages($booking->id);
        $html = '';
        foreach ($rows as $m) {
            $html .= TAP_Chat::row_markup($m, 'client');
        }
        wp_send_json_success([
            'html'    => $html,
            'unread'  => 0,
            'count'   => count($rows),
            'last_id' => $rows ? (int) end($rows)->id : 0,
            'booking' => (int) $booking->id,
        ]);
    }

    public static function ajax_client_chat_send() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $booking_id = absint($_POST['booking_id'] ?? 0);
        $booking = $booking_id ? TAP_Booking::get_booking($booking_id) : null;
        if (!$booking) {
            wp_send_json_error(['message' => __('Reserva no encontrada.', 'travel-agency-platform')], 404);
        }
        if (class_exists('TAP_Ajax') && TAP_Ajax::caller_is_agency_member($user->ID)) {
            wp_send_json_error(['message' => __('Usa el panel de la agencia para responder en el chat.', 'travel-agency-platform')], 403);
        }
        list($ok, $name) = TAP_Chat::can_client_chat($booking, $user->ID);
        if (!$ok) {
            wp_send_json_error(['message' => __('No tienes permiso sobre esta reserva.', 'travel-agency-platform')], 403);
        }

        $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));
        if ('' === $name) {
            $name = $user->display_name ?: __('Huésped', 'travel-agency-platform');
        }
        $result = TAP_Chat::send($booking->id, 'client', $user->ID, $name, $message);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }
        TAP_Chat::mark_read($booking->id, 'client');
        $rows = TAP_Chat::messages($booking->id, 200);
        wp_send_json_success(['row' => TAP_Chat::row_markup(end($rows), 'client')]);
    }

    public static function ajax_calendar_download() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        $code = sanitize_text_field(wp_unslash($_GET['code'] ?? ($_POST['code'] ?? '')));
        if ('' === $code) {
            wp_die(__('Código inválido.', 'travel-agency-platform'));
        }
        global $wpdb;
        $booking = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_bookings WHERE booking_code = %s",
            $code
        ));
        if (!$booking) {
            wp_die(__('Reserva no encontrada.', 'travel-agency-platform'));
        }
        $uid = get_current_user_id();
        $can = false;
        if ($uid) {
            if ((int) $booking->client_id === $uid) $can = true;
            if (user_can($uid, 'manage_options')) $can = true;
            if (!$can && $booking->agency_id) {
                $agency = TAP_Booking::get_agency_for_user($uid);
                if ($agency && (int) $agency === (int) $booking->agency_id) $can = true;
            }
        } else {
            $email = sanitize_email(wp_unslash($_GET['email'] ?? ($_POST['email'] ?? '')));
            if ((int) $booking->client_id === 0 && $email !== '' && strcasecmp($email, (string) $booking->guest_email) === 0) {
                $can = true;
            }
        }
        if (!$can) {
            wp_die(__('Sin permiso.', 'travel-agency-platform'), '', 403);
        }

        $ics = TAP_Emails_Send::calendar_ics($booking);
        $filename = 'reserva-' . preg_replace('/[^A-Za-z0-9_-]/', '', $booking->booking_code) . '.ics';
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($ics));
        echo $ics;
        exit;
    }


    /** Global search for the command palette. Scoped to the caller's own data. */
    public static function ajax_global_search() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $q = sanitize_text_field(wp_unslash($_POST['q'] ?? ''));
        if (function_exists('mb_strlen') && mb_strlen($q) < 2) { wp_send_json_success(['items' => []]); }
        elseif (strlen($q) < 2) { wp_send_json_success(['items' => []]); }

        global $wpdb;
        $uid = get_current_user_id();
        $agency = (int) TAP_Booking::get_agency_for_user($uid);
        $is_admin_only = current_user_can('manage_options') && !$agency;
        $like = '%' . $wpdb->esc_like($q) . '%';
        $items = [];

        $where = 'WHERE (booking_code LIKE %s OR guest_name LIKE %s OR guest_email LIKE %s)';
        $params = [$like, $like, $like];
        if ($agency) {
            $where .= ' AND agency_id = %d';
            $params[] = $agency;
        } elseif (!$is_admin_only) {
            $where .= ' AND client_id = %d';
            $params[] = $uid;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, booking_code, guest_name FROM {$wpdb->prefix}tap_bookings
             {$where} ORDER BY id DESC LIMIT 6",
            $params
        ));
        foreach ((array) $rows as $row) {
            $items[] = [
                'kind'  => __('Reserva', 'travel-agency-platform'),
                'label' => (string) $row->booking_code . ' · ' . (string) ($row->guest_name ?? ''),
                'url'   => home_url('/booking-detail/?code=' . rawurlencode((string) $row->booking_code)),
            ];
        }

        if ($agency && post_type_exists('tap_tour')) {
            $meta_key = TAP_Post_Types::agency_meta_key('tap_tour');
            $posts = get_posts([
                'post_type'      => ['tap_tour', 'tap_accommodation', 'tap_experience'],
                'post_status'    => 'publish',
                's'              => $q,
                'posts_per_page' => 6,
                'meta_query'     => [['key' => $meta_key, 'value' => (string) $agency]],
            ]);
            foreach ($posts as $post) {
                $items[] = [
                    'kind'  => __('Listado', 'travel-agency-platform'),
                    'label' => get_the_title($post),
                    'url'   => add_query_arg('seccion', 'bo-listings', home_url('/mi-cuenta/')),
                ];
            }
        }

        wp_send_json_success(['items' => $items]);
    }

    /* ── Social / community (public profile + follows) ─────────────── */

    public static function ajax_social_profile_save() {
        check_ajax_referer('tap_social_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        if (!class_exists('TAP_Social_Profiles')) {
            wp_send_json_error(['message' => __('Módulo no disponible.', 'travel-agency-platform')], 500);
        }
        $res = TAP_Social_Profiles::save_settings((int) $user->ID, [
            'enabled' => !empty($_POST['public_profile']),
            'slug'    => sanitize_title(wp_unslash($_POST['public_slug'] ?? '')),
            'city'    => sanitize_text_field(wp_unslash($_POST['public_city'] ?? '')),
            'bio'     => sanitize_textarea_field(wp_unslash($_POST['public_bio'] ?? '')),
        ]);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 400);
        }
        $message = __('Perfil público actualizado.', 'travel-agency-platform');
        if (!empty($res['points_awarded'])) {
            $message .= ' ' . sprintf(/* translators: %d: puntos obtenidos */ __('Ganaste %d puntos.', 'travel-agency-platform'), (int) $res['points_awarded']);
        }
        wp_send_json_success([
            'message'        => $message,
            'enabled'        => (bool) $res['enabled'],
            'slug'           => (string) $res['slug'],
            'url'            => (string) $res['url'],
            'points_awarded' => (int) ($res['points_awarded'] ?? 0),
        ]);
    }

    public static function ajax_follow_toggle() {
        check_ajax_referer('tap_social_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        if (!class_exists('TAP_Follows')) {
            wp_send_json_error(['message' => __('Módulo no disponible.', 'travel-agency-platform')], 500);
        }
        if (TAP_Rate_Limit::too_many('social_follow', 60, 60)) {
            wp_send_json_error(['message' => __('Demasiadas acciones. Espera un minuto e inténtalo de nuevo.', 'travel-agency-platform')], 429);
        }
        $type   = sanitize_key(wp_unslash($_POST['target_type'] ?? ''));
        $target = absint($_POST['target_id'] ?? 0);
        $res    = TAP_Follows::toggle((int) $user->ID, $type, $target);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 400);
        }
        wp_send_json_success([
            'following' => !empty($res['following']),
            'followers' => (int) ($res['followers'] ?? 0),
        ]);
    }

    public static function ajax_social_avatar_upload() {
        check_ajax_referer('tap_social_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        if (TAP_Rate_Limit::too_many('social_avatar', 10, HOUR_IN_SECONDS, 'u' . (int) $user->ID)) {
            wp_send_json_error(['message' => __('Demasiadas acciones. Espera un minuto e inténtalo de nuevo.', 'travel-agency-platform')], 429);
        }
        if (empty($_FILES['avatar'])) {
            wp_send_json_error(['message' => __('Selecciona una imagen.', 'travel-agency-platform')], 400);
        }
        if (!class_exists('TAP_Social_Profiles')) {
            wp_send_json_error(['message' => __('Módulo no disponible.', 'travel-agency-platform')], 500);
        }
        $res = TAP_Social_Profiles::save_avatar_upload((int) $user->ID, $_FILES['avatar']); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated inside save_avatar_upload().
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 400);
        }
        wp_send_json_success([
            'message' => __('Foto actualizada.', 'travel-agency-platform'),
            'url'     => (string) $res['url'],
            'id'      => (int) $res['id'],
        ]);
    }

    public static function ajax_social_avatar_remove() {
        check_ajax_referer('tap_social_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        $res = TAP_Social_Profiles::remove_avatar((int) $user->ID);
        wp_send_json_success([
            'message' => __('Foto eliminada.', 'travel-agency-platform'),
            'url'     => (string) ($res['url'] ?? ''),
        ]);
    }

    public static function ajax_block_toggle() {
        check_ajax_referer('tap_social_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        if (TAP_Rate_Limit::too_many('social_block', 30, 60)) {
            wp_send_json_error(['message' => __('Demasiadas acciones. Espera un minuto e inténtalo de nuevo.', 'travel-agency-platform')], 429);
        }
        $target = absint($_POST['target_id'] ?? 0);
        if ($target === (int) $user->ID) {
            wp_send_json_error(['message' => __('No puedes bloquearte a ti mismo.', 'travel-agency-platform')], 400);
        }
        if (TAP_Social_Profiles::is_blocked((int) $user->ID, $target)) {
            TAP_Social_Profiles::unblock((int) $user->ID, $target);
            wp_send_json_success(['blocked' => false, 'message' => __('Usuario desbloqueado.', 'travel-agency-platform')]);
        }
        $res = TAP_Social_Profiles::block((int) $user->ID, $target);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 400);
        }
        wp_send_json_success(['blocked' => true, 'message' => __('Usuario bloqueado.', 'travel-agency-platform')]);
    }

    public static function ajax_report_profile() {
        check_ajax_referer('tap_social_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        if (TAP_Rate_Limit::too_many('social_report', 10, HOUR_IN_SECONDS, 'u' . (int) $user->ID)) {
            wp_send_json_error(['message' => __('Demasiados reportes. Intenta más tarde.', 'travel-agency-platform')], 429);
        }
        $target = absint($_POST['target_id'] ?? 0);
        $reason = sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''));
        $res = TAP_Social_Profiles::report((int) $user->ID, $target, $reason);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 400);
        }
        wp_send_json_success(['message' => __('Reporte enviado. Gracias por avisarnos.', 'travel-agency-platform'), 'id' => (int) $res]);
    }
}
