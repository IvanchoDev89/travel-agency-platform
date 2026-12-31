<?php
/**
 * TAP_Shortcode_Account — account + agency dashboards and services:
 * [tap_dashboard], [tap_agency_panel], [tap_plans], [tap_agency_services],
 * [tap_agency_register] and [tap_chatbot].
 *
 * Extracted from TAP_Shortcodes (god class split, Fase 2).
 */
defined('ABSPATH') || exit;

class TAP_Shortcode_Account {
    public static function dashboard($atts) {
        if (!is_user_logged_in()) {
            return '<p>' . __('Please log in to access the dashboard.', 'travel-agency-platform') . '</p>';
        }

        $user = wp_get_current_user();
        $is_agency = in_array('tap_agency_admin', (array) $user->roles, true) || in_array('tap_agency_employee', (array) $user->roles, true);

        if ($is_agency) {
            /* Agency users are redirected to /mi-cuenta/ by
               TAP_Front_Dash::dashboard_redirect() before this renders; the
               legacy TAP_Shortcode_Agency_Panel was removed as dead code.
               This fallback only covers non-GET or edge renders. */
            return '<p class="tap-empty">' . esc_html__('Gestiona tus listados y reservas desde', 'travel-agency-platform')
                . ' <a href="' . esc_url(home_url('/mi-cuenta/')) . '">' . esc_html__('Mi Cuenta', 'travel-agency-platform') . '</a>.</p>';
        }

        ob_start();
        ?>
        <div class="tap-dashboard">
            <h2><?php printf(/* translators: %s: nombre del usuario */ esc_html__('Welcome, %s!', 'travel-agency-platform'), esc_html($user->display_name)); ?></h2>
            <div class="tap-dashboard-links">
                <a href="<?php echo esc_url(home_url('/my-bookings')); ?>" class="tap-btn"><?php esc_html_e('My Bookings', 'travel-agency-platform'); ?></a>
                <?php $tap_my_agency = (int) TAP_Booking::get_agency_for_user(get_current_user_id()); ?>
                <?php if ($tap_my_agency): ?>
                    <a href="<?php echo esc_url(add_query_arg('id', $tap_my_agency, home_url('/agency-profile'))); ?>" class="tap-btn"><?php esc_html_e('Agency Profile', 'travel-agency-platform'); ?></a>
                <?php endif; ?>
            </div>
            <?php echo do_shortcode('[tap_referral_dashboard]'); ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function agency_profile($atts) {
        $atts = shortcode_atts(['id' => 0], $atts);
        $agency_id = (int) $atts['id'];
        if (!$agency_id && isset($_GET['id'])) {
            $agency_id = (int) $_GET['id'];
        }
        $agency = $agency_id ? get_post($agency_id) : null;
        if (!$agency || $agency->post_type !== 'tap_agency') {
            return '<p class="tap-empty">' . esc_html__('Agencia no encontrada.', 'travel-agency-platform') . '</p>';
        }
        $can_preview = is_user_logged_in() && (
            current_user_can('manage_options')
            || (int) get_post_meta($agency_id, '_tap_agency_user_id', true) === get_current_user_id()
        );
        if (!$can_preview && ('publish' !== $agency->post_status || !TAP_Approval::is_approved($agency_id))) {
            return '<p class="tap-empty">' . esc_html__('Agencia no encontrada.', 'travel-agency-platform') . '</p>';
        }
        wp_enqueue_style('tap-agency-profile', TAP_PLUGIN_URL . 'assets/css/agency-profile.css', ['tap-public'], TAP_VERSION);
        wp_enqueue_script('tap-agency-profile', TAP_PLUGIN_URL . 'assets/js/agency-profile.js', [], TAP_VERSION, true);
        if (class_exists('TAP_Social_Profiles')) { TAP_Social_Profiles::enqueue_assets(); }

        $verified    = (bool) get_post_meta($agency_id, '_tap_agency_verified', true);
        // A badge is a trust signal: require real identity documents reviewed
        // by an operator, not just the legacy checkbox.
        if ($verified && class_exists('TAP_KYC_Docs')) {
            $kyc_docs = TAP_KYC_Docs::for_agency($agency_id);
            $approved = 0;
            foreach ($kyc_docs as $doc) { if ('approved' === $doc->status) { $approved++; } }
            $verified = $approved >= 2;
        }
        $commission  = TAP_Booking::get_agency_commission($agency_id);
        $email       = (string) get_post_meta($agency_id, '_tap_agency_email', true);
        $phone       = (string) get_post_meta($agency_id, '_tap_agency_phone', true);
        $whatsapp    = (string) get_post_meta($agency_id, '_tap_agency_whatsapp', true);
        $website     = (string) get_post_meta($agency_id, '_tap_agency_website', true);
        $address     = (string) get_post_meta($agency_id, '_tap_agency_address', true);
        $city        = (string) get_post_meta($agency_id, '_tap_agency_city', true);
        $country     = (string) get_post_meta($agency_id, '_tap_agency_country', true);
        $is_active   = get_post_meta($agency_id, '_tap_agency_is_active', true);
        // Sync from tap_agencies table if meta is empty.
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}tap_agencies WHERE user_id = %d LIMIT 1", (int) get_post_meta($agency_id, '_tap_agency_user_id', true)));
        if ($row) {
            if (!$email) $email = (string) $row->email;
            if (!$phone) $phone = (string) $row->phone;
            if (!$whatsapp) $whatsapp = (string) $row->whatsapp;
            if (!$website) $website = (string) $row->website;
            if (!$address) $address = (string) $row->address;
            if (!$city) $city = (string) $row->city;
            if (!$country) $country = (string) $row->country;
        }

        // Services published by this agency (bounded per type).
        $types = TAP_Post_Types::get_service_types();
        unset($types['tap_room'], $types['tap_agency']);
        $per_type_limit = max(1, (int) apply_filters('tap_agency_profile_services_limit', 24));
        $services_by_type = [];
        $total_services = 0;
        foreach ($types as $pt => $label) {
            $q = new WP_Query([
                'post_type'      => $pt,
                'post_status'    => 'publish',
                'posts_per_page' => $per_type_limit,
                'no_found_rows'  => false,
                'meta_key'       => TAP_Post_Types::agency_meta_key($pt),
                'meta_value'     => $agency_id,
                'fields'         => 'ids',
            ]);
            if ($q->posts) {
                $services_by_type[$pt] = [
                    'label' => $label,
                    'ids'   => array_map('intval', $q->posts),
                    'total' => (int) $q->found_posts,
                ];
                $total_services += (int) $q->found_posts;
            }
        }

        // Latest approved reviews across this agency's published services.
        $reviews = [];
        $agency_meta_keys = [];
        foreach (array_keys($types) as $pt) {
            $mk = TAP_Post_Types::agency_meta_key($pt);
            if ($mk) { $agency_meta_keys[] = $mk; }
        }
        if ($agency_meta_keys) {
            $type_list = array_keys($types);
            $type_ph = implode(',', array_fill(0, count($type_list), '%s'));
            $key_ph  = implode(',', array_fill(0, count($agency_meta_keys), '%s'));
            $reviews = $wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT r.* FROM {$wpdb->prefix}tap_reviews r
                 INNER JOIN {$wpdb->prefix}postmeta pm ON pm.post_id = r.service_id
                 INNER JOIN {$wpdb->prefix}posts p ON p.ID = r.service_id
                 WHERE r.is_approved = 1
                   AND p.post_status = 'publish'
                   AND p.post_type IN ({$type_ph})
                   AND pm.meta_key IN ({$key_ph})
                   AND pm.meta_value = %s
                 ORDER BY r.created_at DESC LIMIT 20",
                array_merge($type_list, $agency_meta_keys, [(string) $agency_id])
            ));
        }

        // Rating stats.
        $rating_avg = 0;
$rating_count = 0;
        if ($reviews) {
            $sum = 0;
            foreach ($reviews as $rv) { $sum += (float) $rv->rating; }
            $rating_count = count($reviews);
            $rating_avg = $rating_count ? $sum / $rating_count : 0;
        }

        // Leads count (for social proof).
        $leads_count = class_exists('TAP_Leads') ? TAP_Leads::count_for_agency($agency_id) : 0;

        ob_start();
        ?>
        <script type="application/ld+json">
        <?php
        echo wp_json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'TravelAgency',
            'name' => $agency->post_title,
            'description' => wp_strip_all_tags($agency->post_content),
            'url' => get_permalink($agency_id),
            'telephone' => $phone,
            'email' => $email,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $address,
                'addressLocality' => $city,
                'addressCountry' => $country,
            ],
            'aggregateRating' => $rating_count > 0 ? [
                '@type' => 'AggregateRating',
                'ratingValue' => round($rating_avg, 1),
                'reviewCount' => $rating_count,
            ] : null,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        ?>
        </script>
        <div class="tap-agency-profile tap-agency-landing">
            <!-- Hero -->
            <section class="tap-agency-hero">
                <div class="tap-agency-hero-cover">
                    <?php if (has_post_thumbnail($agency_id)): ?>
                        <?php echo get_the_post_thumbnail($agency_id, 'large', ['class' => 'tap-agency-hero-cover-img', 'loading' => 'eager', 'decoding' => 'async']); ?>
                    <?php endif; ?>
                    <div class="tap-agency-hero-overlay"></div>
                </div>
                <div class="tap-agency-hero-body">
                    <div class="tap-agency-hero-avatar">
                        <span><?php echo esc_html(mb_strtoupper(mb_substr($agency->post_title, 0, 2))); ?></span>
                    </div>
                    <div class="tap-agency-hero-info">
                        <h1 class="tap-agency-hero-title"><?php echo esc_html($agency->post_title); ?></h1>
                        <div class="tap-agency-hero-badges">
                            <?php if ($verified): ?>
                                <span class="tap-agency-badge tap-agency-badge--verified">✓ <?php esc_html_e('Verificada', 'travel-agency-platform'); ?></span>
                            <?php endif; ?>
                            <?php if ($rating_count > 0): ?>
                                <span class="tap-agency-badge tap-agency-badge--rating">★ <?php echo esc_html(number_format($rating_avg, 1)); ?> (<?php echo (int) $rating_count; ?>)</span>
                            <?php endif; ?>
                            <?php if ($city || $country): ?>
                                <span class="tap-agency-badge tap-agency-badge--location">📍 <?php echo esc_html(trim($city . ', ' . $country, ', ')); ?></span>
                            <?php endif; ?>
                            <?php if ($leads_count > 0): ?>
                                <span class="tap-agency-badge tap-agency-badge--leads"><?php echo (int) $leads_count; ?> <?php esc_html_e('consultas', 'travel-agency-platform'); ?></span>
                            <?php endif; ?>
                            <?php if (class_exists('TAP_Follows')): $agency_followers = TAP_Follows::count_followers('agency', (int) $agency_id); ?>
                                <span class="tap-agency-badge tap-agency-badge--followers">&#9829; <?php echo TAP_Follows::count_html('agency', (int) $agency_id); ?> <?php echo esc_html(_n('seguidor', 'seguidores', (int) $agency_followers, 'travel-agency-platform')); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($agency->post_content): ?>
                            <p class="tap-agency-hero-desc"><?php echo esc_html($agency->post_content); ?></p>
                        <?php endif; ?>
                        <div class="tap-agency-hero-ctas">
                            <?php if (class_exists('TAP_Follows')) { echo TAP_Follows::button('agency', (int) $agency_id); } ?>
                            <a href="#contacto" class="tap-btn tap-btn-primary tap-btn-sm"><?php esc_html_e('Solicitar cotización', 'travel-agency-platform'); ?></a>
                            <?php if ($email): ?><a href="mailto:<?php echo esc_attr($email); ?>" class="tap-btn tap-btn-sm"><?php esc_html_e('Email', 'travel-agency-platform'); ?></a><?php endif; ?>
                            <?php if ($phone): ?><a href="tel:<?php echo esc_attr($phone); ?>" class="tap-btn tap-btn-sm"><?php esc_html_e('Llamar', 'travel-agency-platform'); ?></a><?php endif; ?>
                            <?php if ($whatsapp): ?><a href="https://wa.me/<?php echo esc_attr(preg_replace('/[^0-9]/', '', $whatsapp)); ?>" target="_blank" rel="noopener" class="tap-btn tap-btn-sm tap-btn-primary"><?php esc_html_e('WhatsApp', 'travel-agency-platform'); ?></a><?php endif; ?>
                            <?php if ($website): ?><a href="<?php echo esc_url($website); ?>" target="_blank" rel="noopener" class="tap-btn tap-btn-sm tap-btn-outline"><?php esc_html_e('Sitio web', 'travel-agency-platform'); ?></a><?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Stats -->
            <div class="tap-agency-stats">
                <div class="tap-agency-stat"><span class="tap-agency-stat-num"><?php echo (int) $total_services; ?></span><span class="tap-agency-stat-label"><?php esc_html_e('Servicios', 'travel-agency-platform'); ?></span></div>
                <div class="tap-agency-stat"><span class="tap-agency-stat-num"><?php echo (int) count($services_by_type); ?></span><span class="tap-agency-stat-label"><?php esc_html_e('Categorías', 'travel-agency-platform'); ?></span></div>
                <div class="tap-agency-stat"><span class="tap-agency-stat-num"><?php echo (int) $rating_count; ?></span><span class="tap-agency-stat-label"><?php esc_html_e('Reseñas', 'travel-agency-platform'); ?></span></div>
                <?php if ($rating_count > 0): ?>
                <div class="tap-agency-stat"><span class="tap-agency-stat-num"><?php echo esc_html(number_format($rating_avg, 1)); ?></span><span class="tap-agency-stat-label"><?php esc_html_e('Rating', 'travel-agency-platform'); ?></span></div>
                <?php endif; ?>
            </div>

            <!-- Tab navigation -->
            <nav class="tap-agency-tabs" aria-label="<?php esc_attr_e('Navegación de secciones', 'travel-agency-platform'); ?>">
                <a href="#servicios" class="tap-agency-tab is-active"><?php esc_html_e('Servicios', 'travel-agency-platform'); ?></a>
                <?php if ($reviews): ?><a href="#resenas" class="tap-agency-tab"><?php esc_html_e('Reseñas', 'travel-agency-platform'); ?></a><?php endif; ?>
                <a href="#contacto" class="tap-agency-tab"><?php esc_html_e('Contacto', 'travel-agency-platform'); ?></a>
            </nav>

            <!-- Main + Sidebar -->
            <div class="tap-agency-layout">
                <main class="tap-agency-main">
                    <!-- Services -->
                    <?php if ($services_by_type): ?>
                    <section class="tap-agency-section" id="servicios">
                        <h2 class="tap-agency-section-title"><?php esc_html_e('Servicios', 'travel-agency-platform'); ?></h2>
                        <?php foreach ($services_by_type as $pt => $info): ?>
                            <div class="tap-agency-service-group">
                                <h3 class="tap-agency-service-group-title"><?php echo esc_html($info['label']); ?> <span class="tap-agency-service-group-count">(<?php echo (int) ($info['total'] ?? count($info['ids'])); ?>)</span></h3>
                                <div class="tap-agency-services-grid">
                                    <?php foreach ($info['ids'] as $sid): ?>
                                        <?php $sp = get_post($sid); ?>
                                        <?php if (!$sp) continue; ?>
                                        <article class="tap-agency-service-card">
                                            <?php if (has_post_thumbnail($sid)): ?>
                                                <a href="<?php echo esc_url(get_permalink($sid)); ?>" class="tap-agency-service-card-img"><?php echo get_the_post_thumbnail($sid, 'medium', ['loading' => 'lazy', 'decoding' => 'async']); ?></a>
                                            <?php endif; ?>
                                            <div class="tap-agency-service-card-body">
                                                <h3><a href="<?php echo esc_url(get_permalink($sid)); ?>"><?php echo esc_html($sp->post_title); ?></a></h3>
                                                <p class="tap-agency-service-excerpt"><?php echo esc_html(wp_trim_words($sp->post_excerpt ?: $sp->post_content, 18)); ?></p>
                                                <?php
                                                // Canonical price keys live in TAP_API; the old
                                                // hardcoded list used keys no metabox ever writes.
                                                $price_meta = (string) TAP_API::get_price_key($sp->post_type);
                                                if ($price_meta && get_post_meta($sid, $price_meta, true) === '') { $price_meta = ''; }
                                                if ($price_meta) {
                                                    $pval = (float) get_post_meta($sid, $price_meta, true);
                                                    if ($pval > 0) {
                                                        echo '<div class="tap-agency-service-price">' . esc_html(TAP_Currency::fmt($pval)) . '</div>';
                                                    }
                                                }
                                                ?>
                                                <a href="<?php echo esc_url(get_permalink($sid)); ?>" class="tap-btn tap-btn-outline tap-btn-sm"><?php esc_html_e('Ver detalle', 'travel-agency-platform'); ?></a>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </section>
                    <?php else: ?>
                        <p class="tap-empty"><?php esc_html_e('Esta agencia aún no tiene servicios publicados.', 'travel-agency-platform'); ?></p>
                    <?php endif; ?>

                    <!-- Reviews -->
                    <?php if ($reviews): ?>
                    <section class="tap-agency-section" id="resenas">
                        <h2 class="tap-agency-section-title"><?php esc_html_e('Reseñas', 'travel-agency-platform'); ?> <span class="tap-agency-section-count">(<?php echo (int) $rating_count; ?>)</span></h2>
                        <div class="tap-agency-reviews">
                            <?php foreach ($reviews as $rv): ?>
                                <article class="tap-agency-review">
                                    <div class="tap-agency-review-header">
                                        <strong><?php echo esc_html(get_the_author_meta('display_name', $rv->user_id) ?: __('Viajero', 'travel-agency-platform')); ?></strong>
                                        <?php if ($rv->is_verified): ?><span class="tap-agency-verified">✓ <?php esc_html_e('Verificado', 'travel-agency-platform'); ?></span><?php endif; ?>
                                        <span class="tap-agency-review-stars"><?php echo str_repeat('★', (int) $rv->rating); ?></span>
                                    </div>
                                    <?php if ($rv->title): ?><h4 class="tap-agency-review-title"><?php echo esc_html($rv->title); ?></h4><?php endif; ?>
                                    <p class="tap-agency-review-content"><?php echo esc_html($rv->content); ?></p>
                                    <?php
                                    $imgs = array_filter(array_map('absint', explode(',', (string) $rv->images)));
                                    if ($imgs):
                                    ?>
                                        <div class="tap-agency-review-images">
                                            <?php foreach ($imgs as $img_id): ?>
                                                <?php $iu = wp_get_attachment_image_url($img_id, 'thumbnail'); ?>
                                                <?php if (!$iu) continue; ?>
                                                <img src="<?php echo esc_url($iu); ?>" alt="" loading="lazy">
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <small class="tap-agency-review-date"><?php echo esc_html($rv->created_at); ?></small>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <?php endif; ?>
                </main>

                <aside class="tap-agency-sidebar">
                    <!-- Contact card -->
                    <div class="tap-agency-card tap-agency-card--contact" id="contacto">
                        <h3><?php esc_html_e('Contacto', 'travel-agency-platform'); ?></h3>
                        <ul class="tap-agency-contact-list">
                            <?php if ($email): ?><li><strong><?php esc_html_e('Email', 'travel-agency-platform'); ?>:</strong> <a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a></li><?php endif; ?>
                            <?php if ($phone): ?><li><strong><?php esc_html_e('Teléfono', 'travel-agency-platform'); ?>:</strong> <a href="tel:<?php echo esc_attr($phone); ?>"><?php echo esc_html($phone); ?></a></li><?php endif; ?>
                            <?php if ($whatsapp): ?><li><strong>WhatsApp:</strong> <a href="https://wa.me/<?php echo esc_attr(preg_replace('/[^0-9]/', '', $whatsapp)); ?>" target="_blank" rel="noopener"><?php echo esc_html($whatsapp); ?></a></li><?php endif; ?>
                            <?php if ($address || $city || $country): ?><li><strong><?php esc_html_e('Dirección', 'travel-agency-platform'); ?>:</strong> <?php echo esc_html(trim($address . ', ' . $city . ', ' . $country, ', ')); ?></li><?php endif; ?>
                            <?php if ($address || $city || $country): ?>
                            <li><a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode(trim($address . ' ' . $city . ' ' . $country)); ?>" target="_blank" rel="noopener" class="tap-agency-map-link">📍 <?php esc_html_e('Ver en mapa', 'travel-agency-platform'); ?></a></li>
                            <?php endif; ?>
                        </ul>
                        <?php if ($website): ?>
                            <a href="<?php echo esc_url($website); ?>" target="_blank" rel="noopener" class="tap-btn tap-btn-outline tap-btn-sm tap-agency-card-cta"><?php esc_html_e('Visitar sitio web', 'travel-agency-platform'); ?></a>
                        <?php endif; ?>
                    </div>

                    <!-- Chat -->
                    <div class="tap-agency-card">
                        <h3><?php esc_html_e('Chat directo', 'travel-agency-platform'); ?></h3>
                        <p class="tap-agency-card-desc"><?php esc_html_e('Envía un mensaje a la agencia. Te responderán lo antes posible.', 'travel-agency-platform'); ?></p>
                        <?php echo do_shortcode('[tap_lead_form agency="' . (int) $agency_id . '" source="agency"]'); ?>
                    </div>

                    <!-- Newsletter -->
                    <div class="tap-agency-card tap-agency-card--newsletter">
                        <h3><?php esc_html_e('Newsletter', 'travel-agency-platform'); ?></h3>
                        <p class="tap-agency-card-desc"><?php esc_html_e('Recibe ofertas y novedades de esta agencia.', 'travel-agency-platform'); ?></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="tap-agency-newsletter-form">
                            <input type="hidden" name="action" value="tap_lead_form">
            <?php wp_nonce_field('tap_lead_nonce', 'nonce'); ?>
                            <input type="hidden" name="agency_id" value="<?php echo (int) $agency_id; ?>">
                            <input type="email" name="email" placeholder="<?php esc_attr_e('Tu email', 'travel-agency-platform'); ?>" required>
                            <button type="submit" class="tap-btn tap-btn-primary tap-btn-sm"><?php esc_html_e('Suscribirme', 'travel-agency-platform'); ?></button>
                        </form>
                    </div>
                </aside>
            </div>

            <!-- Final CTA -->
            <section class="tap-agency-final-cta">
                <h2><?php esc_html_e('¿Listo para tu próximo viaje?', 'travel-agency-platform'); ?></h2>
                <p><?php esc_html_e('Contáctanos y te ayudamos a planificar una experiencia inolvidable.', 'travel-agency-platform'); ?></p>
                <div class="tap-agency-hero-ctas" style="justify-content:center;">
                    <?php if ($whatsapp): ?><a href="https://wa.me/<?php echo esc_attr(preg_replace('/[^0-9]/', '', $whatsapp)); ?>" target="_blank" rel="noopener" class="tap-btn tap-btn-primary"><?php esc_html_e('WhatsApp', 'travel-agency-platform'); ?></a><?php endif; ?>
                    <?php if ($email): ?><a href="mailto:<?php echo esc_attr($email); ?>" class="tap-btn tap-btn-outline"><?php esc_html_e('Email', 'travel-agency-platform'); ?></a><?php endif; ?>
                    <a href="#servicios" class="tap-btn tap-btn-outline"><?php esc_html_e('Ver servicios', 'travel-agency-platform'); ?></a>
                </div>
            </section>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function plans($atts) {
        if (!class_exists('TAP_Subscriptions')) {
            return '<p class="tap-empty">' . esc_html__('Plans are not available.', 'travel-agency-platform') . '</p>';
        }
        $plans = TAP_Subscriptions::get_plans();
        if (!$plans) {
            return '<p class="tap-empty">' . esc_html__('No plans configured yet.', 'travel-agency-platform') . '</p>';
        }

        $user      = wp_get_current_user();
        $agency_id = 0;
        if (is_user_logged_in()) {
            $agency_id = (int) TAP_Booking::get_agency_for_user($user->ID);
        }
        // Contracting a plan is gated by the approval review, so the paying
        // buttons must not be rendered for an agency that cannot subscribe
        // yet: they only promise a dead end.
        $agency_ok  = $agency_id && TAP_Approval::is_approved($agency_id);
        $current      = $agency_id ? TAP_Subscriptions::current_subscription($agency_id) : null;
        $active_plan  = $agency_id ? TAP_Subscriptions::active_plan($agency_id) : null;
        $nonce        = wp_create_nonce('tap_plan_nonce');
        $paypal_ready = class_exists('TAP_PayPal') ? TAP_PayPal::is_ready() : false;

        $html = '<div class="tap-plans-grid">';
        foreach ($plans as $plan) {
            $is_current  = $active_plan && (int) $active_plan->id === (int) $plan->id;
            $is_pending  = $current && 'pending' === $current->status && (int) $current->plan_id === (int) $plan->id;
            $features    = json_decode($plan->features ?: '', true);
            if (!is_array($features)) {
                $features = array_filter(array_map('trim', explode("\n", (string) $plan->features)));
            }
            $limit_txt = (int) $plan->listing_limit < 0
                ? __('Listados ilimitados', 'travel-agency-platform')
                /* translators: %d: número máximo de listados permitidos por el plan */
                : sprintf(__('Hasta %d listados', 'travel-agency-platform'), (int) $plan->listing_limit);
            $commission_txt = null !== $plan->commission_rate
                /* translators: %s: porcentaje de comisión */
                ? sprintf(__('Comisión solo %s%%', 'travel-agency-platform'), (float) $plan->commission_rate)
                : __('Comisión estándar', 'travel-agency-platform');

            $html .= '<div class="tap-plan-card' . ($is_current ? ' tap-plan-active' : '') . '">';
            $html .= '<div class="tap-plan-head">';
            $html .= '<h3>' . esc_html($plan->name) . '</h3>';
            $html .= '<p class="tap-plan-price">' . esc_html(TAP_Currency::fmt($plan->price_monthly)) . ' <span>' . esc_html__('/mes', 'travel-agency-platform') . '</span></p>';
            $html .= '</div>';
            if ((int) $plan->featured_slots > 0) {
                /* translators: %d: número de destacados incluidos en el plan */
                $featured_txt = sprintf(__('%d destacado(s)', 'travel-agency-platform'), (int) $plan->featured_slots);
            } else {
                $featured_txt = __('Sin destacados', 'travel-agency-platform');
            }
            $norm_feature = static function ($text) {
                $text = remove_accents(wp_strip_all_tags((string) $text));
                $text = function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
                return trim((string) preg_replace('/\s+/', ' ', $text));
            };
            $seen_features = [];
            foreach ([$limit_txt, $commission_txt, $featured_txt] as $computed_line) {
                $seen_features[$norm_feature($computed_line)] = true;
            }
            $html .= '<ul class="tap-plan-features">';
            $html .= '<li>' . esc_html($limit_txt) . '</li>';
            $html .= '<li>' . esc_html($commission_txt) . '</li>';
            $html .= '<li>' . esc_html($featured_txt) . '</li>';
            foreach ($features as $f) {
                if (!is_string($f) || '' === trim($f)) {
                    continue;
                }
                $nf = $norm_feature($f);
                // The structured columns above already list limit, commission and featured slots;
                // skip stored lines that only repeat them (seeded plans include both).
                if (isset($seen_features[$nf])) {
                    continue;
                }
                if (preg_match('/^(?:hasta\s+)?\d+\s+listados?$/', $nf)
                    || 'listados ilimitados' === $nf
                    || preg_match('/^comision\b.*(%|estandar)$/', $nf)
                    || preg_match('/^(?:\d+\s+)?destacados?(?:\s*\/\s*mes|\s+mensual(?:es)?)?$/', $nf)
                    || 'sin destacados' === $nf) {
                    continue;
                }
                $seen_features[$nf] = true;
                $html .= '<li>' . esc_html($f) . '</li>';
            }
            $html .= '</ul>';
            if ($is_current) {
                $html .= '<p class="tap-plan-badge">' . esc_html__('Plan actual', 'travel-agency-platform') . '</p>';
            } elseif ($is_pending) {
                $html .= '<p class="tap-plan-badge tap-plan-pending">' . esc_html__('Pago pendiente de confirmación', 'travel-agency-platform') . '</p>';
            } elseif ($agency_ok && (float) $plan->price_monthly > 0) {
                // Free plans are never sold: both subscription endpoints reject a
                // price of 0, so a button on that card would only lead to an error.
                $html .= $paypal_ready
                    ? '<button type="button" class="tap-btn tap-btn-primary tap-plan-paypal" data-plan-id="' . (int) $plan->id . '" data-plan-name="' . esc_attr($plan->name) . '" data-amount="' . esc_attr((float) $plan->price_monthly) . '">' . esc_html__('Pagar con PayPal', 'travel-agency-platform') . '</button>'
                    : '<button type="button" class="tap-btn tap-btn-primary tap-plan-subscribe" data-plan-id="' . (int) $plan->id . '" data-nonce="' . esc_attr($nonce) . '">' . esc_html__('Seleccionar plan', 'travel-agency-platform') . '</button>';
            }
            $html .= '</div>';
        }
        $html .= '</div>';

        if ($agency_id && !$agency_ok) {
            $html .= '<p class="tap-plan-note tap-plan-review">' . esc_html__('Tu agencia está en revisión. Podrás contratar un plan cuando un administrador la apruebe.', 'travel-agency-platform') . '</p>';
        } elseif ($agency_id && !$current) {
            $html .= '<p class="tap-plan-note">' . esc_html__('Tu agencia usa el plan Gratis. Elige un plan para desbloquear más listados y una comisión menor.', 'travel-agency-platform') . '</p>';
        } elseif (!$agency_id) {
            $html .= '<p class="tap-plan-note">' . esc_html__('Inicia sesión como agencia para seleccionar un plan.', 'travel-agency-platform') . '</p>';
        }

        $html .= '<script>
        (function($){
          $(document).on("click", ".tap-plan-subscribe", function(){
            var $btn = $(this).prop("disabled", true);
            $.post(tap_ajax.ajax_url, {
              action: "tap_agency_subscribe",
              plan_id: $btn.data("plan-id"),
              nonce: $btn.data("nonce")
            }).done(function(res){
              if (res && res.success) {
                alert(res.data.message);
                window.location.reload();
              } else {
                alert(res && res.data && res.data.message ? res.data.message : "Error");
                $btn.prop("disabled", false);
              }
            }).fail(function(){ alert("Error"); $btn.prop("disabled", false); });
          });

          var paypalReady = false;
          function initPlanPayPal() {
            if (typeof tapPayPal === "undefined" || paypalReady) return;
            paypalReady = true;
            document.querySelectorAll(".tap-plan-paypal").forEach(function(btn){
              var planId = btn.getAttribute("data-plan-id");
              tapPayPal.Buttons({
                createOrder: function(){
                  return $.post(tap_ajax.ajax_url, {
                    action: "tap_subscribe_paypal",
                    plan_id: planId,
                    nonce: ' . wp_json_encode($nonce) . '
                  }).then(function(res){
                    if (res.success) return res.data.order_id;
                    throw new Error(res.data.message || "Error");
                  });
                },
                onApprove: function(data){
                  return $.post(tap_ajax.ajax_url, {
                    action: "tap_capture_subscription_paypal",
                    paypal_order_id: data.orderID,
                    nonce: ' . wp_json_encode($nonce) . '
                  }).then(function(res){
                    if (res.success) { alert(res.data.message); window.location.reload(); }
                    else { alert(res.data.message || "Error"); }
                  });
                }
              }).render(btn);
            });
          }
          var planCheck = setInterval(function(){ if (typeof tapPayPal !== "undefined") { initPlanPayPal(); clearInterval(planCheck); } }, 300);
          setTimeout(function(){ clearInterval(planCheck); }, 15000);
        })(jQuery);
        </script>';

        if ($paypal_ready) {
            $html .= '<script src="https://www.paypal.com/sdk/js?client-id=' . esc_attr(TAP_PayPal::get_client_id()) . '&currency=' . esc_attr(TAP_Currency::checkout_code()) . '" data-namespace="tapPayPal"></script>';
        }

        return '<div class="tap-container tap-plans-page">' . $html . '</div>';
    }


    public static function agency_services($atts) {
        $atts = shortcode_atts(['agency' => 0, 'limit' => 100], $atts);
        $agency_id = intval($atts['agency']);
        if (!$agency_id) return '';
        $limit = (int) $atts['limit'];
        if ($limit <= 0 || $limit > 200) {
            $limit = 100;
        }

        if (!TAP_Approval::is_approved($agency_id)) {
            $can_view = current_user_can('manage_options');
            if (!$can_view) {
                $owner_id = (int) get_post_meta($agency_id, '_tap_agency_user_id', true);
                $can_view = $owner_id === get_current_user_id();
            }
            if (!$can_view) {
                return '';
            }
        }

        $all_services = [];
        $types = ['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package'];

        // IDs resolved per type with indexed meta lookups (no OR meta_query).
        $ids = [];
        foreach ($types as $type) {
            $prefix = '_tap_' . TAP_Post_Types::meta_prefix($type) . '_agency_id';
            $ids = array_merge($ids, TAP_Shortcodes::ids_by_meta([$prefix], $agency_id));
        }
        $posts = get_posts([
            'post_type'      => $types,
            'posts_per_page' => $limit,
            'post_status'    => 'publish',
            'post__in'       => array_values(array_unique($ids)) ?: [0],
            'no_found_rows'  => true,
        ]);

        foreach ($posts as $p) {
            $all_services[] = $p;
        }

        if (empty($all_services)) {
            return '<p>' . __('No services from this agency.', 'travel-agency-platform') . '</p>';
        }

        ob_start();
        ?>
        <div class="tap-agency-services">
            <?php foreach ($all_services as $service): ?>
                <div class="tap-service-mini">
                    <a href="<?php echo esc_url(get_permalink($service->ID)); ?>">
                        <?php echo esc_html($service->post_title); ?>
                    </a>
                    <span class="tap-service-type">(<?php echo esc_html(TAP_Post_Types::get_service_types()[$service->post_type] ?? $service->post_type); ?>)</span>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function agency_register($atts) {
        if (is_user_logged_in()) {
            return '<p>' . esc_html__('Ya tenés una cuenta iniciada.', 'travel-agency-platform') . ' <a href="' . esc_url(home_url('/mi-cuenta/')) . '">' . esc_html__('Ir a mi cuenta', 'travel-agency-platform') . '</a></p>';
        }

        $signup_commission = (float) apply_filters('tap_signup_commission', get_option('tap_commission_default', 10));
        $tap_steps = [
            1 => __('Cuenta', 'travel-agency-platform'),
            2 => __('Contacto', 'travel-agency-platform'),
            3 => __('Ubicación', 'travel-agency-platform'),
            4 => __('Verificación', 'travel-agency-platform'),
        ];

        ob_start();
        ?>
        <div class="tap-register">
            <h2><?php esc_html_e('Registra tu agencia', 'travel-agency-platform'); ?></h2>
            <p class="tap-register-intro"><?php esc_html_e('Crea una cuenta de agencia, publica tus alojamientos y tours, y empieza a recibir reservas de miles de viajeros.', 'travel-agency-platform'); ?></p>

            <div class="tap-commission-info-box">
                <span class="tap-commission-info-icon" aria-hidden="true">💰</span>
                <div>
                    <strong><?php esc_html_e('Cómo funcionan las comisiones', 'travel-agency-platform'); ?></strong>
                    <p>
                        <?php
                        echo esc_html(sprintf(
                            /* translators: %s: porcentaje de comisión de la plataforma */
                            __('La plataforma cobra una comisión por cada reserva confirmada. Tú recibes el resto directamente en tu cuenta. Sin costos fijos mensuales (plan gratuito disponible). Comisión típica: %s%% (varía según el plan).', 'travel-agency-platform'),
                            number_format_i18n($signup_commission, 0)
                        ));
                        ?>
                    </p>
                </div>
            </div>

            <div class="tap-reg-stepper" id="tap-reg-stepper" role="tablist" aria-label="<?php esc_attr_e('Pasos para registrar tu agencia', 'travel-agency-platform'); ?>">
                <span class="tap-reg-stepper-progress" aria-hidden="true"></span>
                <?php foreach ($tap_steps as $step_num => $step_label) : ?>
                    <button type="button" class="tap-reg-step<?php echo 1 === $step_num ? ' is-active' : ''; ?>" data-step="<?php echo (int) $step_num; ?>" role="tab" aria-selected="<?php echo 1 === $step_num ? 'true' : 'false'; ?>" aria-label="<?php printf(/* translators: 1: step number, 2: step label */ esc_attr__('Paso %1$d: %2$s', 'travel-agency-platform'), (int) $step_num, esc_attr($step_label)); ?>">
                        <span class="tap-reg-step-num"><?php echo (int) $step_num; ?></span>
                        <span class="tap-reg-step-label"><?php echo esc_html($step_label); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <form id="tap-agency-register-form" class="tap-form tap-reg-wizard-form" autocomplete="on" data-active-step="1">
                <div class="tap-hp-field" aria-hidden="true">
                    <input type="text" name="tap_hp" tabindex="-1" autocomplete="off" value="">
                </div>

                <fieldset class="tap-reg-fieldset is-active" data-step="1">
                    <legend><?php esc_html_e('Cuenta', 'travel-agency-platform'); ?></legend>
                    <div class="tap-input-group">
                        <label for="tap_reg_agency_name"><?php esc_html_e('Agency Name', 'travel-agency-platform'); ?> *</label>
                        <input type="text" id="tap_reg_agency_name" name="agency_name" class="tap-input" autocomplete="organization" placeholder="<?php esc_attr_e('Ej: Turismo Aventura CR', 'travel-agency-platform'); ?>" required>
                    </div>
                    <div class="tap-input-group">
                        <label for="tap_reg_email"><?php esc_html_e('Email', 'travel-agency-platform'); ?> *</label>
                        <input type="email" id="tap_reg_email" name="email" class="tap-input" autocomplete="email" placeholder="contacto@tuagencia.com" required value="<?php echo esc_attr(sanitize_email(wp_unslash($_GET['email'] ?? ''))); ?>">
                        <?php if (!empty($_GET['booking'])): ?>
                            <input type="hidden" name="claim_booking" value="<?php echo esc_attr(sanitize_text_field(wp_unslash($_GET['booking'] ?? ''))); ?>">
                        <?php endif; ?>
                    </div>
                    <div class="tap-input-group">
                        <label for="tap_reg_username"><?php esc_html_e('Username', 'travel-agency-platform'); ?> *</label>
                        <input type="text" id="tap_reg_username" name="username" class="tap-input" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="tuagencia" pattern="[a-zA-Z0-9_]+" required>
                        <span class="tap-field-hint"><?php esc_html_e('Solo letras, números y guion bajo.', 'travel-agency-platform'); ?></span>
                    </div>
                    <div class="tap-input-group">
                        <label for="tap_reg_password"><?php esc_html_e('Password', 'travel-agency-platform'); ?> *</label>
                        <div class="tap-password-wrap">
                            <input type="password" id="tap_reg_password" name="password" class="tap-input" autocomplete="new-password" minlength="8" required>
                            <button type="button" class="tap-password-toggle" data-target="tap_reg_password" aria-label="<?php esc_attr_e('Mostrar contraseña', 'travel-agency-platform'); ?>" aria-pressed="false">
                                <svg class="tap-eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="tap-eye-closed" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                            </button>
                        </div>
                        <span class="tap-field-hint"><?php esc_html_e('Mínimo 8 caracteres.', 'travel-agency-platform'); ?></span>
                    </div>
                </fieldset>

                <fieldset class="tap-reg-fieldset" data-step="2" hidden>
                    <legend><?php esc_html_e('Contacto', 'travel-agency-platform'); ?></legend>
                    <div class="tap-input-group">
                        <label for="tap_reg_phone"><?php esc_html_e('Phone', 'travel-agency-platform'); ?></label>
                        <input type="text" id="tap_reg_phone" name="phone" class="tap-input" autocomplete="tel" placeholder="+506 8888 8888">
                    </div>
                    <div class="tap-input-group">
                        <label for="tap_reg_whatsapp"><?php esc_html_e('WhatsApp', 'travel-agency-platform'); ?></label>
                        <input type="text" id="tap_reg_whatsapp" name="whatsapp" class="tap-input" autocomplete="tel" placeholder="+506 8888 8888">
                    </div>
                    <div class="tap-input-group">
                        <label for="tap_reg_website"><?php esc_html_e('Website', 'travel-agency-platform'); ?></label>
                        <input type="url" id="tap_reg_website" name="website" class="tap-input" autocomplete="url" placeholder="https://tuagencia.com">
                    </div>
                </fieldset>

                <fieldset class="tap-reg-fieldset" data-step="3" hidden>
                    <legend><?php esc_html_e('Ubicación', 'travel-agency-platform'); ?></legend>
                    <div class="tap-input-group">
                        <label for="tap_reg_city"><?php esc_html_e('City', 'travel-agency-platform'); ?></label>
                        <input type="text" id="tap_reg_city" name="city" class="tap-input" autocomplete="address-level2" placeholder="La Fortuna">
                    </div>
                    <div class="tap-input-group">
                        <label for="tap_reg_country"><?php esc_html_e('Country', 'travel-agency-platform'); ?></label>
                        <input type="text" id="tap_reg_country" name="country" class="tap-input" autocomplete="country-name" placeholder="Costa Rica">
                    </div>
                    <div class="tap-input-group">
                        <label for="tap_reg_address"><?php esc_html_e('Address', 'travel-agency-platform'); ?></label>
                        <input type="text" id="tap_reg_address" name="address" class="tap-input" autocomplete="street-address" placeholder="<?php esc_attr_e('Dirección de la agencia', 'travel-agency-platform'); ?>">
                    </div>
                </fieldset>

                <fieldset class="tap-reg-fieldset" data-step="4" hidden>
                    <legend><?php esc_html_e('Verificación', 'travel-agency-platform'); ?></legend>
                    <div class="tap-input-group">
                        <label for="tap_reg_description"><?php esc_html_e('Describe tu agencia', 'travel-agency-platform'); ?></label>
                        <textarea id="tap_reg_description" name="description" class="tap-input" rows="4" placeholder="<?php esc_attr_e('Contanos qué servicios ofrecés, tu experiencia y zona de cobertura.', 'travel-agency-platform'); ?>"></textarea>
                    </div>
                    <div class="tap-register-kyc">
                        <h3><?php esc_html_e('Identificación (verificación de la agencia)', 'travel-agency-platform'); ?></h3>
                        <p class="tap-register-intro"><?php esc_html_e('Tus datos de identificación solo los revisa el administrador para aprobar tu agencia.', 'travel-agency-platform'); ?></p>
                        <div class="tap-form-grid">
                            <div class="tap-input-group tap-span-2">
                                <label for="tap_reg_kyc_legal_name"><?php esc_html_e('Representante legal / razón social', 'travel-agency-platform'); ?> *</label>
                                <input type="text" id="tap_reg_kyc_legal_name" name="kyc_legal_name" class="tap-input" autocomplete="name" placeholder="<?php esc_attr_e('Nombre completo o razón social', 'travel-agency-platform'); ?>" required>
                            </div>
                            <div class="tap-input-group">
                                <label for="tap_reg_kyc_doc_type"><?php esc_html_e('Tipo de documento', 'travel-agency-platform'); ?> *</label>
                                <select name="kyc_doc_type" id="tap_reg_kyc_doc_type" class="tap-input" required>
                                    <option value="">—</option>
                                    <option value="fisica"><?php esc_html_e('Física', 'travel-agency-platform'); ?></option>
                                    <option value="juridica"><?php esc_html_e('Jurídica', 'travel-agency-platform'); ?></option>
                                </select>
                            </div>
                            <div class="tap-input-group">
                                <label for="tap_reg_kyc_doc_number"><?php esc_html_e('Cédula', 'travel-agency-platform'); ?> *</label>
                                <input type="text" id="tap_reg_kyc_doc_number" name="kyc_doc_number" class="tap-input" placeholder="<?php esc_attr_e('Número de cédula', 'travel-agency-platform'); ?>" required>
                            </div>
                            <div class="tap-input-group tap-span-2" id="tap_reg_kyc_tax_wrap" hidden>
                                <label for="tap_reg_kyc_legal_tax_id"><?php esc_html_e('Cédula jurídica', 'travel-agency-platform'); ?></label>
                                <input type="text" id="tap_reg_kyc_legal_tax_id" name="kyc_legal_tax_id" class="tap-input" placeholder="<?php esc_attr_e('Número de cédula jurídica', 'travel-agency-platform'); ?>">
                            </div>
                            <div class="tap-input-group tap-span-2">
                                <label class="tap-check-label"><input type="checkbox" name="kyc_accept" value="1" required> <?php esc_html_e('Confirmo que los datos son verídicos y acepto los términos y condiciones de verificación.', 'travel-agency-platform'); ?></label>
                            </div>
                            <div class="tap-input-group tap-span-2">
                                <?php echo TAP_Privacy::consent_field('agency_registration'); ?>
                            </div>
                        </div>
                    </div>
                </fieldset>

                <div class="tap-reg-wizard-actions">
                    <button type="button" class="tap-btn tap-btn-ghost tap-reg-prev" hidden><?php esc_html_e('Atrás', 'travel-agency-platform'); ?></button>
                    <button type="button" class="tap-btn tap-btn-primary tap-reg-next"><?php esc_html_e('Siguiente', 'travel-agency-platform'); ?></button>
                    <button type="submit" class="tap-btn tap-btn-primary tap-reg-submit-btn" hidden><?php esc_html_e('Crear mi cuenta de agencia', 'travel-agency-platform'); ?></button>
                </div>
                <div id="tap-register-message" class="tap-booking-message" role="status" aria-live="polite"></div>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }


    public static function chatbot() {
        $id = 'tap-chat-' . wp_unique_id();
        ob_start();
        ?>
        <section class="tap-chat" id="<?php echo esc_attr($id); ?>" role="dialog" aria-label="<?php esc_attr_e('Asistente de viajes', 'travel-agency-platform'); ?>">
            <header class="tap-chat-header">
                <h2 class="tap-chat-title"><?php esc_html_e('Asistente de viajes', 'travel-agency-platform'); ?></h2>
            </header>
            <div class="tap-chat-panel" aria-hidden="true">
                <div class="tap-chat-messages" aria-live="polite">
                    <div class="tap-chat-msg tap-chat-msg--bot tap-chat-msg--intro"><?php esc_html_e('¡Hola! Soy el asistente de viajes. Pregunta por alojamientos, tours, bonos o agencias, o toca una sugerencia.', 'travel-agency-platform'); ?></div>
                    <div class="tap-chat-chips">
                        <?php foreach (['How do I book a stay?', 'How do I search trips?', 'How do I pay my voucher?', 'How do I cancel a booking?', 'How do I join as an agency?'] as $chip): ?>
                            <button type="button" class="tap-chat-chip" aria-label="<?php echo esc_attr(__($chip, 'travel-agency-platform')); ?>"><?php echo esc_html__($chip, 'travel-agency-platform'); ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <form class="tap-chat-input" autocomplete="off">
                    <label for="<?php echo esc_attr($id); ?>-input" class="screen-reader-text"><?php esc_html_e('Escribe tu pregunta…', 'travel-agency-platform'); ?></label>
                    <input type="text" id="<?php echo esc_attr($id); ?>-input" class="tap-chat-field" placeholder="<?php esc_attr_e('Escribe tu pregunta…', 'travel-agency-platform'); ?>" required>
                    <button type="submit" class="tap-chat-send" aria-label="<?php esc_attr_e('Enviar', 'travel-agency-platform'); ?>"><?php esc_html_e('Enviar', 'travel-agency-platform'); ?></button>
                </form>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }
}
