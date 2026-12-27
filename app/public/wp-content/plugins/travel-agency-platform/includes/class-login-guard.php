<?php
defined('ABSPATH') || exit;

/**
 * Brute-force guard for wp-login.php.
 *
 * Counts failed attempts per username (global, so rotating IPs does not
 * reset it) and per username+client IP in short-lived transients, and
 * rejects further attempts once a threshold is crossed. The IP bucket is
 * deliberately scoped by username: production sits behind Cloudflare, where
 * REMOTE_ADDR is a shared edge address, so a global per-IP block would let
 * anyone lock every visitor out. A successful login clears the counters, so
 * a legitimate user who mistyped their password is never locked out after
 * recovering.
 *
 * Also hardens the lost-password flow: reset requests are throttled per
 * account identifier and account-enumeration errors are replaced with a
 * neutral message.
 */
class TAP_Login_Guard {

    /** Failed attempts for a single username before it is blocked. */
    const MAX_PER_USER = 5;

    /** Failed attempts from a single IP before it is blocked. */
    const MAX_PER_IP = 20;

    /** Window length in seconds (15 minutes). */
    const WINDOW = 900;

    /** Reset-email requests allowed per account identifier and window. */
    const MAX_LOSTPASSWORD = 5;

    /**
     * All login attempts (any username) allowed from one real client IP and
     * window. Generous on purpose: it only stops password spraying floods,
     * the per-username lockout handles targeted brute force.
     */
    const MAX_ATTEMPTS_PER_IP = 100;

    public static function init() {
        add_action('wp_login_failed', [__CLASS__, 'on_failed'], 10, 2);
        add_action('wp_login', [__CLASS__, 'on_success'], 10, 2);
        add_filter('authenticate', [__CLASS__, 'throttle_attempts'], 1, 3);
        add_filter('authenticate', [__CLASS__, 'block'], 99, 3);
        add_action('lostpassword_post', [__CLASS__, 'limit_lostpassword'], 10, 2);
        add_filter('lostpassword_errors', [__CLASS__, 'generic_lostpassword_errors'], 10, 2);
        add_filter('registration_errors', [__CLASS__, 'limit_registration'], 10, 3);
    }

    /**
     * Username buckets are global across source IPs; only the IP bucket is
     * keyed per client IP. This prevents distributed attempts from resetting
     * the per-username lockout by changing addresses.
     */
    private static function key($bucket, $id = '') {
        return TAP_Rate_Limit::key($bucket, $id, 'login_user' !== $bucket);
    }

    /** Read-only counter for a bucket/id pair. */
    public static function count($bucket, $id = '') {
        $value = get_transient(self::key($bucket, $id));
        return false === $value ? 0 : (int) $value;
    }

    public static function is_blocked($username) {
        $username = self::normalize($username);
        if ('' === $username) {
            return false;
        }
        if (self::count('login_user', $username) >= self::MAX_PER_USER) {
            return true;
        }
        return self::count('login_ip', $username) >= self::MAX_PER_IP;
    }

    public static function on_failed($username, $error = null) {
        $username = self::normalize($username);
        if ('' === $username) {
            return;
        }
        self::bump('login_user', $username);
        self::bump('login_ip', $username);
    }

    public static function on_success($user_login, $user = null) {
        $username = self::normalize($user_login);
        if ('' === $username) {
            return;
        }
        delete_transient(self::key('login_user', $username));
        delete_transient(self::key('login_ip', $username));
    }

    /**
     * Throttle password-reset emails per submitted identifier. Keyed by the
     * identifier (not the IP) so shared Cloudflare addresses cannot lock the
     * form for everyone, while a single account cannot be email-bombed.
     */
    public static function limit_lostpassword($errors, $user_data = null) {
        if (!($errors instanceof WP_Error)) {
            return;
        }
        $target = $user_data instanceof WP_User ? $user_data->user_login : '';
        if ('' === $target) {
            $target = sanitize_text_field(wp_unslash($_POST['user_login'] ?? ''));
        }
        $target = self::normalize($target);
        if ('' === $target) {
            return;
        }
        if (TAP_Rate_Limit::too_many('lostpass', self::MAX_LOSTPASSWORD, self::WINDOW, $target, false)) {
            $errors->add('tap_lostpass_blocked', __('Demasiadas solicitudes para esta cuenta. Espera unos minutos e inténtalo de nuevo.', 'travel-agency-platform'));
        }
    }

    /**
     * Replace account-existence errors from the reset form with a neutral
     * message (same text whether or not the account exists).
     */
    public static function generic_lostpassword_errors($errors, $user_data = null) {
        if (!($errors instanceof WP_Error)) {
            return $errors;
        }
        $codes = $errors->get_error_codes();
        if (!$codes) {
            return $errors;
        }
        $enumerable = ['invalidcombo', 'invalid_email', 'invalid_username', 'empty_username'];
        if (!array_intersect($codes, $enumerable)) {
            return $errors;
        }
        $generic = new WP_Error();
        if (in_array('tap_lostpass_blocked', $codes, true)) {
            $generic->add('tap_lostpass_blocked', $errors->get_error_message('tap_lostpass_blocked'));
        } else {
            $generic->add('tap_lostpass_generic', __('Si la cuenta existe, te enviaremos un correo con instrucciones para restablecer la contraseña.', 'travel-agency-platform'));
        }
        foreach ($codes as $code) {
            if (in_array($code, $enumerable, true) || 'tap_lostpass_blocked' === $code) {
                continue;
            }
            $generic->add($code, $errors->get_error_message($code));
        }
        return $generic;
    }

    /**
     * Throttle public registrations per IP and reject the honeypot field
     * rendered by the theme register template.
     */
    public static function limit_registration($errors, $sanitized_user_login = '', $user_email = '') {
        if (!($errors instanceof WP_Error)) {
            return $errors;
        }
        if (!empty($_POST['tap_hp_register'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $errors->add('tap_register_honeypot', __('No se pudo completar el registro. Intenta de nuevo.', 'travel-agency-platform'));
        }
        if ('' !== TAP_Rate_Limit::client_ip() && TAP_Rate_Limit::too_many('register', 5, HOUR_IN_SECONDS)) {
            $errors->add('tap_register_throttled', __('Demasiados intentos de registro. Espera unos minutos e inténtalo de nuevo.', 'travel-agency-platform'));
        }
        return $errors;
    }

    /**
     * First filter in the authenticate chain: cap total attempts per real IP
     * so spraying many usernames still costs the attacker. Skipped when there
     * is no client IP (CLI/tests), where the bucket would be meaningless.
     */
    public static function throttle_attempts($user, $username, $password) {
        if ('' === TAP_Rate_Limit::client_ip()) {
            return $user;
        }
        if (TAP_Rate_Limit::too_many('login_attempt', self::MAX_ATTEMPTS_PER_IP, self::WINDOW)) {
            return new WP_Error(
                'tap_login_throttled',
                __('Demasiados intentos. Espera unos minutos e inténtalo de nuevo.', 'travel-agency-platform')
            );
        }
        return $user;
    }

    /**
     * Last filter in the authenticate chain: a blocked caller gets a generic
     * error, while a valid credential still wins (so the success hook can
     * reset the counters).
     */
    public static function block($user, $username, $password) {
        if ($user instanceof WP_User) {
            return $user;
        }
        if ('' === self::normalize($username)) {
            return $user;
        }
        if (self::is_blocked($username)) {
            return new WP_Error(
                'tap_login_blocked',
                __('Demasiados intentos fallidos. Espera 15 minutos e inténtalo de nuevo.', 'travel-agency-platform')
            );
        }
        return $user;
    }

    private static function bump($bucket, $id = '') {
        $key = self::key($bucket, $id);
        $value = get_transient($key);
        $value = false === $value ? 0 : (int) $value;
        set_transient($key, $value + 1, self::WINDOW);
    }

    private static function normalize($username) {
        return strtolower(trim((string) $username));
    }
}
