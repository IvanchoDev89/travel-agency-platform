<?php
defined('ABSPATH') || exit;

class TAP_Privacy {
    const POLICY_VERSION = '1.0';

    /** Localized privacy rights (source language: Spanish). */
    public static function rights_map() {
        return [
            'access'       => __('Acceso', 'travel-agency-platform'),
            'rectification'=> __('Rectificación', 'travel-agency-platform'),
            'update'       => __('Actualización', 'travel-agency-platform'),
            'deletion'     => __('Supresión', 'travel-agency-platform'),
            'opposition'   => __('Oposición', 'travel-agency-platform'),
        ];
    }

    const SCOPES = ['booking', 'agency_registration', 'lead', 'marketing'];

    public static function init() {
        add_action('init', [__CLASS__, 'handle_unsubscribe'], 1);
        add_action('admin_post_tap_privacy_export', [__CLASS__, 'handle_export']);
        add_shortcode('tap_privacy', [__CLASS__, 'privacy_shortcode']);
        add_shortcode('tap_privacy_consent', [__CLASS__, 'consent_shortcode']);
        add_action('admin_menu', [__CLASS__, 'add_admin_menu'], 60);
        add_filter('wp_privacy_personal_data_exporters', [__CLASS__, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [__CLASS__, 'register_eraser']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_post_tap_privacy_request', [__CLASS__, 'handle_request']);
        add_action('admin_post_nopriv_tap_privacy_request', [__CLASS__, 'handle_request']);
    }

    /* ===== Page / policy ===== */

    public static function ensure_privacy_page() {
        $page_id = (int) get_option('tap_privacy_page');
        if ($page_id && get_post($page_id)) return $page_id;

        $existing = get_posts([
            'name'           => 'aviso-de-privacidad',
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'numberposts'    => 1,
            'fields'         => 'ids',
        ]);
        if ($existing) {
            update_option('tap_privacy_page', (int) $existing[0]);
            return (int) $existing[0];
        }

        if (!isset($GLOBALS['wp_rewrite']) || !($GLOBALS['wp_rewrite'] instanceof WP_Rewrite)) {
            $GLOBALS['wp_rewrite'] = new WP_Rewrite(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        }

        $new_id = wp_insert_post([
            'post_type'   => 'page',
            'post_status' => 'publish',
            'post_title'  => 'Aviso de Privacidad',
            'post_name'   => 'aviso-de-privacidad',
            'post_content'=> '[tap_privacy]',
        ]);
        if ($new_id && !is_wp_error($new_id)) {
            update_option('tap_privacy_page', (int) $new_id);
        }
        return $new_id && !is_wp_error($new_id) ? (int) $new_id : 0;
    }

    public static function policy_url() {
        $page_id = (int) get_option('tap_privacy_page');
        if ($page_id && get_post($page_id)) return get_permalink($page_id);
        return home_url('/aviso-de-privacidad');
    }

    public static function contact_email() {
        $email = get_option('tap_privacy_contact', '');
        if (is_email($email)) return $email;
        return get_option('admin_email');
    }

    public static function privacy_shortcode($atts) {
        ob_start();
        self::render_policy();
        echo self::render_request_form();
        return ob_get_clean();
    }

    public static function render_policy() {
        $contact = self::contact_email();
        $policy_url = self::policy_url();
        $stamp = '<time>' . esc_html(date_i18n(get_option('date_format'), strtotime('2026-09-09'))) . '</time>';
        ?>
        <div class="tap-privacy-policy">
            <h2><?php esc_html_e('Aviso de Privacidad', 'travel-agency-platform'); ?></h2>
            <p class="tap-privacy-meta"><?php echo esc_html(sprintf(/* translators: %s: número de versión de la política de privacidad */ __('Versión %s', 'travel-agency-platform'), self::POLICY_VERSION)); ?> · <?php echo $stamp; ?></p>

            <h3><?php esc_html_e('1. Responsable del tratamiento', 'travel-agency-platform'); ?></h3>
            <p><?php echo wp_kses_post(sprintf(/* translators: %s: nombre del sitio */ __('%s (en adelante "la Plataforma") es responsable del tratamiento de los datos personales que se recogen a través de este sitio web.', 'travel-agency-platform'), '<strong>' . esc_html(get_bloginfo('name')) . '</strong>')); ?></p>
            <p><?php echo wp_kses_post(sprintf(/* translators: 1: dirección de correo para el atributo href, 2: dirección de correo visible */ __('Contacto para asuntos de protección de datos: <a href="mailto:%s">%s</a>.', 'travel-agency-platform'), esc_attr($contact), esc_html($contact))); ?></p>

            <h3><?php esc_html_e('2. Datos que recopilamos', 'travel-agency-platform'); ?></h3>
            <p><?php esc_html_e('Recopilamos únicamente los datos necesarios para prestar el servicio de reservas: nombre, correo electrónico, teléfono, datos de la reserva (fechas, servicio, montos), datos de la agencia y, cuando aplica, datos de identificación requeridos para la verificación de agencias y la facturación.', 'travel-agency-platform'); ?></p>

            <h3><?php esc_html_e('3. Finalidad y base legal', 'travel-agency-platform'); ?></h3>
            <p><?php esc_html_e('Tratamos sus datos para: (a) gestionar reservas y su pago; (b) comunicarse sobre el estado de sus reservas; (c) verificar y administrar las agencias; (d) prevenir fraude y atender reclamaciones; y (e) cumplir obligaciones legales. La base legal es el consentimiento que usted otorga, la ejecución del contrato de reserva y el interés legítimo de la Plataforma.', 'travel-agency-platform'); ?></p>

            <h3><?php esc_html_e('4. Conservación', 'travel-agency-platform'); ?></h3>
            <p><?php esc_html_e('Conservamos los datos mientras sean necesarios para las finalidades descritas y, posteriormente, por los plazos exigidos por la legislación aplicable (incluida la Ley 8968 y normas tributarias).', 'travel-agency-platform'); ?></p>

            <h3><?php esc_html_e('5. Transferencias', 'travel-agency-platform'); ?></h3>
            <p><?php esc_html_e('No vendemos ni compartimos sus datos personales con terceros ajenos a la Plataforma, salvo: agencias responsables de su reserva, procesadores de pago, proveedores de servicios técnicos y cuando la ley lo exija.', 'travel-agency-platform'); ?></p>

            <h3><?php esc_html_e('6. Sus derechos', 'travel-agency-platform'); ?></h3>
            <p><?php echo wp_kses_post(sprintf(/* translators: 1: dirección de correo para el atributo href, 2: dirección de correo visible */ __('Puede ejercer los derechos de información, acceso, rectificación, actualización, supresión y oposición, así como revocar su consentimiento, mediante el formulario de esta página o escribiendo a <a href="mailto:%s">%s</a>.', 'travel-agency-platform'), esc_attr($contact), esc_html($contact))); ?></p>
            <ul class="tap-privacy-list">
                <li><?php esc_html_e('Acceso: conocer qué datos tenemos y cómo los tratamos.', 'travel-agency-platform'); ?></li>
                <li><?php esc_html_e('Rectificación y actualización: corregir o actualizar sus datos.', 'travel-agency-platform'); ?></li>
                <li><?php esc_html_e('Supresión: solicitar la eliminación de sus datos cuando ya no sean necesarios.', 'travel-agency-platform'); ?></li>
                <li><?php esc_html_e('Oposición: oponerse al tratamiento por interés legítimo.', 'travel-agency-platform'); ?></li>
            </ul>

            <h3><?php esc_html_e('7. Cookies', 'travel-agency-platform'); ?></h3>
            <p><?php esc_html_e('Este sitio utiliza cookies técnicas necesarias para su funcionamiento y, cuando usted lo permite, cookies analíticas.', 'travel-agency-platform'); ?></p>

            <h3><?php esc_html_e('8. Actualización del aviso', 'travel-agency-platform'); ?></h3>
            <p><?php esc_html_e('Podemos actualizar este aviso. Le notificaremos los cambios relevantes publicando la versión vigente en esta página.', 'travel-agency-platform'); ?></p>
        </div>
        <?php
    }

    public static function render_request_form() {
        $message = '';
        if (isset($_GET['privacy'])) {
            if ($_GET['privacy'] === 'ok') {
                $message = '<div class="tap-success">' . esc_html__('Solicitud enviada. La revisaremos y le responderemos a la mayor brevedad.', 'travel-agency-platform') . '</div>';
            } elseif ($_GET['privacy'] === 'error') {
                $message = '<div class="tap-error">' . esc_html__('No se pudo enviar la solicitud. Revise los datos e intente nuevamente.', 'travel-agency-platform') . '</div>';
            }
        }

        $current_email = is_user_logged_in() ? wp_get_current_user()->user_email : '';

        ob_start();
        if ($message) echo $message;
        ?>
        <div class="tap-privacy-request" id="derechos">
            <h2><?php esc_html_e('Ejercer sus derechos de datos personales', 'travel-agency-platform'); ?></h2>
            <p><?php esc_html_e('Complete este formulario para ejercer sus derechos ante la Plataforma. Los campos con * son obligatorios.', 'travel-agency-platform'); ?></p>
            <form class="tap-privacy-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="tap_privacy_request">
                <?php wp_nonce_field('tap_privacy_request', '_tap_privacy_nonce'); ?>
                <div style="position:absolute;left:-9999px;" aria-hidden="true">
                    <input type="text" name="tap_hp" value="" tabindex="-1" autocomplete="off">
                </div>

                <div class="tap-form-row">
                    <div class="tap-form-group">
                        <label for="tap_privacy_email"><?php esc_html_e('Correo electrónico', 'travel-agency-platform'); ?> *</label>
                        <input type="email" id="tap_privacy_email" name="email" class="tap-input" required autocomplete="email" value="<?php echo esc_attr($current_email); ?>">
                    </div>
                    <div class="tap-form-group">
                        <label for="tap_privacy_name"><?php esc_html_e('Nombre (opcional)', 'travel-agency-platform'); ?></label>
                        <input type="text" id="tap_privacy_name" name="name" class="tap-input" autocomplete="name">
                    </div>
                </div>

                <div class="tap-form-group">
                    <span class="tap-field-label"><?php esc_html_e('Derechos que desea ejercer', 'travel-agency-platform'); ?> *</span>
                    <div class="tap-privacy-rights">
                        <?php foreach (self::rights_map() as $key => $label): ?>
                        <label class="tap-check-label">
                            <input type="checkbox" name="rights[]" value="<?php echo esc_attr($key); ?>">
                            <?php echo esc_html($label); ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="tap-form-group">
                    <label for="tap_privacy_details"><?php esc_html_e('Detalles de su solicitud', 'travel-agency-platform'); ?> *</label>
                    <textarea id="tap_privacy_details" name="details" class="tap-input" rows="4" required></textarea>
                </div>

                <div class="tap-form-group">
                    <button type="submit" class="tap-btn tap-btn-primary"><?php esc_html_e('Enviar solicitud', 'travel-agency-platform'); ?></button>
                </div>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    /* ===== Consent ===== */

    public static function consent_shortcode($atts) {
        $atts = shortcode_atts(['scope' => 'booking'], $atts);
        return self::consent_field($atts['scope']);
    }

    public static function consent_field($scope = 'booking') {
        $url = self::policy_url();
        ob_start();
        ?>
        <label class="tap-check-label tap-privacy-consent">
            <input type="checkbox" name="tap_privacy_consent" value="1" required>
            <span class="tap-privacy-consent-text"><?php echo wp_kses_post(sprintf(/* translators: %s: enlace al aviso de privacidad */ __('Acepto el <a href="%s" target="_blank" rel="noopener">Aviso de Privacidad</a> y consiento el tratamiento de mis datos personales para gestionar esta solicitud.', 'travel-agency-platform'), esc_url($url))); ?></span>
        </label>
        <?php
        return ob_get_clean();
    }

    /** IPs are personal data: store a salted hash, never the raw address. */
    public static function hash_ip($ip) {
        $ip = trim((string) $ip);
        if ('' === $ip) { return ''; }
        return hash_hmac('sha256', $ip, wp_salt('auth'));
    }

    /** Convert legacy raw IPs to salted hashes (idempotent, batched). */
    public static function hash_legacy_ips($limit = 100) {
        global $wpdb;
        $limit = max(1, (int) $limit);
        $done = 0;
        // Table => IP column (internal constants only). Includes the tables
        // that historically stored raw addresses (leads, affiliate clicks,
        // waivers) so their legacy rows are hashed on the next migration.
        $targets = [
            'tap_consents' => 'ip',
            'tap_privacy_requests' => 'ip',
            'tap_audit_log' => 'ip',
            'tap_leads' => 'ip',
            'tap_affiliate_clicks' => 'ip',
            'tap_waivers' => 'ip_address',
        ];
        foreach ($targets as $table => $col) {
            $full = $wpdb->prefix . $table;
            $cols = $wpdb->get_col("DESCRIBE {$full}");
            if (!in_array($col, $cols, true)) { continue; }
            while (true) {
                // Filter valid raw IPs in SQL so legacy garbage (e.g. "unknown")
                // cannot fill the batch and leave real addresses unhashed.
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, {$col} AS ip FROM {$full}
                     WHERE {$col} <> '' AND {$col} IS NOT NULL
                       AND {$col} NOT REGEXP '^[0-9a-f]{64}$'
                       AND INET6_ATON({$col}) IS NOT NULL
                     ORDER BY id ASC LIMIT %d",
                    $limit
                ));
                if (!$rows) { break; }
                $progress = 0;
                foreach ((array) $rows as $row) {
                    if (!filter_var($row->ip, FILTER_VALIDATE_IP)) { continue; }
                    if ($wpdb->update($full, [$col => self::hash_ip($row->ip)], ['id' => (int) $row->id])) {
                        ++$done;
                        ++$progress;
                    }
                }
                if (count($rows) < $limit || 0 === $progress) { break; }
            }
        }
        return $done;
    }

    public static function record_consent($email, $scope, $wp_user_id = 0) {
        if (!is_email($email) || !in_array($scope, self::SCOPES, true)) return 0;

        global $wpdb;
        $result = $wpdb->insert($wpdb->prefix . 'tap_consents', [
            'user_id'        => max(0, (int) $wp_user_id),
            'email'          => sanitize_email($email),
            'scope'          => $scope,
            'policy_version' => self::POLICY_VERSION,
            'ip'             => self::hash_ip(isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : ''),
        ]);
        return $result ? (int) $wpdb->insert_id : 0;
    }

    public static function has_consent($email, $scope) {
        if (!is_email($email) || !in_array($scope, self::SCOPES, true)) return false;

        global $wpdb;
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}tap_consents WHERE email = %s AND scope = %s",
            sanitize_email($email),
            $scope
        ));
        return $count > 0;
    }

    /** Consent log with search and pagination for audits. */
    public static function consents($search = '', $paged = 1, $per_page = 30) {
        global $wpdb;
        $where = '1=1';
        $args = [];
        if ('' !== (string) $search) {
            $where .= ' AND (email LIKE %s OR scope LIKE %s)';
            $like = '%' . $wpdb->esc_like((string) $search) . '%';
            $args = [$like, $like];
        }
        $total = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'tap_consents WHERE ' . $where, $args
        ));
        $args[] = max(1, (int) $per_page);
        $args[] = (max(1, (int) $paged) - 1) * max(1, (int) $per_page);
        return [
            'items' => $wpdb->get_results($wpdb->prepare(
                'SELECT * FROM ' . $wpdb->prefix . 'tap_consents WHERE ' . $where
                . ' ORDER BY id DESC LIMIT %d OFFSET %d', $args
            )),
            'total' => $total,
        ];
    }

    public static function recent_consents($limit = 50) {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$wpdb->prefix}tap_consents ORDER BY id DESC LIMIT %d", max(1, (int) $limit))
        );
    }

    /* ===== ARCO requests ===== */

    public static function save_request($email, $rights, $details, $name = '') {
        if (!is_email($email)) return new WP_Error('tap_bad_email', __('Ingresa un correo electrónico válido.', 'travel-agency-platform'));

        $rights = (array) $rights;
        $clean_rights = [];
        foreach ($rights as $right) {
            if (isset(self::rights_map()[$right])) $clean_rights[] = $right;
        }
        if (!$clean_rights) {
            return new WP_Error('tap_no_rights', __('Selecciona al menos un derecho.', 'travel-agency-platform'));
        }
        if (mb_strlen($details) < 10) {
            return new WP_Error('tap_short_details', __('Describe brevemente tu solicitud.', 'travel-agency-platform'));
        }

        global $wpdb;
        $user_id = is_user_logged_in() ? get_current_user_id() : 0;
        $result = $wpdb->insert($wpdb->prefix . 'tap_privacy_requests', [
            'user_id'    => (int) $user_id,
            'email'      => sanitize_email($email),
            'name'       => sanitize_text_field($name),
            'rights'     => implode(',', $clean_rights),
            'details'    => sanitize_textarea_field($details),
            'status'     => 'pending',
            'ip'         => self::hash_ip(isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : ''),
        ]);
        return $result ? (int) $wpdb->insert_id : new WP_Error('tap_db_error', __('No se pudo guardar la solicitud.', 'travel-agency-platform'));
    }

    /** Per-IP and per-email throttle for the public ARCO form. */
    public static function request_rate_limited($email = '') {
        if (!class_exists('TAP_Rate_Limit')) {
            return false;
        }
        if (TAP_Rate_Limit::too_many('privacy_request', 5, HOUR_IN_SECONDS)) {
            return true;
        }
        $email = strtolower(trim((string) $email));
        if ('' !== $email
            && TAP_Rate_Limit::too_many('privacy_request_email', 3, HOUR_IN_SECONDS, md5($email))) {
            return true;
        }
        return false;
    }

    public static function handle_request() {
        if (!isset($_POST['_tap_privacy_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_tap_privacy_nonce'])), 'tap_privacy_request')) {
            wp_safe_redirect(add_query_arg('privacy', 'error', self::policy_url()));
            exit;
        }
        // Honeypot: pretend success for bots without storing a request.
        if (!empty($_POST['tap_hp'])) {
            wp_safe_redirect(add_query_arg('privacy', 'ok', self::policy_url()));
            exit;
        }

        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        if (self::request_rate_limited($email)) {
            wp_safe_redirect(add_query_arg('privacy', 'error', self::policy_url()));
            exit;
        }
        $rights  = isset($_POST['rights']) && is_array($_POST['rights']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['rights'])) : [];
        $details = sanitize_textarea_field(wp_unslash($_POST['details'] ?? ''));
        $name    = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));

        $result = self::save_request($email, $rights, $details, $name);
        $status = is_wp_error($result) ? 'error' : 'ok';

        wp_safe_redirect(add_query_arg('privacy', $status, self::policy_url()));
        exit;
    }

    public static function all_requests($status = '', $paged = 1, $per_page = 30) {
        global $wpdb;
        $where = '1=1';
        $args = [];
        if (in_array($status, ['pending', 'done'], true)) {
            $where .= ' AND status = %s';
            $args[] = $status;
        }
        $total = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'tap_privacy_requests WHERE ' . $where, $args
        ));
        $args[] = max(1, (int) $per_page);
        $args[] = (max(1, (int) $paged) - 1) * max(1, (int) $per_page);
        return [
            'items' => $wpdb->get_results($wpdb->prepare(
                'SELECT * FROM ' . $wpdb->prefix . 'tap_privacy_requests WHERE ' . $where
                . ' ORDER BY id DESC LIMIT %d OFFSET %d', $args
            )),
            'total' => $total,
        ];
    }

    public static function get_request($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . $wpdb->prefix . 'tap_privacy_requests WHERE id = %d', (int) $id
        ));
    }

    public static function mark_handled($request_id, $note = '') {
        $request_id = (int) $request_id;
        if ($request_id <= 0) return false;

        global $wpdb;
        $ok = (bool) $wpdb->update(
            $wpdb->prefix . 'tap_privacy_requests',
            [
                'status' => 'done',
                'handled_at' => current_time('mysql'),
                'handled_by' => get_current_user_id(),
                'handled_note' => '' !== trim((string) $note) ? sanitize_textarea_field($note) : null,
            ],
            ['id' => $request_id]
        );
        if ($ok && class_exists('TAP_Audit_Log')) {
            TAP_Audit_Log::log('privacy_request_handled', 'privacy_request', $request_id, (string) $note);
        }
        return $ok;
    }

    /** Build the data package for an ARCO request (Ley 8968). */
    public static function export_request($id) {
        $req = self::get_request($id);
        if (!$req) { return new WP_Error('not_found', __('Solicitud no encontrada.', 'travel-agency-platform')); }
        $groups = self::export_personal_data((string) $req->email);
        $data = [
            'request' => [
                'id' => (int) $req->id,
                'email' => $req->email,
                'name' => $req->name,
                'rights' => self::rights_labels($req->rights),
                'details' => $req->details,
                'created_at' => $req->created_at,
                'handled_at' => $req->handled_at,
                'handled_note' => $req->handled_note,
            ],
            'groups' => $groups,
            'generated_at' => current_time('c'),
        ];
        return wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /** Stream the ARCO package to an authorized operator. */
    public static function handle_export() {
        if (!current_user_can('tap_manage_settings') && !current_user_can('manage_options')) {
            wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform'));
        }
        $id = absint($_GET['request_id'] ?? 0);
        check_admin_referer('tap_privacy_export_' . $id);
        $json = self::export_request($id);
        if (is_wp_error($json)) { wp_die(esc_html($json->get_error_message()), '', ['response' => 404]); }
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'tap_privacy_requests', ['exported_at' => current_time('mysql')], ['id' => $id]);
        if (class_exists('TAP_Audit_Log')) {
            TAP_Audit_Log::log('privacy_request_exported', 'privacy_request', $id, 'Ley 8968');
        }
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="tap-arco-' . (int) $id . '-' . gmdate('Ymd-His') . '.json"');
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON export
        exit;
    }

    public static function rights_label($key) {
        $labels = self::rights_map();
		return $labels[$key] ?? $key;
    }

    public static function rights_labels($csv) {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $csv))) as $key) {
            $labels = self::rights_map();
			if (isset($labels[$key])) $out[] = $labels[$key];
        }
        return $out;
    }

    /* ===== Email footer ===== */

    /* ===== Marketing consent + one-click unsubscribe ===== */

    public static function optout_table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_email_optouts';
    }

    /** Signed, stable unsubscribe token (no expiry: email links live forever). */
    public static function unsubscribe_token($email) {
        return hash_hmac('sha256', strtolower(sanitize_email($email)), wp_salt('auth'));
    }

    public static function unsubscribe_url($email) {
        return add_query_arg([
            'tap_unsub' => self::unsubscribe_token($email),
            'e'         => rawurlencode(strtolower(sanitize_email($email))),
        ], home_url('/'));
    }

    public static function opt_out($email) {
        global $wpdb;
        $email = strtolower(sanitize_email($email));
        if (!is_email($email)) { return false; }
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::optout_table() . ' WHERE email = %s', $email
        ));
        if ($exists) { return true; }
        return false !== $wpdb->insert(self::optout_table(), ['email' => $email]);
    }

    public static function is_opted_out($email) {
        global $wpdb;
        $email = strtolower(sanitize_email($email));
        if (!is_email($email)) { return true; }
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::optout_table() . ' WHERE email = %s', $email
        )) > 0;
    }

    /**
     * May we send marketing email to this address? An explicit marketing
     * consent, a lead/newsletter signup (both are themselves opt-ins) and no
     * recorded opt-out. Plain WordPress users with no signup are excluded.
     */
    public static function marketing_ok($email) {
        if (!is_email($email) || self::is_opted_out($email)) { return false; }
        if (self::has_consent($email, 'marketing') || self::has_consent($email, 'lead')) { return true; }
        $signups = get_option('tap_newsletter_signups', []);
        return is_array($signups) && isset($signups[strtolower(sanitize_email($email))]);
    }

    /** Handle the unsubscribe link before any output is sent. */
    public static function handle_unsubscribe() {
        if (!isset($_GET['tap_unsub'], $_GET['e'])) { return; }
        $email = sanitize_email(wp_unslash($_GET['e']));
        $token = sanitize_text_field(wp_unslash($_GET['tap_unsub']));
        if (!is_email($email) || !hash_equals(self::unsubscribe_token($email), $token)) {
            wp_die(esc_html__('Enlace de baja no válido.', 'travel-agency-platform'), '', ['response' => 400]);
        }
        self::opt_out($email);
        wp_die(
            '<p>' . esc_html__('Te has dado de baja de los correos de marketing.', 'travel-agency-platform') . '</p>',
            esc_html__('Baja confirmada', 'travel-agency-platform'),
            ['response' => 200]
        );
    }

    public static function email_footer() {
        $contact = self::contact_email();
        $url = self::policy_url();
        $sep = '<br>-----------------------------------<br>';
        $note = sprintf(
            /* translators: 1: enlace al aviso de privacidad, 2: dirección de correo de contacto */
            __('Procesamos tus datos personales de acuerdo con nuestro <a href="%1$s">Aviso de Privacidad</a>. Puedes ejercer tus derechos de acceso, rectificación, supresión u oposición escribiendo a <a href="mailto:%2$s">%2$s</a>.', 'travel-agency-platform'),
            esc_url($url),
            esc_attr($contact)
        );
        return $sep . '<p style="font-size:12px;color:#6b7280;">' . $note . '</p>';
    }

    /* ===== WP core privacy (exporters / erasers) ===== */

    public static function register_exporter(array $exporters) {
        $exporters[] = [
            'exporter_friendly_name' => __('Travel Agency Platform', 'travel-agency-platform'),
            'callback'               => [__CLASS__, 'export_personal_data'],
        ];
        return $exporters;
    }

    public static function register_eraser(array $erasers) {
        $erasers[] = [
            'eraser_friendly_name' => __('Travel Agency Platform', 'travel-agency-platform'),
            'callback'             => [__CLASS__, 'erase_personal_data'],
        ];
        return $erasers;
    }

    /** Agencies where this user is the registered owner (never employees). */
    private static function owned_agency_ids($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) { return []; }
        // Include trashed agencies so their KYC files and payout meta are also
        // exported/erased; get_posts() with 'any' excludes trash.
        $ids = get_posts([
            'post_type'      => 'tap_agency',
            'post_status'    => array_keys(get_post_stati()),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_key'       => '_tap_agency_user_id',
            'meta_value'     => $user_id,
        ]);
        return array_values(array_unique(array_map('intval', (array) $ids)));
    }

    /** Human label for the agency data groups exported below. */
    private static function kyc_status_label($status) {
        $map = [
            'pending'  => __('Pendiente', 'travel-agency-platform'),
            'approved' => __('Aprobado', 'travel-agency-platform'),
            'rejected' => __('Rechazado', 'travel-agency-platform'),
        ];
        return $map[$status] ?? (string) $status;
    }

    public static function export_personal_data($email, $page = 1) {
        global $wpdb;
        $email  = sanitize_email($email);
        $user   = get_user_by('email', $email);
        $user_id = $user ? (int) $user->ID : 0;

        $groups = [];

        // Bookings (linked by account or printed guest email).
        $bookings = $wpdb->get_results($wpdb->prepare(
            "SELECT b.*, u.user_email linked_email
             FROM {$wpdb->prefix}tap_bookings b
             LEFT JOIN {$wpdb->users} u ON b.client_id = u.ID
             WHERE (b.client_id = %d AND %d > 0) OR b.guest_email = %s
             ORDER BY b.id",
            $user_id, $user_id, $email
        ));
        $b_items = [];
        foreach ((array) $bookings as $b) {
            $b_items[] = [
                'group_id'    => 'tap_bookings',
                'group_label' => __('Travel bookings', 'travel-agency-platform'),
                'item_id'     => 'booking-' . (int) $b->id,
                'data'        => [
                    ['name' => __('Código', 'travel-agency-platform'), 'value' => $b->booking_code],
                    ['name' => __('Estado', 'travel-agency-platform'), 'value' => $b->status],
                    ['name' => __('Pago', 'travel-agency-platform'), 'value' => $b->payment_status],
                    ['name' => __('Servicio', 'travel-agency-platform'), 'value' => $b->service_type . ' #' . (int) $b->service_id],
                    ['name' => __('Entrada', 'travel-agency-platform'), 'value' => $b->check_in],
                    ['name' => __('Salida', 'travel-agency-platform'), 'value' => $b->check_out],
                    ['name' => __('Total', 'travel-agency-platform'), 'value' => (string) $b->total_amount],
                    ['name' => __('Invitado', 'travel-agency-platform'), 'value' => ($b->guest_name ?? '') . ' ' . ($b->guest_email ?? '')],
                ],
            ];
        }
        if ($b_items) {
            $groups[] = ['data' => $b_items, 'done' => true];
        }

        // Public traveller profile and follow graph.
        if ($user_id) {
            $social_items = [];
            $social_meta = [
                'tap_public_profile' => __('Perfil público activo', 'travel-agency-platform'),
                'tap_public_slug'    => __('Nombre público', 'travel-agency-platform'),
                'tap_public_city'    => __('Ciudad', 'travel-agency-platform'),
                'tap_public_bio'     => __('Biografía pública', 'travel-agency-platform'),
                'tap_public_avatar_id' => __('Avatar público', 'travel-agency-platform'),
            ];
            $social_data = [];
            foreach ($social_meta as $meta_key => $label) {
                $value = (string) get_user_meta($user_id, $meta_key, true);
                if ('' !== $value) {
                    $social_data[] = ['name' => $label, 'value' => $value];
                }
            }
            $follows_tbl = $wpdb->prefix . 'tap_follows';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $follows_tbl)) === $follows_tbl) {
                $following = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$follows_tbl} WHERE follower_id = %d", $user_id));
                $followers = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$follows_tbl} WHERE target_type = 'user' AND target_id = %d", $user_id));
                $social_data[] = ['name' => __('Cuentas que sigue', 'travel-agency-platform'), 'value' => (string) $following];
                $social_data[] = ['name' => __('Seguidores', 'travel-agency-platform'), 'value' => (string) $followers];
            }
            $rec_tbl = $wpdb->prefix . 'tap_recommendations';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rec_tbl)) === $rec_tbl) {
                $rec_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$rec_tbl} WHERE user_id = %d", $user_id));
                $social_data[] = ['name' => __('Recomendaciones de servicios', 'travel-agency-platform'), 'value' => (string) $rec_count];
            }
            $blocked = get_user_meta($user_id, 'tap_blocked_users', true);
            if (is_array($blocked) && $blocked) {
                $social_data[] = ['name' => __('Usuarios bloqueados', 'travel-agency-platform'), 'value' => (string) count($blocked)];
            }
            $rep_tbl = $wpdb->prefix . 'tap_profile_reports';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rep_tbl)) === $rep_tbl) {
                $rep_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$rep_tbl} WHERE reporter_id = %d OR target_user_id = %d", $user_id, $user_id));
                if ($rep_count > 0) {
                    $social_data[] = ['name' => __('Reportes de perfiles', 'travel-agency-platform'), 'value' => (string) $rep_count];
                }
            }
            if ($social_data) {
                $social_items[] = [
                    'group_id'    => 'tap_social',
                    'group_label' => __('Perfil público y comunidad', 'travel-agency-platform'),
                    'item_id'     => 'social-' . $user_id,
                    'data'        => $social_data,
                ];
            }
            if ($social_items) {
                $groups[] = ['data' => $social_items, 'done' => true];
            }
        }

        // Contact leads.
        $leads = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_leads WHERE email = %s ORDER BY id",
            $email
        ));
        $l_items = [];
        foreach ((array) $leads as $l) {
            $l_items[] = [
                'group_id'    => 'tap_leads',
                'group_label' => __('Contact messages', 'travel-agency-platform'),
                'item_id'     => 'lead-' . (int) $l->id,
                'data'        => [
                    ['name' => __('Nombre', 'travel-agency-platform'), 'value' => $l->name],
                    ['name' => __('Correo', 'travel-agency-platform'), 'value' => $l->email],
                    ['name' => __('Teléfono', 'travel-agency-platform'), 'value' => $l->phone ?? ''],
                    ['name' => __('Mensaje', 'travel-agency-platform'), 'value' => $l->message ?? ''],
                    ['name' => __('Fecha', 'travel-agency-platform'), 'value' => $l->created_at],
                ],
            ];
        }
        if ($l_items) {
            $groups[] = ['data' => $l_items, 'done' => true];
        }

        // Explicit consents recorded for this email.
        $consents = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_consents WHERE email = %s ORDER BY id",
            $email
        ));
        $c_items = [];
        foreach ((array) $consents as $c) {
            $c_items[] = [
                'group_id'    => 'tap_consents',
                'group_label' => __('Privacy consents', 'travel-agency-platform'),
                'item_id'     => 'consent-' . (int) $c->id,
                'data'        => [
                    ['name' => __('Alcance', 'travel-agency-platform'), 'value' => $c->scope],
                    ['name' => __('Versión política', 'travel-agency-platform'), 'value' => $c->policy_version],
                    ['name' => __('Fecha', 'travel-agency-platform'), 'value' => $c->created_at],
                ],
            ];
        }
        if ($c_items) {
            $groups[] = ['data' => $c_items, 'done' => true];
        }

        // Reviews written by the account.
        if ($user_id) {
            $reviews = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}tap_reviews WHERE user_id = %d ORDER BY id",
                $user_id
            ));
            $r_items = [];
            foreach ((array) $reviews as $r) {
                $r_items[] = [
                    'group_id'    => 'tap_reviews',
                    'group_label' => __('Reviews', 'travel-agency-platform'),
                    'item_id'     => 'review-' . (int) $r->id,
                    'data'        => [
                        ['name' => __('Servicio', 'travel-agency-platform'), 'value' => $r->service_type . ' #' . (int) $r->service_id],
                        ['name' => __('Valoración', 'travel-agency-platform'), 'value' => (string) $r->rating],
                        ['name' => __('Título', 'travel-agency-platform'), 'value' => $r->title ?? ''],
                        ['name' => __('Contenido', 'travel-agency-platform'), 'value' => $r->content ?? ''],
                        ['name' => __('Fecha', 'travel-agency-platform'), 'value' => $r->created_at],
                    ],
                ];
            }
            if ($r_items) {
                $groups[] = ['data' => $r_items, 'done' => true];
            }
        }

        // Agency-owned data: KYC documents, payout details and legal evidence.
        $agency_ids = self::owned_agency_ids($user_id);
        if ($agency_ids) {
            $kyc_items = [];
            $payout_items = [];
            foreach ($agency_ids as $agency_id) {
                if (class_exists('TAP_KYC_Docs')) {
                    foreach ((array) TAP_KYC_Docs::for_agency($agency_id) as $doc) {
                        $kyc_items[] = [
                            'group_id'    => 'tap_kyc_documents',
                            'group_label' => __('Agency KYC documents', 'travel-agency-platform'),
                            'item_id'     => 'kyc-' . (int) $doc->id,
                            'data'        => [
                                ['name' => __('Agencia', 'travel-agency-platform'), 'value' => '#' . (int) $agency_id],
                                ['name' => __('Tipo', 'travel-agency-platform'), 'value' => TAP_KYC_Docs::types()[$doc->doc_type] ?? $doc->doc_type],
                                ['name' => __('Archivo', 'travel-agency-platform'), 'value' => $doc->file_name],
                                ['name' => __('Estado', 'travel-agency-platform'), 'value' => self::kyc_status_label($doc->status)],
                                ['name' => __('Subido', 'travel-agency-platform'), 'value' => $doc->uploaded_at],
                                ['name' => __('Nota de revisión', 'travel-agency-platform'), 'value' => (string) ($doc->reviewer_note ?? '')],
                            ],
                        ];
                    }
                }
                if (class_exists('TAP_Agency_Payouts')) {
                    $payout = TAP_Agency_Payouts::payout_details($agency_id);
                    if (array_filter($payout, static function ($value) {
                        return '' !== trim((string) $value);
                    })) {
                        $payout_items[] = [
                            'group_id'    => 'tap_agency_payout_details',
                            'group_label' => __('Agency payout details', 'travel-agency-platform'),
                            'item_id'     => 'payout-agency-' . (int) $agency_id,
                            'data'        => [
                                ['name' => __('Agencia', 'travel-agency-platform'), 'value' => '#' . (int) $agency_id],
                                ['name' => __('Titular', 'travel-agency-platform'), 'value' => $payout['holder']],
                                ['name' => __('Método', 'travel-agency-platform'), 'value' => TAP_Agency_Payouts::payout_method_label($payout['method'])],
                                ['name' => __('Banco', 'travel-agency-platform'), 'value' => $payout['bank']],
                                ['name' => __('Tipo de cuenta', 'travel-agency-platform'), 'value' => $payout['account_type']],
                                ['name' => __('Número de cuenta', 'travel-agency-platform'), 'value' => $payout['account_number']],
                                ['name' => __('IBAN', 'travel-agency-platform'), 'value' => $payout['iban']],
                                ['name' => __('SWIFT/BIC', 'travel-agency-platform'), 'value' => $payout['swift']],
                                ['name' => __('Moneda', 'travel-agency-platform'), 'value' => $payout['currency']],
                                ['name' => __('Notas', 'travel-agency-platform'), 'value' => $payout['notes']],
                            ],
                        ];
                    }
                }
            }
            if ($kyc_items) {
                $groups[] = ['data' => $kyc_items, 'done' => true];
            }
            if ($payout_items) {
                $groups[] = ['data' => $payout_items, 'done' => true];
            }
        }

        // Legal acceptances signed by this account or guest email.
        $accept_sql = 'SELECT * FROM ' . $wpdb->prefix . 'tap_legal_acceptances WHERE user_id = %d';
        $accept_args = [$user_id];
        if ('' !== $email) {
            $accept_sql .= ' OR guest_email = %s';
            $accept_args[] = $email;
        }
        $accept_sql .= ' ORDER BY id';
        $accepts = $user_id || '' !== $email ? $wpdb->get_results($wpdb->prepare($accept_sql, $accept_args)) : [];
        $a_items = [];
        foreach ((array) $accepts as $a) {
            $a_items[] = [
                'group_id'    => 'tap_legal_acceptances',
                'group_label' => __('Legal acceptances', 'travel-agency-platform'),
                'item_id'     => 'acceptance-' . (int) $a->id,
                'data'        => [
                    ['name' => __('Documento', 'travel-agency-platform'), 'value' => $a->doc_key],
                    ['name' => __('Versión', 'travel-agency-platform'), 'value' => (string) $a->version],
                    ['name' => __('Contexto', 'travel-agency-platform'), 'value' => $a->context],
                    ['name' => __('Firmante', 'travel-agency-platform'), 'value' => $a->signer_name],
                    ['name' => __('Fecha', 'travel-agency-platform'), 'value' => $a->accepted_at],
                ],
            ];
        }
        if ($a_items) {
            $groups[] = ['data' => $a_items, 'done' => true];
        }

        return ['data' => $groups, 'done' => true];
    }

    /** Remove PII from child rows of a booking during an ARCO erasure. */
    private static function erase_booking_children($booking_id, $keep_records) {
        global $wpdb;
        $booking_id = (int) $booking_id;
        $prefix = $wpdb->prefix;
        if ($keep_records) {
            // Invoice snapshots freeze guest name/email: drop the snapshot only.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$prefix}tap_invoices SET snapshot = NULL WHERE booking_id = %d", $booking_id
            ));
            $wpdb->query($wpdb->prepare(
                "UPDATE {$prefix}tap_disputes SET guest_email = '' WHERE booking_id = %d", $booking_id
            ));
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$prefix}tap_legal_acceptances WHERE booking_id = %d", $booking_id
            ));
            return;
        }
        foreach ([
            'tap_invoices', 'tap_chat_messages', 'tap_travel_insurance',
            'tap_waivers', 'tap_legal_acceptances', 'tap_disputes',
        ] as $table) {
            $wpdb->delete($prefix . $table, ['booking_id' => $booking_id]);
        }
    }

    public static function erase_personal_data($email, $page = 1) {
        global $wpdb;
        $email   = sanitize_email($email);
        $user    = get_user_by('email', $email);
        $user_id = $user ? (int) $user->ID : 0;

        $removed = 0;

        // Leads: hard delete the row (contact requests are transient data).
        $removed += (int) $wpdb->delete($wpdb->prefix . 'tap_leads', ['email' => $email]);

        // Consents: the record of the consent itself is deleted with it.
        $removed += (int) $wpdb->delete($wpdb->prefix . 'tap_consents', ['email' => $email]);

        // Reviews: textual personal data, remove when owned by the account.
        if ($user_id) {
            $removed += (int) $wpdb->delete($wpdb->prefix . 'tap_reviews', ['user_id' => $user_id]);
            // Community: public profile settings and follow graph.
            $follows_tbl = $wpdb->prefix . 'tap_follows';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $follows_tbl)) === $follows_tbl) {
                $follow_targets = $wpdb->get_results($wpdb->prepare(
                    "SELECT DISTINCT target_type, target_id FROM {$follows_tbl} WHERE follower_id = %d",
                    $user_id
                ));
                $following_ids = (array) $wpdb->get_results($wpdb->prepare(
                    "SELECT DISTINCT follower_id FROM {$follows_tbl} WHERE target_type = 'user' AND target_id = %d",
                    $user_id
                ));
                $removed += (int) $wpdb->delete($follows_tbl, ['follower_id' => $user_id], ['%d']);
                $removed += (int) $wpdb->delete($follows_tbl, ['target_type' => 'user', 'target_id' => $user_id], ['%s', '%d']);
                if (class_exists('TAP_Follows')) {
                    foreach ((array) $follow_targets as $ft) {
                        TAP_Follows::invalidate((string) $ft->target_type, (int) $ft->target_id);
                    }
                    TAP_Follows::invalidate('user', (int) $user_id);
                    foreach ((array) $following_ids as $fl) {
                        // The follower's own counters are not cached, nothing else to purge.
                        unset($fl);
                    }
                }
            }
            $rec_tbl = $wpdb->prefix . 'tap_recommendations';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rec_tbl)) === $rec_tbl) {
                $removed += (int) $wpdb->delete($rec_tbl, ['user_id' => $user_id], ['%d']);
            }
            if (class_exists('TAP_Social_Profiles')) {
                TAP_Social_Profiles::remove_avatar($user_id);
            }
            foreach (['tap_public_profile', 'tap_public_slug', 'tap_public_city', 'tap_public_bio', 'tap_public_avatar_id', 'tap_blocked_users'] as $social_meta_key) {
                delete_user_meta($user_id, $social_meta_key);
            }
            $rep_tbl = $wpdb->prefix . 'tap_profile_reports';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rep_tbl)) === $rep_tbl) {
                $removed += (int) $wpdb->delete($rep_tbl, ['reporter_id' => $user_id], ['%d']);
                $removed += (int) $wpdb->delete($rep_tbl, ['target_user_id' => $user_id], ['%d']);
            }
        }

        // Bookings keep operational rows but all PII is anonymised; guest
        // bookings owned purely by this email are wiped entirely.
        $guest_rows = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}tap_bookings WHERE client_id = 0 AND guest_email = %s",
            $email
        ));
        foreach ((array) $guest_rows as $bid) {
            self::erase_booking_children((int) $bid, false);
            // Booking metadata can hold payer details and must not outlive
            // the erased booking (it also sits in the shared postmeta table).
            if (class_exists('TAP_Booking_Meta')) {
                TAP_Booking_Meta::delete_all_for_booking((int) $bid);
            }
            $removed += (int) $wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => (int) $bid]);
            TAP_Booking::forget_booking((int) $bid);
        }
        if ($user_id) {
            $user_booking_ids = $wpdb->get_col($wpdb->prepare(
                'SELECT id FROM ' . $wpdb->prefix . 'tap_bookings WHERE client_id = %d', $user_id
            ));
            foreach ((array) $user_booking_ids as $bid) {
                self::erase_booking_children((int) $bid, true);
            }
            $removed += (int) $wpdb->update(
                $wpdb->prefix . 'tap_bookings',
                ['guest_name' => '', 'guest_email' => ''],
                ['client_id' => $user_id]
            );
        }

        // Agency owner: remove identity files and bank details. Legal
        // acceptances are retained as compliance evidence (with a notice).
        $agency_ids = self::owned_agency_ids($user_id);
        foreach ($agency_ids as $agency_id) {
            if (class_exists('TAP_KYC_Docs')) {
                $removed += TAP_KYC_Docs::delete_for_agency($agency_id);
            }
            if (class_exists('TAP_Agency_Payouts')) {
                $removed += TAP_Agency_Payouts::delete_payout_details($agency_id);
            }
        }

        $legal_sql = 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'tap_legal_acceptances WHERE user_id = %d';
        $legal_args = [$user_id];
        if ('' !== $email) {
            $legal_sql .= ' OR guest_email = %s';
            $legal_args[] = $email;
        }
        $legal_count = ($user_id || '' !== $email) ? (int) $wpdb->get_var($wpdb->prepare($legal_sql, $legal_args)) : 0;
        $messages = [];
        if ($legal_count > 0) {
            $messages[] = __('Las aceptaciones legales se conservan como evidencia de cumplimiento; no se eliminan con la supresión de la cuenta.', 'travel-agency-platform');
        }

        return [
            'items_removed'  => (bool) $removed,
            'items_retained' => $legal_count > 0,
            'messages'       => $messages,
            'done'           => true,
        ];
    }

    /* ===== Admin ===== */

    public static function add_admin_menu() {
        add_submenu_page(
            'travel-platform',
            __('Privacidad', 'travel-agency-platform'),
            __('Privacidad', 'travel-agency-platform'),
            'tap_manage_settings',
            'tap-privacy',
            [__CLASS__, 'privacy_page']
        );
        if (class_exists('TAP_Endpoint_Inventory')) {
            add_submenu_page(
                'travel-platform',
                __('Inventario de endpoints', 'travel-agency-platform'),
                __('Inventario de endpoints', 'travel-agency-platform'),
                'manage_options',
                'tap-endpoint-inventory',
                ['TAP_Endpoint_Inventory', 'render']
            );
        }
        if (class_exists('TAP_PII_Inventory')) {
            add_submenu_page(
                'travel-platform',
                __('Inventario de datos', 'travel-agency-platform'),
                __('Inventario de datos', 'travel-agency-platform'),
                'tap_manage_settings',
                'tap-pii-inventory',
                ['TAP_PII_Inventory', 'render']
            );
        }
    }

    public static function register_settings() {
        register_setting('tap_privacy_group', 'tap_privacy_contact', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_email',
        ]);
    }

    /** Full ARCO case file: evidence, resolution and data export. */
    public static function request_detail($id) {
        if (!current_user_can('tap_manage_settings')) {
            wp_die(esc_html__('No tienes permisos para acceder.', 'travel-agency-platform'));
        }
        $req = self::get_request($id);
        if (!$req) {
            return '<div class="wrap"><h1>' . esc_html__('Solicitud no encontrada.', 'travel-agency-platform') . '</h1></div>';
        }
        $handler = $req->handled_by ? get_userdata((int) $req->handled_by) : null;
        $export_url = wp_nonce_url(admin_url('admin-post.php?action=tap_privacy_export&request_id=' . (int) $req->id), 'tap_privacy_export_' . (int) $req->id);
        ob_start();
        echo '<div class="wrap"><p><a href="' . esc_url(admin_url('admin.php?page=tap-privacy')) . '">&larr; '
            . esc_html__('Volver a solicitudes', 'travel-agency-platform') . '</a></p>';
        echo '<h1>' . esc_html(sprintf(__('Solicitud de datos #%d', 'travel-agency-platform'), (int) $req->id)) . '</h1>';
        echo '<table class="form-table"><tbody>';
        foreach ([
            __('Correo', 'travel-agency-platform') => $req->email,
            __('Nombre', 'travel-agency-platform') => $req->name ?: '—',
            __('Derechos solicitados', 'travel-agency-platform') => implode(', ', self::rights_labels($req->rights)),
            __('Detalles', 'travel-agency-platform') => $req->details ?: '—',
            __('Recibida', 'travel-agency-platform') => self::format_dt($req->created_at),
            __('Dirección IP', 'travel-agency-platform') => $req->ip ?: '—',
            __('Estado', 'travel-agency-platform') => 'done' === $req->status ? __('Atendida', 'travel-agency-platform') : __('Pendiente', 'travel-agency-platform'),
            __('Atendida por', 'travel-agency-platform') => $handler ? $handler->display_name : '—',
            __('Fecha de resolución', 'travel-agency-platform') => self::format_dt($req->handled_at),
            __('Nota de resolución', 'travel-agency-platform') => $req->handled_note ?: '—',
            __('Datos exportados', 'travel-agency-platform') => self::format_dt($req->exported_at),
        ] as $label => $value) {
            echo '<tr><th>' . esc_html($label) . '</th><td>' . esc_html((string) $value) . '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<p><a class="button button-primary" href="' . esc_url($export_url) . '">'
            . esc_html__('Exportar datos personales (JSON)', 'travel-agency-platform') . '</a></p>';
        echo '<p class="description">' . esc_html__('La exportación queda registrada en la auditoría y en la fecha de esta solicitud.', 'travel-agency-platform') . '</p>';
        if ('done' !== $req->status) {
            echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=tap-privacy')) . '">'
                . wp_nonce_field('tap_privacy_mark', '_tap_privacy_nonce', true, false)
                . '<input type="hidden" name="request_id" value="' . (int) $req->id . '">'
                . '<textarea name="handled_note" rows="3" class="large-text" placeholder="'
                . esc_attr__('Describe cómo se resolvió la solicitud', 'travel-agency-platform') . '"></textarea>'
                . '<button class="button button-primary">' . esc_html__('Marcar atendida', 'travel-agency-platform') . '</button></form>';
        }
        echo '</div>';
        return ob_get_clean();
    }

    public static function privacy_page() {
        settings_errors();
        if (!current_user_can('tap_manage_settings')) {
            wp_die(__('No tienes permisos para acceder.', 'travel-agency-platform'));
        }

        if (isset($_POST['_tap_privacy_nonce'], $_POST['request_id']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_tap_privacy_nonce'])), 'tap_privacy_mark')) {
            self::mark_handled((int) $_POST['request_id'], (string) wp_unslash($_POST['handled_note'] ?? ''));
        }

        $status = 'pending';
        if (isset($_GET['status']) && in_array($_GET['status'], ['pending', 'done'], true)) {
            $status = sanitize_key(wp_unslash($_GET['status']));
        }
        $view_id = absint($_GET['view'] ?? 0);
        if ($view_id) {
            echo self::request_detail($view_id);
            return;
        }
        $paged = max(1, absint($_GET['paged'] ?? 1));
        $per_page = 30;
        $result = self::all_requests($status, $paged, $per_page);
        $requests = $result['items'];
        $cs = isset($_GET['cs']) ? sanitize_text_field(wp_unslash($_GET['cs'])) : '';
        $cpaged = max(1, absint($_GET['cpaged'] ?? 1));
        $consents_result = self::consents($cs, $cpaged, $per_page);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Privacidad y Datos Personales (Ley 8968)', 'travel-agency-platform'); ?></h1>

            <h2 class="nav-tab-wrapper">
                <?php foreach (['pending' => __('Pendientes', 'travel-agency-platform'), 'done' => __('Atendidas', 'travel-agency-platform')] as $key => $label): ?>
                    <a class="nav-tab <?php echo $status === $key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(['page' => 'tap-privacy', 'status' => $key], admin_url('admin.php'))); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </h2>

            <h2><?php esc_html_e('Solicitudes de derechos de datos', 'travel-agency-platform'); ?></h2>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('ID', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Fecha', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Correo', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Nombre', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Derechos', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Detalles', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Estado', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Acción', 'travel-agency-platform'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$requests): ?>
                        <tr><td colspan="8"><?php esc_html_e('No hay solicitudes.', 'travel-agency-platform'); ?></td></tr>
                    <?php else: foreach ($requests as $req): ?>
                        <tr>
                            <td><?php echo (int) $req->id; ?></td>
                            <td><?php echo esc_html(self::format_dt($req->created_at)); ?></td>
                            <td><a href="mailto:<?php echo esc_attr($req->email); ?>"><?php echo esc_html($req->email); ?></a></td>
                            <td><?php echo esc_html($req->name ?: '—'); ?></td>
                            <td>
                                <?php foreach (self::rights_labels($req->rights) as $label): ?>
                                    <span class="tap-status tap-status-<?php echo in_array($label, ['Acceso', 'Rectificación'], true) ? 'pending' : 'cancelled'; ?>"><?php echo esc_html($label); ?></span>
                                <?php endforeach; ?>
                            </td>
                            <td><?php echo esc_html(wp_trim_words((string) $req->details, 20)); ?></td>
                            <td><?php echo esc_html($req->status === 'done' ? __('Atendida', 'travel-agency-platform') : __('Pendiente', 'travel-agency-platform')); ?></td>
                            <td>
                                <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=tap-privacy&view=' . (int) $req->id)); ?>"><?php esc_html_e('Detalle', 'travel-agency-platform'); ?></a>
                                <?php if ($req->status !== 'done'): ?>
                                <form method="post" style="display:inline;">
                                    <?php wp_nonce_field('tap_privacy_mark', '_tap_privacy_nonce'); ?>
                                    <input type="hidden" name="request_id" value="<?php echo (int) $req->id; ?>">
                                    <input type="text" name="handled_note" class="small-text" placeholder="<?php echo esc_attr__('Nota de resolución', 'travel-agency-platform'); ?>">
                                    <button type="submit" class="button button-small"><?php esc_html_e('Marcar atendida', 'travel-agency-platform'); ?></button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
							<?php
                    endforeach;
endif;
					?>
                </tbody>
            </table>
            <?php echo TAP_Dashboard::paginate((int) $result['total'], $per_page, $paged); ?>

            <h2><?php esc_html_e('Registro de consentimientos', 'travel-agency-platform'); ?></h2>
            <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" style="margin:10px 0;">
                <input type="hidden" name="page" value="tap-privacy">
                <input type="hidden" name="status" value="<?php echo esc_attr($status); ?>">
                <input type="search" name="cs" value="<?php echo esc_attr($cs); ?>" placeholder="<?php echo esc_attr__('Correo o ámbito', 'travel-agency-platform'); ?>" class="regular-text">
                <button class="button"><?php esc_html_e('Filtrar', 'travel-agency-platform'); ?></button>
            </form>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('ID', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Fecha', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Correo', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Ámbito', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('Versión', 'travel-agency-platform'); ?></th>
                        <th><?php esc_html_e('IP', 'travel-agency-platform'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $consents = $consents_result['items']; ?>
                    <?php if (!$consents): ?>
                        <tr><td colspan="6"><?php esc_html_e('No hay consentimientos registrados.', 'travel-agency-platform'); ?></td></tr>
                    <?php else: foreach ($consents as $consent): ?>
                        <tr>
                            <td><?php echo (int) $consent->id; ?></td>
                            <td><?php echo esc_html(self::format_dt($consent->created_at)); ?></td>
                            <td><?php echo esc_html($consent->email); ?></td>
                            <td><?php echo esc_html($consent->scope); ?></td>
                            <td><?php echo esc_html($consent->policy_version); ?></td>
                            <td><?php echo esc_html($consent->ip ?: '—'); ?></td>
                        </tr>
							<?php
                    endforeach;
endif;
					?>
                </tbody>
            </table>
            <?php echo TAP_Dashboard::paginate((int) $consents_result['total'], $per_page, $cpaged, 'cpaged'); ?>

            <h2><?php esc_html_e('Configuración de contacto', 'travel-agency-platform'); ?></h2>
            <form method="post" action="options.php">
                <?php settings_fields('tap_privacy_group'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="tap_privacy_contact"><?php esc_html_e('Correo de contacto para datos personales', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <input type="email" id="tap_privacy_contact" name="tap_privacy_contact" class="regular-text" value="<?php echo esc_attr(get_option('tap_privacy_contact', '')); ?>">
                            <p class="description"><?php esc_html_e('Si se deja vacío se usa el correo del administrador del sitio.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    private static function format_dt($dt) {
        if (!$dt) return '—';
        return esc_html(date_i18n(get_option('date_format') . ' H:i', strtotime($dt)));
    }
}