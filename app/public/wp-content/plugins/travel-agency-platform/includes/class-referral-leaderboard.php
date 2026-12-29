<?php
defined('ABSPATH') || exit;

/**
 * Public referral leaderboard (gamification).
 */
class TAP_Referral_Leaderboard {

    public static function init() {
        add_shortcode('tap_referral_leaderboard', [__CLASS__, 'shortcode']);
    }

    public static function top($limit = 10) {
        global $wpdb;
        $t = TAP_Customer_Referrals::table();
        $sql = $wpdb->prepare(
            "SELECT referrer_user_id,
                    SUM(CASE WHEN status IN ('booked','rewarded','pending_review') THEN 1 ELSE 0 END) AS referrals,
                    SUM(CASE WHEN status = 'rewarded' THEN 1 ELSE 0 END) AS rewarded,
                    COALESCE(SUM(points_awarded),0) AS points
             FROM {$t}
             GROUP BY referrer_user_id
             HAVING points > 0
             ORDER BY points DESC, rewarded DESC
             LIMIT %d",
            (int) $limit
        );
        return $wpdb->get_results($sql) ?: [];
    }

    public static function shortcode($atts) {
        if (class_exists('TAP_Social_Profiles')) {
            TAP_Social_Profiles::enqueue_assets();
        }
        $rows = self::top(10);
        ob_start();
        ?>
        <div class="tap-referral-leaderboard">
            <h2><?php esc_html_e('Top referidores', 'travel-agency-platform'); ?></h2>
            <p><?php esc_html_e('Los viajeros que más han compartido y ganado puntos.', 'travel-agency-platform'); ?></p>
            <?php if (!$rows): ?>
                <p class="tap-empty"><?php esc_html_e('Aún no hay referidores. ¡Sé el primero!', 'travel-agency-platform'); ?></p>
            <?php else: ?>
                <ol class="tap-leaderboard-list">
                    <?php foreach ($rows as $i => $r): ?>
                        <?php
                        $uid = (int) $r->referrer_user_id;
                        $u = get_userdata($uid);
                        $name = $u ? $u->display_name : __('Viajero', 'travel-agency-platform');
                        $url = class_exists('TAP_Social_Profiles') ? TAP_Social_Profiles::public_url($uid) : '';
                        ?>
                        <li class="tap-leaderboard-item tap-leaderboard-rank-<?php echo (int) ($i + 1); ?>">
                            <span class="tap-leaderboard-rank"><?php echo (int) ($i + 1); ?></span>
                            <span class="tap-leaderboard-avatar">
                                <?php $avatar_url = class_exists('TAP_Social_Profiles') ? TAP_Social_Profiles::public_avatar_url($uid, 36) : get_avatar_url($uid, ['size' => 36]); ?>
                                <img src="<?php echo esc_url($avatar_url); ?>" alt="" width="36" height="36" loading="lazy" decoding="async">
                            </span>
                            <span class="tap-leaderboard-name">
                                <?php if ('' !== $url): ?>
                                    <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($name); ?></a>
                                <?php else: ?>
                                    <?php echo esc_html($name); ?>
                                <?php endif; ?>
                            </span>
                            <span class="tap-leaderboard-points"><?php echo (int) $r->points; ?> pts</span>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
