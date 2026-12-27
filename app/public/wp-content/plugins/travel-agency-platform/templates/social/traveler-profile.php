<?php
/**
 * Public traveller profile (/viajero/{slug}/).
 * Loaded by TAP_Social_Profiles::maybe_template().
 */
defined('ABSPATH') || exit;

$tap_slug    = (string) get_query_var('tap_traveler');
$tap_profile = class_exists('TAP_Social_Profiles') ? TAP_Social_Profiles::get_by_slug($tap_slug) : null;
if (class_exists('TAP_Social_Profiles')) {
    TAP_Social_Profiles::enqueue_assets();
}
get_header();
?>
<div class="tap-container tap-social-profile" id="main-content">
<?php if (!$tap_profile): ?>
    <div class="tap-dash-empty tap-social-missing">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        <h3><?php esc_html_e('Perfil no encontrado', 'travel-agency-platform'); ?></h3>
        <p><?php esc_html_e('Este perfil público no existe o el viajero lo desactivó.', 'travel-agency-platform'); ?></p>
        <a class="tap-btn tap-btn-primary" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Volver al inicio', 'travel-agency-platform'); ?></a>
    </div>
<?php
else :
    $tap_uid = (int) $tap_profile['id'];
    $tap_is_own = is_user_logged_in() && get_current_user_id() === $tap_uid;
    $tap_following_agencies = class_exists('TAP_Follows') ? TAP_Follows::following_ids($tap_uid, 'agency', 24) : [];
    $tap_following_users    = class_exists('TAP_Follows') ? TAP_Follows::following_ids($tap_uid, 'user', 24) : [];
    ?>
    <header class="tap-social-hero">
        <img class="tap-social-avatar" src="<?php echo esc_url($tap_profile['avatar']); ?>" alt="<?php echo esc_attr($tap_profile['name']); ?>" width="96" height="96" loading="eager" decoding="async">
        <div class="tap-social-hero-body">
            <span class="tap-social-handle">@<?php echo esc_html($tap_profile['slug']); ?></span>
            <h1 class="tap-social-name"><?php echo esc_html($tap_profile['name']); ?></h1>
            <div class="tap-social-badges">
                <?php if ('' !== $tap_profile['level']): ?><span class="tap-social-badge tap-social-badge--level"><?php echo esc_html($tap_profile['level']); ?></span><?php endif; ?>
                <?php foreach ($tap_profile['badges'] as $tap_badge): ?><span class="tap-social-badge"><?php echo esc_html((string) $tap_badge); ?></span><?php endforeach; ?>
                <?php if ('' !== $tap_profile['city']): ?><span class="tap-social-badge">📍 <?php echo esc_html($tap_profile['city']); ?></span><?php endif; ?>
                <span class="tap-social-badge">
                <?php
                    /* translators: %s: fecha de registro */
                    printf(esc_html__('Miembro desde %s', 'travel-agency-platform'), esc_html($tap_profile['member_since']));
                ?>
                </span>
            </div>
            <?php if ('' !== $tap_profile['bio']): ?>
                <p class="tap-social-bio"><?php echo esc_html($tap_profile['bio']); ?></p>
            <?php endif; ?>
            <div class="tap-social-stats">
                <div class="tap-social-stat"><strong data-follow-count-type="user" data-follow-count-id="<?php echo (int) $tap_uid; ?>"><?php echo (int) $tap_profile['stats']['followers']; ?></strong><span><?php esc_html_e('Seguidores', 'travel-agency-platform'); ?></span></div>
                <div class="tap-social-stat"><strong><?php echo (int) $tap_profile['stats']['following_agencies']; ?></strong><span><?php esc_html_e('Agencias seguidas', 'travel-agency-platform'); ?></span></div>
                <div class="tap-social-stat"><strong><?php echo (int) $tap_profile['stats']['following_users']; ?></strong><span><?php esc_html_e('Viajeros seguidos', 'travel-agency-platform'); ?></span></div>
                <div class="tap-social-stat"><strong><?php echo (int) $tap_profile['stats']['reviews']; ?></strong><span><?php esc_html_e('Reseñas', 'travel-agency-platform'); ?></span></div>
            </div>
        </div>
        <div class="tap-social-actions">
            <?php if ($tap_is_own): ?>
                <a class="tap-btn tap-btn-outline" href="<?php echo esc_url(home_url('/mi-cuenta/?seccion=profile')); ?>"><?php esc_html_e('Editar mi perfil público', 'travel-agency-platform'); ?></a>
            <?php elseif (class_exists('TAP_Follows')): ?>
                <?php echo TAP_Follows::button('user', $tap_uid, 'tap-btn-lg'); ?>
            <?php endif; ?>
        </div>
    </header>

    <div class="tap-social-grid">
        <section class="tap-social-section">
            <h2><?php esc_html_e('Agencias que sigue', 'travel-agency-platform'); ?> <span class="tap-social-count">(<?php echo (int) $tap_profile['stats']['following_agencies']; ?>)</span></h2>
            <?php
            $tap_agency_cards = [];
            foreach ($tap_following_agencies as $tap_aid) {
                $tap_ap = get_post((int) $tap_aid);
                if ($tap_ap && 'tap_agency' === $tap_ap->post_type && 'publish' === $tap_ap->post_status) {
                    $tap_agency_cards[] = $tap_ap;
                }
            }
            ?>
            <?php if (!$tap_agency_cards): ?>
                <p class="tap-social-none"><?php esc_html_e('Todavía no sigue ninguna agencia.', 'travel-agency-platform'); ?></p>
            <?php else: ?>
                <div class="tap-social-agency-grid">
                    <?php foreach ($tap_agency_cards as $tap_ap): ?>
                        <a class="tap-social-agency-card" href="<?php echo esc_url(TAP_Social_Profiles::agency_profile_url((int) $tap_ap->ID)); ?>">
                            <span class="tap-social-agency-avatar"><?php echo esc_html(mb_strtoupper(mb_substr($tap_ap->post_title, 0, 2))); ?></span>
                            <span class="tap-social-agency-name"><?php echo esc_html($tap_ap->post_title); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="tap-social-section">
            <h2><?php esc_html_e('Siguiendo', 'travel-agency-platform'); ?> <span class="tap-social-count">(<?php echo (int) $tap_profile['stats']['following_users']; ?>)</span></h2>
            <?php
            $tap_user_cards = [];
            foreach ($tap_following_users as $tap_fid) {
                $tap_card = TAP_Social_Profiles::public_card((int) $tap_fid);
                if ($tap_card) {
                    $tap_user_cards[] = $tap_card;
                }
            }
            ?>
            <?php if (!$tap_user_cards): ?>
                <p class="tap-social-none"><?php esc_html_e('Todavía no sigue a otros viajeros.', 'travel-agency-platform'); ?></p>
            <?php else: ?>
                <div class="tap-social-users-grid">
                    <?php foreach ($tap_user_cards as $tap_card): ?>
                        <a class="tap-social-user-card" href="<?php echo esc_url($tap_card['url']); ?>">
                            <img src="<?php echo esc_url($tap_card['avatar']); ?>" alt="" width="40" height="40" loading="lazy">
                            <span><?php echo esc_html($tap_card['name']); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="tap-social-section tap-social-reviews">
            <h2><?php esc_html_e('Reseñas', 'travel-agency-platform'); ?> <span class="tap-social-count">(<?php echo (int) $tap_profile['stats']['reviews']; ?>)</span></h2>
            <?php if (!$tap_profile['reviews']): ?>
                <p class="tap-social-none"><?php esc_html_e('Este viajero todavía no publicó reseñas.', 'travel-agency-platform'); ?></p>
            <?php else: ?>
                <div class="tap-social-review-list">
                    <?php foreach ($tap_profile['reviews'] as $tap_review): ?>
                        <article class="tap-social-review">
                            <div class="tap-social-review-head">
                                <span class="tap-social-stars" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: nota */ __('%s de 5 estrellas', 'travel-agency-platform'), number_format((float) $tap_review['rating'], 1))); ?>"><?php echo esc_html(str_repeat('★', (int) round((float) $tap_review['rating'])) . str_repeat('☆', max(0, 5 - (int) round((float) $tap_review['rating'])))); ?></span>
                                <span class="tap-social-review-date"><?php echo esc_html($tap_review['date']); ?></span>
                            </div>
                            <?php if ('' !== $tap_review['service_title']): ?>
                                <h3><?php if ($tap_review['service_url']): ?><a href="<?php echo esc_url($tap_review['service_url']); ?>"><?php echo esc_html($tap_review['service_title']); ?></a><?php else : ?><?php echo esc_html($tap_review['service_title']); ?><?php endif; ?></h3>
                            <?php endif; ?>
                            <?php if ('' !== $tap_review['title']): ?><p class="tap-social-review-title"><?php echo esc_html($tap_review['title']); ?></p><?php endif; ?>
                            <p class="tap-social-review-content"><?php echo esc_html($tap_review['content']); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>
</div>
<?php get_footer(); ?>
