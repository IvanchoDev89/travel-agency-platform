<?php
defined('ABSPATH') || exit;

/**
 * Follow graph for the community layer: a traveller follows public traveller
 * profiles or agencies. One row per (follower, target_type, target_id), with
 * the unique key doing the idempotency work.
 */
class TAP_Follows {

    const TYPES     = ['user', 'agency'];
    const CACHE_TTL = 600;

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
        add_action('tap_follow_created', [__CLASS__, 'notify_followed'], 10, 3);
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_follows';
    }

    public static function is_following($follower_id, $target_type, $target_id) {
        global $wpdb;
        $follower_id = (int) $follower_id;
        $target_id   = (int) $target_id;
        if ($follower_id <= 0 || $target_id <= 0 || !in_array($target_type, self::TYPES, true)) {
            return false;
        }
        $found = $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM ' . self::table() . ' WHERE follower_id = %d AND target_type = %s AND target_id = %d LIMIT 1',
            $follower_id,
            $target_type,
            $target_id
        ));
        return !empty($found);
    }

    /**
     * Follow a traveller or agency.
     *
     * @return true|WP_Error
     */
    public static function follow($follower_id, $target_type, $target_id) {
        global $wpdb;
        $follower_id = (int) $follower_id;
        $target_id   = (int) $target_id;
        $target_type = (string) $target_type;
        if ($follower_id <= 0 || !get_userdata($follower_id)) {
            return new WP_Error('tap_follow_auth', __('Debes iniciar sesión para seguir.', 'travel-agency-platform'));
        }
        if (!in_array($target_type, self::TYPES, true)) {
            return new WP_Error('tap_follow_type', __('Destino inválido.', 'travel-agency-platform'));
        }
        $valid = self::validate_target($follower_id, $target_type, $target_id);
        if (is_wp_error($valid)) {
            return $valid;
        }
        if (self::is_following($follower_id, $target_type, $target_id)) {
            return true;
        }
        $res = $wpdb->insert(self::table(), [
            'follower_id' => $follower_id,
            'target_type' => $target_type,
            'target_id'   => $target_id,
            'created_at'  => current_time('mysql'),
        ]);
        if (false === $res) {
            // Unique key race: already following is still success.
            if (self::is_following($follower_id, $target_type, $target_id)) {
                return true;
            }
            return new WP_Error('tap_follow_db', __('No se pudo guardar tu seguimiento.', 'travel-agency-platform'));
        }
        self::invalidate($target_type, $target_id);
        do_action('tap_follow_created', $target_type, $target_id, $follower_id);
        return true;
    }

    private static function validate_target($follower_id, $target_type, $target_id) {
        if ((int) $target_id <= 0) {
            return new WP_Error('tap_follow_missing', __('Destino inválido.', 'travel-agency-platform'));
        }
        if ('user' === $target_type) {
            if ((int) $target_id === (int) $follower_id) {
                return new WP_Error('tap_follow_self', __('No puedes seguirte a ti mismo.', 'travel-agency-platform'));
            }
            if (!get_userdata((int) $target_id)) {
                return new WP_Error('tap_follow_missing', __('Viajero no encontrado.', 'travel-agency-platform'));
            }
            if (class_exists('TAP_Social_Profiles')) {
                if (TAP_Social_Profiles::is_blocked((int) $target_id, (int) $follower_id)) {
                    return new WP_Error('tap_follow_private', __('Este viajero no tiene perfil público.', 'travel-agency-platform'));
                }
                if (TAP_Social_Profiles::is_blocked((int) $follower_id, (int) $target_id)) {
                    return new WP_Error('tap_follow_blocked', __('Has bloqueado a este viajero. Desbloquéalo para seguirlo.', 'travel-agency-platform'));
                }
            }
            if (!TAP_Social_Profiles::is_public((int) $target_id)) {
                return new WP_Error('tap_follow_private', __('Este viajero no tiene perfil público.', 'travel-agency-platform'));
            }
            return true;
        }
        $agency = get_post((int) $target_id);
        if (!$agency || 'tap_agency' !== $agency->post_type || 'publish' !== $agency->post_status) {
            return new WP_Error('tap_follow_missing', __('Agencia no encontrada.', 'travel-agency-platform'));
        }
        if (class_exists('TAP_Approval') && !TAP_Approval::is_approved((int) $target_id)) {
            return new WP_Error('tap_follow_missing', __('Agencia no encontrada.', 'travel-agency-platform'));
        }
        return true;
    }

    public static function unfollow($follower_id, $target_type, $target_id) {
        global $wpdb;
        $follower_id = (int) $follower_id;
        $target_id   = (int) $target_id;
        if ($follower_id <= 0 || $target_id <= 0 || !in_array($target_type, self::TYPES, true)) {
            return false;
        }
        $deleted = $wpdb->delete(self::table(), [
            'follower_id' => $follower_id,
            'target_type' => $target_type,
            'target_id'   => $target_id,
        ], ['%d', '%s', '%d']);
        self::invalidate($target_type, $target_id);
        return (int) $deleted > 0;
    }

    /**
     * Toggle follow state.
     *
     * @return array|WP_Error {following, followers}
     */
    public static function toggle($follower_id, $target_type, $target_id) {
        $follower_id = (int) $follower_id;
        $target_id   = (int) $target_id;
        $target_type = (string) $target_type;
        if (self::is_following($follower_id, $target_type, $target_id)) {
            self::unfollow($follower_id, $target_type, $target_id);
            return [
                'following' => false,
                'followers' => self::count_followers($target_type, $target_id),
            ];
        }
        $res = self::follow($follower_id, $target_type, $target_id);
        if (is_wp_error($res)) {
            return $res;
        }
        return [
            'following' => true,
            'followers' => self::count_followers($target_type, $target_id),
        ];
    }

    public static function count_followers($target_type, $target_id) {
        global $wpdb;
        $target_id = (int) $target_id;
        if ($target_id <= 0 || !in_array($target_type, self::TYPES, true)) {
            return 0;
        }
        $key = self::cache_key($target_type, $target_id);
        $cached = get_transient($key);
        if (false !== $cached) {
            return (int) $cached;
        }
        $count = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . ' WHERE target_type = %s AND target_id = %d',
            $target_type,
            $target_id
        ));
        set_transient($key, $count, self::CACHE_TTL);
        return $count;
    }

    public static function count_following($user_id, $target_type = '') {
        global $wpdb;
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return 0;
        }
        if ('' !== $target_type) {
            if (!in_array($target_type, self::TYPES, true)) {
                return 0;
            }
            return (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM ' . self::table() . ' WHERE follower_id = %d AND target_type = %s',
                $user_id,
                $target_type
            ));
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . ' WHERE follower_id = %d',
            $user_id
        ));
    }

    /** Target ids followed by a user, newest first. */
    public static function following_ids($user_id, $target_type = '', $limit = 50) {
        global $wpdb;
        $user_id = (int) $user_id;
        $limit   = max(1, min(200, (int) $limit));
        if ($user_id <= 0) {
            return [];
        }
        if ('' !== $target_type) {
            if (!in_array($target_type, self::TYPES, true)) {
                return [];
            }
            $ids = $wpdb->get_col($wpdb->prepare(
                'SELECT target_id FROM ' . self::table() . ' WHERE follower_id = %d AND target_type = %s ORDER BY created_at DESC, id DESC LIMIT %d',
                $user_id,
                $target_type,
                $limit
            ));
            return array_map('intval', (array) $ids);
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            'SELECT target_id FROM ' . self::table() . ' WHERE follower_id = %d ORDER BY created_at DESC, id DESC LIMIT %d',
            $user_id,
            $limit
        ));
        return array_map('intval', (array) $ids);
    }

    /** Follower user ids of a target, newest first. */
    public static function follower_ids($target_type, $target_id, $limit = 50) {
        global $wpdb;
        $target_id = (int) $target_id;
        $limit     = max(1, min(200, (int) $limit));
        if ($target_id <= 0 || !in_array($target_type, self::TYPES, true)) {
            return [];
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            'SELECT follower_id FROM ' . self::table() . ' WHERE target_type = %s AND target_id = %d ORDER BY created_at DESC, id DESC LIMIT %d',
            $target_type,
            $target_id,
            $limit
        ));
        return array_map('intval', (array) $ids);
    }

    private static function cache_key($target_type, $target_id) {
        return 'tap_fol_' . md5($target_type . '|' . (int) $target_id);
    }

    public static function invalidate($target_type, $target_id) {
        delete_transient(self::cache_key($target_type, $target_id));
    }

    /** Notify the followed traveller or agency owner (email + push if subscribed). */
    public static function notify_followed($target_type, $target_id, $follower_id) {
        $target_type = (string) $target_type;
        $target_id   = (int) $target_id;
        $follower_id = (int) $follower_id;
        if ($target_id <= 0 || $follower_id <= 0) {
            return;
        }
        $recipient_id = 0;
        $url = home_url('/mi-cuenta/');
        if ('user' === $target_type) {
            $recipient_id = $target_id;
            if (class_exists('TAP_Social_Profiles')) {
                $url = TAP_Social_Profiles::public_url($recipient_id) ?: home_url('/mi-cuenta/');
            }
        } elseif ('agency' === $target_type) {
            global $wpdb;
            $recipient_id = (int) get_post_meta($target_id, '_tap_agency_user_id', true);
            if (!$recipient_id) {
                $recipient_id = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT user_id FROM {$wpdb->prefix}tap_agencies WHERE name = (SELECT post_title FROM {$wpdb->posts} WHERE ID = %d) LIMIT 1",
                    $target_id
                ));
            }
            if (class_exists('TAP_Social_Profiles')) {
                $url = TAP_Social_Profiles::agency_profile_url($target_id);
            }
        }
        if ($recipient_id <= 0 || $recipient_id === $follower_id) {
            return;
        }
        if (class_exists('TAP_Emails_Send') && method_exists('TAP_Emails_Send', 'send_new_follower')) {
            TAP_Emails_Send::send_new_follower($recipient_id, $follower_id, $url);
        }
    }

    /* ── UI helpers ───────────────────────────────────────────────── */

    private static function current_url() {
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '/';
        return home_url($uri);
    }

    /** Follow / unfollow button (or login link for guests). */
    public static function button($target_type, $target_id, $extra_class = '') {
        $target_type = in_array($target_type, self::TYPES, true) ? $target_type : 'agency';
        $target_id   = (int) $target_id;
        if ($target_id <= 0) {
            return '';
        }
        $uid = get_current_user_id();
        $extra = trim((string) $extra_class);
        if (!$uid) {
            return '<a class="tap-btn tap-btn-primary tap-btn-sm tap-follow-login ' . esc_attr($extra) . '" href="' . esc_url(wp_login_url(self::current_url())) . '">'
                . esc_html__('Iniciar sesión para seguir', 'travel-agency-platform') . '</a>';
        }
        if ('user' === $target_type && $uid === $target_id) {
            return '';
        }
        $following = self::is_following($uid, $target_type, $target_id);
        $label = $following ? __('Siguiendo', 'travel-agency-platform') : __('Seguir', 'travel-agency-platform');
        $class = $following ? 'tap-btn-outline is-following' : 'tap-btn-primary';
        return '<button type="button" class="tap-btn tap-btn-sm tap-follow-btn ' . $class . ' ' . esc_attr($extra) . '"'
            . ' data-follow-type="' . esc_attr($target_type) . '"'
            . ' data-follow-target="' . (int) $target_id . '"'
            . ' aria-pressed="' . ($following ? 'true' : 'false') . '">'
            . esc_html($label) . '</button>';
    }

    /** Counter span that social.js updates in place after follow/unfollow. */
    public static function count_html($target_type, $target_id, $extra_class = '') {
        return '<span class="tap-follow-count ' . esc_attr(trim((string) $extra_class)) . '"'
            . ' data-follow-count-type="' . esc_attr($target_type) . '"'
            . ' data-follow-count-id="' . (int) $target_id . '">'
            . (int) self::count_followers($target_type, $target_id) . '</span>';
    }

    /* ── REST ──────────────────────────────────────────────────────── */

    public static function register_routes() {
        register_rest_route('tap/v1', '/users/(?P<id>\\d+)/follow', [
            [
                'methods'             => 'POST',
                'callback'            => [__CLASS__, 'rest_follow_user'],
                'permission_callback' => [__CLASS__, 'rest_can_write'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [__CLASS__, 'rest_unfollow_user'],
                'permission_callback' => [__CLASS__, 'rest_can_write'],
            ],
        ]);
        register_rest_route('tap/v1', '/agencies/(?P<id>\\d+)/follow', [
            [
                'methods'             => 'POST',
                'callback'            => [__CLASS__, 'rest_follow_agency'],
                'permission_callback' => [__CLASS__, 'rest_can_write'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [__CLASS__, 'rest_unfollow_agency'],
                'permission_callback' => [__CLASS__, 'rest_can_write'],
            ],
        ]);
    }

    public static function rest_can_write() {
        if (!is_user_logged_in()) {
            return new WP_Error(
                'rest_forbidden',
                __('No autorizado.', 'travel-agency-platform'),
                ['status' => rest_authorization_required_code()]
            );
        }
        return true;
    }

    public static function rest_follow_user($request) {
        return self::rest_toggle((string) $request->get_param('id'), 'user', true);
    }

    public static function rest_unfollow_user($request) {
        return self::rest_toggle((string) $request->get_param('id'), 'user', false);
    }

    public static function rest_follow_agency($request) {
        return self::rest_toggle((string) $request->get_param('id'), 'agency', true);
    }

    public static function rest_unfollow_agency($request) {
        return self::rest_toggle((string) $request->get_param('id'), 'agency', false);
    }

    private static function rest_toggle($id, $target_type, $follow) {
        $target_id = (int) $id;
        if (TAP_Rate_Limit::too_many('social_follow', 60, 60)) {
            return new WP_Error('tap_rate_limit', __('Demasiadas acciones. Espera un minuto e inténtalo de nuevo.', 'travel-agency-platform'), ['status' => 429]);
        }
        if ($follow) {
            $res = self::follow(get_current_user_id(), $target_type, $target_id);
            if (is_wp_error($res)) {
                $code = $res->get_error_code();
                $status = in_array($code, ['tap_follow_missing', 'tap_follow_private'], true) ? 404 : 400;
                return new WP_Error($code, $res->get_error_message(), ['status' => $status]);
            }
        } else {
            self::unfollow(get_current_user_id(), $target_type, $target_id);
        }
        return rest_ensure_response([
            'following' => (bool) $follow,
            'followers' => self::count_followers($target_type, $target_id),
        ]);
    }
}
