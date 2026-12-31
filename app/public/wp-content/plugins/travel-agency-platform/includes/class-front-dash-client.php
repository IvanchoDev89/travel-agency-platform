<?php
/**
 * TAP_Front_Dash_Client — Client-facing dashboard renderer.
 *
 * Renders the client sections of the /mi-cuenta/ hub: overview stats,
 * recent bookings, favorites and reviews. Split out of TAP_Front_Dash so
 * the agency renderer and the client renderer no longer share one file.
 *
 * The sidebar shell is shared with TAP_Front_Dash and stays there
 * (@internal); this class calls into it.
 *
 * @package TravelAgencyPlatform
 * @since 1.5.17
 */
defined('ABSPATH') || exit;

class TAP_Front_Dash_Client {

    /* ==================================================================
     *  CLIENT DASHBOARD
     * ================================================================== */

    /** Format a MySQL date for display in the panel. */
    private static function format_date($date, $with_time = false) {
        if (empty($date)) {
            return '';
        }
        return mysql2date($with_time ? 'd/m/Y H:i' : 'd/m/Y', (string) $date);
    }

    /** Entry point called by TAP_Front_Dash::render() for non-agency users. */
    public static function render_client_dash($user, $section) {
        $sections = self::client_nav($section);
        $content  = self::client_section($user, $section);

        ob_start();
        ?>
        <div class="tap-dash" id="tap-dash-content">
            <?php TAP_Front_Dash::render_sidebar($user, $sections, $section); ?>
            <main class="tap-dash-main">
                <?php echo $content; ?>
            </main>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function client_nav($active) {
        $base = home_url('/mi-cuenta/');
        $unread_messages = class_exists('TAP_Chat') ? TAP_Chat::unread_total_for_client((int) get_current_user_id()) : 0;
        $nav = [
            ['key' => 'overview', 'label' => __('Resumen', 'travel-agency-platform'), 'icon' => 'home', 'url' => $base],
            ['key' => 'bookings', 'label' => __('Mis reservas', 'travel-agency-platform'), 'icon' => 'calendar', 'url' => add_query_arg('seccion', 'bookings', $base), 'badge' => (int) $unread_messages],
            ['key' => 'trips', 'label' => __('Mis viajes', 'travel-agency-platform'), 'icon' => 'map', 'url' => add_query_arg('seccion', 'trips', $base)],
            ['key' => 'favorites', 'label' => __('Favoritos', 'travel-agency-platform'), 'icon' => 'heart', 'url' => add_query_arg('seccion', 'favorites', $base)],
            ['key' => 'reviews', 'label' => __('Mis reseñas', 'travel-agency-platform'), 'icon' => 'star', 'url' => add_query_arg('seccion', 'reviews', $base)],
            ['key' => 'loyalty', 'label' => __('Puntos y referidos', 'travel-agency-platform'), 'icon' => 'award', 'url' => add_query_arg('seccion', 'loyalty', $base)],
            ['key' => 'contracts', 'label' => __('Mis contratos', 'travel-agency-platform'), 'icon' => 'list', 'url' => add_query_arg('seccion', 'contracts', $base)],
            ['key' => 'profile', 'label' => __('Mi perfil', 'travel-agency-platform'), 'icon' => 'user', 'url' => add_query_arg('seccion', 'profile', $base)],
        ];
        if (class_exists('TAP_Affiliates') && TAP_Affiliates::for_user(get_current_user_id())) {
            $nav[] = [
                'key'   => 'affiliates',
                'label' => __('Afiliado', 'travel-agency-platform'),
                'icon'  => 'users',
                'url'   => add_query_arg('seccion', 'affiliates', $base),
            ];
        }
        return $nav;
    }

    private static function client_section($user, $section) {
        switch ($section) {
            case 'bookings':
                return self::client_bookings($user);
            case 'trips':
                return self::client_trips($user);
            case 'favorites':
                return self::client_favorites($user);
            case 'reviews':
                return self::client_reviews($user);
            case 'loyalty':
                return self::client_loyalty($user);
            case 'contracts':
                $contracts_html = class_exists('TAP_Legal') ? do_shortcode('[tap_my_contracts]') : '';
                return '<div class="tap-dash-header"><div class="tap-dash-header-text"><h1>'
                    . esc_html__('Mis contratos', 'travel-agency-platform')
                    . '</h1><p>' . esc_html__('Documentos y términos que has firmado.', 'travel-agency-platform')
                    . '</p></div></div>' . $contracts_html;
            case 'affiliates':
                return class_exists('TAP_Affiliates') ? do_shortcode('[tap_affiliate_portal]') : '';
            case 'profile':
                return self::client_profile($user);
            default:
                return self::client_overview($user);
        }
    }

    /* ── client: overview ──────────────────────────────────────────── */

    private static function client_overview($user) {
        global $wpdb;

        $bookings = TAP_Booking::get_client_bookings($user->ID);
        TAP_Front_Dash::prime_titles(array_map(static fn($b) => (int) $b->service_id, $bookings));
        $total    = count($bookings);
        $upcoming = 0;
        $spent    = 0.0;
        foreach ($bookings as $b) {
            if (in_array($b->status, ['pending', 'confirmed', 'request'], true)) {
                ++$upcoming;
            }
            if (in_array($b->status, ['confirmed', 'completed', 'paid'], true)) {
                $spent += floatval($b->total_amount);
            }
        }

        $favorites = get_user_meta($user->ID, 'tap_favorites', true);
        $fav_count = is_array($favorites) ? count($favorites) : 0;

        $review_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}tap_reviews WHERE user_id = %d",
            $user->ID
        ));

        $base = home_url('/mi-cuenta/');
        $bookings_url  = add_query_arg('seccion', 'bookings', $base);
        $favorites_url = add_query_arg('seccion', 'favorites', $base);
        $avatar_url = class_exists('TAP_Social_Profiles')
            ? TAP_Social_Profiles::public_avatar_url((int) $user->ID, 72)
            : get_avatar_url((int) $user->ID, ['size' => 72]);

        ob_start();
        ?>
        <?php
        // Same notification component as the agency dashboard.
        $notif_items = [];
        $unread_by_booking = TAP_Chat::unread_counts_for_bookings(array_map(static fn($b) => (int) $b->id, $bookings), 'client');
        foreach ($bookings as $b) {
            $u = (int) ($unread_by_booking[(int) $b->id] ?? 0);
            if ($u > 0) {
                $notif_items[] = [
                    'count' => $u,
                    'text'  => sprintf(__('Tienes %d mensaje(s) nuevo(s) en la reserva %s', 'travel-agency-platform'), $u, $b->booking_code),
                    'url'   => add_query_arg('seccion', 'bookings', $base),
                ];
            }
        }
        if (class_exists('TAP_Customer_Referrals')) {
            global $wpdb;
            $recent_rewards = $wpdb->get_results($wpdb->prepare(
                "SELECT booking_id, points_awarded FROM " . TAP_Customer_Referrals::table() . " WHERE referrer_user_id = %d AND status = 'rewarded' AND updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY updated_at DESC LIMIT 5",
                $user->ID
            ));
            foreach ($recent_rewards as $rr) {
                $notif_items[] = [
                    'count' => 1,
                    'text'  => sprintf(__('Ganaste %d puntos por un referido.', 'travel-agency-platform'), (int) $rr->points_awarded),
                    'url'   => add_query_arg('seccion', 'loyalty', $base),
                ];
            }
        }
        ?>
        <div class="tap-dash-header">
            <div class="tap-dash-header-text">
                <h1><?php printf(/* translators: %s: nombre del usuario */ esc_html__('Hola, %s', 'travel-agency-platform'), esc_html($user->display_name)); ?></h1>
                <p><?php esc_html_e('Bienvenido a tu panel personal. Desde aquí puedes gestionar todo tu viaje.', 'travel-agency-platform'); ?></p>
            </div>
            <div class="tap-dash-header-avatar tap-inline-row">
                <?php echo TAP_Dashboard_UI::notification_center($notif_items); ?>
                <img class="tap-dash-avatar" src="<?php echo esc_url($avatar_url); ?>" alt="" width="72" height="72">
            </div>
        </div>

        <div class="tap-dash-stats">
            <a class="tap-dash-stat-card" href="<?php echo esc_url($bookings_url); ?>">
                <div class="tap-dash-stat-icon tap-dash-stat-teal">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                </div>
                <div class="tap-dash-stat-body">
                    <span class="tap-dash-stat-value"><?php echo (int) $total; ?></span>
                    <span class="tap-dash-stat-label"><?php esc_html_e('Reservas totales', 'travel-agency-platform'); ?></span>
                </div>
            </a>
            <a class="tap-dash-stat-card" href="<?php echo esc_url($bookings_url); ?>">
                <div class="tap-dash-stat-icon tap-dash-stat-amber">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <div class="tap-dash-stat-body">
                    <span class="tap-dash-stat-value"><?php echo (int) $upcoming; ?></span>
                    <span class="tap-dash-stat-label"><?php esc_html_e('Próximas', 'travel-agency-platform'); ?></span>
                </div>
            </a>
            <a class="tap-dash-stat-card" href="<?php echo esc_url($bookings_url); ?>">
                <div class="tap-dash-stat-icon tap-dash-stat-violet">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                </div>
                <div class="tap-dash-stat-body">
                    <span class="tap-dash-stat-value"><?php echo esc_html(TAP_Currency::fmt0($spent)); ?></span>
                    <span class="tap-dash-stat-label"><?php esc_html_e('Total invertido', 'travel-agency-platform'); ?></span>
                </div>
            </a>
            <a class="tap-dash-stat-card" href="<?php echo esc_url($favorites_url); ?>">
                <div class="tap-dash-stat-icon tap-dash-stat-rose">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                </div>
                <div class="tap-dash-stat-body">
                    <span class="tap-dash-stat-value"><?php echo (int) $fav_count; ?></span>
                    <span class="tap-dash-stat-label"><?php esc_html_e('Favoritos', 'travel-agency-platform'); ?></span>
                </div>
            </a>
        </div>

        <?php
        // Next upcoming trip (first one by check-in date).
        $next_booking = null;
        $today = current_time('Y-m-d');
        foreach ($bookings as $b) {
            if (!in_array($b->status, ['pending', 'confirmed', 'request'], true)) {
                continue;
            }
            $d = (string) ($b->check_in ?? '');
            if ('' === $d || $d < $today) {
                continue;
            }
            if (null === $next_booking || $d < (string) $next_booking->check_in) {
                $next_booking = $b;
            }
        }
        if ($next_booking) :
            $next_svc = get_post((int) $next_booking->service_id);
            $next_agency = !empty($next_booking->agency_id) ? get_post((int) $next_booking->agency_id) : null;
            $next_days = (int) floor((strtotime((string) $next_booking->check_in) - strtotime($today)) / DAY_IN_SECONDS);
            if ($next_days <= 0) {
                $next_when = __('Hoy', 'travel-agency-platform');
            } elseif (1 === $next_days) {
                $next_when = __('Mañana', 'travel-agency-platform');
            } else {
                /* translators: %d: días faltantes para el viaje */
                $next_when = sprintf(__('En %d días', 'travel-agency-platform'), $next_days);
            }
            $next_voucher = home_url('/booking-detail/?code=' . rawurlencode($next_booking->booking_code));
            $next_chat = add_query_arg('seccion', 'bookings', $base) . '#booking-' . (int) $next_booking->id;
            $next_cal = add_query_arg(['action' => 'tap_calendar_download', 'code' => $next_booking->booking_code, 'nonce' => wp_create_nonce('tap_front_dash_nonce')], admin_url('admin-ajax.php'));
            ?>
            <div class="tap-dash-section tap-next-trip-section">
                <div class="tap-next-trip">
                    <div class="tap-next-trip-main">
                        <span class="tap-next-trip-eyebrow"><?php esc_html_e('Tu próximo viaje', 'travel-agency-platform'); ?></span>
                        <h2><?php echo $next_svc ? esc_html($next_svc->post_title) : '—'; ?></h2>
                        <p class="tap-next-trip-meta">
                            <span class="tap-next-trip-date">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                <strong><?php echo esc_html(self::format_date($next_booking->check_in)); ?></strong>
                                <span class="tap-next-trip-when"><?php echo esc_html($next_when); ?></span>
                            </span>
                            <?php if ($next_agency) : ?>
                                <span><?php esc_html_e('Operada por', 'travel-agency-platform'); ?> <strong><?php echo esc_html($next_agency->post_title); ?></strong></span>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="tap-next-trip-side">
                        <span class="tap-status tap-status-<?php echo esc_attr($next_booking->status); ?>"><?php echo esc_html(TAP_Emails_Send::status_label($next_booking->status)); ?></span>
                        <div class="tap-next-trip-actions">
                            <a class="tap-btn tap-btn-primary tap-btn-sm" href="<?php echo esc_url($next_voucher); ?>"><?php esc_html_e('Ver voucher', 'travel-agency-platform'); ?></a>
                            <a class="tap-btn tap-btn-outline tap-btn-sm" href="<?php echo esc_url($next_chat); ?>"><?php esc_html_e('Chat con la agencia', 'travel-agency-platform'); ?></a>
                            <a class="tap-btn tap-btn-ghost tap-btn-sm" href="<?php echo esc_url($next_cal); ?>" download><?php esc_html_e('Añadir a calendario', 'travel-agency-platform'); ?></a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php
        // Recent bookings (last 5)
        $recent = array_slice($bookings, 0, 5);
        if ($recent) :
			?>
            <div class="tap-dash-section">
                <div class="tap-dash-section-header">
                    <h2><?php esc_html_e('Reservas recientes', 'travel-agency-platform'); ?></h2>
                    <a href="<?php echo esc_url($bookings_url); ?>" class="tap-btn tap-btn-ghost tap-btn-sm"><?php esc_html_e('Ver todas', 'travel-agency-platform'); ?></a>
                </div>
                <div class="tap-table-scroll tap-dash-recent-table-wrap">
                    <table class="tap-table tap-table-compact">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Código', 'travel-agency-platform'); ?></th>
                                <th><?php esc_html_e('Servicio', 'travel-agency-platform'); ?></th>
                                <th><?php esc_html_e('Fechas', 'travel-agency-platform'); ?></th>
                                <th><?php esc_html_e('Total', 'travel-agency-platform'); ?></th>
                                <th><?php esc_html_e('Estado', 'travel-agency-platform'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            foreach ($recent as $b) :
                                $svc = get_post($b->service_id);
                                $dates = self::format_date($b->check_in) . ($b->check_out && $b->check_out !== $b->check_in ? ' → ' . self::format_date($b->check_out) : '');
                                ?>
                                <tr>
                                    <td class="tap-dash-code" data-label="<?php esc_attr_e('Código', 'travel-agency-platform'); ?>"><?php echo esc_html($b->booking_code); ?></td>
                                    <td data-label="<?php esc_attr_e('Servicio', 'travel-agency-platform'); ?>"><?php echo $svc ? esc_html($svc->post_title) : '—'; ?></td>
                                    <td data-label="<?php esc_attr_e('Fechas', 'travel-agency-platform'); ?>"><?php echo esc_html($dates); ?></td>
                                    <td class="tap-dash-amount" data-label="<?php esc_attr_e('Total', 'travel-agency-platform'); ?>"><?php echo esc_html(TAP_Currency::fmt($b->total_amount)); ?></td>
                                    <td data-label="<?php esc_attr_e('Estado', 'travel-agency-platform'); ?>"><span class="tap-status tap-status-<?php echo esc_attr($b->status); ?>"><?php echo esc_html(TAP_Emails_Send::status_label($b->status)); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="tap-dash-recent-cards">
                    <?php foreach ($recent as $b) : ?>
                        <?php
                        $svc = get_post($b->service_id);
                        $dates = self::format_date($b->check_in) . ($b->check_out && $b->check_out !== $b->check_in ? ' → ' . self::format_date($b->check_out) : '');
                        ?>
                        <div class="tap-dash-recent-card">
                            <div class="tap-dash-recent-card-top">
                                <span class="tap-dash-code"><?php echo esc_html($b->booking_code); ?></span>
                                <span class="tap-status tap-status-<?php echo esc_attr($b->status); ?>"><?php echo esc_html(TAP_Emails_Send::status_label($b->status)); ?></span>
                            </div>
                            <div class="tap-dash-recent-card-title"><?php echo $svc ? esc_html($svc->post_title) : '—'; ?></div>
                            <div class="tap-dash-recent-card-meta"><?php echo esc_html($dates); ?></div>
                            <div class="tap-dash-recent-card-amount"><?php echo esc_html(TAP_Currency::fmt($b->total_amount)); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php
        // Quick links
        $services = get_posts([
            'post_type'                  => ['tap_tour', 'tap_accommodation'],
            'post_status'                => 'publish',
            'posts_per_page'             => 3,
            'orderby'                    => 'date',
            'order'                      => 'DESC',
            'no_found_rows'              => true,
            'suppress_filters'           => false,
            'tap_exclude_test_listings'  => 1,
            'meta_query'                 => [
                'relation' => 'AND',
                ['key' => '_thumbnail_id', 'compare' => 'EXISTS'],
                [
                    'relation' => 'OR',
                    ['key' => '_tap_tour_is_active', 'value' => '1'],
                    ['key' => '_tap_acc_is_active', 'value' => '1'],
                ],
            ],
        ]);
        if ($services) :
			?>
            <div class="tap-dash-section">
                <h2><?php esc_html_e('Explora experiencias', 'travel-agency-platform'); ?></h2>
                <div class="tap-dash-grid-3">
                    <?php
                    foreach ($services as $s) :
                        $img = get_the_post_thumbnail_url($s->ID, 'medium');
                        $price_key = TAP_API::get_price_key($s->post_type);
                        $price = $price_key ? floatval(get_post_meta($s->ID, $price_key, true)) : 0;
                        ?>
                        <a href="<?php echo esc_url(get_permalink($s->ID)); ?>" class="tap-dash-explore-card">
                            <?php if ($img) : ?>
                                <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($s->post_title); ?>" loading="lazy">
                            <?php endif; ?>
                            <div class="tap-dash-explore-body">
                                <h3><?php echo esc_html($s->post_title); ?></h3>
                                <?php if ($price > 0) : ?>
                                    <span class="tap-dash-explore-price"><?php echo esc_html(TAP_Currency::fmt($price)); ?></span>
                                <?php endif; ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
			<?php
        endif;

        // Community (Phase 1): followed agencies/travellers + follower count.
        if (class_exists('TAP_Follows')):
            $following_agencies = TAP_Follows::following_ids($user->ID, 'agency', 6);
            $following_users    = TAP_Follows::following_ids($user->ID, 'user', 6);
            $followers_count    = TAP_Follows::count_followers('user', $user->ID);
            $has_follows = false;
            foreach ($following_agencies as $fa_id) {
                $fa_post = get_post((int) $fa_id);
                if ($fa_post && 'publish' === $fa_post->post_status) {
                    $has_follows = true;
                    break;
                }
            }
            if (!$has_follows) {
                foreach ($following_users as $fu_id) {
                    if (TAP_Social_Profiles::is_public((int) $fu_id)) {
                        $has_follows = true;
                        break;
                    }
                }
            }
        ?>
            <div class="tap-dash-section tap-social-following">
                <div class="tap-dash-section-header">
                    <h2><?php esc_html_e('Siguiendo', 'travel-agency-platform'); ?></h2>
                    <div class="tap-social-following-actions">
                        <span class="tap-social-followers-count"><?php echo (int) $followers_count; ?> <?php echo esc_html(_n('seguidor', 'seguidores', (int) $followers_count, 'travel-agency-platform')); ?></span>
                        <a class="tap-btn tap-btn-ghost tap-btn-sm" href="<?php echo esc_url(home_url('/comunidad/')); ?>"><?php esc_html_e('Ver comunidad', 'travel-agency-platform'); ?></a>
                    </div>
                </div>
                <?php if (!$has_follows): ?>
                    <div class="tap-dash-empty tap-dash-empty--compact">
                        <h3><?php esc_html_e('Aún no sigues a nadie', 'travel-agency-platform'); ?></h3>
                        <p><?php esc_html_e('Sigue a tus agencias favoritas y a otros viajeros para ver sus recomendaciones.', 'travel-agency-platform'); ?></p>
                        <a href="<?php echo esc_url(get_post_type_archive_link('tap_agency') ?: home_url('/agency/')); ?>" class="tap-btn tap-btn-primary"><?php esc_html_e('Explorar agencias', 'travel-agency-platform'); ?></a>
                    </div>
                <?php else: ?>
                    <div class="tap-social-follow-grid">
                        <?php
                        foreach ($following_agencies as $fa_id):
                            $fa_post = get_post((int) $fa_id);
                            if (!$fa_post || 'tap_agency' !== $fa_post->post_type || 'publish' !== $fa_post->post_status) continue;
                            ?>
                            <div class="tap-social-follow-card">
                                <a class="tap-social-follow-link" href="<?php echo esc_url(TAP_Social_Profiles::agency_profile_url((int) $fa_post->ID)); ?>">
                                    <span class="tap-social-follow-avatar tap-social-follow-avatar--agency"><?php echo esc_html(mb_strtoupper(mb_substr($fa_post->post_title, 0, 2))); ?></span>
                                    <span class="tap-social-follow-name"><?php echo esc_html($fa_post->post_title); ?></span>
                                </a>
                                <?php echo TAP_Follows::button('agency', (int) $fa_post->ID); ?>
                            </div>
                        <?php endforeach; ?>
                        <?php
                        foreach ($following_users as $fu_id):
                            if (!TAP_Social_Profiles::is_public((int) $fu_id)) continue;
                            $fu = get_userdata((int) $fu_id);
                            if (!$fu) continue;
                            ?>
                            <div class="tap-social-follow-card">
                                <a class="tap-social-follow-link" href="<?php echo esc_url(TAP_Social_Profiles::public_url((int) $fu->ID)); ?>">
                                    <span class="tap-social-follow-avatar"><img src="<?php echo esc_url(TAP_Social_Profiles::public_avatar_url((int) $fu->ID, 32)); ?>" alt="" width="32" height="32"></span>
                                    <span class="tap-social-follow-name"><?php echo esc_html($fu->display_name); ?></span>
                                </a>
                                <?php echo TAP_Follows::button('user', (int) $fu->ID); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php
        if (class_exists('TAP_Customer_Referrals')) :
            $tap_ref_code = (string) TAP_Customer_Referrals::code_for_user($user->ID);
            $tap_ref_pct  = (float) TAP_Customer_Referrals::discount_pct($user->ID);
            ?>
            <div class="tap-dash-section">
                <div class="tap-dash-invite-card">
                    <div class="tap-dash-invite-text">
                        <span class="tap-dash-invite-eyebrow"><?php esc_html_e('Programa de referidos', 'travel-agency-platform'); ?></span>
                        <h2><?php esc_html_e('Invitá y ganá', 'travel-agency-platform'); ?></h2>
                        <p>
                            <?php
                            echo esc_html(sprintf(
                                /* translators: %s: porcentaje de descuento para el invitado */
                                __('Compartí tu código con amigos y familia: obtienen %s%% de descuento en su primera reserva y vos ganás puntos.', 'travel-agency-platform'),
                                number_format_i18n($tap_ref_pct)
                            ));
                            ?>
                        </p>
                    </div>
                    <div class="tap-dash-invite-side">
                        <span class="tap-dash-invite-label"><?php esc_html_e('Tu código', 'travel-agency-platform'); ?></span>
                        <strong class="tap-dash-invite-code"><?php echo esc_html($tap_ref_code); ?></strong>
                        <a class="tap-btn tap-btn-primary tap-btn-sm" href="<?php echo esc_url(add_query_arg('seccion', 'loyalty', $base)); ?>"><?php esc_html_e('Ver programa de referidos', 'travel-agency-platform'); ?></a>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (class_exists('TAP_Push') && TAP_Push::is_ready()) : ?>
            <?php
            $prefs = get_user_meta($user->ID, '_tap_push_prefs', true);
            if (!is_array($prefs)) {
                $prefs = [];
            }
            $all = [
                'new_booking' => __('Nuevas reservas', 'travel-agency-platform'),
                'payment'     => __('Pagos', 'travel-agency-platform'),
                'chat'        => __('Mensajes', 'travel-agency-platform'),
                'reminder'    => __('Recordatorios', 'travel-agency-platform'),
                'followers'   => __('Nuevos seguidores', 'travel-agency-platform'),
            ];
            ?>
            <div class="tap-dash-section tap-push-card">
                <div class="tap-dash-section-header">
                    <h2><?php esc_html_e('Notificaciones push', 'travel-agency-platform'); ?></h2>
                    <div class="tap-push-head"><?php echo TAP_Push::render_subscribe_button([]); ?></div>
                </div>
                <p class="tap-push-prefs-title"><?php esc_html_e('Elige qué notificaciones recibir:', 'travel-agency-platform'); ?></p>
                <div class="tap-push-prefs">
                    <?php foreach ($all as $key => $label) : ?>
                        <?php $checked = empty($prefs) || in_array($key, $prefs, true); ?>
                        <label class="tap-push-pref-row">
                            <input type="checkbox" class="tap-push-pref" value="<?php echo esc_attr($key); ?>" <?php checked($checked, true); ?>>
                            <span><?php echo esc_html($label); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="tap-push-actions">
                    <button type="button" class="tap-btn tap-btn-sm tap-btn-primary" id="tap-save-push-prefs"><?php esc_html_e('Guardar preferencias', 'travel-agency-platform'); ?></button>
                    <span id="tap-push-prefs-status" class="tap-push-prefs-status" role="status" aria-live="polite"></span>
                </div>
            </div>
        <?php endif; ?>

        <?php
        return ob_get_clean();
    }

    /* ── client: bookings ──────────────────────────────────────────── */

    private static function client_bookings($user) {
        $bookings = TAP_Booking::get_client_bookings($user->ID);
        TAP_Front_Dash::prime_titles(array_map(static fn($b) => (int) $b->service_id, $bookings));
        $reviewed = TAP_Booking::reviewed_markers($user->ID);

        $per_page = 10;
        $page     = max(1, (int) ($_GET['bkpage'] ?? 1));
        $total    = count($bookings);
        $pages    = max(1, (int) ceil($total / $per_page));
        if ($page > $pages) { $page = $pages; }
        $bookings_page = array_slice($bookings, ($page - 1) * $per_page, $per_page);
        $unread_by_booking = TAP_Chat::unread_counts_for_bookings(array_map(static fn($b) => (int) $b->id, $bookings_page), 'client');

        ob_start();
        ?>
        <div class="tap-dash-header">
            <div class="tap-dash-header-text">
                <h1><?php esc_html_e('Mis reservas', 'travel-agency-platform'); ?></h1>
                <p><?php esc_html_e('Gestiona tus reservas activas, pasadas y pendientes de pago.', 'travel-agency-platform'); ?></p>
            </div>
        </div>

        <?php if (empty($bookings)) : ?>
            <div class="tap-dash-empty">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <h3><?php esc_html_e('Sin reservas aún', 'travel-agency-platform'); ?></h3>
                <p><?php esc_html_e('Explora nuestros tours y alojamientos para planear tu próximo viaje.', 'travel-agency-platform'); ?></p>
                <a href="<?php echo esc_url(home_url('/tours/')); ?>" class="tap-btn tap-btn-primary"><?php esc_html_e('Explorar tours', 'travel-agency-platform'); ?></a>
            </div>
        <?php else : ?>
            <div class="tap-dash-bookings-list">
                <?php
                foreach ($bookings_page as $b) :
                    $svc   = get_post($b->service_id);
                    $img   = $svc ? get_the_post_thumbnail_url($svc->ID, 'thumbnail') : '';
                    $can_rev = TAP_Booking::can_review_booking($b, $reviewed);
                    $can_cancel = TAP_Booking::can_cancel_booking($b);
                    $can_pay = TAP_Booking::is_payable($b);
                    ?>
                    <div class="tap-dash-booking-card" id="booking-<?php echo (int) $b->id; ?>">
                        <?php if ($img) : ?>
                            <div class="tap-dash-booking-img">
                                <img src="<?php echo esc_url($img); ?>" alt="" loading="lazy">
                            </div>
                        <?php endif; ?>
                        <div class="tap-dash-booking-body">
                            <div class="tap-dash-booking-top">
                                <div>
                                    <span class="tap-dash-booking-code"><?php echo esc_html($b->booking_code); ?></span>
                                    <h3><?php echo $svc ? esc_html($svc->post_title) : '—'; ?></h3>
                                </div>
                                <span class="tap-status tap-status-<?php echo esc_attr($b->status); ?>"><?php echo esc_html(TAP_Emails_Send::status_label($b->status)); ?></span>
                            </div>
                            <div class="tap-dash-booking-meta">
                                <span>
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <?php echo esc_html(self::format_date($b->check_in) . ($b->check_out ? ' → ' . self::format_date($b->check_out) : ' —')); ?>
                                </span>
                                <span>
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                                    <?php echo esc_html(TAP_Currency::fmt($b->total_amount)); ?>
                                </span>
                                <?php if ($b->adults || $b->children) : ?>
                                    <span>
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                        <?php echo esc_html(($b->adults ?: 0) . '+' . ($b->children ?: 0)); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="tap-dash-booking-actions">
                                <a href="<?php echo esc_url(home_url('/booking-detail/?code=' . $b->booking_code)); ?>" class="tap-btn tap-btn-outline tap-btn-sm"><?php esc_html_e('Ver detalles', 'travel-agency-platform'); ?></a>
                                <a href="<?php echo esc_url(add_query_arg(['action' => 'tap_calendar_download', 'code' => $b->booking_code, 'nonce' => wp_create_nonce('tap_front_dash_nonce')], admin_url('admin-ajax.php'))); ?>" class="tap-btn tap-btn-outline tap-btn-sm" download><?php esc_html_e('Añadir a calendario', 'travel-agency-platform'); ?></a>
                                <?php if ($can_pay) : ?>
                                    <a href="<?php echo esc_url(home_url('/checkout?code=' . $b->booking_code)); ?>" class="tap-btn tap-btn-primary tap-btn-sm"><?php esc_html_e('Pagar ahora', 'travel-agency-platform'); ?></a>
                                <?php endif; ?>
                                <?php if ($can_rev) : ?>
                                    <a href="<?php echo esc_url(add_query_arg('tap_review', $b->booking_code, get_permalink($b->service_id))); ?>" class="tap-btn tap-btn-outline tap-btn-sm tap-btn-amber"><?php esc_html_e('Reseña ★', 'travel-agency-platform'); ?></a>
                                <?php endif; ?>
                                <?php if ($can_cancel) : ?>
                                    <button type="button" class="tap-btn tap-btn-outline tap-btn-sm tap-btn-danger tap-dash-cancel" data-id="<?php echo (int) $b->id; ?>" data-code="<?php echo esc_attr($b->booking_code); ?>"><?php esc_html_e('Cancelar', 'travel-agency-platform'); ?></button>
                                <?php endif; ?>
                            </div>
                            <div class="tap-dash-booking-chat">
                                <button type="button" class="tap-btn tap-btn-outline tap-btn-sm tap-client-chat-toggle" data-id="<?php echo (int) $b->id; ?>">
                                    <?php esc_html_e('Chat con la agencia', 'travel-agency-platform'); ?>
                                    <?php $c_unread = (int) ($unread_by_booking[(int) $b->id] ?? 0); if ($c_unread) : ?>
                                        <span class="tap-chat-badge"><?php echo (int) $c_unread; ?></span>
                                    <?php endif; ?>
                                </button>
                                <div class="tap-client-chat-row" data-id="<?php echo (int) $b->id; ?>" style="display:none;">
                                    <div class="tap-chat-wrap">
                                        <div class="tap-chat-thread"><p class="tap-empty"><?php esc_html_e('Cargando conversación...', 'travel-agency-platform'); ?></p></div>
                                        <form class="tap-client-chat-form" data-booking-id="<?php echo (int) $b->id; ?>">
                                            <div class="tap-chat-input">
                                                <textarea name="message" rows="2" maxlength="2000" placeholder="<?php esc_attr_e('Escribe un mensaje...', 'travel-agency-platform'); ?>" aria-label="<?php esc_attr_e('Mensaje para la agencia', 'travel-agency-platform'); ?>"></textarea>
                                                <button type="submit" class="tap-btn tap-btn-primary tap-btn-sm"><?php esc_html_e('Enviar', 'travel-agency-platform'); ?></button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($pages > 1) : ?>
                <nav class="tap-dash-pagination" aria-label="<?php esc_attr_e('Paginación de reservas', 'travel-agency-platform'); ?>">
                    <?php for ($i = 1; $i <= $pages; $i++) : ?>
                        <?php if ($i === $page) : ?>
                            <span class="tap-dash-page is-active" aria-current="page"><?php echo (int) $i; ?></span>
                        <?php else : ?>
                            <a class="tap-dash-page" href="<?php echo esc_url(add_query_arg(['seccion' => 'bookings', 'bkpage' => $i], home_url('/mi-cuenta/'))); ?>"><?php echo (int) $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
			<?php
        endif;

        return ob_get_clean();
    }

    /* ── client: favorites ─────────────────────────────────────────── */

    private static function client_trips($user) {
        global $wpdb;
        $bookings = TAP_Booking::get_client_bookings($user->ID);
        $trip_bookings = [];
        foreach ($bookings as $b) {
            if (!empty($b->trip_id)) {
                $trip_bookings[] = $b;
            }
        }

        ob_start();
        ?>
        <div class="tap-dash-header">
            <div class="tap-dash-header-text">
                <h1><?php esc_html_e('Mis viajes', 'travel-agency-platform'); ?></h1>
                <p><?php esc_html_e('Seguimiento en tiempo real de tus viajes de transporte.', 'travel-agency-platform'); ?></p>
            </div>
        </div>

        <?php if (empty($trip_bookings)) : ?>
            <div class="tap-dash-empty">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
                <h3><?php esc_html_e('Sin viajes de transporte', 'travel-agency-platform'); ?></h3>
                <p><?php esc_html_e('Cuando reserves un transporte, podrás seguirlo en tiempo real aquí.', 'travel-agency-platform'); ?></p>
                <a href="<?php echo esc_url(get_post_type_archive_link('tap_transport') ?: home_url('/tours/')); ?>" class="tap-btn tap-btn-primary"><?php esc_html_e('Buscar transportes', 'travel-agency-platform'); ?></a>
            </div>
        <?php else: ?>
            <?php
            foreach ($trip_bookings as $b):
                $trip = class_exists('TAP_Transport_Trips') ? TAP_Transport_Trips::get((int) $b->trip_id) : null;
                if (!$trip) continue;
            ?>
                <div class="tap-client-trip" data-trip="<?php echo (int) $trip->id; ?>">
                    <h3><?php echo esc_html(get_the_title((int) $b->service_id)); ?></h3>
                    <p><?php esc_html_e('Estado:', 'travel-agency-platform'); ?> <strong id="trip-status-<?php echo (int) $trip->id; ?>"><?php echo esc_html($trip->status); ?></strong></p>
                    <p><?php echo esc_html($trip->departure_time); ?> → <?php echo esc_html($trip->arrival_time ?: '—'); ?></p>
                    <?php if ($trip->route_id): ?>
                        <?php $route = TAP_Transport_Routes::get((int) $trip->route_id); ?>
                        <?php if ($route): ?>
                            <p>📍 <?php echo esc_html($route->origin); ?> → <?php echo esc_html($route->destination); ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <link rel="stylesheet" href="<?php echo esc_url(TAP_PLUGIN_URL . 'assets/leaflet/leaflet.css'); ?>">
                    <script src="<?php echo esc_url(TAP_PLUGIN_URL . 'assets/leaflet/leaflet.js'); ?>"></script>
                    <div id="trip-map-<?php echo (int) $trip->id; ?>" style="height:220px;border-radius:8px;margin:10px 0;"></div>
                    <script>
                    (function(){
                        if (typeof L === 'undefined') return;
                        var map = L.map('trip-map-<?php echo (int) $trip->id; ?>').setView([9.93, -84.08], 8);
                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OpenStreetMap'}).addTo(map);
                        var marker = null;
                        var tripId = <?php echo (int) $trip->id; ?>;
                        var nonce = '<?php echo esc_js(wp_create_nonce('tap_transport_nonce')); ?>';
                        function update() {
                            var fd = new FormData();
                            fd.append('action', 'tap_transport_live');
                            fd.append('trip_id', tripId);
                            fd.append('nonce', nonce);
                            fetch((window.tapDash && window.tapDash.ajax_url) || '/wp-admin/admin-ajax.php', {method:'POST', body:fd, credentials:'same-origin'})
                            .then(function(r){ return r.json(); })
                            .then(function(res){
                                if (res && res.success && res.data.position) {
                                    var pos = res.data.position;
                                    if (marker) map.removeLayer(marker);
                                    marker = L.marker([pos.lat, pos.lng]).addTo(map).bindPopup('Tu conductor');
                                    map.setView([pos.lat, pos.lng], 13);
                                }
                                if (res && res.success && res.data.trip) {
                                    document.getElementById('trip-status-<?php echo (int) $trip->id; ?>').textContent = res.data.trip.status;
                                }
                            });
                        }
                        update();
                        setInterval(update, 30000);
                    })();
                    </script>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }

    private static function client_favorites($user) {
        $favorites = get_user_meta($user->ID, 'tap_favorites', true);
        $favorites = is_array($favorites) ? array_filter(array_map('absint', $favorites)) : [];
        // Drop references to deleted/unpublished listings so the panel stays clean.
        $clean = [];
        foreach ($favorites as $fav_id) {
            $p = get_post($fav_id);
            if ($p && 'publish' === $p->post_status) {
                $clean[] = (int) $fav_id;
            }
        }
        if (count($clean) !== count($favorites)) {
            update_user_meta($user->ID, 'tap_favorites', $clean);
        }
        $favorites = $clean;
        TAP_Front_Dash::prime_titles($favorites);

        ob_start();
        ?>
        <div class="tap-dash-header">
            <div class="tap-dash-header-text">
                <h1><?php esc_html_e('Favoritos', 'travel-agency-platform'); ?></h1>
                <p><?php esc_html_e('Los servicios que guardaste para tu próximo viaje.', 'travel-agency-platform'); ?></p>
            </div>
        </div>

        <?php if (empty($favorites)) : ?>
            <div class="tap-dash-empty">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                <h3><?php esc_html_e('Sin favoritos', 'travel-agency-platform'); ?></h3>
                <p><?php esc_html_e('Guarda servicios haciendo clic en el corazón para encontrarlos fácilmente después.', 'travel-agency-platform'); ?></p>
                <a href="<?php echo esc_url(home_url('/tours/')); ?>" class="tap-btn tap-btn-primary"><?php esc_html_e('Explorar tours', 'travel-agency-platform'); ?></a>
            </div>
        <?php else : ?>
            <div class="tap-dash-grid-3">
                <?php
                foreach ($favorites as $fav_id) :
                    $p = get_post($fav_id);
                    if (!$p || 'publish' !== $p->post_status) continue;
                    $img = get_the_post_thumbnail_url($p->ID, 'medium');
                    $price_key = TAP_API::get_price_key($p->post_type);
                    $price = $price_key ? floatval(get_post_meta($p->ID, $price_key, true)) : 0;
                    ?>
                    <?php
                    $type_labels = class_exists('TAP_Post_Types') ? TAP_Post_Types::get_service_types() : [];
                    $type_label = $type_labels[$p->post_type] ?? '';
                    ?>
                    <div class="tap-dash-fav-card">
                        <a class="tap-dash-fav-media" href="<?php echo esc_url(get_permalink($p->ID)); ?>">
                            <?php if ($img) : ?>
                                <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($p->post_title); ?>" loading="lazy">
                            <?php else : ?>
                                <span class="tap-dash-fav-placeholder" aria-hidden="true">
                                    <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                                </span>
                            <?php endif; ?>
                        </a>
                        <div class="tap-dash-fav-body">
                            <a href="<?php echo esc_url(get_permalink($p->ID)); ?>"><h3><?php echo esc_html($p->post_title); ?></h3></a>
                            <div class="tap-dash-fav-meta">
                                <?php if ($type_label) : ?>
                                    <span class="tap-dash-fav-type"><?php echo esc_html($type_label); ?></span>
                                <?php endif; ?>
                                <?php if ($price > 0) : ?>
                                    <span class="tap-dash-fav-price"><?php echo esc_html(TAP_Currency::fmt($price)); ?></span>
                                <?php else : ?>
                                    <span class="tap-dash-fav-price tap-dash-fav-price--ask"><?php esc_html_e('Consultar precio', 'travel-agency-platform'); ?></span>
                                <?php endif; ?>
                            </div>
                            <button type="button" class="tap-dash-fav-remove" data-id="<?php echo (int) $fav_id; ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: nombre del servicio */ __('Quitar %s de favoritos', 'travel-agency-platform'), $p->post_title)); ?>">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                <span><?php esc_html_e('Quitar', 'travel-agency-platform'); ?></span>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
			<?php
        endif;

        return ob_get_clean();
    }

    /* ── client: reviews ───────────────────────────────────────────── */

    public static function render_loyalty_panel($user) {
        return self::client_loyalty($user);
    }

    private static function client_loyalty($user) {
        if (!class_exists('TAP_Loyalty')) {
            return '<p class="tap-empty">' . esc_html__('Módulo de fidelidad no disponible.', 'travel-agency-platform') . '</p>';
        }
        $bal   = TAP_Loyalty::balance($user->ID);
        $level = TAP_Loyalty::level($user->ID);
        $info  = TAP_Loyalty::levels()[$level];
        $hist  = TAP_Loyalty::history($user->ID, 20);
        $next_level_label = '';
        $next_level_min   = 0;
        foreach (TAP_Loyalty::levels() as $level_info) {
            if ((int) $level_info['min'] > $bal) {
                $next_level_label = (string) $level_info['label'];
                $next_level_min   = (int) $level_info['min'];
                break;
            }
        }
        ob_start();
        ?>
        <div class="tap-dash-header">
            <div class="tap-dash-header-text">
                <h1><?php esc_html_e('Puntos y referidos', 'travel-agency-platform'); ?></h1>
                <p><?php esc_html_e('Consulta tus puntos, tu nivel y tu programa de referidos.', 'travel-agency-platform'); ?></p>
            </div>
        </div>
        <div class="tap-dash-section">
            <div class="tap-dash-section-header">
                <h2><?php esc_html_e('Mi fidelidad', 'travel-agency-platform'); ?></h2>
            </div>
            <div class="tap-stats-grid" style="margin-top:16px;">
                <div class="tap-stat-card">
                    <span class="tap-stat-number"><?php echo (int) $bal; ?></span>
                    <span class="tap-stat-label"><?php esc_html_e('Puntos disponibles', 'travel-agency-platform'); ?></span>
                </div>
                <div class="tap-stat-card">
                    <span class="tap-stat-number"><?php echo esc_html($info['label']); ?></span>
                    <span class="tap-stat-label"><?php esc_html_e('Nivel', 'travel-agency-platform'); ?></span>
                </div>
                <div class="tap-stat-card">
                    <span class="tap-stat-number"><?php echo (int) $info['discount']; ?>%</span>
                    <span class="tap-stat-label"><?php esc_html_e('Descuento por nivel', 'travel-agency-platform'); ?></span>
                </div>
            </div>
            <?php if ($next_level_label) : ?>
                <p class="tap-loyalty-next">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: puntos faltantes, 2: nombre del siguiente nivel */
                        __('Te faltan %1$d puntos para el nivel %2$s.', 'travel-agency-platform'),
                        max(0, $next_level_min - $bal),
                        $next_level_label
                    ));
                    ?>
                </p>
            <?php endif; ?>
            <p class="tap-agency-meta" style="margin-top:12px;">
                <?php echo esc_html(sprintf(__('Ganas %s punto(s) por cada unidad de moneda gastada. 100 puntos = 1 de descuento.', 'travel-agency-platform'), number_format(TAP_Loyalty::points_per_unit(), 2))); ?>
            </p>
            <?php if (class_exists('TAP_Community')): ?>
            <?php
                $tap_points_cfg = TAP_Community::points_config();
                $tap_points_msg = sprintf(
                    /* translators: 1: points for a review, 2: extra points for a photo, 3: points for completing the public profile */
                    __('Gana %1$d puntos por cada reseña verificada aprobada (+%2$d si incluye foto) y %3$d puntos la primera vez que completás tu perfil público.', 'travel-agency-platform'),
                    (int) $tap_points_cfg['review'],
                    (int) $tap_points_cfg['photo'],
                    (int) $tap_points_cfg['profile']
                );
            ?>
            <p class="tap-agency-meta tap-loyalty-earn"><?php echo esc_html($tap_points_msg); ?></p>
            <?php endif; ?>

            <div class="tap-dash-section-header" style="margin-top:24px;">
                <h3><?php esc_html_e('Historial de puntos', 'travel-agency-platform'); ?></h3>
            </div>
            <?php if (!$hist): ?>
                <p class="tap-empty"><?php esc_html_e('Aún no tienes movimientos de puntos.', 'travel-agency-platform'); ?></p>
            <?php else: ?>
            <div class="tap-table-scroll"><table class="tap-table tap-table-compact">
                <thead><tr>
                    <th><?php esc_html_e('Fecha', 'travel-agency-platform'); ?></th>
                    <th><?php esc_html_e('Puntos', 'travel-agency-platform'); ?></th>
                    <th><?php esc_html_e('Origen', 'travel-agency-platform'); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($hist as $h): ?>
                    <tr>
                        <td data-label="<?php esc_attr_e('Fecha', 'travel-agency-platform'); ?>"><?php echo esc_html(self::format_date($h->created_at, true)); ?></td>
                        <td data-label="<?php esc_attr_e('Puntos', 'travel-agency-platform'); ?>" class="tap-loyalty-points <?php echo $h->points >= 0 ? 'is-plus' : 'is-minus'; ?>"><?php echo ($h->points >= 0 ? '+' : '') . (int) $h->points; ?></td>
                        <td data-label="<?php esc_attr_e('Origen', 'travel-agency-platform'); ?>"><?php echo esc_html(class_exists('TAP_Community') ? TAP_Community::points_source_label($h->source) : $h->source); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
            <?php if (class_exists('TAP_Customer_Referrals')): ?>
            <div class="tap-dash-section" style="margin-top:16px;">
                <?php echo do_shortcode('[tap_referral_dashboard]'); ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function client_reviews($user) {
        global $wpdb;
        $reviews = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_reviews WHERE user_id = %d ORDER BY created_at DESC",
            $user->ID
        ));
        TAP_Front_Dash::prime_titles(array_map(static fn($r) => (int) $r->service_id, $reviews));

        ob_start();
        ?>
        <div class="tap-dash-header">
            <div class="tap-dash-header-text">
                <h1><?php esc_html_e('Mis reseñas', 'travel-agency-platform'); ?></h1>
                <p><?php esc_html_e('Reseñas que publicaste sobre tus experiencias.', 'travel-agency-platform'); ?></p>
            </div>
        </div>

        <?php if (empty($reviews)) : ?>
            <div class="tap-dash-empty">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                <h3><?php esc_html_e('Sin reseñas', 'travel-agency-platform'); ?></h3>
                <p><?php esc_html_e('Después de completar una reserva, podrás dejar tu reseña para ayudar a otros viajeros.', 'travel-agency-platform'); ?></p>
                <a href="<?php echo esc_url(home_url('/tours/')); ?>" class="tap-btn tap-btn-primary"><?php esc_html_e('Explorar tours', 'travel-agency-platform'); ?></a>
            </div>
        <?php else : ?>
            <div class="tap-dash-reviews-list">
                <?php
                foreach ($reviews as $r) :
                    $svc = $r->service_id ? get_post($r->service_id) : null;
                    $mod = (string) ($r->mod_status ?? 'ok');
                    if ('block' === $mod) {
                        $status_label = __('Oculta', 'travel-agency-platform');
                        $status_class = 'cancelled';
                    } elseif (empty($r->is_approved) || 'review' === $mod) {
                        $status_label = __('En revisión', 'travel-agency-platform');
                        $status_class = 'pending';
                    } else {
                        $status_label = __('Publicada', 'travel-agency-platform');
                        $status_class = 'confirmed';
                    }
                    ?>
                    <div class="tap-dash-review-card">
                        <div class="tap-dash-review-header">
                            <div class="tap-dash-review-stars">
                                <?php for ($i = 1; $i <= 5; $i++) : ?>
                                    <span class="tap-star <?php echo $i <= $r->rating ? 'tap-star-filled' : ''; ?>">★</span>
                                <?php endfor; ?>
                            </div>
                            <div class="tap-dash-review-meta">
                                <?php if (!empty($r->images)) : ?>
                                    <span class="tap-dash-review-photo"><?php esc_html_e('Con foto', 'travel-agency-platform'); ?></span>
                                <?php endif; ?>
                                <span class="tap-status tap-status-<?php echo esc_attr($status_class); ?>"><?php echo esc_html($status_label); ?></span>
                                <span class="tap-dash-review-date"><?php echo esc_html(self::format_date($r->created_at)); ?></span>
                            </div>
                        </div>
                        <h3><?php echo $svc ? esc_html($svc->post_title) : esc_html__('Servicio eliminado', 'travel-agency-platform'); ?></h3>
                        <?php if ($r->title) : ?>
                            <p class="tap-dash-review-title"><?php echo esc_html($r->title); ?></p>
                        <?php endif; ?>
                        <p class="tap-dash-review-content"><?php echo esc_html($r->content); ?></p>
                        <?php if ($r->reply) : ?>
                            <div class="tap-dash-review-reply">
                                <strong><?php esc_html_e('Respuesta:', 'travel-agency-platform'); ?></strong>
                                <?php echo esc_html($r->reply); ?>
                            </div>
                        <?php endif; ?>
                        <button type="button" class="tap-btn tap-btn-ghost tap-btn-sm tap-dash-review-delete" data-id="<?php echo (int) $r->id; ?>">
                            <?php esc_html_e('Eliminar', 'travel-agency-platform'); ?>
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>
			<?php
        endif;

        return ob_get_clean();
    }

    /* ── client: profile ───────────────────────────────────────────── */

    private static function client_profile($user) {
        ob_start();
        ?>
        <div class="tap-dash-header">
            <div class="tap-dash-header-text">
                <h1><?php esc_html_e('Mi perfil', 'travel-agency-platform'); ?></h1>
                <p><?php esc_html_e('Actualiza tus datos personales y tu contraseña.', 'travel-agency-platform'); ?></p>
            </div>
        </div>

        <div class="tap-dash-section">
            <div class="tap-dash-card tap-card-spaced">
                <form class="tap-dash-profile-form">
                    <div class="tap-profile-grid">
                        <div class="tap-profile-field">
                            <label for="tap-profile-name"><?php esc_html_e('Nombre', 'travel-agency-platform'); ?> <span class="tap-required" aria-hidden="true">*</span></label>
                            <input type="text" id="tap-profile-name" name="name" value="<?php echo esc_attr($user->display_name); ?>" required autocomplete="name">
                        </div>
                        <div class="tap-profile-field">
                            <label for="tap-profile-email"><?php esc_html_e('Correo electrónico', 'travel-agency-platform'); ?> <span class="tap-required" aria-hidden="true">*</span></label>
                            <input type="email" id="tap-profile-email" name="email" value="<?php echo esc_attr($user->user_email); ?>" required autocomplete="email">
                        </div>
                        <div class="tap-profile-field tap-profile-field--full">
                            <label for="tap-profile-current"><?php esc_html_e('Contraseña actual', 'travel-agency-platform'); ?></label>
                            <input type="password" id="tap-profile-current" name="current_password" autocomplete="current-password" placeholder="<?php esc_attr_e('Requerida solo si cambias la contraseña', 'travel-agency-platform'); ?>">
                        </div>
                        <div class="tap-profile-field tap-profile-field--full">
                            <label for="tap-profile-pass"><?php esc_html_e('Nueva contraseña', 'travel-agency-platform'); ?></label>
                            <input type="password" id="tap-profile-pass" name="password" autocomplete="new-password" placeholder="<?php esc_attr_e('Dejar vacío para no cambiar', 'travel-agency-platform'); ?>">
                            <span class="tap-field-hint"><?php esc_html_e('Mínimo 8 caracteres. Deja vacío si no quieres cambiarla.', 'travel-agency-platform'); ?></span>
                        </div>
                        <div class="tap-profile-field tap-profile-field--full">
                            <label for="tap-profile-pass2"><?php esc_html_e('Confirmar nueva contraseña', 'travel-agency-platform'); ?></label>
                            <input type="password" id="tap-profile-pass2" name="password2" autocomplete="new-password">
                        </div>
                    </div>
                    <div class="tap-profile-actions">
                        <button type="submit" class="tap-btn tap-btn-primary"><?php esc_html_e('Guardar cambios', 'travel-agency-platform'); ?></button>
                        <span class="tap-form-msg tap-msg-spaced" role="status" aria-live="polite"></span>
                    </div>
                </form>
            </div>
        </div>

        <?php
        $social = class_exists('TAP_Social_Profiles') ? TAP_Social_Profiles::settings($user->ID) : null;
        $social_url = ($social && $social['enabled'] && class_exists('TAP_Social_Profiles')) ? TAP_Social_Profiles::public_url($user->ID) : '';
        if ($social):
        ?>
        <div class="tap-dash-section">
            <div class="tap-dash-card tap-card-spaced tap-social-profile-card">
                <div class="tap-dash-section-header">
                    <h2><?php esc_html_e('Perfil público', 'travel-agency-platform'); ?></h2>
                    <a class="tap-btn tap-btn-ghost tap-btn-sm tap-social-view-link" href="<?php echo esc_url($social_url ?: '#'); ?>" target="_blank" rel="noopener"<?php echo $social_url ? '' : ' hidden'; ?>><?php esc_html_e('Ver mi perfil', 'travel-agency-platform'); ?></a>
                </div>
                <p class="tap-field-hint"><?php esc_html_e('Si lo activas, serán públicos tu nombre, foto, ciudad, bio, nivel, insignias, reseñas, recomendaciones y las agencias o viajeros que seguís. Nunca mostramos tu correo.', 'travel-agency-platform'); ?></p>
                <form class="tap-social-profile-form">
                    <div class="tap-social-avatar-row">
                        <img class="tap-social-avatar-preview" src="<?php echo esc_url(TAP_Social_Profiles::avatar_url($user->ID, 72)); ?>" alt="" width="72" height="72">
                        <div class="tap-social-avatar-controls">
                            <label class="tap-btn tap-btn-outline tap-btn-sm" for="tap-public-avatar-input"><?php esc_html_e('Subir foto', 'travel-agency-platform'); ?></label>
                            <input type="file" id="tap-public-avatar-input" class="tap-social-avatar-input" accept="image/jpeg,image/png,image/webp" hidden>
                            <button type="button" class="tap-btn tap-btn-ghost tap-btn-sm tap-social-avatar-remove"<?php echo TAP_Social_Profiles::avatar_id($user->ID) ? '' : ' hidden'; ?>><?php esc_html_e('Quitar foto', 'travel-agency-platform'); ?></button>
                            <span class="tap-field-hint"><?php esc_html_e('JPG, PNG o WebP hasta 2 MB.', 'travel-agency-platform'); ?></span>
                            <span class="tap-social-avatar-msg" role="status" aria-live="polite"></span>
                        </div>
                    </div>
                    <label class="tap-check-label tap-social-toggle">
                        <input type="checkbox" name="public_profile" value="1" <?php checked($social['enabled'], true); ?>>
                        <span><?php esc_html_e('Activar mi perfil público', 'travel-agency-platform'); ?></span>
                    </label>
                    <div class="tap-profile-grid">
                        <div class="tap-profile-field">
                            <label for="tap-public-slug"><?php esc_html_e('Nombre de usuario público', 'travel-agency-platform'); ?></label>
                            <input type="text" id="tap-public-slug" name="public_slug" value="<?php echo esc_attr($social['slug']); ?>" maxlength="40" autocomplete="off" pattern="[a-z0-9\-]+">
                            <span class="tap-field-hint"><?php esc_html_e('Se usa en la URL /viajero/nombre/. Letras minúsculas, números y guiones.', 'travel-agency-platform'); ?></span>
                        </div>
                        <div class="tap-profile-field">
                            <label for="tap-public-city"><?php esc_html_e('Ciudad', 'travel-agency-platform'); ?></label>
                            <input type="text" id="tap-public-city" name="public_city" value="<?php echo esc_attr($social['city']); ?>" maxlength="80" autocomplete="address-level2">
                        </div>
                        <div class="tap-profile-field tap-profile-field--full">
                            <label for="tap-public-bio"><?php esc_html_e('Sobre ti', 'travel-agency-platform'); ?></label>
                            <textarea id="tap-public-bio" name="public_bio" rows="3" maxlength="500"><?php echo esc_textarea($social['bio']); ?></textarea>
                            <span class="tap-field-hint"><?php esc_html_e('Máximo 500 caracteres.', 'travel-agency-platform'); ?></span>
                        </div>
                    </div>
                    <div class="tap-profile-actions">
                        <button type="submit" class="tap-btn tap-btn-primary"><?php esc_html_e('Guardar perfil público', 'travel-agency-platform'); ?></button>
                        <span class="tap-form-msg tap-msg-spaced" role="status" aria-live="polite"></span>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }
}
