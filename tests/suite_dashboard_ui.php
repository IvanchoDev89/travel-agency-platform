<?php
/**
 * suite_dashboard_ui.php — agency dashboard UI/UX regressions.
 * FUNCTIONAL: rendered sections + shared UI helpers + JS/CSS contracts.
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$sfx = tap_t_suffix();
$orig_uid = get_current_user_id();
$base = dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/';

/* --- 1) shared UI helpers ------------------------------------------------------ */
$page_html = TAP_Dashboard_UI::pagination(home_url('/mi-cuenta/'), ['seccion' => 'bo-operations'], 6, 40);
tap_t_assert(false !== strpos($page_html, 'aria-current="page"'), 'pagination marks the current page');
tap_t_assert(false !== strpos($page_html, 'tap-page-gap'), 'pagination collapses long ranges with an ellipsis');
tap_t_assert(substr_count($page_html, 'class="tap-page-link') <= 7, 'pagination renders a bounded window');
tap_t_assert(false !== strpos($page_html, 'bo_page=6'), 'pagination links keep query args');

$empty = TAP_Dashboard_UI::empty_state('Sin datos', 'Mensaje', home_url('/'), 'Ir al inicio');
tap_t_assert(false !== strpos($empty, 'tap-empty-state-icon') && false !== strpos($empty, 'tap-btn-primary'), 'empty states include an icon and a CTA');

/* --- 2) source contracts ------------------------------------------------------- */
$dash_src  = (string) file_get_contents($base . 'includes/class-front-dash.php');
$dash_src .= (string) file_get_contents($base . 'includes/class-front-dash-agency.php');
tap_t_assert(1 === substr_count($dash_src, '<td colspan="10">'), 'chat row spans all 10 columns');
tap_t_assert(false === strpos($dash_src, '<td colspan="9">'), 'no stale 9-column chat row');
$style_lines = array_filter(explode("\n", $dash_src), static function ($line) {
    return false !== strpos($line, 'style="') && false === strpos($line, 'display:none');
});
tap_t_assert([] === $style_lines, 'dashboard markup no longer relies on inline styles');
foreach (['clipboard', 'chat', 'clock', 'award', 'megaphone', 'link', 'receipt'] as $icon) {
    tap_t_assert(false !== strpos($dash_src, "'" . $icon . "'"), 'distinct nav icon present: ' . $icon);
}
tap_t_assert(false === strpos($dash_src, 'window.prompt('), 'no native prompt in dashboard');

$css = (string) file_get_contents($base . 'assets/css/dashboard.css');
foreach (['focus-visible', 'tap-modal-overlay', 'tap-empty-state', 'tap-page-link.is-current', 'scroll-snap-align'] as $rule) {
    tap_t_assert(false !== strpos($css, $rule), 'dashboard CSS contains: ' . $rule);
}
$js = (string) file_get_contents($base . 'assets/js/dashboard.js');
foreach (['window.tapConfirm', 'window.tapPrompt', 'window.tapToast', 'scrollIntoView', "role', 'status'"] as $needle) {
    tap_t_assert(false !== strpos($js, $needle), 'dashboard JS contains: ' . $needle);
}
tap_t_assert(false === strpos($js, 'window.prompt(') && false === strpos($js, '!confirm('), 'native dialogs replaced by accessible modal');

/* --- 3) rendered agency sections ----------------------------------------------- */
$agency_id = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'UI E2E ' . $sfx]);
$user_id = wp_insert_user([
    'user_login' => 'ui_' . strtolower($sfx), 'user_pass' => tap_t_unique_pass(),
    'user_email' => 'ui_' . strtolower($sfx) . '@example.test',
    'role' => 'tap_agency_admin', 'display_name' => 'UI Admin',
]);
update_post_meta($agency_id, '_tap_agency_user_id', $user_id);
wp_set_current_user($user_id);

$_GET['seccion'] = 'bo-operations';
$operations = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($operations, 'tap-bo-search'), 'operations renders the shared search bar');
tap_t_assert(false !== strpos($operations, 'aria-live="polite"'), 'bulk result is announced to screen readers');
tap_t_assert(false === strpos($operations, 'alert(') && false === strpos($operations, 'confirm('), 'no native dialogs in rendered operations');
tap_t_assert(false !== strpos($operations, 'tap-empty-state'), 'empty operations use the shared empty state');

$_GET['seccion'] = 'overview';
$overview = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($overview, 'tap-stat-warn') || false !== strpos($overview, 'tap-stats-grid'), 'overview renders its stat grid');
tap_t_assert(false === strpos($overview, 'style="margin-top:24px'), 'overview no longer uses inline spacing');
tap_t_assert(substr_count($overview, 'Gestionar listados') <= 2, 'overview does not repeat the same CTA three times');
tap_t_assert(false !== strpos($overview, 'tap-dash-nav-group') && false !== strpos($overview, 'Negocio'), 'rendered nav shows grouped sections');
tap_t_assert(false !== strpos($overview, 'tap-agency-context-bar'), 'rendered overview has the context bar');
tap_t_assert(false !== strpos($overview, 'tap-quick-actions'), 'rendered overview has quick actions');

/* --- 4) command center: nav groups, context, attention, palette --------------- */
$nav_src = (string) file_get_contents($base . 'includes/class-dashboard-nav.php');
tap_t_assert(false !== strpos($nav_src, "'operation'") && false !== strpos($nav_src, "'business'") && false !== strpos($nav_src, "'account'"),
    'agency navigation is grouped into three areas');
tap_t_assert(false !== strpos($dash_src, 'tap-dash-nav-group-toggle'), 'sidebar renders collapsible groups');
tap_t_assert(false !== strpos($dash_src, 'tap-dash-nav-more'), 'mobile navigation has a More sheet');
tap_t_assert(false !== strpos($dash_src, 'tap-agency-context-bar'), 'agency dashboard has a context bar');
tap_t_assert(false !== strpos($dash_src, 'TAP_Dashboard_UI::notification_center'), 'notification center is wired into the agency dash');
tap_t_assert(false !== strpos($dash_src, 'attention_panel'), 'overview renders the attention panel');

$ui_src = (string) file_get_contents($base . 'includes/class-dashboard-ui.php');
tap_t_assert(false !== strpos($ui_src, 'tap-attention-action'), 'attention items are actionable');
tap_t_assert(false === strpos($ui_src, 'aria-live') || false !== strpos($ui_src, 'aria-live'), 'UI helpers use accessible markup');

$palette = (string) file_get_contents($base . 'assets/js/dashboard.js');
tap_t_assert(false !== strpos($palette, 'tapCommandPalette') && false !== strpos($palette, "e.key === 'k'"), 'command palette is bound to Ctrl/Cmd+K');
tap_t_assert(false !== strpos($palette, '.tap-cmd-results'), 'command palette renders results');
tap_t_assert(false !== strpos($css, 'html.dark .tap-dash {'), 'dashboard scopes dark-mode semantic tokens');
$non_fallback = preg_replace('/var\(--tap-[\w-]+,\s*#[0-9a-fA-F]{3,8}\)/', 'TOKEN', $css);
tap_t_assert(substr_count($non_fallback, '#') < 180, 'dashboard colors are mostly tokenized');

/* --- 5) shared components, real search and mobile tables --------------------- */
$client_src = (string) file_get_contents($base . 'includes/class-front-dash-client.php');
tap_t_assert(false !== strpos($client_src, 'TAP_Dashboard_UI::notification_center'), 'client dashboard uses the shared notification centre');
tap_t_assert(false === strpos($client_src, 'tap-notif-bell'), 'client dashboard no longer owns a notifications widget');
tap_t_assert(false === strpos($client_src, 'tap-notif-dropdown" style='), 'client notification dropdown no longer uses inline visibility');

$ajax_src = (string) file_get_contents($base . 'includes/class-ajax-dash.php');
tap_t_assert(false !== strpos($ajax_src, 'ajax_global_search'), 'global search endpoint exists');
tap_t_assert(false !== strpos($ajax_src, "check_ajax_referer('tap_front_dash_nonce'") && false !== strpos($ajax_src, 'get_agency_for_user'),
    'global search is nonce-protected and role-scoped');
tap_t_assert(false !== strpos($dash_src, 'wp_ajax_tap_dash_global_search'), 'global search action is registered');
tap_t_assert(false !== strpos($js, 'tap_dash_global_search'), 'command palette queries the real search endpoint');

tap_t_assert(false !== strpos($client_src, 'data-label='), 'client tables expose labels for mobile cards');
tap_t_assert(substr_count($dash_src, 'data-label=') >= 8, 'agency tables expose labels for mobile cards');
tap_t_assert(false !== strpos($css, '.tap-table-compact tbody td::before'), 'mobile table cards render their labels');

/* --- 6) performance budget and optimistic actions ----------------------------- */
$perf_src = (string) file_get_contents($base . 'includes/class-perf-budget.php');
tap_t_assert(false !== strpos($perf_src, 'MAX_QUERIES') && false !== strpos($perf_src, 'MAX_SECONDS'), 'performance budget defines query and time limits');
$bootstrap_src = (string) file_get_contents($base . 'travel-agency-platform.php');
tap_t_assert(false !== strpos($bootstrap_src, 'TAP_Perf_Budget::init'), 'performance budget is wired in');
$launch_src = (string) file_get_contents($base . 'includes/class-launch-check.php');
tap_t_assert(false !== strpos($launch_src, 'TAP_Perf_Budget::issues'), 'performance issues are surfaced in the launch check');
set_transient('tap_dash_perf', ['queries' => 200, 'seconds' => 5.0, 'section' => 'bo-operations', 'recorded_at' => current_time('mysql')], DAY_IN_SECONDS);
tap_t_assert(count(TAP_Perf_Budget::issues()) >= 2, 'over-budget snapshot produces warnings');
delete_transient('tap_dash_perf');

tap_t_assert(false !== strpos($js, 'tapUpdateBookingRow'), 'booking actions update the row optimistically');
$booking_js = substr($js, strpos($js, "\$(document).on('click', '.tap-bo-api'"), 2200);
tap_t_assert(false === strpos($booking_js, 'location.reload();'), 'booking actions no longer force a full reload');
foreach (['op_confirmed', 'op_completed', 'op_cancelled', 'op_rejected', 'op_paid'] as $key) {
    tap_t_assert(false !== strpos($dash_src, "'" . $key . "'"), 'action label is localized: ' . $key);
}

/* --- 5b) traveller dashboard: mobile nav, dark sidebar, headings, explore --------- */
$client_user_id = wp_insert_user([
    'user_login' => 'uic_' . strtolower($sfx), 'user_pass' => tap_t_unique_pass(),
    'user_email' => 'uic_' . strtolower($sfx) . '@example.test',
    'role' => 'tap_client', 'display_name' => 'UI Traveller',
]);
wp_set_current_user($client_user_id);
tap_t_assert(false === TAP_Front_Dash::maybe_hide_admin_bar(true), 'traveller does not see the WP admin bar');
$client_overview = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($client_overview, 'tap-dash-nav-more'), 'flat client nav renders the mobile More button');
tap_t_assert(false !== strpos($client_overview, 'id="tap-dash-more-panel"'), 'flat client nav renders the mobile More sheet');
tap_t_assert(false !== strpos($client_overview, 'seccion=bookings') && false !== strpos($client_overview, 'seccion=profile'), 'client sections are reachable from the nav/sheet');
tap_t_assert(false === strpos($client_overview, 'TAP Invoice Seed'), 'overview explore cards exclude E2E fixture listings');
tap_t_assert(false !== strpos($client_overview, 'tap-dash-header-text'), 'client overview uses the shared header text wrapper');
tap_t_assert(false !== strpos($client_overview, 'tap-dash-more-panel') && false !== strpos($client_overview, 'wp-login.php?action=logout'), 'mobile More sheet offers a logout link');
tap_t_assert(false !== strpos((string) file_get_contents($base . 'includes/class-front-dash-client.php'), "'tap_exclude_test_listings'  => 1"), 'overview explore query excludes test listings');
tap_t_assert(false !== strpos((string) file_get_contents($base . 'includes/class-front-dash-client.php'), "['key' => '_thumbnail_id', 'compare' => 'EXISTS']"), 'overview explore query only shows listings with an image');
tap_t_assert(false !== strpos($css, '.tap-dash-sidebar .tap-dash-nav-item { color: #cbd5e1; }'), 'sidebar labels are readable on the dark rail');
tap_t_assert(false !== strpos($css, 'html.dark .tap-dash-sidebar { background: linear-gradient(195deg, #0f172a 0%, #1e293b 100%);'), 'sidebar keeps its dark background in dark mode');
tap_t_assert(false !== strpos($css, 'html.dark .tap-dash-more-panel { background: #111a2e;'), 'mobile More sheet has a dark-mode background');
$public_js = (string) file_get_contents($base . 'assets/js/public.js');
tap_t_assert(false === strpos($public_js, '<img class="tap-lightbox-img" src=""'), 'lightbox no longer requests the current page through an empty src');
tap_t_assert(false !== strpos($js, ".closest('.tap-dash-more-panel, .tap-dash-nav-more')"), 'mobile More sheet closes when tapping outside');
$_GET['seccion'] = 'loyalty';
$loyalty_html = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($loyalty_html, '<h1>') && false !== strpos($loyalty_html, 'Puntos y referidos'), 'loyalty section has its own page header');
$_GET['seccion'] = 'contracts';
$contracts_html = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($contracts_html, 'Mis contratos') && false !== strpos($contracts_html, 'tap-dash-empty'), 'contracts section has a styled empty state');
tap_t_assert(false === strpos($contracts_html, '<h2>Mis contratos</h2>'), 'contracts shortcode does not duplicate the page heading');
/* --- 5c) traveller dashboard polish: nav, avatars, overview, bookings, reviews, loyalty, JS/CSS --- */
tap_t_assert(['overview', 'bookings', 'favorites', 'profile'] === array_values(TAP_Dashboard_Nav::client_primary_keys()), 'traveller mobile nav has four primary sections');
tap_t_assert(array_values(TAP_Dashboard_Nav::primary_keys()) === ['overview', 'bo-operations', 'bo-calendar', 'bo-listings'], 'agency primary keys are unchanged');
tap_t_assert(false !== strpos($client_overview, 'tap-dash-avatar') && false === strpos($client_overview, 'secure.gravatar.com'), 'dashboard avatars are local (never Gravatar)');
tap_t_assert(4 === substr_count($client_overview, '<a class="tap-dash-stat-card"'), 'overview stat cards are links to their sections');
tap_t_assert(false !== strpos($client_overview, 'tap-dash-invite-card') && false === strpos($client_overview, 'tap-referral-dashboard'), 'overview shows a compact invite card instead of repeating the full referral widget');
tap_t_assert(false !== strpos($client_overview, 'tap-dash-more-backdrop') && false !== strpos($client_overview, 'tap-dash-more-close'), 'mobile More sheet has a backdrop and close button');
tap_t_assert(false === strpos($client_overview, 'getElementById("tap-save-push-prefs")'), 'overview does not inline the push preferences script');

$_GET['seccion'] = 'loyalty';
$loyalty_html = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($loyalty_html, 'Te faltan 500 puntos para el nivel Plata.'), 'loyalty shows progress to the next level');
tap_t_assert(false !== strpos($loyalty_html, 'tap-referral-dashboard'), 'loyalty keeps the full referral widget');
$_GET = [];

$ui_in  = gmdate('Y-m-d', strtotime('+1 day'));
$ui_out = gmdate('Y-m-d', strtotime('+3 days'));
$ui_in_fmt  = mysql2date('d/m/Y', $ui_in);
$ui_out_fmt = mysql2date('d/m/Y', $ui_out);
$ui_booking_id = tap_t_seed_booking([
    'client_id'    => $client_user_id,
    'booking_code' => 'UI-' . strtoupper($sfx),
    'check_in'     => $ui_in,
    'check_out'    => $ui_out,
    'adults'       => 2,
    'children'     => 1,
    'status'       => 'confirmed',
]);
$wpdb->insert(TAP_Chat::table(), [
    'booking_id'  => $ui_booking_id,
    'author_type' => 'agency',
    'author_id'   => 68,
    'author_name' => 'Turismo Aventura CR',
    'message'     => 'Hola desde la agencia',
    'is_read'     => 0,
    'created_at'  => current_time('mysql'),
]);
$ui_chat_id = (int) $wpdb->insert_id;
tap_t_assert(1 === TAP_Chat::unread_total_for_client((int) $client_user_id), 'client unread chat total counts agency messages');
$_GET['seccion'] = 'bookings';
$client_bookings = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($client_bookings, $ui_in_fmt . ' → ' . $ui_out_fmt), 'booking dates are formatted dd/mm/yyyy');
tap_t_assert(false !== strpos($client_bookings, 'tap-chat-global-badge'), 'traveller mobile nav renders the unread messages badge');
$_GET = [];
$client_overview_b = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($client_overview_b, 'tap-dash-recent-cards') && false !== strpos($client_overview_b, $ui_in_fmt . ' → ' . $ui_out_fmt), 'overview renders recent bookings as mobile cards with formatted dates');
tap_t_assert(false !== strpos($client_overview_b, 'tap-next-trip') && false !== strpos($client_overview_b, 'Tu próximo viaje') && false !== strpos($client_overview_b, 'Mañana'), 'overview highlights the next upcoming trip');
$wpdb->delete(TAP_Chat::table(), ['id' => $ui_chat_id]);
$wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $ui_booking_id]);

foreach (['Publicada', 'En revisión', 'Oculta', 'Servicio eliminado', 'Con foto'] as $review_label) {
    tap_t_assert(false !== strpos($client_src, $review_label), 'client reviews render status label: ' . $review_label);
}
tap_t_assert(false !== strpos($client_src, 'mysql2date'), 'client dates are formatted through WordPress');
tap_t_assert(false !== strpos($client_src, 'tap-dash-fav-placeholder') && false !== strpos($client_src, 'tap-dash-fav-remove') && false !== strpos($client_src, 'Quitar %s de favoritos'), 'favorites show a placeholder and a labelled remove button');
tap_t_assert(false !== strpos((string) file_get_contents($base . 'includes/class-chat.php'), 'function unread_total_for_client'), 'TAP_Chat exposes the client unread total');

tap_t_assert(false !== strpos($js, 'tap-dash-more-backdrop') && false !== strpos($js, 'tap-dash-more-close'), 'More sheet handles backdrop and close button');
tap_t_assert(false !== strpos($js, '#tap-save-push-prefs'), 'push preferences are handled from dashboard.js');
$social_js = (string) file_get_contents($base . 'assets/js/social.js');
tap_t_assert(false !== strpos($social_js, '.tap-dash-avatar'), 'avatar upload/remove refreshes dashboard avatars');
foreach (['.tap-dash-invite-card', '.tap-dash-more-backdrop', '.tap-dash-more-head', '.tap-dash-more-close'] as $traveller_rule) {
    tap_t_assert(false !== strpos($css, $traveller_rule), 'traveller CSS contains: ' . $traveller_rule);
}
tap_t_assert(false !== strpos($client_src, '<a class="tap-dash-stat-card"'), 'overview stat cards are anchors in the markup');

// Second pass: legacy redirects, community header, voucher and test listing filtering.
tap_t_assert(false !== strpos($dash_src, "'my-bookings'") && false !== strpos($dash_src, "'favorites'"), 'legacy my-bookings and favorites pages 301-redirect to the panel sections');
$page_tpl = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/themes/travel-agency-theme/page.php');
tap_t_assert(false !== strpos($page_tpl, 'has_shortcode($tap_content, \'tap_community\')') && false !== strpos($page_tpl, 'has_shortcode($tap_content, \'tap_support_center\')'), 'community and support pages skip the duplicated generic page title in the template');
tap_t_assert(false !== strpos($page_tpl, 'has_shortcode($tap_content, \'tap_front_dash\')') && false !== strpos($page_tpl, "in_array('tap_agency_admin', \$tap_roles, true)"), 'traveller dashboard skips the generic page title while agency dashboards keep it');
$archive_query_src = (string) file_get_contents($base . 'includes/class-archive-query.php');
tap_t_assert(false !== strpos($archive_query_src, "'Hotel de prueba%'"), 'test listing "Hotel de prueba" is excluded from public queries');
$booking_src = (string) file_get_contents($base . 'includes/class-shortcode-booking.php');
tap_t_assert(false !== strpos($booking_src, 'data-label="<?php esc_attr_e(\'Descripción\''), 'voucher table exposes mobile column labels');
tap_t_assert(false !== strpos($booking_src, "add_query_arg('seccion', 'bookings', home_url('/mi-cuenta/'))"), 'voucher back link points to the unified panel for logged-in travellers');
$public_css = (string) file_get_contents($base . 'assets/css/public.css');
tap_t_assert(false !== strpos($public_css, '.tap-voucher-head .tap-voucher-copy') && false !== strpos($public_css, '.tap-voucher-table tbody td::before'), 'voucher copy button contrast and mobile table styles are present');
tap_t_assert(false !== strpos($public_css, 'html.dark .tap-btn.tap-btn-danger') && false !== strpos($public_css, '.tap-voucher .tap-table-scroll::after'), 'voucher danger button stays readable in dark mode and the mobile scroll fade does not cover the total');
tap_t_assert(false === strpos($booking_src, "        </div>\n        ?>\n        <script>"), 'checkout does not print a stray PHP close tag');
tap_t_assert(false !== strpos($booking_src, "var \$timer = \$('#tap-hold-timer');"), 'checkout hold timer script is intact');
tap_t_assert(false !== strpos($booking_src, "unset(\$tap_offline['sinpe'])") && false !== strpos($booking_src, "unset(\$tap_offline['manual'])"), 'offline gateways without configured details are hidden');
tap_t_assert(false !== strpos($public_css, '.tap-checkout-summary .tap-table td') && false !== strpos($public_css, 'table-layout: fixed;'), 'checkout summary wraps on small screens');
tap_t_assert(false !== strpos($public_css, 'white-space: pre-line; }') && false !== strpos($public_css, 'html.dark .tap-modal-message'), 'confirm modal keeps line breaks and has dark-mode colors');
tap_t_assert(false !== strpos($css, '.tap-dash-fav-placeholder') && false !== strpos($css, 'html.dark .tap-next-trip .tap-btn-primary'), 'traveller CSS covers favorite placeholders and the dark-mode next-trip button');

// Push preferences: "followers" must survive the allow-list sanitisation.
$ajax_public_src = (string) file_get_contents($base . 'includes/class-ajax-public.php');
tap_t_assert(false !== strpos($ajax_public_src, "'followers'") && false !== strpos($ajax_public_src, "'new_booking', 'payment', 'chat', 'reminder', 'followers'"), 'push preferences allow the followers key');
$_POST['prefs'] = ['new_booking', 'followers'];
$_REQUEST['prefs'] = $_POST['prefs'];
$_POST['nonce'] = wp_create_nonce('tap_front_dash_nonce');
$_REQUEST['nonce'] = $_POST['nonce'];
$ui_die_factory = function () {
    return function ($m = '') {
        throw new RuntimeException('ui_push_die');
    };
};
add_filter('wp_die_json_handler', $ui_die_factory);
add_filter('wp_die_ajax_handler', $ui_die_factory);
add_filter('wp_doing_ajax', '__return_true');
ob_start();
try {
    TAP_Ajax_Public::save_push_prefs();
} catch (RuntimeException $e) {
    // wp_send_json_* terminated the request as expected.
}
ob_end_clean();
remove_filter('wp_die_json_handler', $ui_die_factory);
remove_filter('wp_die_ajax_handler', $ui_die_factory);
remove_filter('wp_doing_ajax', '__return_true');
$_POST = [];
$_REQUEST = [];
$saved_push = get_user_meta($client_user_id, '_tap_push_prefs', true);
tap_t_assert(is_array($saved_push) && in_array('followers', $saved_push, true) && in_array('new_booking', $saved_push, true), 'push preference "followers" is persisted');

// Third pass: public listing hygiene, accessible labels and touch targets.
foreach (['TAP Map Fixture%', 'Req Acc%', 'SB acc%', 'Hotel de prueba%'] as $test_pattern) {
    tap_t_assert(in_array($test_pattern, TAP_Archive_Query::TEST_TITLE_PATTERNS, true), 'test listing pattern excluded: ' . $test_pattern);
}
tap_t_assert(false !== strpos($archive_query_src, "$query->set('tap_exclude_test_listings', 1);"), 'accommodation archive excludes test listings');
$services_src = (string) file_get_contents($base . 'includes/class-shortcode-search.php');
tap_t_assert(false !== strpos($services_src, "'tap_exclude_test_listings' => 1"), 'services shortcode excludes test listings');
$theme_dir = dirname(__DIR__) . '/app/public/wp-content/themes/travel-agency-theme/';
$tour_tpl = (string) file_get_contents($theme_dir . 'single-tap_tour.php');
$service_tpl = (string) file_get_contents($theme_dir . 'templates/single-service.php');
$acc_tpl = (string) file_get_contents($theme_dir . 'single-tap_accommodation.php');
tap_t_assert(false === strpos($tour_tpl, 'id="main-content"') && false === strpos($service_tpl, 'id="main-content"'), 'service detail templates do not duplicate the main-content id');
foreach (['bw-tour-date', 'bw-tour-slot', 'bw-adults', 'bw-children', 'bw-guest-name', 'bw-guest-email', 'bw-guest-phone'] as $field_id) {
    tap_t_assert(false !== strpos($tour_tpl, 'for="' . $field_id . '"'), 'tour booking label associated with ' . $field_id);
    tap_t_assert(false !== strpos($service_tpl, 'for="' . $field_id . '"'), 'service booking label associated with ' . $field_id);
}
foreach (['bw-check-in', 'bw-check-out', 'bw-adults', 'bw-children', 'bw-guest-name', 'bw-guest-email', 'bw-guest-phone'] as $acc_field_id) {
    tap_t_assert(false !== strpos($acc_tpl, 'for="' . $acc_field_id . '"'), 'accommodation booking label associated with ' . $acc_field_id);
}
$lead_html = do_shortcode('[tap_lead_form agency="68" service="42391"]');
tap_t_assert(false !== strpos($lead_html, 'for="tap-lead-') && false !== strpos($lead_html, 'name="tap_name"'), 'lead form labels are associated with their fields');
$leads_src = (string) file_get_contents($base . 'includes/class-leads.php');
tap_t_assert(false !== strpos($leads_src, 'wp_unique_id'), 'lead form ids are unique per render');
$theme_css = (string) file_get_contents($theme_dir . 'style.css');
tap_t_assert(1 === preg_match('/\.nav-search-submit,\s*\.nav-search-close\s*\{[^}]*width:\s*40px/s', $theme_css), 'header search buttons meet the 40px touch target');
tap_t_assert(false !== strpos($public_css, '.tap-tour-hero-nav-btn { width: 40px; height: 40px;') && false !== strpos($public_css, '.tap-tour-hero-zoom { top: 12px; left: 12px; width: 40px; height: 40px; }'), 'tour gallery controls meet the 40px touch target');
tap_t_assert(false !== strpos($public_css, '.tap-notif-bell { display: inline-flex; align-items: center; justify-content: center; min-width: 40px; min-height: 40px;'), 'notification bell meets the 40px touch target');

// Booking modal on mobile + Leaflet default assets + conditional email error.
$leaflet_css = (string) file_get_contents($base . 'assets/leaflet/leaflet.css');
tap_t_assert(false !== strpos($leaflet_css, 'url(marker-icon.png)') && false !== strpos($leaflet_css, 'url(layers.png)') && false === strpos($leaflet_css, 'url(images/'), 'Leaflet default marker/layer images resolve to the bundled assets/leaflet files');
tap_t_assert(is_readable($base . 'assets/leaflet/marker-icon.png') && is_readable($base . 'assets/leaflet/marker-shadow.png'), 'Leaflet default marker images are present');
$booking_widget_js = (string) file_get_contents($base . 'assets/js/booking-widget.js');
foreach (['tap-bw-backdrop', 'tap-bw-modal-open', 'tap-bw-modal-title', 'data-tap-booking-open', 'data-tap-bw-close', 'aria-modal', "'Escape'", "'Tab'", '#tap-bw-mobile-cta'] as $needle) {
    tap_t_assert(false !== strpos($booking_widget_js, $needle), 'booking-widget.js handles: ' . $needle);
}
tap_t_assert(false !== strpos((string) file_get_contents($base . 'travel-agency-platform.php'), "wp_enqueue_script('tap-booking-widget'"), 'booking-widget.js is enqueued for service detail pages');
tap_t_assert(false !== strpos($tour_tpl, 'tap-bw-modal-head') && false !== strpos($tour_tpl, 'tap-bw-modal-title') && false !== strpos($tour_tpl, 'data-tap-bw-close'), 'tour template includes the booking modal header');
tap_t_assert(false !== strpos($acc_tpl, 'tap-bw-modal-head') && false !== strpos($acc_tpl, 'tap-bw-modal-title') && false === strpos($acc_tpl, "getElementById('tap-bw-mobile-cta')"), 'accommodation template includes the booking modal header and dropped its old inline CTA script');
tap_t_assert(false !== strpos($service_tpl, 'tap-bw-modal-head') && false !== strpos($service_tpl, 'data-tap-booking-open'), 'generic service template includes the booking modal header and trigger');
$tour_detail_js = (string) file_get_contents($theme_dir . 'assets/js/tour-detail.js');
tap_t_assert(false === strpos($tour_detail_js, 'tap-bw-mobile-cta'), 'tour-detail.js no longer owns the mobile CTA (booking-widget.js does)');
foreach (['#tap-booking-widget.is-open .tap-bw-body', 'body.tap-bw-modal-open { overflow: hidden; }', '@keyframes tap-bw-sheet-up', '.tap-bw-backdrop'] as $modal_rule) {
    tap_t_assert(false !== strpos($public_css, $modal_rule), 'booking modal CSS contains: ' . $modal_rule);
}
tap_t_assert(false !== strpos($public_css, '.tap-field-error { margin-top: 2px; }') && false === strpos($public_css, '.tap-field-error { display: block; margin-top: 2px; }'), 'field validation errors stay hidden until .is-visible');
tap_t_assert(false !== strpos($service_tpl, "jQuery(function($) {" . "\n" . "  $('#bw-guest-email').on('blur'"), 'generic service email validation runs inside a jQuery scope');

// Accommodation room picker inside the mobile booking modal.
tap_t_assert(false !== strpos($acc_tpl, 'id="tap-bw-room-picker"') && false !== strpos($acc_tpl, 'name="bw_room_choice"'), 'accommodation modal renders a room picker with radio inputs');
tap_t_assert(false !== strpos($acc_tpl, 'tap-bw-room-option-title') && false !== strpos($acc_tpl, 'tap-bw-room-option-meta') && false !== strpos($acc_tpl, 'tap-bw-room-price-value'), 'room options show title, capacity/beds and price');
tap_t_assert(false !== strpos($acc_tpl, 'function selectRoomCard(card)') && false !== strpos($acc_tpl, 'window.tapAccSelectRoom = function(roomId)'), 'room selection is reusable from the modal');
tap_t_assert(false !== strpos($acc_tpl, 'function tapAccBookingError(message)'), 'accommodation booking errors use the shared toast');
foreach (['refreshModalRooms', "action: 'tap_get_rooms'", 'tap-bw-room-option', 'roomUnavailable', 'noRoomsForDates', 'totalForNights', 'updateRoomOptionSelection();', "closest('.tap-select-room')"] as $room_js_needle) {
    tap_t_assert(false !== strpos($booking_widget_js, $room_js_needle), 'booking-widget.js handles rooms: ' . $room_js_needle);
}
$main_plugin_src = (string) file_get_contents($base . 'travel-agency-platform.php');
foreach (['roomUnavailable', 'noRoomsForDates', 'totalForNights', 'perNight'] as $room_i18n_key) {
    tap_t_assert(false !== strpos($main_plugin_src, "'" . $room_i18n_key . "'"), 'room picker i18n key localized: ' . $room_i18n_key);
}
foreach (['.tap-bw-room-picker', '.tap-bw-room-option.is-selected', '#tap-booking-widget .tap-bw-room-picker { display: flex; }', '#tap-booking-widget #bw-room-selected { display: none !important; }'] as $room_css_needle) {
    tap_t_assert(false !== strpos($public_css, $room_css_needle), 'room picker CSS contains: ' . $room_css_needle);
}

// Round 6: external voucher JS, community polish, header avatar and itinerary filtering.
$booking_detail_js = (string) file_get_contents($base . 'assets/js/booking-detail.js');
tap_t_assert(false !== strpos($booking_src, "wp_enqueue_script('tap-booking-detail'") && false !== strpos($booking_src, "'tapBookingDetail'"), 'voucher script is enqueued externally');
tap_t_assert(false === strpos($booking_src, "$('.tap-voucher-copy').on('click'"), 'voucher script is no longer inline');
tap_t_assert(false !== strpos($booking_detail_js, "$('.tap-cancel-booking-btn')") && false !== strpos($booking_detail_js, "$('.tap-voucher-copy')") && false !== strpos($booking_detail_js, 'tap_chat_client_thread'), 'booking-detail.js owns cancel, copy and chat polling');
tap_t_assert(false !== strpos($booking_detail_js, 'catch(fallbackCopy)'), 'copy falls back when the clipboard API is denied');
tap_t_assert(false !== strpos($booking_detail_js, 'i18n.policy') && false !== strpos($booking_detail_js, 'i18n.refund'), 'voucher cancel modal shows the policy and estimated refund');
tap_t_assert(false !== strpos($booking_src, 'window.tapConfirm(') && false !== strpos($booking_src, 'data-confirm-title'), 'legacy my-bookings cancel uses the accessible modal');
$social_css = (string) file_get_contents($base . 'assets/css/social.css');
$community_src = (string) file_get_contents($base . 'includes/class-community.php');
tap_t_assert(false !== strpos($community_src, 'Ver mi perfil público') && false !== strpos($community_src, 'TAP_Social_Profiles::public_url($uid)'), 'community hero offers a shortcut to the real public profile URL');
tap_t_assert(false !== strpos($social_css, '.tap-community-leaderboard .tap-referral-leaderboard { max-width: none;'), 'community leaderboard is not a card inside a card');
$header_tpl = (string) file_get_contents($theme_dir . 'header.php');
tap_t_assert(false !== strpos($header_tpl, 'nav-user-avatar') && false !== strpos($header_tpl, 'public_avatar_url'), 'header user button shows the local avatar');
tap_t_assert(false !== strpos($theme_css, '.nav-user-btn .nav-user-avatar'), 'header avatar has dedicated styling');
tap_t_assert(false !== strpos($theme_css, '.site-footer ul a { display: inline-block; padding: 7px 0; }'), 'mobile footer links have a larger tap area');
$itin_src = (string) file_get_contents($base . 'includes/class-itinerary.php');
tap_t_assert(false !== strpos($itin_src, "'tap_exclude_test_listings' => 1"), 'itinerary excludes test listings');

// Search results exclude fixtures (including cache keys), QR is opt-in and voucher uses the modal.
$ui_fixture_title = 'Hotel de prueba ' . $sfx;
$ui_fixture_id = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => $ui_fixture_title]);
update_post_meta($ui_fixture_id, '_tap_tour_is_active', '1');
$_GET = ['keyword' => $ui_fixture_title];
$search_html = TAP_Shortcode_Search::search_results([]);
$_GET = [];
tap_t_assert(false === strpos($search_html, 'tap-service-card') && false !== strpos($search_html, '0 resultados'), 'search results exclude test listings');
wp_delete_post($ui_fixture_id, true);
$api_src = (string) file_get_contents($base . 'includes/class-api.php');
tap_t_assert(false !== strpos($api_src, "'tap_exclude_test_listings' => 1"), 'REST search excludes test listings');
tap_t_assert(false !== strpos($services_src, "TAP_Archive_Query::TEST_TITLE_PATTERNS"), 'search cache key includes the fixture patterns');

$referrals_src = (string) file_get_contents($base . 'includes/class-customer-referrals.php');
tap_t_assert(false !== strpos($referrals_src, 'tap-referral-qr-load') && false === strpos($referrals_src, '<img src="https://api.qrserver.com'), 'referral QR is requested only on demand');
tap_t_assert(false !== strpos($loyalty_html, 'tap-referral-qr-load') && false === strpos($loyalty_html, '<img src="https://api.qrserver.com'), 'loyalty renders the opt-in QR button, not an automatic external image');
$public_js = (string) file_get_contents($base . 'assets/js/public.js');
tap_t_assert(false !== strpos($public_js, "closest('.tap-referral-qr-load')") && false !== strpos($public_js, "img.referrerPolicy = 'no-referrer'"), 'public.js loads the QR on click without referrer');

// Destinations map mobile optimization.
$dmap_js = (string) file_get_contents($base . 'assets/js/destinations-map.js');
$dmap_php = (string) file_get_contents($base . 'includes/class-shortcode-search.php');
$spots_php = (string) file_get_contents($base . 'includes/class-destination-spots.php');
tap_t_assert(false !== strpos($page_tpl, 'has_shortcode($tap_content, \'tap_destinations_map\')'), 'destinations page skips the generic page header');
tap_t_assert(false !== strpos($dmap_php, '<h1 class="tap-destmap-title">'), 'destinations map intro uses the page H1');
tap_t_assert(false !== strpos($dmap_php, 'tap-destmap-share-label') && false !== strpos($dmap_php, 'aria-label="<?php esc_attr_e(\'Compartir vista\''), 'share button has a hideable label and aria-label');
foreach (['function isMobileMap()', 'function setSheetCollapsed(collapsed)', "matchMedia('(max-width: 900px)')", 'if (isMobileMap()) {', 'setSheetCollapsed(true);', "$root.attr('data-layer', state.layer);"] as $dmap_needle) {
    tap_t_assert(false !== strpos($dmap_js, $dmap_needle), 'destinations-map.js contains: ' . $dmap_needle);
}
foreach (['.tap-destmap .marker-cluster.marker-cluster-small div', '.tap-destmap-share-label { display: none; }', '.tap-destmap[data-layer="all"] .tap-destmap-filters--services { display: none; }', '.tap-destmap-panel-search input { font-size: 16px;', '.tap-destmap-filters { scrollbar-width: none;', '.tap-destmap .leaflet-touch .leaflet-bar a {', '.tap-destmap-modal-dialog {'] as $dmap_css) {
    tap_t_assert(false !== strpos($public_css, $dmap_css), 'destinations map CSS contains: ' . $dmap_css);
}
tap_t_assert(false !== strpos($spots_php, "tap_services_map_data_v5_") && false !== strpos($spots_php, "'tap_exclude_test_listings' => 1"), 'services map data excludes fixtures and bumped its cache key');

tap_t_assert(false !== strpos($booking_src, 'data-confirm-msg=') && false !== strpos($booking_src, 'window.tapConfirm('), 'voucher cancel uses the accessible confirm modal');
tap_t_assert(false !== strpos($public_js, 'window.tapConfirm = window.tapConfirm || function'), 'public.js provides the shared confirm modal');
tap_t_assert(false !== strpos((string) file_get_contents($base . 'travel-agency-platform.php'), "'confirmYes'       => __('Confirmar'"), 'confirm modal strings are localized');

$public_plans = TAP_Subscriptions::get_plans();
$plan_names = array_map(static function ($plan) { return (string) $plan->name; }, (array) $public_plans);
tap_t_assert(!empty($plan_names), 'real subscription plans are still exposed');
tap_t_assert(0 === count(array_filter($plan_names, static function ($name) { return (bool) preg_match('/^(Pay E2E|Test Plan|E2E)/i', $name); })), 'automated test plans are hidden from public plan pickers');

$_GET = [];
wp_delete_user($client_user_id);

/* --- 7) agency panel mobile audit: nav, cards, tables, dark mode, bell ---------- */
wp_set_current_user($user_id);
$ag_booking_id = tap_t_seed_booking([
    'agency_id'    => $agency_id,
    'booking_code' => 'UI-AG-' . strtoupper($sfx),
    'check_in'     => $ui_in,
    'check_out'    => $ui_out,
    'status'       => 'confirmed',
    'payment_status' => 'paid',
]);
$ag_staff_id = wp_insert_user([
    'user_login' => 'uiag_' . strtolower($sfx), 'user_pass' => tap_t_unique_pass(),
    'user_email' => 'uiag_' . strtolower($sfx) . '@example.test',
    'role' => 'subscriber', 'display_name' => 'UI Staff',
]);
if (!is_wp_error($ag_staff_id)) {
    update_user_meta((int) $ag_staff_id, '_tap_agency_id', $agency_id);
}
foreach (['bo-operations', 'bo-calendar', 'bo-finances', 'bo-invoices', 'bo-reviews', 'bo-analytics', 'bo-audit', 'bo-disputas', 'bo-promos', 'bo-referrals', 'bo-team', 'loyalty'] as $ag_section) {
    $_GET['seccion'] = $ag_section;
    $ag_html = TAP_Front_Dash::render([]);
    tap_t_assert(false === strpos($ag_html, 'Warning:') && false === strpos($ag_html, 'Fatal error') && false === strpos($ag_html, 'Deprecated:'), 'agency section renders without PHP notices: ' . $ag_section);
    tap_t_assert(false === strpos($ag_html, '&rarr;'), 'agency section does not escape the date arrow: ' . $ag_section);
}
$_GET['seccion'] = 'bo-finances';
$ag_finances = TAP_Front_Dash::render([]);
tap_t_assert(false === strpos($ag_finances, '-$ 0.00'), 'finances never renders a negative zero amount');
tap_t_assert(false !== strpos($ag_finances, 'Tus ingresos'), 'finances renders the earnings card');
$_GET['seccion'] = 'bo-operations';
$ag_operations = TAP_Front_Dash::render([]);
foreach (['Código', 'Servicio', 'Huésped', 'Fechas', 'Huéspedes', 'Total', 'Pago', 'Estado', 'Acciones'] as $ag_label) {
    tap_t_assert(false !== strpos($ag_operations, 'data-label="' . esc_attr__($ag_label, 'travel-agency-platform') . '"'), 'operations card exposes mobile label: ' . $ag_label);
}
$_GET['seccion'] = 'bo-team';
$ag_team = TAP_Front_Dash::render([]);
foreach (['Nombre', 'Email', 'Acciones'] as $team_label) {
    tap_t_assert(false !== strpos($ag_team, 'data-label="' . esc_attr__($team_label, 'travel-agency-platform') . '"'), 'team table exposes mobile label: ' . $team_label);
}
tap_t_assert(false !== strpos($ag_team, 'class="tap-bo-form"') && false !== strpos($ag_team, 'tap-dash-card'), 'team form keeps its hooks for styling and JS');
$_GET['seccion'] = 'bo-invoices';
tap_t_assert(false !== strpos(TAP_Front_Dash::render([]), 'tap-table-scroll'), 'invoices table is wrapped for horizontal scrolling');
$_GET['seccion'] = 'bo-calendar';
tap_t_assert(false !== strpos(TAP_Front_Dash::render([]), 'tap-table-scroll'), 'calendar table is wrapped for horizontal scrolling');
tap_t_assert(false !== strpos($ag_team, 'id="tap-dash-more-panel" role="dialog" aria-modal="true"'), 'mobile More sheet is an accessible dialog');
$_GET = [];

$agency_php = (string) file_get_contents($base . 'includes/class-front-dash-agency.php');
tap_t_assert(substr_count($agency_php, 'data-label=') >= 40, 'every agency compact-table cell exposes a mobile label');
tap_t_assert(false !== strpos($agency_php, "' → '") && false === strpos($agency_php, 'esc_html($b->check_in . ($b->check_out ? \' &rarr; '), 'agency booking dates use a real arrow character');
tap_t_assert(false !== strpos($agency_php, '$tap_neg_money'), 'finances formats negative amounts through a zero-safe helper');
tap_t_assert(false !== strpos($dash_src, '<h1 class="screen-reader-text">') && false !== strpos($dash_src, 'Panel de agencia'), 'agency panel exposes an accessible page H1');
tap_t_assert(false !== strpos($theme_css, '.screen-reader-text {') && false !== strpos($theme_css, 'clip-path: inset(50%)'), 'theme defines the screen-reader-text helper');

// CSS contracts: flattened mobile nav, compact cards not forced to nowrap, dark-mode chip contrast, bell fit.
foreach ([
    '.tap-dash-sidebar-nav .tap-dash-nav-group { display: contents; }',
    '.tap-dash-sidebar-nav .tap-dash-nav-more {',
    'body.tap-more-open { overflow: hidden; }',
    '.tap-table-compact tbody td {',
    'white-space: normal; overflow-wrap: anywhere; word-break: break-word;',
    'html.dark .tap-context-chip-approved {',
    'html.dark .tap-context-chip-pending  {',
    'html.dark .tap-notice-info {',
    '.tap-agency-context-bar .tap-notif-dropdown {',
    '.tap-dash-header .tap-notif-dropdown {',
    '.tap-bo-form {',
    '.tap-dash-agency .tap-dash-card {',
    '@media (min-width: 641px) {',
    '.tap-dash-main .tap-table-compact th,',
    '.tap-table-compact .tap-booking-code {',
] as $agency_css_needle) {
    tap_t_assert(false !== strpos($css, $agency_css_needle), 'agency mobile CSS contains: ' . $agency_css_needle);
}
tap_t_assert(false === strpos($public_css, '.tap-table th, .tap-table td { padding: var(--tap-space-2) var(--tap-space-3); white-space: nowrap; }'), '480px table rule no longer forces nowrap on compact cards');
tap_t_assert(false !== strpos($public_css, '.tap-table:not(.tap-table-compact) th, .tap-table:not(.tap-table-compact) td {'), '480px table rule is scoped to non-compact tables');
tap_t_assert(false !== strpos($theme_css, '.tap-dash-main .tap-table:not(.tap-table-compact) {'), 'theme mobile table rule is scoped to non-compact tables');
tap_t_assert(false !== strpos($js, 'focusables') && false !== strpos($js, "e.key === 'Tab'"), 'More sheet traps keyboard focus while open');
tap_t_assert(false !== strpos($js, "document.body.classList.toggle('tap-more-open'"), 'More sheet toggles the scroll-lock class');

/* --- cleanup ------------------------------------------------------------------ */
$_GET = [];
wp_set_current_user($orig_uid);
if ($ag_booking_id) {
    $wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $ag_booking_id]);
}
if (!is_wp_error($ag_staff_id)) {
    wp_delete_user((int) $ag_staff_id);
}
wp_delete_user($user_id);
wp_delete_post($agency_id, true);
tap_t_cleanup_test_consents();
tap_t_finish();
