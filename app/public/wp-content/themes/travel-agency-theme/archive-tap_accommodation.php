<?php
defined('ABSPATH') || exit;
get_header();

$keyword      = sanitize_text_field(wp_unslash($_GET['keyword'] ?? ''));
$check_in     = sanitize_text_field(wp_unslash($_GET['check_in'] ?? ''));
$check_out    = sanitize_text_field(wp_unslash($_GET['check_out'] ?? ''));
$guests       = intval($_GET['guests'] ?? 0);
$type_slug    = sanitize_text_field(wp_unslash($_GET['type'] ?? ''));
$amenities_sel = array_values(array_filter(array_map('sanitize_text_field', (array) wp_unslash($_GET['amenities'] ?? []))));
$sort         = sanitize_text_field(wp_unslash($_GET['sort'] ?? ''));
$view         = sanitize_text_field(wp_unslash($_GET['view'] ?? 'grid'));
$min_price    = floatval($_GET['min_price'] ?? 0);
$max_price    = floatval($_GET['max_price'] ?? 0);
$stars        = intval($_GET['stars'] ?? 0);

global $wp_query;
$total_posts = (int) $wp_query->found_posts;
$base_url    = get_post_type_archive_link('tap_accommodation');

$type_term = $type_slug ? get_term_by('slug', $type_slug, 'tap_property_type') : null;
$type_name = $type_term ? $type_term->name : $type_slug;

$amenity_names = [];
if (!empty($amenities_sel)) {
    $terms = get_terms(['taxonomy' => 'tap_amenity', 'slug' => $amenities_sel, 'hide_empty' => false]);
    if (!is_wp_error($terms)) {
        $amenity_names = wp_list_pluck($terms, 'name');
    }
}

$active_filters = [];
if ($keyword !== '')     $active_filters[] = ['key' => 'keyword', 'label' => sprintf(__('Destino: %s', 'travel-agency-platform'), $keyword)];
if ($check_in !== '')    $active_filters[] = ['key' => 'check_in', 'label' => sprintf(__('Llegada: %s', 'travel-agency-platform'), $check_in)];
if ($check_out !== '')   $active_filters[] = ['key' => 'check_out', 'label' => sprintf(__('Salida: %s', 'travel-agency-platform'), $check_out)];
if ($guests > 0)         $active_filters[] = ['key' => 'guests', 'label' => sprintf(__('Huéspedes: %d+', 'travel-agency-platform'), $guests)];
if ($type_slug !== '')   $active_filters[] = ['key' => 'type', 'label' => sprintf(__('Tipo: %s', 'travel-agency-platform'), $type_name)];
if ($stars > 0)          $active_filters[] = ['key' => 'stars', 'label' => sprintf(_n('%d estrella', '%d estrellas', $stars, 'travel-agency-platform'), $stars)];
if ($min_price > 0)      $active_filters[] = ['key' => 'min_price', 'label' => sprintf(__('Mín: %s', 'travel-agency-platform'), TAP_Currency::fmt0($min_price))];
if ($max_price > 0)      $active_filters[] = ['key' => 'max_price', 'label' => sprintf(__('Máx: %s', 'travel-agency-platform'), TAP_Currency::fmt0($max_price))];
if (!empty($amenities_sel)) $active_filters[] = ['key' => 'amenities', 'label' => sprintf(_n('%d amenidad', '%d amenidades', count($amenities_sel), 'travel-agency-platform'), count($amenities_sel))];

$current_args = [];
foreach (['keyword' => $keyword, 'check_in' => $check_in, 'check_out' => $check_out, 'type' => $type_slug, 'sort' => $sort] as $k => $v) {
    if ($v !== '') $current_args[$k] = $v;
}
if ($guests > 0) $current_args['guests'] = $guests;
if ($stars > 0) $current_args['stars'] = $stars;
if ($min_price > 0) $current_args['min_price'] = $min_price;
if ($max_price > 0) $current_args['max_price'] = $max_price;
if (!empty($amenities_sel)) $current_args['amenities'] = $amenities_sel;
if ($view === 'list') $current_args['view'] = 'list';
$current_url = add_query_arg($current_args, $base_url);
?>
<div class="tap-listing-archive">

  <!-- Hero + quick search -->
  <section class="tap-listing-hero">
    <div class="tap-listing-hero-glow" aria-hidden="true"></div>
    <div class="tap-listing-hero-copy">
      <p class="tap-listing-hero-eyebrow"><?php esc_html_e('Alojamientos', 'travel-agency-platform'); ?></p>
      <h1 class="tap-listing-hero-title"><?php post_type_archive_title(); ?></h1>
      <p class="tap-listing-hero-sub"><?php esc_html_e('Hoteles, villas, cabañas y más: encuentra el lugar ideal para tu viaje.', 'travel-agency-platform'); ?></p>
    </div>

    <div class="tap-listing-quick-search" id="tap-listing-quick-search">
      <div class="tap-listing-qs-field tap-listing-qs-field--wide">
        <label for="tap-qs-keyword"><?php esc_html_e('Destino', 'travel-agency-platform'); ?></label>
        <div class="tap-listing-qs-control">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <input form="tap-filter-form" type="text" id="tap-qs-keyword" name="keyword" placeholder="<?php esc_attr_e('Ciudad, propiedad…', 'travel-agency-platform'); ?>" value="<?php echo esc_attr($keyword); ?>" autocomplete="off">
        </div>
      </div>
      <div class="tap-listing-qs-field tap-listing-qs-field--dates" id="tap-listing-dates">
        <span class="tap-listing-qs-field-label"><?php esc_html_e('Fechas', 'travel-agency-platform'); ?></span>
        <div class="tap-listing-qs-control tap-listing-qs-dates">
          <input form="tap-filter-form" type="date" id="tap-qs-checkin" name="check_in" value="<?php echo esc_attr($check_in); ?>" min="<?php echo esc_attr(date('Y-m-d')); ?>" aria-label="<?php esc_attr_e('Llegada', 'travel-agency-platform'); ?>">
          <span class="tap-listing-qs-dates-sep" aria-hidden="true">→</span>
          <input form="tap-filter-form" type="date" id="tap-qs-checkout" name="check_out" value="<?php echo esc_attr($check_out); ?>" min="<?php echo esc_attr($check_in ? date('Y-m-d', strtotime($check_in . ' +1 day')) : date('Y-m-d', strtotime('+1 day'))); ?>" aria-label="<?php esc_attr_e('Salida', 'travel-agency-platform'); ?>">
        </div>
        <button type="button" class="tap-listing-qs-dates-btn" aria-haspopup="dialog" aria-expanded="false">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          <span class="tap-listing-qs-dates-summary"></span>
          <svg class="tap-listing-qs-dates-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
        </button>
        <div class="tap-datepicker" role="dialog" aria-modal="false" aria-label="<?php esc_attr_e('Seleccionar fechas', 'travel-agency-platform'); ?>" hidden></div>
      </div>
      <div class="tap-listing-qs-field tap-listing-qs-field--guests">
        <label for="tap-qs-guests"><?php esc_html_e('Huéspedes', 'travel-agency-platform'); ?></label>
        <div class="tap-listing-qs-control">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          <select form="tap-filter-form" id="tap-qs-guests" name="guests">
            <option value=""><?php esc_html_e('Cualquiera', 'travel-agency-platform'); ?></option>
            <?php foreach ([1,2,3,4,5,6,8,10] as $g): ?>
            <option value="<?php echo $g; ?>" <?php selected($guests, $g); ?>><?php echo $g; ?>+</option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <button type="submit" form="tap-filter-form" class="tap-btn tap-btn-primary tap-listing-qs-submit">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <?php esc_html_e('Buscar', 'travel-agency-platform'); ?>
      </button>
    </div>

    <div class="tap-listing-hero-meta">
      <span class="tap-listing-hero-pill">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        <?php echo esc_html(number_format_i18n($total_posts)); ?> <?php echo esc_html(_n('propiedad disponible', 'propiedades disponibles', $total_posts, 'travel-agency-platform')); ?>
      </span>
      <?php if ($check_in && $check_out): ?>
      <span class="tap-listing-hero-pill tap-listing-hero-pill--dates">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <?php echo esc_html($check_in); ?> → <?php echo esc_html($check_out); ?>
      </span>
      <?php endif; ?>
    </div>
  </section>

  <div class="tap-archive-layout">
    <!-- Sidebar: advanced filters -->
    <aside class="tap-archive-sidebar" id="tap-acc-filters">
      <form method="get" id="tap-filter-form" class="tap-archive-filter-card">
        <input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">

        <div class="tap-filter-card-head">
          <h2 class="tap-filter-card-title">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
            <?php esc_html_e('Filtros', 'travel-agency-platform'); ?>
          </h2>
          <?php if (!empty($active_filters)): ?>
            <a href="<?php echo esc_url($base_url); ?>" class="tap-filter-clear-link"><?php esc_html_e('Limpiar', 'travel-agency-platform'); ?></a>
          <?php endif; ?>
        </div>

        <div class="tap-filter-group">
          <h4><?php echo esc_html__('Tipo de propiedad', 'travel-agency-platform'); ?></h4>
          <select name="type" class="tap-input" aria-label="<?php echo esc_attr__('Tipo de propiedad', 'travel-agency-platform'); ?>">
            <option value=""><?php echo esc_html__('Todos los tipos', 'travel-agency-platform'); ?></option>
            <?php
            $types = get_terms(['taxonomy' => 'tap_property_type', 'hide_empty' => true]);
            if (!is_wp_error($types)):
                foreach ($types as $t):
            ?>
            <option value="<?php echo esc_attr($t->slug); ?>" <?php selected($type_slug, $t->slug); ?>><?php echo esc_html($t->name); ?> (<?php echo (int) $t->count; ?>)</option>
            <?php
                endforeach;
            endif;
            ?>
          </select>
        </div>

        <div class="tap-filter-group">
          <h4><?php echo esc_html__('Categoría', 'travel-agency-platform'); ?></h4>
          <div class="tap-filter-stars" role="group" aria-label="<?php echo esc_attr__('Cantidad de estrellas', 'travel-agency-platform'); ?>">
            <?php foreach ([5,4,3,2,1] as $s): ?>
            <label class="tap-filter-star-opt <?php echo $stars === $s ? 'is-active' : ''; ?>">
              <input type="radio" name="stars" value="<?php echo $s; ?>" <?php checked($stars, $s); ?>>
              <span class="tap-filter-star-label"><?php echo esc_html(str_repeat('★', $s)); ?></span>
            </label>
            <?php endforeach; ?>
            <label class="tap-filter-star-opt tap-filter-star-opt--any <?php echo $stars === 0 ? 'is-active' : ''; ?>">
              <input type="radio" name="stars" value="" <?php checked($stars, 0); ?>>
              <span class="tap-filter-star-label"><?php esc_html_e('Todas', 'travel-agency-platform'); ?></span>
            </label>
          </div>
        </div>

        <div class="tap-filter-group">
          <h4><?php echo esc_html__('Precio por noche', 'travel-agency-platform'); ?></h4>
          <div class="tap-filter-range">
            <input type="number" name="min_price" placeholder="<?php esc_attr_e('Mín.', 'travel-agency-platform'); ?>" value="<?php echo $min_price ? esc_attr($min_price) : ''; ?>" class="tap-input" min="0" aria-label="<?php echo esc_attr__('Precio mínimo por noche', 'travel-agency-platform'); ?>">
            <span class="tap-filter-range-sep">—</span>
            <input type="number" name="max_price" placeholder="<?php esc_attr_e('Máx.', 'travel-agency-platform'); ?>" value="<?php echo $max_price ? esc_attr($max_price) : ''; ?>" class="tap-input" min="0" aria-label="<?php echo esc_attr__('Precio máximo por noche', 'travel-agency-platform'); ?>">
          </div>
        </div>

        <div class="tap-filter-group">
          <h4><?php echo esc_html__('Amenidades', 'travel-agency-platform'); ?></h4>
          <div class="tap-filter-amenities">
            <?php
            $amenities_terms = get_terms(['taxonomy' => 'tap_amenity', 'hide_empty' => true]);
            if (!is_wp_error($amenities_terms)):
                foreach ($amenities_terms as $a):
            ?>
            <label class="tap-filter-check">
              <input type="checkbox" name="amenities[]" value="<?php echo esc_attr($a->slug); ?>" <?php checked(in_array($a->slug, $amenities_sel, true)); ?>>
              <span><?php echo esc_html($a->name); ?></span>
            </label>
            <?php
                endforeach;
            endif;
            ?>
          </div>
        </div>

        <div class="tap-filter-actions">
          <button type="submit" class="tap-btn tap-btn-primary tap-btn-block"><?php echo esc_html__('Aplicar filtros', 'travel-agency-platform'); ?></button>
          <a href="<?php echo esc_url($base_url); ?>" class="tap-btn tap-btn-ghost tap-btn-block"><?php echo esc_html__('Limpiar filtros', 'travel-agency-platform'); ?></a>
        </div>
      </form>
    </aside>

    <!-- Results -->
    <div class="tap-archive-content">
      <div class="tap-archive-toolbar">
        <div class="tap-archive-toolbar-left">
          <button type="button" class="tap-filter-mobile-toggle" data-tap-toggle="#tap-acc-filters" aria-expanded="false" aria-controls="tap-acc-filters">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
            <?php esc_html_e('Filtros', 'travel-agency-platform'); ?>
            <?php if (!empty($active_filters)): ?><span class="tap-filter-mobile-count"><?php echo count($active_filters); ?></span><?php endif; ?>
          </button>
          <span class="tap-archive-count"><?php echo esc_html(number_format_i18n($total_posts)); ?> <?php echo esc_html(_n('resultado', 'resultados', $total_posts, 'travel-agency-platform')); ?></span>
        </div>
        <div class="tap-archive-toolbar-right">
          <label class="tap-sort-label" for="tap-sort-select"><?php esc_html_e('Ordenar', 'travel-agency-platform'); ?></label>
          <select name="sort" id="tap-sort-select" class="tap-input tap-sort-select" form="tap-filter-form">
            <option value=""><?php echo esc_html__('Más relevantes', 'travel-agency-platform'); ?></option>
            <option value="price_asc" <?php selected($sort, 'price_asc'); ?>><?php echo esc_html__('Precio: menor a mayor', 'travel-agency-platform'); ?></option>
            <option value="price_desc" <?php selected($sort, 'price_desc'); ?>><?php echo esc_html__('Precio: mayor a menor', 'travel-agency-platform'); ?></option>
            <option value="rating" <?php selected($sort, 'rating'); ?>><?php echo esc_html__('Mejor calificación', 'travel-agency-platform'); ?></option>
            <option value="name" <?php selected($sort, 'name'); ?>><?php echo esc_html__('Nombre A-Z', 'travel-agency-platform'); ?></option>
          </select>
          <div class="tap-view-toggle" role="group" aria-label="<?php esc_attr_e('Cambiar vista', 'travel-agency-platform'); ?>">
            <button type="button" class="tap-view-btn <?php echo $view !== 'list' ? 'active' : ''; ?>" data-view="grid" title="<?php esc_attr_e('Cuadrícula', 'travel-agency-platform'); ?>" aria-pressed="<?php echo $view !== 'list' ? 'true' : 'false'; ?>">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
            </button>
            <button type="button" class="tap-view-btn <?php echo $view === 'list' ? 'active' : ''; ?>" data-view="list" title="<?php esc_attr_e('Lista', 'travel-agency-platform'); ?>" aria-pressed="<?php echo $view === 'list' ? 'true' : 'false'; ?>">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            </button>
            <button type="button" class="tap-view-btn" data-view="map" title="<?php esc_attr_e('Mapa', 'travel-agency-platform'); ?>" aria-pressed="false">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/></svg>
            </button>
          </div>
        </div>
      </div>

      <?php if (!empty($active_filters)): ?>
      <div class="tap-active-filters" aria-label="<?php esc_attr_e('Filtros activos', 'travel-agency-platform'); ?>">
        <span class="tap-active-filters-label"><?php esc_html_e('Filtros activos:', 'travel-agency-platform'); ?></span>
        <?php foreach ($active_filters as $f): ?>
          <a class="tap-filter-chip" href="<?php echo esc_url(remove_query_arg($f['key'], $current_url)); ?>" title="<?php esc_attr_e('Quitar filtro', 'travel-agency-platform'); ?>">
            <?php echo esc_html($f['label']); ?>
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </a>
        <?php endforeach; ?>
        <a class="tap-filter-chip tap-filter-chip-clear" href="<?php echo esc_url($base_url); ?>"><?php esc_html_e('Quitar todos', 'travel-agency-platform'); ?></a>
      </div>
      <?php endif; ?>

      <div class="tap-listing-archive-grid <?php echo $view === 'list' ? 'tap-archive-list' : ''; ?>">
        <?php
          $map_data = [];
          // Prime everything the cards need in bulk: per-card rooms (N+1) and
          // per-card rating queries were the slow part of this archive.
          $acc_ids = array_map('intval', wp_list_pluck((array) $wp_query->posts, 'ID'));
          $rooms_by_acc = TAP_Post_Types::get_accommodation_rooms_bulk($acc_ids);
          $amenities_by_acc = [];
          if ($acc_ids) {
              $acc_amenities = wp_get_object_terms($acc_ids, 'tap_amenity', ['fields' => 'all_with_object_id']);
              if (!is_wp_error($acc_amenities)) {
                  foreach ($acc_amenities as $acc_term) {
                      $amenities_by_acc[(int) $acc_term->object_id][] = $acc_term->name;
                  }
              }
          }
          if (class_exists('TAP_API') && $acc_ids) {
              TAP_API::prime_rating_stats(array_map(function ($acc_id) {
                  return ['tap_accommodation', $acc_id];
              }, $acc_ids));
          }
          if (have_posts()): while (have_posts()): the_post();
          $id = get_the_ID();
          $type = get_post_meta($id, '_tap_acc_type', true);
          $type_labels = ['hotel' => 'Hotel', 'hostel' => 'Hostel', 'resort' => 'Resort', 'villa' => 'Villa', 'cabin' => 'Cabin', 'apartment' => 'Apartment', 'boutique' => 'Boutique', 'eco' => 'Eco-Lodge'];
          $stars_val = (int) get_post_meta($id, '_tap_acc_stars', true);
          $city = get_post_meta($id, '_tap_acc_city', true);
          $country = get_post_meta($id, '_tap_acc_country', true);
          $price = floatval(get_post_meta($id, '_tap_acc_price_per_night', true));
          $rooms = $rooms_by_acc[$id] ?? [];
          $rooms_count = count($rooms);
          $max_occ = 0;
          foreach ($rooms as $room) {
            $occ = (int) get_post_meta($room->ID, '_tap_room_max_occupancy', true);
            if ($occ > $max_occ) $max_occ = $occ;
          }
          if (!$price && !empty($rooms) && $rooms[0]) {
            $price = floatval(get_post_meta($rooms[0]->ID, '_tap_room_price_per_night', true));
          }
          $amenities = $amenities_by_acc[$id] ?? [];
          $rating_stats = TAP_API::get_rating_stats('tap_accommodation', $id);
          $rating_avg = (float) $rating_stats['avg'];
          $rating_count = (int) $rating_stats['count'];

          list($map_lat, $map_lng) = TAP_Post_Types::get_accommodation_coords($id, false);
          $card_url = get_permalink() . ($check_in ? '?check_in=' . urlencode($check_in) . '&check_out=' . urlencode($check_out) . '&guests=' . $guests : '');
          $map_data[] = [
            'title' => get_the_title(),
            'url'   => $card_url,
            'lat'   => $map_lat,
            'lng'   => $map_lng,
            'city'  => $city,
            'price' => number_format($price, 0),
            'img'   => get_the_post_thumbnail_url($id, 'thumbnail'),
          ];
        ?>
        <article class="tap-listing-card <?php echo $view === 'list' ? 'tap-listing-card-list' : ''; ?>">
            <div class="tap-listing-card-img">
              <?php if (has_post_thumbnail()): ?>
                <?php the_post_thumbnail('medium_large', ['loading' => 'lazy', 'sizes' => '(max-width: 768px) 100vw, (max-width: 1200px) 50vw, 33vw']); ?>
              <?php else: ?>
                <div class="tap-listing-card-placeholder" aria-hidden="true">
                  <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 21h18"/><path d="M5 21V7l8-4 8 4v14"/><path d="M9 21v-8h6v8"/></svg>
                </div>
              <?php endif; ?>
              <div class="tap-listing-card-img-overlay" aria-hidden="true"></div>
              <div class="tap-listing-card-badges">
                <?php if ($type): ?>
                  <span class="tap-badge tap-badge-primary"><?php echo esc_html($type_labels[$type] ?? $type); ?></span>
                <?php endif; ?>
                <?php if ($stars_val): ?>
                  <span class="tap-listing-card-stars-badge" aria-label="<?php echo esc_attr(sprintf(_n('%d estrella', '%d estrellas', $stars_val, 'travel-agency-platform'), $stars_val)); ?>"><?php echo esc_html(str_repeat('★', $stars_val)); ?></span>
                <?php endif; ?>
              </div>
              <?php echo tap_fav_button(); ?>
            </div>
            <div class="tap-listing-card-body">
              <div class="tap-listing-card-top">
                <h3 class="tap-listing-card-title"><?php the_title(); ?></h3>
                <?php if ($rating_avg > 0): ?>
                <span class="tap-listing-card-score" title="<?php echo esc_attr(sprintf(__('Calificación %s de 5', 'travel-agency-platform'), number_format_i18n($rating_avg, 1))); ?>"><?php echo esc_html(number_format($rating_avg, 1)); ?></span>
                <?php endif; ?>
              </div>
              <?php if ($city || $country): ?>
              <p class="tap-listing-card-location">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <?php echo esc_html(implode(', ', array_filter([$city, $country]))); ?>
              </p>
              <?php endif; ?>
              <?php if ($rating_count > 0): ?>
              <div class="tap-listing-card-rating-row">
                <span class="tap-listing-card-stars-inline" aria-hidden="true"><?php echo str_repeat('★', (int) round($rating_avg)) . str_repeat('☆', 5 - (int) round($rating_avg)); ?></span>
                <span class="tap-listing-card-rating-text"><?php echo esc_html(number_format($rating_avg, 1)); ?> <span class="tap-listing-card-rating-count">(<?php echo $rating_count; ?> <?php echo esc_html(_n('reseña', 'reseñas', $rating_count, 'travel-agency-platform')); ?>)</span></span>
              </div>
              <?php endif; ?>
              <?php if ($rooms_count || $max_occ): ?>
              <p class="tap-listing-card-rooms">
                <?php if ($rooms_count): ?>
                  <span><?php echo esc_html(sprintf(_n('%d habitación', '%d habitaciones', $rooms_count, 'travel-agency-platform'), $rooms_count)); ?></span>
                <?php endif; ?>
                <?php if ($max_occ): ?>
                  <span><?php echo esc_html(sprintf(__('hasta %d huéspedes', 'travel-agency-platform'), $max_occ)); ?></span>
                <?php endif; ?>
              </p>
              <?php endif; ?>
              <?php if (!empty($amenities) && !is_wp_error($amenities)): ?>
              <div class="tap-listing-card-amenities">
                <?php foreach (array_slice($amenities, 0, 4) as $a): ?>
                  <span><?php echo esc_html($a); ?></span>
                <?php endforeach; ?>
                <?php if (count($amenities) > 4): ?><span class="tap-listing-card-amenity-more">+<?php echo count($amenities) - 4; ?></span><?php endif; ?>
              </div>
              <?php endif; ?>
              <?php if ($view === 'list'): ?>
              <p class="tap-listing-card-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt() ?: wp_strip_all_tags(get_the_content()), 22)); ?></p>
              <?php endif; ?>
            </div>
            <div class="tap-listing-card-footer">
              <div class="tap-listing-card-price">
                <span class="tap-listing-card-price-from"><?php esc_html_e('Desde', 'travel-agency-platform'); ?></span>
                <div class="tap-listing-card-price-main">
                  <?php if ($price > 0): ?>
                    <span class="tap-listing-card-price-amount"><?php echo esc_html(TAP_Currency::fmt0($price)); ?></span>
                    <span class="tap-listing-card-price-label"><?php esc_html_e('/ noche', 'travel-agency-platform'); ?></span>
                  <?php else: ?>
                    <span class="tap-listing-card-price-consult"><?php esc_html_e('Consultar precio', 'travel-agency-platform'); ?></span>
                  <?php endif; ?>
                </div>
              </div>
              <span class="tap-listing-card-cta"><?php esc_html_e('Ver disponibilidad', 'travel-agency-platform'); ?>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
              </span>
            </div>
            <a class="tap-listing-card-link" href="<?php echo esc_url($card_url); ?>" aria-label="<?php echo esc_attr(sprintf(__('Ver %s', 'travel-agency-platform'), get_the_title())); ?>"></a>
        </article>
        <?php endwhile; else: ?>
        <div class="tap-empty tap-empty--listing">
          <div class="tap-empty-icon" aria-hidden="true">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
          </div>
          <h3><?php echo esc_html__('No encontramos alojamientos', 'travel-agency-platform'); ?></h3>
          <p><?php echo esc_html__('Prueba ajustando los filtros, cambiando las fechas o ampliando el destino.', 'travel-agency-platform'); ?></p>
          <a href="<?php echo esc_url($base_url); ?>" class="tap-btn tap-btn-primary"><?php esc_html_e('Limpiar filtros', 'travel-agency-platform'); ?></a>
        </div>
        <?php endif; ?>
      </div>

      <textarea id="tap-map-data" hidden><?php echo esc_html(wp_json_encode($map_data)); ?></textarea>

      <div id="tap-map-wrap">
        <div class="tap-map-header">
          <h3><?php echo esc_html(count($map_data)); ?> <?php echo esc_html(_n('propiedad en el mapa', 'propiedades en el mapa', count($map_data), 'travel-agency-platform')); ?></h3>
          <button type="button" class="tap-map-close"><?php echo esc_html__('Ver lista', 'travel-agency-platform'); ?></button>
        </div>
        <div id="tap-map"></div>
      </div>

      <?php the_posts_pagination([
        'mid_size' => 2,
        'prev_text' => '&larr;',
        'next_text' => '&rarr;',
        'class' => 'tap-pagination',
      ]); ?>
    </div>
  </div>
</div>

<?php get_footer(); ?>
