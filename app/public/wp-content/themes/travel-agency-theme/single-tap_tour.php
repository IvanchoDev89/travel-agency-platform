<?php
/**
 * Generic single template for bookable services (tour, transport, car rental, boat, package).
 * Routed via template_include for tap_tour, tap_transport, tap_car_rental, tap_boat, tap_package.
 */
defined('ABSPATH') || exit;
get_header();

$pt        = get_post_type();
$id        = get_the_ID();

// Reopening a booking via "Volver a reservar" prefills the same date, party
// size and departure so the traveller only confirms.
$raw_prefill_date = (isset($_GET['check_in']) && is_string($_GET['check_in']))
    ? sanitize_text_field(wp_unslash($_GET['check_in'])) : '';
$prefill_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw_prefill_date) && $raw_prefill_date >= current_time('Y-m-d')
    ? $raw_prefill_date : '';
$prefill_adults = (isset($_GET['adults']) && is_scalar($_GET['adults']))
    ? max(1, min(20, absint($_GET['adults']))) : 1;
$prefill_children = (isset($_GET['children']) && is_scalar($_GET['children']))
    ? max(0, min(10, absint($_GET['children']))) : 0;
$prefill_slot = (isset($_GET['slot_id']) && is_scalar($_GET['slot_id'])) ? absint($_GET['slot_id']) : 0;

$type_info = TAP_Post_Types::get_service_types();
$type_label = $type_info[$pt] ?? ucfirst(str_replace('tap_', '', $pt));

if (!TAP_Approval::is_service_visible($id, $pt)) {
    get_sidebar();
    echo '<div class="tap-agency-pending"><p>' . esc_html__('Este servicio aún no está disponible públicamente.', 'travel-agency-platform') . '</p></div>';
    get_footer();
    return;
}

$agency_meta = [
    'tap_tour'       => '_tap_tour_agency_id',
    'tap_transport'  => '_tap_trans_agency_id',
    'tap_car_rental' => '_tap_car_agency_id',
    'tap_boat'       => '_tap_boat_agency_id',
    'tap_package'    => '_tap_pkg_agency_id',
    'tap_equipment'  => '_tap_eq_agency_id',
];
$price_meta = [
    'tap_tour'       => '_tap_tour_price_adult',
    'tap_transport'  => '_tap_trans_price',
    'tap_car_rental' => '_tap_car_price_per_day',
    'tap_boat'       => '_tap_boat_price_half',
    'tap_package'    => '_tap_pkg_price',
    'tap_equipment'  => '_tap_eq_price_day',
];
$unit_label = [
    'tap_tour'       => __('per adult', 'travel-agency-platform'),
    'tap_transport'  => '',
    'tap_car_rental' => __('per day', 'travel-agency-platform'),
    'tap_boat'       => '',
    'tap_package'    => __('per person', 'travel-agency-platform'),
    'tap_equipment'  => __('per day', 'travel-agency-platform'),
];

$price_key = $price_meta[$pt] ?? '';
$price     = $price_key ? floatval(get_post_meta($id, $price_key, true)) : 0;
$child_price = 'tap_tour' === $pt ? floatval(get_post_meta($id, '_tap_tour_price_child', true)) : 0;
// Must match TAP_Booking_Pricing::calculate_price() or the estimate is lower
// than the amount actually charged at checkout.
$child_factor = 'tap_experience' === $pt ? 0.5 : 0.7;

$agency = null;
if (isset($agency_meta[$pt])) {
    $aid = get_post_meta($id, $agency_meta[$pt], true);
    if ($aid) $agency = get_post($aid);
}

$needs_out = 'tap_car_rental' === $pt;
$needs_guests = in_array($pt, ['tap_tour', 'tap_package'], true);
$needs_date = in_array($pt, ['tap_tour', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_equipment'], true);

$badge = $agency ? __('Verificada', 'travel-agency-platform') : '';
?>

<?php
$dest_terms = wp_get_post_terms($id, 'tap_location');
$deepest = null;
$highest = -1;
if (is_array($dest_terms) && $dest_terms) {
    foreach ($dest_terms as $dt) {
        $dlv = class_exists('TAP_Destinations') ? TAP_Destinations::term_level($dt->term_id) : null;
        $dlv = $dlv !== null ? $dlv : 0;
        if ($dlv > $highest) {
            $highest = $dlv;
            $deepest = $dt;
        }
    }
}
$gallery_raw = (string) get_post_meta($id, '_tap_tour_gallery', true);
$gallery_ids = $gallery_raw ? array_filter(array_map('absint', explode(',', $gallery_raw))) : [];
$rating_avg = (float) get_post_meta($id, '_tap_rating_avg', true);
$rating_count = (int) get_post_meta($id, '_tap_rating_count', true);
$difficulty = (string) get_post_meta($id, '_tap_tour_difficulty', true);
$difficulty_labels = ['easy' => __('Fácil', 'travel-agency-platform'), 'moderate' => __('Moderado', 'travel-agency-platform'), 'hard' => __('Difícil', 'travel-agency-platform'), 'extreme' => __('Extremo', 'travel-agency-platform')];
?>

<div class="tap-tour-hero">
    <div class="tap-tour-hero-media">
        <?php if (has_post_thumbnail()): ?>
            <?php the_post_thumbnail('large', ['class' => 'tap-tour-hero-img']); ?>
        <?php else: ?>
            <div class="tap-tour-hero-img tap-tour-hero-placeholder"></div>
        <?php endif; ?>
        <div class="tap-tour-hero-overlay"></div>
        <div class="tap-tour-hero-content">
            <div class="tap-tour-hero-badges">
                <span class="tap-badge tap-badge-primary"><?php esc_html_e('Tour', 'travel-agency-platform'); ?></span>
                <?php if ($difficulty && isset($difficulty_labels[$difficulty])): ?>
                    <span class="tap-badge tap-badge-outline"><?php echo esc_html($difficulty_labels[$difficulty]); ?></span>
                <?php endif; ?>
                <?php if (get_post_meta($id, '_tap_tour_carbon_offset', true)): ?>
                    <span class="tap-badge tap-badge-eco">🌿 <?php esc_html_e('Carbono compensado', 'travel-agency-platform'); ?></span>
                <?php endif; ?>
            </div>
            <h1 class="tap-tour-hero-title"><?php the_title(); ?></h1>
            <div class="tap-tour-hero-meta">
                <?php if ($deepest): ?>
                    <span class="tap-tour-hero-meta-item">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <?php echo esc_html($deepest->name); ?>
                    </span>
                <?php endif; ?>
                <?php if ($agency): ?>
                    <span class="tap-tour-hero-meta-item">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <?php echo esc_html($agency->post_title); ?>
                        <?php if ('1' === get_post_meta($agency->ID, '_tap_agency_verified', true)): ?>
                            <span class="tap-verified-badge" title="<?php esc_attr_e('Verified agency', 'travel-agency-platform'); ?>">&#10003;</span>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
                <?php if ($rating_count > 0): ?>
                    <span class="tap-tour-hero-meta-item tap-tour-hero-rating">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="#f59e0b" stroke="#f59e0b" stroke-width="1"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                        <?php echo esc_html(number_format($rating_avg, 1)); ?> <small>(<?php echo (int) $rating_count; ?>)</small>
                    </span>
                <?php endif; ?>
                <?php echo tap_fav_button($id, 'tap-fav-hero'); ?>
            </div>
        </div>
    </div>
    <div class="tap-tour-mobile-cta">
        <span class="tap-tour-mobile-price"><?php echo esc_html(TAP_Currency::fmt0($price)); ?> <small><?php esc_html_e('por adulto', 'travel-agency-platform'); ?></small></span>
        <button type="button" class="tap-btn tap-btn-primary tap-tour-mobile-book-btn" onclick="document.getElementById('tap-booking-widget').scrollIntoView({behavior:'smooth',block:'start'});"><?php esc_html_e('Reservar', 'travel-agency-platform'); ?></button>
    </div>
    <?php if (!empty($gallery_ids)): ?>
    <div class="tap-tour-hero-thumbs">
        <?php foreach (array_slice($gallery_ids, 0, 5) as $gimg): ?>
            <?php if (!wp_get_attachment_image_src($gimg, 'medium')) continue; ?>
            <div class="tap-tour-hero-thumb">
                <?php echo wp_get_attachment_image($gimg, 'medium', false, ['loading' => 'lazy', 'decoding' => 'async', 'alt' => '']); ?>
            </div>
        <?php endforeach; ?>
        <?php if (count($gallery_ids) > 5): ?>
            <div class="tap-tour-hero-thumb tap-tour-hero-thumb-more">
                <span>+<?php echo count($gallery_ids) - 5; ?></span>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($deepest && class_exists('TAP_Destinations')): ?>
    <div class="tap-tour-breadcrumb">
        <div class="tap-container">
            <nav class="tap-breadcrumb" aria-label="<?php esc_attr_e('Breadcrumb', 'travel-agency-platform'); ?>"><?php echo esc_html(TAP_Destinations::breadcrumb($deepest->term_id)); ?></nav>
        </div>
    </div>
<?php endif; ?>

<div class="tap-container" id="main-content">
    <div class="tap-acc-layout">
    <div class="tap-acc-main">
      <div class="tap-acc-content">
        <h2><?php esc_html_e('Sobre esta experiencia', 'travel-agency-platform'); ?></h2>
        <div class="tap-acc-description">
          <?php the_content(); ?>
        </div>
        <?php
        $specs = [];
        if ('tap_tour' === $pt) {
            $tour_duration = class_exists('TAP_Tour_Info')
                ? TAP_Tour_Info::duration_label($id)
                : (string) get_post_meta($id, '_tap_tour_duration', true);
            if ('' !== trim((string) $tour_duration)) {
                $specs[] = [__('Duración', 'travel-agency-platform'), $tour_duration];
            }
            foreach (['_tap_tour_departure_city' => __('Salida', 'travel-agency-platform'), '_tap_tour_meeting_point' => __('Punto de encuentro', 'travel-agency-platform')] as $k => $l) {
                $v = get_post_meta($id, $k, true);
                if ($v) $specs[] = [$l, $v];
            }
            if (class_exists('TAP_Tour_Info')) {
                $tour_languages = TAP_Tour_Info::languages($id);
                if ($tour_languages) {
                    $specs[] = [__('Idiomas', 'travel-agency-platform'), implode(', ', $tour_languages)];
                }
            }
        }
        if ('tap_transport' === $pt) {
            foreach (['_tap_trans_from' => __('Desde', 'travel-agency-platform'), '_tap_trans_to' => __('Hasta', 'travel-agency-platform'), '_tap_trans_vehicle' => __('Vehículo', 'travel-agency-platform')] as $k => $l) {
                $v = get_post_meta($id, $k, true);
                if ($v) $specs[] = [$l, $v];
            }
        }
        if ('tap_car_rental' === $pt) {
            foreach (['_tap_car_type' => __('Tipo', 'travel-agency-platform'), '_tap_car_transmission' => __('Transmisión', 'travel-agency-platform'), '_tap_car_seats' => __('Asientos', 'travel-agency-platform')] as $k => $l) {
                $v = get_post_meta($id, $k, true);
                if ($v) $specs[] = [$l, $v];
            }
        }
        if ('tap_boat' === $pt) {
            foreach (['_tap_boat_capacity' => __('Capacidad', 'travel-agency-platform'), '_tap_boat_route' => __('Ruta', 'travel-agency-platform')] as $k => $l) {
                $v = get_post_meta($id, $k, true);
                if ($v) $specs[] = [$l, $v];
            }
        }
        if (!empty($specs)):
        ?>
        <div class="tap-acc-facts">
          <?php foreach ($specs as [$label, $value]): ?>
            <div class="tap-acc-fact"><strong><?php echo esc_html($label); ?></strong><span><?php echo esc_html($value); ?></span></div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ('tap_tour' === $pt): ?>
        <?php
        $tour_highlights = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) get_post_meta($id, '_tap_tour_highlights', true))));
        if ($tour_highlights):
        ?>
        <div class="tap-acc-section tap-tour-highlights">
          <h2><?php esc_html_e('Puntos destacados', 'travel-agency-platform'); ?></h2>
          <ul class="tap-tour-highlight-list">
            <?php foreach ($tour_highlights as $highlight): ?>
              <li><?php echo esc_html($highlight); ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php endif; ?>

        <?php
        $tour_itinerary = class_exists('TAP_Tour_Info') ? TAP_Tour_Info::itinerary_rows($id) : [];
        if ($tour_itinerary):
            $days = [];
            foreach ($tour_itinerary as $stop) {
                $days[(int) $stop['day']][] = $stop;
            }
            ksort($days);
        ?>
        <details class="tap-acc-section tap-tour-itinerary tap-collapse">
          <summary class="tap-collapse-summary">
            <span class="tap-collapse-icon" aria-hidden="true">▶</span>
            <h2><?php esc_html_e('Itinerario', 'travel-agency-platform'); ?></h2>
          </summary>
          <div class="tap-collapse-body">
          <?php foreach ($days as $day_number => $stops): ?>
            <section class="tap-tour-day">
              <h3 class="tap-tour-day-title">
                <?php
                /* translators: %d: día del itinerario */
                printf(esc_html__('Día %d', 'travel-agency-platform'), (int) $day_number);
                ?>
              </h3>
              <ol class="tap-tour-stops">
                <?php foreach ($stops as $stop): ?>
                  <li class="tap-tour-stop">
                    <span class="tap-tour-stop-time"><?php echo '' !== $stop['time'] ? esc_html($stop['time']) : '—'; ?></span>
                    <div class="tap-tour-stop-body">
                      <?php if ('' !== $stop['title']): ?><strong><?php echo esc_html($stop['title']); ?></strong><?php endif; ?>
                      <?php if ('' !== $stop['desc']): ?><p><?php echo esc_html($stop['desc']); ?></p><?php endif; ?>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ol>
            </section>
          <?php endforeach; ?>
        </div>
        </details>
        <?php endif; ?>
        <?php endif; ?>

        <!-- Ecotourism badges -->
        <?php
        $eco_badges = [];
        if (get_post_meta($id, '_tap_tour_leave_no_trace', true)) $eco_badges[] = __('Leave No Trace', 'travel-agency-platform');
        if (get_post_meta($id, '_tap_tour_carbon_offset', true)) $eco_badges[] = __('Carbono compensado', 'travel-agency-platform');
        if (get_post_meta($id, '_tap_tour_local_community', true)) $eco_badges[] = __('Apoya comunidad local', 'travel-agency-platform');
        if (get_post_meta($id, '_tap_tour_wildlife', true)) $eco_badges[] = __('Observación de fauna', 'travel-agency-platform');
        if (get_post_meta($id, '_tap_tour_equipment_rental', true)) $eco_badges[] = __('Alquiler de equipo', 'travel-agency-platform');
        if ($eco_badges):
        ?>
        <div class="tap-tour-eco-badges">
          <?php foreach ($eco_badges as $b): ?>
            <span class="tap-tour-eco-badge">🌿 <?php echo esc_html($b); ?></span>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Meeting point + Map -->
        <?php
        $tlat = get_post_meta($id, '_tap_tour_lat', true);
        $tlng = get_post_meta($id, '_tap_tour_lng', true);
        $meeting = get_post_meta($id, '_tap_tour_meeting_point', true);
        if ($meeting || ($tlat && $tlng)):
        ?>
        <details class="tap-acc-section tap-tour-meeting tap-collapse">
          <summary class="tap-collapse-summary">
            <span class="tap-collapse-icon" aria-hidden="true">▶</span>
            <h2><?php _e('Punto de encuentro', 'travel-agency-platform'); ?></h2>
          </summary>
          <div class="tap-collapse-body">
          <?php if ($meeting): ?><p><?php echo esc_html($meeting); ?></p><?php endif; ?>
          <?php if ($tlat && $tlng): ?>
          <div id="tap-tour-map-wrap">
            <div id="tap-tour-map-placeholder" class="tap-map-placeholder" data-lat="<?php echo (float)$tlat; ?>" data-lng="<?php echo (float)$tlng; ?>" data-popup="<?php echo esc_attr($meeting ?: get_the_title()); ?>">
              <span>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <?php esc_html_e('Ver mapa', 'travel-agency-platform'); ?>
              </span>
            </div>
            <div id="tap-tour-map" style="height:320px;border-radius:8px;overflow:hidden;margin-top:12px;display:none;"></div>
          </div>
          <link rel="stylesheet" href="<?php echo esc_url(TAP_PLUGIN_URL . 'assets/leaflet/leaflet.css'); ?>">
          <script src="<?php echo esc_url(TAP_PLUGIN_URL . 'assets/leaflet/leaflet.js'); ?>"></script>
          <script>
          (function(){
            var placeholder = document.getElementById('tap-tour-map-placeholder');
            var mapEl = document.getElementById('tap-tour-map');
            if (!placeholder || !mapEl) return;
            var loaded = false;
            function loadMap() {
                if (loaded) return;
                loaded = true;
                placeholder.style.display = 'none';
                mapEl.style.display = 'block';
                var lat = parseFloat(placeholder.dataset.lat);
                var lng = parseFloat(placeholder.dataset.lng);
                var popup = placeholder.dataset.popup;
                var map = L.map('tap-tour-map').setView([lat, lng], 14);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OpenStreetMap'}).addTo(map);
                L.marker([lat, lng]).addTo(map).bindPopup(popup);
            }
            placeholder.addEventListener('click', loadMap);
            if ('IntersectionObserver' in window) {
                var obs = new IntersectionObserver(function(entries) {
                    entries.forEach(function(e) {
                        if (e.isIntersecting) { loadMap(); obs.disconnect(); }
                    });
                }, { rootMargin: '200px' });
                obs.observe(placeholder);
            }
          })();
          </script>
          <?php endif; ?>
          </div>
        </details>
        <?php endif; ?>

        <!-- Inclusions -->
        <?php
        $includes = get_post_meta($id, '_tap_tour_includes', true);
        $excludes = get_post_meta($id, '_tap_tour_excludes', true);
        $what_bring = get_post_meta($id, '_tap_tour_what_bring', true);
        $equipment = get_post_meta($id, '_tap_tour_equipment', true);
        if ($includes || $excludes || $what_bring || $equipment):
        ?>
        <details class="tap-acc-section tap-tour-inclusions tap-collapse">
          <summary class="tap-collapse-summary">
            <span class="tap-collapse-icon" aria-hidden="true">▶</span>
            <h2><?php _e('Detalles del tour', 'travel-agency-platform'); ?></h2>
          </summary>
          <div class="tap-collapse-body">
          <?php if ($includes): ?>
          <div class="tap-tour-inc"><h3><?php _e('Qué incluye', 'travel-agency-platform'); ?></h3><p><?php echo nl2br(esc_html($includes)); ?></p></div>
          <?php endif; ?>
          <?php if ($excludes): ?>
          <div class="tap-tour-inc"><h3><?php _e('Qué no incluye', 'travel-agency-platform'); ?></h3><p><?php echo nl2br(esc_html($excludes)); ?></p></div>
          <?php endif; ?>
          <?php if ($what_bring): ?>
          <div class="tap-tour-inc"><h3><?php _e('Qué traer', 'travel-agency-platform'); ?></h3><p><?php echo nl2br(esc_html($what_bring)); ?></p></div>
          <?php endif; ?>
          <?php if ($equipment): ?>
          <div class="tap-tour-inc"><h3><?php _e('Equipo provisto', 'travel-agency-platform'); ?></h3><p><?php echo nl2br(esc_html($equipment)); ?></p></div>
          <?php endif; ?>
          <?php if (get_post_meta($id, '_tap_tour_equipment_rental', true)): ?>
          <p><strong><?php _e('Alquiler de equipo disponible.', 'travel-agency-platform'); ?></strong></p>
          <?php endif; ?>
        </div>
        </details>
        <?php endif; ?>

        <?php if ('tap_tour' === $pt): ?>
        <?php
        $tour_requirements = (string) get_post_meta($id, '_tap_tour_requirements', true);
        $tour_accessibility = (string) get_post_meta($id, '_tap_tour_accessibility', true);
        if ('' !== trim($tour_requirements) || '' !== trim($tour_accessibility)):
        ?>
        <details class="tap-acc-section tap-tour-requirements tap-collapse">
          <summary class="tap-collapse-summary">
            <span class="tap-collapse-icon" aria-hidden="true">▶</span>
            <h2><?php esc_html_e('Antes de reservar', 'travel-agency-platform'); ?></h2>
          </summary>
          <div class="tap-collapse-body">
          <?php if ('' !== trim($tour_requirements)): ?>
            <div class="tap-tour-inc">
              <h3><?php esc_html_e('Requisitos', 'travel-agency-platform'); ?></h3>
              <p><?php echo nl2br(esc_html($tour_requirements)); ?></p>
            </div>
          <?php endif; ?>
          <?php if ('' !== trim($tour_accessibility)): ?>
            <div class="tap-tour-inc">
              <h3><?php esc_html_e('Accesibilidad', 'travel-agency-platform'); ?></h3>
              <p><?php echo nl2br(esc_html($tour_accessibility)); ?></p>
            </div>
          <?php endif; ?>
        </div>
        </details>
        <?php endif; ?>
        <?php endif; ?>

        <!-- Extras -->
        <?php
        $extras_html = TAP_Service_Extras::render_selector('tap_tour', $id);
        if ($extras_html):
        ?>
        <details class="tap-acc-section tap-tour-extras tap-collapse">
          <summary class="tap-collapse-summary">
            <span class="tap-collapse-icon" aria-hidden="true">▶</span>
            <h2><?php _e('Servicios extra', 'travel-agency-platform'); ?></h2>
          </summary>
          <div class="tap-collapse-body">
          <?php echo $extras_html; ?>
        </div>
        </details>
        <?php endif; ?>

        <!-- Legals (collapsible) -->
        <?php
        $terms = get_post_meta($id, '_tap_tour_terms', true);
        $privacy = get_post_meta($id, '_tap_tour_privacy', true);
        $waiver = get_post_meta($id, '_tap_tour_waiver', true);
        $waiver_required = get_post_meta($id, '_tap_tour_waiver_required', true);
        if ($terms || $privacy || $waiver):
        ?>
        <details class="tap-acc-section tap-tour-legals tap-collapse">
          <summary class="tap-collapse-summary">
            <span class="tap-collapse-icon" aria-hidden="true">▶</span>
            <h2><?php _e('Términos y condiciones', 'travel-agency-platform'); ?></h2>
          </summary>
          <div class="tap-collapse-body">
          <?php if ($terms): ?>
          <details class="tap-tour-legal"><summary><?php _e('Términos y condiciones', 'travel-agency-platform'); ?></summary><div><?php echo wp_kses_post(nl2br($terms)); ?></div></details>
          <?php endif; ?>
          <?php if ($privacy): ?>
          <details class="tap-tour-legal"><summary><?php _e('Política de privacidad', 'travel-agency-platform'); ?></summary><div><?php echo wp_kses_post(nl2br($privacy)); ?></div></details>
          <?php endif; ?>
          <?php if ($waiver): ?>
          <details class="tap-tour-legal"><summary><?php _e('Waiver (descargo de responsabilidad)', 'travel-agency-platform'); ?><?php if ($waiver_required): ?> *<?php endif; ?></summary><div><?php echo wp_kses_post(nl2br($waiver)); ?></div></details>
          <?php endif; ?>
        </div>
        </details>
        <?php endif; ?>

        <?php if ('tap_tour' === $pt): ?>
        <!-- Availability calendar (same design as accommodations) -->
        <?php
        $cal_month = isset($_GET['cal_month']) ? sanitize_text_field(wp_unslash($_GET['cal_month'])) : current_time('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $cal_month)) $cal_month = current_time('Y-m');
        list($cal_y, $cal_m) = explode('-', $cal_month);
        $cal_y = (int) $cal_y; $cal_m = (int) $cal_m;
        $first_day = mktime(0, 0, 0, $cal_m, 1, $cal_y);
        $days_in_month = (int) date('t', $first_day);
        $start_dow = (int) date('w', $first_day);
        $prev_month = date('Y-m', strtotime('-1 month', $first_day));
        $next_month = date('Y-m', strtotime('+1 month', $first_day));
        $month_label = date_i18n('F Y', $first_day);

        $from = sprintf('%04d-%02d-01', $cal_y, $cal_m);
        $to = sprintf('%04d-%02d-%02d', $cal_y, $cal_m, $days_in_month);
        $tour_has_slots = class_exists('TAP_Tour_Availability') && TAP_Tour_Availability::has_slots('tap_tour', $id);
        $month_slots = $tour_has_slots ? TAP_Tour_Availability::slots_for('tap_tour', $id, $from, $to) : [];
        $slots_by_date = [];
        foreach ($month_slots as $sl) {
            $slots_by_date[$sl->date][] = $sl;
        }
        $base_price = (float) get_post_meta($id, '_tap_tour_price_adult', true);
        $cal_today = current_time('Y-m-d');
        ?>
        <details class="tap-acc-section tap-avcal-wrap tap-collapse" data-tour="<?php echo esc_attr($id); ?>" open>
          <summary class="tap-collapse-summary">
            <span class="tap-collapse-icon" aria-hidden="true">▶</span>
            <h2><?php _e('Availability & Prices', 'travel-agency-platform'); ?></h2>
          </summary>
          <div class="tap-collapse-body">
          <p class="tap-avcal-help"><?php esc_html_e('Los días en verde tienen salidas disponibles. Haz clic en un día para seleccionarlo en el widget de reserva.', 'travel-agency-platform'); ?></p>
          <div class="tap-avcal-header">
            <div class="tap-avcal-nav">
              <a href="<?php echo esc_url(add_query_arg('cal_month', $prev_month)); ?>" class="tap-avcal-nav-btn" data-dir="-1" aria-label="<?php esc_attr_e('Mes anterior', 'travel-agency-platform'); ?>">&larr;</a>
              <span class="tap-avcal-label"><?php echo esc_html($month_label); ?></span>
              <a href="<?php echo esc_url(add_query_arg('cal_month', $next_month)); ?>" class="tap-avcal-nav-btn" data-dir="1" aria-label="<?php esc_attr_e('Mes siguiente', 'travel-agency-platform'); ?>">&rarr;</a>
            </div>
            <div class="tap-avcal-legend">
              <span><span class="tap-avcal-swatch available"></span> <?php echo esc_html__('Disponible', 'travel-agency-platform'); ?></span>
              <span><span class="tap-avcal-swatch blocked"></span> <?php echo esc_html__('Bloqueado', 'travel-agency-platform'); ?></span>
              <span><span class="tap-avcal-swatch full"></span> <?php echo esc_html__('Completo', 'travel-agency-platform'); ?></span>
            </div>
          </div>
          <div class="tap-avcal-grid">
            <?php
            $weekdays = ['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'];
            foreach ($weekdays as $wd) echo '<div class="tap-avcal-weekday">' . esc_html($wd) . '</div>';
            for ($p = 0; $p < $start_dow; $p++) echo '<div class="tap-avcal-day disabled"></div>';
            for ($d = 1; $d <= $days_in_month; $d++) {
                $date = sprintf('%04d-%02d-%02d', $cal_y, $cal_m, $d);
                $day_slots = isset($slots_by_date[$date]) ? $slots_by_date[$date] : [];
                $is_blocked = false; $has_avail = false; $total_cap = 0; $total_booked = 0; $min_price = 0;
                $is_past = $date < $cal_today;
                if ($is_past) {
                    // Past days are never bookable, even if slots were generated
                    // retrospectively. Hide their departure rows too.
                    $day_slots = [];
                } elseif (!$tour_has_slots) {
                    // Legacy tour: no slot rows, so every future date is
                    // bookable until the date pool reaches its capacity.
                    if ($date >= $cal_today) {
                        $legacy = TAP_Booking::tour_slots($id, $date);
                        $has_avail    = $legacy['capacity'] > 0;
                        $total_cap    = (int) $legacy['capacity'];
                        $total_booked = (int) $legacy['booked'];
                        if ($base_price > 0) { $min_price = $base_price; }
                    }
                } else {
                    foreach ($day_slots as $sl) {
                        if (TAP_Tour_Availability::is_in_past($sl)) continue;
                        if ($sl->is_blocked) {
                            $is_blocked = true;
                        } else {
                            $has_avail = true;
                            $total_cap += TAP_Tour_Availability::get_effective_capacity($sl);
                            $total_booked += (int) $sl->booked;
                        }
                    }
                    foreach ($day_slots as $sl) {
                        if ($sl->is_blocked || TAP_Tour_Availability::is_in_past($sl)) continue;
                        $p = ($sl->price !== null) ? (float) $sl->price : $base_price;
                        if ($p > 0 && ($min_price === 0 || $p < $min_price)) $min_price = $p;
                    }
                }
                $cls = 'tap-avcal-day';
                if ($is_past) $cls .= ' disabled';
                elseif ($is_blocked && !$has_avail) $cls .= ' blocked';
                elseif ($has_avail && $total_booked >= $total_cap) $cls .= ' full';
                elseif ($has_avail) $cls .= ' available';
                else $cls .= ' disabled';
                if ($date === $cal_today) $cls .= ' today';
                ?>
                <div class="<?php echo esc_attr($cls); ?>" data-date="<?php echo esc_attr($date); ?>" <?php if (strpos($cls, ' available') !== false): ?>tabindex="0" role="button" aria-label="<?php echo esc_attr(sprintf(__('Ver salidas del %s', 'travel-agency-platform'), $date)); ?>"<?php endif; ?>>
                    <span class="tap-avcal-num"><?php echo (int) $d; ?></span>
                    <?php if ($day_slots): ?>
                        <?php foreach ($day_slots as $sl): ?>
                            <?php $slot_cap = TAP_Tour_Availability::get_effective_capacity($sl); ?>
                            <div class="tap-avcal-slot">
                                <?php if ($sl->time_slot): ?><span class="tap-avcal-time"><?php echo esc_html(substr($sl->time_slot,0,5)); ?></span><?php endif; ?>
                                <?php if ($sl->label): ?><span class="tap-avcal-slotlabel"><?php echo esc_html($sl->label); ?></span><?php endif; ?>
                                <?php if (!$sl->is_blocked): ?>
                                    <span class="tap-avcal-cap"><?php echo (int) $sl->booked; ?>/<?php echo (int) $slot_cap; ?></span>
                                <?php else: ?>
                                    <span class="tap-avcal-blocked">🚫</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ($min_price > 0): ?>
                        <span class="tap-avcal-price"><?php echo esc_html(TAP_Currency::fmt0($min_price)); ?></span>
                    <?php endif; ?>
                </div>
            <?php } ?>
          </div>
        </div>
        </details>
        <script>
        (function(){
            var days = document.querySelectorAll('.tap-avcal-day.available');
            function selectDay(day) {
                var date = day.getAttribute('data-date');
                if (!date) return;
                days.forEach(function(d){ d.classList.remove('is-selected'); });
                day.classList.add('is-selected');
                var sel = document.getElementById('bw-tour-date');
                if (sel) {
                    sel.value = date;
                    sel.dispatchEvent(new Event('change'));
                    var widget = document.getElementById('tap-booking-widget');
                    if (widget) widget.scrollIntoView({behavior:'smooth', block:'start'});
                }
            }
            days.forEach(function(day){
                day.style.cursor = 'pointer';
                day.addEventListener('click', function(){ selectDay(day); });
                day.addEventListener('keydown', function(e){
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        selectDay(day);
                    }
                });
            });
        })();
        </script>
        <?php endif; // tap_tour ?>

        <?php if ('tap_tour' === $pt): ?>
        <?php
        $_tour_slots_list = class_exists('TAP_Tour_Availability') ? TAP_Tour_Availability::slots_for('tap_tour', $id, current_time('Y-m-d')) : [];
        $_by_date = [];
        foreach ($_tour_slots_list as $_tsl) {
            if ($_tsl->is_blocked || TAP_Tour_Availability::is_in_past($_tsl)) continue;
            // Payload with the effective capacity: a slot with capacity 0
            // inherits the service capacity instead of showing "unlimited".
            $_by_date[$_tsl->date][] = TAP_Tour_Availability::slot_payload($_tsl);
        }
        ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
        (function(){
            var hasSlots = <?php echo $tour_has_slots ? 'true' : 'false'; ?>;
            var slotsData = <?php echo wp_json_encode($_by_date, JSON_UNESCAPED_UNICODE); ?>;
            var dateSel = document.getElementById('bw-tour-date');
            var slotSel = document.getElementById('bw-tour-slot');
            var slotId = document.getElementById('bw-slot-id');
            var checkIn = document.getElementById('bw-check-in');
            var checkOut = document.getElementById('bw-check-out');
            if (!dateSel) return;

            function syncDate(d) {
                if (slotId) slotId.value = '';
                if (checkIn) checkIn.value = d;
                if (checkOut) checkOut.value = d;
                // The shared pricing/validation handler listens on check-in.
                if (checkIn) checkIn.dispatchEvent(new Event('change', { bubbles: true }));
            }

            function requiredSeats() {
                var a = document.getElementById('bw-adults');
                var c = document.getElementById('bw-children');
                return Math.max(1, parseInt(a ? a.value : 1, 10) || 1)
                    + Math.max(0, parseInt(c ? c.value : 0, 10) || 0);
            }

            // Disable departures that cannot seat the whole party instead of
            // letting the traveller hit a server error after submitting.
            function refreshSlotAvailability() {
                if (!hasSlots || !slotSel) return;
                var seats = requiredSeats();
                var anyBookable = false;
                var hasSlotOptions = false;
                Array.prototype.forEach.call(slotSel.options, function(opt){
                    if (!opt.value) return;
                    hasSlotOptions = true;
                    var avail = Number(opt.dataset.avail || 0);
                    opt.disabled = avail < seats;
                    if (!opt.disabled) anyBookable = true;
                });
                if (slotSel.value && slotSel.options[slotSel.selectedIndex] && slotSel.options[slotSel.selectedIndex].disabled) {
                    slotSel.value = '';
                    if (slotId) slotId.value = '';
                }
                if (hasSlotOptions && slotSel.options[0]) {
                    slotSel.options[0].textContent = anyBookable
                        ? '<?php echo esc_js(__('— Selecciona horario —', 'travel-agency-platform')); ?>'
                        : '<?php echo esc_js(__('No hay horarios con cupo para %d personas', 'travel-agency-platform')); ?>'.replace('%d', seats);
                }
            }

            dateSel.addEventListener('change', function(){
                var d = dateSel.value;
                if (!hasSlots || !slotSel) {
                    syncDate(d);
                    return;
                }
                slotSel.innerHTML = '<option value=""><?php echo esc_js(__('— Selecciona horario —', 'travel-agency-platform')); ?></option>';
                slotSel.disabled = true;
                if (slotsData[d] && slotsData[d].length > 0) {
                    slotsData[d].forEach(function(sl){
                        var opt = document.createElement('option');
                        opt.value = sl.id;
                        var time = sl.time_slot ? sl.time_slot.substring(0,5) : '';
                        var cap = Number(sl.effective_capacity || sl.capacity || 0);
                        var avail = cap > 0 ? Math.max(0, cap - (sl.booked || 0)) : '∞';
                        var label = (time || '<?php echo esc_js(__('Todo el día', 'travel-agency-platform')); ?>') + (sl.label ? ' · ' + sl.label : '') + ' — ' + avail + ' ' + (avail === 1 ? '<?php echo esc_js(__('plaza', 'travel-agency-platform')); ?>' : '<?php echo esc_js(__('plazas', 'travel-agency-platform')); ?>');
                        opt.textContent = label;
                        opt.disabled = !!sl.is_blocked || (cap > 0 && (sl.booked || 0) >= cap);
                        opt.dataset.price = sl.price || 0;
                        opt.dataset.avail = avail;
                        slotSel.appendChild(opt);
                    });
                    // Mostrar mensaje si no hay disponibilidad de slots (agregar opción al final)
                    var availableSlots = slotsData[d].filter(function(sl) { return !sl.is_blocked && (sl.effective_capacity || sl.capacity || 0) > (sl.booked || 0); }).length;
                    if (availableSlots === 0) {
                        var dispOpt = document.createElement('option');
                        dispOpt.value = '';
                        dispOpt.disabled = true;
                        dispOpt.className = 'disabled-option';
                        dispOpt.textContent = '<?php echo esc_js(__('No hay disponibilidad para esta fecha', 'travel-agency-platform')); ?>';
                        slotSel.appendChild(dispOpt);
                    }
                } else {
                    // No hay datos de slots configurados para esta fecha (tour legacy)
                    var dispOpt = document.createElement('option');
                    dispOpt.value = '';
                    dispOpt.disabled = true;
                    dispOpt.className = 'disabled-option';
                    dispOpt.textContent = '<?php echo esc_js(__('No hay horarios disponibles para esta fecha', 'travel-agency-platform')); ?>';
                    slotSel.appendChild(dispOpt);
                }
                slotSel.disabled = false;
                refreshSlotAvailability();
                syncDate(d);
            });

            if (slotSel) {
                slotSel.addEventListener('change', function(){
                    if (slotId) slotId.value = slotSel.value;
                    if (checkIn) {
                        checkIn.value = dateSel.value;
                        checkIn.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    if (checkOut) checkOut.value = dateSel.value;
                });
            }

            ['bw-adults', 'bw-children'].forEach(function(inputId){
                var input = document.getElementById(inputId);
                if (input) input.addEventListener('change', refreshSlotAvailability);
            });

            // The authoritative total comes from tap_calculate_booking_total
            // (fee, coupons, referral, extras and private upgrade included).
            // Keep this no-op so older listeners stay harmless.
            function updatePriceSummary() { return; }
            var adultsInput = document.getElementById('bw-adults');
            var childrenInput = document.getElementById('bw-children');
            if (adultsInput) adultsInput.addEventListener('change', updatePriceSummary);
            if (childrenInput) childrenInput.addEventListener('change', updatePriceSummary);
            if (adultsInput) adultsInput.addEventListener('input', updatePriceSummary);
            if (childrenInput) childrenInput.addEventListener('input', updatePriceSummary);
            document.querySelectorAll('#tap-booking-form input[name="extras[]"]').forEach(function(cb){
                cb.addEventListener('change', updatePriceSummary);
            });
            var privateCb = document.getElementById('bw-private-upgrade');
            if (privateCb) privateCb.addEventListener('change', updatePriceSummary);

            // Prefill from "Volver a reservar": select the date, build the
            // departure options and pick the same slot when it still exists.
            var presetDate = '<?php echo esc_js($prefill_date); ?>';
            var presetSlot = <?php echo (int) $prefill_slot; ?>;
            if (presetDate && dateSel.value === presetDate) {
                dateSel.dispatchEvent(new Event('change'));
                if (presetSlot && slotSel) {
                    slotSel.value = String(presetSlot);
                    if (slotSel.value) slotSel.dispatchEvent(new Event('change'));
                }
            }
        })();
        });
        </script>
        <?php endif; ?>

                <?php if (class_exists('TAP_SEO')):
            $service_faq = TAP_SEO::faq_items(get_post(), get_post_type());
            if ($service_faq):
        ?>
        <div class="tap-acc-section tap-service-faq">
          <h2><?php esc_html_e('Preguntas frecuentes', 'travel-agency-platform'); ?></h2>
          <div class="tap-service-faq-list">
            <?php foreach ($service_faq as $i => $faq): ?>
              <details class="tap-service-faq-item"<?php echo 0 === $i ? ' open' : ''; ?>>
                <summary><?php echo esc_html($faq['q']); ?></summary>
                <p><?php echo esc_html($faq['a']); ?></p>
              </details>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; endif; ?>

<?php get_template_part('templates/partials/service-reviews'); ?>
      </div>
    </div>

    <div class="tap-acc-sidebar">
      <div class="tap-acc-booking-widget tap-widget-accordion" id="tap-booking-widget">
        <div class="tap-bw-header" id="tap-bw-toggle">
          <button type="button" class="tap-bw-toggle-btn" aria-expanded="false" aria-controls="tap-bw-body">
            <span><?php esc_html_e('Reservar este tour', 'travel-agency-platform'); ?></span>
            <span class="tap-bw-toggle-icon" aria-hidden="true">▼</span>
          </button>
          <span class="tap-bw-price-amount"><?php echo esc_html(TAP_Currency::fmt0($price)); ?></span>
          <span class="tap-bw-price-label"><?php echo esc_html($unit_label[$pt] ?? ''); ?></span>
          <?php if ('tap_tour' === $pt): ?>
            <?php $tour_deposit = (int) get_post_meta($id, '_tap_tour_deposit_pct', true); ?>
            <?php if ($tour_deposit > 0 && $tour_deposit <= 100): ?>
              <p class="tap-bw-deposit"><?php printf(esc_html__('Reserva hoy con un %s%% de depósito; el resto se paga después.', 'travel-agency-platform'), number_format_i18n($tour_deposit)); ?></p>
            <?php endif; ?>
            <?php
            $tour_policy = TAP_Refunds::cancellation_policy('tap_tour', $id);
            $tour_policies = TAP_Refunds::cancellation_policies();
            if (isset($tour_policies[$tour_policy])):
            ?>
              <p class="tap-bw-policy"><?php echo esc_html__('Cancelación:', 'travel-agency-platform') . ' ' . esc_html($tour_policies[$tour_policy]); ?></p>
            <?php endif; ?>
          <?php endif; ?>
        </div>

        <div class="tap-bw-body">
          <form id="tap-booking-form" class="tap-bw-form">
            <div style="position:absolute;left:-9999px;top:-9999px;" aria-hidden="true">
              <input type="text" name="tap_hp" tabindex="-1" autocomplete="off" value="">
            </div>
            <input type="hidden" name="service_type" value="<?php echo esc_attr($pt); ?>">
            <input type="hidden" name="service_id" value="<?php echo esc_attr($id); ?>">
            <input type="hidden" name="referral_code" value="<?php echo esc_attr(class_exists('TAP_Customer_Referrals') ? TAP_Customer_Referrals::active_code() : ''); ?>">
            <div class="tap-bw-field tap-bw-field-full" style="margin-bottom:8px;">
                <label><?php esc_html_e('Código de cupón', 'travel-agency-platform'); ?></label>
                <div style="display:flex;gap:6px;">
                    <input type="text" name="coupon_code" id="bw-coupon-code" class="tap-input" placeholder="<?php esc_attr_e('Ingresa tu cupón', 'travel-agency-platform'); ?>">
                    <button type="button" class="tap-btn tap-btn-sm" id="bw-apply-coupon"><?php esc_html_e('Aplicar', 'travel-agency-platform'); ?></button>
                </div>
                <span id="bw-coupon-status" class="tap-field-hint"></span>
            </div>

            <?php if ($needs_date): ?>
            <?php if ('tap_tour' === $pt): ?>
            <input type="hidden" name="slot_id" id="bw-slot-id" value="">
            <div class="tap-bw-field">
              <label><?php esc_html_e('Fecha del tour', 'travel-agency-platform'); ?></label>
              <?php if ($tour_has_slots): ?>
              <select name="bw_tour_date" id="bw-tour-date" class="tap-input" required>
                <option value=""><?php esc_html_e('— Selecciona fecha —', 'travel-agency-platform'); ?></option>
                <?php
                $tour_slots_list = class_exists('TAP_Tour_Availability') ? TAP_Tour_Availability::slots_for('tap_tour', $id, current_time('Y-m-d')) : [];
                $by_date = [];
                foreach ($tour_slots_list as $tsl) {
                    if ($tsl->is_blocked || TAP_Tour_Availability::is_in_past($tsl) || !TAP_Tour_Availability::has_free_seat($tsl)) continue;
                    $by_date[$tsl->date][] = $tsl;
                }
                foreach (array_keys($by_date) as $dt): ?>
                    <?php
                    $slot_count = count($by_date[$dt]);
                    $avail = 0;
                    foreach ($by_date[$dt] as $_s) { if (!$_s->is_blocked) $avail++; }
                    ?>
                    <option value="<?php echo esc_attr($dt); ?>" <?php selected($prefill_date, $dt); ?>>
                        <?php echo esc_html(date_i18n('D d M Y', strtotime($dt))); ?> · <?php echo (int) $avail; ?> <?php echo esc_html(_n('horario', 'horarios', $avail, 'travel-agency-platform')); ?>
                    </option>
                <?php endforeach; ?>
              </select>
              <?php else: ?>
              <input type="date" name="bw_tour_date" id="bw-tour-date" class="tap-input" min="<?php echo esc_attr(current_time('Y-m-d')); ?>" value="<?php echo esc_attr($prefill_date); ?>" required>
              <?php endif; ?>
            </div>
            <?php if ($tour_has_slots): ?>
            <div class="tap-bw-field">
              <label><?php esc_html_e('Horario', 'travel-agency-platform'); ?></label>
              <select name="bw_tour_slot" id="bw-tour-slot" class="tap-input" required disabled>
                <option value=""><?php esc_html_e('— Selecciona fecha primero —', 'travel-agency-platform'); ?></option>
              </select>
            </div>
            <?php endif; ?>
            <input type="hidden" name="check_in" id="bw-check-in" value="">
            <input type="hidden" name="check_out" id="bw-check-out" value="">
            <?php else: ?>
            <div class="tap-bw-dates <?php echo $needs_out ? '' : 'tap-bw-single'; ?>">
              <div class="tap-bw-field">
                <label><?php echo 'tap_car_rental' === $pt ? __('Recogida', 'travel-agency-platform') : __('Fecha', 'travel-agency-platform'); ?></label>
                <input type="date" name="check_in" id="bw-check-in" class="tap-input" min="<?php echo esc_attr(date('Y-m-d')); ?>">
              </div>
              <?php if ($needs_out): ?>
              <div class="tap-bw-field">
                <label><?php esc_html_e('Devolución', 'travel-agency-platform'); ?></label>
                <input type="date" name="check_out" id="bw-check-out" class="tap-input" min="<?php echo esc_attr(date('Y-m-d', strtotime('+1 day'))); ?>">
              </div>
              <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>

            <?php if ($needs_guests): ?>
            <div class="tap-bw-guests">
              <div class="tap-bw-field">
                <label><?php esc_html_e('Adults', 'travel-agency-platform'); ?></label>
                <input type="number" name="adults" id="bw-adults" class="tap-input" value="<?php echo esc_attr($prefill_adults); ?>" min="1" max="20">
              </div>
              <div class="tap-bw-field">
                <label><?php esc_html_e('Children', 'travel-agency-platform'); ?></label>
                <input type="number" name="children" id="bw-children" class="tap-input" value="<?php echo esc_attr($prefill_children); ?>" min="0" max="10">
              </div>
            </div>
            <?php endif; ?>

            <div class="tap-bw-guests tap-bw-guest-data">
              <div class="tap-bw-field tap-bw-field-full">
                <label><?php esc_html_e('Nombre del huésped principal', 'travel-agency-platform'); ?></label>
                <input type="text" name="guest_name" id="bw-guest-name" class="tap-input" autocomplete="name" placeholder="<?php esc_attr_e('Tu nombre', 'travel-agency-platform'); ?>" value="<?php echo esc_attr(wp_get_current_user()->display_name ?? ''); ?>" <?php if (!is_user_logged_in()): ?>required<?php endif; ?>>
              </div>
              <div class="tap-bw-field">
                <label><?php esc_html_e('Email de contacto', 'travel-agency-platform'); ?></label>
                <input type="email" name="guest_email" id="bw-guest-email" class="tap-input" autocomplete="email" value="<?php echo esc_attr(wp_get_current_user()->user_email ?? ''); ?>" <?php if (!is_user_logged_in()): ?>required<?php endif; ?>>
              </div>
              <div class="tap-bw-field">
                <label><?php esc_html_e('Teléfono', 'travel-agency-platform'); ?></label>
                <input type="tel" name="guest_phone" id="bw-guest-phone" class="tap-input" autocomplete="tel" placeholder="<?php esc_attr_e('Opcional', 'travel-agency-platform'); ?>">
              </div>
            </div>

            <div class="tap-bw-total" id="bw-total" style="display:none;">
              <div class="tap-bw-total-row tap-bw-referral-row" id="bw-referral" style="display:none;">
                <span><?php esc_html_e('Descuento referido', 'travel-agency-platform'); ?></span>
                <span id="bw-referral-amount">$0</span>
              </div>
              <div class="tap-bw-total-row tap-bw-coupon-row" id="bw-coupon" style="display:none;">
                <span><?php esc_html_e('Descuento cupón', 'travel-agency-platform'); ?></span>
                <span id="bw-coupon-amount">$0</span>
              </div>
              <div class="tap-bw-total-row tap-bw-total-final">
                <span><?php esc_html_e('Total', 'travel-agency-platform'); ?></span>
                <span id="bw-total-amount">$0</span>
              </div>
              <div class="tap-capacity-note" id="bw-capacity" style="display:none;"></div>
            </div>

            <?php if (class_exists('TAP_Travel_Insurance')): ?>
                <div class="tap-bw-field tap-bw-field-full"><?php echo TAP_Travel_Insurance::render_options(0); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in renderer ?></div>
            <?php endif; ?>
            <div class="tap-bw-actions tap-bw-consent">
              <label class="tap-check-label tap-privacy-consent">
                <input type="checkbox" name="tap_privacy_consent" value="1" required>
                <?php printf(__('Acepto el <a href="%s" target="_blank" rel="noopener">Aviso de Privacidad</a> y consiento el tratamiento de mis datos personales para gestionar esta solicitud.', 'travel-agency-platform'), esc_url(TAP_Privacy::policy_url())); ?>
              </label>
            </div>

            <div class="tap-bw-actions">
            <?php if ('tap_tour' === $pt && class_exists('TAP_Service_Extras')): ?>
            <div class="tap-bw-field tap-bw-field-full" style="margin-bottom:8px;">
                <?php echo TAP_Service_Extras::render_selector('tap_tour', $id); ?>
            </div>
            <?php endif; ?>
            <?php
            $private_price = (float) get_post_meta($id, '_tap_tour_private_price', true);
            $private_enabled = get_post_meta($id, '_tap_tour_private', true);
            if ('tap_tour' === $pt && $private_enabled && $private_price > 0):
            ?>
            <div class="tap-bw-field tap-bw-field-full" style="margin-bottom:8px;">
                <label class="tap-check-label">
                    <input type="checkbox" name="private_upgrade" value="1" id="bw-private-upgrade" data-price="<?php echo esc_attr($private_price); ?>">
                    <?php printf(esc_html__('Convertir a tour privado (%s)', 'travel-agency-platform'), esc_html(TAP_Currency::fmt($private_price))); ?>
                </label>
                <span class="tap-field-hint"><?php esc_html_e('Precio total del grupo, no por persona.', 'travel-agency-platform'); ?></span>
            </div>
            <?php endif; ?>
            <?php if ('tap_tour' === $pt && class_exists('TAP_Waiver') && TAP_Waiver::is_required('tap_tour', $id)): ?>
            <div class="tap-bw-field tap-bw-field-full" style="margin-bottom:8px;">
                <p style="font-size:12px;color:#6b7280;"><?php esc_html_e('Esta actividad requiere firmar un waiver. Se pedirá después de la reserva.', 'travel-agency-platform'); ?></p>
            </div>
            <?php endif; ?>
              <div class="tap-booking-message" id="bw-form-message" role="alert" aria-live="assertive" tabindex="-1"></div>
              <button type="submit" class="tap-btn tap-btn-primary tap-btn-block" id="bw-submit" disabled>
                <?php echo TAP_Booking::booking_mode($pt, $id) === 'request' ? esc_html__('Solicitar reserva', 'travel-agency-platform') : esc_html__('Book Now', 'travel-agency-platform'); ?>
              </button>
            </div>
          </form>

          <div class="tap-bw-footer">
            <?php if (TAP_Booking::booking_mode($pt, $id) === 'request'): ?>
              <p><?php esc_html_e('You won\'t be charged yet', 'travel-agency-platform'); ?></p>
            <?php else: ?>
              <?php
              $tap_gateways = [];
              if (class_exists('TAP_Onvo') && TAP_Onvo::is_ready()) $tap_gateways[] = 'Onvo Pay';
              if (class_exists('TAP_PayPal') && TAP_PayPal::is_ready()) $tap_gateways[] = 'PayPal';
              ?>
              <?php if ($tap_gateways): ?>
                <p><?php printf(esc_html__('Pago seguro con %s.', 'travel-agency-platform'), esc_html(implode(' / ', $tap_gateways))); ?></p>
              <?php else: ?>
                <p><?php esc_html_e('Completa el pago en el siguiente paso.', 'travel-agency-platform'); ?></p>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($agency): ?>
          <?php echo do_shortcode('[tap_lead_form agency="' . (int) $agency->ID . '" service="' . (int) $id . '"]'); ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
</div>

<script>
jQuery(document).ready(function($) {
  // Last authoritative quote: never book a $0 service with no published price.
  var tapLastTotal = null;
  var tapQuoteReady = false;
  var tapI18n = window.tapI18n || {};
  var tapSym = tap_ajax.currency_symbol + ' ';
  var tapDecimals = parseInt(tap_ajax.currency_decimals || '2', 10);
  var tapFull = false;
  var debounce = null;

  function showFormError(message) {
    var $msg = $('#bw-form-message');
    if (!$msg.length) return;
    $msg.removeClass('tap-success').addClass('tap-error').empty().append($('<p>').text(message));
    $msg[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    $msg.focus();
  }

  function checkFormReady() {
    var ready = true;
    var needsDate = <?php echo $needs_date ? 'true' : 'false'; ?>;
    var tourHasSlots = <?php echo !empty($tour_has_slots) ? 'true' : 'false'; ?>;
    if (needsDate && !$('#bw-check-in').val()) ready = false;
    if (needsDate && tourHasSlots && !$('#bw-slot-id').val()) ready = false;
    if (tapFull) ready = false;
    $('#bw-submit').prop('disabled', !ready);
  }

  function calculateTotal() {
    var checkIn = $('#bw-check-in').val() || '';
    var checkOut = $('#bw-check-out').val() || '';
    var slotId = $('#bw-slot-id').val() || 0;
    tapQuoteReady = false;
    $.post(tap_ajax.ajax_url, {
      action: 'tap_calculate_booking_total',
      nonce: tap_ajax.nonce,
      service_type: '<?php echo esc_js($pt); ?>',
      service_id: <?php echo (int) $id; ?>,
      check_in: checkIn,
      check_out: checkOut,
      adults: parseInt($('#bw-adults').val() || '1', 10),
      children: parseInt($('#bw-children').val() || '0', 10),
      slot_id: slotId,
      private_upgrade: $('#bw-private-upgrade').is(':checked') ? 1 : 0,
      referral_code: $('input[name="referral_code"]').val() || '',
      coupon_code: $('#bw-coupon-code').val() || '',
      insurance_plan: $('input[name="insurance_plan"]:checked').val() || ''
    }).done(function(res) {
      if (res && res.success) {
        tapQuoteReady = true;
        tapLastTotal = Number(res.data.total || 0);
        $('#bw-total').show();
        var referralDiscount = Number(res.data.referral_discount || 0);
        if (referralDiscount > 0) {
          $('#bw-referral-amount').text('-' + tapSym + referralDiscount.toFixed(tapDecimals));
          $('#bw-referral').show();
        } else {
          $('#bw-referral').hide();
        }
        var couponDiscount = Number(res.data.coupon_discount || 0);
        if (couponDiscount > 0) {
          $('#bw-coupon-amount').text('-' + tapSym + couponDiscount.toFixed(tapDecimals));
          $('#bw-coupon').show();
          $('#bw-coupon-status').text('<?php echo esc_js(__('Cupón aplicado.', 'travel-agency-platform')); ?>').css('color', '#0f766e');
        } else if (res.data.coupon_code) {
          $('#bw-coupon').hide();
          $('#bw-coupon-status').text('<?php echo esc_js(__('Cupón inválido o expirado.', 'travel-agency-platform')); ?>').css('color', '#dc2626');
        } else {
          $('#bw-coupon').hide();
          $('#bw-coupon-status').text('').css('color', '');
        }
        $('#bw-total-amount').text(tapSym + res.data.total.toFixed(tapDecimals));
        tapFull = false;
        $('#bw-capacity').hide().empty();
        if (res.data.capacity) {
          var cap = res.data.capacity;
          if (cap.remaining > 0) {
            $('#bw-capacity').show().removeClass('tap-full').text((tapI18n.capacityAvailable || 'Cupos disponibles: %s de %s').replace('%s', cap.remaining).replace('%s', cap.capacity));
          } else {
            tapFull = true;
            $('#bw-capacity').show().addClass('tap-full').text((tapI18n.capacityFull || 'Cupo completo para esta fecha (%s/%s). Elige otra fecha.').replace('%s', cap.capacity).replace('%s', cap.capacity));
          }
        }
        checkFormReady();
      }
    });
  }

  $('#bw-check-in, #bw-check-out, #bw-adults, #bw-children').on('change', function() {
    checkFormReady();
    if (debounce) clearTimeout(debounce);
    debounce = setTimeout(calculateTotal, 300);
  });

  // Apply coupon (and re-quote in place) without reloading the page.
  $('#bw-apply-coupon').on('click', function() {
    calculateTotal();
    $('#bw-coupon-code').trigger('blur');
  });
  $('#bw-coupon-code').on('keydown', function(e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      calculateTotal();
    }
  });

    $('input[name="insurance_plan"]').on('change', function(){ if (typeof calculateTotal === 'function') calculateTotal(); });
  $('#tap-booking-form').on('submit', function(e) {
    e.preventDefault();
    var $btn = $('#bw-submit');
    var $form = $('#tap-booking-form');
    if (tapFull) {
      showFormError('<?php echo esc_js(__('El tour está completo para esta fecha.', 'travel-agency-platform')); ?>');
      return;
    }
    if (!$form.find('input[name="tap_privacy_consent"]').is(':checked')) {
      showFormError('<?php echo esc_js(__('Debes aceptar el Aviso de Privacidad para continuar.', 'travel-agency-platform')); ?>');
      return;
    }
    var slotId = $('#bw-slot-id').val();
    var tourHasSlots = <?php echo !empty($tour_has_slots) ? 'true' : 'false'; ?>;
    if (tapQuoteReady && tapLastTotal <= 0) {
      showFormError('<?php echo esc_js(__('Este servicio no tiene precio publicado. Consulta con la agencia antes de reservar.', 'travel-agency-platform')); ?>');
      return;
    }
    if (tourHasSlots && !slotId) {
      showFormError('<?php echo esc_js(__('Selecciona una fecha y horario para el tour.', 'travel-agency-platform')); ?>');
      return;
    }
    $('#bw-form-message').removeClass('tap-error tap-success').empty();
    $btn.prop('disabled', true).text('...');
    $.post(tap_ajax.ajax_url, {
      action: 'tap_booking_create',
      nonce: '<?php echo esc_js(wp_create_nonce('tap_booking_nonce')); ?>',
      idempotency_key: '<?php echo esc_js(wp_generate_uuid4()); ?>',
      service_type: '<?php echo esc_js($pt); ?>',
      service_id: <?php echo (int) $id; ?>,
      slot_id: $('#bw-slot-id').val() || 0,
      check_in: $('#bw-check-in').val() || '',
      check_out: $('#bw-check-out').val() || '',
      adults: parseInt($('#bw-adults').val() || '1', 10),
      children: parseInt($('#bw-children').val() || '0', 10),
      guest_name: $('#bw-guest-name').val() || '',
      guest_email: $('#bw-guest-email').val() || '',
      guest_phone: $('#bw-guest-phone').val() || '',
      private_upgrade: $('#bw-private-upgrade').is(':checked') ? 1 : 0,
      coupon_code: $('#bw-coupon-code').val() || '',
      referral_code: $('input[name="referral_code"]').val() || '',
      extras: $form.find('input[name="extras[]"]:checked').map(function(){ return this.value; }).get(),
      tap_privacy_consent: $form.find('input[name="tap_privacy_consent"]').is(':checked') ? '1' : '',
      insurance_plan: $form.find('input[name="insurance_plan"]:checked').val() || ''
    }).done(function(res) {
      if (res && res.success && res.data.booking_code) {
        window.location.href = (res.data.redirect || '<?php echo esc_url(home_url('/checkout')); ?>?code=' + res.data.booking_code);
      } else {
        $btn.prop('disabled', false).text('<?php echo TAP_Booking::booking_mode($pt, $id) === 'request' ? esc_js(__('Solicitar reserva', 'travel-agency-platform')) : esc_js(__('Book Now', 'travel-agency-platform')); ?>');
        showFormError(res && res.data && res.data.message ? res.data.message : '<?php echo esc_js(__('Error', 'travel-agency-platform')); ?>');
      }
    }).fail(function() {
      $btn.prop('disabled', false).text('<?php echo TAP_Booking::booking_mode($pt, $id) === 'request' ? esc_js(__('Solicitar reserva', 'travel-agency-platform')) : esc_js(__('Book Now', 'travel-agency-platform')); ?>');
      showFormError('<?php echo esc_js(__('No pudimos crear tu reserva. Revisa tu conexión e inténtalo de nuevo.', 'travel-agency-platform')); ?>');
    });
  });
});
</script>
<?php if ('tap_tour' === $pt): ?>
<script type="application/ld+json"><?php
$eco = [];
if (get_post_meta($id, '_tap_tour_leave_no_trace', true)) $eco[] = 'Leave No Trace';
if (get_post_meta($id, '_tap_tour_carbon_offset', true)) $eco[] = 'Carbon offset';
$ld = [
    '@context' => 'https://schema.org',
    '@type' => 'TouristAttraction',
    'name' => get_the_title(),
    'description' => wp_strip_all_tags(get_the_content()),
    'url' => get_permalink(),
    'touristType' => get_post_meta($id, '_tap_tour_category', true) ?: 'general',
];
if (get_post_meta($id, '_tap_tour_lat', true) && get_post_meta($id, '_tap_tour_lng', true)) {
    $ld['geo'] = [
        '@type' => 'GeoCoordinates',
        'latitude' => (float) get_post_meta($id, '_tap_tour_lat', true),
        'longitude' => (float) get_post_meta($id, '_tap_tour_lng', true),
    ];
}
if ($agency) {
    $ld['provider'] = ['@type' => 'TravelAgency', 'name' => $agency->post_title, 'url' => get_permalink($agency)];
}
echo wp_json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?></script>
<?php endif; ?>
<div class="tap-bw-mobile-bar" id="tap-bw-mobile-bar">
    <div class="tap-bw-mobile-price">
        <span class="tap-bw-mobile-amount"><?php echo esc_html(TAP_Currency::fmt0($price)); ?></span>
        <small><?php esc_html_e('por adulto', 'travel-agency-platform'); ?></small>
    </div>
    <button type="button" class="tap-btn tap-btn-primary tap-bw-mobile-cta" id="tap-bw-mobile-cta"><?php esc_html_e('Reservar', 'travel-agency-platform'); ?></button>
</div>
<script>
(function(){
    var cta = document.getElementById('tap-bw-mobile-cta');
    var widget = document.getElementById('tap-booking-widget');
    if (cta && widget) {
        cta.addEventListener('click', function(){
            widget.classList.add('is-open');
            var toggle = widget.querySelector('.tap-bw-toggle-btn');
            if (toggle) toggle.setAttribute('aria-expanded', 'true');
            widget.scrollIntoView({behavior:'smooth', block:'start'});
            var first = widget.querySelector('select, input');
            if (first) first.focus();
        });
    }
    var toggle = document.getElementById('tap-bw-toggle');
    if (toggle && widget) {
        toggle.addEventListener('click', function(){
            var isOpen = widget.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }
})();
</script>
<?php get_footer(); ?>