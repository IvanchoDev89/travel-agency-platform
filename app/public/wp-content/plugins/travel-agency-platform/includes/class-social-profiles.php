<?php
defined('ABSPATH') || exit;

/**
 * Public traveller profiles (opt-in).
 *
 * A traveller can enable a public page at /viajero/{slug}/ with a bio, city
 * and their public activity (agencies followed, travellers followed and
 * approved reviews). The profile is private until the user explicitly enables
 * it and the email is never exposed.
 */
class TAP_Social_Profiles {

    const META_ENABLED = 'tap_public_profile';
    const META_SLUG    = 'tap_public_slug';
    const META_BIO     = 'tap_public_bio';
    const META_CITY    = 'tap_public_city';
    const MAX_BIO      = 500;
    const MAX_CITY     = 80;

    /** Per-request cache of resolved profiles by slug. */
    private static $by_slug = [];

    public static function init() {
        add_action('init', [__CLASS__, 'register_rewrite']);
        add_filter('query_vars', [__CLASS__, 'query_vars']);
        add_action('template_redirect', [__CLASS__, 'profile_headers'], 9);
        add_filter('template_include', [__CLASS__, 'maybe_template']);
        add_filter('document_title_parts', [__CLASS__, 'document_title']);
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'maybe_enqueue_assets'], 20);
    }

    public static function register_rewrite() {
        add_rewrite_rule('^viajero/([a-z0-9-]+)/?$', 'index.php?tap_traveler=$matches[1]', 'top');
    }

    public static function query_vars($vars) {
        $vars[] = 'tap_traveler';
        return $vars;
    }

    /** Slugs that would collide with site routes or look like staff accounts. */
    public static function reserved_slugs() {
        return [
            'admin', 'administrador', 'api', 'wp-admin', 'wp-json', 'login', 'logout',
            'register', 'registro', 'mi-cuenta', 'dashboard', 'viajero', 'viajeros',
            'comunidad', 'agencia', 'agencias', 'agency', 'agency-profile', 'tour', 'tours',
            'alojamiento', 'alojamientos', 'checkout', 'soporte', 'ayuda', 'perfil', 'cuenta',
        ];
    }

    public static function is_public($user_id) {
        return '1' === (string) get_user_meta((int) $user_id, self::META_ENABLED, true);
    }

    /** Normalize a public slug: lowercase ASCII letters, digits and single hyphens. */
    public static function normalize_slug($value) {
        $slug = sanitize_title((string) $value);
        $slug = str_replace('_', '-', $slug);
        $slug = (string) preg_replace('/[^a-z0-9-]+/', '-', $slug);
        $slug = (string) preg_replace('/-+/', '-', $slug);
        return trim($slug, '-');
    }

    /** Stored (or derived) public slug for a user. */
    public static function slug($user_id) {
        $user_id = (int) $user_id;
        $slug = (string) get_user_meta($user_id, self::META_SLUG, true);
        if ('' !== $slug) {
            return $slug;
        }
        $user = get_userdata($user_id);
        return $user ? self::normalize_slug($user->user_login) : '';
    }

    /** Public URL for a traveller profile ('' when the profile is not public). */
    public static function public_url($user_id) {
        $user_id = (int) $user_id;
        if (!self::is_public($user_id)) {
            return '';
        }
        $slug = self::slug($user_id);
        return '' !== $slug ? home_url('/viajero/' . $slug . '/') : '';
    }

    /** Public agency profile URL used by the agency shortcode page. */
    public static function agency_profile_url($agency_id) {
        $page = get_page_by_path('agency-profile');
        $base = $page ? get_permalink($page) : home_url('/agency-profile/');
        return add_query_arg('id', (int) $agency_id, $base);
    }

    /** Raw editable settings for the dashboard form. */
    public static function settings($user_id) {
        $user_id = (int) $user_id;
        return [
            'enabled' => self::is_public($user_id),
            'slug'    => (string) get_user_meta($user_id, self::META_SLUG, true),
            'city'    => (string) get_user_meta($user_id, self::META_CITY, true),
            'bio'     => (string) get_user_meta($user_id, self::META_BIO, true),
        ];
    }

    /**
     * Validate and store the public-profile settings of a user.
     *
     * @return array|WP_Error {enabled, slug, url}
     */
    public static function save_settings($user_id, $data) {
        $user = get_userdata((int) $user_id);
        if (!$user) {
            return new WP_Error('tap_social_user', __('Usuario no encontrado.', 'travel-agency-platform'));
        }
        $uid = (int) $user->ID;
        $enabled = !empty($data['enabled']);

        $raw_slug = isset($data['slug']) ? (string) $data['slug'] : '';
        $slug = self::normalize_slug($raw_slug);
        if ('' === $slug && $enabled) {
            $slug = self::normalize_slug($user->user_login);
        }
        if ('' === $slug) {
            $slug = (string) get_user_meta($uid, self::META_SLUG, true);
        }
        if ($enabled || '' !== $slug) {
            if (strlen($slug) < 3 || strlen($slug) > 40) {
                return new WP_Error('tap_public_slug', __('El nombre público debe tener entre 3 y 40 caracteres.', 'travel-agency-platform'));
            }
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
                return new WP_Error('tap_public_slug', __('Usa solo letras minúsculas, números y guiones.', 'travel-agency-platform'));
            }
            if (in_array($slug, self::reserved_slugs(), true)) {
                return new WP_Error('tap_public_slug', __('Ese nombre público está reservado. Elige otro.', 'travel-agency-platform'));
            }
            if (self::slug_taken($slug, $uid)) {
                return new WP_Error('tap_public_slug', __('Ese nombre público ya está en uso. Elige otro.', 'travel-agency-platform'));
            }
        }

        $bio = isset($data['bio']) ? sanitize_textarea_field((string) $data['bio']) : '';
        $bio = function_exists('mb_substr') ? mb_substr($bio, 0, self::MAX_BIO) : substr($bio, 0, self::MAX_BIO);
        $city = isset($data['city']) ? sanitize_text_field((string) $data['city']) : '';
        $city = function_exists('mb_substr') ? mb_substr($city, 0, self::MAX_CITY) : substr($city, 0, self::MAX_CITY);

        update_user_meta($uid, self::META_ENABLED, $enabled ? '1' : '0');
        if ('' !== $slug) {
            update_user_meta($uid, self::META_SLUG, $slug);
        }
        update_user_meta($uid, self::META_BIO, $bio);
        update_user_meta($uid, self::META_CITY, $city);
        self::$by_slug = [];

        return [
            'enabled' => $enabled,
            'slug'    => $slug,
            'url'     => $enabled ? self::public_url($uid) : '',
        ];
    }

    private static function slug_taken($slug, $user_id) {
        $others = get_users([
            'meta_key'   => self::META_SLUG,
            'meta_value' => $slug,
            'exclude'    => [(int) $user_id],
            'number'     => 1,
            'fields'     => 'ids',
        ]);
        return !empty($others);
    }

    /** Public, safe profile data by user id (null when not public). */
    public static function profile($user_id) {
        $user = get_userdata((int) $user_id);
        if (!$user || !self::is_public($user->ID)) {
            return null;
        }
        $uid = (int) $user->ID;
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, service_type, service_id, rating, title, content, created_at
             FROM {$wpdb->prefix}tap_reviews
             WHERE user_id = %d AND is_approved = 1
             ORDER BY created_at DESC LIMIT 20",
            $uid
        ));
        $reviews = [];
        foreach ((array) $rows as $r) {
            $sid = (int) $r->service_id;
            $reviews[] = [
                'id'            => (int) $r->id,
                'service_id'   => $sid,
                'service_title' => $sid ? get_the_title($sid) : '',
                'service_url'  => $sid ? get_permalink($sid) : '',
                'rating'        => (float) $r->rating,
                'title'         => (string) ($r->title ?? ''),
                'content'       => (string) ($r->content ?? ''),
                'date'          => date_i18n(get_option('date_format'), strtotime((string) $r->created_at)),
            ];
        }

        $level = '';
        if (class_exists('TAP_Loyalty')) {
            $levels = TAP_Loyalty::levels();
            $lvl = TAP_Loyalty::level($uid);
            $level = (string) ($levels[$lvl]['label'] ?? '');
        }
        $badges = class_exists('TAP_Reviews') ? (array) TAP_Reviews::user_badges($uid) : [];

        return [
            'id'            => $uid,
            'slug'          => self::slug($uid),
            'name'          => (string) $user->display_name,
            'avatar'        => (string) get_avatar_url($uid, ['size' => 96]),
            'bio'           => (string) get_user_meta($uid, self::META_BIO, true),
            'city'          => (string) get_user_meta($uid, self::META_CITY, true),
            'member_since' => date_i18n(get_option('date_format'), strtotime((string) $user->user_registered)),
            'url'           => self::public_url($uid),
            'level'         => $level,
            'badges'        => array_values($badges),
            'reviews'       => $reviews,
            'stats'         => [
                'followers'           => TAP_Follows::count_followers('user', $uid),
                'following_users'     => TAP_Follows::count_following($uid, 'user'),
                'following_agencies'  => TAP_Follows::count_following($uid, 'agency'),
                'reviews'             => count($reviews),
            ],
        ];
    }

    /** Small public card used by listings, followers and REST responses. */
    public static function public_card($user_id) {
        $user = get_userdata((int) $user_id);
        if (!$user || !self::is_public($user->ID)) {
            return null;
        }
        $uid = (int) $user->ID;
        return [
            'id'     => $uid,
            'slug'   => self::slug($uid),
            'name'   => (string) $user->display_name,
            'avatar' => (string) get_avatar_url($uid, ['size' => 64]),
            'city'   => (string) get_user_meta($uid, self::META_CITY, true),
            'url'    => self::public_url($uid),
        ];
    }

    /** Resolve a public profile by slug (null when missing or private). */
    public static function get_by_slug($slug) {
        $slug = self::normalize_slug($slug);
        if ('' === $slug) {
            return null;
        }
        if (array_key_exists($slug, self::$by_slug)) {
            return self::$by_slug[$slug];
        }
        $users = get_users([
            'meta_key'   => self::META_SLUG,
            'meta_value' => $slug,
            'number'     => 1,
            'fields'     => 'ids',
        ]);
        $uid = (int) ($users[0] ?? 0);
        if (!$uid) {
            $fallback = get_user_by('login', $slug);
            if ($fallback) {
                $uid = (int) $fallback->ID;
            }
        }
        $profile = ($uid && self::slug($uid) === $slug) ? self::profile($uid) : null;
        self::$by_slug[$slug] = $profile;
        return $profile;
    }

    /* ── routing ───────────────────────────────────────────────────── */

    public static function profile_headers() {
        $slug = (string) get_query_var('tap_traveler');
        if ('' === $slug) {
            return;
        }
        global $wp_query;
        if (self::get_by_slug($slug)) {
            status_header(200);
            if ($wp_query instanceof WP_Query) {
                $wp_query->is_404 = false;
            }
        } else {
            status_header(404);
            if ($wp_query instanceof WP_Query) {
                $wp_query->is_404 = true;
            }
        }
    }

    public static function maybe_template($template) {
        if ('' === (string) get_query_var('tap_traveler')) {
            return $template;
        }
        $tpl = TAP_PLUGIN_DIR . 'templates/social/traveler-profile.php';
        return is_readable($tpl) ? $tpl : $template;
    }

    public static function document_title($parts) {
        $slug = (string) get_query_var('tap_traveler');
        if ('' !== $slug) {
            $profile = self::get_by_slug($slug);
            $parts['title'] = $profile
                ? sprintf(/* translators: %s: nombre público */ __('Perfil de %s', 'travel-agency-platform'), $profile['name'])
                : __('Perfil no encontrado', 'travel-agency-platform');
        }
        return $parts;
    }

    /* ── assets ────────────────────────────────────────────────────── */

    private static function should_enqueue_assets() {
        if ('' !== (string) get_query_var('tap_traveler')) {
            return true;
        }
        if (is_page('agency-profile')) {
            return true;
        }
        if (!empty($_GET['seccion']) && is_user_logged_in()) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return true;
        }
        if (is_singular()) {
            $post = get_queried_object();
            if ($post instanceof WP_Post) {
                foreach (['tap_front_dash', 'tap_agency_profile'] as $shortcode) {
                    if (has_shortcode((string) $post->post_content, $shortcode)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    public static function maybe_enqueue_assets() {
        if (self::should_enqueue_assets()) {
            self::enqueue_assets();
        }
    }

    /** Enqueue the shared follow/profile styles and script (idempotent). */
    public static function enqueue_assets() {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $css = TAP_PLUGIN_DIR . 'assets/css/social.css';
        $js  = TAP_PLUGIN_DIR . 'assets/js/social.js';
        $ver = TAP_VERSION . '.' . (file_exists($css) ? (string) filemtime($css) : '0');
        wp_enqueue_style('tap-social', TAP_PLUGIN_URL . 'assets/css/social.css', ['tap-public'], $ver);
        wp_enqueue_script('tap-social', TAP_PLUGIN_URL . 'assets/js/social.js', ['jquery'], $ver, true);
        wp_localize_script('tap-social', 'tapSocial', [
            'ajax_url'  => admin_url('admin-ajax.php'),
            'nonce'     => wp_create_nonce('tap_social_nonce'),
            'logged_in' => is_user_logged_in(),
            'i18n'      => [
                'follow'       => __('Seguir', 'travel-agency-platform'),
                'following'    => __('Siguiendo', 'travel-agency-platform'),
                'saving'       => __('Guardando...', 'travel-agency-platform'),
                'error'        => __('No se pudo completar la acción. Intenta de nuevo.', 'travel-agency-platform'),
                'profileSaved' => __('Perfil público actualizado.', 'travel-agency-platform'),
            ],
        ]);
    }

    /* ── REST ──────────────────────────────────────────────────────── */

    public static function register_routes() {
        register_rest_route('tap/v1', '/users/(?P<slug>[a-z0-9-]+)', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'rest_get_profile'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route('tap/v1', '/users/(?P<slug>[a-z0-9-]+)/followers', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'rest_followers'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route('tap/v1', '/users/(?P<slug>[a-z0-9-]+)/following', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'rest_following'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function rest_get_profile($request) {
        $profile = self::get_by_slug((string) $request->get_param('slug'));
        if (!$profile) {
            return new WP_Error('rest_not_found', __('Perfil no encontrado.', 'travel-agency-platform'), ['status' => 404]);
        }
        $profile['is_following'] = is_user_logged_in()
            ? TAP_Follows::is_following(get_current_user_id(), 'user', (int) $profile['id'])
            : null;
        return rest_ensure_response($profile);
    }

    /** Resolve a slug or numeric user id to a public profile (null when hidden). */
    private static function resolve_public_param($value) {
        $value = (string) $value;
        if (ctype_digit($value)) {
            return self::profile((int) $value);
        }
        return self::get_by_slug($value);
    }

    public static function rest_followers($request) {
        $resolved = self::resolve_public_param((string) $request->get_param('slug'));
        $uid = $resolved ? (int) $resolved['id'] : 0;
        $target = $uid ? self::public_card($uid) : null;
        if (!$target) {
            return new WP_Error('rest_not_found', __('Perfil no encontrado.', 'travel-agency-platform'), ['status' => 404]);
        }
        $followers = [];
        foreach (TAP_Follows::follower_ids('user', $uid, 50) as $fid) {
            $card = self::public_card($fid);
            if ($card) {
                $followers[] = $card;
            }
        }
        return rest_ensure_response([
            'target'    => $target,
            'followers' => $followers,
            'total'     => TAP_Follows::count_followers('user', $uid),
        ]);
    }

    public static function rest_following($request) {
        $resolved = self::resolve_public_param((string) $request->get_param('slug'));
        $uid = $resolved ? (int) $resolved['id'] : 0;
        $target = $uid ? self::public_card($uid) : null;
        if (!$target) {
            return new WP_Error('rest_not_found', __('Perfil no encontrado.', 'travel-agency-platform'), ['status' => 404]);
        }
        $users = [];
        foreach (TAP_Follows::following_ids($uid, 'user', 50) as $fid) {
            $card = self::public_card($fid);
            if ($card) {
                $users[] = $card;
            }
        }
        $agencies = [];
        foreach (TAP_Follows::following_ids($uid, 'agency', 50) as $aid) {
            $agency = get_post($aid);
            if ($agency && 'tap_agency' === $agency->post_type && 'publish' === $agency->post_status) {
                $agencies[] = [
                    'id'   => (int) $agency->ID,
                    'name' => (string) $agency->post_title,
                    'url'  => self::agency_profile_url((int) $agency->ID),
                ];
            }
        }
        return rest_ensure_response([
            'user'              => $target,
            'following_users'   => $users,
            'following_agencies' => $agencies,
            'total_users'      => TAP_Follows::count_following($uid, 'user'),
            'total_agencies'   => TAP_Follows::count_following($uid, 'agency'),
        ]);
    }
}
