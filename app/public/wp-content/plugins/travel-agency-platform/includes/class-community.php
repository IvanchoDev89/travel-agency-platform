<?php
defined('ABSPATH') || exit;

/**
 * Community Phase 2: service recommendations, points for verified activity,
 * traveller badges and the public /comunidad/ hub.
 *
 * Points are only awarded for verified events (paid referred booking, an
 * approved review of a verified booking, a completed public profile), never
 * for clicks, follows or shares. Every award is idempotent through
 * TAP_Loyalty::award($user, $points, $source, $source_id).
 */
class TAP_Community {

    const POINTS_REVIEW_DEFAULT  = 25;
    const POINTS_PHOTO_DEFAULT   = 10;
    const POINTS_PROFILE_DEFAULT = 10;
    const PAGE_OPTION            = 'tap_community_page_id';
    const PAGE_SLUG              = 'comunidad';

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
        add_shortcode('tap_community', [__CLASS__, 'shortcode_community']);
        add_action('init', [__CLASS__, 'ensure_page'], 30);
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_recommendations';
    }

    /** Service post types that can be recommended (rooms are excluded). */
    public static function recommendable_types() {
        $types = class_exists('TAP_Post_Types')
            ? array_keys(TAP_Post_Types::get_service_types())
            : ['tap_tour', 'tap_accommodation'];
        $types = array_values(array_diff($types, ['tap_room']));
        return (array) apply_filters('tap_recommendable_types', $types);
    }

    /** Point values (options editable in the Referidos settings screen). */
    public static function points_config() {
        return [
            'review'  => max(0, (int) apply_filters('tap_community_points_review', (int) get_option('tap_community_points_review', self::POINTS_REVIEW_DEFAULT))),
            'photo'   => max(0, (int) apply_filters('tap_community_points_photo', (int) get_option('tap_community_points_photo', self::POINTS_PHOTO_DEFAULT))),
            'profile' => max(0, (int) apply_filters('tap_community_points_profile', (int) get_option('tap_community_points_profile', self::POINTS_PROFILE_DEFAULT))),
        ];
    }

    /* ── recommendations ───────────────────────────────────────────── */

    public static function has_recommended($user_id, $service_id) {
        global $wpdb;
        $user_id    = (int) $user_id;
        $service_id = (int) $service_id;
        if ($user_id <= 0 || $service_id <= 0) {
            return false;
        }
        $found = $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM ' . self::table() . ' WHERE user_id = %d AND service_id = %d LIMIT 1',
            $user_id,
            $service_id
        ));
        return !empty($found);
    }

    /**
     * Record a service recommendation (idempotent per user + service).
     *
     * @return int|WP_Error Recommendation id.
     */
    public static function recommend($user_id, $service_id) {
        global $wpdb;
        $user_id    = (int) $user_id;
        $service_id = (int) $service_id;
        if ($user_id <= 0 || !get_userdata($user_id)) {
            return new WP_Error('tap_rec_auth', __('Debes iniciar sesión para recomendar.', 'travel-agency-platform'));
        }
        $post = get_post($service_id);
        if (!$post || 'publish' !== $post->post_status || !in_array($post->post_type, self::recommendable_types(), true)) {
            return new WP_Error('tap_rec_service', __('Servicio no disponible.', 'travel-agency-platform'));
        }
        if (class_exists('TAP_Approval') && !TAP_Approval::is_service_visible($service_id, $post->post_type)) {
            return new WP_Error('tap_rec_service', __('Servicio no disponible.', 'travel-agency-platform'));
        }
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM ' . self::table() . ' WHERE user_id = %d AND service_id = %d LIMIT 1',
            $user_id,
            $service_id
        ));
        if ($existing > 0) {
            return $existing;
        }
        $ok = $wpdb->insert(self::table(), [
            'user_id'      => $user_id,
            'service_type' => $post->post_type,
            'service_id'   => $service_id,
            'created_at'   => current_time('mysql'),
        ]);
        if (false === $ok) {
            return new WP_Error('tap_rec_db', __('No se pudo guardar tu recomendación.', 'travel-agency-platform'));
        }
        return (int) $wpdb->insert_id;
    }

    public static function count_for_user($user_id) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . ' WHERE user_id = %d',
            (int) $user_id
        ));
    }

    /** Format a recommendation row with public post data (null if unavailable). */
    private static function format_recommendation($row) {
        $post = get_post((int) $row->service_id);
        if (!$post || 'publish' !== $post->post_status) {
            return null;
        }
        $price_key = class_exists('TAP_API') ? TAP_API::get_price_key($post->post_type) : '';
        $price = $price_key ? (float) get_post_meta($post->ID, $price_key, true) : 0.0;
        return [
            'service_id'      => (int) $post->ID,
            'service_type'    => (string) $post->post_type,
            'title'            => (string) $post->post_title,
            'url'              => (string) get_permalink($post),
            'thumb'            => (string) get_the_post_thumbnail_url($post, 'medium'),
            'price'            => $price,
            'price_html'      => ($price > 0 && class_exists('TAP_Currency')) ? TAP_Currency::fmt($price) : '',
            'recommended_at'  => (string) $row->created_at,
        ];
    }

    /** Recommendations made by a user (public, published services only). */
    public static function for_user($user_id, $limit = 12) {
        global $wpdb;
        $limit = max(1, min(50, (int) $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . self::table() . ' WHERE user_id = %d ORDER BY created_at DESC, id DESC LIMIT %d',
            (int) $user_id,
            $limit
        ));
        $out = [];
        foreach ((array) $rows as $row) {
            $item = self::format_recommendation($row);
            if ($item) {
                $out[] = $item;
            }
        }
        return $out;
    }

    /**
     * Latest recommendations from travellers with a public profile.
     *
     * @return array<int,array{user:array,service:array,date:string}>
     */
    public static function all_recent($limit = 8) {
        global $wpdb;
        if (!class_exists('TAP_Social_Profiles')) {
            return [];
        }
        $limit = max(1, min(50, (int) $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT r.* FROM ' . self::table() . ' r
             INNER JOIN ' . $wpdb->usermeta . ' um ON um.user_id = r.user_id AND um.meta_key = %s AND um.meta_value = %s
             ORDER BY r.created_at DESC, r.id DESC LIMIT %d',
            TAP_Social_Profiles::META_ENABLED,
            '1',
            $limit
        ));
        $out = [];
        foreach ((array) $rows as $row) {
            $card = TAP_Social_Profiles::public_card((int) $row->user_id);
            $service = self::format_recommendation($row);
            if ($card && $service) {
                $out[] = [
                    'user'    => $card,
                    'service' => $service,
                    'date'    => (string) $row->created_at,
                ];
            }
        }
        return $out;
    }

    /** Recent approved reviews written by travellers with a public profile. */
    public static function review_activity($limit = 8) {
        global $wpdb;
        if (!class_exists('TAP_Social_Profiles')) {
            return [];
        }
        $limit = max(1, min(50, (int) $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT r.* FROM {$wpdb->prefix}tap_reviews r
             INNER JOIN {$wpdb->usermeta} um ON um.user_id = r.user_id AND um.meta_key = %s AND um.meta_value = %s
             WHERE r.is_approved = 1
             ORDER BY r.created_at DESC, r.id DESC LIMIT %d",
            TAP_Social_Profiles::META_ENABLED,
            '1',
            $limit
        ));
        $out = [];
        foreach ((array) $rows as $row) {
            $card = TAP_Social_Profiles::public_card((int) $row->user_id);
            $service = self::format_recommendation((object) ['service_id' => $row->service_id, 'created_at' => $row->created_at]);
            if ($card && $service) {
                $out[] = [
                    'type'    => 'review',
                    'user'    => $card,
                    'service' => $service,
                    'rating'  => (float) $row->rating,
                    'date'    => (string) $row->created_at,
                ];
            }
        }
        return $out;
    }

    /** Mixed activity feed (recommendations + approved reviews), newest first. */
    public static function activity_feed($limit = 12) {
        $items = [];
        foreach (self::all_recent(24) as $item) {
            $items[] = [
                'type'    => 'recommend',
                'user'    => $item['user'],
                'service' => $item['service'],
                'date'    => $item['date'],
            ];
        }
        foreach (self::review_activity(24) as $item) {
            $items[] = $item;
        }
        usort($items, static function ($a, $b) {
            return strcmp((string) $b['date'], (string) $a['date']);
        });
        return array_slice($items, 0, max(1, (int) $limit));
    }

    /** Shareable referral URL for a specific service. */
    public static function recommendation_url($user_id, $service_id) {
        $url = get_permalink((int) $service_id);
        if (!$url) {
            return '';
        }
        $code = (class_exists('TAP_Customer_Referrals') && (int) $user_id > 0)
            ? TAP_Customer_Referrals::code_for_user((int) $user_id)
            : '';
        return $code ? add_query_arg(['ref' => $code, 'service' => (int) $service_id], $url) : $url;
    }

    /** "Recomendar" box rendered on service detail pages. */
    public static function recommend_box($service_id) {
        $service_id = (int) $service_id;
        $post = get_post($service_id);
        if (!$post || 'publish' !== $post->post_status || !in_array($post->post_type, self::recommendable_types(), true)) {
            return '';
        }
        if (class_exists('TAP_Social_Profiles')) {
            TAP_Social_Profiles::enqueue_assets();
        }
        $uid = get_current_user_id();
        $recommended = $uid ? self::has_recommended($uid, $service_id) : false;
        $url = $uid ? self::recommendation_url($uid, $service_id) : '';
        $share_text = sprintf(/* translators: %s: service title */ __('Te recomiendo %s', 'travel-agency-platform'), $post->post_title);
        $wa_text = rawurlencode($share_text . ' ' . $url);
        $mail_subject = rawurlencode($post->post_title);
        $mail_body = rawurlencode($share_text . ' ' . $url);
        ob_start();
        ?>
        <div class="tap-recommend-box" data-service-id="<?php echo (int) $service_id; ?>">
            <div class="tap-recommend-box-head">
                <div>
                    <strong><?php esc_html_e('Recomienda este servicio', 'travel-agency-platform'); ?></strong>
                    <span class="tap-recommend-box-hint"><?php esc_html_e('Comparte tu enlace: si tus amigos reservan, ganás puntos.', 'travel-agency-platform'); ?></span>
                </div>
                <?php if (!$uid): ?>
                    <a class="tap-btn tap-btn-outline tap-btn-sm" href="<?php echo esc_url(wp_login_url(get_permalink($service_id) ?: home_url('/'))); ?>"><?php esc_html_e('Iniciar sesión para recomendar', 'travel-agency-platform'); ?></a>
                <?php else: ?>
                    <button type="button"
                        class="tap-btn tap-btn-sm tap-recommend-btn <?php echo $recommended ? 'tap-btn-outline is-recommended' : 'tap-btn-primary'; ?>"
                        data-service-id="<?php echo (int) $service_id; ?>"
                        data-recommended="<?php echo $recommended ? '1' : '0'; ?>"
                        aria-pressed="<?php echo $recommended ? 'true' : 'false'; ?>">
                        <?php echo $recommended ? esc_html__('Recomendado ✓', 'travel-agency-platform') : esc_html__('Recomendar', 'travel-agency-platform'); ?>
                    </button>
                <?php endif; ?>
            </div>
            <?php if ($uid): ?>
                <div class="tap-recommend-share" data-service-id="<?php echo (int) $service_id; ?>"<?php echo $recommended ? '' : ' hidden'; ?>>
                    <input type="text" readonly class="tap-input tap-recommend-url" value="<?php echo esc_attr($url); ?>" aria-label="<?php esc_attr_e('Tu enlace de recomendación', 'travel-agency-platform'); ?>" data-tap-select-all>
                    <div class="tap-recommend-share-actions">
                        <a class="tap-btn tap-btn-sm tap-btn-primary tap-recommend-wa" href="https://wa.me/?text=<?php echo $wa_text; // phpcs:ignore WordPress.Security.EscapeOutput -- URL-encoded. ?>" target="_blank" rel="noopener">WhatsApp</a>
                        <a class="tap-btn tap-btn-sm tap-btn-outline tap-recommend-mail" href="mailto:?subject=<?php echo $mail_subject; // phpcs:ignore WordPress.Security.EscapeOutput -- URL-encoded. ?>&amp;body=<?php echo $mail_body; // phpcs:ignore WordPress.Security.EscapeOutput -- URL-encoded. ?>">Email</a>
                        <button type="button" class="tap-btn tap-btn-sm tap-btn-outline" data-tap-copy="<?php echo esc_attr($url); ?>" data-tap-copied="<?php esc_attr_e('Copiado', 'travel-agency-platform'); ?>"><?php esc_html_e('Copiar enlace', 'travel-agency-platform'); ?></button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function ajax_recommend_service() {
        check_ajax_referer('tap_social_nonce', 'nonce');
        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            wp_send_json_error(['message' => __('No autenticado.', 'travel-agency-platform')], 401);
        }
        if (TAP_Rate_Limit::too_many('social_recommend', 30, 60)) {
            wp_send_json_error(['message' => __('Demasiadas acciones. Espera un minuto e inténtalo de nuevo.', 'travel-agency-platform')], 429);
        }
        $service_id = absint($_POST['service_id'] ?? 0);
        $res = self::recommend((int) $user->ID, $service_id);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 400);
        }
        $post = get_post($service_id);
        wp_send_json_success([
            'recommended'  => true,
            'count'        => self::count_for_user((int) $user->ID),
            'url'          => self::recommendation_url((int) $user->ID, $service_id),
            'share_text'   => $post ? sprintf(/* translators: %s: service title */ __('Te recomiendo %s', 'travel-agency-platform'), $post->post_title) : '',
            'button_label' => __('Recomendado ✓', 'travel-agency-platform'),
        ]);
    }

    /* ── points for verified activity ─────────────────────────────── */

    /** Award the one-time profile-completion points when the public profile is complete. */
    public static function award_profile_points($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !class_exists('TAP_Social_Profiles') || !class_exists('TAP_Loyalty')) {
            return 0;
        }
        $settings = TAP_Social_Profiles::settings($user_id);
        if (empty($settings['enabled']) || '' === trim((string) $settings['bio']) || '' === trim((string) $settings['city'])) {
            return 0;
        }
        $points = (int) self::points_config()['profile'];
        if ($points <= 0) {
            return 0;
        }
        $row = TAP_Loyalty::award($user_id, $points, 'profile', $user_id);
        return $row > 0 ? $points : 0;
    }

    /** Award points for an approved review of a verified booking (+ photo bonus). */
    public static function award_review_points($review_id) {
        global $wpdb;
        if (!class_exists('TAP_Loyalty')) {
            return 0;
        }
        $review = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_reviews WHERE id = %d",
            (int) $review_id
        ));
        if (!$review || 1 !== (int) $review->is_approved || 1 !== (int) $review->is_verified) {
            return 0;
        }
        $user_id = (int) $review->user_id;
        if ($user_id <= 0) {
            return 0;
        }
        $cfg = self::points_config();
        $points = (int) $cfg['review'] + (!empty($review->images) ? (int) $cfg['photo'] : 0);
        if ($points <= 0) {
            return 0;
        }
        $row = TAP_Loyalty::award($user_id, $points, 'review', (int) $review->id);
        return $row > 0 ? $points : 0;
    }

    /** Remove points previously awarded for a review (idempotent per review). */
    public static function revoke_review_points($review_id) {
        global $wpdb;
        if (!class_exists('TAP_Loyalty')) {
            return 0;
        }
        $review_id = (int) $review_id;
        $table = TAP_Loyalty::table();
        $award = $wpdb->get_row($wpdb->prepare(
            "SELECT id, user_id, points FROM {$table} WHERE source = 'review' AND source_id = %d AND points > 0 ORDER BY id ASC LIMIT 1",
            $review_id
        ));
        if (!$award || (int) $award->points <= 0) {
            return 0;
        }
        $already = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE source = 'review_clawback' AND source_id = %d AND points < 0",
            $review_id
        ));
        if ($already > 0) {
            return 0;
        }
        $res = TAP_Loyalty::deduct((int) $award->user_id, (int) $award->points, 'review_clawback', $review_id);
        return $res > 0 ? (int) $award->points : 0;
    }

    /** React to a review being approved/unapproved/deleted. */
    public static function on_review_status_changed($review_id, $approved) {
        $review_id = (int) $review_id;
        if ($review_id <= 0) {
            return 0;
        }
        return $approved ? self::award_review_points($review_id) : self::revoke_review_points($review_id);
    }

    /** Human label for a loyalty history source. */
    public static function points_source_label($source) {
        $labels = [
            'booking'         => __('Reserva', 'travel-agency-platform'),
            'referral'        => __('Referido', 'travel-agency-platform'),
            'review'          => __('Reseña', 'travel-agency-platform'),
            'review_clawback' => __('Reseña eliminada', 'travel-agency-platform'),
            'profile'         => __('Perfil público', 'travel-agency-platform'),
            'redemption'     => __('Canje', 'travel-agency-platform'),
            'clawback'       => __('Ajuste', 'travel-agency-platform'),
        ];
        $source = sanitize_key((string) $source);
        return $labels[$source] ?? ucfirst($source);
    }

    /* ── badges ────────────────────────────────────────────────────── */

    /** Badges for a traveller: review badges + referral/community ones. */
    public static function badges($user_id) {
        global $wpdb;
        $user_id = (int) $user_id;
        $badges = class_exists('TAP_Reviews') ? (array) TAP_Reviews::user_badges($user_id) : [];
        if (class_exists('TAP_Customer_Referrals') && TAP_Customer_Referrals::rewarded_count($user_id) >= 1) {
            $badges[] = __('Embajador', 'travel-agency-platform');
        }
        if (class_exists('TAP_Customer_Referrals')) {
            $converted = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(DISTINCT r.service_id) FROM ' . self::table() . ' r
                 INNER JOIN ' . $wpdb->prefix . 'tap_bookings b ON b.service_id = r.service_id
                 INNER JOIN ' . TAP_Customer_Referrals::table() . ' cr ON cr.booking_id = b.id AND cr.referrer_user_id = r.user_id
                 WHERE r.user_id = %d AND cr.status IN (\'booked\', \'rewarded\', \'pending_review\')',
                $user_id
            ));
            if ($converted >= 1) {
                $badges[] = __('Organizador', 'travel-agency-platform');
            }
        }
        return array_values(array_unique($badges));
    }

    /* ── /comunidad/ hub ───────────────────────────────────────────── */

    public static function public_traveler_ids($limit = 24) {
        if (!class_exists('TAP_Social_Profiles')) {
            return [];
        }
        return array_map('intval', (array) get_users([
            'meta_key'   => TAP_Social_Profiles::META_ENABLED,
            'meta_value' => '1',
            'number'     => max(1, min(100, (int) $limit)),
            'orderby'    => 'registered',
            'order'      => 'DESC',
            'fields'     => 'ids',
        ]));
    }

    public static function shortcode_community($atts = []) {
        if (!class_exists('TAP_Social_Profiles') || !class_exists('TAP_Follows')) {
            return '';
        }
        TAP_Social_Profiles::enqueue_assets();
        $uid = get_current_user_id();
        $traveler_ids = self::public_traveler_ids(24);
        $activity = self::activity_feed(10);
        ob_start();
        ?>
        <div class="tap-container tap-community">
            <header class="tap-community-hero">
                <p class="tap-social-handle"><?php esc_html_e('Red de viajeros', 'travel-agency-platform'); ?></p>
                <h1><?php esc_html_e('Comunidad de viajeros', 'travel-agency-platform'); ?></h1>
                <p><?php esc_html_e('Descubrí viajeros, sus recomendaciones y las agencias que siguen.', 'travel-agency-platform'); ?></p>
                <div class="tap-community-hero-actions">
                    <?php if ($uid): ?>
                        <?php $community_profile_url = TAP_Social_Profiles::public_url($uid); ?>
                        <?php if ($community_profile_url): ?>
                            <a class="tap-btn tap-btn-primary" href="<?php echo esc_url($community_profile_url); ?>"><?php esc_html_e('Ver mi perfil público', 'travel-agency-platform'); ?></a>
                        <?php endif; ?>
                        <a class="tap-btn tap-btn-outline" href="<?php echo esc_url(home_url('/mi-cuenta/?seccion=profile')); ?>"><?php esc_html_e('Editar mi perfil público', 'travel-agency-platform'); ?></a>
                    <?php else: ?>
                        <a class="tap-btn tap-btn-primary" href="<?php echo esc_url(home_url('/register/')); ?>"><?php esc_html_e('Únete a la comunidad', 'travel-agency-platform'); ?></a>
                        <a class="tap-btn tap-btn-outline" href="<?php echo esc_url(wp_login_url(home_url('/comunidad/'))); ?>"><?php esc_html_e('Iniciar sesión', 'travel-agency-platform'); ?></a>
                    <?php endif; ?>
                </div>
            </header>
            <div class="tap-social-grid">
                <section class="tap-social-section tap-community-travelers">
                    <h2><?php esc_html_e('Viajeros', 'travel-agency-platform'); ?> <span class="tap-social-count">(<?php echo (int) count($traveler_ids); ?>)</span></h2>
                    <?php if (!$traveler_ids): ?>
                        <p class="tap-social-none"><?php esc_html_e('Todavía no hay perfiles públicos.', 'travel-agency-platform'); ?></p>
                    <?php else: ?>
                        <div class="tap-community-travelers-grid">
                            <?php
                            foreach ($traveler_ids as $tid):
                                $card = TAP_Social_Profiles::public_card((int) $tid);
                                if (!$card) {
                                    continue;
                                }
                                ?>
                                <div class="tap-community-traveler-card">
                                    <a class="tap-community-traveler-link" href="<?php echo esc_url($card['url']); ?>">
                                        <img src="<?php echo esc_url($card['avatar']); ?>" alt="" width="44" height="44" loading="lazy" decoding="async">
                                        <span>
                                            <strong><?php echo esc_html($card['name']); ?></strong>
                                            <?php if ('' !== $card['city']): ?><small><?php echo esc_html($card['city']); ?></small><?php endif; ?>
                                        </span>
                                    </a>
                                    <?php if ($uid): ?>
                                        <?php echo TAP_Follows::button('user', (int) $tid); ?>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
                <section class="tap-social-section tap-community-leaderboard">
                    <?php echo do_shortcode('[tap_referral_leaderboard]'); ?>
                </section>
                <section class="tap-social-section tap-social-reviews tap-community-recommendations">
                    <h2><?php esc_html_e('Actividad reciente', 'travel-agency-platform'); ?> <span class="tap-social-count">(<?php echo (int) count($activity); ?>)</span></h2>
                    <?php if (!$activity): ?>
                        <p class="tap-social-none"><?php esc_html_e('Todavía no hay actividad en la comunidad.', 'travel-agency-platform'); ?></p>
                    <?php else: ?>
                        <ul class="tap-community-recommendations-list">
                            <?php foreach ($activity as $item): ?>
                                <li class="tap-community-recommendation" data-activity-type="<?php echo esc_attr($item['type']); ?>">
                                    <a class="tap-community-rec-user" href="<?php echo esc_url($item['user']['url']); ?>">
                                        <img src="<?php echo esc_url($item['user']['avatar']); ?>" alt="" width="32" height="32" loading="lazy" decoding="async">
                                        <strong><?php echo esc_html($item['user']['name']); ?></strong>
                                    </a>
                                    <?php if ('review' === $item['type']): ?>
                                        <span><?php esc_html_e('reseñó', 'travel-agency-platform'); ?></span>
                                        <a class="tap-community-rec-service" href="<?php echo esc_url($item['service']['url']); ?>"><?php echo esc_html($item['service']['title']); ?></a>
                                        <span class="tap-social-stars" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: nota */ __('%s de 5 estrellas', 'travel-agency-platform'), number_format((float) $item['rating'], 1))); ?>"><?php echo esc_html(str_repeat('★', (int) round((float) $item['rating'])) . str_repeat('☆', max(0, 5 - (int) round((float) $item['rating'])))); ?></span>
                                    <?php else: ?>
                                        <span><?php esc_html_e('recomendó', 'travel-agency-platform'); ?></span>
                                        <a class="tap-community-rec-service" href="<?php echo esc_url($item['service']['url']); ?>"><?php echo esc_html($item['service']['title']); ?></a>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /** Idempotently create the /comunidad/ page holding [tap_community]. */
    public static function ensure_page() {
        if (!post_type_exists('page')) {
            return;
        }
        $page_id = (int) get_option(self::PAGE_OPTION);
        if ($page_id && !is_admin()) {
            return;
        }
        if ($page_id) {
            $page = get_post($page_id);
            if (!$page || 'page' !== $page->post_type || 'trash' === $page->post_status) {
                $page_id = 0;
            }
        }
        if (!$page_id) {
            $existing = get_page_by_path(self::PAGE_SLUG, OBJECT, 'page');
            if ($existing) {
                $page_id = (int) $existing->ID;
            } else {
                $created = wp_insert_post([
                    'post_type'    => 'page',
                    'post_status'  => 'publish',
                    'post_title'   => __('Comunidad', 'travel-agency-platform'),
                    'post_name'    => self::PAGE_SLUG,
                    'post_content' => "[tap_community]\n",
                ], true);
                if (is_wp_error($created)) {
                    return;
                }
                $page_id = (int) $created;
            }
            update_option(self::PAGE_OPTION, $page_id);
        }
    }

    /* ── REST ──────────────────────────────────────────────────────── */

    public static function register_routes() {
        register_rest_route('tap/v1', '/community', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'rest_community'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function rest_community() {
        $travelers = [];
        if (class_exists('TAP_Social_Profiles')) {
            foreach (self::public_traveler_ids(24) as $tid) {
                $card = TAP_Social_Profiles::public_card((int) $tid);
                if ($card) {
                    $card['followers'] = class_exists('TAP_Follows') ? TAP_Follows::count_followers('user', (int) $tid) : 0;
                    $travelers[] = $card;
                }
            }
        }
        return rest_ensure_response([
            'travelers'              => $travelers,
            'leaderboard'            => class_exists('TAP_Referral_Leaderboard') ? TAP_Referral_Leaderboard::top(10) : [],
            'recent_recommendations' => self::all_recent(8),
            'activity'               => self::activity_feed(12),
        ]);
    }
}
