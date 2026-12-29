<?php
/**
 * Template Name: Registro (viajero + agencia)
 *
 * Página de registro con dos caminos: cuenta de viajero (WordPress) y cuenta
 * de agencia (formulario en 4 pasos del shortcode [tap_agency_register]).
 */
$tap_reg_title = __('Creá tu cuenta', 'travel-agency-platform');
add_filter('document_title_parts', static function ($parts) use ($tap_reg_title) {
    $parts['title'] = $tap_reg_title;
    return $parts;
});
get_header();

$tap_invite_ref = '';
$tap_invite_user_id = 0;
if (class_exists('TAP_Customer_Referrals')) {
    if (!empty($_GET['ref'])) {
        $tap_invite_ref = sanitize_text_field(wp_unslash($_GET['ref']));
    }
    if ('' === $tap_invite_ref) {
        $tap_invite_ref = (string) TAP_Customer_Referrals::active_code();
    }
    $tap_invite_user_id = '' !== $tap_invite_ref ? (int) TAP_Customer_Referrals::referrer_by_code($tap_invite_ref) : 0;
    if (!$tap_invite_user_id) {
        $tap_invite_ref = '';
    }
}
$tap_invite_user = $tap_invite_user_id ? get_userdata($tap_invite_user_id) : null;
$tap_logged_user = is_user_logged_in() ? wp_get_current_user() : null;
?>

<section class="tap-reg-hero">
    <div class="tap-container tap-reg-hero-inner">
        <p class="tap-reg-eyebrow"><?php esc_html_e('Únete a la comunidad', 'travel-agency-platform'); ?></p>
        <h1 class="tap-reg-title"><?php echo esc_html($tap_reg_title); ?></h1>
        <p class="tap-reg-subtitle"><?php esc_html_e('Descubrí y reservá experiencias como viajero, o publicá tus servicios como agencia.', 'travel-agency-platform'); ?></p>
        <?php if (!$tap_logged_user): ?>
        <ul class="tap-reg-trust" aria-label="<?php esc_attr_e('Ventajas del registro', 'travel-agency-platform'); ?>">
            <li><?php esc_html_e('Registro gratuito', 'travel-agency-platform'); ?></li>
            <li><?php esc_html_e('Sin tarjeta de crédito', 'travel-agency-platform'); ?></li>
            <li><?php esc_html_e('Atención en español', 'travel-agency-platform'); ?></li>
        </ul>
        <?php endif; ?>
    </div>
</section>

<?php if ($tap_logged_user) : ?>
<div class="tap-container tap-reg-wrap">
    <div class="tap-reg-loggedin">
        <span class="tap-reg-loggedin-icon" aria-hidden="true">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
        </span>
        <h2><?php esc_html_e('Ya tenés una cuenta iniciada', 'travel-agency-platform'); ?></h2>
        <p><?php printf(/* translators: %s: user display name */ esc_html__('Estás conectado como %s. Podés gestionar tus reservas y tu perfil desde tu panel.', 'travel-agency-platform'), '<strong>' . esc_html($tap_logged_user->display_name) . '</strong>'); ?></p>
        <div class="tap-reg-loggedin-actions">
            <a class="tap-btn tap-btn-primary" href="<?php echo esc_url(home_url('/mi-cuenta/')); ?>"><?php esc_html_e('Ir a mi cuenta', 'travel-agency-platform'); ?></a>
            <a class="tap-btn tap-btn-outline" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>"><?php esc_html_e('Cerrar sesión', 'travel-agency-platform'); ?></a>
        </div>
    </div>
</div>
<?php else : ?>

<div class="tap-container tap-reg-wrap">
    <?php if ($tap_invite_user): ?>
    <div class="tap-reg-invite">
        <strong><?php printf(esc_html__('Te invitó %s', 'travel-agency-platform'), esc_html($tap_invite_user->display_name)); ?></strong>
        <span><?php printf(/* translators: %s: porcentaje de descuento */ esc_html__('Obtén un %s%% de descuento en tu primera reserva al registrarte con su enlace.', 'travel-agency-platform'), esc_html(number_format_i18n(TAP_Customer_Referrals::discount_pct($tap_invite_user_id)))); ?></span>
    </div>
    <?php endif; ?>
    <div class="tap-reg-grid">

        <?php if (get_option('users_can_register')) : ?>
        <article class="tap-reg-card tap-reg-card--traveler">
            <header class="tap-reg-card-head">
                <span class="tap-reg-card-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>
                </span>
                <span class="tap-reg-badge"><?php esc_html_e('Viajero', 'travel-agency-platform'); ?></span>
                <h2><?php esc_html_e('Registrate como viajero', 'travel-agency-platform'); ?></h2>
                <p><?php esc_html_e('Gestioná tus reservas, favoritos y perfil desde un solo lugar.', 'travel-agency-platform'); ?></p>
            </header>

            <div class="tap-reg-perks-wrap">
                <p class="tap-reg-perks-title"><?php esc_html_e('Con tu cuenta podés:', 'travel-agency-platform'); ?></p>
                <ul class="tap-reg-perks">
                    <li>
                        <span class="tap-reg-perk-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></span>
                        <span><?php esc_html_e('Consultá tus reservas, comprobantes y viajes en un solo panel.', 'travel-agency-platform'); ?></span>
                    </li>
                    <li>
                        <span class="tap-reg-perk-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg></span>
                        <span><?php esc_html_e('Guardá tus favoritos y seguí a tus agencias favoritas.', 'travel-agency-platform'); ?></span>
                    </li>
                    <li>
                        <span class="tap-reg-perk-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
                        <span><?php esc_html_e('Creá tu perfil público y compartí tus recomendaciones.', 'travel-agency-platform'); ?></span>
                    </li>
                </ul>
            </div>

            <form name="registerform" id="registerform" class="tap-form" action="<?php echo esc_url(site_url('wp-login.php?action=register', 'login_post')); ?>" method="post">
                <input type="hidden" name="tap_registration_ref" value="<?php echo esc_attr($tap_invite_ref); ?>">
                <div class="tap-hp-field" aria-hidden="true">
                    <label for="tap-hp-register">Website</label>
                    <input type="text" id="tap-hp-register" name="tap_hp_register" tabindex="-1" autocomplete="off">
                </div>
                <div class="tap-input-group">
                    <label for="user_login"><?php esc_html_e('Nombre de usuario o correo electrónico', 'travel-agency-platform'); ?></label>
                    <input type="text" name="user_login" id="user_login" class="tap-input" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="<?php esc_attr_e('tu@email.com o tu usuario', 'travel-agency-platform'); ?>" required value="<?php echo esc_attr(sanitize_email(wp_unslash($_GET['email'] ?? ''))); ?>">
                </div>
                <div class="tap-input-group">
                    <label for="user_email"><?php esc_html_e('Correo electrónico', 'travel-agency-platform'); ?></label>
                    <input type="email" name="user_email" id="user_email" class="tap-input" autocomplete="email" placeholder="tu@email.com" required value="<?php echo esc_attr(sanitize_email(wp_unslash($_GET['email'] ?? ''))); ?>">
                </div>
                <?php if (!empty($_GET['booking'])): ?>
                    <input type="hidden" name="tap_claim_booking" value="<?php echo esc_attr(sanitize_text_field(wp_unslash($_GET['booking']))); ?>">
                <?php endif; ?>
                <p class="tap-reg-submit">
                    <button type="submit" name="wp-submit" id="wp-submit" class="tap-btn tap-btn-primary tap-btn-lg tap-btn-block"><?php esc_html_e('Crear cuenta', 'travel-agency-platform'); ?></button>
                </p>
                <p class="tap-reg-hint"><?php esc_html_e('Te enviaremos un correo para crear tu contraseña y activar tu cuenta.', 'travel-agency-platform'); ?></p>
                <p class="tap-reg-login-link">
                    <?php
                    /* translators: %s: URL de login */
                    printf(esc_html__('¿Ya tenés cuenta? %s', 'travel-agency-platform'), '<a href="' . esc_url(wp_login_url()) . '">' . esc_html__('Iniciá sesión', 'travel-agency-platform') . '</a>');
                    ?>
                </p>
                <?php do_action('register_form'); ?>
            </form>
        </article>
        <?php endif; ?>

        <article class="tap-reg-card tap-reg-card--agency">
            <header class="tap-reg-card-head">
                <span class="tap-reg-card-icon tap-reg-card-icon--agency" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                </span>
                <span class="tap-reg-badge tap-reg-badge-secondary"><?php esc_html_e('Agencia', 'travel-agency-platform'); ?></span>
                <h2><?php esc_html_e('Registra tu agencia', 'travel-agency-platform'); ?></h2>
                <p><?php esc_html_e('Publicá tus alojamientos y tours, y recibí reservas de miles de viajeros.', 'travel-agency-platform'); ?></p>
            </header>
            <?php echo do_shortcode('[tap_agency_register]'); ?>
        </article>

    </div>
    <p class="tap-reg-legal">
        <?php
        printf(
            /* translators: 1: terms link, 2: privacy link */
            esc_html__('Al crear tu cuenta aceptás nuestros %1$s y el %2$s.', 'travel-agency-platform'),
            '<a href="' . esc_url(home_url('/terminos-y-condiciones/')) . '">' . esc_html__('Términos y condiciones', 'travel-agency-platform') . '</a>',
            '<a href="' . esc_url(class_exists('TAP_Privacy') ? TAP_Privacy::policy_url() : home_url('/aviso-de-privacidad/')) . '">' . esc_html__('Aviso de Privacidad', 'travel-agency-platform') . '</a>'
        );
        ?>
    </p>
</div>
<?php endif; ?>

<?php get_footer(); ?>
