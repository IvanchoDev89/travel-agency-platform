<?php
/**
 * TAP_Site_Hardening — small, low-risk WordPress hardening filters.
 *
 * All checks are scoped so the platform's own public /tap/v1/* REST routes,
 * the front-end and wp-admin keep working exactly as before.
 */
defined('ABSPATH') || exit;

class TAP_Site_Hardening {

    public static function init() {
        // XML-RPC is unused by the platform (no Jetpack / IXR / remote publishing).
        add_filter('xmlrpc_enabled', '__return_false');
        // `xmlrpc_enabled` still leaves unauthenticated pingbacks reachable,
        // which are a classic reflection/SSRF amplifier: drop every method.
        add_filter('xmlrpc_methods', '__return_empty_array');

        // Stop anonymous user enumeration without touching /tap/v1/* or admin.
        add_filter('rest_pre_dispatch', [__CLASS__, 'block_user_discovery'], 10, 3);

        // The core /wp/v2/tap_* routes would otherwise expose every published
        // listing/agency regardless of approval state. Public data is served
        // by the platform's own /tap/v1 API with visibility rules applied.
        add_filter('rest_pre_dispatch', [__CLASS__, 'guard_core_cpt_rest'], 10, 3);

        // Core /wp/v2/search searches every show_in_rest post type, including
        // platform listings hidden by the approval workflow.
        add_filter('rest_pre_dispatch', [__CLASS__, 'guard_core_search'], 10, 3);

        // Redirect ?author=N author archives (no author.php in the theme).
        add_action('template_redirect', [__CLASS__, 'redirect_author_archives']);

        // The core users sitemap lists every author login publicly; the site
        // does not expose author archives, so drop that provider.
        add_filter('wp_sitemaps_add_provider', [__CLASS__, 'remove_users_sitemap'], 10, 2);
    }

    /** Remove the users sitemap provider (wp-sitemap-users-*.xml). */
    public static function remove_users_sitemap($provider, $name) {
        return 'users' === $name ? false : $provider;
    }

    /**
     * Block only the anonymous core user-listing routes. Using
     * rest_pre_dispatch (3 args) lets us scope by the real route, unlike
     * rest_authentication_errors which would break every public tap/v1 route.
     */
    public static function block_user_discovery($result, $server, $request) {
        $route = (string) $request->get_route();
        // /wp/v2/users and /wp/v2/users/<id> are the enumeration vectors.
        // The REST route uses the "wp" namespace, not the URL prefix (wp-json).
        if (!preg_match('#^/wp/v2/users(?:/\d+)?$#', $route)) {
            return $result;
        }
        if (is_user_logged_in() && current_user_can('list_users')) {
            return $result; // editors/admins keep their user queries
        }
        return new WP_Error(
            'rest_forbidden',
            __('No autorizado.', 'travel-agency-platform'),
            ['status' => rest_authorization_required_code()]
        );
    }

    /**
     * Guard the core REST routes of platform post types (/wp/v2/tap_*).
     *
     * Collections and writes require a privileged user; a single-item read is
     * public only when the post is published AND visible under the approval
     * workflow (approved/active agency, or a public help/spot post). This
     * closes the bypass where pending agencies' published posts leaked via
     * the stock controller while /tap/v1 hid them.
     */
    public static function guard_core_cpt_rest($result, $server, $request) {
        $route = (string) $request->get_route();
        if (!preg_match('#^/wp/v2/(tap_[a-z_]+)(?:/(\d+))?(/.*)?$#', $route, $m)) {
            return $result;
        }
        $type = $m[1];
        $id   = isset($m[2]) && '' !== $m[2] ? (int) $m[2] : 0;
        $sub  = isset($m[3]) ? (string) $m[3] : '';
        $obj  = get_post_type_object($type);
        if (!$obj || empty($obj->show_in_rest)) {
            return $result;
        }

        if (current_user_can('manage_options')) {
            return $result;
        }
        $method = strtoupper((string) $request->get_method());

        // Single-item public read of a visible, published post.
        if ('GET' === $method && $id && '' === $sub) {
            $post = get_post($id);
            if ($post && (int) $post->ID === $id && $type === $post->post_type && 'publish' === $post->post_status) {
                if (self::core_rest_post_visible($post, $type)) {
                    return $result;
                }
            }
            return new WP_Error('rest_post_invalid_id', __('No encontrado.', 'travel-agency-platform'), ['status' => 404]);
        }

        // Writes and sub-resources (autosaves, revisions) need edit rights on
        // the specific post (collection creates need the type's edit cap).
        if ($id && current_user_can('edit_post', $id)) {
            return $result;
        }
        if (!$id && 'GET' !== $method && isset($obj->cap->edit_posts) && current_user_can($obj->cap->edit_posts)) {
            return $result;
        }

        return new WP_Error(
            'rest_forbidden',
            __('No autorizado.', 'travel-agency-platform'),
            ['status' => rest_authorization_required_code()]
        );
    }

    private static function core_rest_post_visible($post, $type) {
        if (!class_exists('TAP_Approval')) {
            return 'publish' === $post->post_status;
        }
        if ('tap_agency' === $type) {
            return TAP_Approval::is_approved((int) $post->ID);
        }
        if ('tap_room' === $type) {
            $parent = (int) get_post_meta($post->ID, '_tap_room_accommodation_id', true);
            return $parent && TAP_Approval::is_service_visible($parent, 'tap_accommodation');
        }
        $services = class_exists('TAP_Post_Types') && method_exists('TAP_Post_Types', 'get_service_types')
            ? TAP_Post_Types::get_service_types()
            : [];
        if (isset($services[$type])) {
            return TAP_Approval::is_service_visible((int) $post->ID, $type);
        }
        // Help articles, destination spots and other public editorial types.
        return true;
    }

    /**
     * Keep platform post types out of the stock core search endpoint for
     * non-admins. Without this, pending/rejected agency listings published
     * with post_status=publish leak through /wp/v2/search.
     */
    public static function guard_core_search($result, $server, $request) {
        $route = trim((string) $request->get_route(), '/');
        if ('wp/v2/search' !== $route || current_user_can('manage_options')) {
            return $result;
        }
        $subtype = $request->get_param('subtype');
        if (is_array($subtype)) {
            $subtypes = array_values(array_filter(array_map('sanitize_key', $subtype)));
        } elseif (is_string($subtype) && '' !== $subtype) {
            $subtypes = [sanitize_key($subtype)];
        } else {
            $subtypes = [];
        }
        $tap_types = [
            'tap_agency', 'tap_accommodation', 'tap_room', 'tap_tour', 'tap_experience',
            'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment',
            'tap_spot', 'tap_help',
        ];
        // A search explicitly limited to unrelated post types stays available.
        if ($subtypes && !in_array('any', $subtypes, true) && !array_intersect($subtypes, $tap_types)) {
            return $result;
        }
        return new WP_Error(
            'rest_forbidden',
            __('No autorizado.', 'travel-agency-platform'),
            ['status' => rest_authorization_required_code()]
        );
    }

    /** Send ?author=N requests to the home page instead of an author archive. */
    public static function redirect_author_archives() {
        if (is_admin() || !is_author()) {
            return;
        }
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
}
