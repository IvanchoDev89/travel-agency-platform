<?php
defined('ABSPATH') || exit;
get_header();

$keyword    = sanitize_text_field($_GET['keyword'] ?? '');
$tour_type  = sanitize_text_field($_GET['tour_type'] ?? '');
$difficulty = sanitize_text_field($_GET['difficulty'] ?? '');
$sort       = sanitize_text_field($_GET['sort'] ?? '');
$view       = sanitize_text_field($_GET['view'] ?? 'grid');
$min_price  = floatval($_GET['min_price'] ?? 0);
$max_price  = floatval($_GET['max_price'] ?? 0);
$min_days   = intval($_GET['min_days'] ?? 0);

global $wp_query;
$total_posts = $wp_query->found_posts;
?>
<section class="tap-tours-hero" style="background:linear-gradient(135deg,#0f766e 0%,#0d5c56 50%,#134e4a 100%);padding:4rem 0 3rem;color:#fff;">
  <div class="tap-container" style="max-width:1200px;margin:0 auto;padding:0 20px;">
    <p style="color:rgba(255,255,255,0.75);font-size:0.875rem;letter-spacing:0.1em;text-transform:uppercase;margin:0 0 12px;font-weight:500;"><?php esc_html_e('Explora Costa Rica', 'travel-agency-platform'); ?></p>
    <h1 style="font-size:clamp(2.25rem,5vw,3.5rem);font-weight:700;line-height:1.15;margin:0 0 16px;letter-spacing:-0.02em;"><?php esc_html_e('Tours y experiencias', 'travel-agency-platform'); ?></h1>
    <p style="font-size:1.2rem;line-height:1.7;color:rgba(255,255,255,0.85);max-width:600px;margin:0 0 32px;"><?php esc_html_e('Aventuras guiadas por locales: volcanes, selva, playas y cultura. Encuentra tu experiencia ideal.', 'travel-agency-platform'); ?></p>
    <form method="get" class="tap-tours-search" style="display:flex;gap:12px;max-width:520px;flex-wrap:wrap;">
      <input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">
      <div style="flex:1;min-width:240px;position:relative;">
        <svg style="position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#6b7280;" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="text" name="keyword" value="<?php echo esc_attr($keyword); ?>" placeholder="<?php esc_attr_e('Buscar tours, destinos...', 'travel-agency-platform'); ?>" style="width:100%;padding:14px 16px 14px 44px;border:none;border-radius:10px;font-size:1rem;box-shadow:0 4px 14px rgba(0,0,0,0.15);" aria-label="<?php esc_attr_e('Buscar tours', 'travel-agency-platform'); ?>">
      </div>
      <button type="submit" style="padding:14px 28px;background:#fff;color:#0f766e;font-weight:600;border:none;border-radius:10px;cursor:pointer;font-size:1rem;box-shadow:0 4px 14px rgba(0,0,0,0.15);"><?php esc_html_e('Buscar', 'travel-agency-platform'); ?></button>
    </form>
  </div>
</section>

<div class="tap-container" style="max-width:1400px;margin:0 auto;padding:2.5rem 20px;">
  <div class="tap-archive-layout" style="display:grid;grid-template-columns:280px 1fr;gap:40px;align-items:start;">
    <aside class="tap-archive-sidebar" style="background:#fff;border-radius:16px;padding:28px;box-shadow:0 1px 3px rgba(0,0,0,0.08);border:1px solid #e5e7eb;position:sticky;top:100px;">
      <form method="get" id="tap-filter-form">
        <input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">
        
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;padding-bottom:16px;border-bottom:1px solid #e5e7eb;">
          <h3 style="margin:0;font-size:1.125rem;font-weight:600;color:#1f2937;"><?php esc_html_e('Filtros', 'travel-agency-platform'); ?></h3>
          <a href="<?php echo esc_url(get_post_type_archive_link('tap_tour')); ?>" style="font-size:0.875rem;color:#0f766e;text-decoration:none;"><?php esc_html_e('Limpiar todo', 'travel-agency-platform'); ?></a>
        </div>

        <div class="tap-filter-group" style="margin-bottom:24px;">
          <label style="display:block;font-size:0.8rem;font-weight:600;color:#374151;margin-bottom:8px;text-transform:uppercase;letter-spacing:0.05em;"><?php echo esc_html__('Tipo de tour', 'travel-agency-platform'); ?></label>
          <select name="tour_type" class="tap-input" style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:0.95rem;background:#fff;">
            <option value=""><?php echo esc_html__('Todos los tipos', 'travel-agency-platform'); ?></option>
            <?php
            $tour_types = get_terms(['taxonomy' => 'tap_tour_type', 'hide_empty' => true]);
            foreach ((array) $tour_types as $tt):
            ?>
            <option value="<?php echo esc_attr($tt->slug); ?>" <?php selected($tour_type, $tt->slug); ?>><?php echo esc_html($tt->name); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="tap-filter-group" style="margin-bottom:24px;">
          <label style="display:block;font-size:0.8rem;font-weight:600;color:#374151;margin-bottom:8px;text-transform:uppercase;letter-spacing:0.05em;"><?php echo esc_html__('Dificultad', 'travel-agency-platform'); ?></label>
          <select name="difficulty" class="tap-input" style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:0.95rem;background:#fff;">
            <option value=""><?php echo esc_html__('Cualquier nivel', 'travel-agency-platform'); ?></option>
            <?php
            $difficulties = get_terms(['taxonomy' => 'tap_tour_difficulty', 'hide_empty' => true]);
            foreach ((array) $difficulties as $d):
            ?>
            <option value="<?php echo esc_attr($d->slug); ?>" <?php selected($difficulty, $d->slug); ?>><?php echo esc_html($d->name); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="tap-filter-group" style="margin-bottom:24px;">
          <label style="display:block;font-size:0.8rem;font-weight:600;color:#374151;margin-bottom:8px;text-transform:uppercase;letter-spacing:0.05em;"><?php echo esc_html__('Precio (USD)', 'travel-agency-platform'); ?></label>
          <div style="display:flex;align-items:center;gap:8px;">
            <input type="number" name="min_price" placeholder="<?php echo esc_attr__('Mín', 'travel-agency-platform'); ?>" value="<?php echo $min_price ?: ''; ?>" style="flex:1;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:0.95rem;">
            <span style="color:#9ca3af;">—</span>
            <input type="number" name="max_price" placeholder="<?php echo esc_attr__('Máx', 'travel-agency-platform'); ?>" value="<?php echo $max_price ?: ''; ?>" style="flex:1;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:0.95rem;">
          </div>
        </div>

        <div class="tap-filter-group" style="margin-bottom:28px;">
          <label style="display:block;font-size:0.8rem;font-weight:600;color:#374151;margin-bottom:8px;text-transform:uppercase;letter-spacing:0.05em;"><?php echo esc_html__('Duración mínima', 'travel-agency-platform'); ?></label>
          <select name="min_days" style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:0.95rem;background:#fff;">
            <option value=""><?php echo esc_html__('Cualquier duración', 'travel-agency-platform'); ?></option>
            <?php foreach ([1,2,3,5,7] as $d): ?>
            <option value="<?php echo $d; ?>" <?php selected($min_days, $d); ?>><?php echo sprintf(__('%d+ días', 'travel-agency-platform'), $d); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <button type="submit" style="width:100%;padding:14px;background:#0f766e;color:#fff;border:none;border-radius:10px;font-weight:600;font-size:1rem;cursor:pointer;"><?php echo esc_html__('Aplicar filtros', 'travel-agency-platform'); ?></button>
      </form>
    </aside>
    <div class="tap-archive-content">
      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;margin-bottom:24px;padding-bottom:16px;border-bottom:1px solid #e5e7eb;">
        <p style="margin:0;color:#6b7280;font-size:0.95rem;"><strong style="color:#1f2937;"><?php echo esc_html($total_posts); ?></strong> <?php esc_html_e('tours encontrados', 'travel-agency-platform'); ?></p>
        <div style="display:flex;align-items:center;gap:16px;">
          <select name="sort" class="tap-sort-select" form="tap-filter-form" style="padding:10px 36px 10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:0.9rem;background:#fff;cursor:pointer;">
            <option value=""><?php echo esc_html__('Más recientes', 'travel-agency-platform'); ?></option>
            <option value="price_asc" <?php selected($sort, 'price_asc'); ?>><?php echo esc_html__('Precio: menor a mayor', 'travel-agency-platform'); ?></option>
            <option value="price_desc" <?php selected($sort, 'price_desc'); ?>><?php echo esc_html__('Precio: mayor a menor', 'travel-agency-platform'); ?></option>
            <option value="rating" <?php selected($sort, 'rating'); ?>><?php echo esc_html__('Mejor calificación', 'travel-agency-platform'); ?></option>
            <option value="name" <?php selected($sort, 'name'); ?>><?php echo esc_html__('Nombre A-Z', 'travel-agency-platform'); ?></option>
          </select>
          <div class="tap-view-toggle" style="display:flex;border:1px solid #d1d5db;border-radius:8px;overflow:hidden;">
            <button type="button" class="tap-view-btn <?php echo $view !== 'list' ? 'active' : ''; ?>" data-view="grid" style="padding:10px 14px;border:none;background:<?php echo $view !== 'list' ? '#f3f4f6' : '#fff'; ?>;cursor:pointer;">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
            </button>
            <button type="button" class="tap-view-btn <?php echo $view === 'list' ? 'active' : ''; ?>" data-view="list" style="padding:10px 14px;border:none;background:<?php echo $view === 'list' ? '#f3f4f6' : '#fff'; ?>;cursor:pointer;border-left:1px solid #d1d5db;">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            </button>
            <button type="button" class="tap-view-btn" data-view="map" style="padding:10px 14px;border:none;background:#fff;cursor:pointer;border-left:1px solid #d1d5db;">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/></svg>
            </button>
          </div>
        </div>
      </div>

      <div class="tap-tour-grid <?php echo $view === 'list' ? 'tap-tour-list' : ''; ?>" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:28px;">
        <?php
          $map_data = [];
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
          $diff_terms = get_the_terms($id, 'tap_tour_difficulty');
          $diff_label = (is_array($diff_terms) && $diff_terms) ? $diff_terms[0]->name : '';
          $loc_terms = get_the_terms($id, 'tap_location');
          $location_name = (is_array($loc_terms) && $loc_terms) ? $loc_terms[0]->name : '';
          $rating_stats = class_exists('TAP_API') ? TAP_API::get_rating_stats('tap_tour', $id) : ['avg'=>0,'count'=>0];
          $rating_avg = (float) ($rating_stats['avg'] ?? 0);
          $rating_count = (int) ($rating_stats['count'] ?? 0);
          $is_featured = class_exists('TAP_Promotions') ? TAP_Promotions::is_featured($id) : false;
          
          $lat = get_post_meta($id, '_tap_tour_lat', true);
          $lng = get_post_meta($id, '_tap_tour_lng', true);
          if ($lat && $lng && is_numeric($lat) && is_numeric($lng)) {
              $map_lat = (float) $lat;
              $map_lng = (float) $lng;
          } elseif ($loc_terms && class_exists('TAP_Destination_Spots')) {
              $tp = TAP_Destination_Spots::term_points();
              if (isset($tp[$loc_terms[0]->slug])) {
                  $map_lat = $tp[$loc_terms[0]->slug][0];
                  $map_lng = $tp[$loc_terms[0]->slug][1];
              } else {
                  $map_lat = null; $map_lng = null;
              }
          } else {
              $map_lat = null; $map_lng = null;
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
        ?>
        <article class="tap-tour-card" style="background:#fff;border-radius:16px;overflow:hidden;border:1px solid #e5e7eb;transition:all 0.3s ease;display:flex;flex-direction:column;">
          <a href="<?php the_permalink(); ?>" style="display:block;position:relative;text-decoration:none;">
            <?php if (has_post_thumbnail()): ?>
              <?php the_post_thumbnail('large', ['style' => 'width:100%;height:220px;object-fit:cover;', 'loading' => 'lazy']); ?>
            <?php else: ?>
              <div style="width:100%;height:220px;background:linear-gradient(135deg,#e5e7eb,#d1d5db);display:flex;align-items:center;justify-content:center;font-size:3rem;">🗺️</div>
            <?php endif; ?>
            <?php if ($is_featured): ?>
              <span style="position:absolute;top:12px;right:12px;background:#f59e0b;color:#fff;padding:4px 10px;border-radius:6px;font-size:0.75rem;font-weight:600;"><?php esc_html_e('Destacado', 'travel-agency-platform'); ?></span>
            <?php endif; ?>
            <?php if ($diff_label): ?>
              <span style="position:absolute;top:12px;left:12px;background:rgba(255,255,255,0.95);color:#374151;padding:4px 10px;border-radius:6px;font-size:0.75rem;font-weight:500;"><?php echo esc_html($diff_label); ?></span>
            <?php endif; ?>
          </a>
          <div style="padding:20px;flex:1;display:flex;flex-direction:column;">
            <?php if ($location_name): ?>
              <p style="margin:0 0 8px;font-size:0.8rem;color:#6b7280;display:flex;align-items:center;gap:4px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <?php echo esc_html($location_name); ?>
              </p>
            <?php endif; ?>
            <h3 style="margin:0 0 10px;font-size:1.2rem;font-weight:600;line-height:1.4;"><a href="<?php the_permalink(); ?>" style="color:#1f2937;text-decoration:none;"><?php the_title(); ?></a></h3>
            <div style="display:flex;align-items:center;gap:16px;margin-bottom:12px;font-size:0.85rem;color:#6b7280;">
              <?php if ($duration): ?><span style="display:flex;align-items:center;gap:4px;">⏱ <?php echo esc_html($duration); ?></span><?php endif; ?>
              <?php if ($rating_count > 0): ?><span style="display:flex;align-items:center;gap:4px;">★ <?php echo esc_html(number_format($rating_avg, 1)); ?> <span style="color:#9ca3af;">(<?php echo $rating_count; ?>)</span></span><?php endif; ?>
            </div>
            <p style="margin:0 0 16px;color:#6b7280;font-size:0.9rem;line-height:1.6;flex:1;"><?php echo esc_html(wp_trim_words(get_the_excerpt() ?: get_the_content(), 15)); ?></p>
            <div style="display:flex;align-items:center;justify-content:space-between;padding-top:16px;border-top:1px solid #e5e7eb;">
              <div>
                <span style="font-size:0.75rem;color:#6b7280;"><?php esc_html_e('Desde', 'travel-agency-platform'); ?></span>
                <span style="font-size:1.35rem;font-weight:700;color:#0f766e;"><?php echo esc_html(TAP_Currency::fmt0($price)); ?></span>
              </div>
              <a href="<?php the_permalink(); ?>" style="padding:10px 20px;background:#0f766e;color:#fff;border-radius:8px;text-decoration:none;font-weight:500;font-size:0.9rem;"><?php esc_html_e('Ver tour', 'travel-agency-platform'); ?></a>
            </div>
          </div>
        </article>
        <?php endwhile; else: ?>
        <div style="grid-column:1/-1;text-align:center;padding:60px 20px;background:#f9fafb;border-radius:16px;">
          <div style="font-size:3rem;margin-bottom:16px;">🔍</div>
          <h3 style="margin:0 0 8px;color:#1f2937;"><?php esc_html_e('No encontramos tours', 'travel-agency-platform'); ?></h3>
          <p style="color:#6b7280;margin:0;"><?php esc_html_e('Intentá con otros filtros o limpiá la búsqueda.', 'travel-agency-platform'); ?></p>
        </div>
        <?php endif; ?>
      </div>

      <textarea id="tap-map-data" hidden><?php echo esc_html(wp_json_encode($map_data)); ?></textarea>

      <div id="tap-map-wrap" style="display:none;margin-top:32px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
          <h3 style="margin:0;"><?php echo esc_html(count(array_filter($map_data, function($m){return $m['lat'] && $m['lng'];}))); ?> <?php esc_html_e('tours en el mapa', 'travel-agency-platform'); ?></h3>
          <button type="button" class="tap-map-close" style="padding:8px 16px;background:#f3f4f6;border:none;border-radius:8px;cursor:pointer;"><?php esc_html_e('Ver lista', 'travel-agency-platform'); ?></button>
        </div>
        <div id="tap-map" style="height:500px;border-radius:16px;overflow:hidden;"></div>
      </div>

      <div style="margin-top:40px;display:flex;justify-content:center;">
        <?php the_posts_pagination([
          'mid_size' => 2,
          'prev_text' => '←',
          'next_text' => '→',
        ]); ?>
      </div>
    </div>
  </div>
</div>

<style>
.tap-tour-card:hover{box-shadow:0 20px 40px rgba(0,0,0,0.1);transform:translateY(-4px);}
@media(max-width:900px){.tap-archive-layout{grid-template-columns:1fr!important;}.tap-archive-sidebar{position:static!important;}}
</style>

<script>
jQuery(function($) {
  $('.tap-view-btn[data-view]').on('click', function() {
    var view = $(this).data('view');
    if (view === 'map') return;
    $('.tap-view-btn').removeClass('active').css('background','#fff');
    $(this).addClass('active').css('background','#f3f4f6');
    if (view === 'list') {
      $('.tap-tour-grid').css({'grid-template-columns':'1fr','gap':'20px'});
    } else {
      $('.tap-tour-grid').css({'grid-template-columns':'repeat(auto-fill,minmax(300px,1fr))','gap':'28px'});
    }
    $('input[name="view"]').val(view);
  });
  $('.tap-sort-select').on('change', function() {
    $('#tap-filter-form').submit();
  });
  var filterTimer;
  $('#tap-filter-form select, #tap-filter-form input[type="number"]').on('change', function() {
    clearTimeout(filterTimer);
    filterTimer = setTimeout(function() { $('#tap-filter-form').submit(); }, 300);
  });
});
</script>
<?php get_footer(); ?>
