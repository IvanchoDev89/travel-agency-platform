<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/data/destination-spot-corrections.php';

/**
 * Educational destination spots — the data behind the interactive Destinations map.
 *
 * A `tap_spot` is a place worth learning about (parque nacional, reserva
 * biológica, volcán, refugio de vida silvestre, playa protegida, sitio
 * arqueológico, …). Each spot is fully editable from wp-admin: title, rich
 * description, featured image, category (`tap_spot_type`), coordinates and a
 * handful of educational meta fields (datos de interés, horario, tarifa,
 * accesibilidad, año de creación, extensión, provincia).
 *
 * The map shortcode `[tap_destinations_map]` (class-shortcode-search.php) reads
 * these spots; the single template renders the educational page for each one.
 */
class TAP_Destination_Spots {

    const CPT = 'tap_spot';
    const TAX = 'tap_spot_type';
    const SEED_OPTION = 'tap_spot_seed';
    const ENRICH_OPTION = 'tap_spot_enriched';
    const ENRICH_VERSION = 2;
    const PAGE_OPTION = 'tap_spot_page_id';
    const TYPES_SIGNATURE_OPTION = 'tap_spot_types_signature';
    const SPOTS_SIGNATURE_OPTION = 'tap_spot_sync_signature';

    /** Default categories (slug => label). Labels are translated at register time. */
    public static function default_types() {
        return [
            'parque-nacional'        => __('Parque Nacional', 'travel-agency-platform'),
            'reserva-biologica'      => __('Reserva Biológica', 'travel-agency-platform'),
            'refugio-vida-silvestre' => __('Refugio de Vida Silvestre', 'travel-agency-platform'),
            'volcan'                 => __('Volcán', 'travel-agency-platform'),
            'playa-protegida'        => __('Playa Protegida', 'travel-agency-platform'),
            'sitio-arqueologico'     => __('Sitio Arqueológico', 'travel-agency-platform'),
            'zona-protegida'         => __('Zona Protectora', 'travel-agency-platform'),
            'monumento-natural'      => __('Monumento Natural', 'travel-agency-platform'),
            'termas'                 => __('Termas', 'travel-agency-platform'),
            'pueblo'                 => __('Pueblo Turístico', 'travel-agency-platform'),
            'mirador'                => __('Mirador', 'travel-agency-platform'),
        ];
    }

    /** Default map coordinates: roughly the geographic centre of Costa Rica. */
    public static function default_center() {
        return ['lat' => 9.7489, 'lng' => -83.7534, 'zoom' => 8];
    }

    /**
     * Educational meta fields. Kept in one place so the metabox, the save
     * handler, the REST payload and the tests all agree on names/order.
     *
     * @return array<string,array{label:string,type:string,desc?:string}>
     */
    public static function fields() {
        return [
            '_tap_spot_lat'        => ['label' => __('Latitud', 'travel-agency-platform'), 'type' => 'text', 'desc' => __('Decimal, p. ej. 10.4631', 'travel-agency-platform')],
            '_tap_spot_lng'        => ['label' => __('Longitud', 'travel-agency-platform'), 'type' => 'text', 'desc' => __('Decimal, p. ej. -84.7033', 'travel-agency-platform')],
            '_tap_spot_province'   => ['label' => __('Provincia', 'travel-agency-platform'), 'type' => 'text'],
            '_tap_spot_region'     => ['label' => __('Región', 'travel-agency-platform'), 'type' => 'text', 'desc' => __('p. ej. Guanacaste, Caribe Sur', 'travel-agency-platform')],
            '_tap_spot_ecosystem'  => ['label' => __('Ecosistema', 'travel-agency-platform'), 'type' => 'text', 'desc' => __('p. ej. Bosque nuboso, Humedal', 'travel-agency-platform')],
            '_tap_spot_altitude'   => ['label' => __('Altitud', 'travel-agency-platform'), 'type' => 'text', 'desc' => __('p. ej. 1 670 msnm', 'travel-agency-platform')],
            '_tap_spot_interest'   => ['label' => __('Datos de interés', 'travel-agency-platform'), 'type' => 'textarea', 'desc' => __('Uno por línea. Se muestran como viñetas.', 'travel-agency-platform')],
            '_tap_spot_biodiversity' => ['label' => __('Biodiversidad', 'travel-agency-platform'), 'type' => 'textarea', 'desc' => __('Una especie o grupo por línea.', 'travel-agency-platform')],
            '_tap_spot_activities' => ['label' => __('Actividades recomendadas', 'travel-agency-platform'), 'type' => 'textarea', 'desc' => __('Una por línea.', 'travel-agency-platform')],
            '_tap_spot_tips'       => ['label' => __('Consejos para el visitante', 'travel-agency-platform'), 'type' => 'textarea', 'desc' => __('Uno por línea.', 'travel-agency-platform')],
            '_tap_spot_conservation' => ['label' => __('Conservación', 'travel-agency-platform'), 'type' => 'textarea', 'desc' => __('Estado, amenazas y esfuerzos de conservación.', 'travel-agency-platform')],
            '_tap_spot_best_season' => ['label' => __('Mejor época', 'travel-agency-platform'), 'type' => 'text', 'desc' => __('p. ej. Diciembre a abril', 'travel-agency-platform')],
            '_tap_spot_schedule'   => ['label' => __('Horario', 'travel-agency-platform'), 'type' => 'text'],
            '_tap_spot_fee'        => ['label' => __('Tarifa', 'travel-agency-platform'), 'type' => 'text'],
            '_tap_spot_area'       => ['label' => __('Extensión', 'travel-agency-platform'), 'type' => 'text'],
            '_tap_spot_created'    => ['label' => __('Año de creación', 'travel-agency-platform'), 'type' => 'text'],
            '_tap_spot_accessibility' => ['label' => __('Accesibilidad', 'travel-agency-platform'), 'type' => 'text'],
            '_tap_spot_website'    => ['label' => __('Sitio oficial', 'travel-agency-platform'), 'type' => 'url'],
            '_tap_spot_official_url' => ['label' => __('Fuente oficial de los datos', 'travel-agency-platform'), 'type' => 'url', 'desc' => __('Enlace a SINAC, UNESCO u otra fuente verificable.', 'travel-agency-platform')],
        ];
    }

    /** Fields whose value is a one-per-line list (rendered as bullets). */
    public static function list_fields() {
        return ['_tap_spot_interest', '_tap_spot_biodiversity', '_tap_spot_activities', '_tap_spot_tips'];
    }

    /** Numeric/coordinate fields that must be sanitized differently. */
    public static function coord_fields() {
        return ['_tap_spot_lat', '_tap_spot_lng'];
    }

    // ---------------------------------------------------------------------
    // Registration
    // ---------------------------------------------------------------------

    public static function register() {
        self::register_cpt();
        self::register_taxonomy();
        add_action('save_post', [__CLASS__, 'clear_map_cache']);
        add_action('deleted_post', [__CLASS__, 'clear_map_cache']);
        // Approval toggles only postmeta, so save_post never fires: purge the
        // cached pins explicitly when an agency is approved or rejected.
        add_action('tap_agency_approved', [__CLASS__, 'clear_map_cache']);
        add_action('tap_agency_rejected', [__CLASS__, 'clear_map_cache']);

        add_filter('manage_tap_spot_posts_columns', [__CLASS__, 'admin_columns']);
        add_action('manage_tap_spot_posts_custom_column', [__CLASS__, 'admin_column'], 10, 2);
    }

    /**
     * "Ubicación" column in the destinations list.
     *
     * Makes the unification visible at a glance: a ficha without a place will
     * not list any services, so the empty cells are the ones to fix.
     *
     * @param array<string,string> $columns Existing columns.
     * @return array<string,string>
     */
    public static function admin_columns($columns) {
        $columns['tap_spot_location'] = __('Ubicación', 'travel-agency-platform');
        return $columns;
    }

    public static function admin_column($column, $post_id) {
        if ('tap_spot_location' !== $column) {
            return;
        }
        $term = self::location_term($post_id);
        if (! $term) {
            echo '<span style="color:#b45309">' . esc_html__('Sin ubicación', 'travel-agency-platform') . '</span>';
            return;
        }
        $url = get_edit_term_link($term->term_id, 'tap_location');
        if ($url) {
            echo '<a href="' . esc_url($url) . '">' . esc_html($term->name) . '</a>';
            return;
        }
        echo esc_html($term->name);
    }

    private static function register_cpt() {
        $labels = [
            'name'               => __('Destinos educativos', 'travel-agency-platform'),
            'singular_name'      => __('Destino educativo', 'travel-agency-platform'),
            'add_new'            => __('Añadir destino', 'travel-agency-platform'),
            'add_new_item'       => __('Añadir nuevo destino', 'travel-agency-platform'),
            'edit_item'          => __('Editar destino', 'travel-agency-platform'),
            'view_item'          => __('Ver destino', 'travel-agency-platform'),
            'search_items'       => __('Buscar destinos', 'travel-agency-platform'),
            'not_found'          => __('No se encontraron destinos', 'travel-agency-platform'),
            'all_items'          => __('Todos los destinos', 'travel-agency-platform'),
            'menu_name'          => __('Destinos', 'travel-agency-platform'),
        ];

        register_post_type(self::CPT, [
            'labels'        => $labels,
            'public'        => true,
            'has_archive'   => false,
            'show_in_menu'  => true,
            'menu_icon'     => 'dashicons-location-alt',
            'menu_position' => 21,
            'supports'      => ['title', 'editor', 'thumbnail', 'excerpt', 'custom-fields'],
            'rewrite'       => ['slug' => 'destino'],
            'show_in_rest'  => true,
        ]);
    }

    private static function register_taxonomy() {
        $labels = [
            'name'          => __('Tipos de destino', 'travel-agency-platform'),
            'singular_name' => __('Tipo de destino', 'travel-agency-platform'),
            'search_items'  => __('Buscar tipos', 'travel-agency-platform'),
            'all_items'     => __('Todos los tipos', 'travel-agency-platform'),
            'edit_item'     => __('Editar tipo', 'travel-agency-platform'),
            'update_item'   => __('Actualizar tipo', 'travel-agency-platform'),
            'add_new_item'  => __('Añadir tipo', 'travel-agency-platform'),
            'new_item_name' => __('Nombre del tipo', 'travel-agency-platform'),
            'menu_name'     => __('Tipos de destino', 'travel-agency-platform'),
        ];

        register_taxonomy(self::TAX, [self::CPT], [
            'labels'            => $labels,
            'public'            => true,
            'hierarchical'      => true,
            'rewrite'           => ['slug' => 'tipo-destino'],
            'show_in_rest'      => true,
            'show_admin_column' => true,
        ]);
    }

    /** Create the default type terms if they do not exist yet (idempotent). */
    /**
     * Seed the default spot categories.
     *
     * Runs on `init` for every request, so it must not query the database when
     * nothing changed. The signature of the default set is stored in an
     * autoloaded option: once the terms exist, the check costs zero queries.
     * Bumping the list (or a first install) re-runs the seed.
     */
    public static function seed_types() {
        if (!taxonomy_exists(self::TAX)) {
            return;
        }

        $types = self::default_types();
        $signature = md5(implode('|', array_keys($types)) . '|' . self::ENRICH_VERSION);
        if (get_option(self::TYPES_SIGNATURE_OPTION) === $signature) {
            return;
        }

        foreach ($types as $slug => $name) {
            if (!term_exists($slug, self::TAX)) {
                wp_insert_term($name, self::TAX, ['slug' => $slug]);
            }
        }

        update_option(self::TYPES_SIGNATURE_OPTION, $signature);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Spots with valid coordinates for the map, newest first.
     *
     * @param array $args Optional overrides (type slug, posts_per_page).
     * @return array<int,array<string,mixed>>
     */
    public static function map_data(array $args = []) {
        $args = array_merge([
            'post_type'      => self::CPT,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
        ], $args);
        if (empty($args['posts_per_page']) || (int) $args['posts_per_page'] <= 0) {
            $args['posts_per_page'] = max(1, (int) apply_filters('tap_map_max_spots', 1000));
        }

        // Cache the full result set (no args = all spots) for 5 minutes.
        $ver = (int) get_option('tap_map_cache_version', 1);
        $cache_key = 'tap_map_data_v5_' . $ver . '_' . md5(wp_json_encode($args));
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        if (!empty($args['type'])) {
            $args['tax_query'] = [[
                'taxonomy' => self::TAX,
                'field'    => 'slug',
                'terms'    => $args['type'],
            ],];
            unset($args['type']);
        }

        $data = [];
        // Index location terms once: spots without an explicit link can still
        // point to their destination from the map (title/name match).
        $location_index = [];
        $all_locations = get_terms([
            'taxonomy'   => 'tap_location',
            'hide_empty' => false,
            'fields'     => 'all',
        ]);
        if (is_array($all_locations)) {
            foreach ($all_locations as $loc) {
                if (is_wp_error($loc)) continue;
                $location_index[mb_strtolower($loc->name)] = $loc;
                $location_index[$loc->slug] = $loc;
            }
            uksort($location_index, function ($a, $b) {
                return mb_strlen($b) <=> mb_strlen($a);
            });
        }
        foreach (get_posts($args) as $post) {
            $lat = self::coord($post->ID, '_tap_spot_lat');
            $lng = self::coord($post->ID, '_tap_spot_lng');
            if ($lat === null || $lng === null) {
                continue; // no map point without coordinates
            }

            $types     = self::types_of($post->ID);
            $type_slug = $types ? $types[0]->slug : '';
            $type_name = $types ? $types[0]->name : '';
            $dest_term = self::location_term($post->ID);
            $province = (string) get_post_meta($post->ID, '_tap_spot_province', true);
            $region   = (string) get_post_meta($post->ID, '_tap_spot_region', true);
            if (!$dest_term && $location_index) {
                $haystacks = [
                    mb_strtolower(get_the_title($post)),
                    mb_strtolower(trim($region . ' ' . $province)),
                ];
                foreach ($haystacks as $haystack) {
                    foreach ($location_index as $key => $loc) {
                        if (mb_strlen($key) > 4 && mb_strpos($haystack, $key) !== false) {
                            $dest_term = $loc;
                            break 2;
                        }
                    }
                }
            }

            $dest_url  = $dest_term ? get_term_link($dest_term) : '';
            if (is_wp_error($dest_url)) {
                $dest_url = '';
            }

            $data[] = [
                'id'       => (int) $post->ID,
                'title'    => get_the_title($post),
                'url'      => get_permalink($post),
                'destinationSlug' => $dest_term ? $dest_term->slug : '',
                'destinationUrl'  => $dest_url,
                'lat'      => $lat,
                'lng'      => $lng,
                'type'     => $type_slug,
                'typeName' => $type_name,
                'img'      => (string) get_the_post_thumbnail_url($post, 'medium_large'),
                'thumb'    => (string) get_the_post_thumbnail_url($post, 'thumbnail'),
                'excerpt'  => wp_strip_all_tags(get_the_excerpt($post)),
                'province' => $province,
                'region'   => $region,
                'ecosystem' => (string) get_post_meta($post->ID, '_tap_spot_ecosystem', true),
                'altitude' => (string) get_post_meta($post->ID, '_tap_spot_altitude', true),
                'bestSeason' => (string) get_post_meta($post->ID, '_tap_spot_best_season', true),
                'interest' => self::list_value($post->ID, '_tap_spot_interest'),
                'biodiversity' => self::list_value($post->ID, '_tap_spot_biodiversity'),
                'activities' => self::list_value($post->ID, '_tap_spot_activities'),
                'tips'     => self::list_value($post->ID, '_tap_spot_tips'),
                'conservation' => (string) get_post_meta($post->ID, '_tap_spot_conservation', true),
                'schedule' => (string) get_post_meta($post->ID, '_tap_spot_schedule', true),
                'fee'      => (string) get_post_meta($post->ID, '_tap_spot_fee', true),
                'area'     => (string) get_post_meta($post->ID, '_tap_spot_area', true),
                'created'  => (string) get_post_meta($post->ID, '_tap_spot_created', true),
                'accessibility' => (string) get_post_meta($post->ID, '_tap_spot_accessibility', true),
                'website'  => (string) get_post_meta($post->ID, '_tap_spot_website', true),
                'officialUrl' => (string) get_post_meta($post->ID, '_tap_spot_official_url', true),
                'photoCredit' => wp_kses_post((string) get_post_meta($post->ID, '_tap_spot_photo_credit', true)),
                'photoCaption' => (string) get_post_meta($post->ID, '_tap_spot_photo_caption', true),
            ];
        }
        set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);
        return $data;
    }

    /**
     * Bounding box used to tell a real Costa Rican position from a corrupt or
     * placeholder coordinate (test fixtures often carry foreign values).
     *
     * @return array{lat:array{0:float,1:float},lng:array{0:float,1:float}}
     */
    public static function cr_bounds() {
        return [
            'lat' => [7.0, 12.0],
            'lng' => [-86.0, -82.0],
        ];
    }

    /**
     * Whether a lat/lng pair is a plausible position inside Costa Rica.
     *
     * @param float|null $lat Latitude.
     * @param float|null $lng Longitude.
     * @return bool
     */
    public static function valid_coord($lat, $lng) {
        if (null === $lat || null === $lng) {
            return false;
        }
        $b = self::cr_bounds();
        return $lat >= $b['lat'][0] && $lat <= $b['lat'][1]
            && $lng >= $b['lng'][0] && $lng <= $b['lng'][1];
    }

    /**
     * Published services (accommodations, tours, packages…) placed on the map.
     *
     * A service keeps its own position when that position is plausible for
     * Costa Rica. Otherwise it is placed on the centroid of its destination
     * term (computed from the services that do carry coordinates, or taken
     * from the curated map) and flagged `approx`, so it never silently
     * disappears from the map.
     *
     * @param array $args Optional ['types' => string[], 'limit' => int].
     * @return array<int,array<string,mixed>>
     */
    public static function services_map_data(array $args = []) {
        $types = !empty($args['types']) ? (array) $args['types'] : ['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'];
        $types = array_values(array_filter($types, 'post_type_exists'));
        if (!$types) {
            return [];
        }

        $ver = (int) get_option('tap_map_cache_version', 1);
        $cache_key = 'tap_services_map_data_v5_' . $ver . '_' . md5(wp_json_encode($args));
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $excluded = class_exists('TAP_Approval') ? TAP_Approval::excluded_listing_ids() : [];
        $max_services = max(1, (int) apply_filters('tap_services_map_max', 2000));
        $limit = isset($args['limit']) && (int) $args['limit'] > 0
            ? min($max_services, (int) $args['limit'])
            : $max_services;

        $common = [
            'post_type'      => $types,
            'post_status'    => 'publish',
            'fields'         => 'ids',
            'posts_per_page' => $limit,
            'no_found_rows'  => true,
            'suppress_filters' => false,
            'tap_exclude_test_listings' => 1,
        ];
        if ($excluded) {
            $common['post__not_in'] = array_map('intval', $excluded);
        }

        // A service is positionable when it has coordinates or a location
        // term. Select by that FIRST instead of "the newest N": with lots of
        // unpositioned listings the newest window used to hide every real
        // service (the map showed a single marker).
        $coordinate_keys = [];
        foreach ($types as $ptype) {
            $prefix = TAP_Post_Types::meta_prefix($ptype);
            if ($prefix) {
                $coordinate_keys[] = '_tap_' . $prefix . '_lat';
            }
        }

        $with_term = $common;
        $with_term['tax_query'] = [['taxonomy' => 'tap_location', 'operator' => 'EXISTS']];
        $positionable = get_posts($with_term);

        if ($coordinate_keys) {
            // Indexed lookup on meta_key: a meta_query with one EXISTS join
            // per type was a self-join explosion that could stall the site.
            global $wpdb;
            $key_ph = implode(',', array_fill(0, count($coordinate_keys), '%s'));
            $coordinate_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($key_ph) LIMIT %d",
                array_merge($coordinate_keys, [$limit])
            ));
            $positionable = array_merge($positionable, array_map('intval', (array) $coordinate_ids));
        }

        $positionable = array_slice(array_values(array_unique(array_map('intval', $positionable))), 0, $limit);
        $query = [
            'post_type'      => $types,
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'post__in'       => $positionable ?: [0],
            'orderby'        => 'date',
            'order'          => 'DESC',
            'no_found_rows'  => true,
            'suppress_filters' => false,
            'tap_exclude_test_listings' => 1,
        ];
        if ($excluded) {
            $query['post__not_in'] = array_map('intval', $excluded);
        }

        $labels = TAP_Post_Types::get_service_types();

        // First pass: collect the services and their own positions so the
        // destination centroids can be derived from real data.
        $candidates = [];
        foreach (get_posts($query) as $post) {
            $type   = $post->post_type;
            $prefix = TAP_Post_Types::meta_prefix($type);
            if (!$prefix) {
                continue;
            }
            $lat = self::coord($post->ID, '_tap_' . $prefix . '_lat');
            $lng = self::coord($post->ID, '_tap_' . $prefix . '_lng');
            $own  = self::valid_coord($lat, $lng);

            $candidates[] = [
                'post'    => $post,
                'type'    => $type,
                'lat'     => $own ? (float) $lat : null,
                'lng'     => $own ? (float) $lng : null,
                'terms'   => self::location_terms($post->ID),
                'centroid' => null,
            ];
        }

        // Prefer candidates that can be positioned (own coords or have location terms).
        usort($candidates, function ($a, $b) {
            $a_ok = (null !== $a['lat'] && null !== $a['lng']) || !empty($a['terms']);
            $b_ok = (null !== $b['lat'] && null !== $b['lng']) || !empty($b['terms']);
            if ($a_ok === $b_ok) {
                return 0;
            }
            return $a_ok ? -1 : 1;
        });

        $centroids = self::computed_centroids($candidates);

        // Prime ratings once for all candidates (one grouped query instead of
        // 2 SQL per service inside the render pass).
        if (class_exists('TAP_API')) {
            $rating_pairs = [];
            foreach ($candidates as $candidate) {
                $rating_pairs[] = [$candidate['type'], (int) $candidate['post']->ID];
            }
            if ($rating_pairs) {
                TAP_API::prime_rating_stats($rating_pairs);
            }
        }

        // Second pass: resolve the position of every service.
        $data = [];
        foreach ($candidates as $candidate) {
            $post    = $candidate['post'];
            $type    = $candidate['type'];
            $lat     = $candidate['lat'];
            $lng     = $candidate['lng'];
            $approx  = false;

            if (null === $lat || null === $lng) {
                $resolved = self::resolve_position($candidate['terms'], $centroids);
                if (null === $resolved) {
                    continue; // no position at all: nothing to show on the map
                }
                [$lat, $lng] = $resolved;
                $approx = true;
            }

            $price_key = class_exists('TAP_API') ? TAP_API::get_price_key($type) : null;
            $price     = $price_key ? (float) get_post_meta($post->ID, $price_key, true) : 0.0;
            $rating    = class_exists('TAP_API') ? TAP_API::get_rating_stats($type, $post->ID) : ['avg' => 0, 'count' => 0];
            $dest_term = !empty($candidate['terms']) ? $candidate['terms'][0] : null;

            $data[] = [
                'id'        => (int) $post->ID,
                'title'     => get_the_title($post),
                'url'       => get_permalink($post),
                'destinationSlug' => $dest_term ? $dest_term->slug : '',
                'lat'       => (float) $lat,
                'lng'       => (float) $lng,
                'approx'    => $approx,
                'type'      => $type,
                'typeName'  => $labels[$type] ?? $type,
                'city'      => self::service_city($post->ID, $type),
                'img'       => (string) get_the_post_thumbnail_url($post, 'medium'),
                'thumb'     => (string) get_the_post_thumbnail_url($post, 'thumbnail'),
                'price'     => $price > 0 ? self::format_price($price) : '',
                'ratingAvg' => round((float) $rating['avg'], 1),
                'ratingCount' => (int) $rating['count'],
            ];
        }
        set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);
        return $data;
    }

    /** A price formatted for a JSON payload (plain symbol, never an entity). */
    private static function format_price($amount) {
        if (!class_exists('TAP_Currency')) {
            return number_format((float) $amount, 2);
        }
        $symbol = TAP_Currency::plain_symbol();
        return trim($symbol . ' ' . number_format((float) $amount, TAP_Currency::decimals()));
    }

    /**
     * The location terms of a service, most specific first.
     *
     * @param int $post_id Service post id.
     * @return array<int,WP_Term>
     */
    private static function location_terms($post_id) {
        $terms = get_the_terms($post_id, 'tap_location');
        if (!is_array($terms) || !$terms) {
            return [];
        }
        usort($terms, function ($a, $b) {
            return $b->parent <=> $a->parent;
        });
        return $terms;
    }

    /**
     * Centroid per destination term, computed from the services that carry
     * their own valid coordinates.
     *
     * @param array $candidates Candidate services.
     * @return array<string,array{0:float,1:float}>
     */
    private static function computed_centroids(array $candidates) {
        $sums = [];
        foreach ($candidates as $candidate) {
            if (null === $candidate['lat'] || null === $candidate['lng']) {
                continue;
            }
            foreach ($candidate['terms'] as $term) {
                if (!isset($sums[$term->slug])) {
                    $sums[$term->slug] = ['lat' => 0.0, 'lng' => 0.0, 'n' => 0];
                }
                $sums[$term->slug]['lat'] += (float) $candidate['lat'];
                $sums[$term->slug]['lng'] += (float) $candidate['lng'];
                ++$sums[$term->slug]['n'];
            }
        }

        $centroids = [];
        foreach ($sums as $slug => $sum) {
            if ($sum['n'] < 1) {
                continue;
            }
            $centroids[$slug] = [$sum['lat'] / $sum['n'], $sum['lng'] / $sum['n']];
        }
        return $centroids;
    }

    /**
     * Resolve a position from a service's location terms.
     *
     * Tries the term itself, then its ancestors, using first the centroids
     * computed from real data and finally the curated map.
     *
     * @param array $terms      Location terms, most specific first.
     * @param array $centroids  Computed centroids keyed by term slug.
     * @return array{0:float,1:float}|null
     */
    private static function resolve_position(array $terms, array $centroids) {
        foreach ($terms as $term) {
            $slug     = $term->slug;
            $parent   = $term->parent ? get_term($term->parent, 'tap_location') : null;
            $fallback = $parent instanceof WP_Term ? $parent->slug : '';

            if (isset($centroids[$slug])) {
                return $centroids[$slug];
            }
            $curated = self::term_points();
            if (isset($curated[$slug])) {
                return $curated[$slug];
            }
            if ($fallback !== '' && isset($centroids[$fallback])) {
                return $centroids[$fallback];
            }
            if ($fallback !== '' && isset($curated[$fallback])) {
                return $curated[$fallback];
            }
        }
        return null;
    }

    /** A human location label for a service (destination term, then city meta). */
    private static function service_city($post_id, $type) {
        $terms = get_the_terms($post_id, 'tap_location');
        if (is_array($terms) && $terms) {
            usort($terms, function ($a, $b) {
                return $b->parent <=> $a->parent;
            });
            return $terms[0]->name;
        }
        $prefix = TAP_Post_Types::meta_prefix($type);
        foreach (['_tap_' . $prefix . '_city', '_tap_' . $prefix . '_location'] as $key) {
            $val = (string) get_post_meta($post_id, $key, true);
            if ($val !== '') {
                return $val;
            }
        }
        return '';
    }

    /**
     * Curated centroids for the location taxonomy, keyed by term slug.
     *
     * Used as the last resort when no service of a destination carries its
     * own coordinates, so every listing with a location still shows up.
     *
     * @return array<string,array{0:float,1:float}>
     */
    public static function term_points() {
        return [
            'costa-rica' => [9.7489, -83.7534],
            'guanacaste' => [10.5000, -85.3000],
            'alajuela' => [10.0163, -84.2116],
            'san-jose' => [9.9281, -84.0907],
            'cartago' => [9.8644, -83.9194],
            'heredia' => [10.0024, -84.1165],
            'limon' => [9.9910, -83.0359],
            'puntarenas' => [9.9763, -84.8387],
            'liberia' => [10.6346, -85.4407],
            'sarapiqui' => [10.4574, -84.0279],
            'turrialba' => [9.9047, -83.6813],
            'tilaran' => [10.4569, -85.4597],
            'guatuso' => [10.6667, -84.7833],
            'san-carlos' => [10.4617, -84.8433],
            'la-fortuna' => [10.4678, -84.6428],
            'nuevo-arenal' => [10.2622, -84.5833],
            'lago-arenal' => [10.5833, -84.8333],
            'rio-celeste' => [10.5708, -84.9547],
            'monteverde' => [10.3009, -84.8245],
            'monteverde-cloud-forest' => [10.3009, -84.8245],
            'la-cruz' => [10.0672, -84.6333],
            'tortuguero' => [10.5406, -83.5026],
            'samara' => [9.8819, -85.5286],
            'nosara' => [9.9763, -85.6530],
            'playa-del-coco' => [10.3347, -85.4466],
            'playa-hermosa' => [10.6081, -85.6558],
            'herradura' => [9.6425, -84.1683],
            'tamarindo' => [10.2993, -85.8371],
            'cabo-papagayo' => [10.5372, -85.7536],
            'nicoya' => [9.9763, -85.6530],
            'santa-cruz' => [9.6333, -85.1167],
            'cambalache' => [10.0833, -85.0833],
            'jaco' => [9.6141, -84.6306],
            'manuel-antonio' => [9.3917, -84.1375],
            'quepos' => [9.4321, -84.1619],
            'parrita' => [9.6333, -84.0833],
            'nacipes' => [9.3833, -84.1667],
            'dominical' => [9.3389, -83.9250],
            'uvita' => [9.1614, -83.7352],
            'golfito' => [8.6383, -83.1167],
            'osa' => [8.5390, -83.3070],
            'puerto-jimenez' => [8.5390, -83.3070],
            'drake-bay' => [8.6915, -83.6700],
            'boruca' => [8.8833, -83.1167],
            'puerto-viejo' => [9.6594, -82.7536],
            'cahuita' => [9.7382, -82.8343],
            'bribri' => [9.9667, -83.0333],
            'puerto-yaquin' => [9.6000, -82.9000],
            'talamanca' => [9.3167, -83.2833],
            'montezuma' => [9.6500, -85.0667],
            'santa-ana' => [9.9833, -85.7000],
            'cabo-blanco' => [9.5333, -85.1167],
            'paquera' => [9.5167, -84.1167],
            'isla-del-coco' => [5.5271, -87.0580],
            'turrialba-turrialba' => [9.9047, -83.6813],
            'pococi' => [10.1500, -83.7500],
            'guacimo' => [10.2167, -83.5833],
            'siquirres' => [10.0833, -83.5167],
            'matina' => [10.0833, -83.3000],
            'tibas' => [10.2500, -83.4000],
            'carrillo' => [10.0667, -84.8333],
            'sarchi' => [10.1500, -84.8500],
            'san-ramon' => [10.0333, -84.6333],
            'greecia' => [10.0167, -84.3167],
            'atenas' => [10.0167, -84.0833],
            'puriscal' => [9.7667, -84.0167],
            'san-isidro' => [9.3667, -83.7000],
            'tarrazu' => [9.6667, -83.9000],
            'dota' => [9.3333, -84.1167],
            'san-mateo' => [9.5167, -84.0167],
            'goicoechea' => [9.9833, -84.0833],
            'vazquez-de-coronado' => [9.8333, -84.1167],
            'escazu' => [9.9333, -84.1500],
            'santa-ana-escazu' => [9.9833, -84.1833],
            'desamparados' => [9.9167, -84.0167],
            'curridabat' => [9.9333, -84.0333],
            'moravia' => [9.9667, -84.0500],
            'santa-cruz-goicoechea' => [9.9667, -84.0833],
            'san-rafael' => [9.9000, -84.0667],
            'la-union' => [9.9667, -84.0000],
            'mora' => [9.8833, -83.9333],
            'goicoechea-alajuelita' => [9.9500, -84.0667],
            'alajuelita' => [9.9500, -84.0500],
            'belen' => [9.9500, -84.1000],
            'flores' => [9.9667, -84.1167],
            'barva' => [10.0167, -84.1000],
            'heredia-barva' => [10.0167, -84.1000],
            'santo-domingo' => [9.9000, -83.8500],
            'san-vicente' => [9.9667, -83.7500],
            'tibas-tibas' => [10.2500, -83.4000],
            'puntarenas-puntarenas' => [9.9763, -84.8387],
            'esparza' => [9.9833, -84.6500],
            'montezuma-montezuma' => [9.6500, -85.0667],
            'santa-rosa' => [10.8333, -85.7500],
            'lagunas' => [10.6667, -85.6667],
            'nicoya-santa-cruz' => [9.6333, -85.1167],
            'carrillo-buenas-aires' => [10.0000, -84.8000],
            'upala' => [10.9500, -85.3500],
            'los-chiles' => [11.0333, -84.7167],
            'grecia-sarapiqui' => [10.4333, -84.0000],
            'la-union-la-union' => [10.6333, -84.9667],
            'guayabo' => [9.9717, -83.6897],
            'aserrí' => [9.4667, -83.6833],
            'monotes-de-oca' => [9.7833, -83.9333],
            'tarrazu-tarrazu' => [9.6667, -83.9000],
            'dota-dota' => [9.3333, -84.1167],
            'parrita-parrita' => [9.6333, -84.0833],
            'poas-poas' => [10.1977, -84.2312],
            'rincon-de-la-vieja' => [10.8278, -85.3232],
            'pluma-ponderosa' => [10.4333, -84.9833],
        ];
    }
    /** All assigned spot types (term objects) — the first one is the primary. */
    public static function types_of($post_id) {
        $terms = get_the_terms($post_id, self::TAX);
        return (is_array($terms) && $terms) ? $terms : [];
    }

    /**
     * Types present among published spots, each with a live count, ordered for
     * the filter bar. Empty types are kept out so the filter never yields zero.
     *
     * @return array<int,array{slug:string,name:string,count:int}>
     */
    public static function used_types() {
        // Same versioned transient as the map payloads: bumped by the
        // save/delete hooks via clear_map_cache(), so no separate TTL logic.
        $ver = (int) get_option('tap_map_cache_version', 1);
        $cache_key = 'tap_map_types_v1_' . $ver;
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }
        $terms = get_terms([
            'taxonomy'   => self::TAX,
            'hide_empty' => true,
        ]);
        if (is_wp_error($terms) || empty($terms)) {
            return [];
        }
        $out = [];
        foreach ($terms as $term) {
            $out[] = [
                'slug'  => $term->slug,
                'name'  => $term->name,
                'count' => (int) $term->count,
            ];
        }
        usort($out, function ($a, $b) {
            return strnatcasecmp($a['name'], $b['name']);
        });
        set_transient($cache_key, $out, 5 * MINUTE_IN_SECONDS);
        return $out;
    }

    /** Coordinate value as float, or null when absent/invalid. */
    public static function coord($post_id, $key) {
        $raw = get_post_meta($post_id, $key, true);
        if ($raw === '' || $raw === null) {
            return null;
        }
        $val = (float) $raw;
        if ($val === 0.0 && (string) $raw !== '0' && (string) $raw !== '0.0') {
            return null;
        }
        return $val;
    }

    /** A one-per-line meta value split into trimmed, non-empty entries. */
    public static function list_value($post_id, $key) {
        $raw   = (string) get_post_meta($post_id, $key, true);
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        return array_values(array_filter(array_map('trim', $lines), function ($l) {
            return $l !== '';
        }));
    }

    /** "Datos de interés" textarea split into trimmed, non-empty lines. */
    public static function interest_list($post_id) {
        return self::list_value($post_id, '_tap_spot_interest');
    }

    // ---------------------------------------------------------------------
    // Unified destination: ficha ↔ location term
    // ---------------------------------------------------------------------
    //
    // A destination is ONE concept shown on ONE canonical page: the ficha
    // (tap_spot). Listings keep tagging their location with the `tap_location`
    // taxonomy so every existing search/archive keeps working; the ficha is
    // linked 1:1 to the term that represents its place and uses it to pull the
    // services published there.
    //
    // The link is stored twice (post meta + term meta) so a lookup is cheap in
    // both directions: the ficha needs its term, and a term page needs to know
    // it must hand over to the ficha.

    const LOCATION_META      = '_tap_spot_location';
    const LOCATION_TERM_META = 'tap_spot_id';
    const LINK_OPTION        = 'tap_spot_link_version';
    const LINK_VERSION       = 1;

    /**
     * Spot-for-term cache (term_id => spot_id).
     *
     * @var array<int,int>
     */
    private static $spot_for_term_cache = [];

    /** Linked `tap_location` term id, or 0. Validated on read. */
    public static function location_term_id($spot_id) {
        $term_id = (int) get_post_meta((int) $spot_id, self::LOCATION_META, true);
        if ($term_id <= 0) {
            return 0;
        }
        if (! term_exists($term_id, 'tap_location')) {
            return 0;
        }
        return $term_id;
    }

    /** Linked `tap_location` term, or null. */
    public static function location_term($spot_id) {
        $term_id = self::location_term_id($spot_id);
        if (! $term_id) {
            return null;
        }
        $term = get_term($term_id, 'tap_location');
        return ($term instanceof WP_Term) ? $term : null;
    }

    /**
     * The ficha linked to a location term (one ficha per place), or 0.
     *
     * Memoized per request: a destination archive can ask for the same term
     * several times while rendering breadcrumbs and cards.
     */
    public static function spot_for_term($term_id) {
        $term_id = (int) $term_id;
        if (isset(self::$spot_for_term_cache[$term_id])) {
            return self::$spot_for_term_cache[$term_id];
        }
        if (! $term_id) {
            self::$spot_for_term_cache[$term_id] = 0;
            return 0;
        }
        $ids = get_posts([
            'post_type'      => self::CPT,
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => self::LOCATION_META,
            'meta_value'     => $term_id,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);
        self::$spot_for_term_cache[$term_id] = $ids ? (int) $ids[0] : 0;
        return self::$spot_for_term_cache[$term_id];
    }

    /**
     * Link a ficha to a location term (0 unlinks it).
     *
     * Both sides are kept in sync: a term never points at a ficha that no
     * longer claims it, and the previous term of a re-linked ficha is cleared.
     * Unlinking stores `0` instead of deleting the meta so the automatic
     * same-slug sync leaves the admin's decision alone.
     */
    public static function set_location_term($spot_id, $term_id) {
        $spot_id = (int) $spot_id;
        $term_id = (int) $term_id;
        if (! $spot_id || self::CPT !== get_post_type($spot_id)) {
            return;
        }
        if ($term_id && ! term_exists($term_id, 'tap_location')) {
            $term_id = 0;
        }

        $previous = (int) get_post_meta($spot_id, self::LOCATION_META, true);

        // Invalidate spot_for_term() cache for affected terms.
        unset(self::$spot_for_term_cache[$term_id], self::$spot_for_term_cache[$previous]);

        update_post_meta($spot_id, self::LOCATION_META, $term_id);
        if ($term_id) {
            update_term_meta($term_id, self::LOCATION_TERM_META, $spot_id);
        }
        if ($previous && $previous !== $term_id) {
            // Only clear the old term when it still points at this ficha.
            if ((int) get_term_meta($previous, self::LOCATION_TERM_META, true) === $spot_id) {
                delete_term_meta($previous, self::LOCATION_TERM_META);
            }
        }
    }

    /**
     * One-off: link fichas to the same-slug location term.
     *
     * 13 of the 31 seeded fichas share a slug with a term (la-fortuna, samara,
     * manuel-antonio…). Linking them automatically is safe and reversible;
     * everything else stays unlinked until an editor picks a place in the
     * "Ubicación" box, because a fuzzy name match would attach, say, "Parque
     * Nacional Braulio Carrillo" to the canton of "Carrillo".
     *
     * Runs once and then short-circuits on a stored flag, so a front-end
     * request costs a single autoloaded option read and zero queries. When a
     * release adds new seeded destinations, bump LINK_VERSION to run it again;
     * explicit links (including "unlinked") are always respected.
     */
    public static function link_locations() {
        if ((int) get_option(self::LINK_OPTION) >= self::LINK_VERSION) {
            return;
        }
        if (! post_type_exists(self::CPT) || ! taxonomy_exists('tap_location')) {
            return;
        }

        $spots = get_posts([
            'post_type'      => self::CPT,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ]);

        foreach ($spots as $spot_id) {
            // An explicit choice (including "Sin ubicación" = 0) is respected.
            if (metadata_exists('post', $spot_id, self::LOCATION_META)) {
                continue;
            }
            $slug = get_post_field('post_name', $spot_id);
            $term = $slug ? get_term_by('slug', $slug, 'tap_location') : null;
            if ($term instanceof WP_Term) {
                self::set_location_term($spot_id, (int) $term->term_id);
            }
        }

        update_option(self::LINK_OPTION, self::LINK_VERSION, true);
    }

    /**
     * Published services placed in the destination of a ficha.
     *
     * Returns the linked term, one group per service type (label, total and a
     * preview of the newest `$per_type`) and the overall total. Two queries:
     * one for the ids (grouping + counts) and one for the cards, so a
     * destination with 200 services still renders in constant time.
     *
     * @param int $spot_id  Ficha id.
     * @param int $per_type Cards shown per service type.
     * @return array{term:WP_Term|null,groups:array<string,array{label:string,total:int,posts:array<int,WP_Post>}>,total:int}
     */
    public static function services_for_spot($spot_id, $per_type = 4) {
        $term = self::location_term($spot_id);
        if (! $term) {
            return ['term' => null, 'groups' => [], 'total' => 0];
        }

        $labels = TAP_Post_Types::get_service_types();
        $types  = array_values(array_diff(array_keys($labels), ['tap_room']));
        $per_type = max(1, (int) $per_type);
        $excluded = class_exists('TAP_Approval') ? TAP_Approval::excluded_listing_ids() : [];
        $groups = [];
        $total = 0;

        // One bounded query per service type: each returns only the preview
        // posts plus the exact found_posts count for the group.
        foreach ($types as $type) {
            $args = [
                'post_type'      => $type,
                'post_status'    => 'publish',
                'posts_per_page' => $per_type,
                'no_found_rows'  => false,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'tax_query'      => [[
                    'taxonomy'         => 'tap_location',
                    'field'            => 'term_id',
                    'terms'            => (int) $term->term_id,
                    'include_children' => true,
                ],],
            ];
            if ($excluded) {
                $args['post__not_in'] = array_map('intval', $excluded);
            }
            $query = new WP_Query($args);
            if (! $query->found_posts) {
                continue;
            }
            $groups[$type] = [
                'label' => $labels[$type] ?? $type,
                'total' => (int) $query->found_posts,
                'posts' => $query->posts,
            ];
            $total += (int) $query->found_posts;
        }

        wp_reset_postdata();
        return ['term' => $term, 'groups' => $groups, 'total' => $total];
    }

    /**
     * Child places of a destination that are worth showing in the ficha.
     *
     * Prefers places that have a ficha or published services, so the block
     * never fills with empty administrative cantons.
     *
     * @param int $term_id Location term.
     * @param int $limit   Maximum entries.
     * @return array<int,array{term:WP_Term,url:string,spot_id:int,count:int}>
     */
    public static function nearby_places($term_id, $limit = 6) {
        if (! $term_id || ! class_exists('TAP_Destinations')) {
            return [];
        }
        $children = TAP_Destinations::children($term_id);
        if (is_wp_error($children) || ! $children) {
            return [];
        }

        $out = [];
        foreach ($children as $child) {
            $spot_id = self::spot_for_term($child->term_id);
            $count   = (int) $child->count;
            if (! $spot_id && ! $count) {
                continue;
            }
            $out[] = [
                'term'    => $child,
                'spot_id' => $spot_id,
                'count'   => $count,
                'url'     => $spot_id ? get_permalink($spot_id) : get_term_link($child),
            ];
            if (count($out) >= (int) $limit) {
                break;
            }
        }
        return $out;
    }

    /**
     * Term ids that already have a ficha (their URL 301s to the ficha).
     *
     * Used by the sitemap so it does not advertise redirecting URLs.
     *
     * @return int[]
     */
    public static function linked_term_ids() {
        global $wpdb;
        // Only the distinct meta values matter to the sitemap: avoid loading
        // every linked post object just to read its location term id.
        $values = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT pm.meta_value
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = %s
               AND pm.meta_value <> '0'
               AND pm.meta_value <> ''
               AND p.post_type = %s
               AND p.post_status = 'publish'",
            self::LOCATION_META,
            self::CPT
        ));
        $terms = [];
        foreach ((array) $values as $value) {
            $term_id = (int) $value;
            if ($term_id > 0) {
                $terms[$term_id] = $term_id;
            }
        }
        return array_values($terms);
    }

    /**
     * Send a location term page to its ficha when one is linked.
     *
     * A destination has ONE canonical URL: the ficha. Terms that have a ficha
     * are consolidated with a 301 so links, bookmarks and search engines land
     * on the page that carries both the educational profile and the services.
     * Terms without a ficha keep serving their archive untouched.
     */
    public static function redirect_linked_terms() {
        if (is_admin() || ! is_tax('tap_location')) {
            return;
        }
        $term = get_queried_object();
        if (! $term instanceof WP_Term) {
            return;
        }
        $spot_id = self::spot_for_term($term->term_id);
        if (! $spot_id) {
            return;
        }
        $url = get_permalink($spot_id);
        if ($url) {
            wp_safe_redirect($url, 301);
            exit;
        }
    }

    // ---------------------------------------------------------------------
    // Seeding
    // ---------------------------------------------------------------------

    /**
     * Create the `/destinos/` page once and link it in the primary menu.
     *
     * Idempotent and non-destructive: if a page already exists at the slug it is
     * adopted (never overwritten), and the menu item is only added when missing.
     * The page body is a normal editable post holding `[tap_destinations_map]`,
     * so an admin can change the intro copy right from the editor.
     */
    public static function ensure_page() {
        if (!post_type_exists('page') || !taxonomy_exists('nav_menu')) {
            return;
        }

        $page_id = (int) get_option(self::PAGE_OPTION);

        // The option is autoloaded (zero extra queries when valid). Only
        // re-validate with a post read on admin requests, where healing a
        // stale link is acceptable to defer; front-end requests trust the
        // option and spend no query here.
        if ($page_id && !is_admin()) {
            return;
        }

        // Re-validate with a single post read: a stale option (page deleted,
        // trashed or replaced) must fall through and heal. get_post() is
        // primed in the object cache, so this stays at one query per request
        // instead of the four the previous status/post pair issued.
        if ($page_id) {
            $page = get_post($page_id);
            if (!$page || 'page' !== $page->post_type || 'trash' === $page->post_status) {
                $page_id = 0;
            }
        }

        // Only touch the menu when the page had to be resolved or created;
        // linking on every request would re-read the whole menu for nothing.
        $needs_link = ($page_id === 0);

        if (!$page_id) {
            $existing = get_page_by_path('destinos', OBJECT, 'page');
            if ($existing) {
                $page_id = (int) $existing->ID;
            } else {
                $created = wp_insert_post([
                    'post_type'    => 'page',
                    'post_status'  => 'publish',
                    'post_title'   => __('Destinos', 'travel-agency-platform'),
                    'post_name'    => 'destinos',
                    'post_content' => "[tap_destinations_map]\n",
                ], true);
                if (is_wp_error($created)) {
                    return;
                }
                $page_id = (int) $created;
                flush_rewrite_rules(false);
            }
            update_option(self::PAGE_OPTION, $page_id);
        }

        if ($needs_link) {
            self::link_menu_item($page_id);
        }
    }

    /** Append the Destinos page to the primary menu if it is not already there. */
    private static function link_menu_item($page_id) {
        $locations = get_nav_menu_locations();
        if (empty($locations['primary'])) {
            return;
        }
        $menu_id = (int) $locations['primary'];

        foreach (wp_get_nav_menu_items($menu_id) as $item) {
            if ((string) $item->object === 'page' && (int) $item->object_id === (int) $page_id) {
                return; // already linked
            }
        }

        wp_update_nav_menu_item($menu_id, 0, [
            'menu-item-title'     => __('Destinos', 'travel-agency-platform'),
            'menu-item-object'    => 'page',
            'menu-item-object-id' => (int) $page_id,
            'menu-item-type'      => 'post_type',
            'menu-item-status'    => 'publish',
        ]);
    }

    /* ── seeders (implementation in TAP_Destination_Spots_Seeder) ───────── */

    public static function seed() {
        return TAP_Destination_Spots_Seeder::seed();
    }

    public static function enrich_existing() {
        return TAP_Destination_Spots_Seeder::enrich_existing();
    }

    public static function sync_extra_spots() {
        return TAP_Destination_Spots_Seeder::sync_extra_spots();
    }

    public static function seed_spots() {
        return TAP_Destination_Spots_Seeder::seed_spots();
    }

    public static function seed_extra_spots() {
        return TAP_Destination_Spots_Seeder::seed_extra_spots();
    }

    public static function seed_content() {
        return TAP_Destination_Spots_Seeder::seed_content();
    }

    public static function apply_content_corrections() {
        return TAP_Destination_Spots_Seeder::apply_content_corrections();
    }

    /**
     * Credits for all destination photos (TASL), for the /creditos-imagenes page.
     */
    public static function image_credits() {
        $spots = get_posts([
            'post_type'      => self::CPT,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ]);
        $rows = [];
        foreach ($spots as $spot) {
            $credit = (string) get_post_meta($spot->ID, '_tap_spot_photo_credit', true);
            if ($credit === '') {
                continue;
            }
            $rows[] = '<li><strong>' . esc_html(get_the_title($spot)) . '</strong> &mdash; ' . wp_kses_post($credit) . '</li>';
        }
        if (!$rows) {
            return '<p>' . esc_html__('Todavía no hay fotografías acreditadas.', 'travel-agency-platform') . '</p>';
        }
        return '<p>' . esc_html__('Las fotografías de los destinos proceden de Wikimedia Commons y se usan bajo las licencias indicadas. Los créditos se muestran también en cada ficha y en el mapa interactivo.', 'travel-agency-platform') . '</p><ul class="tap-photo-credits">' . implode('', $rows) . '</ul>';
    }

    /** Clear cached map data (call on post save). */
    public static function clear_map_cache() {
        $ver = (int) get_option('tap_map_cache_version', 1);
        update_option('tap_map_cache_version', $ver + 1);
        // Version bumps alone strand every old key forever. Purge them now.
        self::purge_map_transients();
    }

    /**
     * Remove all cached map transients (data + timeout rows). The cache keys
     * embed an argument hash and a version, so invalidation used to leave tens
     * of orphan rows behind. Safe to call on every version bump and daily.
     *
     * @return int Number of option rows deleted.
     */
    public static function purge_map_transients() {
        global $wpdb;
        $like = "option_name LIKE '_transient_tap_map_data_v%'"
            . " OR option_name LIKE '_transient_tap_services_map_data_v%'";
        // delete_transient() clears both the option and the in-memory object
        // cache; a raw SQL DELETE alone leaves stale values in wp_cache.
        $names = $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE {$like}");
        foreach ((array) $names as $name) {
            delete_transient(substr($name, strlen('_transient_')));
        }
        // Sweep timeout-only orphans from old versions.
        $deleted = (int) $wpdb->query(
            "DELETE FROM {$wpdb->options}
              WHERE option_name LIKE '_transient_timeout_tap_map_data_v%'
                 OR option_name LIKE '_transient_timeout_tap_services_map_data_v%'"
        );
        return count((array) $names) + max(0, $deleted);
    }
}

/**
 * Bust destinations/services map cache when a service listing is saved or deleted.
 */
add_action('save_post', function ($post_id, $post) {
    if (! ($post instanceof WP_Post)) {
        $post = get_post($post_id);
    }
    if (! $post) {
        return;
    }
    $types = ['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'];
    if (in_array($post->post_type, $types, true)) {
        TAP_Destination_Spots::clear_map_cache();
    }
}, 20, 2);
add_action('delete_post', function ($post_id) {
    $post = get_post($post_id);
    if ($post && in_array($post->post_type, ['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'], true)) {
        TAP_Destination_Spots::clear_map_cache();
    }
});
