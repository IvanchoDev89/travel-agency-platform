<?php
defined('ABSPATH') || exit;
get_header();

$keyword    = sanitize_text_field(wp_unslash($_GET['keyword'] ?? ''));
$tour_type  = sanitize_text_field(wp_unslash($_GET['tour_type'] ?? ''));
$difficulty = sanitize_text_field(wp_unslash($_GET['difficulty'] ?? ''));
$sort       = sanitize_text_field(wp_unslash($_GET['sort'] ?? ''));
$view       = sanitize_text_field(wp_unslash($_GET['view'] ?? 'grid'));
$min_price  = floatval($_GET['min_price'] ?? 0);
$max_price  = floatval($_GET['max_price'] ?? 0);
$min_days   = intval($_GET['min_days'] ?? 0);

global $wp_query;
$total_posts = (int) $wp_query->found_posts;
$base_url    = get_post_type_archive_link('tap_tour');

$type_term = $tour_type ? get_term_by('slug', $tour_type, 'tap_tour_type') : null;
$diff_term = $difficulty ? get_term_by('slug', $difficulty, 'tap_tour_difficulty') : null;

$active_filters = [];
if ($keyword !== '')    $active_filters[] = ['key' => 'keyword', 'label' => sprintf(__('Búsqueda: %s', 'travel-agency-platform'), $keyword)];
if ($tour_type !== '')  $active_filters[] = ['key' => 'tour_type', 'label' => sprintf(__('Tipo: %s', 'travel-agency-platform'), $type_term ? $type_term->name : $tour_type)];
if ($difficulty !== '') $active_filters[] = ['key' => 'difficulty', 'label' => sprintf(__('Dificultad: %s', 'travel-agency-platform'), $diff_term ? $diff_term->name : $difficulty)];
if ($min_price > 0)     $active_filters[] = ['key' => 'min_price', 'label' => sprintf(__('Mín: %s', 'travel-agency-platform'), TAP_Currency::fmt0($min_price))];
if ($max_price > 0)     $active_filters[] = ['key' => 'max_price', 'label' => sprintf(__('Máx: %s', 'travel-agency-platform'), TAP_Currency::fmt0($max_price))];
if ($min_days > 0)      $active_filters[] = ['key' => 'min_days', 'label' => sprintf(__('%d+ días', 'travel-agency-platform'), $min_days)];

$current_args = [];
foreach (['keyword' => $keyword, 'tour_type' => $tour_type, 'difficulty' => $difficulty, 'sort' => $sort] as $k => $v) {
    if ($v !== '') $current_args[$k] = $v;
}
if ($min_price > 0) $current_args['min_price'] = $min_price;
if ($max_price > 0) $current_args['max_price'] = $max_price;
if ($min_days > 0)  $current_args['min_days'] = $min_days;
if ($view === 'list') $current_args['view'] = 'list';
$current_url = add_query_arg($current_args, $base_url);
?>
<div class="tap-listing-archive tap-tour-archive">

  <!-- Hero + quick search -->
  <section class="tap-listing-hero">
    <div class="tap-listing-hero-glow" aria-hidden="true"></div>
    <div class="tap-listing-hero-copy">
      <p class="tap-listing-hero-eyebrow"><?php esc_html_e('Explora Costa Rica', 'travel-agency-platform'); ?></p>
      <h1 class="tap-listing-hero-title"><?php post_type_archive_title(); ?></h1>
      <p class="tap-listing-hero-sub"><?php esc_html_e('Aventuras guiadas por locales: volcanes, selva, playas y cultura. Encuentra tu experiencia ideal.', 'travel-agency-platform'); ?></p>
    </div>

    <div class="tap-listing-quick-search tap-listing-quick-search--single">
      <div class="tap-listing-qs-field tap-listing-qs-field--wide">
        <label for="tap-qs-tour-keyword"><?php esc_html_e('Buscar', 'travel-agency-platform'); ?></label>
        <div class="tap-listing-qs-control">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <input form="tap-filter-form" type="text" id="tap-qs-tour-keyword" name="keyword" placeholder="<?php esc_attr_e('Tour, destino, actividad…', 'travel-agency-platform'); ?>" value="<?php echo esc_attr($keyword); ?>" autocomplete="off">
        </div>
      </div>
      <button type="submit" form="tap-filter-form" class="tap-btn tap-btn-primary tap-listing-qs-submit">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <?php esc_html_e('Buscar', 'travel-agency-platform'); ?>
      </button>
    </div>

    <div class="tap-listing-hero-meta">
      <span class="tap-listing-hero-pill">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>
        <?php echo esc_html(number_format_i18n($total_posts)); ?> <?php echo esc_html(_n('tour disponible', 'tours disponibles', $total_posts, 'travel-agency-platform')); ?>
      </span>
    </div>
  </section>

  <div class="tap-archive-layout">
    <!-- Sidebar filters -->
    <aside class="tap-archive-sidebar" id="tap-tour-filters">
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
          <h4><label for="tap-tour-type"><?php echo esc_html__('Tipo de tour', 'travel-agency-platform'); ?></label></h4>
          <select name="tour_type" id="tap-tour-type" class="tap-input">
            <option value=""><?php echo esc_html__('Todos los tipos', 'travel-agency-platform'); ?></option>
            <?php
            $tour_types = get_terms(['taxonomy' => 'tap_tour_type', 'hide_empty' => true]);
            if (!is_wp_error($tour_types)):
                foreach ($tour_types as $tt):
            ?>
            <option value="<?php echo esc_attr($tt->slug); ?>" <?php selected($tour_type, $tt->slug); ?>><?php echo esc_html($tt->name); ?> (<?php echo (int) $tt->count; ?>)</option>
            <?php
                endforeach;
            endif;
            ?>
          </select>
        </div>

        <div class="tap-filter-group">
          <h4><label for="tap-tour-difficulty"><?php echo esc_html__('Dificultad', 'travel-agency-platform'); ?></label></h4>
          <select name="difficulty" id="tap-tour-difficulty" class="tap-input">
            <option value=""><?php echo esc_html__('Cualquier nivel', 'travel-agency-platform'); ?></option>
            <?php
            $difficulties = get_terms(['taxonomy' => 'tap_tour_difficulty', 'hide_empty' => true]);
            if (!is_wp_error($difficulties)):
                foreach ($difficulties as $d):
            ?>
            <option value="<?php echo esc_attr($d->slug); ?>" <?php selected($difficulty, $d->slug); ?>><?php echo esc_html($d->name); ?></option>
            <?php
                endforeach;
            endif;
            ?>
          </select>
        </div>

        <div class="tap-filter-group">
          <h4><?php echo esc_html__('Precio por persona', 'travel-agency-platform'); ?></h4>
          <div class="tap-filter-range">
            <input type="number" name="min_price" placeholder="<?php esc_attr_e('Mín.', 'travel-agency-platform'); ?>" value="<?php echo $min_price ? esc_attr($min_price) : ''; ?>" class="tap-input" min="0" aria-label="<?php echo esc_attr__('Precio mínimo', 'travel-agency-platform'); ?>">
            <span class="tap-filter-range-sep">—</span>
            <input type="number" name="max_price" placeholder="<?php esc_attr_e('Máx.', 'travel-agency-platform'); ?>" value="<?php echo $max_price ? esc_attr($max_price) : ''; ?>" class="tap-input" min="0" aria-label="<?php echo esc_attr__('Precio máximo', 'travel-agency-platform'); ?>">
          </div>
        </div>

        <div class="tap-filter-group">
          <h4><label for="tap-tour-mindays"><?php echo esc_html__('Duración mínima', 'travel-agency-platform'); ?></label></h4>
          <select name="min_days" id="tap-tour-mindays" class="tap-input">
            <option value=""><?php echo esc_html__('Cualquier duración', 'travel-agency-platform'); ?></option>
            <?php foreach ([1,2,3,5,7] as $d): ?>
            <option value="<?php echo $d; ?>" <?php selected($min_days, $d); ?>><?php echo esc_html(sprintf(__('%d+ días', 'travel-agency-platform'), $d)); ?></option>
            <?php endforeach; ?>
          </select>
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
          <button type="button" class="tap-filter-mobile-toggle" data-tap-toggle="#tap-tour-filters" aria-expanded="false" aria-controls="tap-tour-filters">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
            <?php esc_html_e('Filtros', 'travel-agency-platform'); ?>
            <?php if (!empty($active_filters)): ?><span class="tap-filter-mobile-count"><?php echo count($active_filters); ?></span><?php endif; ?>
          </button>
          <span class="tap-archive-count"><?php echo esc_html(number_format_i18n($total_posts)); ?> <?php echo esc_html(_n('resultado', 'resultados', $total_posts, 'travel-agency-platform')); ?></span>
        </div>
        <div class="tap-archive-toolbar-right">
          <label class="tap-sort-label" for="tap-sort-select"><?php esc_html_e('Ordenar', 'travel-agency-platform'); ?></label>
          <select name="sort" id="tap-sort-select" class="tap-input tap-sort-select" form="tap-filter-form">
            <option value=""><?php echo esc_html__('Más recientes', 'travel-agency-platform'); ?></option>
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
          // Bulk prefetch: ratings and taxonomy terms used to cost a query per card.
          $tour_ids = array_map('intval', wp_list_pluck((array) $wp_query->posts, 'ID'));
          if ($tour_ids && class_exists('TAP_API')) {
              TAP_API::prime_rating_stats(array_map(function ($tour_id) {
                  return ['tap_tour', $tour_id];
              }, $tour_ids));
          }
          $terms_by_post = ['tap_location' => [], 'tap_tour_difficulty' => []];
          if ($tour_ids) {
              $tour_terms = wp_get_object_terms($tour_ids, array_keys($terms_by_post), ['fields' => 'all_with_object_id']);
              if (!is_wp_error($tour_terms)) {
                  foreach ($tour_terms as $tt) {
                      $terms_by_post[$tt->taxonomy][(int) $tt->object_id][] = $tt;
                  }
              }
          }
          $term_points = class_exists('TAP_Destination_Spots') ? TAP_Destination_Spots::term_points() : [];
          if (have_posts()): while (have_posts()): the_post();
          $id = get_the_ID();
          $price = floatval(get_post_meta($id, '_tap_tour_price_adult', true));
          $duration = (string) get_post_meta($id, '_tap_tour_duration', true);
          $dur_days = (int) get_post_meta($id, '_tap_tour_duration_days', true);
          $dur_hours = (int) get_post_meta($id, '_tap_tour_duration_hours', true);
          if ($duration === '' && ($dur_days > 0 || $dur_hours > 0)) {
              $parts = [];
              if ($dur_days > 0) $parts[] = $dur_days . ' ' . ($dur_days === 1 ? __('día', 'travel-agency-platform') : __('días', 'travel-agency-platform'));
              if ($dur_hours > 0) $parts[] = $dur_hours . 'h';
              $duration = implode(' ', $parts);
          }
          $diff_terms = $terms_by_post['tap_tour_difficulty'][$id] ?? [];
          $diff_label = $diff_terms ? $diff_terms[0]->name : '';
          $loc_terms = $terms_by_post['tap_location'][$id] ?? [];
          $location_name = $loc_terms ? $loc_terms[0]->name : '';
          $rating_stats = class_exists('TAP_API') ? TAP_API::get_rating_stats('tap_tour', $id) : ['avg' => 0, 'count' => 0];
          $rating_avg = (float) ($rating_stats['avg'] ?? 0);
          $rating_count = (int) ($rating_stats['count'] ?? 0);
          $is_featured = class_exists('TAP_Promotions') ? TAP_Promotions::is_featured($id) : false;

          $lat = get_post_meta($id, '_tap_tour_lat', true);
          $lng = get_post_meta($id, '_tap_tour_lng', true);
          if ($lat && $lng && is_numeric($lat) && is_numeric($lng)) {
              $map_lat = (float) $lat;
              $map_lng = (float) $lng;
          } elseif ($loc_terms && isset($term_points[$loc_terms[0]->slug])) {
              $map_lat = $term_points[$loc_terms[0]->slug][0];
              $map_lng = $term_points[$loc_terms[0]->slug][1];
          } else {
              $map_lat = null;
              $map_lng = null;
          }
          $map_data[] = [
              'title' => get_the_title(),
              'url'   => get_permalink(),
              'lat'   => $map_lat,
              'lng'   => $map_lng,
              'city'  => $location_name,
              'price' => number_format($price, 0),
              'price_suffix' => __('/ persona', 'travel-agency-platform'),
              'type'  => 'tap_tour',
              'img'   => get_the_post_thumbnail_url($id, 'medium'),
          ];
          $card_url = get_permalink();
        ?>
        <article class="tap-listing-card">
          <div class="tap-listing-card-img">
            <?php if (has_post_thumbnail()): ?>
              <?php the_post_thumbnail('large', ['loading' => 'lazy', 'sizes' => '(max-width: 768px) 100vw, (max-width: 1200px) 50vw, 33vw']); ?>
            <?php else: ?>
              <div class="tap-listing-card-placeholder" aria-hidden="true">
                <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="10" r="3"/><path d="M12 2a8 8 0 0 0-8 8c0 5.4 8 12 8 12s8-6.6 8-12a8 8 0 0 0-8-8z"/></svg>
              </div>
            <?php endif; ?>
            <div class="tap-listing-card-img-overlay" aria-hidden="true"></div>
            <div class="tap-listing-card-badges">
              <?php if ($is_featured): ?>
                <span class="tap-badge tap-tour-featured"><?php echo esc_html__('Destacado', 'travel-agency-platform'); ?></span>
              <?php endif; ?>
              <?php if ($diff_label): ?>
                <span class="tap-badge tap-tour-difficulty"><?php echo esc_html($diff_label); ?></span>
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
            <?php if ($location_name): ?>
            <p class="tap-listing-card-location">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
              <?php echo esc_html($location_name); ?>
            </p>
            <?php endif; ?>
            <?php if ($rating_count > 0): ?>
            <div class="tap-listing-card-rating-row">
              <span class="tap-listing-card-stars-inline" aria-hidden="true"><?php echo str_repeat('★', (int) round($rating_avg)) . str_repeat('☆', 5 - (int) round($rating_avg)); ?></span>
              <span class="tap-listing-card-rating-text"><?php echo esc_html(number_format($rating_avg, 1)); ?> <span class="tap-listing-card-rating-count">(<?php echo $rating_count; ?> <?php echo esc_html(_n('reseña', 'reseñas', $rating_count, 'travel-agency-platform')); ?>)</span></span>
            </div>
            <?php endif; ?>
            <?php if ($duration): ?>
            <p class="tap-listing-card-meta">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
              <?php echo esc_html($duration); ?>
            </p>
            <?php endif; ?>
            <p class="tap-listing-card-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt() ?: wp_strip_all_tags(get_the_content()), 16)); ?></p>
          </div>
          <div class="tap-listing-card-footer">
            <div class="tap-listing-card-price">
              <span class="tap-listing-card-price-from"><?php esc_html_e('Desde', 'travel-agency-platform'); ?></span>
              <div class="tap-listing-card-price-main">
                <?php if ($price > 0): ?>
                  <span class="tap-listing-card-price-amount"><?php echo esc_html(TAP_Currency::fmt0($price)); ?></span>
                  <span class="tap-listing-card-price-label"><?php esc_html_e('/ persona', 'travel-agency-platform'); ?></span>
                <?php else: ?>
                  <span class="tap-listing-card-price-consult"><?php esc_html_e('Consultar precio', 'travel-agency-platform'); ?></span>
                <?php endif; ?>
              </div>
            </div>
            <span class="tap-listing-card-cta"><?php esc_html_e('Ver tour', 'travel-agency-platform'); ?>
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
          <h3><?php echo esc_html__('No encontramos tours', 'travel-agency-platform'); ?></h3>
          <p><?php echo esc_html__('Prueba ajustando los filtros o ampliando la búsqueda.', 'travel-agency-platform'); ?></p>
          <a href="<?php echo esc_url($base_url); ?>" class="tap-btn tap-btn-primary"><?php esc_html_e('Limpiar filtros', 'travel-agency-platform'); ?></a>
        </div>
        <?php endif; ?>
      </div>

      <textarea id="tap-map-data" hidden><?php echo esc_html(wp_json_encode($map_data)); ?></textarea>

      <div id="tap-map-wrap">
        <div class="tap-map-header">
          <?php $map_count = count(array_filter($map_data, function ($m) { return $m['lat'] && $m['lng']; })); ?>
          <h3><?php echo esc_html($map_count); ?> <?php echo esc_html(_n('tour en el mapa', 'tours en el mapa', $map_count, 'travel-agency-platform')); ?></h3>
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
