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
    const META_AVATAR  = 'tap_public_avatar_id';
    const META_BLOCKED = 'tap_blocked_users';
    const MAX_BIO      = 500;
    const MAX_CITY     = 80;
    const MAX_AVATAR_BYTES = 2097152; // 2 MB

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
        add_action('admin_init', [__CLASS__, 'handle_admin_report_action']);
        add_filter('pre_get_avatar_data', [__CLASS__, 'filter_avatar_data'], 10, 2);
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

        $points_awarded = 0;
        if ($enabled && class_exists('TAP_Community')) {
            $points_awarded = (int) TAP_Community::award_profile_points($uid);
        }

        return [
            'enabled'        => $enabled,
            'slug'           => $slug,
            'url'            => $enabled ? self::public_url($uid) : '',
            'points_awarded' => $points_awarded,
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
        $badges = class_exists('TAP_Community')
            ? (array) TAP_Community::badges($uid)
            : (class_exists('TAP_Reviews') ? (array) TAP_Reviews::user_badges($uid) : []);
        $recommendations = class_exists('TAP_Community') ? TAP_Community::for_user($uid, 12) : [];
        $recommendation_count = class_exists('TAP_Community') ? TAP_Community::count_for_user($uid) : 0;

        return [
            'id'              => $uid,
            'slug'            => self::slug($uid),
            'name'            => (string) $user->display_name,
            'avatar'          => self::public_avatar_url($uid, 96),
            'bio'             => (string) get_user_meta($uid, self::META_BIO, true),
            'city'            => (string) get_user_meta($uid, self::META_CITY, true),
            'member_since'   => date_i18n('F Y', strtotime((string) $user->user_registered)),
            'url'             => self::public_url($uid),
            'level'           => $level,
            'badges'          => array_values($badges),
            'reviews'         => $reviews,
            'recommendations' => $recommendations,
            'stats'           => [
                'followers'           => TAP_Follows::count_followers('user', $uid),
                'following_users'     => TAP_Follows::count_following($uid, 'user'),
                'following_agencies'  => TAP_Follows::count_following($uid, 'agency'),
                'recommendations'    => $recommendation_count,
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
        $viewer = get_current_user_id();
        if ($viewer && (int) $viewer !== $uid && (self::is_blocked($uid, $viewer) || self::is_blocked($viewer, $uid))) {
            return null;
        }
        return [
            'id'     => $uid,
            'slug'   => self::slug($uid),
            'name'   => (string) $user->display_name,
            'avatar' => self::public_avatar_url($uid, 64),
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
        $viewer = get_current_user_id();
        if ($uid && $viewer && (int) $viewer !== $uid && self::is_blocked($uid, $viewer)) {
            self::$by_slug[$slug] = null;
            return null;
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
                foreach (['tap_front_dash', 'tap_agency_profile', 'tap_community', 'tap_referral_dashboard', 'tap_referral_leaderboard'] as $shortcode) {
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
                'recommended'  => __('Recomendado ✓', 'travel-agency-platform'),
                'uploading'    => __('Subiendo foto...', 'travel-agency-platform'),
                'avatarError'  => __('No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 2 MB.', 'travel-agency-platform'),
            ],
        ]);
    }

    /* ── avatar ────────────────────────────────────────────────────── */

    public static function avatar_id($user_id) {
        return (int) get_user_meta((int) $user_id, self::META_AVATAR, true);
    }

    public static function avatar_url($user_id, $size = 96) {
        return (string) get_avatar_url((int) $user_id, ['size' => (int) $size]);
    }

    /** Bundled neutral avatar: no external request and no email hash in the URL. */
    public static function default_avatar_url() {
        return TAP_PLUGIN_URL . 'assets/icons/default-avatar.svg';
    }

    /**
     * Avatar safe for public pages: the uploaded avatar or a bundled local
     * placeholder. Never returns a Gravatar URL (it embeds md5(email)).
     */
    public static function public_avatar_url($user_id, $size = 96) {
        $user_id = (int) $user_id;
        $attachment_id = self::avatar_id($user_id);
        if ($attachment_id > 0) {
            $url = wp_get_attachment_image_url($attachment_id, 'thumbnail');
            if (!$url) {
                $url = wp_get_attachment_url($attachment_id);
            }
            if ($url) {
                return (string) $url;
            }
        }
        return self::default_avatar_url();
    }

    /** Replace Gravatar with the uploaded public avatar everywhere (front + admin). */
    public static function filter_avatar_data($args, $id_or_email) {
        $user_id = self::resolve_user_id($id_or_email);
        if (!$user_id) {
            return $args;
        }
        $attachment_id = self::avatar_id($user_id);
        if ($attachment_id > 0) {
            $url = wp_get_attachment_image_url($attachment_id, 'thumbnail');
            if (!$url) {
                $url = wp_get_attachment_url($attachment_id);
            }
            if ($url) {
                $args['url'] = $url;
                $args['found_avatar'] = true;
            }
        }
        return $args;
    }

    private static function resolve_user_id($id_or_email) {
        if ($id_or_email instanceof WP_User) {
            return (int) $id_or_email->ID;
        }
        if (is_numeric($id_or_email)) {
            return (int) $id_or_email;
        }
        if ($id_or_email instanceof WP_Post) {
            return (int) $id_or_email->post_author;
        }
        if ($id_or_email instanceof WP_Comment) {
            if (!empty($id_or_email->user_id)) {
                return (int) $id_or_email->user_id;
            }
            $id_or_email = $id_or_email->comment_author_email;
        }
        if (is_string($id_or_email) && is_email($id_or_email)) {
            $user = get_user_by('email', $id_or_email);
            return $user ? (int) $user->ID : 0;
        }
        return 0;
    }

    /**
     * Validate and store an uploaded avatar (AJAX uses a real $_FILES entry).
     *
     * @return array|WP_Error {id, url}
     */
    public static function save_avatar_upload($user_id, $file) {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !get_userdata($user_id)) {
            return new WP_Error('tap_avatar_user', __('No autenticado.', 'travel-agency-platform'));
        }
        if (!is_array($file) || empty($file['tmp_name']) || empty($file['name'])) {
            return new WP_Error('tap_avatar_missing', __('Selecciona una imagen.', 'travel-agency-platform'));
        }
        if (!empty($file['error'])) {
            return new WP_Error('tap_avatar_upload', __('No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 2 MB.', 'travel-agency-platform'));
        }
        $size = isset($file['size']) ? (int) $file['size'] : 0;
        if ($size <= 0 || $size > self::MAX_AVATAR_BYTES) {
            return new WP_Error('tap_avatar_size', __('No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 2 MB.', 'travel-agency-platform'));
        }
        $allowed = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        $ext = strtolower((string) pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!isset($allowed[$ext])) {
            return new WP_Error('tap_avatar_type', __('No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 2 MB.', 'travel-agency-platform'));
        }
        $checked = wp_check_filetype_and_ext((string) $file['tmp_name'], (string) $file['name'], $allowed);
        if (empty($checked['type']) || !in_array($checked['type'], array_values($allowed), true)) {
            return new WP_Error('tap_avatar_type', __('No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 2 MB.', 'travel-agency-platform'));
        }
        $info = @getimagesize((string) $file['tmp_name']);
        if (!$info || empty($info['mime']) || !in_array($info['mime'], array_values($allowed), true)) {
            return new WP_Error('tap_avatar_type', __('No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 2 MB.', 'travel-agency-platform'));
        }
        if (!is_uploaded_file((string) $file['tmp_name'])) {
            return new WP_Error('tap_avatar_upload', __('No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 2 MB.', 'travel-agency-platform'));
        }
        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $upload = wp_handle_upload($file, ['test_form' => false, 'mimes' => $allowed]);
        if (!empty($upload['error']) || empty($upload['file'])) {
            return new WP_Error('tap_avatar_upload', __('No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 2 MB.', 'travel-agency-platform'));
        }
        return self::store_avatar_file($user_id, (string) $upload['file'], (string) $upload['type']);
    }

    /**
     * Resize/crop to 256x256, create the attachment and make it the user's avatar.
     * Kept separate from the upload wrapper so it can be tested with local files.
     *
     * @return array|WP_Error {id, url}
     */
    public static function store_avatar_file($user_id, $path, $mime = 'image/jpeg') {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !get_userdata($user_id) || !is_file($path)) {
            return new WP_Error('tap_avatar_file', __('No se pudo guardar la foto.', 'travel-agency-platform'));
        }
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return new WP_Error('tap_avatar_type', __('No se pudo subir la foto. Usa JPG, PNG o WebP de hasta 2 MB.', 'travel-agency-platform'));
        }
        if (!function_exists('wp_generate_attachment_metadata')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }
        $editor = wp_get_image_editor($path);
        if (!is_wp_error($editor)) {
            $editor->resize(256, 256, true);
            $editor->save($path);
        }
        $attachment = [
            'post_mime_type' => $mime,
            'post_title'     => 'Avatar ' . $user_id,
            'post_content'   => '',
            'post_status'    => 'inherit',
            'post_author'    => $user_id,
        ];
        $attach_id = wp_insert_attachment($attachment, $path, 0, true);
        if (is_wp_error($attach_id)) {
            return $attach_id;
        }
        $metadata = wp_generate_attachment_metadata((int) $attach_id, $path);
        if (is_array($metadata)) {
            wp_update_attachment_metadata((int) $attach_id, $metadata);
        }
        update_post_meta((int) $attach_id, '_tap_avatar_user_id', $user_id);
        $old = self::avatar_id($user_id);
        update_user_meta($user_id, self::META_AVATAR, (int) $attach_id);
        if ($old > 0 && $old !== (int) $attach_id
            && (int) get_post_field('post_author', $old) === $user_id
            && (int) get_post_meta($old, '_tap_avatar_user_id', true) === $user_id) {
            wp_delete_attachment($old, true);
        }
        return ['id' => (int) $attach_id, 'url' => self::avatar_url($user_id, 96)];
    }

    /** Remove the custom avatar (falls back to Gravatar). */
    public static function remove_avatar($user_id) {
        $user_id = (int) $user_id;
        $old = self::avatar_id($user_id);
        if ($old > 0
            && (int) get_post_field('post_author', $old) === $user_id
            && (int) get_post_meta($old, '_tap_avatar_user_id', true) === $user_id) {
            wp_delete_attachment($old, true);
        }
        delete_user_meta($user_id, self::META_AVATAR);
        return ['url' => self::avatar_url($user_id, 96)];
    }

    /* ── block / report ──────────────────────────────────────────── */

    public static function blocked_ids($user_id) {
        $ids = get_user_meta((int) $user_id, self::META_BLOCKED, true);
        return is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
    }

    public static function is_blocked($blocker_id, $target_id) {
        $blocker_id = (int) $blocker_id;
        $target_id  = (int) $target_id;
        if ($blocker_id <= 0 || $target_id <= 0 || $blocker_id === $target_id) {
            return false;
        }
        return in_array($target_id, self::blocked_ids($blocker_id), true);
    }

    /** Block a user: removes follows in both directions and hides profiles from each other. */
    public static function block($blocker_id, $target_id) {
        $blocker_id = (int) $blocker_id;
        $target_id  = (int) $target_id;
        if ($blocker_id <= 0 || $target_id <= 0 || $blocker_id === $target_id) {
            return new WP_Error('tap_block_target', __('No puedes bloquearte a ti mismo.', 'travel-agency-platform'));
        }
        if (!get_userdata($target_id)) {
            return new WP_Error('tap_block_missing', __('Viajero no encontrado.', 'travel-agency-platform'));
        }
        $ids = self::blocked_ids($blocker_id);
        if (!in_array($target_id, $ids, true)) {
            $ids[] = $target_id;
            update_user_meta($blocker_id, self::META_BLOCKED, $ids);
        }
        if (class_exists('TAP_Follows')) {
            TAP_Follows::unfollow($blocker_id, 'user', $target_id);
            TAP_Follows::unfollow($target_id, 'user', $blocker_id);
        }
        self::$by_slug = [];
        return true;
    }

    public static function unblock($blocker_id, $target_id) {
        $ids = array_values(array_diff(self::blocked_ids($blocker_id), [(int) $target_id]));
        update_user_meta((int) $blocker_id, self::META_BLOCKED, $ids);
        self::$by_slug = [];
        return true;
    }

    public static function reports_table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_profile_reports';
    }

    /**
     * Report a public profile.
     *
     * @return int|WP_Error Report id.
     */
    public static function report($reporter_id, $target_id, $reason) {
        global $wpdb;
        $reporter_id = (int) $reporter_id;
        $target_id   = (int) $target_id;
        if ($reporter_id <= 0 || !get_userdata($reporter_id)) {
            return new WP_Error('tap_report_auth', __('No autenticado.', 'travel-agency-platform'));
        }
        if ($reporter_id === $target_id) {
            return new WP_Error('tap_report_self', __('No puedes reportarte a ti mismo.', 'travel-agency-platform'));
        }
        if (!get_userdata($target_id)) {
            return new WP_Error('tap_report_missing', __('Viajero no encontrado.', 'travel-agency-platform'));
        }
        $reason = sanitize_textarea_field((string) $reason);
        $reason = function_exists('mb_substr') ? mb_substr($reason, 0, 500) : substr($reason, 0, 500);
        if ('' === trim($reason)) {
            return new WP_Error('tap_report_reason', __('Escribe el motivo del reporte.', 'travel-agency-platform'));
        }
        $table = self::reports_table();
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE reporter_id = %d AND target_user_id = %d AND status = 'pending' LIMIT 1",
            $reporter_id,
            $target_id
        ));
        if ($existing > 0) {
            $wpdb->update($table, ['reason' => $reason], ['id' => $existing], ['%s'], ['%d']);
            return $existing;
        }
        $ok = $wpdb->insert($table, [
            'reporter_id'    => $reporter_id,
            'target_user_id' => $target_id,
            'reason'         => $reason,
            'status'         => 'pending',
            'created_at'     => current_time('mysql'),
        ]);
        if (false === $ok) {
            return new WP_Error('tap_report_db', __('No se pudo enviar el reporte.', 'travel-agency-platform'));
        }
        return (int) $wpdb->insert_id;
    }

    public static function reports($status = 'pending', $limit = 100) {
        global $wpdb;
        $table = self::reports_table();
        $limit = max(1, min(500, (int) $limit));
        if ('all' === $status) {
            return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit)) ?: [];
        }
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE status = %s ORDER BY id ASC LIMIT %d", (string) $status, $limit)) ?: [];
    }

    public static function update_report($id, $status, $note = '') {
        global $wpdb;
        $status = in_array($status, ['pending', 'resolved', 'dismissed'], true) ? $status : 'dismissed';
        return (bool) $wpdb->update(
            self::reports_table(),
            ['status' => $status, 'admin_note' => sanitize_text_field((string) $note), 'resolved_at' => current_time('mysql')],
            ['id' => (int) $id]
        );
    }

    /** Admin moderation actions for profile reports (GET + nonce + capability). */
    public static function handle_admin_report_action() {
        if (empty($_GET['page']) || 'tap-moderation' !== sanitize_key(wp_unslash($_GET['page']))) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }
        $action = sanitize_key(wp_unslash($_GET['report_action'] ?? ''));
        $id     = absint($_GET['report_id'] ?? 0);
        $nonce  = sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? ''));
        if (!$id || !in_array($action, ['dismiss', 'resolve', 'disable'], true)
            || !wp_verify_nonce($nonce, 'tap_report_' . $action . '_' . $id)) {
            return;
        }
        global $wpdb;
        $table = self::reports_table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
        if (!$row) {
            return;
        }
        if ('disable' === $action) {
            $settings = self::settings((int) $row->target_user_id);
            self::save_settings((int) $row->target_user_id, [
                'enabled' => false,
                'slug'    => $settings['slug'],
                'city'    => $settings['city'],
                'bio'     => $settings['bio'],
            ]);
            self::update_report($id, 'resolved', 'profile_disabled');
        } elseif ('dismiss' === $action) {
            self::update_report($id, 'dismissed');
        } else {
            self::update_report($id, 'resolved');
        }
        wp_safe_redirect(admin_url('admin.php?page=tap-moderation'));
        exit;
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
