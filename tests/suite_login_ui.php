<?php
/**
 * suite_login_ui.php — branded login page guards (theme side).
 * FUNCTIONAL: real filters, real render callbacks, real theme mods.
 * Run: wp --path="<site>/app/public" eval-file tests/suite_login_ui.php
 */
require_once __DIR__ . '/bootstrap.php';

$theme = get_template_directory();

/* --- 1) branded login is active ---------------------------------------------- */
tap_t_assert(function_exists('tap_login_is_branded'), 'theme login module is loaded');
tap_t_assert(true === tap_login_is_branded(), 'branded login is enabled by default');
tap_t_assert(is_array(tap_login_media()) && array_key_exists('url', tap_login_media()) && array_key_exists('poster', tap_login_media()), 'login media resolver returns a shaped array');

/* --- 2) friendly Spanish credentials error ----------------------------------- */
$friendly = apply_filters('login_errors', 'Incorrect username or password.');
tap_t_assert(false !== strpos($friendly, 'No pudimos iniciar sesión.'), 'credential error is friendly Spanish');
tap_t_assert(false !== strpos($friendly, 'Restablecer contraseña'), 'credential error links to password reset');
tap_t_assert(false !== strpos($friendly, wp_lostpassword_url()), 'reset link points to the real lost-password URL');

/* --- 3) unrelated errors are left untouched ---------------------------------- */
$other = 'The link you followed has expired.';
tap_t_assert($other === apply_filters('login_errors', $other), 'unrelated login errors are not rewritten');

/* --- 4) extra CTA links render when pages exist ------------------------------- */
ob_start();
tap_login_form_footer();
$extra = ob_get_clean();
$register = get_page_by_path('register');
$support  = get_page_by_path('centro-de-soporte');
if ($register) {
    tap_t_assert(false !== strpos($extra, 'Regístrate aquí'), 'agency signup CTA rendered');
    tap_t_assert(false !== strpos($extra, esc_url(get_permalink($register))), 'signup CTA points to the real page');
}
if ($support) {
    tap_t_assert(false !== strpos($extra, 'Centro de soporte'), 'help center link rendered');
}
if (!$register && !$support) {
    tap_t_assert('' === $extra, 'no CTA markup when neither page exists');
}

/* --- 5) header/body branding filters ----------------------------------------- */
tap_t_assert(home_url('/') === apply_filters('login_headerurl', 'https://wordpress.org/'), 'login logo links to the site home');
$classes = apply_filters('login_body_class', []);
tap_t_assert(in_array('tap-login-branded', $classes, true), 'login body gets the branded class');

/* --- 6) JS/CSS guards for loading state and focus ----------------------------- */
$js  = (string) file_get_contents($theme . '/assets/js/login.js');
$css = (string) file_get_contents($theme . '/assets/css/login.css');
tap_t_assert(false !== strpos($js, 'user.focus()'), 'username field is focused on load');
tap_t_assert(false !== strpos($js, 'submit.disabled = true'), 'submit is disabled while logging in');
tap_t_assert(false !== strpos($css, '.tap-login-extra'), 'extra CTA has dedicated styling');
tap_t_assert(false !== strpos($css, ':focus-visible'), 'keyboard focus is visible');

/* --- 7) light/dark + mobile guards ------------------------------------------- */
tap_t_assert(false !== strpos($js, "localStorage.getItem('tap-theme')"), 'login honors the site-wide theme preference');
tap_t_assert(false !== strpos($js, 'prefers-color-scheme'), 'login falls back to the system color scheme');
tap_t_assert(false !== strpos($js, 'tap-login-theme-toggle'), 'login wires the theme toggle');
tap_t_assert(false !== strpos($js, 'getModifierState'), 'password field warns about caps lock');
tap_t_assert(false !== strpos($js, "matchMedia('(max-width: 900px)')"), 'background video is skipped on small screens');
$login_tpl = (string) file_get_contents($theme . '/inc/login.php');
tap_t_assert(false === strpos($login_tpl, 'class="tap-login-video" autoplay'), 'login video is not marked autoplay in HTML');
tap_t_assert(false !== strpos($login_tpl, 'class="tap-login-video" muted loop playsinline preload="none"'), 'login video uses preload="none" so mobile never downloads it');
$home_tpl = (string) file_get_contents($theme . '/home.php');
tap_t_assert(false === strpos($home_tpl, 'class="tap-blog-hero-video" autoplay'), 'blog hero video is not marked autoplay in HTML');
tap_t_assert(false !== strpos($home_tpl, 'class="tap-blog-hero-video" muted loop playsinline preload="none"'), 'blog hero video uses preload="none"');
$main_js = (string) file_get_contents($theme . '/assets/js/main.js');
tap_t_assert(false !== strpos($main_js, "querySelector('.tap-blog-hero-video')") && false !== strpos($main_js, 'prefers-reduced-motion: reduce'), 'main.js plays the blog hero video only when allowed');
tap_t_assert(false !== strpos($css, 'html.dark'), 'login stylesheet ships dark mode');
tap_t_assert(false !== strpos($css, '100dvh'), 'login uses dynamic viewport units on mobile');
tap_t_assert(false !== strpos($css, 'font-size: 16px'), 'login inputs use 16px on mobile (no iOS zoom)');
ob_start();
tap_login_render_theme_toggle();
$toggle_html = ob_get_clean();
tap_t_assert(false !== strpos($toggle_html, 'tap-login-theme-toggle') && false !== strpos($toggle_html, 'aria-pressed'), 'theme toggle button renders with state');

tap_t_finish();
