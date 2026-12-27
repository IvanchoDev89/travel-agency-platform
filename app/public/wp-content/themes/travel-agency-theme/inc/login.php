<?php
/**
 * Branded wp-login.php: a split-screen screen with a Pexels video background
 * and the site branding, aligned with the public theme tokens.
 *
 * Everything is opt-in through the Customizer ("Login (Acceso)" section) and
 * degrades to the stock WordPress login when disabled or on the interim modal.
 */
defined('ABSPATH') || exit;

/**
 * Whether the branded login should render. Disabled via the Customizer, and
 * never applied to the interim-login modal (it is a small popup).
 */
function tap_login_is_branded() {
    if (empty(get_theme_mod('tap_login_enabled', true))) {
        return false;
    }
    if (!empty($GLOBALS['interim_login'])) {
        return false;
    }
    return true;
}

/**
 * Resolve the login background. The dedicated login settings fall back to the
 * landing hero, so enabling the screen reuses the Costa Rica video out of the box.
 *
 * @return array{url:string,poster:string}
 */
function tap_login_media() {
    $url = tap_media_url((string) get_theme_mod('tap_login_video_url', ''));
    if ('' === $url) {
        $url = tap_media_url((string) get_theme_mod('tap_hero_video_url', ''));
    }
    $poster = tap_media_url((string) get_theme_mod('tap_login_video_poster', ''));
    if ('' === $poster) {
        $poster = tap_media_url((string) get_theme_mod('tap_hero_video_poster', ''));
    }
    $show_video = !empty(get_theme_mod('tap_login_show_video', true)) && '' !== $url;

    return [
        'url'    => $show_video ? $url : '',
        'poster' => $poster,
    ];
}

/** Logo for the form heading: dedicated setting, else the site logo. */
function tap_login_logo_url() {
    $id = (int) get_theme_mod('tap_login_brand_logo', 0);
    if (!$id) {
        $id = (int) get_theme_mod('custom_logo', 0);
    }
    return $id ? tap_media_url(wp_get_attachment_image_url($id, 'medium')) : '';
}

/** Enqueue the login stylesheet/script (after core's `login` styles). */
function tap_login_assets() {
    if (!tap_login_is_branded()) {
        return;
    }
    $plugin = content_url('/plugins/travel-agency-platform/');
    $theme  = get_template_directory_uri();

    wp_enqueue_style('tap-tokens', $plugin . 'assets/css/tokens.css', [], TAT_VERSION);
    wp_enqueue_style('tap-login', $theme . '/assets/css/login.css', ['login', 'tap-tokens'], TAT_VERSION);
    // Head, not footer: the theme class must be applied before first paint
    // (avoids a light flash when the visitor already prefers dark mode).
    wp_enqueue_script('tap-login', $theme . '/assets/js/login.js', [], TAT_VERSION, false);

    $media = tap_login_media();
    wp_localize_script('tap-login', 'tapLogin', [
        'hasVideo'   => '' !== $media['url'],
        'submitting' => __('Ingresando…', 'travel-agency-platform'),
        'capsLock'   => __('Bloq Mayús activado', 'travel-agency-platform'),
        'themeLight' => __('Cambiar a tema claro', 'travel-agency-platform'),
        'themeDark'  => __('Cambiar a tema oscuro', 'travel-agency-platform'),
    ]);
}
add_action('login_enqueue_scripts', 'tap_login_assets');

/** Print the video/branding layer right after <body> (before #login). */
function tap_login_render_media() {
    if (!tap_login_is_branded()) {
        return;
    }

    $media    = tap_login_media();
    $opacity  = (float) get_theme_mod('tap_login_overlay_opacity', 0.45);
    $opacity  = max(0, min(0.85, $opacity));
    $eyebrow  = (string) get_theme_mod('tap_login_eyebrow', __('Costa Rica, de verdad', 'travel-agency-platform'));
    $title    = (string) get_theme_mod('tap_login_title', __('Bienvenido de vuelta', 'travel-agency-platform'));
    $subtitle = (string) get_theme_mod('tap_login_subtitle', __('Ingresá para gestionar tus reservas, favoritos y tu próxima aventura.', 'travel-agency-platform'));

    $style = '--tap-login-scrim-opacity:' . $opacity . ';';
    if ('' !== $media['poster']) {
        $style .= '--tap-login-poster:url(' . esc_url($media['poster']) . ');';
    }
    ?>
    <div class="tap-login-media" style="<?php echo esc_attr($style); ?>" aria-hidden="true">
        <?php if ('' !== $media['url']) : ?>
            <video class="tap-login-video" muted loop playsinline preload="none"
                <?php if ('' !== $media['poster']) : ?>poster="<?php echo esc_url($media['poster']); ?>"<?php endif; ?>>
                <?php /* No autoplay attribute: login.js calls play() only on desktop; on mobile this avoids downloading the video at all. */ ?>
                <source src="<?php echo esc_url($media['url']); ?>" type="video/mp4">
            </video>
        <?php endif; ?>
        <span class="tap-login-scrim"></span>
        <div class="tap-login-brand">
            <?php if ('' !== $eyebrow) : ?><p class="tap-login-eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
            <?php if ('' !== $title) : ?><h2 class="tap-login-title"><?php echo esc_html($title); ?></h2><?php endif; ?>
            <?php if ('' !== $subtitle) : ?><p class="tap-login-tagline"><?php echo esc_html($subtitle); ?></p><?php endif; ?>
        </div>
    </div>
    <?php
}
add_action('login_header', 'tap_login_render_media');

/**
 * Friendlier login errors in Spanish, with a direct password-reset link.
 * WP core messages are terse and mixed-language on this site. This also
 * runs when the branded screen is disabled: the generic wording stops
 * WordPress from revealing whether a username exists.
 */
function tap_login_errors($errors) {
    if (!is_string($errors) || '' === $errors) {
        return $errors;
    }
    $lower = function_exists('mb_strtolower') ? mb_strtolower($errors) : strtolower($errors);
    $is_credentials_error = false !== strpos($lower, 'incorrect')
        || false !== strpos($lower, 'contraseña')
        || false !== strpos($lower, 'password')
        || false !== strpos($lower, 'usuario')
        || false !== strpos($lower, 'username');
    if (!$is_credentials_error) {
        return $errors;
    }
    return '<strong>' . esc_html__('No pudimos iniciar sesión.', 'travel-agency-platform') . '</strong> '
        . esc_html__('Revisa tu usuario y contraseña. Si olvidaste la contraseña, restablécela aquí:', 'travel-agency-platform')
        . ' <a href="' . esc_url(wp_lostpassword_url()) . '">' . esc_html__('Restablecer contraseña', 'travel-agency-platform') . '</a>';
}
add_filter('login_errors', 'tap_login_errors');

/**
 * Extra links inside the login form: agency registration and help center.
 * Only rendered when the corresponding pages exist.
 */
function tap_login_form_footer() {
    if (!tap_login_is_branded()) {
        return;
    }
    $register = get_page_by_path('register');
    $support  = get_page_by_path('centro-de-soporte');
    if (!$register && !$support) {
        return;
    }
    echo '<div class="tap-login-extra">';
    if ($register) {
        echo '<p class="tap-login-extra-register">'
            . esc_html__('¿Tienes una agencia?', 'travel-agency-platform')
            . ' <a href="' . esc_url(get_permalink($register)) . '">' . esc_html__('Regístrate aquí', 'travel-agency-platform') . '</a>'
            . '</p>';
    }
    if ($support) {
        echo '<p class="tap-login-extra-help"><a href="' . esc_url(get_permalink($support)) . '">'
            . esc_html__('Centro de soporte', 'travel-agency-platform') . '</a></p>';
    }
    echo '</div>';
}
add_action('login_form', 'tap_login_form_footer');

/** Point the header logo to the site home instead of wordpress.org. */
add_filter('login_headerurl', function ($url) {
    return tap_login_is_branded() ? home_url('/') : $url;
});

/** Show the site logo (or name) as the header link text. */
add_filter('login_headertext', function ($text) {
    if (!tap_login_is_branded()) {
        return $text;
    }
    $logo = tap_login_logo_url();
    if ('' !== $logo) {
        return '<img class="tap-login-logo-img" src="' . esc_url($logo) . '" alt="' . esc_attr(get_bloginfo('name')) . '">';
    }
    return esc_html(get_bloginfo('name'));
});

/** Theme (light/dark) toggle, bottom of the login screen. */
function tap_login_render_theme_toggle() {
    if (!tap_login_is_branded()) {
        return;
    }
    ?>
    <button type="button" class="tap-login-theme-toggle" aria-pressed="false"
        aria-label="<?php esc_attr_e('Cambiar a tema oscuro', 'travel-agency-platform'); ?>">
        <svg class="tap-login-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        <svg class="tap-login-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
    </button>
    <?php
}
add_action('login_footer', 'tap_login_render_theme_toggle');

/** Tag the body so the stylesheet can switch to the split-screen layout. */
add_filter('login_body_class', function ($classes) {
    if (!tap_login_is_branded()) {
        return $classes;
    }
    $classes[] = 'tap-login-branded';
    $media     = tap_login_media();
    if ('' !== $media['url']) {
        $classes[] = 'tap-login-has-video';
    }
    return $classes;
});
