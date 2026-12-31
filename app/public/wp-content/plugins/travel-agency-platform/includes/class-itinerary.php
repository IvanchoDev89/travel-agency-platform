<?php
/**
 * TAP_Itinerary — interactive itinerary builder (T3).
 *
 * Wizard: interests (tap_tour_type / tap_service_cat) -> destinations
 * (tap_location) -> budget ($min/$max + service types) -> matching services.
 * Progressive enhancement: JS uses AJAX; without JS a normal GET renders the
 * same results server-side. A shareable ?itin=<id,id> view summarises the
 * selected "mi itinerario" with per-service CTAs.
 */
defined('ABSPATH') || exit;

class TAP_Itinerary {

    /** Per-request memo so ajax_search() counts without re-running the query. */
    private static $query_memo = [];

    public static function init() {
        add_shortcode('tap_itinerary_builder', [self::class, 'render']);
        add_action('wp_ajax_tap_itinerary_search', [self::class, 'ajax_search']);
        add_action('wp_ajax_nopriv_tap_itinerary_search', [self::class, 'ajax_search']);
    }

    public static function service_types() {
        return class_exists('TAP_Service_Types') ? TAP_Service_Types::all() : [];
    }

    /** Human label + price suffix per service type (msgid-aligned). */
    public static function type_meta($type) {
        $map = [
            'tap_accommodation' => ['label' => __('Alojamiento', 'travel-agency-platform'), 'suffix' => __('/noche', 'travel-agency-platform')],
            'tap_tour'          => ['label' => __('Tour', 'travel-agency-platform'), 'suffix' => __('/persona', 'travel-agency-platform')],
            'tap_transport'     => ['label' => __('Transporte', 'travel-agency-platform'), 'suffix' => __('/trayecto', 'travel-agency-platform')],
            'tap_car_rental'    => ['label' => __('Renta de auto', 'travel-agency-platform'), 'suffix' => __('/día', 'travel-agency-platform')],
            'tap_boat'          => ['label' => __('Barco', 'travel-agency-platform'), 'suffix' => __('/día', 'travel-agency-platform')],
            'tap_package'       => ['label' => __('Paquete', 'travel-agency-platform'), 'suffix' => ''],
            'tap_equipment'     => ['label' => __('Equipo', 'travel-agency-platform'), 'suffix' => __('/día', 'travel-agency-platform')],
        ];
        return $map[$type] ?? ['label' => ucfirst(str_replace('tap_', '', $type)), 'suffix' => ''];
    }

    /** Wizard data: interests, categories, destinations (2 levels) + budget defaults. */
    public static function terms_data() {
        $interests = [];
        $tour_types = get_terms(['taxonomy' => 'tap_tour_type', 'hide_empty' => false]);
        if (is_array($tour_types) && !is_wp_error($tour_types)) {
            foreach ($tour_types as $t) {
                $interests[] = ['slug' => $t->slug, 'name' => html_entity_decode((string) $t->name, ENT_QUOTES, 'UTF-8'), 'count' => (int) $t->count];
            }
        }

        $categories = [];
        $cats = get_terms(['taxonomy' => 'tap_service_cat', 'hide_empty' => false]);
        if (is_array($cats) && !is_wp_error($cats)) {
            foreach ($cats as $t) {
                $categories[] = ['slug' => $t->slug, 'name' => html_entity_decode((string) $t->name, ENT_QUOTES, 'UTF-8'), 'count' => (int) $t->count];
            }
        }

        $destinations = [];
        $tops = get_terms(['taxonomy' => 'tap_location', 'parent' => 0, 'hide_empty' => false, 'orderby' => 'count', 'order' => 'DESC', 'number' => 40]);
        if (is_array($tops) && !is_wp_error($tops)) {
            foreach ($tops as $t) {
                $parent_name = html_entity_decode((string) $t->name, ENT_QUOTES, 'UTF-8');
                $kids = get_terms(['taxonomy' => 'tap_location', 'parent' => (int) $t->term_id, 'hide_empty' => false, 'orderby' => 'count', 'order' => 'DESC']);
                if (is_array($kids) && !is_wp_error($kids) && $kids) {
                    foreach ($kids as $c) {
                        $destinations[] = ['id' => (int) $c->term_id, 'name' => $c->name, 'parent' => $parent_name, 'count' => (int) $c->count];
                        if (count($destinations) >= 40) {
                            break;
                        }
                    }
                    if (count($destinations) >= 40) {
                        break;
                    }
                } else {
                    $destinations[] = ['id' => (int) $t->term_id, 'name' => $t->name, 'parent' => '', 'count' => (int) $t->count];
                }
            }
        }

        return [
            'interests'    => $interests,
            'categories'   => $categories,
            'destinations' => $destinations,
            'budget'       => ['min' => 0, 'max' => 9999],
            'types'        => [
                ['value' => 'tap_accommodation', 'label' => __('Alojamiento', 'travel-agency-platform')],
                ['value' => 'tap_tour', 'label' => __('Tours y experiencias', 'travel-agency-platform')],
                ['value' => 'tap_transport', 'label' => __('Transporte', 'travel-agency-platform')],
                ['value' => 'tap_car_rental', 'label' => __('Renta de auto', 'travel-agency-platform')],
                ['value' => 'tap_boat', 'label' => __('Barco', 'travel-agency-platform')],
                ['value' => 'tap_package', 'label' => __('Paquetes', 'travel-agency-platform')],
            ],
        ];
    }

    /** Normalise URL/AJAX params into a safe query spec. */
    public static function parse_params($raw) {
        $interests  = [];
        $categories = [];
        $locations  = [];
        $types      = [];
        $budget = ['min' => null, 'max' => null];

        foreach ((array) ($raw['interests'] ?? []) as $slug) {
            $slug = sanitize_title($slug);
            if ($slug && term_exists($slug, 'tap_tour_type')) {
                $interests[] = $slug;
            }
        }
        foreach ((array) ($raw['categories'] ?? []) as $slug) {
            $slug = sanitize_title($slug);
            if ($slug && term_exists($slug, 'tap_service_cat')) {
                $categories[] = $slug;
            }
        }
        foreach ((array) ($raw['locations'] ?? []) as $id) {
            $id = intval($id);
            if ($id && term_exists($id, 'tap_location')) {
                $locations[] = $id;
            }
        }
        foreach ((array) ($raw['types'] ?? []) as $t) {
            $t = sanitize_key($t);
            if (in_array($t, self::service_types(), true)) {
                $types[] = $t;
            }
        }
        if (isset($raw['min_price']) && $raw['min_price'] !== '') {
            $budget['min'] = max(0, floatval($raw['min_price']));
        }
        if (isset($raw['max_price']) && $raw['max_price'] !== '') {
            $budget['max'] = abs(floatval($raw['max_price']));
        }

        $check_in = isset($raw['check_in']) ? sanitize_text_field($raw['check_in']) : '';
        $check_out = isset($raw['check_out']) ? sanitize_text_field($raw['check_out']) : '';
        $travelers = isset($raw['travelers']) ? max(1, intval($raw['travelers'])) : 2;

        return [
            'interests'  => array_values(array_unique($interests)),
            'categories' => array_values(array_unique($categories)),
            'locations'  => array_values(array_unique($locations)),
            'types'      => array_values(array_unique($types)),
            'min_price'  => $budget['min'],
            'max_price'  => $budget['max'],
            'check_in'   => $check_in,
            'check_out'  => $check_out,
            'travelers'  => $travelers,
        ];
    }

    /**
     * Match services from established taxonomies + price band.
     * $relax drops the interest/category terms (keeps location + price).
     */
    public static function build_query($params, $relax = false) {
        $params = self::parse_params($params);

        $memo_key = md5(wp_json_encode($params) . '|' . (int) $relax);
        if (isset(self::$query_memo[$memo_key])) {
            return self::$query_memo[$memo_key];
        }

        $types  = $params['types'] ?: self::service_types();
        $rows   = [];

        foreach ($types as $pt) {
            $keys = TAP_Promotions::keys_for_type($pt);
            if (!$keys) {
                continue;
            }
            $args = [
                'post_type'         => $pt,
                'post_status'       => 'publish',
                'posts_per_page'    => 200,
                'meta_query'        => [['key' => $keys['active_key'], 'value' => '1']],
                'suppress_filters'  => false,
                'tap_exclude_test_listings' => 1,
            ];

            $tax = [];
            if (!$relax) {
                if ($pt === 'tap_tour' && $params['interests']) {
                    $tax[] = ['taxonomy' => 'tap_tour_type', 'field' => 'slug', 'terms' => $params['interests']];
                }
                if ($params['categories']) {
                    $tax[] = ['taxonomy' => 'tap_service_cat', 'field' => 'slug', 'terms' => $params['categories']];
                }
            }
            if ($params['locations']) {
                $tax[] = ['taxonomy' => 'tap_location', 'field' => 'term_id', 'terms' => $params['locations']];
            }

            if (count($tax) > 1) {
                $tax['relation'] = 'AND';
            }
            if ($tax) {
                $args['tax_query'] = $tax;
            }

            $price_key = TAP_API::get_price_key($pt);
            if ($price_key) {
                if ($params['min_price'] !== null) {
                    $args['meta_query'][] = ['key' => $price_key, 'value' => $params['min_price'], 'type' => 'NUMERIC', 'compare' => '>='];
                }
                if ($params['max_price'] !== null) {
                    $args['meta_query'][] = ['key' => $price_key, 'value' => $params['max_price'], 'type' => 'NUMERIC', 'compare' => '<='];
                }
            }

            $args = TAP_Approval::exclude_from_query($args, [$pt]);

            $q = new WP_Query($args);
            foreach ($q->posts as $p) {
                $rows[] = $p;
            }
            wp_reset_postdata();
        }

        // Prime all ratings in ONE query before the comparator runs: the
        // old code issued 2 SQL queries per comparison (thousands on a cold
        // cache) because get_rating_stats() was called inside usort().
        $rating_pairs = [];
        foreach ($rows as $p) {
            $rating_pairs[] = [$p->post_type, (int) $p->ID];
        }
        if ($rating_pairs) {
            TAP_API::prime_rating_stats($rating_pairs);
        }

        usort($rows, function ($a, $b) {
            $fa = (int) TAP_Promotions::is_featured($a->ID);
            $fb = (int) TAP_Promotions::is_featured($b->ID);
            if ($fa !== $fb) {
                return $fb - $fa;
            }
            $ra = TAP_API::get_rating_stats($a->post_type, $a->ID);
            $rb = TAP_API::get_rating_stats($b->post_type, $b->ID);
            $avga = (float) ($ra['avg'] ?? 0);
            $avgb = (float) ($rb['avg'] ?? 0);
            if ($avga !== $avgb) {
                return $avgb <=> $avga;
            }
            return strcmp($b->post_date, $a->post_date);
        });

        $result = array_slice($rows, 0, 60);
        self::$query_memo[$memo_key] = $result;
        return $result;
    }

    /** Shared card markup for a matching service (AJAX + server render). */
    public static function render_item_card($post) {
        $meta      = self::type_meta($post->post_type);
        $price_key  = TAP_API::get_price_key($post->post_type);
        $price     = $price_key ? floatval(get_post_meta($post->ID, $price_key, true)) : 0;
        $rating    = TAP_API::get_rating_stats($post->post_type, $post->ID);
        $avg       = (float) ($rating['avg'] ?? 0);
        $count     = (int) ($rating['count'] ?? 0);

        $location = '';
        $terms = get_the_terms($post->ID, 'tap_location');
        if (is_array($terms) && $terms) {
            $location = $terms[0]->name;
        }

        $duration = '';
        if ($post->post_type === 'tap_tour') {
            $duration = (string) get_post_meta($post->ID, '_tap_tour_duration', true);
        }
        ?>
        <article class="tap-itin-item" data-id="<?php echo esc_attr($post->ID); ?>" data-type="<?php echo esc_attr($post->post_type); ?>" data-title="<?php echo esc_attr($post->post_title); ?>" data-price="<?php echo esc_attr($price); ?>">
            <div class="tap-itin-item-media">
                <?php if (has_post_thumbnail($post->ID)): ?>
                    <?php echo get_the_post_thumbnail($post->ID, 'medium'); ?>
                <?php else: ?>
                    <span class="tap-itin-item-ph"></span>
                <?php endif; ?>
                <span class="tap-itin-item-type"><?php echo esc_html($meta['label']); ?></span>
            </div>
            <div class="tap-itin-item-body">
                <h3><a href="<?php echo esc_url(get_permalink($post->ID)); ?>"><?php echo esc_html($post->post_title); ?></a></h3>
                <?php if ($location || $duration): ?>
                    <p class="tap-itin-item-meta">
                        <?php if ($location): ?><span><?php echo esc_html($location); ?></span><?php endif; ?>
                        <?php if ($duration): ?><span><?php echo esc_html($duration); ?></span><?php endif; ?>
                    </p>
                <?php endif; ?>
                <?php if ($count > 0): ?>
                    <p class="tap-itin-item-rating" aria-label="<?php echo esc_attr($avg . '/5'); ?>">★ <?php echo esc_html(number_format_i18n($avg, 1)); ?></p>
                <?php endif; ?>
                <div class="tap-itin-item-footer">
                    <?php if ($price > 0): ?>
                        <span class="tap-itin-item-price"><?php echo esc_html(TAP_Currency::fmt0($price)) . esc_html($meta['suffix']); ?></span>
                    <?php else: ?>
                        <span class="tap-itin-item-price tap-itin-item-price-cta"><?php esc_html_e('Consultar precio', 'travel-agency-platform'); ?></span>
                    <?php endif; ?>
                    <button type="button" class="tap-btn tap-btn-sm tap-btn-primary tap-itin-add" data-id="<?php echo esc_attr($post->ID); ?>"><?php esc_html_e('Añadir al itinerario', 'travel-agency-platform'); ?></button>
                </div>
            </div>
        </article>
        <?php
    }

    /** Results grid used by AJAX, no-JS GET and the review step. */
    public static function render_results_html($params, $relaxed = false) {
        $posts = self::build_query($params, $relaxed);
        // build_query() may have returned a memoized result without priming
        // the cache, so prime here too (one grouped query at most).
        $rating_pairs = [];
        foreach ((array) $posts as $p) {
            $rating_pairs[] = [$p->post_type, (int) $p->ID];
        }
        if ($rating_pairs) {
            TAP_API::prime_rating_stats($rating_pairs);
        }
        ob_start();
        if ($posts) {
            echo '<div class="tap-itin-results-grid">';
            foreach ($posts as $p) {
                self::render_item_card($p);
            }
            echo '</div>';
        } else {
            echo '<p class="tap-itin-results-empty">' . esc_html__('No encontramos servicios que matchen exactamente con tus intereses. Probá ampliar el presupuesto, quitar algún interés o elegir otro destino.', 'travel-agency-platform') . '</p>';
        }
        return ob_get_clean();
    }

    public static function ajax_search() {
        check_ajax_referer('tap_nonce', 'nonce');
        if (TAP_Rate_Limit::too_many('itinerary', 60, 5 * MINUTE_IN_SECONDS)) {
            wp_send_json_error(['message' => __('Demasiadas búsquedas seguidas. Esperá unos minutos e intentá de nuevo.', 'travel-agency-platform')], 429);
        }
        $params = self::parse_params($_POST);
        $relaxed = !empty($_POST['relaxed']);
        $html = self::render_results_html($params, $relaxed);
        wp_send_json_success([
            'html'  => $html,
            'total' => count(self::build_query($params, $relaxed)),
        ]);
    }

    /** Shareable "mi itinerario" view for ?itin=<id1,id2> (ids are post IDs). */
    public static function share_view($raw_ids) {
        $ids = [];
        foreach (explode(',', (string) $raw_ids) as $id) {
            $id = intval($id);
            if ($id) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        $posts = [];
        foreach ($ids as $id) {
            $p = get_post($id);
            if (!$p || $p->post_status !== 'publish' || !in_array($p->post_type, self::service_types(), true)) {
                continue;
            }
            $keys = TAP_Promotions::keys_for_type($p->post_type);
            if ($keys && get_post_meta($id, $keys['active_key'], true) !== '1') {
                continue;
            }
            $posts[] = $p;
        }

        ob_start();
        if (!$posts) {
            echo '<p class="tap-itin-results-empty">' . esc_html__('El itinerario que intentás abrir está vacío o ya no está disponible.', 'travel-agency-platform') . '</p>';
            return ob_get_clean();
        }

        $total = 0;
        foreach ($posts as $p) {
            $price_key = TAP_API::get_price_key($p->post_type);
            $total += $price_key ? floatval(get_post_meta($p->ID, $price_key, true)) : 0;
        }
        ?>
        <div class="tap-itin-share tap-itin-share--modern">
            <div class="tap-itin-share-hero">
                <div class="tap-itin-share-hero-text">
                    <span class="tap-itin-eyebrow"><?php esc_html_e('Tu itinerario', 'travel-agency-platform'); ?></span>
                    <h2><?php esc_html_e('Así queda tu viaje', 'travel-agency-platform'); ?></h2>
                    <p class="tap-itin-share-sub"><?php esc_html_e('Servicios seleccionados según tus intereses, destinos y presupuesto.', 'travel-agency-platform'); ?></p>
                </div>
                <div class="tap-itin-share-hero-summary">
                    <div class="tap-itin-share-stat">
                        <span class="tap-itin-share-stat-value"><?php echo count($posts); ?></span>
                        <span class="tap-itin-share-stat-label"><?php esc_html_e('Actividades', 'travel-agency-platform'); ?></span>
                    </div>
                    <div class="tap-itin-share-stat">
                        <span class="tap-itin-share-stat-value"><?php echo esc_html(TAP_Currency::fmt($total)); ?></span>
                        <span class="tap-itin-share-stat-label"><?php esc_html_e('Total estimado', 'travel-agency-platform'); ?></span>
                    </div>
                </div>
            </div>

            <div class="tap-itin-share-timeline">
                <?php
                foreach ($posts as $i => $p):
                    $meta = self::type_meta($p->post_type);
                    $price_key = TAP_API::get_price_key($p->post_type);
                    $price = $price_key ? floatval(get_post_meta($p->ID, $price_key, true)) : 0;
                    $img = get_the_post_thumbnail_url($p->ID, 'medium');
                ?>
                    <div class="tap-itin-share-card">
                        <div class="tap-itin-share-card-media">
                            <?php if ($img): ?>
                                <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($p->post_title); ?>" loading="lazy" decoding="async">
                            <?php else: ?>
                                <div class="tap-itin-share-card-ph"></div>
                            <?php endif; ?>
                            <span class="tap-itin-share-card-badge"><?php echo esc_html($meta['label']); ?></span>
                        </div>
                        <div class="tap-itin-share-card-body">
                            <span class="tap-itin-share-card-day"><?php printf(esc_html__('Día %d', 'travel-agency-platform'), $i + 1); ?></span>
                            <h3><?php echo esc_html($p->post_title); ?></h3>
                            <?php if ($price > 0): ?>
                                <p class="tap-itin-share-card-price"><?php echo esc_html(TAP_Currency::fmt0($price)) . esc_html($meta['suffix']); ?></p>
                            <?php endif; ?>
                            <div class="tap-itin-share-card-actions">
                                <a class="tap-btn tap-btn-outline tap-btn-sm" href="<?php echo esc_url(get_permalink($p->ID)); ?>"><?php esc_html_e('Ver detalles', 'travel-agency-platform'); ?></a>
                                <a class="tap-btn tap-btn-primary tap-btn-sm" href="<?php echo esc_url(get_permalink($p->ID)); ?>#tap-booking-widget"><?php esc_html_e('Reservar', 'travel-agency-platform'); ?></a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="tap-itin-share-foot">
                <div class="tap-itin-share-foot-row">
                    <span><?php esc_html_e('Total estimado', 'travel-agency-platform'); ?></span>
                    <span class="tap-itin-share-total"><?php echo esc_html(TAP_Currency::fmt($total)); ?></span>
                </div>
                <p class="tap-itin-share-note"><?php esc_html_e('Monto estimado según tarifas publicadas. La reserva y el pago se gestionan directo con cada agencia.', 'travel-agency-platform'); ?></p>
            </div>

            <div class="tap-itin-share-actions">
                <button type="button" class="tap-btn tap-btn-secondary" data-tap-print><?php esc_html_e('Imprimir', 'travel-agency-platform'); ?></button>
                <button type="button" class="tap-btn tap-btn-primary" data-tap-copy="" data-tap-copy-url="current" data-tap-copied="<?php echo esc_attr__('Copiado', 'travel-agency-platform'); ?>"><?php esc_html_e('Copiar enlace', 'travel-agency-platform'); ?></button>
                <a class="tap-btn tap-btn-outline" href="https://wa.me/?text=
                <?php
                echo urlencode(home_url('/armar-mi-viaje/?itin=' . implode(',', array_map(function ($p) {
return $p->ID;
}, $posts))));
?>
" target="_blank" rel="noopener">WhatsApp</a>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function render($atts, $content = null) {
        $atts = shortcode_atts(['title' => ''], $atts, 'tap_itinerary_builder');

        if (isset($_GET['itin']) && $_GET['itin'] !== '') {
            return self::share_view(sanitize_text_field(wp_unslash($_GET['itin'] ?? '')));
        }

        wp_enqueue_script('tap-itinerary', TAP_PLUGIN_URL . 'assets/js/itinerary.js', ['jquery', 'jquery-ui-datepicker'], TAP_VERSION, true);
        wp_localize_script('tap-itinerary', 'tapItinerary', [
            'ajax_url'      => admin_url('admin-ajax.php'),
            'nonce'         => wp_create_nonce('tap_nonce'),
            'view_url'      => get_permalink(),
            'data'          => self::terms_data(),
            'currency_symbol' => TAP_Currency::symbol(),
            'addText'       => __('Añadir al itinerario', 'travel-agency-platform'),
            'addedText'     => __('Agregado ✓', 'travel-agency-platform'),
            'errorText'     => __('Hubo un problema al cargar los resultados. Reintentá en unos segundos.', 'travel-agency-platform'),
            'emptyDestMsg'  => __('Todavía no hay destinos publicados. Podés continuar igual y explorar por intereses.', 'travel-agency-platform'),
        ]);

        $params = self::parse_params($_GET);

        $searched = !empty($_GET['itin_search']);
        $results = '';
        if ($searched) {
            $results = self::render_results_html($params);
        }

        ob_start();
        ?>
        <div class="tap-itin" id="tap-itin">
            <div class="tap-itin-head">
                <p class="tap-itin-eyebrow"><?php esc_html_e('Tu viaje, paso a paso', 'travel-agency-platform'); ?></p>
                <h1><?php echo $atts['title'] ? esc_html($atts['title']) : esc_html__('Armá tu itinerario', 'travel-agency-platform'); ?></h1>
                <p class="tap-itin-sub"><?php esc_html_e('Elegí tus intereses, destinos y presupuesto. En segundos encontrás experiencias que matchean con tu plan.', 'travel-agency-platform'); ?></p>
            </div>

            <div class="tap-itin-progress" data-itin-progress>
                <div class="tap-itin-progress-bar"><span data-itin-progress-bar></span></div>
                <p class="tap-itin-progress-label"><?php esc_html_e('Paso', 'travel-agency-platform'); ?> <b data-itin-progress-step>1</b> <?php esc_html_e('de', 'travel-agency-platform'); ?> 5</p>
            </div>

            <div class="tap-itin-layout">
                <div class="tap-itin-main">
                    <form class="tap-itin-form" method="get" action="<?php echo esc_url(get_permalink()); ?>" data-itin-form>
                        <input type="hidden" name="itin_search" value="1">
                        <input type="hidden" name="interests[]" data-itin-fld="interests">
                        <input type="hidden" name="locations[]" data-itin-fld="locations">
                        <input type="hidden" name="types[]" data-itin-fld="types">
                        <input type="hidden" name="min_price" data-itin-fld="min_price">
                        <input type="hidden" name="max_price" data-itin-fld="max_price">
                        <input type="hidden" name="check_in" data-itin-fld="check_in">
                        <input type="hidden" name="check_out" data-itin-fld="check_out">
                        <input type="hidden" name="travelers" data-itin-fld="travelers">

                        <section class="tap-itin-step is-active" data-itin-step="1">
                            <div class="tap-itin-step-head">
                                <h3><?php esc_html_e('1. ¿Qué te apasiona?', 'travel-agency-platform'); ?></h3>
                                <p><?php esc_html_e('Elegí uno o más intereses. Podés cambiar de idea cuando quieras.', 'travel-agency-platform'); ?></p>
                            </div>
                            <div class="tap-itin-tip">
                                <span class="tap-itin-tip-icon">💡</span>
                                <div>
                                    <strong><?php esc_html_e('Tip:', 'travel-agency-platform'); ?></strong>
                                    <?php esc_html_e('Costa Rica tiene el 6% de la biodiversidad mundial. Si te gusta la naturaleza, probá "Naturaleza" y "Senderismo"; si preferís adrenalina, "Aventura" y "Náutico". Combiná varios para un viaje más completo.', 'travel-agency-platform'); ?>
                                </div>
                            </div>
                            <div class="tap-itin-chips" data-role="interests"></div>
                            <div class="tap-itin-chips tap-itin-chips-cat" data-role="categories"></div>
                        </section>

                        <section class="tap-itin-step" data-itin-step="2">
                            <div class="tap-itin-step-head">
                                <h3><?php esc_html_e('2. ¿Hacia dónde viajás?', 'travel-agency-platform'); ?></h3>
                                <p><?php esc_html_e('Podés combinar varios destinos en un mismo itinerario.', 'travel-agency-platform'); ?></p>
                            </div>
                            <div class="tap-itin-tip">
                                <span class="tap-itin-tip-icon">🗺️</span>
                                <div>
                                    <strong><?php esc_html_e('Tip:', 'travel-agency-platform'); ?></strong>
                                    <?php esc_html_e('La Fortuna (volcán Arenal), Monteverde (bosque nuboso) y Manuel Antonio (playa + fauna) son los clásicos. Para algo menos turístico, probá Sarapiquí, Drake Bay o Tortuguero. Cada región tiene su propia magia.', 'travel-agency-platform'); ?>
                                </div>
                            </div>
                            <div class="tap-itin-dest-grid" data-role="destinations"></div>
                        </section>

                        <section class="tap-itin-step" data-itin-step="3">
                            <div class="tap-itin-step-head">
                                <h3><?php esc_html_e('3. ¿Cuándo viajás?', 'travel-agency-platform'); ?></h3>
                                <p><?php esc_html_e('Seleccioná las fechas de tu viaje.', 'travel-agency-platform'); ?></p>
                            </div>
                            <div class="tap-itin-tip">
                                <span class="tap-itin-tip-icon">☀️</span>
                                <div>
                                    <strong><?php esc_html_e('Tip:', 'travel-agency-platform'); ?></strong>
                                    <?php esc_html_e('Temporada seca (dic-abr): mejor clima pero más caro y concurrido. Temporada verde (may-nov): lluvias por la tarde, paisajes exuberantes y precios más bajos. Evitá Semana Santa y Navidad si buscás tranquilidad.', 'travel-agency-platform'); ?>
                                </div>
                            </div>
                            <div class="tap-itin-dates">
                                <label><?php esc_html_e('Fecha de llegada', 'travel-agency-platform'); ?>
                                    <input type="text" name="itin_checkin" data-role="check_in" placeholder="<?php esc_attr_e('Llegada', 'travel-agency-platform'); ?>" autocomplete="off" readonly class="tap-date-input">
                                </label>
                                <label><?php esc_html_e('Fecha de salida', 'travel-agency-platform'); ?>
                                    <input type="text" name="itin_checkout" data-role="check_out" placeholder="<?php esc_attr_e('Salida', 'travel-agency-platform'); ?>" autocomplete="off" readonly class="tap-date-input">
                                </label>
                            </div>
                        </section>

                        <section class="tap-itin-step" data-itin-step="4">
                            <div class="tap-itin-step-head">
                                <h3><?php esc_html_e('4. Presupuesto y tipo de servicio', 'travel-agency-platform'); ?></h3>
                                <p><?php esc_html_e('Dejá libre el rango si querés que te mostremos todo.', 'travel-agency-platform'); ?></p>
                            </div>
                            <div class="tap-itin-tip">
                                <span class="tap-itin-tip-icon">💰</span>
                                <div>
                                    <strong><?php esc_html_e('Tip:', 'travel-agency-platform'); ?></strong>
                                    <?php esc_html_e('Costa Rica es un destino de gama media-alta. Un día de tour cuesta entre $50-$150 por persona. Alojamiento: $60-$200/noche. Transporte privado: $80-$150. Considerá que los precios incluyen guía y equipo en la mayoría de los tours.', 'travel-agency-platform'); ?>
                                </div>
                            </div>
                            <div class="tap-itin-budget">
                                <label><?php esc_html_e('Presupuesto mínimo', 'travel-agency-platform'); ?><input type="number" name="itin_min" min="0" step="1" data-role="min_price" placeholder="0"></label>
                                <span class="tap-itin-budget-sep"></span>
                                <label><?php esc_html_e('Presupuesto máximo', 'travel-agency-platform'); ?><input type="number" name="itin_max" min="0" step="1" data-role="max_price" placeholder="<?php echo esc_attr(number_format_i18n(9999)); ?>"></label>
                            </div>
                            <fieldset class="tap-itin-types" data-role="types">
                                <legend><?php esc_html_e('Incluir', 'travel-agency-platform'); ?></legend>
                            </fieldset>
                            <p class="tap-itin-budget-note"><?php esc_html_e('La búsqueda se hace en servicios activos publicados por agencias verificadas.', 'travel-agency-platform'); ?></p>
                        </section>

                        <section class="tap-itin-step" data-itin-step="5">
                            <div class="tap-itin-step-head">
                                <h3><?php esc_html_e('5. ¿Quiénes viajan?', 'travel-agency-platform'); ?></h3>
                                <p><?php esc_html_e('Contanos sobre tu grupo para personalizar las recomendaciones.', 'travel-agency-platform'); ?></p>
                            </div>
                            <div class="tap-itin-tip">
                                <span class="tap-itin-tip-icon">👨‍👩‍👧‍👦</span>
                                <div>
                                    <strong><?php esc_html_e('Tip:', 'travel-agency-platform'); ?></strong>
                                    <?php esc_html_e('Costa Rica es ideal para familias (tours de naturaleza, playas seguras), parejas (lodges románticos, aventura) y grupos de amigos (rafting, surf, vida nocturna). Algunos tours tienen edad mínima o restricciones de salud.', 'travel-agency-platform'); ?>
                                </div>
                            </div>
                            <div class="tap-itin-travelers">
                                <label><?php esc_html_e('Cantidad de viajeros', 'travel-agency-platform'); ?>
                                    <select data-role="travelers" name="itin_travelers">
                                        <option value="1">1 <?php esc_html_e('viajero', 'travel-agency-platform'); ?></option>
                                        <option value="2" selected>2 <?php esc_html_e('viajeros', 'travel-agency-platform'); ?></option>
                                        <option value="3">3 <?php esc_html_e('viajeros', 'travel-agency-platform'); ?></option>
                                        <option value="4">4 <?php esc_html_e('viajeros', 'travel-agency-platform'); ?></option>
                                        <option value="5">5 <?php esc_html_e('viajeros', 'travel-agency-platform'); ?></option>
                                        <option value="6">6+ <?php esc_html_e('viajeros', 'travel-agency-platform'); ?></option>
                                    </select>
                                </label>
                            </div>
                        </section>

                        <div class="tap-itin-nav">
                            <button type="button" class="tap-btn tap-btn-outline tap-itin-prev" data-itin-prev disabled><?php esc_html_e('Anterior', 'travel-agency-platform'); ?></button>
                            <button type="button" class="tap-btn tap-btn-primary tap-itin-next" data-itin-next><?php esc_html_e('Continuar', 'travel-agency-platform'); ?></button>
                            <button type="submit" class="tap-btn tap-btn-secondary tap-itin-run" data-itin-run hidden><?php esc_html_e('Buscar mi itinerario', 'travel-agency-platform'); ?></button>
                        </div>
                    </form>

                    <div class="tap-itin-results" data-itin-results>
                        <?php
                        if ($results): echo $results;
else: echo '<noscript><p class="tap-itin-nojs">' . esc_html__('Activá JavaScript para usar el constructor paso a paso, o usá la búsqueda por destino si preferís un flujo simple.', 'travel-agency-platform') . '</p></noscript>';
endif;
?>
                    </div>
                </div>

                <aside class="tap-itin-side">
                    <div class="tap-itin-side-card">
                        <h3><?php esc_html_e('Mi itinerario', 'travel-agency-platform'); ?></h3>
                        <ul class="tap-itin-side-list" data-itin-list></ul>
                        <p class="tap-itin-side-empty" data-itin-empty><?php esc_html_e('Todavía no agregaste ninguna experiencia.', 'travel-agency-platform'); ?></p>
                        <p class="tap-itin-side-total" hidden><span><?php esc_html_e('Total estimado', 'travel-agency-platform'); ?></span><b data-itin-total>0</b></p>
                        <a class="tap-btn tap-btn-primary tap-btn-sm tap-itin-view" data-itin-view hidden href="#"><?php esc_html_e('Ver mi itinerario', 'travel-agency-platform'); ?></a>
                        <button type="button" class="tap-btn tap-btn-outline tap-btn-sm tap-itin-clear" data-itin-clear><?php esc_html_e('Vaciar', 'travel-agency-platform'); ?></button>
                    </div>
                    <p class="tap-itin-side-note"><?php esc_html_e('La reserva final se hace directo con cada agencia.', 'travel-agency-platform'); ?></p>
                </aside>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}