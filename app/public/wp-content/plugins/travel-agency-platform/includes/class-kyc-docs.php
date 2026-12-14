<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
defined('ABSPATH') || exit;

/**
 * KYC identity documents for agencies: private uploads, operator review and
 * a resubmission flow after rejection. No public URLs for identity files.
 */
class TAP_KYC_Docs {

    const MAX_BYTES = 5242880; // 5 MB

    public static function init() {
        add_action('admin_post_tap_kyc_doc_status', [__CLASS__, 'handle_status']);
        add_action('admin_post_tap_kyc_upload', [__CLASS__, 'handle_upload']);
        add_action('admin_post_tap_kyc_serve', [__CLASS__, 'serve']);
        add_action('init', [__CLASS__, 'maybe_encrypt_legacy'], 20);
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_kyc_documents';
    }

    /** Document types required for verification. */
    public static function types() {
        return [
            'id_front' => __('Identificación del representante (frente)', 'travel-agency-platform'),
            'id_back'  => __('Identificación del representante (reverso)', 'travel-agency-platform'),
            'tax_id'   => __('Cédula jurídica / Registro', 'travel-agency-platform'),
            'address'  => __('Comprobante de domicilio', 'travel-agency-platform'),
        ];
    }

    public static function for_agency($agency_id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . self::table() . ' WHERE agency_id = %d ORDER BY uploaded_at DESC',
            (int) $agency_id
        )) ?: [];
    }

    public static function latest_by_type($agency_id) {
        $out = [];
        foreach (self::for_agency($agency_id) as $doc) {
            if (!isset($out[$doc->doc_type])) { $out[$doc->doc_type] = $doc; }
        }
        return $out;
    }

    /** Private directory for identity files (outside the web-root-facing tree). */
    public static function upload_dir() {
        $upload = wp_upload_dir();
        $dir = trailingslashit($upload['basedir']) . 'tap-private/kyc';
        wp_mkdir_p($dir);
        $htaccess = $dir . '/.htaccess';
        $rules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
        if (!file_exists($htaccess) || false === strpos((string) file_get_contents($htaccess), 'Require all denied')) { // phpcs:ignore WordPress.WP.AlternativeFunctions
            file_put_contents($htaccess, $rules); // phpcs:ignore WordPress.WP.AlternativeFunctions
        }
        $index = $dir . '/index.php';
        if (!file_exists($index)) {
            file_put_contents($index, "<?php\n// Silence is golden.\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions
        }
        @chmod($dir, 0700); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        return $dir;
    }

    /**
     * Replace a private file atomically: write a sibling temp file, then
     * rename it over the destination so a crash never leaves a truncated
     * document (and never exposes the new bytes outside the private dir).
     */
    private static function write_private_file($path, $bytes) {
        $path = (string) $path;
        $base = realpath(self::upload_dir());
        $dir = realpath(dirname($path));
        if (!$base || !$dir || 0 !== strpos($dir . DIRECTORY_SEPARATOR, $base . DIRECTORY_SEPARATOR)) {
            return false;
        }
        if (!is_dir($dir) || !is_writable($dir)) { return false; }
        try {
            $tmp = $path . '.tmp-' . bin2hex(random_bytes(8));
        } catch (Throwable $e) {
            return false;
        }
        $bytes = (string) $bytes;
        if (strlen($bytes) !== file_put_contents($tmp, $bytes, LOCK_EX)) { // phpcs:ignore WordPress.WP.AlternativeFunctions
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            return false;
        }
        @chmod($tmp, 0600); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        if (!@rename($tmp, $path)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            return false;
        }
        @chmod($path, 0600); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        return true;
    }

    /** Derive the AES key from WordPress salts (and an optional env constant). */
    public static function encryption_key() {
        $extra = defined('TAP_KYC_KEY') ? (string) TAP_KYC_KEY : '';
        return hash('sha256', wp_salt('auth') . '|tap-kyc|' . $extra, true);
    }

    /**
     * Encrypt bytes with authenticated AES-256-GCM. Falls back to AES-256-CBC
     * + HMAC-SHA256 on hosts whose OpenSSL lacks GCM. Returns false on failure.
     */
    public static function encrypt($plain) {
        if (!function_exists('openssl_encrypt')) { return false; }
        $key = self::encryption_key();
        try {
            $iv = random_bytes(12);
        } catch (Throwable $e) {
            return false;
        }
        $tag = '';
        $cipher = openssl_encrypt((string) $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if (false !== $cipher && '' !== $tag) {
            return 'TAPKYC2:' . base64_encode($iv) . ':' . base64_encode($tag) . ':' . base64_encode($cipher);
        }
        try {
            $iv = random_bytes(16);
        } catch (Throwable $e) {
            return false;
        }
        $cipher = openssl_encrypt((string) $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if (false === $cipher) { return false; }
        $mac_key = hash_hmac('sha256', 'tap-kyc-mac', $key, true);
        $mac = hash_hmac('sha256', $iv . $cipher, $mac_key, true);
        return 'TAPKYC3:' . base64_encode($iv) . ':' . base64_encode($mac) . ':' . base64_encode($cipher);
    }

    /** Decrypt bytes; plain legacy content is returned unchanged. */
    public static function decrypt($data) {
        $data = (string) $data;
        if (0 === strpos($data, 'TAPKYC2:')) {
            if (!function_exists('openssl_decrypt')) { return false; }
            $parts = explode(':', $data, 4);
            if (4 !== count($parts)) { return false; }
            $iv = base64_decode($parts[1], true);
            $tag = base64_decode($parts[2], true);
            $cipher = base64_decode($parts[3], true);
            if (false === $iv || false === $tag || false === $cipher) { return false; }
            return openssl_decrypt($cipher, 'aes-256-gcm', self::encryption_key(), OPENSSL_RAW_DATA, $iv, $tag);
        }
        if (0 === strpos($data, 'TAPKYC3:')) {
            if (!function_exists('openssl_decrypt')) { return false; }
            $parts = explode(':', $data, 4);
            if (4 !== count($parts)) { return false; }
            $iv = base64_decode($parts[1], true);
            $mac = base64_decode($parts[2], true);
            $cipher = base64_decode($parts[3], true);
            if (false === $iv || false === $mac || false === $cipher) { return false; }
            $key = self::encryption_key();
            $mac_key = hash_hmac('sha256', 'tap-kyc-mac', $key, true);
            $expected = hash_hmac('sha256', $iv . $cipher, $mac_key, true);
            if (!hash_equals($expected, $mac)) { return false; }
            return openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        }
        if (0 !== strpos($data, 'TAPKYC1:')) { return $data; }
        if (!function_exists('openssl_decrypt')) { return false; }
        $parts = explode(':', $data, 3);
        if (3 !== count($parts)) { return false; }
        $iv = base64_decode($parts[1], true);
        $cipher = base64_decode($parts[2], true);
        if (false === $iv || false === $cipher) { return false; }
        return openssl_decrypt($cipher, 'aes-256-cbc', self::encryption_key(), 0, $iv);
    }

    /** Run pending at-rest encryption migrations in small batches. */
    public static function maybe_encrypt_legacy() {
        // '2' = cursor-based migration finished. A legacy 'done' value triggers
        // one rescan so rows skipped by the old non-cursor loop are retried.
        if ('2' !== get_option('tap_kyc_encryption_migrated')) {
            self::encrypt_legacy(20);
        }
        if ('done' !== get_option('tap_kyc_cbc_migrated')) {
            self::reencrypt_legacy_cbc(20);
        }
    }

    /** Gradually encrypt legacy uploads (bounded so a request stays fast). */
    public static function encrypt_legacy($limit = 20) {
        global $wpdb;
        $limit = max(1, (int) $limit);
        $cursor = (int) get_option('tap_kyc_plain_cursor', 0);
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, file_path FROM ' . self::table() . ' WHERE id > %d AND is_encrypted = 0 ORDER BY id ASC LIMIT %d',
            $cursor,
            $limit
        ));
        if (!$rows) {
            update_option('tap_kyc_encryption_migrated', '2', false);
            return 0;
        }
        $done = 0;
        $last = $cursor;
        foreach ((array) $rows as $doc) {
            $last = (int) $doc->id;
            if (!is_readable($doc->file_path)) { continue; }
            $plain = self::decrypt(file_get_contents($doc->file_path)); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if (false === $plain) { continue; }
            $encrypted = self::encrypt($plain);
            if (false === $encrypted) { continue; }
            if (!self::write_private_file($doc->file_path, $encrypted)) { continue; }
            $wpdb->update(self::table(), ['is_encrypted' => 1], ['id' => (int) $doc->id]);
            ++$done;
        }
        update_option('tap_kyc_plain_cursor', $last, false);
        if (count($rows) < $limit) {
            update_option('tap_kyc_encryption_migrated', '2', false);
        }
        return $done;
    }

    /**
     * Re-encrypt legacy unauthenticated TAPKYC1 files with AES-GCM. The cursor
     * avoids rescanning files that are already authenticated.
     */
    public static function reencrypt_legacy_cbc($limit = 20) {
        global $wpdb;
        $limit = max(1, (int) $limit);
        $cursor = (int) get_option('tap_kyc_cbc_cursor', 0);
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, file_path FROM ' . self::table() . ' WHERE id > %d AND is_encrypted = 1 ORDER BY id ASC LIMIT %d',
            $cursor,
            $limit
        ));
        if (!$rows) {
            update_option('tap_kyc_cbc_migrated', 'done', false);
            return 0;
        }
        $done = 0;
        $last = $cursor;
        foreach ((array) $rows as $doc) {
            $last = (int) $doc->id;
            if (!is_readable($doc->file_path)) { continue; }
            $raw = file_get_contents($doc->file_path); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if (false === $raw) { continue; }
            // Authenticated files need no work; TAPKYC1 and plaintext legacy
            // files are upgraded to AES-GCM.
            if (0 === strpos($raw, 'TAPKYC2:') || 0 === strpos($raw, 'TAPKYC3:')) { continue; }
            $plain = 0 === strpos($raw, 'TAPKYC1:') ? self::decrypt($raw) : $raw;
            if (false === $plain) { continue; }
            $encrypted = self::encrypt($plain);
            if (false === $encrypted) { continue; }
            if (self::write_private_file($doc->file_path, $encrypted)) {
                ++$done;
            }
        }
        update_option('tap_kyc_cbc_cursor', $last, false);
        if (count($rows) < $limit) {
            update_option('tap_kyc_cbc_migrated', 'done', false);
        }
        return $done;
    }

    /** Delete all KYC rows and private files for an agency. Returns rows removed. */
    public static function delete_for_agency($agency_id) {
        $agency_id = (int) $agency_id;
        if ($agency_id <= 0) { return 0; }
        global $wpdb;
        $docs = self::for_agency($agency_id);
        $base = realpath(self::upload_dir());
        $removed = 0;
        foreach ($docs as $doc) {
            $path = realpath((string) $doc->file_path);
            if ($path && $base && 0 === strpos($path, $base . DIRECTORY_SEPARATOR) && is_file($path)) {
                @unlink($path); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            }
            $removed += (int) $wpdb->delete(self::table(), ['id' => (int) $doc->id]);
        }
        return $removed;
    }

    /** Validate and store one uploaded file for an agency. Returns id or WP_Error. */
    public static function store($agency_id, $file, $doc_type) {
        $agency_id = (int) $agency_id;
        $post = get_post($agency_id);
        if (!$post || 'tap_agency' !== $post->post_type) {
            return new WP_Error('invalid_agency', __('Agencia no válida.', 'travel-agency-platform'));
        }
        if (!array_key_exists($doc_type, self::types())) {
            return new WP_Error('invalid_type', __('Tipo de documento no válido.', 'travel-agency-platform'));
        }
        if (!is_array($file) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('no_file', __('No se recibió ningún archivo.', 'travel-agency-platform'));
        }
        if ((int) ($file['size'] ?? 0) <= 0) {
            return new WP_Error('no_file', __('No se recibió ningún archivo.', 'travel-agency-platform'));
        }
        if ((int) ($file['size'] ?? 0) > self::MAX_BYTES) {
            return new WP_Error('too_large', __('El archivo supera los 5 MB.', 'travel-agency-platform'));
        }
        $checked = wp_check_filetype_and_ext($file['tmp_name'], (string) ($file['name'] ?? ''));
        $allowed = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];
        $ext = strtolower((string) ($checked['ext'] ?? ''));
        if (!isset($allowed[$ext]) || ($checked['type'] ?? '') !== $allowed[$ext]) {
            return new WP_Error('bad_type', __('Solo se permiten JPG, PNG o PDF válidos.', 'travel-agency-platform'));
        }
        if ('pdf' === $ext) {
            $head = file_get_contents($file['tmp_name'], false, null, 0, 5); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if ('%PDF-' !== $head) {
                return new WP_Error('bad_type', __('El PDF no es válido.', 'travel-agency-platform'));
            }
        }
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $path = trailingslashit(self::upload_dir()) . $name;
        $plain = file_get_contents($file['tmp_name']); // phpcs:ignore WordPress.WP.AlternativeFunctions
        if (false === $plain) {
            return new WP_Error('read_failed', __('No se pudo leer el archivo.', 'travel-agency-platform'));
        }
        $encrypted = self::encrypt($plain);
        if (false === $encrypted) {
            return new WP_Error('no_crypto', __('El servidor no puede cifrar el documento; contacta a soporte.', 'travel-agency-platform'));
        }
        if (!self::write_private_file($path, $encrypted)) {
            return new WP_Error('move_failed', __('No se pudo guardar el archivo.', 'travel-agency-platform'));
        }
        global $wpdb;
        $inserted = $wpdb->insert(self::table(), [
            'agency_id' => $agency_id,
            'doc_type' => $doc_type,
            'file_path' => $path,
            'file_name' => sanitize_file_name(wp_basename((string) ($file['name'] ?? ''))),
            'mime' => (string) $checked['type'],
            'file_size' => (int) $file['size'],
            'is_encrypted' => 1,
        ]);
        if (!$inserted) {
            @unlink($path); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            return new WP_Error('save_failed', __('No se pudo guardar el documento.', 'travel-agency-platform'));
        }
        return (int) $wpdb->insert_id;
    }

    /** Operator decision for one document. */
    public static function review($doc_id, $status, $note = '', $user_id = 0) {
        global $wpdb;
        $doc = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $doc_id));
        if (!$doc) { return new WP_Error('not_found', __('Documento no encontrado.', 'travel-agency-platform')); }
        if (!in_array($status, ['approved', 'rejected'], true)) {
            return new WP_Error('bad_status', __('Estado no válido.', 'travel-agency-platform'));
        }
        if ('rejected' === $status && '' === trim((string) $note)) {
            return new WP_Error('reason_required', __('Indica el motivo del rechazo.', 'travel-agency-platform'));
        }
        $wpdb->update(self::table(), [
            'status' => $status,
            'reviewer_note' => '' !== trim((string) $note) ? sanitize_text_field($note) : null,
            'reviewed_by' => (int) $user_id,
            'reviewed_at' => current_time('mysql'),
        ], ['id' => (int) $doc_id]);
        return true;
    }

    /** Agency may submit again only after a rejection, or to add missing docs. */
    public static function mark_resubmitted($agency_id) {
        $agency_id = (int) $agency_id;
        // Verified agencies stay approved; support must reopen the review first.
        if (class_exists('TAP_Approval') && 'approved' === TAP_Approval::status($agency_id)) {
            return false;
        }
        TAP_Approval::pending($agency_id);
        delete_post_meta($agency_id, 'tap_kyc_rejection_reason');
        update_post_meta($agency_id, 'tap_kyc_resubmitted_at', current_time('mysql'));
        global $wpdb;
        $wpdb->update(self::table(), ['status' => 'pending', 'reviewer_note' => null], ['agency_id' => $agency_id]);
        return true;
    }

    public static function handle_status() {
        if (!current_user_can('manage_options') && !current_user_can('tap_manage_agencies')) {
            wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform'));
        }
        $doc_id = absint($_POST['doc_id'] ?? 0);
        check_admin_referer('tap_kyc_doc_' . $doc_id);
        $status = sanitize_key(wp_unslash($_POST['kyc_status'] ?? ''));
        $note = sanitize_text_field(wp_unslash($_POST['kyc_note'] ?? ''));
        $res = self::review($doc_id, $status, $note, get_current_user_id());
        $back = wp_get_referer() ?: admin_url('admin.php?page=tap-agencies');
        if (is_wp_error($res)) { $back = add_query_arg('kyc_error', $res->get_error_code(), $back); }
        else {
            global $wpdb;
            $doc = $wpdb->get_row($wpdb->prepare('SELECT agency_id FROM ' . self::table() . ' WHERE id = %d', $doc_id));
            if ($doc && class_exists('TAP_Audit_Log')) {
                TAP_Audit_Log::log('kyc_' . $status, 'agency', (int) $doc->agency_id, $note, (int) $doc->agency_id);
            }
        }
        wp_safe_redirect($back);
        exit;
    }

    public static function handle_upload() {
        if (!is_user_logged_in()) { wp_die(esc_html__('Debes iniciar sesión.', 'travel-agency-platform'), '', ['response' => 403]); }
        $user = wp_get_current_user();
        $agency_id = absint($_POST['agency_id'] ?? 0);
        check_admin_referer('tap_kyc_upload_' . $agency_id, 'tap_kyc_nonce');
        $is_operator = current_user_can('manage_options') || current_user_can('tap_manage_agencies');
        $linked = $agency_id ? (int) TAP_Booking::get_agency_for_user($user->ID) : 0;
        if (!$is_operator && ($linked !== $agency_id || !class_exists('TAP_Roles') || !TAP_Roles::is_agency_owner($user, $agency_id))) {
            wp_die(esc_html__('Solo el administrador de la agencia puede subir documentos.', 'travel-agency-platform'), '', ['response' => 403]);
        }
        $back = wp_get_referer() ?: home_url('/mi-cuenta/');
        // Approved agencies keep their verified documents locked; support can
        // reopen the review if an update is genuinely required.
        if (class_exists('TAP_Approval') && 'approved' === TAP_Approval::status($agency_id)) {
            wp_safe_redirect(add_query_arg('kyc_error', 'kyc_locked', $back));
            exit;
        }
        $type = sanitize_key(wp_unslash($_POST['doc_type'] ?? ''));
        $res = self::store($agency_id, $_FILES['kyc_file'] ?? null, $type);
        if (is_wp_error($res)) { $back = add_query_arg('kyc_error', $res->get_error_code(), $back); }
        else {
            self::mark_resubmitted($agency_id);
            $back = add_query_arg('kyc_ok', '1', $back);
        }
        wp_safe_redirect($back);
        exit;
    }

    /** Stream a private document only to its agency admin or a platform operator. */
    public static function serve() {
        if (!is_user_logged_in()) { wp_die(esc_html__('No autorizado.', 'travel-agency-platform'), '', ['response' => 403]); }
        $doc_id = absint($_GET['doc_id'] ?? 0);
        check_admin_referer('tap_kyc_serve_' . $doc_id);
        global $wpdb;
        $doc = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', $doc_id));
        if (!$doc) { wp_die(esc_html__('Documento no encontrado.', 'travel-agency-platform'), '', ['response' => 404]); }
        $user = wp_get_current_user();
        $is_operator = current_user_can('manage_options') || current_user_can('tap_manage_agencies');
        $is_agency_admin = class_exists('TAP_Roles') && TAP_Roles::is_agency_owner($user, (int) $doc->agency_id)
            && (int) TAP_Booking::get_agency_for_user($user->ID) === (int) $doc->agency_id;
        if (!$is_operator && !$is_agency_admin) { wp_die(esc_html__('No autorizado.', 'travel-agency-platform'), '', ['response' => 403]); }
        $base = realpath(self::upload_dir());
        $path = realpath((string) $doc->file_path);
        if (!$path || !$base || 0 !== strpos($path, $base . DIRECTORY_SEPARATOR) || !is_file($path) || !is_readable($path)) {
            wp_die(esc_html__('Documento no encontrado.', 'travel-agency-platform'), '', ['response' => 404]);
        }
        $bytes = file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions
        $bytes = self::decrypt($bytes);
        if (false === $bytes) { wp_die(esc_html__('No se pudo abrir el documento.', 'travel-agency-platform'), '', ['response' => 500]); }
        if (class_exists('TAP_Audit_Log')) {
            TAP_Audit_Log::log('kyc_document_viewed', 'agency', (int) $doc->agency_id, 'Documento #' . (int) $doc->id, (int) $doc->agency_id);
        }
        $allowed_mimes = ['image/jpeg', 'image/png', 'application/pdf'];
        $mime = in_array((string) $doc->mime, $allowed_mimes, true) ? (string) $doc->mime : 'application/octet-stream';
        $filename = sanitize_file_name(wp_basename((string) $doc->file_name));
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . str_replace('"', '', $filename) . '"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary document
        exit;
    }

    /** Upload form for the agency panel (only while approval is not final). */
    public static function render_upload_form($agency_id, $status) {
        $agency_id = (int) $agency_id;
        $docs = self::latest_by_type($agency_id);
        $reason = (string) get_post_meta($agency_id, 'tap_kyc_rejection_reason', true);
        $is_approved = ('approved' === $status);
        $status_labels = [
            'pending'  => __('Pendiente', 'travel-agency-platform'),
            'approved' => __('Aprobado', 'travel-agency-platform'),
            'rejected' => __('Rechazado', 'travel-agency-platform'),
        ];
        $status_classes = ['pending' => 'warn', 'approved' => 'ok', 'rejected' => 'danger'];
        ob_start();
        ?>
        <div class="tap-kyc-uploads">
            <?php if ('' !== $reason) : ?>
                <div class="tap-profile-alert danger">
                    <strong><?php esc_html_e('Motivo del rechazo:', 'travel-agency-platform'); ?></strong>
                    <span><?php echo esc_html($reason); ?></span>
                </div>
            <?php endif; ?>

            <div class="tap-kyc-doc-list">
                <?php foreach (self::types() as $key => $label) : $doc = $docs[$key] ?? null; ?>
                    <div class="tap-kyc-doc-row">
                        <div class="tap-kyc-doc-info">
                            <span class="tap-kyc-doc-label"><?php echo esc_html($label); ?></span>
                            <?php if ($doc) : ?>
                                <?php
                                $url = wp_nonce_url(admin_url('admin-post.php?action=tap_kyc_serve&doc_id=' . (int) $doc->id), 'tap_kyc_serve_' . (int) $doc->id);
                                $st = $doc->status ?? 'pending';
                                $st_label = $status_labels[$st] ?? $st;
                                $st_class = $status_classes[$st] ?? 'warn';
                                ?>
                                <a class="tap-kyc-doc-file" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener"><?php echo esc_html($doc->file_name); ?></a>
                                <?php if ('rejected' === $st && !empty($doc->reviewer_note)) : ?>
                                    <span class="tap-kyc-doc-note"><?php echo esc_html($doc->reviewer_note); ?></span>
                                <?php endif; ?>
                            <?php else : ?>
                                <span class="tap-kyc-doc-empty"><?php esc_html_e('Sin subir', 'travel-agency-platform'); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($doc) : ?>
                            <span class="tap-profile-badge <?php echo esc_attr($st_class); ?> tap-kyc-doc-status"><?php echo esc_html($st_label); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!$is_approved) : ?>
            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="tap-kyc-upload-form">
                <input type="hidden" name="action" value="tap_kyc_upload">
                <input type="hidden" name="agency_id" value="<?php echo (int) $agency_id; ?>">
                <?php wp_nonce_field('tap_kyc_upload_' . $agency_id, 'tap_kyc_nonce'); ?>
                <div class="tap-profile-grid">
                    <div class="tap-profile-field">
                        <label for="tap-kyc-doc-type"><?php esc_html_e('Tipo de documento', 'travel-agency-platform'); ?></label>
                        <select id="tap-kyc-doc-type" name="doc_type">
                            <?php foreach (self::types() as $key => $label) : ?>
                                <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="tap-profile-field">
                        <label for="tap-kyc-file"><?php esc_html_e('Archivo', 'travel-agency-platform'); ?></label>
                        <input type="file" id="tap-kyc-file" name="kyc_file" accept=".jpg,.jpeg,.png,.pdf" required>
                    </div>
                </div>
                <div class="tap-kyc-form-actions">
                    <button type="submit" class="tap-btn tap-btn-sm tap-btn-primary"><?php esc_html_e('Subir documento', 'travel-agency-platform'); ?></button>
                </div>
                <p class="tap-kyc-hint"><?php esc_html_e('Formatos aceptados: JPG, PNG o PDF.', 'travel-agency-platform'); ?></p>
            </form>
            <?php else : ?>
                <p class="tap-kyc-hint"><?php esc_html_e('Tu agencia ya está verificada. Si necesitas actualizar un documento, contacta a soporte.', 'travel-agency-platform'); ?></p>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
