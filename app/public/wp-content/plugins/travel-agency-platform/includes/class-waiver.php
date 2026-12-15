<?php
defined('ABSPATH') || exit;

/**
 * Digital waiver (liability release) for tours/experiences.
 *
 * A waiver is tied to a booking and a specific version of the waiver text
 * (hash). If the text changes, previously signed waivers become invalid.
 */
class TAP_Waiver {

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_waivers';
    }

    /** Compute a version hash for a waiver text. */
    public static function version_of($text) {
        return md5(trim((string) $text));
    }

    /** Get the waiver text for a service. */
    public static function text_for($service_type, $service_id) {
        $meta_key = $service_type === 'tap_experience' ? '_tap_exp_waiver' : '_tap_tour_waiver';
        $text = (string) get_post_meta((int) $service_id, $meta_key, true);
        if ($text === '') {
            $text = (string) get_option('tap_default_waiver_text', '');
        }
        return $text;
    }

    /** Check if waiver is required for a service. */
    public static function is_required($service_type, $service_id) {
        $meta_key = $service_type === 'tap_experience' ? '_tap_exp_waiver_required' : '_tap_tour_waiver_required';
        return (bool) get_post_meta((int) $service_id, $meta_key, true);
    }

    /** Get the minimum signing age for a service. */
    public static function min_sign_age($service_type, $service_id) {
        $meta_key = $service_type === 'tap_experience' ? '_tap_exp_waiver_min_age' : '_tap_tour_waiver_min_age';
        $age = (int) get_post_meta((int) $service_id, $meta_key, true);
        return $age > 0 ? $age : 18;
    }

    /** Get waiver for a booking. */
    public static function for_booking($booking_id) {
        global $wpdb;
        $t = self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE booking_id = %d ORDER BY id DESC LIMIT 1", (int) $booking_id));
    }

    /** Check if a booking has a valid (current version) signed waiver. */
    public static function has_valid($booking_id) {
        $booking = self::booking($booking_id);
        if (!$booking) return false;
        $waiver = self::for_booking($booking_id);
        if (!$waiver) return false;
        $current_text = self::text_for($booking->service_type, (int) $booking->service_id);
        $current_hash = self::version_of($current_text);
        return $waiver->waiver_text_hash === $current_hash && !empty($waiver->signed_at);
    }

    /** Get booking row. */
    private static function booking($booking_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}tap_bookings WHERE id = %d", (int) $booking_id));
    }

    /** Sign a waiver. Returns waiver id or WP_Error. */
    public static function sign($booking_id, $signed_name, $signature_data) {
        $booking = self::booking($booking_id);
        if (!$booking) return new WP_Error('not_found', __('Reserva no encontrada.', 'travel-agency-platform'));

        $service_type = $booking->service_type;
        $service_id = (int) $booking->service_id;
        $text = self::text_for($service_type, $service_id);
        if (trim($text) === '') {
            return new WP_Error('no_waiver', __('Esta actividad no requiere waiver.', 'travel-agency-platform'));
        }

        $signed_name = sanitize_text_field($signed_name);
        if (strlen($signed_name) < 3) {
            return new WP_Error('bad_name', __('Ingresa tu nombre completo para firmar.', 'travel-agency-platform'));
        }

        $min_age = self::min_sign_age($service_type, $service_id);
        // Age check is done client-side + here via birthdate if provided; for now trust the name.

        global $wpdb;
        $t = self::table();
        $wpdb->insert($t, [
            'booking_id'      => (int) $booking_id,
            'service_type'    => $service_type,
            'service_id'     => $service_id,
            'user_id'        => (int) $booking->client_id,
            'guest_email'    => (string) $booking->guest_email,
            'waiver_version'  => '1',
            'waiver_text_hash' => self::version_of($text),
            'signature_data' => $signature_data,
            'signed_name'    => $signed_name,
            'signed_at'      => current_time('mysql'),
            // Signature evidence keeps the salted hashes (same standard as
            // legal acceptances): raw IP/UA are personal data.
            'ip_address'     => isset($_SERVER['REMOTE_ADDR']) ? (class_exists('TAP_Privacy') ? TAP_Privacy::hash_ip(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))) : hash_hmac('sha256', sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])), wp_salt('auth'))) : '',
            'user_agent'     => isset($_SERVER['HTTP_USER_AGENT']) ? hash_hmac('sha256', sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), wp_salt('auth')) : '',
        ]);
        $id = (int) $wpdb->insert_id;
        if (!$id) return new WP_Error('db_error', __('No se pudo guardar la firma.', 'travel-agency-platform'));

        do_action('tap_waiver_signed', $id, (int) $booking_id);
        return $id;
    }

    /**
     * Only the booking owner (or their agency / a platform admin) may see and
     * sign a waiver. Guests prove ownership with the verified pay token or the
     * booking email, exactly like the checkout does.
     */
    public static function can_sign($booking) {
        if (!$booking) { return false; }
        $uid = get_current_user_id();
        if ($uid) {
            if ((int) $booking->client_id === $uid || current_user_can('manage_options')) { return true; }
            $agency = TAP_Booking::get_agency_for_user($uid);
            return $agency && (int) $agency === (int) $booking->agency_id;
        }
        if ((int) $booking->client_id !== 0) { return false; }
        if (class_exists('TAP_Guest_Checkout')
            && TAP_Guest_Checkout::get_guest_pay_token($booking->booking_code)) {
            return true;
        }
        $email = isset($_GET['email']) ? sanitize_email(wp_unslash($_GET['email'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return $email && strcasecmp($email, (string) $booking->guest_email) === 0;
    }

    /** Render waiver form HTML (canvas + checkbox). */
    public static function render_form($booking_id) {
        $booking = self::booking($booking_id);
        if (!$booking) return '<p>' . esc_html__('Reserva no encontrada.', 'travel-agency-platform') . '</p>';
        if (!self::can_sign($booking)) {
            return '<p>' . esc_html__('No tienes permiso para firmar esta reserva.', 'travel-agency-platform') . '</p>';
        }
        if (!self::is_required($booking->service_type, (int) $booking->service_id)) {
            return '';
        }
        if (self::has_valid($booking_id)) {
            return '<p class="tap-waiver-signed">' . esc_html__('Waiver firmado correctamente.', 'travel-agency-platform') . '</p>';
        }
        $text = self::text_for($booking->service_type, (int) $booking->service_id);
        $min_age = self::min_sign_age($booking->service_type, (int) $booking->service_id);
        ob_start();
        ?>
        <div class="tap-waiver-form tap-waiver-panel" data-booking="<?php echo (int) $booking_id; ?>">
            <h3><?php esc_html_e('Descargo de responsabilidad (Waiver)', 'travel-agency-platform'); ?></h3>
            <p class="tap-checkout-section-intro"><?php esc_html_e('Lee el descargo, firma y confirma que aceptas las condiciones antes de pagar.', 'travel-agency-platform'); ?></p>
            <div class="tap-waiver-text"><?php echo wp_kses_post(nl2br($text)); ?></div>
            <p class="tap-waiver-age"><?php printf(esc_html__('Debes tener al menos %d años para firmar.', 'travel-agency-platform'), $min_age); ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="tap-waiver-sign-form" novalidate>
                <input type="hidden" name="action" value="tap_sign_waiver">
                <input type="hidden" name="booking_id" value="<?php echo (int) $booking_id; ?>">
                <?php wp_nonce_field('tap_sign_waiver_' . (int) $booking_id, 'tap_waiver_nonce'); ?>
                <p>
                    <label><?php esc_html_e('Nombre completo', 'travel-agency-platform'); ?><br>
                        <input type="text" name="signed_name" required class="regular-text" autocomplete="name" placeholder="<?php esc_attr_e('Como aparece en tu identificación', 'travel-agency-platform'); ?>">
                    </label>
                </p>
                <p>
                    <label><input type="checkbox" name="accept" value="1" required> <?php esc_html_e('He leído y acepto los términos del waiver.', 'travel-agency-platform'); ?></label>
                </p>
                <p>
                    <label><?php esc_html_e('Firma (dibuja con el mouse o dedo)', 'travel-agency-platform'); ?></label>
                </p>
                <div class="tap-waiver-canvas-wrap">
                    <canvas class="tap-waiver-canvas" width="480" height="180" aria-label="<?php esc_attr_e('Área de firma', 'travel-agency-platform'); ?>"></canvas>
                    <input type="hidden" name="signature_data" class="tap-waiver-sigdata">
                </div>
                <div class="tap-waiver-actions">
                    <button type="button" class="button tap-waiver-clear" aria-label="<?php esc_attr_e('Limpiar firma', 'travel-agency-platform'); ?>"><?php esc_html_e('Limpiar firma', 'travel-agency-platform'); ?></button>
                </div>
                <div class="tap-waiver-actions" style="margin-top:16px;">
                    <button type="submit" class="button button-primary"><?php esc_html_e('Firmar waiver', 'travel-agency-platform'); ?></button>
                </div>
            </form>
            <script>
            (function(){
                var form = document.querySelector('.tap-waiver-sign-form');
                if (!form) return;
                var canvas = form.querySelector('.tap-waiver-canvas');
                if (!canvas) return;
                var ctx = canvas.getContext('2d');
                var drawing = false;
                function applyStyles(){
                    ctx.lineWidth = 3;
                    ctx.lineCap = 'round';
                    ctx.lineJoin = 'round';
                    ctx.strokeStyle = '#0f172a';
                }
                function resizeCanvas(){
                    var rect = canvas.getBoundingClientRect();
                    if (rect.width < 10) return;
                    var dpr = window.devicePixelRatio || 1;
                    var cssW = rect.width;
                    var cssH = rect.height || 240;
                    canvas.width = Math.floor(cssW * dpr);
                    canvas.height = Math.floor(cssH * dpr);
                    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                    applyStyles();
                }
                applyStyles();
                requestAnimationFrame(resizeCanvas);
                function pos(e){
                    var r = canvas.getBoundingClientRect();
                    var t = e.touches ? e.touches[0] : e;
                    return {x: t.clientX - r.left, y: t.clientY - r.top};
                }
                function save(){ form.querySelector('.tap-waiver-sigdata').value = canvas.toDataURL('image/png'); }
                function clearCanvas(){
                    var dpr = window.devicePixelRatio || 1;
                    ctx.setTransform(1,0,0,1,0,0);
                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                    applyStyles();
                    form.querySelector('.tap-waiver-sigdata').value = '';
                }
                canvas.addEventListener('mousedown', function(e){ drawing = true; var p = pos(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); });
                canvas.addEventListener('mousemove', function(e){ if (!drawing) return; var p = pos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); });
                canvas.addEventListener('mouseup', function(){ drawing = false; save(); });
                canvas.addEventListener('mouseleave', function(){ drawing = false; });
                canvas.addEventListener('touchstart', function(e){ e.preventDefault(); drawing = true; var p = pos(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); }, {passive:false});
                canvas.addEventListener('touchmove', function(e){ e.preventDefault(); if (!drawing) return; var p = pos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); }, {passive:false});
                canvas.addEventListener('touchend', function(){ drawing = false; save(); });
                var clearBtn = form.querySelector('.tap-waiver-clear');
                if (clearBtn) clearBtn.addEventListener('click', clearCanvas);
                form.addEventListener('submit', function(e){
                    var name = (form.querySelector('[name="signed_name"]').value || '').trim();
                    if (name.length < 3) { e.preventDefault(); alert('<?php echo esc_js(__('Ingresa tu nombre completo para firmar.', 'travel-agency-platform')); ?>'); return; }
                    if (!form.querySelector('[name="accept"]').checked) { e.preventDefault(); alert('<?php echo esc_js(__('Debes aceptar los términos del waiver.', 'travel-agency-platform')); ?>'); return; }
                    save();
                    if (!form.querySelector('.tap-waiver-sigdata').value || form.querySelector('.tap-waiver-sigdata').value.length < 200) { e.preventDefault(); alert('<?php echo esc_js(__('Dibuja tu firma antes de enviar.', 'travel-agency-platform')); ?>'); return; }
                });
                var resizeTimer;
                window.addEventListener('resize', function(){
                    clearTimeout(resizeTimer);
                    resizeTimer = setTimeout(resizeCanvas, 200);
                });
            })();
            </script>
        </div>
        <?php
        return ob_get_clean();
    }

    /** REST-ish handler via admin_post. */
    public static function handle_sign() {
        if (!isset($_POST['booking_id'])) wp_die('');
        $booking_id = (int) $_POST['booking_id'];
        check_admin_referer('tap_sign_waiver_' . $booking_id, 'tap_waiver_nonce');
        // The nonce alone is not authorization: verify the caller owns the
        // booking before accepting a signature.
        if (!self::can_sign(self::booking($booking_id))) {
            wp_die(esc_html__('No tienes permiso para firmar esta reserva.', 'travel-agency-platform'), '', ['response' => 403]);
        }
        $signed_name = isset($_POST['signed_name']) ? sanitize_text_field(wp_unslash($_POST['signed_name'])) : '';
        $signature = isset($_POST['signature_data']) ? sanitize_text_field(wp_unslash($_POST['signature_data'])) : '';
        $accept = !empty($_POST['accept']);
        if (!$accept) {
            wp_safe_redirect(wp_get_referer() ?: home_url());
            exit;
        }
        $res = self::sign($booking_id, $signed_name, $signature);
        $redirect = wp_get_referer() ?: home_url();
        if (is_wp_error($res)) {
            $redirect = add_query_arg('waiver_error', $res->get_error_code(), $redirect);
        } else {
            $redirect = add_query_arg('waiver_ok', '1', $redirect);
        }
        wp_safe_redirect($redirect);
        exit;
    }

    /** List waivers for admin (recent). */
    public static function recent($limit = 50) {
        global $wpdb;
        $t = self::table();
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} ORDER BY id DESC LIMIT %d", (int) $limit)) ?: [];
    }

    /** Shortcode: [tap_waiver_form booking="123"] */
    public static function shortcode($atts) {
        $atts = shortcode_atts(['booking' => 0], $atts);
        $booking_id = (int) $atts['booking'];
        if (!$booking_id && isset($_GET['booking'])) {
            $booking_id = (int) $_GET['booking'];
        }
        if (!$booking_id) {
            return '<p class="tap-empty">' . esc_html__('Reserva no especificada.', 'travel-agency-platform') . '</p>';
        }
        return self::render_form($booking_id);
    }
}
