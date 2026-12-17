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

    const SECRET_PREFIX = 'TAPPAY1:';
    const SECRET_FALLBACK_PREFIX = 'TAPPAY0:';

    /** Set when a stored ciphertext cannot be decrypted (salt/key mismatch). */
    public static $decrypt_failed = false;

    public static function init() {
        add_action('admin_post_tap_agency_payout_request', [__CLASS__, 'handle_request']);
        add_action('admin_post_tap_agency_payout_status', [__CLASS__, 'handle_status']);
        add_action('admin_menu', [__CLASS__, 'add_page'], 37);
        // Encrypt legacy plaintext payout details in small batches.
        add_action('init', [__CLASS__, 'maybe_encrypt_legacy'], 20);
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_agency_payouts';
    }

    /** Payout detail field => post meta key. */
    public static function meta_map() {
        return [
            'holder'         => '_tap_payout_holder',
            'method'         => '_tap_payout_method',
            'bank'           => '_tap_payout_bank',
            'account_type'   => '_tap_payout_account_type',
            'account_number' => '_tap_payout_account_number',
            'iban'           => '_tap_payout_iban',
            'swift'          => '_tap_payout_swift',
            'currency'       => '_tap_payout_currency',
            'notes'          => '_tap_payout_notes',
        ];
    }

    /** Derive the AES key from WordPress salts (and an optional env constant). */
    public static function secret_key() {
        $extra = defined('TAP_PAYOUT_KEY') ? (string) TAP_PAYOUT_KEY : '';
        return hash('sha256', wp_salt('auth') . '|tap-payout|' . $extra, true);
    }

    /**
     * Encrypt a payout secret with AES-256-GCM (authenticated). Falls back to
     * AES-256-CBC + HMAC-SHA256 on hosts whose OpenSSL lacks GCM.
     */
    public static function encrypt_secret($plain) {
        if (!function_exists('openssl_encrypt')) { return false; }
        $key = self::secret_key();
        try {
            $iv = random_bytes(12);
        } catch (Throwable $e) {
            return false;
        }
        $tag = '';
        $cipher = openssl_encrypt((string) $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if (false !== $cipher && '' !== $tag) {
            return self::SECRET_PREFIX . base64_encode($iv) . ':' . base64_encode($tag) . ':' . base64_encode($cipher);
        }
        try {
            $iv = random_bytes(16);
        } catch (Throwable $e) {
            return false;
        }
        $cipher = openssl_encrypt((string) $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if (false === $cipher) { return false; }
        $mac_key = hash_hmac('sha256', 'tap-payout-mac', $key, true);
        $mac = hash_hmac('sha256', $iv . $cipher, $mac_key, true);
        return self::SECRET_FALLBACK_PREFIX . base64_encode($iv) . ':' . base64_encode($mac) . ':' . base64_encode($cipher);
    }

    /** Decrypt a stored secret. Legacy plaintext is returned unchanged. */
    public static function decrypt_secret($data) {
        $data = (string) $data;
        if (0 === strpos($data, self::SECRET_PREFIX)) {
            if (!function_exists('openssl_decrypt')) { return ''; }
            $parts = explode(':', $data, 4);
            if (4 !== count($parts)) { return ''; }
            $iv = base64_decode($parts[1], true);
            $tag = base64_decode($parts[2], true);
            $cipher = base64_decode($parts[3], true);
            if (false === $iv || false === $tag || false === $cipher) { return ''; }
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
            return false === $plain ? '' : $plain;
        }
        if (0 === strpos($data, self::SECRET_FALLBACK_PREFIX)) {
            if (!function_exists('openssl_decrypt')) { return ''; }
            $parts = explode(':', $data, 4);
            if (4 !== count($parts)) { return ''; }
            $iv = base64_decode($parts[1], true);
            $mac = base64_decode($parts[2], true);
            $cipher = base64_decode($parts[3], true);
            if (false === $iv || false === $mac || false === $cipher) { return ''; }
            $key = self::secret_key();
            $mac_key = hash_hmac('sha256', 'tap-payout-mac', $key, true);
            $expected = hash_hmac('sha256', $iv . $cipher, $mac_key, true);
            if (!hash_equals($expected, $mac)) { return ''; }
            $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
            return false === $plain ? '' : $plain;
        }
        return $data;
    }

    /** Encrypt all payout fields before writing. Returns meta_key => value or WP_Error. */
    public static function encrypted_payout_meta(array $details) {
        $prepared = [];
        foreach (self::meta_map() as $field => $meta_key) {
            $value = (string) ($details[$field] ?? '');
            if ('' === $value) {
                $prepared[$meta_key] = '';
                continue;
            }
            $cipher = self::encrypt_secret($value);
            if (false === $cipher) {
                return new WP_Error('crypto_failed', __('No se pudieron cifrar los datos de cobro. Contacta a soporte.', 'travel-agency-platform'));
            }
            $prepared[$meta_key] = $cipher;
        }
        return $prepared;
    }

    /** Encrypt and persist payout details. Returns true or WP_Error. */
    public static function save_payout_details($agency_id, array $details) {
        $agency_id = (int) $agency_id;
        if ($agency_id <= 0) {
            return new WP_Error('invalid_agency', __('Agencia no válida.', 'travel-agency-platform'));
        }
        $prepared = self::encrypted_payout_meta($details);
        if (is_wp_error($prepared)) { return $prepared; }
        foreach ($prepared as $meta_key => $value) {
            update_post_meta($agency_id, $meta_key, $value);
        }
        return true;
    }

    /** Remove all payout fields from an agency (used by ARCO erasure). */
    public static function delete_payout_details($agency_id) {
        $agency_id = (int) $agency_id;
        if ($agency_id <= 0) { return 0; }
        $removed = 0;
        foreach (self::meta_map() as $meta_key) {
            if (delete_post_meta($agency_id, $meta_key)) {
                ++$removed;
            }
        }
        return $removed;
    }

    /** Encrypt legacy plaintext payout meta in bounded batches. */
    public static function encrypt_legacy_payout_details($limit = 20) {
        global $wpdb;
        $limit = max(1, (int) $limit);
        $cursor = (int) get_option('tap_payout_crypto_cursor', 0);
        $meta_keys = array_values(self::meta_map());
        $placeholders = implode(',', array_fill(0, count($meta_keys), '%s'));
        $args = array_merge($meta_keys, [
            self::SECRET_PREFIX . '%',
            self::SECRET_FALLBACK_PREFIX . '%',
            $cursor,
            $limit,
        ]);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT meta_id, meta_value FROM {$wpdb->postmeta}
             WHERE meta_key IN ({$placeholders}) AND meta_value <> ''
               AND meta_value NOT LIKE %s AND meta_value NOT LIKE %s
               AND meta_id > %d
             ORDER BY meta_id ASC LIMIT %d",
            $args
        ));
        if (!$rows) {
            update_option('tap_payout_crypto_migrated', '2', false);
            return 0;
        }
        $done = 0;
        $last = $cursor;
        foreach ((array) $rows as $row) {
            $last = (int) $row->meta_id;
            $cipher = self::encrypt_secret((string) $row->meta_value);
            if (false === $cipher) { continue; }
            if (false !== $wpdb->update($wpdb->postmeta, ['meta_value' => $cipher], ['meta_id' => (int) $row->meta_id])) {
                ++$done;
            }
        }
        update_option('tap_payout_crypto_cursor', $last, false);
        if (count($rows) < $limit) {
            update_option('tap_payout_crypto_migrated', '2', false);
        }
        return $done;
    }

    /** Run the legacy encryption migration once, in small batches. */
    public static function maybe_encrypt_legacy() {
        // '2' = cursor-based migration finished. A legacy 'done' value triggers
        // one rescan so rows skipped by the old non-cursor loop are retried.
        if ('2' === get_option('tap_payout_crypto_migrated')) { return; }
        if (!function_exists('openssl_encrypt')) { return; }
        self::encrypt_legacy_payout_details(20);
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

    /** Bank/payout details stored (encrypted) on the agency profile. */
    public static function payout_details($agency_id) {
        $agency_id = (int) $agency_id;
        self::$decrypt_failed = false;
        $out = [];
        foreach (self::meta_map() as $field => $meta_key) {
            $raw = (string) get_post_meta($agency_id, $meta_key, true);
            $value = self::decrypt_secret($raw);
            if ('' !== $raw && '' === $value && (0 === strpos($raw, self::SECRET_PREFIX) || 0 === strpos($raw, self::SECRET_FALLBACK_PREFIX))) {
                self::$decrypt_failed = true;
            }
            $out[$field] = $value;
        }
        return $out;
    }

    /** False when stored payout ciphertext cannot be read with the current key. */
    public static function payout_details_are_decryptable($agency_id) {
        self::payout_details($agency_id);
        return !self::$decrypt_failed;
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

    /** ISO 13616 IBAN checksum validation. */
    public static function is_valid_iban($iban) {
        $iban = strtoupper(preg_replace('/\s+/', '', (string) $iban));
        if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $iban)) { return false; }
        $rearranged = substr($iban, 4) . substr($iban, 0, 4);
        $numeric = '';
        $len = strlen($rearranged);
        for ($i = 0; $i < $len; $i++) {
            $char = $rearranged[$i];
            $numeric .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }
        $mod = 0;
        $nlen = strlen($numeric);
        for ($i = 0; $i < $nlen; $i++) {
            $mod = ($mod * 10 + (int) $numeric[$i]) % 97;
        }
        return 1 === $mod;
    }

    /** ISO 9362 SWIFT/BIC format validation. */
    public static function is_valid_swift($swift) {
        $swift = strtoupper(preg_replace('/\s+/', '', (string) $swift));
        return (bool) preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $swift);
    }

    /** ISO 4217 three-letter currency code. */
    public static function is_valid_currency($currency) {
        return (bool) preg_match('/^[A-Z]{3}$/', strtoupper(trim((string) $currency)));
    }

    /**
     * Gross, fee, commission, net, already paid and available for an agency.
     * Bookings with an open dispute are excluded until resolved: the agency
     * must not withdraw money that may still be returned to the traveler.
     */
    public static function earnings($agency_id) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT
                COALESCE(SUM(total_amount - COALESCE(refund_amount,0) - COALESCE(insurance_premium,0)),0) gross,
                COALESCE(SUM(COALESCE(booking_fee,0)),0) fees,
                COALESCE(SUM(" . TAP_Booking_Stats::commission_case() . "),0) commission
             FROM {$wpdb->prefix}tap_bookings
             WHERE agency_id = %d AND payment_status = 'paid'
               AND status NOT IN ('cancelled','refunded')
               AND (commission_status IS NULL OR commission_status <> 'disputed')",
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
        $user_id = $user_id ? (int) $user_id : get_current_user_id();
        $user = $user_id ? get_userdata($user_id) : false;
        $is_operator = $user && (user_can($user, 'manage_options') || user_can($user, 'tap_manage_agencies'));
        if (!$user || !class_exists('TAP_Roles')
            || (!$is_operator && !TAP_Roles::is_agency_owner($user, $agency_id))) {
            return new WP_Error('forbidden', __('Solo el administrador de la agencia puede solicitar liquidaciones.', 'travel-agency-platform'));
        }
        if (!$is_operator) {
            $linked = (int) TAP_Booking::get_agency_for_user($user_id);
            if ($linked !== $agency_id) {
                return new WP_Error('forbidden', __('No tienes permiso sobre esta agencia.', 'travel-agency-platform'));
            }
        }
        if (!self::payout_details_are_decryptable($agency_id)) {
            return new WP_Error('payout_details_unreadable', __('No se pudieron leer tus datos de cobro. Contacta a soporte antes de solicitar una liquidación.', 'travel-agency-platform'));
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
        $inserted = $wpdb->insert(self::table(), [
            'agency_id' => $agency_id,
            'amount' => $earnings['available'],
            'status' => 'pending',
        ]);
        $payout_id = $inserted ? (int) $wpdb->insert_id : 0;
        TAP_Payouts::release_lock($lock);
        if (!$payout_id) {
            return new WP_Error('save_failed', __('No se pudo registrar la solicitud. Inténtalo de nuevo.', 'travel-agency-platform'));
        }
        if (class_exists('TAP_Audit_Log')) {
            TAP_Audit_Log::log('agency_payout_requested', 'agency', $agency_id, 'Liquidación #' . $payout_id . ' · ' . TAP_Currency::fmt($earnings['available']), $agency_id, $user_id);
        }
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
        if ('completed' === $status) { $res = self::complete($id, $note); }
        elseif ('cancelled' === $status) { $res = self::cancel($id, $note); }
        elseif ('failed' === $status) { $res = self::fail($id, $note); }
        else { $res = new WP_Error('invalid_status', __('Estado no válido.', 'travel-agency-platform')); }
        $args = ['page' => 'tap-agency-payouts'];
        $args[is_wp_error($res) ? 'payout_error' : 'updated'] = is_wp_error($res) ? $res->get_error_code() : '1';
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    /** Atomically complete a pending request, capping it to the balance that
     * really exists at transfer time (bookings may have been refunded since). */
    public static function complete($payout_id, $reference = '') {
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
        $reference = trim(sanitize_text_field((string) $reference));
        if ('' !== $reference) {
            $note .= ($note ? ' | ' : '') . sprintf(
                /* translators: %s: referencia de la transferencia */
                __('Referencia: %s', 'travel-agency-platform'),
                $reference
            );
        }
        if ($capped < (float) $row->amount - 0.005) {
            $note .= ($note ? ' | ' : '') . sprintf(
                /* translators: %s: importe ajustado */
                __('Importe ajustado a %s por reembolsos posteriores.', 'travel-agency-platform'),
                TAP_Currency::fmt($capped, null, (string) ($row->currency ?? null))
            );
        }
        if (function_exists('mb_substr')) { $note = mb_substr($note, 0, 255); }
        $wpdb->update(self::table(), [
            'amount'  => $capped,
            'note'    => $note,
            'paid_at' => current_time('mysql'),
        ], ['id' => $payout_id]);
        if (class_exists('TAP_Audit_Log')) {
            TAP_Audit_Log::log('agency_payout_completed', 'agency', (int) $row->agency_id, 'Liquidación #' . $payout_id . ' · ' . TAP_Currency::fmt($capped), (int) $row->agency_id);
        }
        do_action('tap_agency_payout_completed', $payout_id, $capped);
        return true;
    }

    public static function cancel($payout_id, $reference = '') {
        global $wpdb;
        $payout_id = (int) $payout_id;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . self::table() . ' WHERE id = %d AND status = "pending"', $payout_id
        ));
        if (!$row || !TAP_Payouts::transition($payout_id, ['pending'], 'cancelled', self::table())) {
            return new WP_Error('invalid_payout', __('La liquidación no está pendiente.', 'travel-agency-platform'));
        }
        $reference = trim(sanitize_text_field((string) $reference));
        if ('' !== $reference) {
            $note = (string) ($row->note ?? '');
            $note .= ($note ? ' | ' : '') . sprintf(
                /* translators: %s: referencia o motivo de cancelación */
                __('Referencia: %s', 'travel-agency-platform'),
                $reference
            );
            if (function_exists('mb_substr')) { $note = mb_substr($note, 0, 255); }
            $wpdb->update(self::table(), ['note' => $note], ['id' => $payout_id]);
        }
        if (class_exists('TAP_Audit_Log')) {
            TAP_Audit_Log::log('agency_payout_cancelled', 'agency', (int) $row->agency_id, 'Liquidación #' . $payout_id, (int) $row->agency_id);
        }
        // The available balance is computed net of pending rows, so simply
        // leaving the pending state makes the amount available again.
        do_action('tap_agency_payout_cancelled', $payout_id);
        return true;
    }

    public static function fail($payout_id, $note = '') {
        global $wpdb;
        $payout_id = (int) $payout_id;
        $row = $wpdb->get_row($wpdb->prepare('SELECT agency_id, note FROM ' . self::table() . ' WHERE id = %d AND status = "pending"', $payout_id));
        if (!$row || !TAP_Payouts::transition($payout_id, ['pending'], 'failed', self::table())) {
            return new WP_Error('invalid_payout', __('La liquidación no está pendiente.', 'travel-agency-platform'));
        }
        $note = trim((string) $note) !== '' ? sanitize_text_field($note) : __('Transferencia no completada.', 'travel-agency-platform');
        $full = ($row->note ? $row->note . ' | ' : '') . $note;
        if (function_exists('mb_substr')) { $full = mb_substr($full, 0, 255); }
        $wpdb->update(self::table(), ['note' => $full], ['id' => $payout_id]);
        if (class_exists('TAP_Audit_Log')) {
            TAP_Audit_Log::log('agency_payout_failed', 'agency', (int) $row->agency_id, 'Liquidación #' . $payout_id, (int) $row->agency_id);
        }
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
        if (isset($_GET['updated'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Estado de la liquidación actualizado.', 'travel-agency-platform') . '</p></div>';
        }
        if (isset($_GET['payout_error'])) {
            $errors = [
                'invalid_payout' => __('La liquidación ya no está pendiente.', 'travel-agency-platform'),
                'no_balance'     => __('Ya no hay saldo suficiente para completar esta liquidación.', 'travel-agency-platform'),
                'conflict'       => __('La liquidación cambió mientras se procesaba. Recarga e inténtalo de nuevo.', 'travel-agency-platform'),
                'invalid_status' => __('Estado no válido.', 'travel-agency-platform'),
            ];
            $code = sanitize_key(wp_unslash($_GET['payout_error']));
            echo '<div class="notice notice-error"><p>' . esc_html($errors[$code] ?? __('No se pudo actualizar la liquidación.', 'travel-agency-platform')) . '</p></div>';
        }
        echo '<p class="description">' . esc_html__('Datos bancarios sensibles: visibles solo para operadores autorizados. Revisa los datos de cobro de la agencia, realiza la transferencia fuera de la plataforma y luego marca la solicitud como pagada con una referencia.', 'travel-agency-platform') . '</p>';
        echo '<table class="wp-list-table widefat fixed striped" style="margin-top:12px;"><thead><tr>'
            . '<th>' . esc_html__('Agencia', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Monto', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Fecha', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Datos de cobro', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Acciones', 'travel-agency-platform') . '</th></tr></thead><tbody>';
        foreach ((array) $pending as $p) {
            $d = self::payout_details((int) $p->agency_id);
            $decrypt_ok = !self::$decrypt_failed;
            $has = self::has_payout_details((int) $p->agency_id);
            echo '<tr><td><strong>' . esc_html($p->agency_name ?: ('#' . (int) $p->agency_id)) . '</strong><br><small>ID ' . (int) $p->agency_id . '</small></td><td>'
                . esc_html(TAP_Currency::fmt((float) $p->amount)) . '</td><td>'
                . esc_html(substr((string) $p->requested_at, 0, 10)) . '</td><td>';
            if (!$decrypt_ok) {
                echo '<span style="color:#b91c1c;font-weight:600;">' . esc_html__('No se pudieron descifrar los datos de cobro. Revisa las claves del sitio.', 'travel-agency-platform') . '</span><br>';
            } elseif (!$has) {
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
            $actions = [
                'completed' => __('Marcar pagada', 'travel-agency-platform'),
                'failed'    => __('Marcar fallida', 'travel-agency-platform'),
                'cancelled' => __('Cancelar', 'travel-agency-platform'),
            ];
            foreach ($actions as $status => $label) {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:0 6px 6px 0;">'
                    . wp_nonce_field('tap_agency_payout_status_' . (int) $p->id, '_wpnonce', true, false)
                    . '<input type="hidden" name="action" value="tap_agency_payout_status">'
                    . '<input type="hidden" name="payout_id" value="' . (int) $p->id . '">'
                    . '<input type="hidden" name="payout_status" value="' . esc_attr($status) . '">'
                    . '<input type="text" name="note" class="small-text" maxlength="100" autocomplete="off" placeholder="' . esc_attr__('Referencia / motivo', 'travel-agency-platform') . '" style="width:140px;max-width:100%;">'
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
