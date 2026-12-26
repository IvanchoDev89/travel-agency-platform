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

// Hero gallery: the featured image first (or the first gallery image when the
// tour has no featured image), then the rest of the gallery, without duplicates.
$hero_gallery_ids = [];
$main_thumb_id = has_post_thumbnail() ? (int) get_post_thumbnail_id($id) : 0;
if ($main_thumb_id) {
    $hero_gallery_ids[] = $main_thumb_id;
}
foreach ($gallery_ids as $gimg) {
    $gimg = (int) $gimg;
    if ($gimg && !in_array($gimg, $hero_gallery_ids, true) && wp_get_attachment_image_src($gimg, 'medium')) {
        $hero_gallery_ids[] = $gimg;
    }
}
$hero_main_id = !empty($hero_gallery_ids) ? (int) $hero_gallery_ids[0] : 0;
$hero_gallery_count = count($hero_gallery_ids);
?>

<div class="tap-tour-hero">
    <div class="tap-tour-hero-media">
        <?php if ($hero_main_id): ?>
            <?php echo wp_get_attachment_image($hero_main_id, 'large', false, ['class' => 'tap-tour-hero-img', 'id' => 'tap-tour-hero-img', 'alt' => get_post_meta($hero_main_id, '_wp_attachment_image_alt', true) ?: get_the_title($id), 'fetchpriority' => 'high']); ?>
        <?php else: ?>
            <div class="tap-tour-hero-img tap-tour-hero-placeholder"></div>
        <?php endif; ?>
        <div class="tap-tour-hero-overlay"></div>
        <?php if ($hero_gallery_count > 1): ?>
        <div class="tap-tour-hero-nav">
            <button type="button" class="tap-tour-hero-nav-btn" data-dir="-1" aria-label="<?php esc_attr_e('Imagen anterior', 'travel-agency-platform'); ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
            </button>
            <span class="tap-tour-hero-counter" id="tap-tour-hero-counter">1 / <?php echo (int) $hero_gallery_count; ?></span>
            <button type="button" class="tap-tour-hero-nav-btn" data-dir="1" aria-label="<?php esc_attr_e('Imagen siguiente', 'travel-agency-platform'); ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
            </button>
        </div>
        <button type="button" class="tap-tour-hero-zoom" aria-label="<?php esc_attr_e('Ver galería', 'travel-agency-platform'); ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
        </button>
        <?php endif; ?>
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
        <button type="button" class="tap-btn tap-btn-primary tap-tour-mobile-book-btn" data-tap-scroll-to="#tap-booking-widget"><?php esc_html_e('Reservar', 'travel-agency-platform'); ?></button>
    </div>
    <?php if ($hero_gallery_count > 1): ?>
    <div class="tap-tour-hero-thumbs" role="tablist" aria-label="<?php esc_attr_e('Galería de imágenes', 'travel-agency-platform'); ?>">
        <?php foreach (array_slice($hero_gallery_ids, 0, 5) as $gi => $gimg): ?>
            <button type="button" class="tap-tour-hero-thumb<?php echo 0 === $gi ? ' is-active' : ''; ?>" data-tap-gallery-index="<?php echo (int) $gi; ?>" aria-label="<?php echo esc_attr(sprintf(__('Ver imagen %d', 'travel-agency-platform'), $gi + 1)); ?>" aria-pressed="<?php echo 0 === $gi ? 'true' : 'false'; ?>">
                <?php echo wp_get_attachment_image($gimg, 'medium', false, ['loading' => 'lazy', 'decoding' => 'async', 'alt' => '']); ?>
            </button>
        <?php endforeach; ?>
        <?php if ($hero_gallery_count > 5): ?>
            <button type="button" class="tap-tour-hero-thumb tap-tour-hero-thumb-more" data-tap-gallery-more aria-label="<?php echo esc_attr(sprintf(__('Ver las %d imágenes', 'travel-agency-platform'), $hero_gallery_count)); ?>">
                <span>+<?php echo (int) ($hero_gallery_count - 5); ?></span>
            </button>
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
        <!-- Availability calendar (shared renderer: TAP_Tour_Availability::calendar_month) -->
        <?php
        $cal_month = isset($_GET['cal_month']) ? sanitize_text_field(wp_unslash($_GET['cal_month'])) : current_time('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $cal_month)) $cal_month = current_time('Y-m');
        list($cal_y, $cal_m) = array_map('intval', explode('-', $cal_month));
        $tour_has_slots = class_exists('TAP_Tour_Availability') && TAP_Tour_Availability::has_slots('tap_tour', $id);
        $cal = TAP_Tour_Availability::calendar_month($id, $cal_y, $cal_m);
        ?>
        <details class="tap-acc-section tap-avcal-wrap tap-collapse" data-tour="<?php echo esc_attr($id); ?>" data-month="<?php echo esc_attr($cal['month']); ?>" open>
          <summary class="tap-collapse-summary">
            <span class="tap-collapse-icon" aria-hidden="true">▶</span>
            <h2><?php _e('Availability & Prices', 'travel-agency-platform'); ?></h2>
          </summary>
          <div class="tap-collapse-body">
          <p class="tap-avcal-help"><?php esc_html_e('Los días en verde tienen salidas disponibles. Haz clic en un día para seleccionarlo en el widget de reserva.', 'travel-agency-platform'); ?></p>
          <div class="tap-avcal-header">
            <div class="tap-avcal-nav">
              <a href="<?php echo esc_url(add_query_arg('cal_month', $cal['prev'])); ?>" class="tap-avcal-nav-btn" data-dir="-1" data-month="<?php echo esc_attr($cal['prev']); ?>" aria-label="<?php esc_attr_e('Mes anterior', 'travel-agency-platform'); ?>">&larr;</a>
              <span class="tap-avcal-label"><?php echo esc_html($cal['label']); ?></span>
              <a href="<?php echo esc_url(add_query_arg('cal_month', $cal['next'])); ?>" class="tap-avcal-nav-btn" data-dir="1" data-month="<?php echo esc_attr($cal['next']); ?>" aria-label="<?php esc_attr_e('Mes siguiente', 'travel-agency-platform'); ?>">&rarr;</a>
            </div>
            <div class="tap-avcal-legend">
              <span><span class="tap-avcal-swatch available"></span> <?php echo esc_html__('Disponible', 'travel-agency-platform'); ?></span>
              <span><span class="tap-avcal-swatch blocked"></span> <?php echo esc_html__('Bloqueado', 'travel-agency-platform'); ?></span>
              <span><span class="tap-avcal-swatch full"></span> <?php echo esc_html__('Completo', 'travel-agency-platform'); ?></span>
            </div>
          </div>
          <div class="tap-avcal-grid">
            <?php echo $cal['html']; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in calendar_month(). ?>
          </div>
        </div>
        </details>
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
                <span class="tap-privacy-consent-text"><?php printf(__('Acepto el <a href="%s" target="_blank" rel="noopener">Aviso de Privacidad</a> y consiento el tratamiento de mis datos personales para gestionar esta solicitud.', 'travel-agency-platform'), esc_url(TAP_Privacy::policy_url())); ?></span>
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
<?php
// Tour detail config for assets/js/tour-detail.js (JSON, never executed inline).
$tour_detail_config = [
    'serviceType' => $pt,
    'serviceId'   => (int) $id,
    'needsDate'   => (bool) $needs_date,
    'hasSlots'    => !empty($tour_has_slots),
    'slotsData'   => ('tap_tour' === $pt && isset($_by_date)) ? $_by_date : [],
    'prefillDate' => $prefill_date,
    'prefillSlot' => (int) $prefill_slot,
    'isRequest'   => TAP_Booking::booking_mode($pt, $id) === 'request',
    'createNonce' => wp_create_nonce('tap_booking_nonce'),
    'checkoutUrl' => home_url('/checkout'),
    'pluginUrl'   => TAP_PLUGIN_URL,
    'gallery'     => array_map(static function ($img_id) use ($id) {
        $src = wp_get_attachment_image_src((int) $img_id, 'large');
        return [
            'src'    => $src ? (string) $src[0] : '',
            'srcset' => (string) wp_get_attachment_image_srcset((int) $img_id, 'large'),
            'alt'    => (string) (get_post_meta((int) $img_id, '_wp_attachment_image_alt', true) ?: get_the_title($id)),
        ];
    }, $hero_gallery_ids),
    'i18n'        => [
        'selectSlot'          => __('— Selecciona horario —', 'travel-agency-platform'),
        'noSlotsForPeople'    => __('No hay horarios con cupo para %d personas', 'travel-agency-platform'),
        'allDay'              => __('Todo el día', 'travel-agency-platform'),
        'seat1'               => __('plaza', 'travel-agency-platform'),
        'seats'               => __('plazas', 'travel-agency-platform'),
        'noAvailabilityDate'  => __('No hay disponibilidad para esta fecha', 'travel-agency-platform'),
        'noSlotsDate'         => __('No hay horarios disponibles para esta fecha', 'travel-agency-platform'),
        'couponApplied'       => __('Cupón aplicado.', 'travel-agency-platform'),
        'couponInvalid'       => __('Cupón inválido o expirado.', 'travel-agency-platform'),
        'tourFull'            => __('El tour está completo para esta fecha.', 'travel-agency-platform'),
        'consentRequired'     => __('Debes aceptar el Aviso de Privacidad para continuar.', 'travel-agency-platform'),
        'noPrice'             => __('Este servicio no tiene precio publicado. Consulta con la agencia antes de reservar.', 'travel-agency-platform'),
        'selectDateSlot'      => __('Selecciona una fecha y horario para el tour.', 'travel-agency-platform'),
        'requestBooking'      => __('Solicitar reserva', 'travel-agency-platform'),
        'bookNow'             => __('Book Now', 'travel-agency-platform'),
        'genericError'        => __('Error', 'travel-agency-platform'),
        'bookingFailed'       => __('No pudimos crear tu reserva. Revisa tu conexión e inténtalo de nuevo.', 'travel-agency-platform'),
        'galleryLabel'        => __('Galería de imágenes', 'travel-agency-platform'),
        'prevImage'           => __('Imagen anterior', 'travel-agency-platform'),
        'nextImage'           => __('Imagen siguiente', 'travel-agency-platform'),
        'closeGallery'        => __('Cerrar galería', 'travel-agency-platform'),
    ],
];
?>
<script type="application/json" id="tap-tour-config"><?php echo wp_json_encode($tour_detail_config, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON_HEX_TAG escapes HTML delimiters. ?></script>
<?php get_footer(); ?>