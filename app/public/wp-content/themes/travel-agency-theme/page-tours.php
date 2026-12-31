<?php
/**
 * Tour catalog page (/tours/).
 *
 * The site publishes this URL as a WordPress page (not as the CPT archive),
 * so the archive template is not used here. This template builds its own
 * filtered query over published tap_tour posts, excludes automated
 * fixture/test rows at query time, and renders the catalog with filters,
 * sorting, pagination and the Leaflet map view.
 */
defined('ABSPATH') || exit;

get_header();

$tap_page = get_queried_object();
if (!($tap_page instanceof WP_Post)) {
    $tap_page = get_post(get_queried_object_id());
}

$tap_page_url = $tap_page instanceof WP_Post ? get_permalink($tap_page) : home_url('/tours/');
$tap_page_title = $tap_page instanceof WP_Post && $tap_page->post_title !== ''
    ? $tap_page->post_title
    : __('Tours y experiencias', 'travel-agency-platform');

$tap_get_string = static function ($key) {
    $value = $_GET[$key] ?? '';
    return is_string($value) ? sanitize_text_field(wp_unslash($value)) : '';
};
$tap_get_slug = static function ($key) {
    $value = $_GET[$key] ?? '';
    return is_string($value) ? sanitize_title(wp_unslash($value)) : '';
};
$tap_get_number = static function ($key) {
    $value = $_GET[$key] ?? '';
    return is_scalar($value) && $value !== '' ? (float) $value : null;
};

$keyword    = $tap_get_string('keyword');
if ($keyword === '') {
    $keyword = $tap_get_string('s');
}
$destination = $tap_get_slug('destino');
$tour_type   = $tap_get_slug('tour_type');
$difficulty  = $tap_get_slug('difficulty');

$min_price_raw = $tap_get_number('min_price');
$max_price_raw = $tap_get_number('max_price');
$min_price = null !== $min_price_raw && $min_price_raw > 0 ? $min_price_raw : null;
$max_price = null !== $max_price_raw && $max_price_raw > 0 ? $max_price_raw : null;
if (null !== $min_price && null !== $max_price && $min_price > $max_price) {
    [$min_price, $max_price] = [$max_price, $min_price];
}

$min_days_raw = $tap_get_number('min_days');
$min_days = null !== $min_days_raw ? max(0, (int) $min_days_raw) : 0;

$sort = $tap_get_slug('sort');
if (!in_array($sort, ['recommended', 'newest', 'price_asc', 'price_desc', 'rating', 'name'], true)) {
    $sort = 'recommended';
}

$view = $tap_get_slug('view');
if (!in_array($view, ['grid', 'list'], true)) {
    $view = 'grid';
}

$tour_page_raw = $_GET['tour_page'] ?? 1;
$paged = is_scalar($tour_page_raw) ? max(1, absint($tour_page_raw)) : 1;

// Validate taxonomy filters so an invalid slug does not silently empty the grid.
$destination_term = $destination !== '' ? get_term_by('slug', $destination, 'tap_location') : null;
if (!($destination_term instanceof WP_Term) || !taxonomy_exists('tap_location')) {
    $destination = '';
    $destination_term = null;
}
$tour_type_term = $tour_type !== '' ? get_term_by('slug', $tour_type, 'tap_tour_type') : null;
if (!($tour_type_term instanceof WP_Term) || !taxonomy_exists('tap_tour_type')) {
    $tour_type = '';
    $tour_type_term = null;
}
$difficulty_term = $difficulty !== '' ? get_term_by('slug', $difficulty, 'tap_tour_difficulty') : null;
if (!($difficulty_term instanceof WP_Term) || !taxonomy_exists('tap_tour_difficulty')) {
    $difficulty = '';
    $difficulty_term = null;
}

$tap_duration_info = static function ($post_id) {
    $days = (int) get_post_meta($post_id, '_tap_tour_duration_days', true);
    $hours = (float) get_post_meta($post_id, '_tap_tour_duration_hours', true);
    $text = trim((string) get_post_meta($post_id, '_tap_tour_duration', true));

    if ($days <= 0 && $text !== '' && preg_match('/(\d+(?:[.,]\d+)?)\s*(d[ií]as?|days?)\b/iu', $text, $m)) {
        $days = (int) ceil((float) str_replace(',', '.', $m[1]));
    }
    if ($hours <= 0 && $text !== '' && preg_match('/(\d+(?:[.,]\d+)?)\s*(horas?|hours?|hrs?|h)\b/iu', $text, $m)) {
        $hours = (float) str_replace(',', '.', $m[1]);
    }

    if ($text === '') {
        $parts = [];
        if ($days > 0) {
            $parts[] = sprintf(_n('%d día', '%d días', $days, 'travel-agency-platform'), $days);
        }
        if ($hours > 0) {
            $parts[] = rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.') . ' h';
        }
        $text = implode(' / ', $parts);
    }

    return ['label' => $text, 'days' => $days, 'hours' => $hours];
};

$tap_term_points = class_exists('TAP_Destination_Spots') ? TAP_Destination_Spots::term_points() : [];
$tap_money = static function ($amount) {
    return class_exists('TAP_Currency')
        ? TAP_Currency::fmt0((float) $amount)
        : '$' . number_format((float) $amount, 0, '.', ',');
};
$tap_map_position = static function ($post_id, $location_terms) use ($tap_term_points) {
    $lat = get_post_meta($post_id, '_tap_tour_lat', true);
    $lng = get_post_meta($post_id, '_tap_tour_lng', true);
    if (is_numeric($lat) && is_numeric($lng)) {
        $lat = (float) $lat;
        $lng = (float) $lng;
        if (abs($lat) <= 90 && abs($lng) <= 180) {
            return ['lat' => $lat, 'lng' => $lng, 'approx' => false];
        }
    }

    foreach ((array) $location_terms as $term) {
        if (!($term instanceof WP_Term)) {
            continue;
        }
        if (isset($tap_term_points[$term->slug])) {
            return ['lat' => (float) $tap_term_points[$term->slug][0], 'lng' => (float) $tap_term_points[$term->slug][1], 'approx' => true];
        }
        if ($term->parent) {
            $parent = get_term($term->parent, 'tap_location');
            if ($parent instanceof WP_Term && isset($tap_term_points[$parent->slug])) {
                return ['lat' => (float) $tap_term_points[$parent->slug][0], 'lng' => (float) $tap_term_points[$parent->slug][1], 'approx' => true];
            }
        }
    }

    return null;
};

$tap_query_args = [
    'post_type'                => 'tap_tour',
    'post_status'              => 'publish',
    'posts_per_page'           => -1,
    'no_found_rows'            => true,
    'ignore_sticky_posts'      => true,
    'tap_exclude_test_listings' => true,
    'meta_query'               => [
        [
            'key'     => '_tap_tour_is_active',
            'value'   => '1',
            'compare' => '=',
        ],
    ],
    'tax_query'                => [],
];

if ($keyword !== '') {
    $tap_query_args['s'] = $keyword;
}
if ($destination_term instanceof WP_Term) {
    $tap_query_args['tax_query'][] = [
        'taxonomy'         => 'tap_location',
        'field'            => 'term_id',
        'terms'            => (int) $destination_term->term_id,
        'include_children' => true,
    ];
}
if ($tour_type_term instanceof WP_Term) {
    $tap_query_args['tax_query'][] = [
        'taxonomy' => 'tap_tour_type',
        'field'    => 'term_id',
        'terms'    => (int) $tour_type_term->term_id,
    ];
}
if ($difficulty_term instanceof WP_Term) {
    $tap_query_args['tax_query'][] = [
        'taxonomy' => 'tap_tour_difficulty',
        'field'    => 'term_id',
        'terms'    => (int) $difficulty_term->term_id,
    ];
}
if (count($tap_query_args['tax_query']) > 1) {
    $tap_query_args['tax_query']['relation'] = 'AND';
}
if (empty($tap_query_args['tax_query'])) {
    unset($tap_query_args['tax_query']);
}

if (class_exists('TAP_Approval')) {
    $tap_excluded = TAP_Approval::excluded_listing_ids();
    if (!empty($tap_excluded)) {
        $tap_query_args['post__not_in'] = array_map('intval', $tap_excluded);
    }
}

$tap_query = new WP_Query($tap_query_args);

if (class_exists('TAP_API') && method_exists('TAP_API', 'prime_rating_stats')) {
    $tap_rating_pairs = [];
    foreach ($tap_query->posts as $tap_post) {
        $tap_rating_pairs[] = ['tap_tour', (int) $tap_post->ID];
    }
    if ($tap_rating_pairs) {
        TAP_API::prime_rating_stats($tap_rating_pairs);
    }
}

$tours = [];
$map_items = [];

foreach ($tap_query->posts as $tap_post) {
    $tap_id = (int) $tap_post->ID;
    $price = (float) get_post_meta($tap_id, '_tap_tour_price_adult', true);
    // Slot-based tours must be filtered by the cheapest actually bookable
    // slot, not the base meta (seasonal overrides can change the real price).
    if (class_exists('TAP_Tour_Availability')) {
        $slot_min = TAP_Tour_Availability::lowest_available_price('tap_tour', $tap_id);
        if ($slot_min > 0) {
            $price = $slot_min;
        }
    }

    if (null !== $min_price && $price < $min_price) {
        continue;
    }
    if (null !== $max_price && $price > $max_price) {
        continue;
    }

    $duration = $tap_duration_info($tap_id);
    if ($min_days > 0 && $duration['days'] < $min_days) {
        continue;
    }

    $location_terms = get_the_terms($tap_id, 'tap_location');
    if (!is_array($location_terms)) {
        $location_terms = [];
    }
    $location_name = '';
    if ($location_terms) {
        $location_name = (string) $location_terms[0]->name;
    } else {
        $location_name = (string) get_post_meta($tap_id, '_tap_tour_city', true);
    }

    $type_terms = get_the_terms($tap_id, 'tap_tour_type');
    if (!is_array($type_terms)) {
        $type_terms = [];
    }
    $difficulty_terms = get_the_terms($tap_id, 'tap_tour_difficulty');
    if (!is_array($difficulty_terms)) {
        $difficulty_terms = [];
    }

    $type_label = $type_terms ? (string) $type_terms[0]->name : '';
    $difficulty_label = $difficulty_terms ? (string) $difficulty_terms[0]->name : '';

    $rating = class_exists('TAP_API')
        ? TAP_API::get_rating_stats('tap_tour', $tap_id)
        : ['avg' => 0, 'count' => 0];
    if (!is_array($rating)) {
        $rating = ['avg' => 0, 'count' => 0];
    }

    $is_featured = class_exists('TAP_Promotions') && TAP_Promotions::is_featured($tap_id);
    $position = $tap_map_position($tap_id, $location_terms);

    $excerpt = (string) get_the_excerpt($tap_post);
    if ($excerpt === '') {
        $excerpt = wp_trim_words(wp_strip_all_tags(strip_shortcodes((string) $tap_post->post_content)), 18);
    }
    $excerpt = wp_trim_words(wp_strip_all_tags($excerpt), 18);

    $image_html = '';
    $thumb_id = (int) get_post_thumbnail_id($tap_id);
    $thumb_url = $thumb_id ? (string) wp_get_attachment_url($thumb_id) : '';
    $thumb_path = $thumb_url !== '' ? (string) wp_parse_url($thumb_url, PHP_URL_PATH) : '';
    // The old fixture importer generated "tap-cover-*" placeholders with the
    // title and watermark baked into the JPEG. They look like broken cards, so
    // use the clean CSS placeholder instead of showing that text twice.
    $is_generated_cover = $thumb_path !== '' && strpos(basename($thumb_path), 'tap-cover-') === 0;
    if ($thumb_id && !$is_generated_cover) {
        $image_html = wp_get_attachment_image($thumb_id, 'large', false, [
            'loading'  => 'lazy',
            'decoding' => 'async',
            'alt'      => get_the_title($tap_post),
        ]);
    }

    $price_label = '';
    if ($price > 0) {
        $price_label = $tap_money($price);
    }

    $timestamp = strtotime($tap_post->post_date_gmt !== '0000-00-00 00:00:00' ? $tap_post->post_date_gmt : $tap_post->post_date);
    if (!$timestamp) {
        $timestamp = 0;
    }

    $tour = [
        'id'               => $tap_id,
        'title'            => get_the_title($tap_post),
        'url'              => get_permalink($tap_post),
        'excerpt'          => $excerpt,
        'image'            => $image_html,
        'price'            => $price,
        'price_label'      => $price_label,
        'duration'         => $duration,
        'location'         => $location_name,
        'type_label'       => $type_label,
        'difficulty_label' => $difficulty_label,
        'rating_avg'       => (float) ($rating['avg'] ?? 0),
        'rating_count'     => (int) ($rating['count'] ?? 0),
        'featured'         => (bool) $is_featured,
        'timestamp'        => (int) $timestamp,
        'position'         => $position,
    ];
    $tours[] = $tour;

    if ($position) {
        $map_items[] = [
            'title'        => $tour['title'],
            'url'          => $tour['url'],
            'lat'          => $position['lat'],
            'lng'          => $position['lng'],
            'city'         => $tour['location'],
            'price'        => $price > 0 ? number_format($price, 0, '.', ',') : '',
            'price_suffix' => __('/ persona', 'travel-agency-platform'),
            'img'          => $is_generated_cover ? '' : (string) get_the_post_thumbnail_url($tap_post, 'medium'),
            'type'         => 'tap_tour',
            'approx'       => (bool) $position['approx'],
        ];
    }
}
wp_reset_postdata();

usort($tours, static function ($a, $b) use ($sort) {
    switch ($sort) {
        case 'price_asc':
            if ($a['price'] <= 0 && $b['price'] > 0) {
                return 1;
            }
            if ($b['price'] <= 0 && $a['price'] > 0) {
                return -1;
            }
            $cmp = $a['price'] <=> $b['price'];
            break;
        case 'price_desc':
            $cmp = $b['price'] <=> $a['price'];
            break;
        case 'rating':
            $cmp = $b['rating_avg'] <=> $a['rating_avg'];
            if ($cmp === 0) {
                $cmp = $b['rating_count'] <=> $a['rating_count'];
            }
            break;
        case 'name':
            $cmp = strcasecmp(wp_strip_all_tags($a['title']), wp_strip_all_tags($b['title']));
            break;
        case 'newest':
            $cmp = $b['timestamp'] <=> $a['timestamp'];
            break;
        case 'recommended':
        default:
            if ($a['featured'] !== $b['featured']) {
                return $a['featured'] ? -1 : 1;
            }
            $cmp = $b['timestamp'] <=> $a['timestamp'];
            break;
    }

    if ($cmp === 0) {
        $cmp = strcasecmp(wp_strip_all_tags($a['title']), wp_strip_all_tags($b['title']));
    }
    return $cmp;
});

$per_page = 6;
$total = count($tours);
$max_pages = max(1, (int) ceil($total / $per_page));
if ($paged > $max_pages) {
    $paged = $max_pages;
}
$page_tours = array_slice($tours, ($paged - 1) * $per_page, $per_page);

// Build the filter options from the real (non-fixture) catalog only. The
// taxonomies also contain terms used exclusively by test rows; offering those
// in the dropdown would produce empty result sets.
$tap_catalog_query = new WP_Query([
    'post_type'                 => 'tap_tour',
    'post_status'               => 'publish',
    'posts_per_page'            => -1,
    'fields'                    => 'ids',
    'no_found_rows'             => true,
    'ignore_sticky_posts'       => true,
    'tap_exclude_test_listings' => true,
    'meta_query'                => [
        [
            'key'     => '_tap_tour_is_active',
            'value'   => '1',
            'compare' => '=',
        ],
    ],
]);
$tap_catalog_ids = array_map('intval', (array) $tap_catalog_query->posts);
wp_reset_postdata();

$tap_option_terms = static function ($taxonomy) use ($tap_catalog_ids) {
    if (!$tap_catalog_ids || !taxonomy_exists($taxonomy)) {
        return [];
    }
    $terms = get_terms([
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'object_ids' => $tap_catalog_ids,
        'orderby'    => 'name',
    ]);
    return is_wp_error($terms) ? [] : $terms;
};
$all_tour_types = $tap_option_terms('tap_tour_type');
$all_difficulties = $tap_option_terms('tap_tour_difficulty');
$all_destinations = $tap_option_terms('tap_location');

$active_filters = [];
$current_filter_args = array_filter([
    'keyword'    => $keyword,
    'destino'    => $destination,
    'tour_type'  => $tour_type,
    'difficulty' => $difficulty,
    'min_price'  => null !== $min_price ? $min_price : '',
    'max_price'  => null !== $max_price ? $max_price : '',
    'min_days'   => $min_days > 0 ? $min_days : '',
    'sort'       => 'recommended' !== $sort ? $sort : '',
    'view'       => 'grid' !== $view ? $view : '',
], static function ($value) {
    return '' !== $value && null !== $value;
});
$filter_url = static function (array $keys) use ($tap_page_url, $current_filter_args) {
    // Removing one chip must keep the other active filters intact.
    return remove_query_arg($keys, add_query_arg($current_filter_args, $tap_page_url));
};
if ($keyword !== '') {
    $active_filters[] = [
        'label' => sprintf(__('Búsqueda: “%s”', 'travel-agency-platform'), $keyword),
        'url'   => $filter_url(['keyword', 's', 'tour_page']),
    ];
}
if ($destination_term instanceof WP_Term) {
    $active_filters[] = [
        'label' => $destination_term->name,
        'url'   => $filter_url(['destino', 'tour_page']),
    ];
}
if ($tour_type_term instanceof WP_Term) {
    $active_filters[] = [
        'label' => $tour_type_term->name,
        'url'   => $filter_url(['tour_type', 'tour_page']),
    ];
}
if ($difficulty_term instanceof WP_Term) {
    $active_filters[] = [
        'label' => $difficulty_term->name,
        'url'   => $filter_url(['difficulty', 'tour_page']),
    ];
}
if (null !== $min_price || null !== $max_price) {
    if (null !== $min_price && null !== $max_price) {
        $price_filter_label = sprintf(__('%1$s – %2$s', 'travel-agency-platform'), $tap_money($min_price), $tap_money($max_price));
    } elseif (null !== $min_price) {
        $price_filter_label = sprintf(__('Desde %s', 'travel-agency-platform'), $tap_money($min_price));
    } else {
        $price_filter_label = sprintf(__('Hasta %s', 'travel-agency-platform'), $tap_money($max_price));
    }
    $active_filters[] = [
        'label' => $price_filter_label,
        'url'   => $filter_url(['min_price', 'max_price', 'tour_page']),
    ];
}
if ($min_days > 0) {
    $active_filters[] = [
        'label' => sprintf(_n('%d+ día', '%d+ días', $min_days, 'travel-agency-platform'), $min_days),
        'url'   => $filter_url(['min_days', 'tour_page']),
    ];
}

$pagination = '';
if ($max_pages > 1) {
    $pagination = paginate_links([
        'base'      => add_query_arg('tour_page', '%#%', $tap_page_url),
        'format'    => '',
        'current'   => $paged,
        'total'     => $max_pages,
        'mid_size'  => 1,
        'prev_text' => '&larr;',
        'next_text' => '&rarr;',
        'type'      => 'list',
        'add_args'  => array_filter([
            'keyword'    => $keyword,
            'destino'    => $destination,
            'tour_type'  => $tour_type,
            'difficulty' => $difficulty,
            'min_price'  => null !== $min_price ? $min_price : '',
            'max_price'  => null !== $max_price ? $max_price : '',
            'min_days'   => $min_days > 0 ? $min_days : '',
            'sort'       => 'recommended' !== $sort ? $sort : '',
            'view'       => 'grid' !== $view ? $view : '',
        ], static function ($value) {
            return '' !== $value && null !== $value;
        }),
    ]);
}

// Keep the mobile filter drawer closed after a search; active filters are
// still visible as removable chips above the results.
$sidebar_open = false;
$map_count = count($map_items);
$intro_html = '';
if ($tap_page instanceof WP_Post) {
    $intro_html = wpautop(wp_kses_post(strip_shortcodes((string) $tap_page->post_content)));
}

$tap_icon = static function ($name, $size = 18) {
    $size = (int) $size;
    $open = '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
    switch ($name) {
        case 'search':
            return $open . '<circle cx="11" cy="11" r="7"></circle><path d="m21 21-4.3-4.3"></path></svg>';
        case 'pin':
            return $open . '<path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0Z"></path><circle cx="12" cy="10" r="3"></circle></svg>';
        case 'clock':
            return $open . '<circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>';
        case 'star':
            return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m12 2.6 2.9 5.9 6.5.9-4.7 4.6 1.1 6.4L12 17.4l-5.8 3 1.1-6.4L2.6 9.4l6.5-.9L12 2.6Z"></path></svg>';
        case 'grid':
            return $open . '<rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect></svg>';
        case 'list':
            return $open . '<path d="M8 6h13M8 12h13M8 18h13"></path><path d="M3 6h.01M3 12h.01M3 18h.01"></path></svg>';
        case 'map':
            return $open . '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3V6Z"></path><path d="M9 3v15M15 6v15"></path></svg>';
        case 'filter':
            return $open . '<path d="M4 5h16M7 12h10M10 19h4"></path></svg>';
        case 'close':
            return $open . '<path d="m6 6 12 12M18 6 6 18"></path></svg>';
    }
    return '';
};
?>
<style id="tap-tours-page-css">
.tap-tours-page{--tt-ink:#0f172a;--tt-muted:#64748b;--tt-line:#e2e8f0;--tt-teal:#0f766e;--tt-teal-dark:#0b4f4a;--tt-teal-light:#ccfbf1;--tt-surface:#ffffff;--tt-bg:#f8fafc;color:var(--tt-ink);}
.tap-tours-page *,.tap-tours-page *::before,.tap-tours-page *::after{box-sizing:border-box;}
.tap-tours-page .tap-container{width:100%;max-width:1240px;margin:0 auto;padding:0 20px;}
.tap-tours-hero{position:relative;isolation:isolate;overflow:hidden;background:linear-gradient(130deg,#082f2d 0%,#0b4f4a 42%,#0f766e 100%);color:#fff;padding:54px 0 64px;}
.tap-tours-hero::before{content:"";position:absolute;inset:0;z-index:-1;background:radial-gradient(circle at 82% 12%,rgba(45,212,191,.34),transparent 32%),radial-gradient(circle at 12% 100%,rgba(20,184,166,.22),transparent 38%);}
.tap-tours-hero::after{content:"";position:absolute;right:-90px;bottom:-150px;z-index:-1;width:420px;height:420px;border:1px solid rgba(255,255,255,.14);border-radius:50%;box-shadow:0 0 0 44px rgba(255,255,255,.04),0 0 0 92px rgba(255,255,255,.03);}
.tap-tours-breadcrumb{display:flex;align-items:center;gap:8px;margin:0 0 22px;color:rgba(255,255,255,.7);font-size:.82rem;}
.tap-tours-breadcrumb a{color:rgba(255,255,255,.82);text-decoration:none;}
.tap-tours-breadcrumb a:hover{color:#fff;}
.tap-tours-eyebrow{display:inline-flex;align-items:center;gap:8px;margin:0 0 12px;color:#99f6e4;font-size:.78rem;font-weight:700;letter-spacing:.14em;text-transform:uppercase;}
.tap-tours-eyebrow::before{content:"";width:26px;height:1px;background:#5eead4;}
.tap-tours-hero h1{max-width:820px;margin:0 0 14px;color:#fff;font-size:clamp(2.3rem,5vw,3.9rem);font-weight:800;letter-spacing:-.035em;line-height:1.06;}
.tap-tours-hero-lead{max-width:660px;margin:0 0 28px;color:rgba(255,255,255,.82);font-size:clamp(1rem,2vw,1.16rem);line-height:1.65;}
.tap-tours-search{display:flex;gap:8px;width:100%;max-width:660px;padding:7px;background:#fff;border-radius:16px;box-shadow:0 22px 50px rgba(0,0,0,.22);}
.tap-tours-search-field{position:relative;flex:1;min-width:0;}
.tap-tours-search-field svg{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:#64748b;pointer-events:none;}
.tap-tours-search input[type="search"]{width:100%;height:48px;padding:0 14px 0 44px;border:0;border-radius:11px;background:#f8fafc;color:#0f172a;font:inherit;font-size:.98rem;outline:none;}
.tap-tours-search input[type="search"]:focus{background:#fff;box-shadow:inset 0 0 0 2px #5eead4;}
.tap-tours-search button{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:48px;padding:0 22px;border:0;border-radius:11px;background:#0f766e;color:#fff;font:inherit;font-size:.95rem;font-weight:700;cursor:pointer;transition:background .2s ease,transform .2s ease;white-space:nowrap;}
.tap-tours-search button:hover{background:#0b4f4a;transform:translateY(-1px);}
.tap-tours-hero-stats{display:flex;flex-wrap:wrap;gap:10px 22px;margin:26px 0 0;padding:0;list-style:none;color:rgba(255,255,255,.76);font-size:.88rem;}
.tap-tours-hero-stats li{display:flex;align-items:center;gap:8px;}
.tap-tours-hero-stats strong{color:#fff;font-size:1rem;}
.tap-tours-hero-stats svg{color:#5eead4;}
.tap-tours-intro{background:#fff;border-bottom:1px solid var(--tt-line);padding:24px 0;}
.tap-tours-intro .tap-container{max-width:980px;}
.tap-tours-intro p{margin:0 0 8px;color:#475569;font-size:.98rem;line-height:1.7;}
.tap-tours-intro p:last-child{margin-bottom:0;}
.tap-tours-intro a{color:var(--tt-teal);font-weight:600;}
.tap-tours-main{background:var(--tt-bg);padding:42px 0 82px;}
.tap-tours-layout{display:grid;grid-template-columns:286px minmax(0,1fr);gap:30px;align-items:start;}
.tap-tours-content{min-width:0;}
.tap-tours-sidebar{position:sticky;top:92px;}
.tap-tours-filter-card{background:#fff;border:1px solid var(--tt-line);border-radius:20px;padding:22px;box-shadow:0 14px 36px rgba(15,23,42,.06);}
.tap-tours-filter-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 20px;padding:0 0 16px;border-bottom:1px solid var(--tt-line);}
.tap-tours-filter-head h2{margin:0;color:var(--tt-ink);font-size:1.05rem;font-weight:800;letter-spacing:-.01em;}
.tap-tours-clear{color:var(--tt-teal);font-size:.8rem;font-weight:700;text-decoration:none;}
.tap-tours-clear:hover{color:var(--tt-teal-dark);text-decoration:underline;}
.tap-tours-field{margin:0 0 18px;}
.tap-tours-label{display:block;margin:0 0 7px;color:#334155;font-size:.72rem;font-weight:800;letter-spacing:.09em;text-transform:uppercase;}
.tap-tours-input,.tap-tours-select{width:100%;height:44px;padding:0 13px;border:1px solid #d7dee8;border-radius:11px;background:#fff;color:#0f172a;font:inherit;font-size:.92rem;outline:none;transition:border-color .2s ease,box-shadow .2s ease;}
.tap-tours-select{appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:36px;}
.tap-tours-input:focus,.tap-tours-select:focus{border-color:#14b8a6;box-shadow:0 0 0 3px rgba(20,184,166,.16);}
.tap-tours-price-row{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:8px;}
.tap-tours-price-row span{color:#64748b;font-size:.8rem;}
.tap-tours-submit{display:inline-flex;align-items:center;justify-content:center;width:100%;height:46px;margin-top:4px;border:0;border-radius:11px;background:var(--tt-teal);color:#fff;font:inherit;font-size:.94rem;font-weight:800;cursor:pointer;box-shadow:0 10px 24px rgba(15,118,110,.22);transition:background .2s ease,transform .2s ease;}
.tap-tours-submit:hover{background:var(--tt-teal-dark);transform:translateY(-1px);}
.tap-tours-filter-note{margin:12px 0 0;color:#64748b;font-size:.74rem;line-height:1.5;text-align:center;}
html.dark .tap-tours-filter-note{color:#94a3b8;}
.tap-tours-filter-toggle{display:none;align-items:center;justify-content:center;gap:8px;width:100%;height:46px;margin:0 0 16px;border:1px solid #d7dee8;border-radius:12px;background:#fff;color:#0f172a;font:inherit;font-size:.92rem;font-weight:700;cursor:pointer;}
.tap-tours-filter-toggle .tap-tours-filter-count{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:var(--tt-teal-light);color:var(--tt-teal-dark);font-size:.72rem;}
.tap-tours-toolbar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:14px;margin:0 0 16px;}
.tap-tours-result-count{margin:0;color:var(--tt-muted);font-size:.92rem;}
.tap-tours-result-count strong{color:var(--tt-ink);font-size:1.12rem;}
.tap-tours-toolbar-right{display:flex;align-items:center;gap:12px;min-width:0;}
.tap-tours-sort{height:42px;max-width:100%;padding:0 38px 0 13px;border:1px solid #d7dee8;border-radius:10px;background:#fff;color:#334155;font:inherit;font-size:.86rem;cursor:pointer;}
.tap-tours-view-toggle{display:inline-flex;overflow:hidden;border:1px solid #d7dee8;border-radius:10px;background:#fff;}
.tap-tours-view-btn{display:inline-flex;align-items:center;justify-content:center;width:42px;height:40px;border:0;border-left:1px solid #e2e8f0;background:#fff;color:#64748b;cursor:pointer;transition:background .2s ease,color .2s ease;}
.tap-tours-view-btn:first-child{border-left:0;}
.tap-tours-view-btn:hover{background:#f0fdfa;color:var(--tt-teal);}
.tap-tours-view-btn.active{background:#f0fdfa;color:var(--tt-teal);}
.tap-tours-view-btn:disabled{opacity:.42;cursor:not-allowed;}
.tap-tours-chips{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:0 0 20px;}
.tap-tours-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border:1px solid #99f6e4;border-radius:999px;background:#f0fdfa;color:#0f766e;font-size:.78rem;font-weight:600;text-decoration:none;}
.tap-tours-chip:hover{background:#ccfbf1;color:#0b4f4a;}
.tap-tours-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:24px;}
.tap-tours-card{display:flex;flex-direction:column;overflow:hidden;border:1px solid var(--tt-line);border-radius:20px;background:#fff;box-shadow:0 1px 2px rgba(15,23,42,.03);transition:transform .28s ease,box-shadow .28s ease,border-color .28s ease;}
.tap-tours-card:hover{transform:translateY(-5px);border-color:#99f6e4;box-shadow:0 24px 48px rgba(15,23,42,.13);}
.tap-tours-card-media{position:relative;display:block;aspect-ratio:16/10;overflow:hidden;background:linear-gradient(135deg,#0f766e,#134e4a);line-height:0;}
.tap-tours-card-media img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block;transition:transform .55s ease;}
.tap-tours-card:hover .tap-tours-card-media img{transform:scale(1.06);}
.tap-tours-card-media::after{content:"";position:absolute;inset:auto 0 0;height:44%;background:linear-gradient(to top,rgba(2,24,23,.58),transparent);pointer-events:none;}
.tap-tours-placeholder{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;width:100%;height:100%;color:rgba(255,255,255,.72);font-size:2.4rem;overflow:hidden;background:radial-gradient(circle at 30% 20%,rgba(94,234,212,.30),transparent 45%),linear-gradient(135deg,#0f766e,#134e4a);}
.tap-tours-placeholder::before{content:"";position:absolute;right:-34px;bottom:-42px;width:150px;height:150px;border:1px solid rgba(255,255,255,.18);border-radius:50%;box-shadow:0 0 0 28px rgba(255,255,255,.04),0 0 0 58px rgba(255,255,255,.03);}
.tap-tours-placeholder svg{position:relative;z-index:1;filter:drop-shadow(0 8px 18px rgba(0,0,0,.18));}
.tap-tours-placeholder--1{background:radial-gradient(circle at 30% 20%,rgba(94,234,212,.30),transparent 45%),linear-gradient(135deg,#0f766e,#134e4a);}
.tap-tours-placeholder--2{background:radial-gradient(circle at 74% 18%,rgba(125,211,252,.28),transparent 45%),linear-gradient(135deg,#0e7490,#155e75);}
.tap-tours-placeholder--3{background:radial-gradient(circle at 24% 82%,rgba(110,231,183,.27),transparent 45%),linear-gradient(135deg,#047857,#064e3b);}
.tap-tours-badge{position:absolute;z-index:2;display:inline-flex;align-items:center;gap:5px;padding:5px 9px;border-radius:999px;font-size:.7rem;font-weight:800;letter-spacing:.02em;line-height:1;}
.tap-tours-badge-featured{top:12px;right:12px;background:#f59e0b;color:#fff;box-shadow:0 4px 12px rgba(245,158,11,.28);}
.tap-tours-badge-type{top:12px;left:12px;background:rgba(255,255,255,.94);color:#0f172a;backdrop-filter:blur(6px);}
.tap-tours-card-body{display:flex;flex:1;flex-direction:column;padding:19px 19px 0;}
.tap-tours-card-meta{display:flex;flex-wrap:wrap;gap:7px 14px;margin:0 0 9px;color:#64748b;font-size:.78rem;}
.tap-tours-card-meta span{display:inline-flex;align-items:center;gap:5px;min-width:0;}
.tap-tours-card-meta svg{flex:0 0 auto;color:#0f766e;}
.tap-tours-card-title{margin:0 0 9px;font-size:1.12rem;font-weight:800;letter-spacing:-.02em;line-height:1.32;}
.tap-tours-card-title a{color:var(--tt-ink);text-decoration:none;}
.tap-tours-card-title a:hover{color:var(--tt-teal);}
.tap-tours-card-excerpt{flex:1;margin:0 0 13px;color:#64748b;font-size:.86rem;line-height:1.55;}
.tap-tours-card-rating{display:flex;align-items:center;gap:6px;margin:0 0 14px;color:#0f766e;font-size:.82rem;font-weight:700;}
.tap-tours-card-rating svg{color:#f59e0b;}
.tap-tours-card-rating small{color:#94a3b8;font-weight:500;}
.tap-tours-card-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:auto -19px 0;padding:15px 19px;border-top:1px solid #f1f5f9;background:#fcfdfd;}
.tap-tours-price{display:flex;flex-direction:column;gap:1px;line-height:1.1;}
.tap-tours-price small{color:#64748b;font-size:.68rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;}
.tap-tours-price strong{color:var(--tt-teal);font-size:1.24rem;font-weight:900;letter-spacing:-.02em;}
.tap-tours-price span{color:#64748b;font-size:.7rem;}
.tap-tours-cta{display:inline-flex;align-items:center;justify-content:center;height:40px;padding:0 16px;border-radius:10px;background:var(--tt-teal);color:#fff;font-size:.84rem;font-weight:800;text-decoration:none;white-space:nowrap;transition:background .2s ease;}
.tap-tours-cta:hover{background:var(--tt-teal-dark);color:#fff;}
.tap-tours-grid.tap-archive-list{grid-template-columns:1fr;}
.tap-archive-list .tap-tours-card{flex-direction:row;}
.tap-archive-list .tap-tours-card-media{width:310px;min-height:228px;aspect-ratio:auto;flex:0 0 310px;}
.tap-archive-list .tap-tours-card-body{padding:22px 22px 0;}
.tap-archive-list .tap-tours-card-footer{margin:auto -22px 0;padding:15px 22px;}
.tap-tours-map-panel{background:#fff;border:1px solid var(--tt-line);border-radius:20px;padding:20px;box-shadow:0 14px 36px rgba(15,23,42,.06);}
.tap-tours-map-head{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:0 0 15px;}
.tap-tours-map-head h2{margin:0;font-size:1.05rem;font-weight:800;}
.tap-tours-map-head p{margin:0;color:#64748b;font-size:.8rem;}
.tap-tours-map-close{display:inline-flex;align-items:center;gap:6px;height:36px;padding:0 12px;border:1px solid #d7dee8;border-radius:9px;background:#fff;color:#334155;font:inherit;font-size:.8rem;font-weight:700;cursor:pointer;white-space:nowrap;flex:0 0 auto;}
.tap-tours-map-close:hover{background:#f0fdfa;color:var(--tt-teal);}
#tap-map-wrap{display:none;margin:0 0 24px;}
#tap-map{height:540px;width:100%;border-radius:14px;overflow:hidden;background:#e2e8f0;}
.tap-tours-page #tap-map .leaflet-popup-content-wrapper{border-radius:12px;color:var(--tt-ink);}
.tap-tours-page #tap-map .tap-map-popup-title{color:var(--tt-ink);}
.tap-tours-page #tap-map .tap-map-popup-title:hover{color:var(--tt-teal);}
.tap-tours-page #tap-map .tap-map-popup-cta{color:#fff;}
.tap-tours-page #tap-map .tap-map-popup-cta:hover{color:#fff;}
.tap-tours-map-note{margin:10px 0 0;color:#94a3b8;font-size:.75rem;}
.tap-tours-empty{grid-column:1/-1;padding:64px 24px;border:1px dashed #cbd5e1;border-radius:20px;background:#fff;text-align:center;}
.tap-tours-empty-icon{display:flex;align-items:center;justify-content:center;width:58px;height:58px;margin:0 auto 16px;border-radius:50%;background:#f0fdfa;color:#0f766e;}
.tap-tours-empty h2{margin:0 0 8px;font-size:1.2rem;font-weight:800;}
.tap-tours-empty p{margin:0 0 18px;color:#64748b;font-size:.92rem;}
.tap-tours-pagination{margin:38px 0 0;}
.tap-tours-pagination ul.page-numbers{display:flex;flex-wrap:wrap;justify-content:center;gap:7px;margin:0;padding:0;list-style:none;}
.tap-tours-pagination .page-numbers li{display:block;}
.tap-tours-pagination .page-numbers a,.tap-tours-pagination .page-numbers span{display:inline-flex;align-items:center;justify-content:center;min-width:38px;height:38px;padding:0 10px;border:1px solid #d7dee8;border-radius:9px;background:#fff;color:#334155;font-size:.86rem;font-weight:700;text-decoration:none;}
.tap-tours-pagination .page-numbers a:hover{border-color:#99f6e4;background:#f0fdfa;color:#0f766e;}
.tap-tours-pagination .page-numbers .current{border-color:var(--tt-teal);background:var(--tt-teal);color:#fff;}
.tap-tours-pagination .page-numbers .dots{border-color:transparent;background:transparent;}
@media (max-width:1100px){
    .tap-tours-layout{grid-template-columns:250px minmax(0,1fr);gap:22px;}
    .tap-tours-grid{grid-template-columns:repeat(2,minmax(0,1fr));}
    .tap-archive-list .tap-tours-card-media{width:260px;flex-basis:260px;}
}
@media (max-width:900px){
    .tap-tours-layout{grid-template-columns:minmax(0,1fr);}
    .tap-tours-sidebar{position:static;display:none;}
    .tap-tours-sidebar.is-open{display:block;}
    .tap-tours-filter-toggle{display:inline-flex;}
    .tap-tours-main{padding-top:28px;}
}
@media (max-width:768px){
    .tap-tours-search input[type="search"],
    .tap-tours-input,
    .tap-tours-select,
    .tap-tours-sort{font-size:16px;}
}
@media (max-width:640px){
    .tap-tours-hero{padding:38px 0 46px;}
    .tap-tours-search{flex-direction:column;padding:8px;}
    .tap-tours-search input[type="search"],
    .tap-tours-input,
    .tap-tours-select,
    .tap-tours-sort{font-size:16px;}
    .tap-tours-search button{width:100%;}
    .tap-tours-toolbar{align-items:flex-start;}
    .tap-tours-toolbar-right{width:100%;flex-wrap:wrap;justify-content:space-between;}
    .tap-tours-sort{flex:1 1 170px;min-width:0;}
    .tap-tours-grid{grid-template-columns:1fr;}
    .tap-archive-list .tap-tours-card{flex-direction:column;}
    .tap-archive-list .tap-tours-card-media{width:100%;min-height:0;aspect-ratio:16/10;flex-basis:auto;}
    #tap-map{height:420px;}
}

/* Dark mode: the catalog owns a light surface system by default, so remap its
   tokens and the few hard-coded surfaces when the theme is in dark mode. */
html.dark .tap-tours-page{
    --tt-ink:#f1f5f9;
    --tt-muted:#94a3b8;
    --tt-line:#26344a;
    --tt-teal:#5eead4;
    --tt-teal-dark:#99f6e4;
    --tt-teal-light:rgba(45,212,191,.16);
    --tt-surface:#111a2e;
    --tt-bg:#0b1220;
    color:var(--tt-ink);
}
html.dark .tap-tours-hero{background:linear-gradient(130deg,#031c1b 0%,#063a36 45%,#0a5a54 100%);}
html.dark .tap-tours-search{background:#111a2e;box-shadow:0 22px 50px rgba(0,0,0,.42);}
html.dark .tap-tours-search input[type="search"]{background:#1a2540;color:#f1f5f9;}
html.dark .tap-tours-search input[type="search"]::placeholder{color:#94a3b8;}
html.dark .tap-tours-search-field svg{color:#94a3b8;}
html.dark .tap-tours-search button{background:#0f766e;color:#fff;}
html.dark .tap-tours-search button:hover{background:#0d9488;}
html.dark .tap-tours-intro{background:var(--tt-surface);border-bottom-color:var(--tt-line);}
html.dark .tap-tours-intro p{color:#cbd5e1;}
html.dark .tap-tours-filter-card{background:var(--tt-surface);border-color:var(--tt-line);box-shadow:0 14px 36px rgba(0,0,0,.35);}
html.dark .tap-tours-filter-head{border-bottom-color:var(--tt-line);}
html.dark .tap-tours-label{color:#cbd5e1;}
html.dark .tap-tours-input,
html.dark .tap-tours-select{background-color:var(--tt-bg);border-color:#334155;color:#f1f5f9;}
html.dark .tap-tours-select{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;}
html.dark .tap-tours-input:focus,
html.dark .tap-tours-select:focus{border-color:#2dd4bf;box-shadow:0 0 0 3px rgba(45,212,191,.18);}
html.dark .tap-tours-filter-toggle{background:var(--tt-surface);border-color:#334155;color:#f1f5f9;}
html.dark .tap-tours-filter-toggle .tap-tours-filter-count{background:var(--tt-teal-light);color:#99f6e4;}
html.dark .tap-tours-sort{background:var(--tt-surface);border-color:#334155;color:#e2e8f0;}
html.dark .tap-tours-view-toggle{background:var(--tt-surface);border-color:#334155;}
html.dark .tap-tours-view-btn{background:var(--tt-surface);border-left-color:#334155;color:#94a3b8;}
html.dark .tap-tours-view-btn:hover,
html.dark .tap-tours-view-btn.active{background:rgba(45,212,191,.14);color:#5eead4;}
html.dark .tap-tours-chip{background:rgba(45,212,191,.12);border-color:rgba(45,212,191,.32);color:#5eead4;}
html.dark .tap-tours-chip:hover{background:rgba(45,212,191,.2);color:#99f6e4;}
html.dark .tap-tours-card{background:var(--tt-surface);border-color:var(--tt-line);box-shadow:0 1px 2px rgba(0,0,0,.3);}
html.dark .tap-tours-card:hover{border-color:rgba(45,212,191,.4);box-shadow:0 24px 48px rgba(0,0,0,.45);}
html.dark .tap-tours-card-title a{color:var(--tt-ink);}
html.dark .tap-tours-card-title a:hover{color:#5eead4;}
html.dark .tap-tours-card-excerpt{color:#94a3b8;}
html.dark .tap-tours-card-meta{color:#94a3b8;}
html.dark .tap-tours-card-meta svg{color:#5eead4;}
html.dark .tap-tours-card-rating{color:#5eead4;}
html.dark .tap-tours-card-footer{border-top-color:#1e293b;background:#0f172a;}
html.dark .tap-tours-price small,
html.dark .tap-tours-price span{color:#94a3b8;}
html.dark .tap-tours-price strong{color:#5eead4;}
html.dark .tap-tours-submit,
html.dark .tap-tours-cta{background:#0f766e;color:#fff;}
html.dark .tap-tours-submit:hover,
html.dark .tap-tours-cta:hover{background:#0d9488;color:#fff;}
html.dark .tap-tours-map-panel{background:var(--tt-surface);border-color:var(--tt-line);box-shadow:0 14px 36px rgba(0,0,0,.35);}
html.dark .tap-tours-map-head h2{color:#f1f5f9;}
html.dark .tap-tours-map-head p{color:#94a3b8;}
html.dark .tap-tours-map-close{background:#0f172a;border-color:#334155;color:#e2e8f0;}
html.dark .tap-tours-map-close:hover{background:rgba(45,212,191,.12);color:#5eead4;}
html.dark #tap-map{background:#1e293b;}
html.dark .tap-tours-page #tap-map .leaflet-tile{filter:brightness(.68) invert(1) contrast(1.05) hue-rotate(180deg) saturate(.62);}
html.dark .tap-tours-page #tap-map .leaflet-popup-content-wrapper,
html.dark .tap-tours-page #tap-map .leaflet-popup-tip{background:#111a2e;color:#e2e8f0;box-shadow:0 3px 14px rgba(0,0,0,.5);}
html.dark .tap-tours-page #tap-map .leaflet-popup-content-wrapper{border:1px solid #26344a;}
html.dark .tap-tours-page #tap-map .leaflet-popup-tip{border:1px solid #26344a;}
html.dark .tap-tours-page #tap-map .leaflet-container a.leaflet-popup-close-button{color:#94a3b8;}
html.dark .tap-tours-page #tap-map .leaflet-container a.leaflet-popup-close-button:hover{color:#5eead4;}
html.dark .tap-tours-page #tap-map .tap-map-popup-title{color:#f1f5f9;}
html.dark .tap-tours-page #tap-map .tap-map-popup-title:hover{color:#5eead4;}
html.dark .tap-tours-page #tap-map .tap-map-popup-city{color:#94a3b8;}
html.dark .tap-tours-page #tap-map .tap-map-popup-price{color:#5eead4;}
html.dark .tap-tours-page #tap-map .tap-map-popup-price small{color:#94a3b8;}
html.dark .tap-tours-page #tap-map .tap-map-popup-img-placeholder{background:#1e293b;}
html.dark .tap-tours-page #tap-map .leaflet-bar a{background:#111a2e;border-bottom-color:#26344a;color:#e2e8f0;}
html.dark .tap-tours-page #tap-map .leaflet-bar a:hover{background:#1a2540;color:#5eead4;}
html.dark .tap-tours-empty{background:var(--tt-surface);border-color:#334155;}
html.dark .tap-tours-empty h2{color:#f1f5f9;}
html.dark .tap-tours-empty p{color:#94a3b8;}
html.dark .tap-tours-empty-icon{background:rgba(45,212,191,.14);color:#5eead4;}
html.dark .tap-tours-pagination .page-numbers a,
html.dark .tap-tours-pagination .page-numbers span{background:var(--tt-surface);border-color:#334155;color:#cbd5e1;}
html.dark .tap-tours-pagination .page-numbers a:hover{border-color:rgba(45,212,191,.5);background:rgba(45,212,191,.12);color:#5eead4;}
html.dark .tap-tours-pagination .page-numbers .current{border-color:#0f766e;background:#0f766e;color:#fff;}
html.dark .tap-tours-pagination .page-numbers .dots{border-color:transparent;background:transparent;color:#94a3b8;}
</style>
<noscript>
    <style>.tap-tours-sidebar{display:block!important}.tap-tours-filter-toggle{display:none!important}</style>
</noscript>

<div class="tap-tours-page">
    <section class="tap-tours-hero">
        <div class="tap-container">
            <nav class="tap-tours-breadcrumb" aria-label="<?php echo esc_attr__('Migas de pan', 'travel-agency-platform'); ?>">
                <a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Inicio', 'travel-agency-platform'); ?></a>
                <span aria-hidden="true">/</span>
                <span><?php echo esc_html($tap_page_title); ?></span>
            </nav>

            <p class="tap-tours-eyebrow"><?php esc_html_e('Costa Rica · Experiencias locales', 'travel-agency-platform'); ?></p>
            <h1><?php esc_html_e('Tours y experiencias', 'travel-agency-platform'); ?></h1>
            <p class="tap-tours-hero-lead"><?php esc_html_e('Aventuras guiadas por locales: volcanes, selva, playas y cultura. Compará opciones y encontrá la experiencia ideal para tu viaje.', 'travel-agency-platform'); ?></p>

            <form class="tap-tours-search" method="get" action="<?php echo esc_url($tap_page_url); ?>" role="search">
                <?php if ($destination !== '') : ?><input type="hidden" name="destino" value="<?php echo esc_attr($destination); ?>"><?php endif; ?>
                <?php if ($tour_type !== '') : ?><input type="hidden" name="tour_type" value="<?php echo esc_attr($tour_type); ?>"><?php endif; ?>
                <?php if ($difficulty !== '') : ?><input type="hidden" name="difficulty" value="<?php echo esc_attr($difficulty); ?>"><?php endif; ?>
                <?php if (null !== $min_price) : ?><input type="hidden" name="min_price" value="<?php echo esc_attr($min_price); ?>"><?php endif; ?>
                <?php if (null !== $max_price) : ?><input type="hidden" name="max_price" value="<?php echo esc_attr($max_price); ?>"><?php endif; ?>
                <?php if ($min_days > 0) : ?><input type="hidden" name="min_days" value="<?php echo esc_attr($min_days); ?>"><?php endif; ?>
                <?php if ('recommended' !== $sort) : ?><input type="hidden" name="sort" value="<?php echo esc_attr($sort); ?>"><?php endif; ?>
                <input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">
                <div class="tap-tours-search-field">
                    <?php echo $tap_icon('search', 19); ?>
                    <input type="search" name="keyword" value="<?php echo esc_attr($keyword); ?>" placeholder="<?php esc_attr_e('Buscar un tour, destino o actividad...', 'travel-agency-platform'); ?>" aria-label="<?php esc_attr_e('Buscar tours', 'travel-agency-platform'); ?>">
                </div>
                <button type="submit"><?php esc_html_e('Buscar', 'travel-agency-platform'); ?></button>
            </form>

            <ul class="tap-tours-hero-stats">
                <li><?php echo $tap_icon('map', 17); ?><span><strong><?php echo esc_html((string) $total); ?></strong> <?php esc_html_e('experiencias', 'travel-agency-platform'); ?></span></li>
                <li><?php echo $tap_icon('pin', 17); ?><span><?php esc_html_e('Destinos verificados', 'travel-agency-platform'); ?></span></li>
                <li><?php echo $tap_icon('star', 17); ?><span><?php esc_html_e('Reserva directa con la agencia', 'travel-agency-platform'); ?></span></li>
            </ul>
        </div>
    </section>

    <?php if ($intro_html !== '') : ?>
        <div class="tap-tours-intro">
            <div class="tap-container"><?php echo $intro_html; ?></div>
        </div>
    <?php endif; ?>

    <div class="tap-tours-main">
        <div class="tap-container">
            <button type="button" class="tap-tours-filter-toggle" id="tap-tours-filter-toggle" aria-controls="tap-tours-sidebar" aria-expanded="<?php echo $sidebar_open ? 'true' : 'false'; ?>">
                <?php echo $tap_icon('filter', 17); ?>
                <?php esc_html_e('Filtros', 'travel-agency-platform'); ?>
                <?php if (count($active_filters) > 0) : ?><span class="tap-tours-filter-count"><?php echo esc_html((string) count($active_filters)); ?></span><?php endif; ?>
            </button>

            <div class="tap-tours-layout">
                <aside class="tap-tours-sidebar <?php echo $sidebar_open ? 'is-open' : ''; ?>" id="tap-tours-sidebar">
                    <form method="get" action="<?php echo esc_url($tap_page_url); ?>" id="tap-tours-filters" class="tap-tours-filter-card">
                        <div class="tap-tours-filter-head">
                            <h2><?php esc_html_e('Filtrar búsqueda', 'travel-agency-platform'); ?></h2>
                            <a class="tap-tours-clear" href="<?php echo esc_url($tap_page_url); ?>"><?php esc_html_e('Limpiar', 'travel-agency-platform'); ?></a>
                        </div>

                        <input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">

                        <div class="tap-tours-field">
                            <label class="tap-tours-label" for="tap-tours-keyword"><?php esc_html_e('Buscar', 'travel-agency-platform'); ?></label>
                            <input class="tap-tours-input" type="search" id="tap-tours-keyword" name="keyword" value="<?php echo esc_attr($keyword); ?>" placeholder="<?php esc_attr_e('Nombre del tour...', 'travel-agency-platform'); ?>">
                        </div>

                        <div class="tap-tours-field">
                            <label class="tap-tours-label" for="tap-tours-destination"><?php esc_html_e('Destino', 'travel-agency-platform'); ?></label>
                            <select class="tap-tours-select" id="tap-tours-destination" name="destino">
                                <option value=""><?php esc_html_e('Todos los destinos', 'travel-agency-platform'); ?></option>
                                <?php foreach ($all_destinations as $term) : ?>
                                    <option value="<?php echo esc_attr($term->slug); ?>" <?php selected($destination, $term->slug); ?>><?php echo esc_html($term->name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="tap-tours-field">
                            <label class="tap-tours-label" for="tap-tours-type"><?php esc_html_e('Tipo de tour', 'travel-agency-platform'); ?></label>
                            <select class="tap-tours-select" id="tap-tours-type" name="tour_type">
                                <option value=""><?php esc_html_e('Todos los tipos', 'travel-agency-platform'); ?></option>
                                <?php foreach ($all_tour_types as $term) : ?>
                                    <option value="<?php echo esc_attr($term->slug); ?>" <?php selected($tour_type, $term->slug); ?>><?php echo esc_html($term->name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if ($all_difficulties || $difficulty !== '') : ?>
                            <div class="tap-tours-field">
                                <label class="tap-tours-label" for="tap-tours-difficulty"><?php esc_html_e('Dificultad', 'travel-agency-platform'); ?></label>
                                <select class="tap-tours-select" id="tap-tours-difficulty" name="difficulty">
                                    <option value=""><?php esc_html_e('Cualquier nivel', 'travel-agency-platform'); ?></option>
                                    <?php foreach ($all_difficulties as $term) : ?>
                                        <option value="<?php echo esc_attr($term->slug); ?>" <?php selected($difficulty, $term->slug); ?>><?php echo esc_html($term->name); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="tap-tours-field">
                            <span class="tap-tours-label"><?php esc_html_e('Precio (USD)', 'travel-agency-platform'); ?></span>
                            <div class="tap-tours-price-row">
                                <input class="tap-tours-input" type="number" name="min_price" min="0" step="1" value="<?php echo null !== $min_price ? esc_attr((string) $min_price) : ''; ?>" placeholder="<?php esc_attr_e('Mín', 'travel-agency-platform'); ?>" aria-label="<?php esc_attr_e('Precio mínimo', 'travel-agency-platform'); ?>">
                                <span>—</span>
                                <input class="tap-tours-input" type="number" name="max_price" min="0" step="1" value="<?php echo null !== $max_price ? esc_attr((string) $max_price) : ''; ?>" placeholder="<?php esc_attr_e('Máx', 'travel-agency-platform'); ?>" aria-label="<?php esc_attr_e('Precio máximo', 'travel-agency-platform'); ?>">
                            </div>
                        </div>

                        <div class="tap-tours-field">
                            <label class="tap-tours-label" for="tap-tours-days"><?php esc_html_e('Duración mínima', 'travel-agency-platform'); ?></label>
                            <select class="tap-tours-select" id="tap-tours-days" name="min_days">
                                <option value=""><?php esc_html_e('Cualquier duración', 'travel-agency-platform'); ?></option>
                                <?php foreach ([1, 2, 3, 5, 7] as $days_option) : ?>
                                    <option value="<?php echo esc_attr((string) $days_option); ?>" <?php selected($min_days, $days_option); ?>><?php echo esc_html(sprintf(_n('%d+ día', '%d+ días', $days_option, 'travel-agency-platform'), $days_option)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="tap-tours-submit"><?php esc_html_e('Aplicar filtros', 'travel-agency-platform'); ?></button>
                        <p class="tap-tours-filter-note"><?php esc_html_e('Los filtros se combinan entre sí.', 'travel-agency-platform'); ?></p>
                    </form>
                </aside>

                <div class="tap-tours-content">
                    <?php if ($active_filters) : ?>
                        <div class="tap-tours-chips">
                            <?php foreach ($active_filters as $active_filter) : ?>
                                <a class="tap-tours-chip" href="<?php echo esc_url($active_filter['url']); ?>"><?php echo esc_html($active_filter['label']); ?><?php echo $tap_icon('close', 13); ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="tap-tours-toolbar">
                        <p class="tap-tours-result-count"><strong><?php echo esc_html((string) $total); ?></strong> <?php echo esc_html(_n('experiencia encontrada', 'experiencias encontradas', $total, 'travel-agency-platform')); ?></p>
                        <div class="tap-tours-toolbar-right">
                            <label class="screen-reader-text" for="tap-tours-sort"><?php esc_html_e('Ordenar resultados', 'travel-agency-platform'); ?></label>
                            <select class="tap-tours-sort" id="tap-tours-sort" name="sort" form="tap-tours-filters">
                                <option value="recommended" <?php selected($sort, 'recommended'); ?>><?php esc_html_e('Recomendados', 'travel-agency-platform'); ?></option>
                                <option value="newest" <?php selected($sort, 'newest'); ?>><?php esc_html_e('Más recientes', 'travel-agency-platform'); ?></option>
                                <option value="price_asc" <?php selected($sort, 'price_asc'); ?>><?php esc_html_e('Precio: menor a mayor', 'travel-agency-platform'); ?></option>
                                <option value="price_desc" <?php selected($sort, 'price_desc'); ?>><?php esc_html_e('Precio: mayor a menor', 'travel-agency-platform'); ?></option>
                                <option value="rating" <?php selected($sort, 'rating'); ?>><?php esc_html_e('Mejor calificación', 'travel-agency-platform'); ?></option>
                                <option value="name" <?php selected($sort, 'name'); ?>><?php esc_html_e('Nombre A-Z', 'travel-agency-platform'); ?></option>
                            </select>
                            <div class="tap-tours-view-toggle" role="group" aria-label="<?php echo esc_attr__('Vista de resultados', 'travel-agency-platform'); ?>">
                                <button type="button" class="tap-view-btn tap-tours-view-btn <?php echo 'grid' === $view ? 'active' : ''; ?>" data-view="grid" aria-pressed="<?php echo 'grid' === $view ? 'true' : 'false'; ?>" title="<?php echo esc_attr__('Cuadrícula', 'travel-agency-platform'); ?>"><?php echo $tap_icon('grid', 17); ?><span class="screen-reader-text"><?php esc_html_e('Cuadrícula', 'travel-agency-platform'); ?></span></button>
                                <button type="button" class="tap-view-btn tap-tours-view-btn <?php echo 'list' === $view ? 'active' : ''; ?>" data-view="list" aria-pressed="<?php echo 'list' === $view ? 'true' : 'false'; ?>" title="<?php echo esc_attr__('Lista', 'travel-agency-platform'); ?>"><?php echo $tap_icon('list', 17); ?><span class="screen-reader-text"><?php esc_html_e('Lista', 'travel-agency-platform'); ?></span></button>
                                <button type="button" class="tap-view-btn tap-tours-view-btn" data-view="map" aria-pressed="false" title="<?php echo esc_attr__('Mapa', 'travel-agency-platform'); ?>" <?php disabled($map_count < 1); ?>><?php echo $tap_icon('map', 17); ?><span class="screen-reader-text"><?php esc_html_e('Mapa', 'travel-agency-platform'); ?></span></button>
                            </div>
                        </div>
                    </div>

                    <?php if ($page_tours) : ?>
                        <div class="tap-tours-grid tap-listing-archive-grid <?php echo 'list' === $view ? 'tap-archive-list' : ''; ?>">
                            <?php foreach ($page_tours as $tour) : ?>
                                <article class="tap-tours-card">
                                    <a class="tap-tours-card-media" href="<?php echo esc_url($tour['url']); ?>" aria-label="<?php echo esc_attr($tour['title']); ?>">
                                        <?php if ($tour['image']) : ?>
                                            <?php echo $tour['image']; ?>
                                        <?php else : ?>
                                            <span class="tap-tours-placeholder tap-tours-placeholder--<?php echo esc_attr((string) (($tour['id'] % 3) + 1)); ?>" aria-hidden="true"><?php echo $tap_icon('map', 44); ?></span>
                                        <?php endif; ?>
                                        <?php if ($tour['featured']) : ?><span class="tap-tours-badge tap-tours-badge-featured"><?php esc_html_e('Destacado', 'travel-agency-platform'); ?></span><?php endif; ?>
                                        <?php if ($tour['difficulty_label'] !== '' || $tour['type_label'] !== '') : ?>
                                            <span class="tap-tours-badge tap-tours-badge-type"><?php echo esc_html($tour['difficulty_label'] !== '' ? $tour['difficulty_label'] : $tour['type_label']); ?></span>
                                        <?php endif; ?>
                                    </a>
                                    <div class="tap-tours-card-body">
                                        <div class="tap-tours-card-meta">
                                            <?php if ($tour['location'] !== '') : ?><span><?php echo $tap_icon('pin', 14); ?><?php echo esc_html($tour['location']); ?></span><?php endif; ?>
                                            <?php if ($tour['duration']['label'] !== '') : ?><span><?php echo $tap_icon('clock', 14); ?><?php echo esc_html($tour['duration']['label']); ?></span><?php endif; ?>
                                        </div>
                                        <h3 class="tap-tours-card-title"><a href="<?php echo esc_url($tour['url']); ?>"><?php echo esc_html($tour['title']); ?></a></h3>
                                        <?php if ($tour['excerpt'] !== '') : ?><p class="tap-tours-card-excerpt"><?php echo esc_html($tour['excerpt']); ?></p><?php endif; ?>
                                        <?php if ($tour['rating_count'] > 0) : ?>
                                            <div class="tap-tours-card-rating"><?php echo $tap_icon('star', 15); ?><span><?php echo esc_html(number_format($tour['rating_avg'], 1)); ?></span><small>(<?php echo esc_html((string) $tour['rating_count']); ?>)</small></div>
                                        <?php endif; ?>
                                        <div class="tap-tours-card-footer">
                                            <?php if ($tour['price_label'] !== '') : ?>
                                                <div class="tap-tours-price">
                                                    <small><?php esc_html_e('Desde', 'travel-agency-platform'); ?></small>
                                                    <strong><?php echo esc_html($tour['price_label']); ?></strong>
                                                    <span><?php esc_html_e('por persona', 'travel-agency-platform'); ?></span>
                                                </div>
                                            <?php else : ?>
                                                <div class="tap-tours-price"><small><?php esc_html_e('Precio', 'travel-agency-platform'); ?></small><strong><?php esc_html_e('Consultar', 'travel-agency-platform'); ?></strong></div>
                                            <?php endif; ?>
                                            <a class="tap-tours-cta" href="<?php echo esc_url($tour['url']); ?>"><?php esc_html_e('Ver tour', 'travel-agency-platform'); ?></a>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else : ?>
                        <div class="tap-tours-empty">
                            <div class="tap-tours-empty-icon"><?php echo $tap_icon('search', 25); ?></div>
                            <h2><?php esc_html_e('No encontramos tours con esos filtros', 'travel-agency-platform'); ?></h2>
                            <p><?php esc_html_e('Probá con otro destino, precio o duración. También podés limpiar la búsqueda y ver todas las experiencias.', 'travel-agency-platform'); ?></p>
                            <a class="tap-tours-cta" href="<?php echo esc_url($tap_page_url); ?>"><?php esc_html_e('Ver todos los tours', 'travel-agency-platform'); ?></a>
                        </div>
                    <?php endif; ?>

                    <div id="tap-map-wrap">
                        <div class="tap-tours-map-panel">
                            <div class="tap-tours-map-head">
                                <div>
                                    <h2><?php echo esc_html(sprintf(_n('%d tour en el mapa', '%d tours en el mapa', $map_count, 'travel-agency-platform'), $map_count)); ?></h2>
                                    <p><?php esc_html_e('Ubicaciones según el destino del tour.', 'travel-agency-platform'); ?></p>
                                </div>
                                <button type="button" class="tap-tours-map-close tap-map-close"><?php echo $tap_icon('close', 14); ?><?php esc_html_e('Ver lista', 'travel-agency-platform'); ?></button>
                            </div>
                            <div id="tap-map"></div>
                            <p class="tap-tours-map-note"><?php esc_html_e('Las ubicaciones marcadas como aproximadas se calculan a partir del destino del tour.', 'travel-agency-platform'); ?></p>
                        </div>
                    </div>

                    <textarea id="tap-map-data" hidden><?php echo esc_textarea((string) wp_json_encode($map_items)); ?></textarea>

                    <?php if ($pagination) : ?>
                        <div class="tap-tours-pagination"><?php echo wp_kses_post($pagination); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function ($) {
    'use strict';

    $(function () {
        var $grid = $('.tap-tours-grid');
        var $viewInputs = $('input[name="view"]');
        var $filterToggle = $('#tap-tours-filter-toggle');
        var $sidebar = $('#tap-tours-sidebar');

        function setListView(view) {
            if (view !== 'grid' && view !== 'list') {
                return;
            }
            $('.tap-tours-view-btn[data-view="grid"], .tap-tours-view-btn[data-view="list"]')
                .removeClass('active')
                .attr('aria-pressed', 'false');
            $('.tap-tours-view-btn[data-view="' + view + '"]')
                .addClass('active')
                .attr('aria-pressed', 'true');
            $grid.toggleClass('tap-archive-list', view === 'list');
            $viewInputs.val(view);
        }

        $('.tap-tours-view-btn[data-view="grid"], .tap-tours-view-btn[data-view="list"]').on('click', function () {
            setListView($(this).data('view'));
        });

        $('#tap-tours-sort').on('change', function () {
            var form = document.getElementById('tap-tours-filters');
            if (form) {
                form.submit();
            }
        });

        $filterToggle.on('click', function () {
            var isOpen = $sidebar.toggleClass('is-open').hasClass('is-open');
            $filterToggle.attr('aria-expanded', isOpen ? 'true' : 'false');
        });
    });
})(jQuery);
</script>

<?php get_footer(); ?>
