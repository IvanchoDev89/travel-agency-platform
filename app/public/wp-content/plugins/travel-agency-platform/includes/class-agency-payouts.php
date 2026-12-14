<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
defined('ABSPATH') || exit;

/**
 * Agency net-earnings payout requests.
 *
 * Commission_amount is what the agency pays the platform, so the agency's
 * receivable is the booking total minus refunds, platform fee and commission.
 * Requests are server-computed and never double-count.
 */
class TAP_Agency_Payouts {

    public static function init() {
        add_action('admin_post_tap_agency_payout_request', [__CLASS__, 'handle_request']);
        add_action('admin_post_tap_agency_payout_status', [__CLASS__, 'handle_status']);
        add_action('admin_menu', [__CLASS__, 'add_page'], 37);
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_agency_payouts';
    }

    public static function add_page() {
        add_submenu_page(
            'travel-platform',
            __('Liquidaciones de agencias', 'travel-agency-platform'),
            __('Liquidaciones de agencias', 'travel-agency-platform'),
            'tap_manage_commissions',
            'tap-agency-payouts',
            [__CLASS__, 'admin_page']
        );
    }

    /** Bank/payout details stored on the agency profile. */
    public static function payout_details($agency_id) {
        $agency_id = (int) $agency_id;
        return [
            'holder'         => (string) get_post_meta($agency_id, '_tap_payout_holder', true),
            'method'         => (string) get_post_meta($agency_id, '_tap_payout_method', true),
            'bank'           => (string) get_post_meta($agency_id, '_tap_payout_bank', true),
            'account_type'   => (string) get_post_meta($agency_id, '_tap_payout_account_type', true),
            'account_number' => (string) get_post_meta($agency_id, '_tap_payout_account_number', true),
            'iban'           => (string) get_post_meta($agency_id, '_tap_payout_iban', true),
            'swift'          => (string) get_post_meta($agency_id, '_tap_payout_swift', true),
            'currency'       => (string) get_post_meta($agency_id, '_tap_payout_currency', true),
            'notes'          => (string) get_post_meta($agency_id, '_tap_payout_notes', true),
        ];
    }

    /** Whether the agency has the minimum payout details to receive a transfer. */
    public static function has_payout_details($agency_id) {
        $d = self::payout_details($agency_id);
        $has_holder = '' !== trim((string) $d['holder']);
        $has_destination = '' !== trim((string) $d['account_number']) || '' !== trim((string) $d['iban']);
        $has_bank_or_method = '' !== trim((string) $d['bank']) || '' !== trim((string) $d['method']);
        return $has_holder && $has_destination && $has_bank_or_method;
    }

    public static function payout_method_label($method) {
        $map = [
            'transfer_local'         => __('Transferencia local', 'travel-agency-platform'),
            'transfer_international' => __('Transferencia internacional', 'travel-agency-platform'),
            'other'                  => __('Otro (acordado)', 'travel-agency-platform'),
        ];
        return $map[$method] ?? $method;
    }

    /** Gross, fee, commission, net, already paid and available for an agency. */
    public static function earnings($agency_id) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT
                COALESCE(SUM(total_amount - COALESCE(refund_amount,0) - COALESCE(insurance_premium,0)),0) gross,
                COALESCE(SUM(COALESCE(booking_fee,0)),0) fees,
                COALESCE(SUM(" . TAP_Booking_Stats::commission_case() . "),0) commission
             FROM {$wpdb->prefix}tap_bookings
             WHERE agency_id = %d AND payment_status = 'paid'
               AND status NOT IN ('cancelled','refunded')",
            (int) $agency_id
        ));
        $gross = (float) ($row->gross ?? 0);
        $fees = (float) ($row->fees ?? 0);
        $commission = (float) ($row->commission ?? 0);
        $net = round($gross - $fees - $commission, 2);
        $paid = (float) $wpdb->get_var($wpdb->prepare(
            'SELECT COALESCE(SUM(amount),0) FROM ' . self::table() . ' WHERE agency_id = %d AND status = "completed"',
            (int) $agency_id
        ));
        $pending = (float) $wpdb->get_var($wpdb->prepare(
            'SELECT COALESCE(SUM(amount),0) FROM ' . self::table() . ' WHERE agency_id = %d AND status = "pending"',
            (int) $agency_id
        ));
        return [
            'gross' => round($gross, 2),
            'fees' => round($fees, 2),
            'commission' => round($commission, 2),
            'net' => $net,
            'paid' => round($paid, 2),
            'pending' => round($pending, 2),
            'available' => round(max(0, $net - $paid - $pending), 2),
        ];
    }

    public static function requests($agency_id, $limit = 20) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . self::table() . ' WHERE agency_id = %d ORDER BY requested_at DESC LIMIT %d',
            (int) $agency_id,
            max(1, (int) $limit)
        )) ?: [];
    }

    /** Create a request for the full available balance. */
    public static function request($agency_id, $user_id = 0) {
        global $wpdb;
        $agency_id = (int) $agency_id;
        $agency = get_post($agency_id);
        if (!$agency || 'tap_agency' !== $agency->post_type) {
            return new WP_Error('invalid_agency', __('Agencia no válida.', 'travel-agency-platform'));
        }
        if ($user_id) {
            $linked = (int) TAP_Booking::get_agency_for_user($user_id);
            if ($linked !== $agency_id) {
                return new WP_Error('forbidden', __('No tienes permiso sobre esta agencia.', 'travel-agency-platform'));
            }
        }
        if (!self::has_payout_details($agency_id)) {
            return new WP_Error('missing_payout_details', __('Completa tus datos de cobro en Perfil de la agencia antes de solicitar una liquidación.', 'travel-agency-platform'));
        }
        // Two simultaneous requests must never grant the same balance twice.
        $lock = TAP_Payouts::acquire_lock('agency_payout', $agency_id);
        if ('' === $lock) {
            return new WP_Error('busy', __('Otra liquidación está en curso. Inténtalo de nuevo.', 'travel-agency-platform'));
        }
        // Re-read the balance INSIDE the lock; it may have changed between the
        // request arriving and acquiring the lock.
        $earnings = self::earnings($agency_id);
        if ($earnings['available'] <= 0) {
            TAP_Payouts::release_lock($lock);
            return new WP_Error('nothing_to_pay', __('No hay saldo disponible para liquidar.', 'travel-agency-platform'));
        }
        $wpdb->insert(self::table(), [
            'agency_id' => $agency_id,
            'amount' => $earnings['available'],
            'status' => 'pending',
        ]);
        $payout_id = (int) $wpdb->insert_id;
        TAP_Payouts::release_lock($lock);
        return $payout_id;
    }

    public static function handle_request() {
        if (!is_user_logged_in()) { wp_die(esc_html__('Debes iniciar sesión.', 'travel-agency-platform'), '', ['response' => 403]); }
        $id = absint($_POST['agency_id'] ?? 0);
        check_admin_referer('tap_agency_payout_' . $id, 'tap_agency_nonce');
        $res = self::request($id, get_current_user_id());
        $back = wp_get_referer() ?: home_url('/mi-cuenta/');
        if (is_wp_error($res)) { $back = add_query_arg('payout_error', $res->get_error_code(), $back); }
        else { $back = add_query_arg('payout_ok', '1', $back); }
        wp_safe_redirect($back);
        exit;
    }

    public static function handle_status() {
        if (!current_user_can('tap_manage_commissions')) { wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform')); }
        $id = absint($_POST['payout_id'] ?? 0);
        check_admin_referer('tap_agency_payout_status_' . $id);
        $status = sanitize_key(wp_unslash($_POST['payout_status'] ?? ''));
        $note = sanitize_text_field(wp_unslash($_POST['note'] ?? ''));
        if ('completed' === $status) { $res = self::complete($id); }
        elseif ('cancelled' === $status) { $res = self::cancel($id); }
        elseif ('failed' === $status) { $res = self::fail($id, $note); }
        else { $res = new WP_Error('invalid_status', __('Estado no válido.', 'travel-agency-platform')); }
        $args = ['page' => 'tap-agency-payouts'];
        $args[is_wp_error($res) ? 'payout_error' : 'updated'] = is_wp_error($res) ? $res->get_error_code() : '1';
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    /** Atomically complete a pending request, capping it to the balance that
     * really exists at transfer time (bookings may have been refunded since). */
    public static function complete($payout_id) {
        global $wpdb;
        $payout_id = (int) $payout_id;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . self::table() . ' WHERE id = %d AND status = "pending"', $payout_id
        ));
        if (!$row) {
            return new WP_Error('invalid_payout', __('La liquidación no está pendiente.', 'travel-agency-platform'));
        }
        $earnings = self::earnings((int) $row->agency_id);
        $entitlement = round((float) $earnings['net'] - (float) $earnings['paid'], 2);
        $capped = min(round((float) $row->amount, 2), $entitlement);
        if ($capped <= 0) {
            return new WP_Error('no_balance', __('Ya no hay saldo para esta liquidación; cancélala y vuelve a solicitarla.', 'travel-agency-platform'));
        }
        if (!TAP_Payouts::transition($payout_id, ['pending'], 'completed', self::table())) {
            return new WP_Error('conflict', __('La liquidación cambió mientras se procesaba.', 'travel-agency-platform'));
        }
        $note = (string) ($row->note ?? '');
        if ($capped < (float) $row->amount - 0.005) {
            $note .= ($note ? ' | ' : '') . sprintf(
                /* translators: %s: importe ajustado */
                __('Importe ajustado a %s por reembolsos posteriores.', 'travel-agency-platform'),
                TAP_Currency::fmt($capped, null, (string) ($row->currency ?? null))
            );
        }
        $wpdb->update(self::table(), [
            'amount'  => $capped,
            'note'    => $note,
            'paid_at' => current_time('mysql'),
        ], ['id' => $payout_id]);
        do_action('tap_agency_payout_completed', $payout_id, $capped);
        return true;
    }

    public static function cancel($payout_id) {
        if (!TAP_Payouts::transition((int) $payout_id, ['pending'], 'cancelled', self::table())) {
            return new WP_Error('invalid_payout', __('La liquidación no está pendiente.', 'travel-agency-platform'));
        }
        // The available balance is computed net of pending rows, so simply
        // leaving the pending state makes the amount available again.
        do_action('tap_agency_payout_cancelled', (int) $payout_id);
        return true;
    }

    public static function fail($payout_id, $note = '') {
        global $wpdb;
        $payout_id = (int) $payout_id;
        if (!TAP_Payouts::transition($payout_id, ['pending'], 'failed', self::table())) {
            return new WP_Error('invalid_payout', __('La liquidación no está pendiente.', 'travel-agency-platform'));
        }
        $row = $wpdb->get_row($wpdb->prepare('SELECT note FROM ' . self::table() . ' WHERE id = %d', $payout_id));
        $note = trim((string) $note) !== '' ? sanitize_text_field($note) : __('Transferencia no completada.', 'travel-agency-platform');
        $wpdb->update(self::table(), [
            'note' => ($row && $row->note) ? $row->note . ' | ' . $note : $note,
        ], ['id' => $payout_id]);
        do_action('tap_agency_payout_failed', $payout_id);
        return true;
    }

    public static function admin_page() {
        if (!current_user_can('tap_manage_commissions')) { wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform')); }
        global $wpdb;
        $pending = $wpdb->get_results(
            'SELECT p.*, a.post_title agency_name FROM ' . self::table() . ' p
             LEFT JOIN ' . $wpdb->posts . ' a ON a.ID = p.agency_id
             WHERE p.status = "pending" ORDER BY p.requested_at DESC LIMIT 50'
        );
        echo '<div class="wrap"><h1>' . esc_html__('Liquidaciones de agencias', 'travel-agency-platform') . '</h1>';
        echo '<p class="description">' . esc_html__('Revisa los datos de cobro de la agencia, realiza la transferencia fuera de la plataforma y luego marca la solicitud como pagada con una referencia.', 'travel-agency-platform') . '</p>';
        echo '<table class="wp-list-table widefat fixed striped" style="margin-top:12px;"><thead><tr>'
            . '<th>' . esc_html__('Agencia', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Monto', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Fecha', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Datos de cobro', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Acciones', 'travel-agency-platform') . '</th></tr></thead><tbody>';
        foreach ((array) $pending as $p) {
            $d = self::payout_details((int) $p->agency_id);
            $has = self::has_payout_details((int) $p->agency_id);
            echo '<tr><td><strong>' . esc_html($p->agency_name ?: ('#' . (int) $p->agency_id)) . '</strong><br><small>ID ' . (int) $p->agency_id . '</small></td><td>'
                . esc_html(TAP_Currency::fmt((float) $p->amount)) . '</td><td>'
                . esc_html(substr((string) $p->requested_at, 0, 10)) . '</td><td>';
            if (!$has) {
                echo '<span style="color:#b91c1c;font-weight:600;">' . esc_html__('Datos incompletos', 'travel-agency-platform') . '</span><br>';
            }
            $lines = [];
            if ('' !== trim($d['holder'])) { $lines[] = '<strong>' . esc_html__('Titular:', 'travel-agency-platform') . '</strong> ' . esc_html($d['holder']); }
            if ('' !== trim($d['method'])) { $lines[] = '<strong>' . esc_html__('Método:', 'travel-agency-platform') . '</strong> ' . esc_html(self::payout_method_label($d['method'])); }
            if ('' !== trim($d['bank'])) { $lines[] = '<strong>' . esc_html__('Banco:', 'travel-agency-platform') . '</strong> ' . esc_html($d['bank']); }
            if ('' !== trim($d['account_type'])) { $lines[] = '<strong>' . esc_html__('Tipo:', 'travel-agency-platform') . '</strong> ' . esc_html($d['account_type']); }
            if ('' !== trim($d['account_number'])) { $lines[] = '<strong>' . esc_html__('Cuenta:', 'travel-agency-platform') . '</strong> ' . esc_html($d['account_number']); }
            if ('' !== trim($d['iban'])) { $lines[] = '<strong>IBAN:</strong> ' . esc_html($d['iban']); }
            if ('' !== trim($d['swift'])) { $lines[] = '<strong>SWIFT/BIC:</strong> ' . esc_html($d['swift']); }
            if ('' !== trim($d['currency'])) { $lines[] = '<strong>' . esc_html__('Moneda:', 'travel-agency-platform') . '</strong> ' . esc_html($d['currency']); }
            if ('' !== trim($d['notes'])) { $lines[] = '<strong>' . esc_html__('Notas:', 'travel-agency-platform') . '</strong> ' . esc_html($d['notes']); }
            echo $lines ? '<div style="font-size:12px;line-height:1.6;">' . implode('<br>', $lines) . '</div>' : '<span style="color:#64748b;">' . esc_html__('Sin datos de cobro.', 'travel-agency-platform') . '</span>';
            echo '</td><td>';
            foreach (['completed' => __('Marcar pagada', 'travel-agency-platform'), 'cancelled' => __('Cancelar', 'travel-agency-platform')] as $status => $label) {
                echo '<form method="post" style="display:inline-block;margin:0 6px 6px 0;">'
                    . wp_nonce_field('tap_agency_payout_status_' . (int) $p->id, '_wpnonce', true, false)
                    . '<input type="hidden" name="action" value="tap_agency_payout_status">'
                    . '<input type="hidden" name="payout_id" value="' . (int) $p->id . '">'
                    . '<input type="hidden" name="payout_status" value="' . esc_attr($status) . '">'
                    . '<input type="text" name="note" class="small-text" placeholder="' . esc_attr__('Referencia', 'travel-agency-platform') . '" style="width:140px;max-width:100%;">'
                    . ' <button class="button button-small">' . esc_html($label) . '</button></form>';
            }
            echo '</td></tr>';
        }
        if (!$pending) {
            echo '<tr><td colspan="5">' . esc_html__('No hay solicitudes pendientes.', 'travel-agency-platform') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
