<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.EscapeOutput
// phpcs:disable WordPress.WP.I18n.NonSingularStringLiteralText
// phpcs:disable WordPress.WP.GlobalVariablesOverride
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.Security.NonceVerification
// phpcs:disable WordPress.Security.EscapeOutput
/**
 * TAP_Shortcode_Search — catalog/search presentation shortcodes:
 * [tap_search], [tap_search_results], [tap_services], [tap_service_detail],
 * [tap_agencies], [tap_agency_detail] and [tap_featured].
 *
 * Extracted from TAP_Shortcodes (god class split, Fase 2). Shared query
 * helpers (ids_by_meta, active_listing_ids, exclude_pending) remain in
 * TAP_Shortcodes because agency_services still needs them.
 */
defined('ABSPATH') || exit;

class TAP_Shortcode_Search {
    public static function search_form($atts) {
        $atts = shortcode_atts(['type' => '', 'placeholder' => __('Where do you want to go?', 'travel-agency-platform')], $atts);
        $uid = wp_unique_id('tap-sf-');
        ob_start();
        ?>
        <div class="tap-search-form tap-search-box">
            <form method="get" action="<?php echo esc_url(home_url('/search-results')); ?>" class="tap-search-form-inner">
                <input type="hidden" name="tap_search" value="1">
                <div class="tap-search-fields">
                <div class="tap-search-field">
                    <label for="<?php echo esc_attr($uid); ?>-destino"><?php esc_html_e('Destination', 'travel-agency-platform'); ?></label>
                    <div class="tap-search-destino">
                        <input type="text" id="<?php echo esc_attr($uid); ?>-destino" name="keyword" placeholder="<?php echo esc_attr($atts['placeholder']); ?>" class="tap-input" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="<?php echo esc_attr($uid); ?>-listbox">
                        <div class="tap-hs-suggestions tap-form-suggestions" role="listbox" aria-expanded="false"></div>
                    </div>
                </div>
                    <div class="tap-search-field tap-search-note">
                        <small><?php esc_html_e('Las fechas y el número de huéspedes se confirman con cada agencia al reservar.', 'travel-agency-platform'); ?></small>
                    </div>
                    <div class="tap-search-field">
                        <label>&nbsp;</label>
                        <button type="submit" class="tap-btn tap-btn-primary"><?php esc_html_e('Search', 'travel-agency-platform'); ?></button>
                    </div>
                </div>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function search_results($atts) {
        $atts = shortcode_atts(['per_page' => 20], $atts);

        $current_url = home_url('/search-results/');

        $keyword   = sanitize_text_field(wp_unslash($_GET['keyword'] ?? ''));
        $type      = sanitize_text_field(wp_unslash($_GET['type'] ?? ''));
        $location  = intval($_GET['location'] ?? 0);
        $difficulty = sanitize_title(wp_unslash($_GET['difficulty'] ?? ''));
        $tour_type  = sanitize_title(wp_unslash($_GET['tour_type'] ?? ''));
        $min_price = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? floatval($_GET['min_price']) : null;
        $max_price = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? floatval($_GET['max_price']) : null;
        $sort      = sanitize_key(wp_unslash($_GET['sort'] ?? 'relevance'));
        $check_in  = sanitize_text_field(wp_unslash($_GET['check_in'] ?? ''));
        $check_out = sanitize_text_field(wp_unslash($_GET['check_out'] ?? ''));
        $guests    = intval($_GET['guests'] ?? 0);
        $view      = sanitize_key(wp_unslash($_GET['view'] ?? ''));
        $view      = 'list' === $view ? 'list' : 'grid';

        // Difficulty and tour-type only apply to tours; force the tour type.
        if ($difficulty || $tour_type) {
            $type = 'tap_tour';
        }

        $service_types = ['tap_accommodation', 'tap_tour', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment'];
        $types = $type && in_array($type, $service_types, true) ? [$type] : $service_types;
        $types = array_values(array_filter($types, function ($pt) {
            return (bool) TAP_Promotions::keys_for_type($pt);
        }));

        $args = [
            'post_type'      => $types,
            // Load the full matching set: results are sorted in PHP, so the
            // count is truthful and no result is unreachable.
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'suppress_filters' => false,
            'tap_exclude_test_listings' => 1,
            'no_found_rows'  => true,
        ];

        $tax_query = [];
        if ($location) {
            // A province/canton term also covers its children, like the archives.
            $tax_query[] = ['taxonomy' => 'tap_location', 'field' => 'term_id', 'terms' => $location, 'include_children' => true];
        }
        if ($difficulty && in_array('tap_tour', $types, true) && term_exists($difficulty, 'tap_tour_difficulty')) {
            $tax_query[] = ['taxonomy' => 'tap_tour_difficulty', 'field' => 'slug', 'terms' => $difficulty];
        }
        if ($tour_type && in_array('tap_tour', $types, true) && term_exists($tour_type, 'tap_tour_type')) {
            $tax_query[] = ['taxonomy' => 'tap_tour_type', 'field' => 'slug', 'terms' => $tour_type];
        }
        if (!empty($tax_query)) {
            $args['tax_query'] = $tax_query;
        }

        $args = TAP_Approval::exclude_from_query($args, $types);

        $per_page = max(1, intval($atts['per_page']));
        $per_page_get = absint($_GET['per_page'] ?? 0);
        if (in_array($per_page_get, [12, 20, 40], true)) {
            $per_page = $per_page_get;
        }
        $paged    = max(1, absint($_GET['tap_page'] ?? 1));
        $cache_key = 'search_' . md5((string) wp_json_encode([
            'kw'    => $keyword,
            'types' => $types,
            'loc'   => $location,
            'diff'  => $difficulty,
            'tour'  => $tour_type,
            'min'   => $min_price,
            'max'   => $max_price,
            'sort'  => $sort,
            'excl'  => md5(implode('|', TAP_Archive_Query::TEST_TITLE_PATTERNS)),
        ]));
        $cached_ids = class_exists('TAP_API') ? TAP_API::cached_query_get($cache_key) : null;

        if (is_array($cached_ids)) {
            // Cache stores the sorted matching IDs for the current catalog
            // version; only the requested page is loaded as post objects.
            $total = count($cached_ids);
            $slice = array_slice(array_map('intval', $cached_ids), ($paged - 1) * $per_page, $per_page);
            if ($slice) {
                $paged_rows = get_posts([
                    'post_type'        => $types,
                    'post_status'      => 'publish',
                    'post__in'         => $slice,
                    'orderby'          => 'post__in',
                    'posts_per_page'   => count($slice),
                    'suppress_filters' => false,
                    'tap_exclude_test_listings' => 1,
                    'no_found_rows'    => true,
                ]);
            } else {
                $paged_rows = [];
            }
        } else {
            if ($min_price !== null || $max_price !== null) {
                // Price bounds use a per-type price key, so resolve them with one
                // indexed query per type (identical to the legacy behaviour).
                $args['s'] = $keyword;
                $rows = [];
                foreach ($types as $pt) {
                    $keys = TAP_Promotions::keys_for_type($pt);
                    $pt_args = array_merge($args, [
                        'post_type'  => $pt,
                        'meta_query' => [
                            ['key' => $keys['active_key'], 'compare' => '=', 'value' => '1'],
                        ],
                    ]);
                    $price_key = TAP_API::get_price_key($pt);
                    if ($price_key) {
                        if ($min_price !== null) {
                            $pt_args['meta_query'][] = ['key' => $price_key, 'value' => $min_price, 'type' => 'NUMERIC', 'compare' => '>='];
                        }
                        if ($max_price !== null) {
                            $pt_args['meta_query'][] = ['key' => $price_key, 'value' => $max_price, 'type' => 'NUMERIC', 'compare' => '<='];
                        }
                    }
                    $q = new WP_Query($pt_args);
                    $is_slot_service = in_array($pt, ['tap_tour', 'tap_experience'], true) && class_exists('TAP_Tour_Availability');
                    foreach ($q->posts as $p) {
                        if ($is_slot_service && ($min_price !== null || $max_price !== null)) {
                            // Slot-based services advertise the cheapest bookable
                            // slot, so filter on that real price instead of the
                            // stale base-price meta used by meta_query above.
                            $real = TAP_Tour_Availability::lowest_available_price($pt, (int) $p->ID);
                            $meta = (float) get_post_meta($p->ID, (string) $price_key, true);
                            $effective = $real > 0 ? $real : $meta;
                            if ($min_price !== null && $effective < $min_price) continue;
                            if ($max_price !== null && $effective > $max_price) continue;
                        }
                        $rows[] = $p;
                    }
                    wp_reset_postdata();
                }
            } else {
                // Common case: a single main query over every requested type. The
                // active flag is resolved to a post list with one indexed scan on
                // wp_postmeta (avoiding the multi-way meta JOIN that makes the OR
                // meta_query impractical on large tables).
                $args['s'] = $keyword;
                $args['post__in'] = TAP_Shortcodes::active_listing_ids($types) ?: [0];
                $q = new WP_Query($args);
                $rows = $q->posts ?: [];
                wp_reset_postdata();
            }

            // Rating sort used to call get_rating_stats() inside the comparator
            // (up to 2 SQL per comparison). Prime every row once instead.
            if ('rating' === $sort && $rows) {
                $rating_pairs = [];
                foreach ($rows as $p) {
                    $rating_pairs[] = [$p->post_type, (int) $p->ID];
                }
                TAP_API::prime_rating_stats($rating_pairs);
            }

            // Sort: featured bucket first, then chosen order. Decorate once per
            // row (featured/price/rating) instead of recomputing inside the
            // comparator on every comparison.
            $decorated = [];
            foreach ($rows as $p) {
                $price_key = TAP_API::get_price_key($p->post_type);
                $decorated[] = [
                    'post'     => $p,
                    'featured' => (int) TAP_Promotions::is_featured($p->ID),
                    'price'    => $price_key ? floatval(get_post_meta($p->ID, $price_key, true)) : 0.0,
                    'rating'   => 'rating' === $sort ? (float) (TAP_API::get_rating_stats($p->post_type, $p->ID)['avg'] ?? 0) : 0.0,
                ];
            }
            usort($decorated, function ($a, $b) use ($sort) {
                if ($a['featured'] !== $b['featured']) {
                    return $b['featured'] <=> $a['featured'];
                }
                switch ($sort) {
                    case 'price_asc':
                        return $a['price'] <=> $b['price'];
                    case 'price_desc':
                        return $b['price'] <=> $a['price'];
                    case 'rating':
                        return $b['rating'] <=> $a['rating'];
                    default:
                        return strcmp($b['post']->post_date, $a['post']->post_date);
                }
            });
            $rows = array_column($decorated, 'post');

            $total = count($rows);
            if (class_exists('TAP_API')) {
                TAP_API::cached_query_set($cache_key, array_map('intval', wp_list_pluck($rows, 'ID')));
            }
            $paged_rows = array_slice($rows, ($paged - 1) * $per_page, $per_page);
        }
        $pages = (int) ceil($total / $per_page);

        $has_criteria = '' !== $keyword || $type || $location || $difficulty || $tour_type
            || $min_price !== null || $max_price !== null || $sort !== 'relevance'
            || '' !== $check_in || '' !== $check_out || $guests > 0;

        if (!$has_criteria) {
            $starter_types = TAP_Post_Types::get_service_types();
            $starter_places = get_terms(['taxonomy' => 'tap_location', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => 8]);
            $starter_places = is_wp_error($starter_places) ? [] : $starter_places;
            $prompt = '<div class="tap-search-prompt"><span class="tap-search-prompt-icon" aria-hidden="true">🔎</span><p class="tap-no-results">'
                . esc_html__('Busca servicios por destino, nombre o tipo para ver resultados.', 'travel-agency-platform')
                . '</p>';
            if ($starter_types) {
                $prompt .= '<div class="tap-search-starters"><p class="tap-search-starters-title">' . esc_html__('Explora por tipo', 'travel-agency-platform') . '</p><div class="tap-search-empty-chips">';
                foreach ($starter_types as $starter_slug => $starter_label) {
                    $prompt .= '<a class="tap-filter-chip" href="' . esc_url(add_query_arg('type', $starter_slug, $current_url)) . '">' . esc_html($starter_label) . '</a>';
                }
                $prompt .= '</div></div>';
            }
            if ($starter_places) {
                $prompt .= '<div class="tap-search-starters"><p class="tap-search-starters-title">' . esc_html__('Destinos populares', 'travel-agency-platform') . '</p><div class="tap-search-empty-chips">';
                foreach ($starter_places as $starter_term) {
                    $prompt .= '<a class="tap-filter-chip" href="' . esc_url(add_query_arg('location', (int) $starter_term->term_id, $current_url)) . '">'
                        . esc_html($starter_term->name)
                        . ($starter_term->count > 0 ? ' <span class="tap-filter-chip-count">' . (int) $starter_term->count . '</span>' : '')
                        . '</a>';
                }
                $prompt .= '</div></div>';
            }
            $prompt .= '</div>';
            return '<div class="tap-search-page tap-search-page--prompt">'
                . self::search_filters($current_url, $type, $location, $sort, $min_price, $max_price, $difficulty, $tour_type, $keyword, $check_in, $check_out, $guests, $view)
                . $prompt . '</div>';
        }

        // Everything needed to build chip "remove" links.
        $current_full = add_query_arg(array_filter([
            'keyword'   => $keyword,
            'type'      => $type,
            'location'  => $location ?: '',
            'difficulty' => $difficulty,
            'tour_type' => $tour_type,
            'min_price' => $min_price,
            'max_price' => $max_price,
            'sort'      => 'relevance' !== $sort ? $sort : '',
            'check_in'  => $check_in,
            'check_out' => $check_out,
            'guests'    => $guests ?: '',
            'view'      => 'list' === $view ? 'list' : '',
            'per_page'  => $per_page !== max(1, intval($atts['per_page'])) ? $per_page : '',
        ], static function ($value) {
            return $value !== '' && $value !== null;
        }), $current_url);

        ob_start();
        echo '<div class="tap-search-page">';
        echo self::search_filters($current_url, $type, $location, $sort, $min_price, $max_price, $difficulty, $tour_type, $keyword, $check_in, $check_out, $guests, $view);

        if ($location) {
            $bc = TAP_Destinations::breadcrumb($location);
            if ($bc) {
                echo '<nav class="tap-breadcrumb" aria-label="' . esc_attr__('Breadcrumb', 'travel-agency-platform') . '">' . esc_html($bc) . '</nav>';
            }
        }

        // Active filter chips with individual remove links.
        $chips = [];
        if ('' !== $keyword) {
            $chips['keyword'] = sprintf(__('Búsqueda: %s', 'travel-agency-platform'), $keyword);
        }
        if ($type) {
            $chips['type'] = sprintf(__('Tipo: %s', 'travel-agency-platform'), TAP_Post_Types::get_service_types()[$type] ?? $type);
        }
        if ($location) {
            $loc_term = get_term($location);
            if ($loc_term instanceof WP_Term) {
                $chips['location'] = $loc_term->name;
            }
        }
        if ($difficulty) {
            $chips['difficulty'] = sprintf(__('Dificultad: %s', 'travel-agency-platform'), $difficulty);
        }
        if ($tour_type) {
            $chips['tour_type'] = sprintf(__('Tipo de tour: %s', 'travel-agency-platform'), $tour_type);
        }
        if ($min_price !== null) {
            $chips['min_price'] = sprintf(__('Mín: %s', 'travel-agency-platform'), TAP_Currency::fmt0($min_price));
        }
        if ($max_price !== null) {
            $chips['max_price'] = sprintf(__('Máx: %s', 'travel-agency-platform'), TAP_Currency::fmt0($max_price));
        }
        if ('' !== $check_in) {
            $chips['check_in'] = sprintf(__('Llegada: %s', 'travel-agency-platform'), $check_in);
        }
        if ('' !== $check_out) {
            $chips['check_out'] = sprintf(__('Salida: %s', 'travel-agency-platform'), $check_out);
        }
        if ($guests > 0) {
            $chips['guests'] = sprintf(__('Huéspedes: %d+', 'travel-agency-platform'), $guests);
        }
        if ('relevance' !== $sort) {
            $chips['sort'] = sprintf(__('Orden: %s', 'travel-agency-platform'), $sort);
        }
        if ($chips) {
            echo '<div class="tap-active-filters" aria-label="' . esc_attr__('Filtros activos', 'travel-agency-platform') . '">';
            echo '<span class="tap-active-filters-label">' . esc_html__('Filtros activos:', 'travel-agency-platform') . '</span>';
            foreach ($chips as $chip_key => $chip_label) {
                echo '<a class="tap-filter-chip" href="' . esc_url(remove_query_arg(['tap_page', $chip_key], $current_full)) . '">'
                    . esc_html($chip_label)
                    . ' <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></a>';
            }
            echo '<a class="tap-filter-chip tap-filter-chip-clear" href="' . esc_url($current_url) . '">' . esc_html__('Quitar todos', 'travel-agency-platform') . '</a>';
            echo '</div>';
        }

        $type_tabs = ['' => __('Todos', 'travel-agency-platform')] + TAP_Post_Types::get_service_types();
        echo '<nav class="tap-search-type-tabs" aria-label="' . esc_attr__('Filtrar por tipo de servicio', 'travel-agency-platform') . '">';
        foreach ($type_tabs as $type_val => $type_label) {
            $is_active = (string) $type === (string) $type_val;
            $tab_url = remove_query_arg('tap_page', $current_full);
            $tab_url = '' === (string) $type_val ? remove_query_arg('type', $tab_url) : add_query_arg('type', $type_val, $tab_url);
            echo '<a class="tap-search-type-chip' . ($is_active ? ' is-active' : '') . '" href="' . esc_url($tab_url) . '"'
                . ($is_active ? ' aria-current="true"' : '') . '>' . esc_html($type_label) . '</a>';
        }
        echo '</nav>';

        $sorts = [
            'relevance' => __('Más recientes', 'travel-agency-platform'),
            'price_asc' => __('Precio: menor a mayor', 'travel-agency-platform'),
            'price_desc'=> __('Precio: mayor a menor', 'travel-agency-platform'),
            'rating'    => __('Mejor valorados', 'travel-agency-platform'),
        ];
        echo '<div class="tap-search-toolbar">';
        if ($total) {
            $range_from = ($paged - 1) * $per_page + 1;
            $range_to   = min($total, $paged * $per_page);
            $count_text = sprintf(__('Mostrando %1$d–%2$d de %3$d resultados', 'travel-agency-platform'), $range_from, $range_to, $total);
        } else {
            $count_text = __('0 resultados', 'travel-agency-platform');
        }
        echo '<p class="tap-results-count" aria-live="polite">' . esc_html($count_text) . '</p>';
        echo '<label class="tap-sort-label" for="tap-search-sort">' . esc_html__('Ordenar', 'travel-agency-platform') . '</label>';
        echo '<select name="sort" id="tap-search-sort" class="tap-input tap-sort-select" form="tap-search-filter-form">';
        foreach ($sorts as $sort_val => $sort_label) {
            echo '<option value="' . esc_attr($sort_val) . '" ' . selected($sort, $sort_val, false) . '>' . esc_html($sort_label) . '</option>';
        }
        echo '</select>';
        echo '<button type="button" class="tap-search-share" data-role="share-search"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.6" y1="10.5" x2="15.4" y2="6.5"/><line x1="8.6" y1="13.5" x2="15.4" y2="17.5"/></svg><span>' . esc_html__('Copiar enlace', 'travel-agency-platform') . '</span></button>';
        echo '<div class="tap-view-toggle" role="group" aria-label="' . esc_attr__('Cambiar vista', 'travel-agency-platform') . '">';
        echo '<button type="button" class="tap-view-btn tap-search-view-btn ' . ('list' !== $view ? 'active' : '') . '" data-view="grid" aria-pressed="' . ('list' !== $view ? 'true' : 'false') . '" title="' . esc_attr__('Cuadrícula', 'travel-agency-platform') . '"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg></button>';
        echo '<button type="button" class="tap-view-btn tap-search-view-btn ' . ('list' === $view ? 'active' : '') . '" data-view="list" aria-pressed="' . ('list' === $view ? 'true' : 'false') . '" title="' . esc_attr__('Lista', 'travel-agency-platform') . '"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg></button>';
        echo '</div>';
        echo '<label class="tap-sort-label" for="tap-search-per-page">' . esc_html__('Por página', 'travel-agency-platform') . '</label>';
        echo '<select name="per_page" id="tap-search-per-page" class="tap-input tap-per-page-select" form="tap-search-filter-form">';
        foreach ([12, 20, 40] as $per_option) {
            echo '<option value="' . (int) $per_option . '" ' . selected($per_page, $per_option, false) . '>' . (int) $per_option . '</option>';
        }
        echo '</select>';
        echo '</div>';

        echo '<div class="tap-search-results ' . ('list' === $view ? 'is-list' : '') . '" id="tap-search-results" aria-live="polite" aria-atomic="true">';
        if ($check_in || $check_out || $guests > 0) {
            echo '<p class="tap-notice">' . esc_html__('Las fechas y el número de huéspedes se confirman directamente con la agencia antes de completar la reserva.', 'travel-agency-platform') . '</p>';
        }
        echo '<div class="tap-services-grid">';
        foreach ($paged_rows as $p) {
            self::render_result_card($p);
        }
        echo '</div>';
        if ($pages > 1) {
            echo '<nav class="tap-search-pagination" aria-label="' . esc_attr__('Paginación de resultados', 'travel-agency-platform') . '">';
            echo '<span class="tap-search-page-indicator">' . esc_html(sprintf(__('Página %1$d de %2$d', 'travel-agency-platform'), $paged, $pages)) . '</span>';
            echo paginate_links([
                'base'      => esc_url_raw(add_query_arg('tap_page', '%#%')),
                'format'    => '',
                'current'   => $paged,
                'total'     => $pages,
                'prev_text' => '&laquo;',
                'next_text' => '&raquo;',
            ]);
            echo '</nav>';
        }
        if (!$total) {
            echo '<div class="tap-search-empty">';
            echo '<div class="tap-search-empty-icon" aria-hidden="true">🔍</div>';
            echo '<h3>' . esc_html__('No encontramos resultados', 'travel-agency-platform') . '</h3>';
            echo '<p>' . esc_html__('No encontramos resultados para tu búsqueda. Probá con otro destino, palabra clave o ajustá los filtros.', 'travel-agency-platform') . '</p>';
            echo '<div class="tap-search-empty-actions">';
            echo '<a class="tap-btn tap-btn-primary" href="' . esc_url($current_url) . '">' . esc_html__('Limpiar filtros', 'travel-agency-platform') . '</a>';
            echo '</div>';
            echo '<p class="tap-search-empty-suggest">' . esc_html__('Prueba con:', 'travel-agency-platform') . '</p>';
            echo '<div class="tap-search-empty-chips">';
            foreach (TAP_Post_Types::get_service_types() as $srv_type => $srv_label) {
                echo '<a class="tap-filter-chip" href="' . esc_url(add_query_arg('type', $srv_type, $current_url)) . '">' . esc_html($srv_label) . '</a>';
            }
            echo '</div>';
            echo '</div>';
        }
        echo '</div>';
        echo '</div>'; // .tap-search-page

        return ob_get_clean();
    }

    protected static function search_filters($current_url, $type, $location, $sort, $min_price, $max_price, $difficulty = '', $tour_type = '', $keyword = '', $check_in = '', $check_out = '', $guests = 0, $view = 'grid') {
        $types = [
            ''    => __('Todos los servicios', 'travel-agency-platform'),
            'tap_accommodation' => __('Alojamientos', 'travel-agency-platform'),
            'tap_tour'          => __('Tours', 'travel-agency-platform'),
            'tap_transport'     => __('Transporte', 'travel-agency-platform'),
            'tap_car_rental'    => __('Alquiler de Autos', 'travel-agency-platform'),
            'tap_boat'          => __('Barcos y Paseos', 'travel-agency-platform'),
            'tap_package'       => __('Paquetes', 'travel-agency-platform'),
            'tap_equipment'     => __('Equipos y Alquileres', 'travel-agency-platform'),
        ];
        $has_filters = $type || $location || $difficulty || $tour_type
            || $min_price !== null || $max_price !== null
            || '' !== $keyword || '' !== $check_in || '' !== $check_out || $guests > 0;
        $active_count = (int) ('' !== $keyword) + (int) (bool) $type + (int) (bool) $location
            + (int) (bool) $difficulty + (int) (bool) $tour_type
            + (int) ($min_price !== null) + (int) ($max_price !== null)
            + (int) ('' !== $check_in) + (int) ('' !== $check_out) + (int) ($guests > 0);
        ob_start();
        ?>
        <div class="tap-sf-search-row">
            <div class="tap-sf-search">
                <label class="screen-reader-text" for="tap-search-keyword"><?php esc_html_e('Búsqueda', 'travel-agency-platform'); ?></label>
                <span class="tap-sf-search-control">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input form="tap-search-filter-form" type="search" id="tap-search-keyword" name="keyword" value="<?php echo esc_attr($keyword); ?>" placeholder="<?php echo esc_attr__('Destino, servicio, actividad…', 'travel-agency-platform'); ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="tap-search-suggestions">
                </span>
                <div class="tap-hs-suggestions" id="tap-search-suggestions" hidden></div>
            </div>
            <button type="submit" form="tap-search-filter-form" class="tap-btn tap-btn-primary tap-sf-search-submit"><?php esc_html_e('Buscar', 'travel-agency-platform'); ?></button>
        </div>
        <div class="tap-search-recent" id="tap-search-recent" hidden>
            <span class="tap-search-recent-label"><?php esc_html_e('Búsquedas recientes:', 'travel-agency-platform'); ?></span>
            <div class="tap-search-recent-chips"></div>
            <button type="button" class="tap-search-recent-clear"><?php esc_html_e('Limpiar', 'travel-agency-platform'); ?></button>
        </div>
        <button type="button" class="tap-filter-mobile-toggle" data-tap-toggle="#tap-search-filters-wrap" aria-expanded="false" aria-controls="tap-search-filters-wrap">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
            <?php esc_html_e('Filtros', 'travel-agency-platform'); ?>
            <?php if ($active_count): ?><span class="tap-filter-mobile-count"><?php echo (int) $active_count; ?></span><?php endif; ?>
        </button>
        <div class="tap-search-filters-wrap" id="tap-search-filters-wrap">
        <form class="tap-search-filters" id="tap-search-filter-form" method="get" action="<?php echo esc_url($current_url); ?>">
            <div class="tap-filter-card-head">
                <h2 class="tap-filter-card-title">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                    <?php esc_html_e('Filtros', 'travel-agency-platform'); ?>
                </h2>
                <?php if ($has_filters): ?>
                    <a class="tap-filter-clear-link" href="<?php echo esc_url($current_url); ?>"><?php esc_html_e('Limpiar', 'travel-agency-platform'); ?></a>
                <?php endif; ?>
            </div>

            <input type="hidden" name="view" value="<?php echo esc_attr('list' === $view ? 'list' : 'grid'); ?>">

            <label class="tap-sf-field"><?php esc_html_e('Tipo', 'travel-agency-platform'); ?>
                <select name="type">
                    <?php foreach ($types as $val => $label): ?>
                        <option value="<?php echo esc_attr($val); ?>" <?php selected($type, $val); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div class="tap-sf-field tap-sf-field--wide">
                <span class="tap-field-label"><?php esc_html_e('Ubicación', 'travel-agency-platform'); ?></span>
                <?php echo TAP_Destinations::render_picker($location, 'location', true); ?>
            </div>

            <label class="tap-sf-field"><?php esc_html_e('Tipo de tour', 'travel-agency-platform'); ?>
                <select name="tour_type">
                    <option value=""><?php esc_html_e('Cualquiera', 'travel-agency-platform'); ?></option>
                    <?php
                    $tours = get_terms(['taxonomy' => 'tap_tour_type', 'hide_empty' => false, 'orderby' => 'name']);
                    if (!is_wp_error($tours)) {
                        foreach ($tours as $t) {
                            printf('<option value="%s" %s>%s</option>', esc_attr($t->slug), selected($tour_type, $t->slug, false), esc_html($t->name));
                        }
                    }
                    ?>
                </select>
            </label>

            <label class="tap-sf-field"><?php esc_html_e('Dificultad', 'travel-agency-platform'); ?>
                <select name="difficulty">
                    <option value=""><?php esc_html_e('Cualquiera', 'travel-agency-platform'); ?></option>
                    <?php
                    $diffs = get_terms(['taxonomy' => 'tap_tour_difficulty', 'hide_empty' => false, 'orderby' => 'name']);
                    if (!is_wp_error($diffs)) {
                        foreach ($diffs as $d) {
                            printf('<option value="%s" %s>%s</option>', esc_attr($d->slug), selected($difficulty, $d->slug, false), esc_html($d->name));
                        }
                    }
                    ?>
                </select>
            </label>

            <label class="tap-sf-field"><?php esc_html_e('Precio mín.', 'travel-agency-platform'); ?>
                <input type="number" name="min_price" min="0" step="0.01" value="<?php echo esc_attr($min_price !== null ? $min_price : ''); ?>" placeholder="0">
            </label>
            <label class="tap-sf-field"><?php esc_html_e('Precio máx.', 'travel-agency-platform'); ?>
                <input type="number" name="max_price" min="0" step="0.01" value="<?php echo esc_attr($max_price !== null ? $max_price : ''); ?>" placeholder="9999">
            </label>

            <label class="tap-sf-field"><?php esc_html_e('Llegada', 'travel-agency-platform'); ?>
                <input type="date" name="check_in" value="<?php echo esc_attr($check_in); ?>" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>">
            </label>
            <label class="tap-sf-field"><?php esc_html_e('Salida', 'travel-agency-platform'); ?>
                <input type="date" name="check_out" value="<?php echo esc_attr($check_out); ?>" min="<?php echo esc_attr(wp_date('Y-m-d', strtotime($check_in ? $check_in . ' +1 day' : '+1 day'))); ?>">
            </label>
            <label class="tap-sf-field"><?php esc_html_e('Huéspedes', 'travel-agency-platform'); ?>
                <select name="guests">
                    <option value=""><?php esc_html_e('Cualquiera', 'travel-agency-platform'); ?></option>
                    <?php foreach ([1, 2, 3, 4, 5, 6, 8, 10] as $g): ?>
                        <option value="<?php echo $g; ?>" <?php selected($guests, $g); ?>><?php echo $g; ?>+</option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div class="tap-filter-actions tap-sf-actions">
                <button type="submit" class="tap-btn tap-btn-primary tap-btn-block"><?php esc_html_e('Aplicar filtros', 'travel-agency-platform'); ?></button>
                <a class="tap-btn tap-btn-ghost tap-btn-block" href="<?php echo esc_url($current_url); ?>"><?php esc_html_e('Limpiar filtros', 'travel-agency-platform'); ?></a>
            </div>
        </form>
        </div>
        <?php
        return ob_get_clean();
    }

    protected static function render_result_card($post) {
        $type      = $post->post_type;
        $type_name = TAP_Post_Types::get_service_types()[$type] ?? ucfirst($type);
        $price_key = TAP_API::get_price_key($type);
        $price     = method_exists('TAP_API', 'display_price') ? TAP_API::display_price($post->ID, $type) : ($price_key ? floatval(get_post_meta($post->ID, $price_key, true)) : 0);
        $featured  = TAP_Promotions::is_featured($post->ID);
        $rating    = method_exists('TAP_API', 'get_rating_stats') ? TAP_API::get_rating_stats($type, $post->ID) : ['avg' => 0, 'count' => 0];
        $agency_id = method_exists('TAP_Post_Types', 'meta_prefix')
            ? (int) get_post_meta($post->ID, '_tap_' . TAP_Post_Types::meta_prefix($type) . '_agency_id', true)
            : 0;
        $agency_verified = $agency_id && '1' === (string) get_post_meta($agency_id, '_tap_agency_verified', true);
        $agency_name = $agency_id ? get_the_title($agency_id) : '';
        $city      = get_post_meta($post->ID, '_tap_' . (TAP_Promotions::prefix_for_type($type) ?: '') . '_city', true);
        $excerpt   = has_excerpt($post->ID) ? get_the_excerpt($post) : wp_trim_words(wp_strip_all_tags($post->post_content), 18);
        $permalink = get_permalink($post->ID);
        $suffix    = class_exists('TAP_Itinerary') ? (TAP_Itinerary::type_meta($type)['suffix'] ?? '') : '';
        ?>
        <article class="tap-service-card tap-sr-card">
            <a class="tap-sr-card-media" href="<?php echo esc_url($permalink); ?>" aria-hidden="true" tabindex="-1">
                <?php if (has_post_thumbnail($post->ID)): ?>
                    <?php echo get_the_post_thumbnail($post->ID, 'medium_large', ['loading' => 'lazy', 'decoding' => 'async', 'sizes' => '(max-width: 768px) 100vw, (max-width: 1200px) 50vw, 33vw']); ?>
                <?php else: ?>
                    <span class="tap-sr-card-placeholder" aria-hidden="true">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    </span>
                <?php endif; ?>
                <span class="tap-sr-card-badges">
                    <span class="tap-sr-card-badge"><?php echo esc_html($type_name); ?></span>
                    <?php if ($featured): ?>
                        <span class="tap-sr-card-badge tap-sr-card-badge--featured">★ <?php esc_html_e('Destacado', 'travel-agency-platform'); ?></span>
                    <?php endif; ?>
                </span>
                <?php if (function_exists('tap_fav_button')) { echo tap_fav_button($post->ID); } ?>
            </a>
            <div class="tap-service-card-body tap-sr-card-body">
                <div class="tap-sr-card-top">
                    <h3><a href="<?php echo esc_url($permalink); ?>"><?php echo esc_html($post->post_title); ?></a></h3>
                    <?php if (!empty($rating['count'])): ?>
                        <span class="tap-sr-card-score" title="<?php echo esc_attr(sprintf(__('Calificación %s de 5', 'travel-agency-platform'), number_format_i18n((float) $rating['avg'], 1))); ?>">★ <?php echo esc_html(number_format_i18n((float) $rating['avg'], 1)); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($city): ?>
                    <p class="tap-service-city">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <?php echo esc_html($city); ?>
                    </p>
                <?php endif; ?>
                <?php if (!empty($rating['count'])): ?>
                    <p class="tap-sr-card-rating-count"><?php echo esc_html(sprintf(_n('%d reseña', '%d reseñas', (int) $rating['count'], 'travel-agency-platform'), (int) $rating['count'])); ?></p>
                <?php endif; ?>
                <?php if ($agency_verified): ?>
                    <span class="tap-service-verified">&#10003; <?php esc_html_e('Agencia verificada', 'travel-agency-platform'); ?></span>
                <?php endif; ?>
                <?php if ('' !== $agency_name): ?>
                    <p class="tap-sr-card-agency"><?php esc_html_e('por', 'travel-agency-platform'); ?> <a href="<?php echo esc_url(get_permalink($agency_id)); ?>"><?php echo esc_html($agency_name); ?></a></p>
                <?php endif; ?>
                <p class="tap-service-excerpt"><?php echo esc_html($excerpt); ?></p>
                <div class="tap-sr-card-footer">
                    <div class="tap-sr-card-price">
                        <?php if ($price > 0): ?>
                            <span class="tap-sr-card-price-amount"><?php echo esc_html(TAP_Currency::fmt($price)); ?></span>
                            <?php if ('' !== $suffix): ?><small><?php echo esc_html($suffix); ?></small><?php endif; ?>
                        <?php else: ?>
                            <span class="tap-sr-card-price-consult"><?php esc_html_e('Consultar precio', 'travel-agency-platform'); ?></span>
                        <?php endif; ?>
                    </div>
                    <a href="<?php echo esc_url($permalink); ?>" class="tap-btn tap-btn-sm tap-btn-primary"><?php esc_html_e('Ver detalles', 'travel-agency-platform'); ?></a>
                </div>
            </div>
        </article>
        <?php
    }

    public static function services_list($atts) {
        $atts = shortcode_atts([
            'type'      => '',
            'limit'     => 12,
            'agency'    => '',
            'location'  => '',
            'featured'  => '',
            'columns'   => 3,
        ], $atts);

        $types = $atts['type'] ? (array) $atts['type'] : ['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'];
        $single_type = (count($types) === 1) ? $types[0] : '';

        // Destination archive filter: the unified ficha links to
        // "/tour/?destino=la-fortuna", and the archive grid is rendered by this
        // shortcode (not by the main query), so the filter has to be applied
        // here too. An explicit `location` attribute still wins.
        $destination = null;
        if (! $atts['location']) {
            $dest_slug   = sanitize_title(wp_unslash($_GET['destino'] ?? ''));
            $destination = $dest_slug ? get_term_by('slug', $dest_slug, 'tap_location') : null;
        }

        $archive_search = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));
        $paged = max(1, (int) (get_query_var('paged') ?: ($_GET['paged'] ?? 1)));

        $all_posts = [];
        $found_posts_total = 0;
        $max_pages_total = 0;
        foreach ($types as $pt) {
            $pt_args = [
                'post_type'                 => $pt,
                'posts_per_page'            => intval($atts['limit']),
                'post_status'               => 'publish',
                'no_found_rows'             => ($single_type === '') ? true : false,
                'tap_exclude_test_listings' => 1,
            ];
            if ($single_type !== '') {
                $pt_args['paged'] = $paged;
            }
            if ('' !== $archive_search) {
                $pt_args['s'] = $archive_search;
            }
            $active_key = class_exists('TAP_Promotions') ? (TAP_Promotions::keys_for_type($pt)['active_key'] ?? '') : '';
            if ('' !== $active_key) {
                if (!isset($pt_args['meta_query'])) { $pt_args['meta_query'] = []; }
                $pt_args['meta_query'][] = ['key' => $active_key, 'value' => '1'];
            }
            if ($atts['agency']) {
                $prefix = '_tap_' . TAP_Post_Types::meta_prefix($pt) . '_agency_id';
                if (!isset($pt_args['meta_query'])) { $pt_args['meta_query'] = []; }
                $pt_args['meta_query'][] = ['key' => $prefix, 'value' => intval($atts['agency'])];
            }
            if ($atts['location']) {
                $pt_args['tax_query'] = [
                    ['taxonomy' => 'tap_location', 'field' => 'term_id', 'terms' => intval($atts['location'])],
                ];
            } elseif ($destination instanceof WP_Term) {
                $pt_args['tax_query'] = [[
                    'taxonomy'         => 'tap_location',
                    'field'            => 'term_id',
                    'terms'            => (int) $destination->term_id,
                    'include_children' => true,
                ],];
            }
            if ($atts['featured'] === 'yes') {
                $prefix = '_tap_' . TAP_Post_Types::meta_prefix($pt);
                if (!isset($pt_args['meta_query'])) { $pt_args['meta_query'] = []; }
                $pt_args['meta_query'][] = ['key' => $prefix . '_is_featured', 'value' => '1'];
            }
            $pt_args = TAP_Approval::exclude_from_query($pt_args, [$pt]);

            $q = new WP_Query($pt_args);
            foreach ($q->posts as $p) {
                $all_posts[] = $p;
            }
            if ($single_type !== '') {
                $found_posts_total = (int) $q->found_posts;
                $max_pages_total = (int) $q->max_num_pages;
            }
        }

        if (empty($all_posts)) {
            return '<div class="tap-no-results" style="text-align:center;padding:var(--tap-space-8);color:var(--tap-neutral-500);"><p style="font-size:var(--tap-text-lg);margin:0 0 var(--tap-space-3);">' . __('No services found for these filters.', 'travel-agency-platform') . '</p><a class="tap-btn tap-btn-outline" href="' . esc_url(home_url('/destinos/')) . '">' . __('Explore destinations', 'travel-agency-platform') . '</a></div>';
        }

        ob_start();
        $tap_prev_post = $GLOBALS['post'] ?? null;
        $columns = max(1, min(6, (int) $atts['columns']));
        ?>
        <div class="tap-services-grid" style="display: grid; grid-template-columns: repeat(<?php echo (int) $columns; ?>, 1fr); gap: 24px;">
            <?php
            foreach ($all_posts as $post):
                setup_postdata($post);
                $GLOBALS['post'] = $post;
                $pt = $post->post_type;
                $prefix = '_tap_' . TAP_Post_Types::meta_prefix($pt);
                $gallery_raw = (string) get_post_meta($post->ID, $prefix . '_gallery', true);
                $card_imgs = [];
                if (has_post_thumbnail($post->ID)) {
                    $card_imgs[] = get_post_thumbnail_id($post->ID);
                }
                foreach (array_filter(array_map('absint', explode(',', $gallery_raw))) as $gid) {
                    if (!in_array($gid, $card_imgs, true)) {
                        $card_imgs[] = $gid;
                    }
                }
                $price_key = class_exists('TAP_API') ? TAP_API::get_price_key($pt) : null;
                $price = $price_key ? (float) get_post_meta($post->ID, $price_key, true) : 0;
                // A slot-based tour must advertise the cheapest bookable slot,
                // not the base meta price (seasonal overrides can be higher).
                if (in_array($pt, ['tap_tour', 'tap_experience'], true) && class_exists('TAP_Tour_Availability')) {
                    $slot_min = TAP_Tour_Availability::lowest_available_price($pt, (int) $post->ID);
                    // The bookable slot price is authoritative for slot-based
                    // services: the base meta may be stale in either direction.
                    if ($slot_min > 0) {
                        $price = $slot_min;
                    }
                }
                $price_label = $price > 0 ? 'desde ' . TAP_Currency::fmt0($price) : __('Consultar precio', 'travel-agency-platform');
                $is_featured = class_exists('TAP_Promotions') ? TAP_Promotions::is_featured((int) $post->ID) : false;
                $location_name = '';
                $terms_loc = get_the_terms($post->ID, 'tap_location');
                if (is_array($terms_loc) && $terms_loc) {
                    $location_name = $terms_loc[0]->name;
                } else {
                    $loc_meta = get_post_meta($post->ID, $prefix . '_city', true);
                    if ($loc_meta) { $location_name = (string) $loc_meta; }
                }
                $rating = ['avg' => 0, 'count' => 0];
                if (class_exists('TAP_API')) {
                    $r = TAP_API::get_rating_stats($pt, (int) $post->ID);
                    if (is_array($r)) { $rating = $r; }
                }
                $duration = '';
                $difficulty_label = '';
                if ($pt === 'tap_tour') {
                    $dur_txt = (string) get_post_meta($post->ID, '_tap_tour_duration', true);
                    $dur_days = (int) get_post_meta($post->ID, '_tap_tour_duration_days', true);
                    $dur_hours = (int) get_post_meta($post->ID, '_tap_tour_duration_hours', true);
                    if ($dur_txt !== '') { $duration = $dur_txt; }
                    elseif ($dur_days > 0 || $dur_hours > 0) {
                        $parts = [];
                        if ($dur_days > 0) { $parts[] = $dur_days . ' ' . ($dur_days === 1 ? __('día', 'travel-agency-platform') : __('días', 'travel-agency-platform')); }
                        if ($dur_hours > 0) { $parts[] = $dur_hours . 'h'; }
                        $duration = implode(' ', $parts);
                    }
                    $terms_diff = get_the_terms($post->ID, 'tap_tour_difficulty');
                    if (is_array($terms_diff) && $terms_diff) {
                        $difficulty_label = $terms_diff[0]->name;
                    }
                }
                ?>
                <div class="tap-card tap-service-card tap-tour-card">
                    <div class="tap-card-img-wrapper">
                        <?php if (!empty($card_imgs)): ?>
                            <div class="tap-card-carousel">
                                <div class="tap-card-carousel-track">
                                    <?php
                                    foreach ($card_imgs as $ci):
                                        $cu = wp_get_attachment_image_url($ci, 'large');
                                        if (!$cu) {
                                            continue;
                                        }
                                        ?>
                                        <a href="<?php the_permalink(); ?>" class="tap-card-carousel-slide" aria-label="<?php echo esc_attr(get_the_title()); ?>">
                                            <img src="<?php echo esc_url($cu); ?>" alt="" loading="lazy" decoding="async" style="width:100%;height:220px;object-fit:cover;display:block;">
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                                <?php if (count($card_imgs) > 1): ?>
                                    <span class="tap-card-carousel-count" style="position:absolute;bottom:8px;right:8px;background:rgba(0,0,0,0.6);color:#fff;padding:2px 8px;border-radius:12px;font-size:12px;"><?php echo (int) count($card_imgs); ?> 📷</span>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <a href="<?php the_permalink(); ?>" class="tap-card-img-link" aria-label="<?php echo esc_attr(get_the_title()); ?>">
                                <div class="tap-card-img" style="background:linear-gradient(135deg,var(--tap-neutral-200),var(--tap-neutral-300)); min-height:220px; display:flex; align-items:center; justify-content:center; color:var(--tap-neutral-400); font-size:3rem;">🗺️</div>
                            </a>
                        <?php endif; ?>
                        <?php if ($is_featured): ?>
                            <span class="tap-badge tap-badge-warning top-right" style="position:absolute;top:10px;right:10px;"><?php esc_html_e('Destacado', 'travel-agency-platform'); ?></span>
                        <?php endif; ?>
                        <?php if ($difficulty_label && $pt === 'tap_tour'): ?>
                            <span class="tap-badge" style="position:absolute;top:10px;left:10px;background:rgba(255,255,255,0.95);color:var(--tap-neutral-800);font-weight:600;"><?php echo esc_html($difficulty_label); ?></span>
                        <?php endif; ?>
                        <?php if ($price > 0): ?>
                            <div class="tap-card-price"><span class="tap-card-price-amount"><?php echo esc_html(TAP_Currency::fmt0($price)); ?></span> <span class="tap-card-price-label"><?php esc_html_e('desde', 'travel-agency-platform'); ?></span></div>
<?php else: ?>
                            <div class="tap-card-price"><span><?php echo esc_html($price_label); ?></span></div>
                        <?php endif; ?>
                    </div>
                    <div class="tap-card-body" style="padding:16px;">
                        <div class="tap-card-meta" style="font-size:13px;color:var(--tap-neutral-500);margin-bottom:8px;display:flex;flex-wrap:wrap;gap:6px;">
                            <?php if ($location_name): ?><span>📍 <?php echo esc_html($location_name); ?></span><?php endif; ?>
                            <?php if ($duration): ?><span>⏱ <?php echo esc_html($duration); ?></span><?php endif; ?>
                        </div>
                        <h3 class="tap-card-title" style="font-size:1.1rem;margin:0 0 8px;line-height:1.3;"><a href="<?php the_permalink(); ?>" style="color:inherit;text-decoration:none;"><?php echo esc_html(get_the_title()); ?></a></h3>
                        <?php if (!empty($rating['count'])): ?>
                            <div style="font-size:13px;color:var(--tap-neutral-600);margin-bottom:8px;">★ <?php echo esc_html(number_format((float) $rating['avg'], 1)); ?> <span style="color:var(--tap-neutral-400);">(<?php echo (int) $rating['count']; ?>)</span></div>
                        <?php endif; ?>
                        <p class="tap-card-text" style="color:var(--tap-neutral-600);font-size:14px;line-height:1.5;margin-bottom:12px;"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 16)); ?></p>
                        <a href="<?php the_permalink(); ?>" class="tap-btn tap-btn-outline tap-btn-block" style="width:100%;text-align:center;"><?php esc_html_e('Ver detalles', 'travel-agency-platform'); ?></a>
                    </div>
                </div>
                <?php
            endforeach;
            wp_reset_postdata();
            $GLOBALS['post'] = $tap_prev_post;
            ?>
        </div>
        <?php
        if ($single_type !== '' && $max_pages_total > 1) {
            $base = get_pagenum_link(1);
            $base = remove_query_arg('paged', $base);
            echo '<nav class="tap-pagination" style="margin-top:32px; display:flex; gap:8px; flex-wrap:wrap; justify-content:center;">';
            echo paginate_links([
                'base'      => add_query_arg('paged', '%#%', $base),
                'format'    => '',
                'current'   => $paged,
                'total'     => $max_pages_total,
                'prev_text' => '&laquo;',
                'next_text' => '&raquo;',
            ]);
            echo '</nav>';
        }
        ?>
        <?php
        return ob_get_clean();
    }

    public static function service_detail($atts) {
        $atts = shortcode_atts(['id' => 0], $atts);
        $post = get_post(intval($atts['id']));

        if (!$post) return '<p>' . __('Service not found.', 'travel-agency-platform') . '</p>';
        // Tanda C (C8): only published services are public; drafts/pending
        // remain visible to their editor (owner/agency admin) for preview.
        if ('publish' !== $post->post_status && !current_user_can('edit_post', $post->ID)) {
            return '<p>' . __('Service not found.', 'travel-agency-platform') . '</p>';
        }
        // Search and REST hide listings of unapproved agencies; the detail
        // shortcode must apply the same gate or pending/rejected listings leak.
        if (!current_user_can('edit_post', $post->ID)
            && !TAP_Approval::is_service_visible((int) $post->ID, $post->post_type)) {
            return '<p>' . __('Service not found.', 'travel-agency-platform') . '</p>';
        }

        $tap_prev_post = $GLOBALS['post'] ?? null;
        setup_postdata($post);
        $GLOBALS['post'] = $post;
        $type = $post->post_type;
        $prefix = '_tap_' . TAP_Post_Types::meta_prefix($type);

        ob_start();
        echo TAP_SEO::visible_breadcrumbs($post);
        ?>
        <div class="tap-service-detail">
            <?php
            $featured   = TAP_Promotions::is_featured($post->ID);
            $rating     = TAP_API::get_rating_stats($type, $post->ID);
            $agency_id  = (int) get_post_meta($post->ID, $prefix . '_agency_id', true);
            $agency     = $agency_id ? get_post($agency_id) : null;
            ?>
            <header class="tap-detail-header">
                <div class="tap-detail-titles">
                    <span class="tap-service-type"><?php echo esc_html(TAP_Post_Types::get_service_types()[$type] ?? ucfirst($type)); ?></span>
                    <?php if ($featured): ?>
                        <span class="tap-featured-badge">★ <?php esc_html_e('Destacado', 'travel-agency-platform'); ?></span>
                    <?php endif; ?>
                    <?php
                    $tr_title = class_exists('TAP_Translations') ? TAP_Translations::get($type, $post->ID, 'title') : null;
                    $tr_desc  = class_exists('TAP_Translations') ? TAP_Translations::get($type, $post->ID, 'description') : null;
                    ?>
                    <h1><?php echo esc_html($tr_title ?: get_the_title()); ?></h1>
                    <?php if ($rating['count'] > 0): ?>
                        <span class="tap-rating">
                            <?php echo esc_html(number_format($rating['avg'], 1)); ?> ★ <small><?php echo esc_html(sprintf(/* translators: %d: número de reseñas */ _n('(%d reseña)', '(%d reseñas)', (int) $rating['count'], 'travel-agency-platform'), (int) $rating['count'])); ?></small>
                        </span>
                    <?php endif; ?>
                    <?php if ($agency): ?>
                        <p class="tap-detail-agency"><?php esc_html_e('Operado por', 'travel-agency-platform'); ?> <a href="<?php echo esc_url(get_permalink($agency->ID)); ?>"><?php echo esc_html($agency->post_title); ?></a><?php if (get_post_meta($agency->ID, '_tap_agency_verified', true)): ?> <span class="tap-verified-badge" title="<?php esc_attr_e('Agencia verificada', 'travel-agency-platform'); ?>">✓</span><?php endif; ?></p>
                    <?php endif; ?>
                </div>
            </header>
            <?php if (has_post_thumbnail()): ?>
                <div class="tap-featured-image"><?php the_post_thumbnail('large', ['decoding' => 'async']); ?></div>
            <?php endif; ?>
            <?php
            $gallery_raw = (string) get_post_meta($post->ID, $prefix . '_gallery', true);
            $gallery_ids = array_filter(array_map('absint', explode(',', $gallery_raw)));
            if ($gallery_ids):
				?>
                <div class="tap-gallery" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:8px;margin:var(--tap-space-4) 0;">
                    <?php foreach ($gallery_ids as $gid): ?>
                        <?php
                        $gurl = wp_get_attachment_image_url($gid, 'medium');
						if (!$gurl) continue;
						?>
                        <a href="<?php echo esc_url(wp_get_attachment_url($gid)); ?>" target="_blank" rel="noopener">
                            <img src="<?php echo esc_url($gurl); ?>" alt="" loading="lazy" style="width:100%;height:140px;object-fit:cover;border-radius:var(--tap-radius);">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="tap-content"><?php echo $tr_desc ? wpautop(wp_kses_post($tr_desc)) : apply_filters('the_content', get_the_content()); ?></div>
            <div class="tap-meta-grid">
                <?php
                $price_fields = [
                    'tap_accommodation' => ['_tap_acc_price_per_night', __('Precio por noche', 'travel-agency-platform')],
                    'tap_tour' => ['_tap_tour_price_adult', __('Precio por adulto', 'travel-agency-platform')],
                    'tap_transport' => ['_tap_trans_price', __('Precio', 'travel-agency-platform')],
                    'tap_car_rental' => ['_tap_car_price_per_day', __('Precio por día', 'travel-agency-platform')],
                    'tap_boat' => ['_tap_boat_price_half', __('Precio medio día', 'travel-agency-platform')],
                    'tap_package' => ['_tap_pkg_price', __('Precio total', 'travel-agency-platform')],
                ];

                if (isset($price_fields[$type])) {
                    list($price_key, $price_label) = $price_fields[$type];
                    $price = method_exists('TAP_API', 'display_price')
                        ? TAP_API::display_price($post->ID, $type)
                        : get_post_meta($post->ID, $price_key, true);
                    if ($price) {
                        echo '<div class="tap-meta-item"><strong>' . esc_html($price_label) . ':</strong> <span class="tap-detail-price">' . esc_html(TAP_Currency::fmt(floatval($price))) . '</span></div>';
                    }
                }

                $exclude_keys = [$prefix . '_agency_id', $prefix . '_is_active', $price_key ?? '', $prefix . '_currency', $prefix . '_gallery'];
                $all_meta = get_post_meta($post->ID);

                foreach ($all_meta as $key => $values) {
                    if (strpos($key, $prefix) !== 0) continue;
                    if (in_array($key, $exclude_keys, true)) continue;

                    $label = str_replace([$prefix . '_', '_'], ['', ' '], $key);
                    $label = ucwords(trim($label));
                    $value = $values[0];

                    if ($value === '1') $value = __('Sí', 'travel-agency-platform');
                    elseif ($value === '0') $value = __('No', 'travel-agency-platform');

                    echo '<div class="tap-meta-item"><strong>' . esc_html($label) . ':</strong> ' . esc_html($value) . '</div>';
                }
                ?>
            </div>
            <?php
            // Reviews section
            global $wpdb;
            $reviews = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}tap_reviews WHERE service_type = %s AND service_id = %d AND is_approved = 1 ORDER BY created_at DESC LIMIT 20",
                $type, $post->ID
            ));
            if ($reviews):
				?>
                <section class="tap-reviews" style="margin-top:var(--tap-space-6);">
                    <h2><?php esc_html_e('Reseñas de viajeros', 'travel-agency-platform'); ?></h2>
                    <?php foreach ($reviews as $rv): ?>
                        <article class="tap-review" style="border:1px solid var(--tap-border);border-radius:var(--tap-radius-lg);padding:var(--tap-space-4);margin-bottom:var(--tap-space-3);">
                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                                <strong><?php echo esc_html(get_the_author_meta('display_name', $rv->user_id) ?: __('Viajero', 'travel-agency-platform')); ?></strong>
                                <?php if ($rv->is_verified): ?><span style="font-size:11px;color:var(--tap-primary-dark);font-weight:700;">✓ <?php esc_html_e('Verificado', 'travel-agency-platform'); ?></span><?php endif; ?>
                                <?php if (class_exists('TAP_Reviews')): foreach (TAP_Reviews::user_badges($rv->user_id) as $badge): ?>
                                    <span style="font-size:10px;padding:2px 6px;border-radius:999px;background:var(--tap-primary-bg);color:var(--tap-primary-dark);font-weight:700;"><?php echo esc_html($badge); ?></span>
										<?php
                                endforeach;
endif;
								?>
                                <span style="color:#d97706;font-weight:700;margin-left:auto;"><?php echo str_repeat('★', (int) $rv->rating); ?></span>
                            </div>
                            <?php if ($rv->title): ?><h4 style="margin:0 0 4px;"><?php echo esc_html($rv->title); ?></h4><?php endif; ?>
                            <p style="margin:0 0 8px;color:var(--tap-neutral-700);"><?php echo esc_html($rv->content); ?></p>
                            <?php
                            $imgs = array_filter(array_map('absint', explode(',', (string) $rv->images)));
                            if ($imgs):
								?>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <?php foreach ($imgs as $img_id): ?>
                                        <?php
                                        $iu = wp_get_attachment_image_url($img_id, 'thumbnail');
										if (!$iu) continue;
										?>
                                        <img src="<?php echo esc_url($iu); ?>" alt="" loading="lazy" style="width:64px;height:64px;object-fit:cover;border-radius:var(--tap-radius-md);">
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($rv->reply): ?>
                                <div style="margin-top:8px;padding:8px 12px;background:var(--tap-surface-muted);border-radius:var(--tap-radius-md);font-size:var(--tap-text-sm);">
                                    <strong><?php esc_html_e('Respuesta de la agencia:', 'travel-agency-platform'); ?></strong> <?php echo esc_html($rv->reply); ?>
                                </div>
                            <?php endif; ?>
                            <small style="color:var(--tap-neutral-400);"><?php echo esc_html($rv->created_at); ?></small>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <?php
            // Q&A section
            global $wpdb;
            $qas = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}tap_qa WHERE service_type = %s AND service_id = %d AND is_approved = 1 ORDER BY created_at DESC",
                $type, $post->ID
            ));
            ?>
            <section class="tap-qa" style="margin-top:var(--tap-space-6);">
                <h2><?php esc_html_e('Preguntas y respuestas', 'travel-agency-platform'); ?></h2>
                <?php if ($qas): ?>
                    <?php foreach ($qas as $qa): ?>
                        <div class="tap-qa-item" style="border:1px solid var(--tap-border);border-radius:var(--tap-radius-lg);padding:var(--tap-space-4);margin-bottom:var(--tap-space-3);">
                            <p style="margin:0 0 6px;font-weight:600;"><?php echo esc_html($qa->question); ?></p>
                            <?php if ($qa->answer): ?>
                                <p style="margin:0 0 6px;color:var(--tap-neutral-700);"><strong><?php esc_html_e('Respuesta:', 'travel-agency-platform'); ?></strong> <?php echo esc_html($qa->answer); ?></p>
                                <?php if (is_user_logged_in() && (current_user_can('manage_options') || TAP_Booking::get_agency_for_user(get_current_user_id()) === (int) get_post_meta($post->ID, '_tap_' . TAP_Post_Types::meta_prefix($type) . '_agency_id', true))): ?>
                                    <form class="tap-qa-answer-form" data-qid="<?php echo (int) $qa->id; ?>" style="margin-top:8px;">
                                        <textarea name="answer" rows="2" placeholder="<?php esc_attr_e('Responder…', 'travel-agency-platform'); ?>" style="width:100%;padding:6px;border:1px solid var(--tap-border);border-radius:var(--tap-radius-md);"></textarea>
                                        <button type="submit" class="tap-btn tap-btn-sm" style="margin-top:4px;"><?php esc_html_e('Responder', 'travel-agency-platform'); ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php elseif (is_user_logged_in() && (current_user_can('manage_options') || TAP_Booking::get_agency_for_user(get_current_user_id()) === (int) get_post_meta($post->ID, '_tap_' . TAP_Post_Types::meta_prefix($type) . '_agency_id', true))): ?>
                                <form class="tap-qa-answer-form" data-qid="<?php echo (int) $qa->id; ?>" style="margin-top:8px;">
                                    <textarea name="answer" rows="2" placeholder="<?php esc_attr_e('Responder…', 'travel-agency-platform'); ?>" style="width:100%;padding:6px;border:1px solid var(--tap-border);border-radius:var(--tap-radius-md);"></textarea>
                                    <button type="submit" class="tap-btn tap-btn-sm" style="margin-top:4px;"><?php esc_html_e('Responder', 'travel-agency-platform'); ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="tap-agency-meta"><?php esc_html_e('Aún no hay preguntas.', 'travel-agency-platform'); ?></p>
                <?php endif; ?>

                <?php if (is_user_logged_in()): ?>
                    <form id="tap-qa-ask" style="margin-top:var(--tap-space-3);">
                        <input type="hidden" name="service_type" value="<?php echo esc_attr($type); ?>">
                        <input type="hidden" name="service_id" value="<?php echo (int) $post->ID; ?>">
                        <input type="hidden" name="tap_hp" value="" aria-hidden="true" autocomplete="off" tabindex="-1">
                        <textarea name="question" rows="3" placeholder="<?php esc_attr_e('Haz una pregunta sobre este servicio…', 'travel-agency-platform'); ?>" style="width:100%;padding:8px;border:1px solid var(--tap-border);border-radius:var(--tap-radius-md);"></textarea>
                        <button type="submit" class="tap-btn tap-btn-sm tap-btn-primary" style="margin-top:6px;"><?php esc_html_e('Preguntar', 'travel-agency-platform'); ?></button>
                        <span class="tap-qa-msg" style="margin-left:8px;font-size:var(--tap-text-sm);"></span>
                    </form>
                <?php else: ?>
                    <p class="tap-agency-meta"><?php esc_html_e('Inicia sesión para preguntar.', 'travel-agency-platform'); ?></p>
                <?php endif; ?>
            </section>

            <script>
            (function(){
                var askForm = document.getElementById('tap-qa-ask');
                if (askForm) {
                    askForm.addEventListener('submit', function(e){
                        e.preventDefault();
                        var fd = new FormData(askForm);
                        fd.append('action', 'tap_submit_question');
                        fd.append('nonce', '<?php echo esc_js(wp_create_nonce('tap_nonce')); ?>');
                        fetch((window.tapDash && window.tapDash.ajax_url) || '/wp-admin/admin-ajax.php', {method:'POST', body:fd, credentials:'same-origin'})
                        .then(function(r){return r.json();})
                        .then(function(j){
                            var msg = askForm.querySelector('.tap-qa-msg');
                            if (msg) msg.textContent = (j && j.data && j.data.message) || '';
                            if (j && j.success) { askForm.reset(); setTimeout(function(){ location.reload(); }, 800); }
                        });
                    });
                }
                document.querySelectorAll('.tap-qa-answer-form').forEach(function(f){
                    f.addEventListener('submit', function(e){
                        e.preventDefault();
                        var fd = new FormData(f);
                        fd.append('action', 'tap_answer_question');
                        fd.append('question_id', f.dataset.qid);
                        fd.append('nonce', '<?php echo esc_js(wp_create_nonce('tap_nonce')); ?>');
                        fetch((window.tapDash && window.tapDash.ajax_url) || '/wp-admin/admin-ajax.php', {method:'POST', body:fd, credentials:'same-origin'})
                        .then(function(r){return r.json();})
                        .then(function(j){
                            if (j && j.success) { location.reload(); }
                            else { alert((j && j.data && j.data.message) || 'Error'); }
                        });
                    });
                });
            })();
            </script>

            <?php echo do_shortcode('[tap_booking_form service_type="' . esc_attr($type) . '" service_id="' . $post->ID . ']'); ?>
        </div>
        <?php
        wp_reset_postdata();
        $GLOBALS['post'] = $tap_prev_post;
        return ob_get_clean();
    }

    public static function agencies_list($atts) {
        $atts = shortcode_atts(['limit' => 24], $atts);

        $q        = isset($_GET['agency_q']) ? sanitize_text_field(wp_unslash($_GET['agency_q'])) : '';
        $city     = isset($_GET['agency_city']) ? sanitize_text_field(wp_unslash($_GET['agency_city'])) : '';
        $sort     = isset($_GET['agency_sort']) && in_array($_GET['agency_sort'], ['name', 'services'], true) ? $_GET['agency_sort'] : 'name';
        $paged    = max(1, isset($_GET['agency_page']) ? (int) $_GET['agency_page'] : 1);
        $max_limit = max(1, (int) apply_filters('tap_agencies_max_limit', 100));
        $per_page = max(1, min($max_limit, (int) $atts['limit']));

        $meta_query = [
            ['key' => '_tap_agency_verified', 'value' => '1'],
            ['key' => TAP_Approval::STATUS_META, 'value' => TAP_Approval::APPROVED],
            // Legacy agencies have no ACTIVE_META and are approved by default;
            // a strict `!= 0` join silently hid them from the directory.
            [
                'relation' => 'OR',
                ['key' => TAP_Approval::ACTIVE_META, 'compare' => 'NOT EXISTS'],
                ['key' => TAP_Approval::ACTIVE_META, 'value' => '0', 'compare' => '!='],
            ],
        ];
        if ('' !== $city) {
            $meta_query[] = ['key' => '_tap_agency_city', 'value' => $city];
        }

        $args = [
            'post_type'      => 'tap_agency',
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => $meta_query,
        ];
        if ('' !== $q) {
            $args['s'] = $q;
        }

        $cache_key = 'agencies_list_' . md5((string) wp_json_encode([
            'q'    => $q,
            'city' => $city,
            'sort' => $sort,
        ]));
        $cached = class_exists('TAP_API') ? TAP_API::cached_query_get($cache_key) : null;
        if (is_array($cached) && isset($cached['ids'], $cached['stats'])) {
            $ordered = array_map('intval', (array) $cached['ids']);
            $stats   = (array) $cached['stats'];
        } else {
            $ordered = get_posts($args);
            $stats   = self::agency_stats($ordered);
            if ('services' === $sort) {
                usort($ordered, static function ($a, $b) use ($stats) {
                    return ((int) ($stats[(int) $b]['total'] ?? 0)) <=> ((int) ($stats[(int) $a]['total'] ?? 0));
                });
            }
            if (class_exists('TAP_API')) {
                TAP_API::cached_query_set($cache_key, [
                    'ids'   => array_map('intval', (array) $ordered),
                    'stats' => $stats,
                ]);
            }
        }

        $total     = count($ordered);
        $max_pages = max(1, (int) ceil($total / $per_page));
        $paged     = min($paged, $max_pages);
        $page_ids  = array_slice($ordered, ($paged - 1) * $per_page, $per_page);
        $agencies  = $page_ids ? get_posts([
            'post_type'      => 'tap_agency',
            'post_status'    => 'publish',
            'post__in'       => $page_ids,
            'orderby'        => 'post__in',
            'posts_per_page' => count($page_ids),
        ]) : [];

        $cities_cached = class_exists('TAP_API') ? TAP_API::cached_query_get('agency_cities') : null;
        if (is_array($cities_cached)) {
            $cities = $cities_cached;
        } else {
            $cities = self::agency_cities();
            if (class_exists('TAP_API')) {
                TAP_API::cached_query_set('agency_cities', $cities);
            }
        }
        $ratings = self::agency_ratings($page_ids);
        $covers  = self::agency_cover_ids($page_ids);
        $base    = get_post_type_archive_link('tap_agency') ?: home_url('/destinos/');
        $active  = ('' !== $q || '' !== $city);

        ob_start();
        ?>
        <div class="tap-container">
            <section class="tap-agencies">
                <div class="tap-agencies-intro">
                    <div>
                        <p class="tap-agencies-eyebrow"><?php esc_html_e('Directorio verificado', 'travel-agency-platform'); ?></p>
                        <h2><?php esc_html_e('Encuentra tu agencia local', 'travel-agency-platform'); ?></h2>
                        <p class="tap-agencies-lead"><?php esc_html_e('Agencias y operadores aprobados por la plataforma. Compara sus servicios y contacta directamente.', 'travel-agency-platform'); ?></p>
                    </div>
                    <a class="tap-btn tap-btn-primary" href="<?php echo esc_url(home_url('/register/')); ?>"><?php esc_html_e('Publica tu agencia', 'travel-agency-platform'); ?></a>
                </div>

                <form class="tap-agencies-toolbar" method="get" action="<?php echo esc_url($base); ?>" role="search">
                    <?php if ('' !== $city): ?>
                        <input type="hidden" name="agency_city" value="<?php echo esc_attr($city); ?>">
                    <?php endif; ?>
                    <div class="tap-agencies-field">
                        <label class="tap-sr-only" for="tap-agency-q"><?php esc_html_e('Buscar agencias', 'travel-agency-platform'); ?></label>
                        <input type="search" id="tap-agency-q" name="agency_q" value="<?php echo esc_attr($q); ?>" placeholder="<?php esc_attr_e('Buscar por nombre…', 'travel-agency-platform'); ?>">
                    </div>
                    <div class="tap-agencies-field tap-agencies-field-sort">
                        <label class="tap-sr-only" for="tap-agency-sort"><?php esc_html_e('Ordenar por', 'travel-agency-platform'); ?></label>
                        <select id="tap-agency-sort" name="agency_sort">
                            <option value="name" <?php selected($sort, 'name'); ?>><?php esc_html_e('Nombre (A-Z)', 'travel-agency-platform'); ?></option>
                            <option value="services" <?php selected($sort, 'services'); ?>><?php esc_html_e('Más servicios', 'travel-agency-platform'); ?></option>
                        </select>
                    </div>
                    <button type="submit" class="tap-btn tap-btn-primary"><?php esc_html_e('Filtrar', 'travel-agency-platform'); ?></button>
                    <?php if ($active): ?>
                        <a class="tap-agencies-clear" href="<?php echo esc_url($base); ?>"><?php esc_html_e('Limpiar filtros', 'travel-agency-platform'); ?></a>
                    <?php endif; ?>
                </form>

                <?php if (!empty($cities)): ?>
                    <nav class="tap-agencies-chips" aria-label="<?php esc_attr_e('Filtrar por ubicación', 'travel-agency-platform'); ?>">
                        <a class="tap-agency-chip <?php echo '' === $city ? 'is-active' : ''; ?>" href="
                        <?php
                        echo esc_url(add_query_arg(array_filter([
                            'agency_q'    => $q,
                            'agency_sort' => 'name' === $sort ? '' : $sort,
                        ], static fn($v) => '' !== $v), $base));
						?>
                        " <?php echo '' === $city ? 'aria-current="true"' : ''; ?>><?php esc_html_e('Todas', 'travel-agency-platform'); ?></a>
                        <?php foreach ($cities as $c): ?>
                            <?php
                            $chip_url = add_query_arg(array_filter([
                                'agency_q'    => $q,
                                'agency_city' => $c,
                                'agency_sort' => 'name' === $sort ? '' : $sort,
                            ], static fn($v) => '' !== $v), $base);
                            $is_active = ($c === $city);
                            ?>
                            <a class="tap-agency-chip <?php echo $is_active ? 'is-active' : ''; ?>" href="<?php echo esc_url($chip_url); ?>" <?php echo $is_active ? 'aria-current="true"' : ''; ?>><?php echo esc_html($c); ?></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>

                <p class="tap-agencies-count">
                    <?php
                    printf(
                        /* translators: %d: number of agencies matching the filters */
                        esc_html(_n('%d agencia', '%d agencias', (int) $total, 'travel-agency-platform')),
                        (int) $total
                    );
                    ?>
                </p>

                <?php if ($agencies): ?>
                    <div class="tap-agencies-grid">
                        <?php foreach ($agencies as $agency): ?>
                            <?php
                            $agency_id = (int) $agency->ID;
                            $link      = get_permalink($agency_id);
                            $verified  = '1' === (string) get_post_meta($agency_id, '_tap_agency_verified', true);
                            $city_name = (string) get_post_meta($agency_id, '_tap_agency_city', true);
                            $country   = (string) get_post_meta($agency_id, '_tap_agency_country', true);
                            $location  = trim($city_name . ($city_name && $country ? ', ' : '') . $country);
                            $excerpt   = $agency->post_excerpt ?: wp_trim_words(wp_strip_all_tags($agency->post_content), 24);
                            $title     = wp_strip_all_tags($agency->post_title);
                            $initial   = function_exists('mb_substr') ? mb_substr($title, 0, 1) : substr($title, 0, 1);
                            $initial   = function_exists('mb_strtoupper') ? mb_strtoupper($initial) : strtoupper($initial);
                            $info      = $stats[$agency_id] ?? [];
                            $services  = (int) ($info['total'] ?? 0);
                            $types     = (array) ($info['types'] ?? []);
                            $rating    = $ratings[$agency_id] ?? null;
                            $cover_id  = (int) ($covers[$agency_id] ?? 0);
                            $cover_url = $cover_id ? get_the_post_thumbnail_url($cover_id, 'large') : '';
                            $variant   = 1 + ($agency_id % 5);
                            ?>
                            <article class="tap-agency-card">
                                <div class="tap-agency-card-media">
                                    <a class="tap-agency-card-cover<?php echo $cover_url ? '' : ' tap-agency-card-cover--g' . (int) $variant; ?>" href="<?php echo esc_url($link); ?>" tabindex="-1" aria-hidden="true">
                                        <?php if ($cover_url): ?>
                                            <img src="<?php echo esc_url($cover_url); ?>" alt="" loading="lazy" decoding="async">
                                        <?php endif; ?>
                                    </a>
                                    <a class="tap-agency-card-logo" href="<?php echo esc_url($link); ?>" tabindex="-1" aria-hidden="true">
                                        <?php if (has_post_thumbnail($agency_id)): ?>
                                            <?php echo get_the_post_thumbnail($agency_id, 'medium', ['loading' => 'lazy', 'decoding' => 'async']); ?>
                                        <?php else: ?>
                                            <span class="tap-agency-card-initial"><?php echo esc_html($initial); ?></span>
                                        <?php endif; ?>
                                    </a>
                                </div>
                                <div class="tap-agency-card-body">
                                    <div class="tap-agency-card-head">
                                        <h3><a href="<?php echo esc_url($link); ?>"><?php echo esc_html($agency->post_title); ?></a></h3>
                                        <?php if ($verified): ?>
                                            <span class="tap-agency-card-badge"><?php esc_html_e('Verificada', 'travel-agency-platform'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ('' !== $location || $rating): ?>
                                        <div class="tap-agency-card-subline">
                                            <?php if ('' !== $location): ?>
                                                <p class="tap-agency-card-location">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                                    <?php echo esc_html($location); ?>
                                                </p>
                                            <?php endif; ?>
                                            <?php if ($rating): ?>
                                                <span class="tap-agency-card-rating" aria-label="
                                                <?php
                                                echo esc_attr(sprintf(
                                                    /* translators: 1: average rating, 2: number of reviews */
                                                    __('Valoración media %1$s de 5 (%2$d reseñas)', 'travel-agency-platform'),
                                                    number_format_i18n((float) $rating['avg'], 1),
                                                    (int) $rating['count']
                                                ));
												?>
                                                ">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26"/></svg>
                                                    <?php echo esc_html(number_format_i18n((float) $rating['avg'], 1)); ?>
                                                    <span>(<?php echo (int) $rating['count']; ?>)</span>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($excerpt): ?>
                                        <p class="tap-agency-card-excerpt"><?php echo esc_html($excerpt); ?></p>
                                    <?php endif; ?>
                                    <?php if ($types): ?>
                                        <ul class="tap-agency-card-types" aria-label="<?php esc_attr_e('Tipos de servicio', 'travel-agency-platform'); ?>">
                                            <?php foreach ($types as $type => $count): ?>
                                                <?php
                                                $type_labels = TAP_Post_Types::get_service_types();
                                                $type_label  = $type_labels[$type] ?? $type;
                                                ?>
                                                <li title="<?php echo esc_attr($type_label . ': ' . (int) $count); ?>" aria-label="<?php echo esc_attr($type_label . ': ' . (int) $count); ?>">
                                                    <?php echo self::service_type_icon($type); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?>
                                                    <span><?php echo (int) $count; ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                    <?php if ($services > 0): ?>
                                        <p class="tap-agency-card-meta">
                                            <?php
                                            printf(
                                                /* translators: %d: number of published services */
                                                esc_html(_n('%d servicio publicado', '%d servicios publicados', $services, 'travel-agency-platform')),
                                                $services
                                            );
                                            ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <a class="tap-agency-card-cta" href="<?php echo esc_url($link); ?>">
                                    <?php esc_html_e('Ver perfil', 'travel-agency-platform'); ?>
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                                </a>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($max_pages > 1): ?>
                        <nav class="tap-agencies-pagination" aria-label="<?php esc_attr_e('Paginación de agencias', 'travel-agency-platform'); ?>">
                            <?php
                            $base_url = add_query_arg(array_filter([
                                'agency_q'    => $q,
                                'agency_city' => $city,
                                'agency_sort' => 'name' === $sort ? '' : $sort,
                            ], static fn($v) => '' !== $v), $base);
                            $base_url .= (false === strpos($base_url, '?') ? '?' : '&') . 'agency_page=%#%';
                            $links = paginate_links([
                                'base'      => $base_url,
                                'format'    => '',
                                'current'   => $paged,
                                'total'     => $max_pages,
                                'mid_size'  => 1,
                                'end_size'  => 1,
                                'prev_text' => __('‹ Anterior', 'travel-agency-platform'),
                                'next_text' => __('Siguiente ›', 'travel-agency-platform'),
                                'type'      => 'array',
                            ]);
                            if ($links) {
                                echo '<ul>';
                                foreach ($links as $link_html) {
                                    echo '<li>' . $link_html . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- paginate_links markup.
                                }
                                echo '</ul>';
                            }
                            ?>
                        </nav>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="tap-agencies-empty">
                        <h3><?php esc_html_e('No encontramos agencias', 'travel-agency-platform'); ?></h3>
                        <p><?php esc_html_e('Prueba con otra búsqueda o ubicación.', 'travel-agency-platform'); ?></p>
                        <?php if (!empty($cities)): ?>
                            <div class="tap-agencies-chips tap-agencies-chips--suggest">
                                <?php foreach (array_slice($cities, 0, 6) as $c): ?>
                                    <a class="tap-agency-chip" href="<?php echo esc_url(add_query_arg('agency_city', $c, $base)); ?>"><?php echo esc_html($c); ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($active): ?>
                            <a class="tap-btn tap-btn-outline" href="<?php echo esc_url($base); ?>"><?php esc_html_e('Ver todas las agencias', 'travel-agency-platform'); ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <aside class="tap-agencies-join">
                    <div>
                        <h2><?php esc_html_e('¿Tienes una agencia?', 'travel-agency-platform'); ?></h2>
                        <p><?php esc_html_e('Crea tu perfil, publica tus servicios y recibe reservas de viajeros de todo el mundo.', 'travel-agency-platform'); ?></p>
                    </div>
                    <a class="tap-btn tap-btn-primary" href="<?php echo esc_url(home_url('/register/')); ?>"><?php esc_html_e('Crear mi perfil de agencia', 'travel-agency-platform'); ?></a>
                </aside>
            </section>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Inline icon for each service family, used on the directory cards.
     */
    /** Inline SVG glyph per service type (map items without a photo). */
    public static function service_type_icon($type) {
        $icons = [
            'tap_accommodation' => '<path d="M3 21v-9a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v9"/><path d="M6 10V7a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v3"/><path d="M3 17h18"/>',
            'tap_tour'          => '<circle cx="12" cy="12" r="9"/><polygon points="15.5 8.5 13.5 13.5 8.5 15.5 10.5 10.5"/>',
            'tap_transport'     => '<rect x="3" y="5" width="18" height="12" rx="2"/><path d="M3 11h18"/><circle cx="7.5" cy="19" r="1.5"/><circle cx="16.5" cy="19" r="1.5"/>',
            'tap_car_rental'    => '<path d="M5 16l1.6-5A2 2 0 0 1 8.5 9.5h7a2 2 0 0 1 1.9 1.5L19 16"/><rect x="4" y="16" width="16" height="3" rx="1"/><circle cx="7.5" cy="19.5" r="1"/><circle cx="16.5" cy="19.5" r="1"/>',
            'tap_boat'          => '<path d="M3 18h18l-2.5 3H5.5z"/><path d="M12 3v11"/><path d="M12 5l7 8H12"/>',
            'tap_package'       => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>',
        ];
        $svg = $icons[$type] ?? '<circle cx="12" cy="12" r="9"/>';
        return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg . '</svg>';
    }

    /**
     * Distinct, non-empty cities of visible agencies for the location filter.
     */
    private static function agency_cities() {
        global $wpdb;
        return (array) $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT pm.meta_value
               FROM {$wpdb->postmeta} pm
               JOIN {$wpdb->posts} p ON p.ID = pm.post_id
              WHERE pm.meta_key = '_tap_agency_city'
                AND pm.meta_value <> ''
                AND p.post_type = 'tap_agency'
                AND p.post_status = 'publish'
                AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} v WHERE v.post_id = p.ID AND v.meta_key = '_tap_agency_verified' AND v.meta_value = '1')
                AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} s WHERE s.post_id = p.ID AND s.meta_key = %s AND s.meta_value = %s)
                AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} a WHERE a.post_id = p.ID AND a.meta_key = %s AND a.meta_value = '0')
              ORDER BY pm.meta_value ASC",
            TAP_Approval::STATUS_META,
            TAP_Approval::APPROVED,
            TAP_Approval::ACTIVE_META
        ));
    }

    /**
     * Published service count and per-type breakdown per agency POST id, in
     * one indexed query.
     */
    private static function agency_stats($agency_ids) {
        global $wpdb;
        $agency_ids = array_values(array_filter(array_map('intval', (array) $agency_ids)));
        if (empty($agency_ids)) {
            return [];
        }
        $keys = [];
        foreach (['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'] as $type) {
            $key = TAP_Post_Types::agency_meta_key($type);
            if ($key) {
                $keys[$key] = $type;
            }
        }
        if (empty($keys)) {
            return [];
        }
        $in_ids  = implode(',', $agency_ids);
        $in_keys = "'" . implode("','", array_map('esc_sql', array_keys($keys))) . "'";
        $rows    = $wpdb->get_results(
            "SELECT pm.meta_key, pm.meta_value AS agency_id, COUNT(*) AS total
               FROM {$wpdb->postmeta} pm
               JOIN {$wpdb->posts} p ON p.ID = pm.post_id
              WHERE pm.meta_key IN ({$in_keys})
                AND pm.meta_value IN ({$in_ids})
                AND p.post_status = 'publish'
              GROUP BY pm.meta_key, pm.meta_value"
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $aid  = (int) $row->agency_id;
            $type = $keys[$row->meta_key] ?? '';
            if (!$type) {
                continue;
            }
            $out[$aid]['types'][$type] = (int) $row->total;
            $out[$aid]['total']        = (int) ($out[$aid]['total'] ?? 0) + (int) $row->total;
        }
        return $out;
    }

    /**
     * Approved-review average and count per agency, joined through the
     * listing ownership meta of each review's service type.
     */
    private static function agency_ratings($agency_ids) {
        global $wpdb;
        $agency_ids = array_values(array_filter(array_map('intval', (array) $agency_ids)));
        if (empty($agency_ids)) {
            return [];
        }
        $cases = [];
        foreach (['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'] as $type) {
            $key = TAP_Post_Types::agency_meta_key($type);
            if ($key) {
                $cases[] = $wpdb->prepare('WHEN %s THEN %s', $type, $key);
            }
        }
        if (empty($cases)) {
            return [];
        }
        $in_ids = implode(',', $agency_ids);
        $rows   = $wpdb->get_results(
            "SELECT pm.meta_value AS agency_id, AVG(r.rating) AS avg_rating, COUNT(*) AS reviews
               FROM {$wpdb->prefix}tap_reviews r
               JOIN {$wpdb->postmeta} pm
                 ON pm.post_id = r.service_id
                AND pm.meta_key = CASE r.service_type " . implode(' ', $cases) . " ELSE '' END
              WHERE r.is_approved = 1
                AND pm.meta_value IN ({$in_ids})
              GROUP BY pm.meta_value"
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $out[(int) $row->agency_id] = [
                'avg'   => (float) $row->avg_rating,
                'count' => (int) $row->reviews,
            ];
        }
        return $out;
    }

    /**
     * Most recent service with a thumbnail per agency, used as the card cover.
     */
    private static function agency_cover_ids($agency_ids) {
        global $wpdb;
        $agency_ids = array_values(array_filter(array_map('intval', (array) $agency_ids)));
        if (empty($agency_ids)) {
            return [];
        }
        $keys = [];
        foreach (['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'] as $type) {
            $key = TAP_Post_Types::agency_meta_key($type);
            if ($key) {
                $keys[] = $key;
            }
        }
        if (empty($keys)) {
            return [];
        }
        $in_ids  = implode(',', $agency_ids);
        $in_keys = "'" . implode("','", array_map('esc_sql', $keys)) . "'";
        $rows    = $wpdb->get_results(
            "SELECT pm.meta_value AS agency_id, p.ID
               FROM {$wpdb->postmeta} pm
               JOIN {$wpdb->posts} p ON p.ID = pm.post_id
              WHERE pm.meta_key IN ({$in_keys})
                AND pm.meta_value IN ({$in_ids})
                AND p.post_status = 'publish'
                AND EXISTS (
                    SELECT 1 FROM {$wpdb->postmeta} th
                     WHERE th.post_id = p.ID AND th.meta_key = '_thumbnail_id' AND th.meta_value <> ''
                )
              ORDER BY p.post_date DESC"
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $aid = (int) $row->agency_id;
            if (!isset($out[$aid])) {
                $out[$aid] = (int) $row->ID;
            }
        }
        return $out;
    }

    /**
     * Interactive map of protected destinations and bookable services.
     *
     * Renders a Leaflet map (OpenStreetMap tiles, no API key) with two layers:
     * educational spots (`tap_spot`) and bookable services (accommodations,
     * tours, packages...). A layer switch toggles between "Todo", "Destinos" and
     * "Servicios"; the side panel lists the matching cards and opens a detail
     * panel on click. Every destination is editable from wp-admin through the
     * `tap_spot` CPT; services come from the regular service post types.
     */
    public static function destinations_map($atts) {
        $atts = shortcode_atts([
            'type'  => '',
            'limit' => 0,
            'height' => 720,
        ], $atts);

        $active_type = isset($_GET['spot_type']) ? sanitize_title(wp_unslash($_GET['spot_type'])) : '';
        if ('' === $active_type && '' !== $atts['type']) {
            $active_type = sanitize_title($atts['type']);
        }

        // The full destination set is embedded so the type chips can filter
        // instantly on the client (no reload, shareable URL). The initial
        // ?spot_type= is applied by destinations-map.js on boot.
        $query_args = [];
        if ((int) $atts['limit'] > 0) {
            $query_args['posts_per_page'] = (int) $atts['limit'];
        }
        $spots = TAP_Destination_Spots::map_data($query_args);
        $types = TAP_Destination_Spots::used_types();

        $services      = TAP_Destination_Spots::services_map_data();
        $service_types = self::service_types_summary($services);

        $center = TAP_Destination_Spots::default_center();
        $height = max(320, (int) $atts['height']);
        $base   = get_permalink() ?: home_url('/destinos/');
        $total  = count($spots);
        $total_services = count($services);

        // Leaflet CSS is enqueued early in enqueue_public_assets(); scripts
        // can stay here since wp_footer() has not printed yet.
        wp_enqueue_script('tap-leaflet', TAP_PLUGIN_URL . 'assets/leaflet/leaflet.js', [], '1.9.4', true);
        wp_enqueue_script('tap-leaflet-cluster', TAP_PLUGIN_URL . 'assets/leaflet/leaflet.markercluster.js', ['tap-leaflet'], '1.5.3', true);
        wp_enqueue_script('tap-destinations-map', TAP_PLUGIN_URL . 'assets/js/destinations-map.js', ['jquery', 'tap-leaflet', 'tap-leaflet-cluster'], TAP_VERSION, true);
        wp_localize_script('tap-destinations-map', 'tapDestsMap', [
            'pluginUrl' => TAP_PLUGIN_URL,
            'homeUrl'   => home_url('/'),
            'i18n'      => [
                'all'      => __('Todos', 'travel-agency-platform'),
                'result'   => __('%d lugar', 'travel-agency-platform'), // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
                'results'  => __('%d lugares', 'travel-agency-platform'), // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
                'noResults' => __('No hay lugares para este filtro.', 'travel-agency-platform'),
                'schedule' => __('Horario', 'travel-agency-platform'),
                'fee'      => __('Tarifa', 'travel-agency-platform'),
                'area'     => __('Extensión', 'travel-agency-platform'),
                'created'  => __('Año de creación', 'travel-agency-platform'),
                'accessibility' => __('Accesibilidad', 'travel-agency-platform'),
                'interest' => __('Datos de interés', 'travel-agency-platform'),
                'visit'    => __('Ver ficha completa', 'travel-agency-platform'),
                'ecosystem' => __('Ecosistema', 'travel-agency-platform'),
                'bestSeason' => __('Mejor época', 'travel-agency-platform'),
                'biodiversity' => __('Biodiversidad', 'travel-agency-platform'),
                'activities' => __('Actividades recomendadas', 'travel-agency-platform'),
                'tips'     => __('Consejos para el visitante', 'travel-agency-platform'),
                'conservation' => __('Conservación', 'travel-agency-platform'),
                'practical' => __('Ficha práctica', 'travel-agency-platform'),
                'approx'   => __('Ubicación aproximada según su destino.', 'travel-agency-platform'),
                'viewService' => __('Ver servicio', 'travel-agency-platform'),
                'details'  => __('Ver detalles', 'travel-agency-platform'),
                'selectPrompt' => __('Selecciona un punto en el mapa para ver su ficha.', 'travel-agency-platform'),
                'book'     => __('Reservar / Cotizar', 'travel-agency-platform'),
                'servicesHere' => __('Ver servicios en este destino', 'travel-agency-platform'),
                'addItin'  => __('Agregar al itinerario', 'travel-agency-platform'),
                'addedItin' => __('En el itinerario ✓', 'travel-agency-platform'),
                'removedItin' => __('Quitado del itinerario', 'travel-agency-platform'),
                'share'    => __('Copiar enlace de esta vista', 'travel-agency-platform'),
                'copied'   => __('Enlace copiado ✓', 'travel-agency-platform'),
                'copyFail' => __('No se pudo copiar el enlace', 'travel-agency-platform'),
                'sheetOpen' => __('Ocultar lista', 'travel-agency-platform'),
                'sheetClosed' => __('Mostrar lista', 'travel-agency-platform'),
                'emptySearch' => __('Sin resultados para esa búsqueda.', 'travel-agency-platform'),
                'officialSource' => __('Fuente oficial de los datos', 'travel-agency-platform'),
            ],
        ]);

        ob_start();
        ?>
        <div class="tap-container">
            <section class="tap-destmap" data-center="<?php echo esc_attr($center['lat'] . ',' . $center['lng']); ?>" data-zoom="<?php echo esc_attr($center['zoom']); ?>">
                <header class="tap-destmap-intro">
                    <p class="tap-destmap-eyebrow"><?php esc_html_e('Mapa interactivo', 'travel-agency-platform'); ?></p>
                    <h1 class="tap-destmap-title"><?php esc_html_e('Destinos y servicios en un solo mapa', 'travel-agency-platform'); ?></h1>
                    <p class="tap-destmap-lead"><?php esc_html_e('Explora parques, reservas y sitios protegidos de Costa Rica junto con los alojamientos, tours y paquetes que puedes reservar. Cambia de capa para ver solo destinos, solo servicios o todo.', 'travel-agency-platform'); ?></p>
                </header>

                <div class="tap-destmap-toolbar">
                    <div class="tap-destmap-layers" role="group" aria-label="<?php esc_attr_e('Capas del mapa', 'travel-agency-platform'); ?>">
                        <button type="button" class="tap-destmap-layer is-active" data-layer="all" aria-pressed="true"><?php esc_html_e('Todo', 'travel-agency-platform'); ?></button>
                        <button type="button" class="tap-destmap-layer" data-layer="spots" aria-pressed="false">
                            <?php esc_html_e('Destinos', 'travel-agency-platform'); ?>
                            <span class="tap-destmap-layer-count"><?php echo (int) $total; ?></span>
                        </button>
                        <button type="button" class="tap-destmap-layer" data-layer="services" aria-pressed="false">
                            <?php esc_html_e('Servicios', 'travel-agency-platform'); ?>
                            <span class="tap-destmap-layer-count"><?php echo (int) $total_services; ?></span>
                        </button>
                    </div>
                    <button type="button" class="tap-destmap-share" data-role="share" aria-label="<?php esc_attr_e('Compartir vista', 'travel-agency-platform'); ?>" title="<?php esc_attr_e('Compartir vista', 'travel-agency-platform'); ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.6" y1="10.5" x2="15.4" y2="6.5"/><line x1="8.6" y1="13.5" x2="15.4" y2="17.5"/></svg>
                        <span class="tap-destmap-share-label"><?php esc_html_e('Compartir vista', 'travel-agency-platform'); ?></span>
                    </button>

                    <?php if (!empty($types)): ?>
                        <nav class="tap-destmap-filters tap-destmap-filters--spots" aria-label="<?php esc_attr_e('Filtrar por tipo de destino', 'travel-agency-platform'); ?>">
                            <a class="tap-destmap-chip<?php echo '' === $active_type ? ' is-active' : ''; ?>" href="<?php echo esc_url($base); ?>" data-spot-type="" <?php echo '' === $active_type ? 'aria-current="true"' : 'aria-current="false"'; ?>>
                                <?php esc_html_e('Todos', 'travel-agency-platform'); ?>
                                <span class="tap-destmap-chip-count"><?php echo (int) $total; ?></span>
                            </a>
                            <?php foreach ($types as $type): ?>
                                <?php
                                $is_active = ($type['slug'] === $active_type);
                                $url       = $is_active ? $base : add_query_arg('spot_type', $type['slug'], $base);
                                ?>
                                <a class="tap-destmap-chip <?php echo $is_active ? 'is-active' : ''; ?>" href="<?php echo esc_url($url); ?>" data-spot-type="<?php echo esc_attr($type['slug']); ?>" aria-current="<?php echo $is_active ? 'true' : 'false'; ?>">
                                    <?php echo esc_html($type['name']); ?>
                                    <span class="tap-destmap-chip-count"><?php echo (int) $type['count']; ?></span>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>

                    <?php if (!empty($service_types)): ?>
                        <nav class="tap-destmap-filters tap-destmap-filters--services" hidden aria-label="<?php esc_attr_e('Filtrar por tipo de servicio', 'travel-agency-platform'); ?>">
                            <button type="button" class="tap-destmap-chip tap-destmap-chip--service is-active" data-service-type="" aria-current="true">
                                <?php esc_html_e('Todos', 'travel-agency-platform'); ?>
                                <span class="tap-destmap-chip-count"><?php echo (int) $total_services; ?></span>
                            </button>
                            <?php foreach ($service_types as $stype): ?>
                                <button type="button" class="tap-destmap-chip tap-destmap-chip--service" data-service-type="<?php echo esc_attr($stype['slug']); ?>" aria-current="false">
                                    <?php echo esc_html($stype['name']); ?>
                                    <span class="tap-destmap-chip-count"><?php echo (int) $stype['count']; ?></span>
                                </button>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>
                </div>

                <div class="tap-destmap-layout">
                    <div class="tap-destmap-canvas">
                        <div class="tap-destmap-skeleton" id="tap-destmap-skeleton" aria-hidden="true"></div>
                        <div id="tap-destmap" class="tap-destmap-map" style="height:<?php echo esc_attr($height); ?>px" role="region" aria-label="<?php esc_attr_e('Mapa de destinos y servicios', 'travel-agency-platform'); ?>"></div>
                        <?php
                        // JSON in <script type="application/json"> instead of a hidden
                        // input: not executable, and no esc_attr() entity bloat.
                        $destmap_payload = static function ($rows) {
                            $clean = [];
                            foreach ((array) $rows as $row) {
                                $clean[] = array_filter((array) $row, static function ($value) {
                                    return $value !== '' && $value !== null && $value !== [];
                                });
                            }
                            return wp_json_encode($clean, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE);
                        };
                        ?>
                        <script type="application/json" id="tap-destmap-data"><?php echo $destmap_payload($spots); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON_HEX_TAG escapes HTML delimiters. ?></script>
                        <script type="application/json" id="tap-destmap-services"><?php echo $destmap_payload($services); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON_HEX_TAG escapes HTML delimiters. ?></script>
                        <div class="tap-destmap-legend">
                            <span class="tap-destmap-legend-item"><span class="tap-destmap-pin tap-destmap-pin--spot" aria-hidden="true"></span><?php esc_html_e('Destino protegido', 'travel-agency-platform'); ?></span>
                            <span class="tap-destmap-legend-item"><span class="tap-destmap-pin tap-destmap-pin--service" aria-hidden="true"></span><?php esc_html_e('Servicio reservable', 'travel-agency-platform'); ?></span>
                        </div>
                    </div>

                    <aside class="tap-destmap-panel" aria-label="<?php esc_attr_e('Listado de destinos y servicios', 'travel-agency-platform'); ?>">
                        <button type="button" class="tap-destmap-sheet-toggle" data-role="sheet-toggle" aria-expanded="true" aria-controls="tap-destmap-panel-body">
                            <span class="tap-destmap-sheet-handle" aria-hidden="true"></span>
                            <span data-role="sheet-toggle-label"><?php esc_html_e('Ocultar lista', 'travel-agency-platform'); ?></span>
                        </button>
                        <div class="tap-destmap-panel-body" id="tap-destmap-panel-body" aria-live="polite">
                        <div class="tap-destmap-panel-search">
                            <input type="search" id="tap-destmap-search" placeholder="<?php esc_attr_e('Buscar destino o servicio…', 'travel-agency-platform'); ?>" aria-label="<?php esc_attr_e('Buscar', 'travel-agency-platform'); ?>">
                        </div>
                        <div class="tap-destmap-panel-head">
                            <div class="tap-destmap-tabs" role="tablist">
                                <button type="button" class="tap-destmap-tab is-active" id="tap-destmap-tab-spots" role="tab" data-tab="spots" aria-controls="tap-destmap-list" aria-selected="true">
                                    <?php esc_html_e('Destinos', 'travel-agency-platform'); ?>
                                    <span class="tap-destmap-tab-count"><?php echo (int) $total; ?></span>
                                </button>
                                <button type="button" class="tap-destmap-tab" id="tap-destmap-tab-services" role="tab" data-tab="services" aria-controls="tap-destmap-service-list" aria-selected="false">
                                    <?php esc_html_e('Servicios', 'travel-agency-platform'); ?>
                                    <span class="tap-destmap-tab-count"><?php echo (int) $total_services; ?></span>
                                </button>
                            </div>
                            <span class="tap-destmap-count" id="tap-destmap-count" aria-live="polite">
                            <?php
                            printf(
                                /* translators: %d: number of places */
                                esc_html(_n('%d lugar', '%d lugares', $total + $total_services, 'travel-agency-platform')),
                                (int) ($total + $total_services)
                            );
                            ?>
                            </span>
                        </div>

                        <ul class="tap-destmap-list" id="tap-destmap-list" role="tabpanel" aria-labelledby="tap-destmap-tab-spots">
                            <?php foreach ($spots as $spot): ?>
                                <li class="tap-destmap-item" data-spot-id="<?php echo (int) $spot['id']; ?>" data-item-id="<?php echo (int) $spot['id']; ?>" data-item-kind="spot">
                                    <button type="button" class="tap-destmap-item-btn" aria-expanded="false" aria-controls="tap-destmap-detail">
                                        <span class="tap-destmap-item-thumb">
                                            <?php if ($spot['img']): ?>
                                                <img src="<?php echo esc_url(!empty($spot['thumb']) ? $spot['thumb'] : $spot['img']); ?>" alt="" width="48" height="48" loading="lazy" decoding="async">
                                            <?php else: ?>
                                                <span class="tap-destmap-item-thumb-icon" aria-hidden="true"><?php echo self::spot_type_icon($spot['type']); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="tap-destmap-item-text">
                                            <span class="tap-destmap-item-title"><?php echo esc_html($spot['title']); ?></span>
                                            <span class="tap-destmap-item-meta">
                                                <?php if ($spot['typeName']): ?><span class="tap-destmap-item-type"><?php echo esc_html($spot['typeName']); ?></span><?php endif; ?>
                                                <?php if ($spot['province']): ?><span class="tap-destmap-item-province"><?php echo esc_html($spot['province']); ?></span><?php endif; ?>
                                            </span>
                                        </span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <ul class="tap-destmap-list tap-destmap-list--services" id="tap-destmap-service-list" role="tabpanel" aria-labelledby="tap-destmap-tab-services" hidden>
                            <?php foreach ($services as $service): ?>
                                <li class="tap-destmap-item tap-destmap-item--service" data-item-id="<?php echo (int) $service['id']; ?>" data-item-kind="service" data-service-type="<?php echo esc_attr($service['type']); ?>">
                                    <button type="button" class="tap-destmap-item-btn" aria-expanded="false" aria-controls="tap-destmap-detail">
                                        <span class="tap-destmap-item-thumb">
                                            <?php if ($service['img']): ?>
                                                <img src="<?php echo esc_url(!empty($service['thumb']) ? $service['thumb'] : $service['img']); ?>" alt="" width="48" height="48" loading="lazy" decoding="async">
                                            <?php else: ?>
                                                <span class="tap-destmap-item-thumb-icon tap-destmap-item-thumb-icon--service" aria-hidden="true"><?php echo self::service_type_icon($service['type']); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="tap-destmap-item-text">
                                            <span class="tap-destmap-item-title"><?php echo esc_html($service['title']); ?></span>
                                            <span class="tap-destmap-item-meta">
                                                <span class="tap-destmap-item-type"><?php echo esc_html($service['typeName']); ?></span>
                                                <?php if ($service['city']): ?><span class="tap-destmap-item-province"><?php echo esc_html($service['city']); ?></span><?php endif; ?>
                                                <?php if ($service['price']): ?><span class="tap-destmap-item-price"><?php echo esc_html($service['price']); ?></span><?php endif; ?>
                                            </span>
                                        </span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <?php if (!$spots && !$services): ?>
                            <p class="tap-destmap-empty"><?php esc_html_e('Todavía no hay destinos ni servicios publicados. Agrégalos desde el panel de administración.', 'travel-agency-platform'); ?></p>
                        <?php endif; ?>
                        <p class="tap-destmap-empty" id="tap-destmap-no-results" hidden><?php esc_html_e('Sin resultados para esa búsqueda.', 'travel-agency-platform'); ?></p>
                        </div><!-- .tap-destmap-panel-body -->
                    </aside>
                </div>

                <div class="tap-destmap-toast" id="tap-destmap-toast" role="status" aria-live="polite"></div>

                <!-- Detail overlay modal -->
                <div class="tap-destmap-modal" id="tap-destmap-modal" hidden aria-hidden="true">
                    <div class="tap-destmap-modal-backdrop" data-close></div>
                    <div class="tap-destmap-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="tap-destmap-modal-title">
                        <button type="button" class="tap-destmap-modal-close" data-close aria-label="<?php esc_attr_e('Cerrar', 'travel-agency-platform'); ?>">&times;</button>
                        <div class="tap-destmap-modal-body" id="tap-destmap-detail"></div>
                    </div>
                </div>
            </section>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Group mapped services by type with a live count, for the filter chips.
     *
     * @param array $services Services from TAP_Destination_Spots::services_map_data().
     * @return array<int,array{slug:string,name:string,count:int}>
     */
    private static function service_types_summary($services) {
        $counts = [];
        foreach ((array) $services as $service) {
            $slug = (string) ($service['type'] ?? '');
            if ('' === $slug) {
                continue;
            }
            if (!isset($counts[$slug])) {
                $counts[$slug] = [
                    'slug' => $slug,
                    'name' => (string) ($service['typeName'] ?? $slug),
                    'count' => 0,
                ];
            }
            ++$counts[$slug]['count'];
        }
        ksort($counts);
        return array_values($counts);
    }
    /** Inline SVG glyph per destination type (map items without a photo). */
    public static function spot_type_icon($type) {
        $icons = [
            'parque-nacional'        => '<path d="M12 2 4 14h5l-3 8 6-7v5h4v-5l4 5-3-8h5z"/>',
            'reserva-biologica'      => '<path d="M12 22V8"/><path d="M12 8c0-4 3-6 8-6 0 4-3 6-8 6z"/><path d="M12 12c0-4-3-6-8-6 0 4 3 6 8 6z"/>',
            'refugio-vida-silvestre' => '<path d="M4 20c2-6 6-9 12-9"/><circle cx="18" cy="8" r="3"/><path d="M9 20h11"/>',
            'volcan'                 => '<path d="M3 20h18L15 8l-2 4-2-6-8 14z"/><path d="M10 6l1 2"/>',
            'playa-protegida'        => '<path d="M2 18c3 0 4-2 7-2s4 2 7 2 4-2 6-2"/><circle cx="8" cy="8" r="3"/><path d="M2 14c3 0 4-2 7-2"/>',
            'sitio-arqueologico'     => '<path d="M4 21h16"/><path d="M6 21V10l6-4 6 4v11"/><path d="M10 21v-6h4v6"/>',
            'zona-protegida'         => '<path d="M12 21s-7-6.5-7-11a7 7 0 0 1 14 0c0 4.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
            'monumento-natural'      => '<path d="M12 2 3 7v10l9 5 9-5V7z"/><path d="M12 22V12"/><path d="M3 7l9 5 9-5"/>',
            'termas'                 => '<path d="M4 20c3-3 4-6 8-9s5-6 8-9"/><path d="M3 20h18"/><path d="M8 16c2-2 3-4 6-6"/>',
            'pueblo'                 => '<path d="M3 21h18"/><path d="M5 21v-8h5v8"/><path d="M13 21v-11h6v11"/><path d="M7 16h1M16 14h1"/>',
            'mirador'                => '<path d="M2 20h20"/><path d="M12 20V9"/><path d="M6 20l6-11 6 11"/><path d="M9.5 15.5l2.5-2.5 2.5 2.5"/>',
        ];
        $svg = $icons[$type] ?? '<path d="M12 21s-7-6.5-7-11a7 7 0 0 1 14 0c0 4.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>';
        return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg . '</svg>';
    }

    public static function agency_detail($atts) {
        $atts = shortcode_atts(['id' => 0], $atts);
        $post = get_post(intval($atts['id']));

        if (!$post || $post->post_type !== 'tap_agency') {
            return '<p>' . __('Agency not found.', 'travel-agency-platform') . '</p>';
        }

        if (!TAP_Approval::is_approved($post->ID)) {
            $can_view = current_user_can('manage_options');
            if (!$can_view) {
                $owner_id = (int) get_post_meta($post->ID, '_tap_agency_user_id', true);
                $can_view = $owner_id === get_current_user_id();
            }
            if (!$can_view) {
                return '<div class="tap-agency-pending"><p>' . __('Esta agencia está en revisión y aún no es visible públicamente.', 'travel-agency-platform') . '</p></div>';
            }
        }

        $email = get_post_meta($post->ID, '_tap_agency_email', true);
        $phone = get_post_meta($post->ID, '_tap_agency_phone', true);
        $whatsapp = get_post_meta($post->ID, '_tap_agency_whatsapp', true);
        $website = get_post_meta($post->ID, '_tap_agency_website', true);
        $address = get_post_meta($post->ID, '_tap_agency_address', true);
        $city = get_post_meta($post->ID, '_tap_agency_city', true);
        $country = get_post_meta($post->ID, '_tap_agency_country', true);
        $is_verified = get_post_meta($post->ID, '_tap_agency_verified', true);

        ob_start();
        echo TAP_SEO::visible_breadcrumbs($post);
        ?>
        <div class="tap-agency-detail">
            <div class="tap-agency-header">
                <?php if (has_post_thumbnail($post->ID)): ?>
                    <div class="tap-agency-logo"><?php echo get_the_post_thumbnail($post->ID, 'medium', ['loading' => 'lazy', 'decoding' => 'async']); ?></div>
                <?php endif; ?>
                <div class="tap-agency-info">
                    <h1><?php echo esc_html($post->post_title); ?></h1>
                    <?php if ($is_verified): ?><span class="tap-badge tap-badge-success"><?php esc_html_e('Verified', 'travel-agency-platform'); ?></span><?php endif; ?>
                    <?php if ($city || $country): ?>
                        <p class="tap-agency-location"><?php echo esc_html($city . ($city && $country ? ', ' : '') . $country); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="tap-agency-body">
                <div class="tap-content"><?php echo apply_filters('the_content', $post->post_content); ?></div>
                <div class="tap-agency-contact">
                    <h3><?php esc_html_e('Contact Information', 'travel-agency-platform'); ?></h3>
                    <?php if ($email): ?><p><strong><?php esc_html_e('Email:', 'travel-agency-platform'); ?></strong> <a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a></p><?php endif; ?>
                    <?php if ($phone): ?><p><strong><?php esc_html_e('Phone:', 'travel-agency-platform'); ?></strong> <a href="tel:<?php echo esc_attr($phone); ?>"><?php echo esc_html($phone); ?></a></p><?php endif; ?>
                    <?php if ($whatsapp): ?><p><strong><?php esc_html_e('WhatsApp:', 'travel-agency-platform'); ?></strong> <a href="https://wa.me/<?php echo esc_attr($whatsapp); ?>" target="_blank"><?php echo esc_html($whatsapp); ?></a></p><?php endif; ?>
                    <?php if ($website): ?><p><strong><?php esc_html_e('Website:', 'travel-agency-platform'); ?></strong> <a href="<?php echo esc_url($website); ?>" target="_blank"><?php echo esc_html($website); ?></a></p><?php endif; ?>
                    <?php if ($address): ?><p><strong><?php esc_html_e('Address:', 'travel-agency-platform'); ?></strong> <?php echo esc_html($address); ?></p><?php endif; ?>
                </div>
                <?php echo do_shortcode('[tap_lead_form agency="' . (int) $post->ID . '" source="agency"]'); ?>
            </div>
            <h3><?php esc_html_e('Our Services', 'travel-agency-platform'); ?></h3>
            <?php echo do_shortcode('[tap_agency_services agency="' . $post->ID . '"]'); ?>
        </div>
        <?php
        return ob_get_clean();
    }


    public static function featured_services($atts) {
        $atts = shortcode_atts(['type' => '', 'limit' => 6], $atts);

        $types = $atts['type'] ? (array) $atts['type'] : ['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'];
        $types = array_values(array_filter($types, function ($pt) {
            return (bool) TAP_Promotions::keys_for_type($pt);
        }));
        if (empty($types)) {
            return self::featured_services_empty();
        }

        // One main query for every requested type; featured ids come from the
        // promotion engine so expiry is respected.
        $q_args = [
            'post_type'      => $types,
            'posts_per_page' => intval($atts['limit']) * count($types),
            'post_status'    => 'publish',
            // featured_ids() honours featured_until, so an expired promo stops
            // being advertised instead of outranking live listings forever.
            'post__in'       => TAP_Shortcodes::exclude_pending(TAP_Promotions::featured_ids($types)) ?: [0],
            'no_found_rows'  => true,
        ];
        $q = new WP_Query($q_args);
        $all_posts = $q->posts ?: [];
        wp_reset_postdata();

        if (empty($all_posts)) {
            return self::featured_services_empty();
        }

        ob_start();
        $tap_prev_post = $GLOBALS['post'] ?? null;
        ?>
        <div class="tap-grid tap-grid-auto">
            <?php
            foreach ($all_posts as $post): setup_postdata($post);
				$GLOBALS['post'] = $post;
                $pt = $post->post_type;
                $price_key = TAP_API::get_price_key($pt);
                $price = $price_key ? floatval(get_post_meta($post->ID, $price_key, true)) : 0;
				?>
            <div class="tap-card tap-service-card">
                <div class="tap-card-img-wrapper">
                    <?php if (has_post_thumbnail($post->ID)): ?>
                        <?php echo get_the_post_thumbnail($post->ID, 'medium', ['class' => 'tap-card-img', 'loading' => 'lazy', 'decoding' => 'async']); ?>
                    <?php else: ?>
                        <div class="tap-card-img" style="background: var(--tap-neutral-200); display: flex; align-items: center; justify-content: center; color: var(--tap-neutral-400); font-size: 2rem;">🏖️</div>
                    <?php endif; ?>
                    <span class="tap-badge tap-badge-warning top-right"><?php esc_html_e('Featured', 'travel-agency-platform'); ?></span>
                    <?php if ($price): ?>
                    <div class="tap-card-price"><span class="tap-card-price-amount"><?php echo esc_html(TAP_Currency::fmt0($price)); ?></span> <span class="tap-card-price-label"><?php esc_html_e('starting', 'travel-agency-platform'); ?></span></div>
                    <?php endif; ?>
                </div>
                <div class="tap-card-body">
                    <div class="tap-card-meta">
                        <span><?php echo esc_html(TAP_Post_Types::get_service_types()[$pt] ?? $pt); ?></span>
                    </div>
                    <h3 class="tap-card-title"><a href="<?php the_permalink(); ?>"><?php echo esc_html($post->post_title); ?></a></h3>
                    <p class="tap-card-text"><?php echo wp_trim_words(get_the_excerpt($post), 15); ?></p>
                    <a href="<?php the_permalink(); ?>" class="tap-btn tap-btn-outline tap-btn-block"><?php esc_html_e('View Details', 'travel-agency-platform'); ?></a>
                </div>
            </div>
				<?php
            endforeach;
			wp_reset_postdata();
			$GLOBALS['post'] = $tap_prev_post;
			?>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function featured_services_empty() {
        return '<div class="tap-empty"><div class="tap-empty-icon">🏝️</div><h3>' . __('No featured services yet', 'travel-agency-platform') . '</h3><p>' . __('Check back soon for new featured listings.', 'travel-agency-platform') . '</p></div>';
    }

    /**
     * Post IDs whose wp_postmeta has any of $meta_keys set to $value.
     * One indexed scan instead of an N-way meta JOIN per service type.
     */
}
