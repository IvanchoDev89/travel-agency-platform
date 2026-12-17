<?php
defined('ABSPATH') || exit;

class TAP_API {

    /** Cache invalidation hooks (registered on every request). */
    public static function init() {
        add_action('save_post', [__CLASS__, 'flush_catalog_cache'], 20, 2);
        add_action('deleted_post', [__CLASS__, 'flush_catalog_cache']);
        add_action('updated_post_meta', [__CLASS__, 'maybe_flush_on_meta'], 10, 4);
        add_action('added_post_meta', [__CLASS__, 'maybe_flush_on_meta'], 10, 4);
        add_action('set_object_terms', [__CLASS__, 'maybe_flush_on_terms'], 10, 4);
    }

    /** Taxonomy assignments (location/facets) change public search output. */
    public static function maybe_flush_on_terms($object_id, $terms, $tt_ids, $taxonomy) {
        if (in_array((string) $taxonomy, ['tap_location', 'tap_tour_difficulty', 'tap_tour_type'], true)) {
            self::flush_catalog_cache();
        }
    }

    /** Cached query result (IDs) scoped to the current catalog version. */
    public static function cached_query_get($key) {
        return self::catalog_cache_get('q_' . $key);
    }

    public static function cached_query_set($key, $value) {
        self::catalog_cache_set('q_' . $key, $value);
    }

    /**
     * Lightweight id => title map of published agencies for admin selectors,
     * cached with the catalog version instead of loading full posts on every
     * admin screen render.
     *
     * @return array<int,string>
     */
    public static function agency_options() {
        $cached = self::catalog_cache_get('agency_options');
        if (is_array($cached)) {
            return $cached;
        }
        $ids = get_posts([
            'post_type'      => 'tap_agency',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);
        $options = [];
        if ($ids) {
            $ids = array_map('intval', (array) $ids);
            _prime_post_caches($ids, false, false);
            foreach ($ids as $id) {
                $options[$id] = get_the_title($id);
            }
        }
        self::catalog_cache_set('agency_options', $options);
        return $options;
    }

    private static function catalog_version() {
        return (int) get_option('tap_api_cache_ver', 1);
    }

    /** Bump the catalog version: every cached public response goes stale at once. */
    public static function flush_catalog_cache($post_id = 0, $post = null) {
        $type = $post instanceof WP_Post ? $post->post_type : ($post_id ? get_post_type($post_id) : '');
        $catalog_types = ['tap_agency', 'tap_accommodation', 'tap_room', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment'];
        if ($post_id && $type && !in_array($type, $catalog_types, true)) {
            return;
        }
        update_option('tap_api_cache_ver', self::catalog_version() + 1, false);
    }

    public static function maybe_flush_on_meta($meta_id, $post_id, $meta_key, $meta_value) {
        $key = (string) $meta_key;
        // Any _tap_* meta on a catalog post can affect public output: prices,
        // featured flags, city, active flag, agency approval, etc.
        if (0 === strpos($key, '_tap_')) {
            $catalog_types = ['tap_agency', 'tap_accommodation', 'tap_room', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment'];
            if (in_array(get_post_type($post_id), $catalog_types, true)) {
                self::flush_catalog_cache();
            }
            return;
        }
        if (false !== strpos($key, 'agency')
            || false !== strpos($key, '_is_active')
            || false !== strpos($key, '_status')) {
            self::flush_catalog_cache();
        }
    }

    private static function catalog_cache_get($suffix) {
        $value = get_transient('tap_api_' . self::catalog_version() . '_' . $suffix);
        return false === $value ? null : $value;
    }

    private static function catalog_cache_set($suffix, $value) {
        set_transient('tap_api_' . self::catalog_version() . '_' . $suffix, $value, 5 * MINUTE_IN_SECONDS);
    }

    public static function register_routes() {
        $namespace = 'tap/v1';

        register_rest_route($namespace, '/services', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'get_services'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/services/(?P<type>[a-z_]+)', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'get_services_by_type'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/services/(?P<type>[a-z_]+)/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'get_service_detail'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/agencies', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'get_agencies'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/agencies/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'get_agency_detail'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/search', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'search'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/booking', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'create_booking'],
            'permission_callback' => [__CLASS__, 'check_auth'],
            'args'                => [
                // Optional: replays with the same value return the original booking.
                'idempotency_key' => ['type' => 'string', 'required' => false],
            ],
        ]);

        register_rest_route($namespace, '/booking/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'get_booking'],
            'permission_callback' => [__CLASS__, 'check_auth'],
        ]);

        register_rest_route($namespace, '/my-bookings', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'my_bookings'],
            'permission_callback' => [__CLASS__, 'check_auth'],
        ]);

        register_rest_route($namespace, '/locations', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'get_locations'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/reviews/(?P<type>[a-z_]+)/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'get_reviews'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route($namespace, '/review', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'submit_review'],
            'permission_callback' => [__CLASS__, 'check_auth'],
        ]);

        register_rest_route($namespace, '/availability/(?P<type>[a-z_]+)/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'get_availability'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function check_auth() {
        return is_user_logged_in();
    }

    public static function get_services() {
        $cached = self::catalog_cache_get('svc_all');
        if (null !== $cached) {
            return rest_ensure_response($cached);
        }
        $types = ['tap_accommodation', 'tap_tour', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'];
        $results = [];

        foreach ($types as $type) {
            $posts = get_posts(TAP_Approval::exclude_from_query([
                'post_type'      => $type,
                'posts_per_page' => 10,
                'post_status'    => 'publish',
                'meta_query'     => [
                    ['key' => '_tap_' . TAP_Post_Types::meta_prefix($type) . '_is_active', 'value' => '1'],
                ],
            ], [$type]));

            foreach ($posts as $post) {
                $results[] = self::format_service($post, $type);
            }
        }

        self::catalog_cache_set('svc_all', $results);
        return rest_ensure_response($results);
    }

    public static function get_services_by_type($request) {
        $type = $request->get_param('type');
        $valid_types = ['tap_accommodation', 'tap_tour', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'];

        if (!in_array($type, $valid_types, true)) {
            return new WP_Error('invalid_type', __('Invalid service type', 'travel-agency-platform'), ['status' => 400]);
        }

        // Public, unauthenticated route: an unbounded per_page is a cheap
        // resource-exhaustion vector.
        $per_page = min(100, max(1, absint($request->get_param('per_page') ?: 12)));
        $paged = max(1, absint($request->get_param('page') ?: 1));
        $location = $request->get_param('location');
        $cache_key = 'svc_' . md5($type . '|' . $per_page . '|' . $paged . '|' . (int) $location);
        $cached_page = self::catalog_cache_get($cache_key);
        if (null !== $cached_page) {
            return rest_ensure_response($cached_page);
        }

        $args = TAP_Approval::exclude_from_query([
            'post_type'      => $type,
            'posts_per_page' => intval($per_page),
            'paged'          => intval($paged),
            'post_status'    => 'publish',
            'meta_query'     => [
                ['key' => '_tap_' . TAP_Post_Types::meta_prefix($type) . '_is_active', 'value' => '1'],
            ],
        ], [$type]);

        if ($location) {
            $args['tax_query'] = [
                ['taxonomy' => 'tap_location', 'field' => 'term_id', 'terms' => intval($location)],
            ];
        }

        $query = new WP_Query($args);
        $services = [];

        foreach ($query->posts as $post) {
            $services[] = self::format_service($post, $type);
        }

        $payload = [
            'services'   => $services,
            'total'      => $query->found_posts,
            'pages'      => $query->max_num_pages,
            'current'    => intval($paged),
        ];
        self::catalog_cache_set($cache_key, $payload);
        return rest_ensure_response($payload);
    }

    public static function get_service_detail($request) {
        $type = $request->get_param('type');
        $id = $request->get_param('id');
        $post = get_post($id);

        if (!$post || $post->post_type !== $type || $post->post_status !== 'publish') {
            return new WP_Error('not_found', __('Service not found', 'travel-agency-platform'), ['status' => 404]);
        }

        if (!TAP_Approval::is_service_visible($id, $type)) {
            return new WP_Error('not_found', __('Service not found', 'travel-agency-platform'), ['status' => 404]);
        }

        return rest_ensure_response(self::format_service($post, $type, true));
    }

    public static function get_agencies($request = null) {
        // Public directory: accept page/per_page but keep the legacy flat-array
        // response and cap the page size so one request cannot dump every
        // agency on the site.
        $per_page = 100;
        $paged    = 1;
        if ($request instanceof WP_REST_Request) {
            $per_page = min(200, max(1, absint($request->get_param('per_page') ?: 100)));
            $paged    = max(1, absint($request->get_param('page') ?: 1));
        }
        $cache_key = 'agencies_v2_' . $paged . '_' . $per_page;
        $cached = self::catalog_cache_get($cache_key);
        if (null !== $cached) {
            return rest_ensure_response($cached);
        }
        $agencies = get_posts([
            'post_type'      => 'tap_agency',
            'posts_per_page' => $per_page,
            'paged'          => $paged,
            'post_status'    => 'publish',
            'no_found_rows'  => true,
            'meta_query'     => [
                ['key' => '_tap_agency_verified', 'value' => '1'],
                ['key' => TAP_Approval::STATUS_META, 'value' => TAP_Approval::APPROVED],
                // Legacy approved agencies may have no ACTIVE_META row at all;
                // a strict != 0 silently hid them from the public directory.
                [
                    'relation' => 'OR',
                    ['key' => TAP_Approval::ACTIVE_META, 'compare' => 'NOT EXISTS'],
                    ['key' => TAP_Approval::ACTIVE_META, 'value' => '0', 'compare' => '!='],
                ],
            ],
        ]);

        $result = [];
        foreach ($agencies as $agency) {
            $result[] = self::format_agency($agency);
        }

        self::catalog_cache_set($cache_key, $result);
        return rest_ensure_response($result);
    }

    public static function get_agency_detail($request) {
        $id = $request->get_param('id');
        $post = get_post($id);

        if (!$post || $post->post_type !== 'tap_agency') {
            return new WP_Error('not_found', __('Agency not found', 'travel-agency-platform'), ['status' => 404]);
        }

        if (!TAP_Approval::is_approved($post->ID)) {
            $can_view = current_user_can('manage_options');
            if (!$can_view) {
                $can_view = (int) get_post_meta($post->ID, '_tap_agency_user_id', true) === get_current_user_id();
            }
            if (!$can_view) {
                return new WP_Error('not_found', __('Agency not found', 'travel-agency-platform'), ['status' => 404]);
            }
        }

        $agency = self::format_agency($post, true);

        $service_types = ['tap_accommodation', 'tap_tour', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment'];
        $services = [];
        $services_budget = 200;

        foreach ($service_types as $st) {
            if ($services_budget <= 0) {
                break;
            }
            $prefix = '_tap_' . TAP_Post_Types::meta_prefix($st) . '_agency_id';
            $posts = get_posts([
                'post_type'      => $st,
                'posts_per_page' => min(50, $services_budget),
                'post_status'    => 'publish',
                'no_found_rows'  => true,
                'meta_key'       => $prefix,
                'meta_value'     => $id,
            ]);

            foreach ($posts as $p) {
                $services[] = self::format_service($p, $st);
            }
            $services_budget -= count($posts);
        }

        $agency['services'] = $services;

        return rest_ensure_response($agency);
    }

    public static function search($request) {
        $keyword = $request->get_param('keyword');
        $type = $request->get_param('type');
        $location = $request->get_param('location');
        $difficulty = sanitize_title((string) $request->get_param('difficulty'));
        $tour_type = sanitize_title((string) $request->get_param('tour_type'));
        $check_in = $request->get_param('check_in');
        $check_out = $request->get_param('check_out');
        $guests = $request->get_param('guests');
        $min_price = $request->get_param('min_price');
        $max_price = $request->get_param('max_price');

        if ($difficulty || $tour_type) {
            $type = 'tap_tour';
        }

        $types = $type ? [$type] : ['tap_accommodation', 'tap_tour', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment'];

        $results = [];

        foreach ($types as $pt) {
            $args = [
                'post_type'      => $pt,
                'posts_per_page' => 20,
                'post_status'    => 'publish',
                's'              => $keyword,
                'meta_query'     => [
                    ['key' => '_tap_' . TAP_Post_Types::meta_prefix($pt) . '_is_active', 'value' => '1'],
                ],
            ];

            $args = TAP_Approval::exclude_from_query($args, [$pt]);

            $tax_query = [];
            if ($location) {
                $tax_query[] = ['taxonomy' => 'tap_location', 'field' => 'term_id', 'terms' => intval($location)];
            }
            if ($difficulty && $pt === 'tap_tour' && term_exists($difficulty, 'tap_tour_difficulty')) {
                $tax_query[] = ['taxonomy' => 'tap_tour_difficulty', 'field' => 'slug', 'terms' => $difficulty];
            }
            if ($tour_type && $pt === 'tap_tour' && term_exists($tour_type, 'tap_tour_type')) {
                $tax_query[] = ['taxonomy' => 'tap_tour_type', 'field' => 'slug', 'terms' => $tour_type];
            }
            if (!empty($tax_query)) {
                $args['tax_query'] = $tax_query;
            }

            if ($min_price) {
                $price_key = self::get_price_key($pt);
                if ($price_key) {
                    $args['meta_query'][] = ['key' => $price_key, 'value' => floatval($min_price), 'type' => 'NUMERIC', 'compare' => '>='];
                }
            }

            if ($max_price) {
                $price_key = self::get_price_key($pt);
                if ($price_key) {
                    $args['meta_query'][] = ['key' => $price_key, 'value' => floatval($max_price), 'type' => 'NUMERIC', 'compare' => '<='];
                }
            }

            $query = new WP_Query($args);

            foreach ($query->posts as $post) {
                $results[] = self::format_service($post, $pt);
            }
        }

        return rest_ensure_response([
            'results' => $results,
            'total'   => count($results),
        ]);
    }

    public static function create_booking($request) {
        $params = $request->get_params();

        // Never accept line-item prices from the client; the booking amount is
        // recomputed server-side by TAP_Booking::create().
        unset($params['items']);
        // Currency is derived from the service, never trusted from the caller:
        // a mismatched currency breaks PayPal capture reconciliation.
        unset($params['currency']);

        $service = get_post(absint($params['service_id'] ?? 0));
        $valid_types = array_keys(TAP_Post_Types::get_service_types());
        if (!$service
            || !in_array($service->post_type, $valid_types, true)
            || 'publish' !== $service->post_status
            || !TAP_Approval::is_service_visible((int) $service->ID, $service->post_type)) {
            return new WP_Error('invalid_service', __('Servicio no disponible.', 'travel-agency-platform'), ['status' => 400]);
        }
        $params['service_type'] = $service->post_type;

        // Optional client-supplied key so a retried request does not create a
        // duplicate booking (see TAP_Booking::create()). Scoped to the caller.
        $params['idempotency_key'] = isset($params['idempotency_key']) ? sanitize_text_field((string) $params['idempotency_key']) : '';

        if (empty($params['privacy_consent'])) {
            return new WP_Error('consent_required', __('Debes aceptar el Aviso de Privacidad.', 'travel-agency-platform'), ['status' => 400]);
        }

        $required = ['service_type', 'service_id'];
        foreach ($required as $field) {
            if (empty($params[$field])) {
                /* translators: %s: nombre del campo obligatorio */
                return new WP_Error('missing_field', sprintf(__('Field %s is required', 'travel-agency-platform'), $field), ['status' => 400]);
            }
        }

        $booking = TAP_Booking::create($params);

        if (is_wp_error($booking)) {
            return $booking;
        }

        $user = wp_get_current_user();
        if ($user && is_email($user->user_email)) {
            TAP_Privacy::record_consent($user->user_email, 'booking', $user->ID);
        }

        return rest_ensure_response(self::client_booking_payload($booking));
    }

    /**
     * Client-safe booking payload. The raw row carries internal_notes and
     * commission data that the voucher UI deliberately hides; returning it
     * verbatim over REST defeated that control.
     *
     * @param object|array $booking Raw booking row or create() result.
     * @return object Client-safe booking object.
     */
    public static function client_booking_payload($booking) {
        // TAP_Booking::create() returns ['booking_id'=>..,'booking_code'=>..];
        // get_booking() returns a row object. Support both shapes.
        if (is_array($booking)) { $booking = (object) $booking; }
        $fields = [
            'id', 'booking_code', 'service_type', 'service_id', 'service_title',
            'room_id', 'slot_id', 'package_id', 'check_in', 'check_out',
            'adults', 'children', 'nights', 'total_amount', 'currency',
            'amount_paid', 'booking_fee', 'status', 'payment_status',
            'guest_name', 'guest_email', 'guest_phone', 'notes',
            'refund_amount', 'refund_percent', 'cancellation_policy',
            'agency_id', 'created_at', 'updated_at',
        ];
        $out = [];
        foreach ($fields as $key) {
            if (isset($booking->{$key})) { $out[$key] = $booking->{$key}; }
        }
        // Legacy clients read 'booking_id'; keep the alias alongside 'id'.
        $legacy_id = $booking->id ?? $booking->booking_id ?? 0;
        if ($legacy_id) { $out['booking_id'] = (int) $legacy_id; }
        if (isset($booking->items)) { $out['items'] = $booking->items; }
        return (object) $out;
    }

    public static function get_booking($request) {
        $booking = TAP_Booking::get_booking($request->get_param('id'));

        if (!$booking) {
            return new WP_Error('not_found', __('Booking not found', 'travel-agency-platform'), ['status' => 404]);
        }

        if ((int) $booking->client_id !== (int) get_current_user_id() && !current_user_can('manage_options')) {
            return new WP_Error('forbidden', __('Access denied', 'travel-agency-platform'), ['status' => 403]);
        }

        $booking->items = TAP_Booking::get_booking_items($booking->id);

        return rest_ensure_response(self::client_booking_payload($booking));
    }

    public static function my_bookings() {
        $user_id = get_current_user_id();
        $bookings = TAP_Booking::get_client_bookings($user_id);

        // Prime the service posts and fetch every item set in one query so the
        // loop below never queries per booking.
        if ($bookings) {
            $service_ids = array_values(array_filter(array_map(static fn($b) => (int) $b->service_id, $bookings)));
            if ($service_ids) {
                get_posts([
                    'post__in'       => $service_ids,
                    'post_type'      => 'any',
                    'post_status'    => 'any',
                    'posts_per_page' => count($service_ids),
                ]);
            }
        }
        $items_by_booking = TAP_Booking::get_booking_items_for(array_map(static fn($b) => (int) $b->id, $bookings));

        foreach ($bookings as &$booking) {
            $service = get_post($booking->service_id);
            $booking->service_title = $service ? $service->post_title : 'N/A';
            $booking->items = $items_by_booking[(int) $booking->id] ?? [];
        }

        return rest_ensure_response(array_map([__CLASS__, 'client_booking_payload'], $bookings));
    }

    public static function get_locations() {
        $terms = get_terms([
            'taxonomy'   => 'tap_location',
            'hide_empty' => false,
            'orderby'    => 'name',
        ]);

        $locations = [];
        foreach ($terms as $term) {
            $locations[] = [
                'id'       => $term->term_id,
                'name'     => $term->name,
                'slug'     => $term->slug,
                'count'    => $term->count,
                'parent'   => $term->parent,
            ];
        }

        return rest_ensure_response($locations);
    }

    public static function get_reviews($request) {
        global $wpdb;
        $type = (string) $request->get_param('type');
        $id = absint($request->get_param('id'));

        if (!in_array($type, TAP_Reviews::service_types(), true) || !$id) {
            return new WP_Error('invalid_params', __('Parámetros inválidos.', 'travel-agency-platform'), ['status' => 400]);
        }

        $reviews = $wpdb->get_results($wpdb->prepare(
            "SELECT r.id, r.service_type, r.service_id, r.user_id,
                    r.rating, r.title, r.content, r.images,
                    r.reply, r.reply_author, r.reply_at,
                    r.is_verified, r.created_at,
                    u.display_name as user_name
            FROM {$wpdb->prefix}tap_reviews r
            JOIN {$wpdb->users} u ON r.user_id = u.ID
            WHERE r.service_type = %s AND r.service_id = %d AND r.is_approved = 1
            ORDER BY r.created_at DESC
            LIMIT %d",
            $type,
            $id,
            100
        ));

        foreach ($reviews as $rev) {
            $urls = [];
            if (!empty($rev->images)) {
                foreach (array_filter(array_map('absint', explode(',', (string) $rev->images))) as $aid) {
                    $u = wp_get_attachment_url($aid);
                    if ($u) $urls[] = $u;
                }
            }
            $rev->image_urls = $urls;
        }
        return rest_ensure_response($reviews);
    }

    public static function submit_review($request) {
        global $wpdb;
        $uid = get_current_user_id();

        $params = $request->get_params();
        $required = ['service_type', 'service_id', 'rating', 'content'];

        foreach ($required as $field) {
            if (empty($params[$field])) {
                /* translators: %s: nombre del campo obligatorio */
                return new WP_Error('missing_field', sprintf(__('Field %s is required', 'travel-agency-platform'), $field), ['status' => 400]);
            }
        }

        $service_type = sanitize_text_field($params['service_type']);
        $service_id   = intval($params['service_id']);
        if (!is_numeric($params['rating']) || (float) $params['rating'] < 1 || (float) $params['rating'] > 5) {
            return new WP_Error('invalid_rating', __('La calificación debe estar entre 1 y 5.', 'travel-agency-platform'), ['status' => 400]);
        }
        $rating = (float) $params['rating'];

        // Service must exist, be reviewable and published.
        $svc = get_post($service_id);
        if (!in_array($service_type, TAP_Reviews::service_types(), true) || !$svc || $svc->post_type !== $service_type || 'publish' !== $svc->post_status) {
            return new WP_Error('invalid_service', __('El servicio no está disponible para reseñar.', 'travel-agency-platform'), ['status' => 400]);
        }

        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}tap_reviews WHERE user_id = %d AND service_type = %s AND service_id = %d",
            $uid,
            $service_type,
            $service_id
        ));

        if ($existing > 0) {
            return new WP_Error('duplicate', __('You already reviewed this service', 'travel-agency-platform'), ['status' => 409]);
        }

        // Verified-only: the author must hold a confirmed or completed booking.
        $booking_id = !empty($params['booking_id']) ? intval($params['booking_id']) : 0;
        if ($booking_id) {
            $booking = TAP_Reviews::match_booking($uid, $booking_id);
            if (!$booking || (int) $booking->service_id !== $service_id || (string) $booking->service_type !== $service_type) {
                return new WP_Error('review_not_verified', TAP_Reviews::verified_only_message(), ['status' => 403]);
            }
        } else {
            $booking = TAP_Reviews::latest_booking($uid, $service_type, $service_id);
            if (!$booking) {
                return new WP_Error('review_not_verified', TAP_Reviews::verified_only_message(), ['status' => 403]);
            }
            $booking_id = (int) $booking->id;
        }

        $content = sanitize_textarea_field($params['content']);
        $title   = !empty($params['title']) ? sanitize_text_field($params['title']) : '';

        // Optional review photos: validate ownership.
        $images = '';
        if (!empty($params['images'])) {
            $raw_ids = is_array($params['images']) ? $params['images'] : explode(',', (string) $params['images']);
            $ids = [];
            foreach ($raw_ids as $rid) {
                $rid = absint($rid);
                if (!$rid) continue;
                $att = get_post($rid);
                if (!$att || $att->post_type !== 'attachment') continue;
                // Owner check: only the user's own uploads.
                if ((int) $att->post_author !== $uid && !current_user_can('manage_options')) continue;
                $ids[] = $rid;
            }
            $ids = array_values(array_unique($ids));
            $images = implode(',', array_slice($ids, 0, 6));
        }

        $hit     = TAP_Moderation::assess($title . ' ' . $content, 'review');
        if (TAP_Moderation::BLOCK === $hit['status']) {
            return new WP_Error('review_blocked', __('Your review did not pass our safety checks. Please adjust it and try again.', 'travel-agency-platform'), ['status' => 400]);
        }

        $wpdb->insert(
            $wpdb->prefix . 'tap_reviews',
            [
                'service_type' => $service_type,
                'service_id'   => $service_id,
                'user_id'      => $uid,
                'booking_id'   => $booking_id,
                'is_verified'  => 1,
                'rating'       => $rating,
                'title'        => $title,
                'content'      => $content,
                'images'       => $images,
                'is_approved'  => 0,
                'mod_status'   => $hit['status'],
                'mod_reason'   => $hit['reason'],
            ]
        );

        $is_moderated = TAP_Moderation::REVIEW === $hit['status'];
        return rest_ensure_response([
            'message'   => $is_moderated
                ? __('Review submitted and pending moderation', 'travel-agency-platform')
                : __('Review submitted and pending approval', 'travel-agency-platform'),
            'review_id' => $wpdb->insert_id,
        ]);
    }

    /**
     * Per-date availability for a service.
     *
     * The endpoint used to read `tap_availability`, a legacy table that no
     * code writes to, so it always answered with an empty list. It now reads
     * the sources that actually hold the data:
     *
     * - accommodations: the per-room calendar (`tap_daily_pricing`), aggregated
     *   over the accommodation's rooms (blocked nights + cheapest rate).
     * - tours: not exposed here. Capacity is per-date and depends on the live
     *   booking load, so the booking form (`tap_booking_create`) is the
     *   authoritative check. Returning an empty list keeps the contract.
     */
    public static function get_availability($request) {
        global $wpdb;
        $type = (string) $request->get_param('type');
        $id   = absint($request->get_param('id'));
        $from = $request->get_param('from');
        $to   = $request->get_param('to');

        if (!in_array($type, TAP_Reviews::service_types(), true) || !$id) {
            return new WP_Error('invalid_params', __('Parámetros inválidos.', 'travel-agency-platform'), ['status' => 400]);
        }

        if ('tap_accommodation' !== $type) {
            return rest_ensure_response([]);
        }

        $where  = "pm.meta_key = '_tap_room_accommodation_id' AND pm.meta_value = %d";
        $params = [(string) $id];

        if ($from) {
            $where .= ' AND dp.date >= %s';
            $params[] = (string) $from;
        }
        if ($to) {
            $where .= ' AND dp.date <= %s';
            $params[] = (string) $to;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT dp.date,
                    COUNT(*) AS rooms,
                    SUM(CASE WHEN dp.is_blocked = 1 THEN 1 ELSE 0 END) AS blocked_rooms,
                    MIN(dp.price) AS min_price,
                    MAX(dp.min_stay) AS min_stay
               FROM {$wpdb->prefix}tap_daily_pricing dp
               INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = dp.room_id
              WHERE {$where}
              GROUP BY dp.date
              ORDER BY dp.date ASC
              LIMIT 366",
            $params
        ));

        $availability = array_map(static function ($row) {
            $rooms   = (int) $row->rooms;
            $blocked = (int) $row->blocked_rooms;
            return [
                'date'          => (string) $row->date,
                'rooms'         => $rooms,
                'blocked_rooms' => $blocked,
                'available'     => $blocked < $rooms,
                'price'         => null === $row->min_price ? null : (float) $row->min_price,
                'min_stay'      => null === $row->min_stay ? null : (int) $row->min_stay,
            ];
        }, $rows);

        return rest_ensure_response($availability);
    }

    private static function format_service($post, $type, $detailed = false) {
        $prefix = '_tap_' . TAP_Post_Types::meta_prefix($type);
        $price_key = self::get_price_key($type);

        $data = [
            'id'            => $post->ID,
            'title'         => $post->post_title,
            'slug'          => $post->post_slug ?? $post->post_name,
            'type'          => $type,
            'type_label'    => TAP_Post_Types::get_service_types()[$type] ?? $type,
            'excerpt'       => get_the_excerpt($post),
            'thumbnail'     => get_the_post_thumbnail_url($post->ID, 'medium'),
            'thumbnail_large' => get_the_post_thumbnail_url($post->ID, 'large'),
            'permalink'     => get_permalink($post->ID),
            'price'         => self::display_price($post->ID, $type),
            'currency'      => get_post_meta($post->ID, $prefix . '_currency', true) ?: 'USD',
            'is_active'     => get_post_meta($post->ID, $prefix . '_is_active', true) === '1',
            'agency_id'     => intval(get_post_meta($post->ID, $prefix . '_agency_id', true)),
            'created_at'    => $post->post_date,
        ];

        $locations = wp_get_post_terms($post->ID, 'tap_location');
        $data['locations'] = [];
        foreach ($locations as $loc) {
            $data['locations'][] = ['id' => $loc->term_id, 'name' => $loc->name, 'slug' => $loc->slug];
        }

        $cats = wp_get_post_terms($post->ID, 'tap_service_cat');
        $data['categories'] = [];
        foreach ($cats as $cat) {
            $data['categories'][] = ['id' => $cat->term_id, 'name' => $cat->name];
        }

        if (!$detailed) {
            return $data;
        }

        $data['content'] = apply_filters('the_content', $post->post_content);
        $data['meta'] = self::get_all_meta($post->ID, $prefix);

        $agency_id = $data['agency_id'];
        if ($agency_id) {
            $agency = get_post($agency_id);
            $data['agency'] = $agency ? [
                'id'    => $agency->ID,
                'name'  => $agency->post_title,
                'url'   => get_permalink($agency->ID),
            ] : null;
        }

        $data['average_rating'] = self::get_average_rating($type, $post->ID);
        $data['review_count'] = self::get_review_count($type, $post->ID);

        return $data;
    }

    private static function format_agency($post, $detailed = false) {
        $data = [
            'id'           => $post->ID,
            'name'         => $post->post_title,
            'slug'         => $post->post_name,
            'description'  => apply_filters('the_content', $post->post_content),
            'excerpt'      => get_the_excerpt($post),
            'logo'         => get_the_post_thumbnail_url($post->ID, 'medium'),
            'email'        => get_post_meta($post->ID, '_tap_agency_email', true),
            'phone'        => get_post_meta($post->ID, '_tap_agency_phone', true),
            'whatsapp'     => get_post_meta($post->ID, '_tap_agency_whatsapp', true),
            'website'      => get_post_meta($post->ID, '_tap_agency_website', true),
            'address'      => get_post_meta($post->ID, '_tap_agency_address', true),
            'city'         => get_post_meta($post->ID, '_tap_agency_city', true),
            'country'      => get_post_meta($post->ID, '_tap_agency_country', true),
            'is_verified'  => get_post_meta($post->ID, '_tap_agency_verified', true) === '1',
            'permalink'    => get_permalink($post->ID),
        ];

        if ($detailed) {
            $data['service_count'] = self::count_agency_services($post->ID);
        }

        return $data;
    }

    public static function platform_support_phone() {
        return (string) get_option('tap_support_phone', '');
    }

    /**
     * Authoritative "from" price displayed to travelers. Accommodations are
     * priced by their room units; the legacy property-level field is only a
     * fallback when no rooms exist. Every surface uses this single source.
     */
    public static function display_price($post_id, $type) {
        $post_id = (int) $post_id;
        if ('tap_accommodation' === $type) {
            global $wpdb;
            // Lowest positive room price in a single aggregate query: never
            // load every room row of the accommodation just to find the min.
            $min = (float) $wpdb->get_var($wpdb->prepare(
                "SELECT MIN(CAST(pm_price.meta_value AS DECIMAL(15,2)))
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm_acc
                    ON pm_acc.post_id = p.ID AND pm_acc.meta_key = '_tap_room_accommodation_id'
                 INNER JOIN {$wpdb->postmeta} pm_price
                    ON pm_price.post_id = p.ID AND pm_price.meta_key = '_tap_room_price_per_night'
                 WHERE p.post_type = 'tap_room'
                   AND p.post_status = 'publish'
                   AND pm_acc.meta_value = %s
                   AND CAST(pm_price.meta_value AS DECIMAL(15,2)) > 0",
                (string) $post_id
            ));
            if ($min > 0) { return $min; }
        }
        $key = self::get_price_key($type);
        return $key ? (float) get_post_meta($post_id, $key, true) : 0;
    }

    public static function get_price_key($type) {
        $keys = [
            'tap_accommodation' => '_tap_acc_price_per_night',
            'tap_tour'          => '_tap_tour_price_adult',
            'tap_transport'     => '_tap_trans_price',
            'tap_car_rental'    => '_tap_car_price_per_day',
            'tap_boat'          => '_tap_boat_price_half',
            'tap_package'       => '_tap_pkg_price',
            'tap_equipment'     => '_tap_eq_price_day',
        ];
        return $keys[$type] ?? null;
    }

    private static function get_all_meta($post_id, $prefix) {
        global $wpdb;
        $metas = $wpdb->get_results($wpdb->prepare(
            "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
            $post_id,
            $prefix . '%'
        ));

        // This payload is public. Return an explicit allowlist of descriptive
        // / pricing / capacity fields instead of every prefixed meta key, so
        // operational internals (overbooking %, commission, costs, owner
        // user ids, vehicle/route linkage) can never leak by prefix accident.
        $denied_fragments = [
            'agency_id', 'is_active', 'user_id', 'commission', 'cost', 'margin',
            'markup', 'supplier', 'internal', 'overbooking', 'vehicle_id',
            'route_id', 'deposit', 'quantity',
        ];
        $result = [];
        foreach ($metas as $meta) {
            $key = str_replace($prefix . '_', '', $meta->meta_key);
            $lower = strtolower((string) $key);
            $denied = false;
            foreach ($denied_fragments as $fragment) {
                if (false !== strpos($lower, $fragment)) {
                    $denied = true;
                    break;
                }
            }
            if ($denied) {
                continue;
            }
            $result[$key] = maybe_unserialize($meta->meta_value);
        }

        return $result;
    }

    private static function get_meta_float($post_id, $key) {
        return floatval(get_post_meta($post_id, $key, true));
    }

    private static function count_agency_services($agency_id) {
        global $wpdb;
        $types = ['tap_accommodation', 'tap_tour', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'];
        $meta_keys = [];
        foreach ($types as $type) {
            $key = TAP_Post_Types::agency_meta_key($type);
            if ($key) { $meta_keys[] = $key; }
        }
        if (!$meta_keys) { return 0; }

        $type_ph = implode(',', array_fill(0, count($types), '%s'));
        $key_ph  = implode(',', array_fill(0, count($meta_keys), '%s'));
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT p.ID)
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
             WHERE p.post_status = 'publish'
               AND p.post_type IN ({$type_ph})
               AND pm.meta_key IN ({$key_ph})
               AND pm.meta_value = %s",
            array_merge($types, $meta_keys, [(string) (int) $agency_id])
        ));
    }

    /**
     * Prime the per-request rating cache for many services in one query.
     * get_rating_stats() then finds every pair in wp_cache and issues no SQL.
     *
     * @param array<int,array{0:string,1:int}> $pairs [type, service_id] tuples.
     */
    public static function prime_rating_stats(array $pairs) {
        global $wpdb;
        $todo = [];
        $types = [];
        $ids = [];
        foreach ($pairs as $pair) {
            $type = (string) ($pair[0] ?? '');
            $id   = (int) ($pair[1] ?? 0);
            if ($type === '' || $id <= 0) continue;
            $key = 'tap_rating_' . $type . '_' . $id;
            if (false === wp_cache_get($key, 'tap_ratings')) {
                $todo[$key] = ['type' => $type, 'id' => $id];
                $types[$type] = $type;
                $ids[$id] = $id;
                // wp_cache is per-request (non-persistent): a zero here is
                // harmless and stops get_rating_stats() from issuing 2 SQL
                // queries for services with no reviews.
                wp_cache_set($key, ['avg' => 0.0, 'count' => 0], 'tap_ratings', 300);
            }
        }
        if (!$todo) return;

        // One grouped query, scoped to the requested services (no full scan).
        // The zero entries above are overwritten only for services with real
        // approved reviews.
        $type_ph = implode(',', array_fill(0, count($types), '%s'));
        $id_ph   = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT service_type, service_id, AVG(rating) AS avg_rating, COUNT(*) AS total
             FROM {$wpdb->prefix}tap_reviews
             WHERE is_approved = 1
               AND service_type IN ($type_ph)
               AND service_id IN ($id_ph)
             GROUP BY service_type, service_id",
            array_merge(array_values($types), array_values($ids))
        ));
        foreach ((array) $rows as $row) {
            $key = 'tap_rating_' . $row->service_type . '_' . (int) $row->service_id;
            if (isset($todo[$key])) {
                wp_cache_set($key, [
                    'avg'   => floatval($row->avg_rating),
                    'count' => intval($row->total),
                ], 'tap_ratings', 300);
            }
        }
    }

    public static function get_rating_stats($type, $service_id) {
        global $wpdb;
        $key   = 'tap_rating_' . $type . '_' . (int) $service_id;
        $cached = wp_cache_get($key, 'tap_ratings');
        if (false !== $cached) {
            return $cached;
        }
        $stats = [
            'avg'   => floatval($wpdb->get_var($wpdb->prepare(
                "SELECT AVG(rating) FROM {$wpdb->prefix}tap_reviews WHERE service_type = %s AND service_id = %d AND is_approved = 1",
                $type, $service_id
            ))),
            'count' => intval($wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}tap_reviews WHERE service_type = %s AND service_id = %d AND is_approved = 1",
                $type, $service_id
            ))),
        ];
        wp_cache_set($key, $stats, 'tap_ratings', 300);
        return $stats;
    }

    public static function get_favorites($user_id = null) {
        if (!$user_id) {
            $user_id = get_current_user_id();
        }
        if (!$user_id) {
            return [];
        }
        $favorites = get_user_meta($user_id, 'tap_favorites', true);
        return is_array($favorites) ? array_map('intval', $favorites) : [];
    }

    public static function is_favorite($post_id) {
        $user_id = get_current_user_id();
        if (!$user_id) {
            return false;
        }
        return in_array((int) $post_id, self::get_favorites($user_id), true);
    }

    private static function get_average_rating($type, $service_id) {
        global $wpdb;
        return floatval($wpdb->get_var($wpdb->prepare(
            "SELECT AVG(rating) FROM {$wpdb->prefix}tap_reviews WHERE service_type = %s AND service_id = %d AND is_approved = 1",
            $type,
            $service_id
        )));
    }

    private static function get_review_count($type, $service_id) {
        global $wpdb;
        return intval($wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}tap_reviews WHERE service_type = %s AND service_id = %d AND is_approved = 1",
            $type,
            $service_id
        )));
    }
}
