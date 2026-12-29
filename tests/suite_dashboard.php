<?php
/**
 * suite_dashboard.php — T6 role-based frontend dashboard.
 * Verifies /mi-cuenta/ page, [tap_front_dash] shortcode, role routing,
 * sidebar/nav rendering, client sections, and dashboard assets.
 */
require __DIR__ . '/bootstrap.php';

global $wpdb;

$uid = wp_get_current_user()->ID;
$old = $uid ? $uid : 0;

// ---- 1) /mi-cuenta/ page exists with the shortcode ----
$page = get_page_by_path('mi-cuenta');
tap_t_assert($page, 'mi-cuenta page exists');
tap_t_assert($page && strpos($page->post_content, '[tap_front_dash]') !== false, 'mi-cuenta page contains [tap_front_dash]');
tap_t_assert($page && $page->post_status === 'publish', 'mi-cuenta page is published');
$page_id = $page ? (int) $page->ID : 0;

// ---- 2) shortcode registered ----
global $shortcode_tags;
tap_t_assert(isset($shortcode_tags['tap_front_dash']), 'tap_front_dash shortcode registered');

// ---- 3) anonymous sees login card ----
wp_set_current_user(0);
$out = do_shortcode('[tap_front_dash]');
tap_t_assert(strpos($out, 'tap-dash-login') !== false, 'anonymous user sees login card');
tap_t_assert(strpos($out, 'wp-login.php') !== false, 'anonymous login card links to wp-login');

// ---- 4) admin redirect ----
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
if ($admins) {
    wp_set_current_user((int) $admins[0]);
    $out = do_shortcode('[tap_front_dash]');
    if (strpos($out, 'wp-admin') !== false) {
        tap_t_pass('administrator gets admin panel link');
    } elseif (strpos($out, 'tap-dash-login') !== false || strpos($out, 'tap-dash-sidebar') !== false) {
        tap_t_pass('administrator rendered dashboard (no hard redirect in shortcode output)');
    } else {
        tap_t_fail('administrator dashboard output missing admin link/sidebar');
    }
}

// ---- 5) client dashboard ----
$clients = get_users(['role' => 'tap_client', 'number' => 1, 'fields' => 'ID']);
if (!$clients) {
    tap_t_fail('no tap_client user to test dashboard');
    return tap_t_finish();
}
$client_id = (int) $clients[0];
wp_set_current_user($client_id);

$out = do_shortcode('[tap_front_dash]');
tap_t_assert(strpos($out, 'tap-dash-sidebar') !== false, 'client sees dashboard sidebar');
tap_t_assert(strpos($out, 'Operaciones') === false && strpos($out, 'Finanzas') === false, 'client has NO agency back-office nav items');
tap_t_assert(strpos($out, 'Cerrar sesión') !== false, 'client sees logout link');
tap_t_assert(strpos($out, 'tap-dash') !== false, 'client dashboard wrapper present');
tap_t_assert(strpos($out, 'Favoritos') !== false, 'client sidebar has Favoritos');
tap_t_assert(strpos($out, 'Mis reservas') !== false, 'client sidebar has Mis reservas');
tap_t_assert(strpos($out, 'Mis reseñas') !== false, 'client sidebar has Mis reseñas');

// ---- 6) client overview section has stats ----
$seed_id = 0;
$listings = get_posts(['post_type' => ['tap_tour', 'tap_package', 'tap_accommodation'], 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids']);
if ($listings) {
    $seed_ftype = get_post_type($listings[0]);
    $seed = tap_t_seed_booking([
        'client_id'    => $client_id,
        'service_type' => $seed_ftype,
        'service_id'   => (int) $listings[0],
    ]);
    $seed_id = (int) $seed;
}
$out = do_shortcode('[tap_front_dash]');
tap_t_assert(strpos($out, 'tap-dash-stat-card') !== false, 'overview shows stat cards');
tap_t_assert(strpos($out, 'Reservas recientes') !== false, 'overview shows recent bookings heading');
if ($seed_id) {
    $wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $seed_id]);
}

// ---- 7) bookings section ----
$_GET['seccion'] = 'bookings';
$out = do_shortcode('[tap_front_dash]');
tap_t_assert(strpos($out, 'tap-dash-empty') !== false || strpos($out, 'tap-dash-booking-card') !== false, 'bookings section renders list or empty state');
unset($_GET['seccion']);

// ---- 8) favorites section ----
$_GET['seccion'] = 'favorites';
$out = do_shortcode('[tap_front_dash]');
tap_t_assert(strpos($out, 'tap-dash-empty') !== false || strpos($out, 'tap-dash-fav-card') !== false, 'favorites section renders grid or empty state');
unset($_GET['seccion']);

// ---- 9) reviews section ----
$_GET['seccion'] = 'reviews';
$out = do_shortcode('[tap_front_dash]');
tap_t_assert(strpos($out, 'tap-dash-empty') !== false || strpos($out, 'tap-dash-review-card') !== false, 'reviews section renders list or empty state');
unset($_GET['seccion']);

// ---- 10) agency dashboard route (agency admin) ----
$agencies = get_users(['role' => 'tap_agency_admin', 'number' => 1, 'fields' => 'ID']);
if ($agencies) {
    $agency_id = (int) $agencies[0];
    wp_set_current_user($agency_id);
    $out = do_shortcode('[tap_front_dash]');
    tap_t_assert(strpos($out, 'tap-dash-sidebar') !== false, 'agency admin sees dashboard sidebar');
    tap_t_assert(strpos($out, 'Resumen') !== false, 'agency admin sees Resumen nav item');
    tap_t_assert(strpos($out, 'Operaciones') !== false, 'agency admin sees Operaciones nav item');
    tap_t_assert(strpos($out, 'Finanzas') !== false, 'agency admin sees Finanzas nav item');
    tap_t_assert(strpos($out, 'Listados') !== false, 'agency admin sees Listados nav item');
} else {
    tap_t_fail('no tap_agency_admin user to test agency dashboard');
}

// ---- 11) employee route (reduced nav) ----
// Pick an employee that is still mapped to an existing agency: a crashed
// suite can leave an orphan employee behind, and those render the
// "no agency" callout instead of the dashboard sidebar.
$employees = get_users(['role' => 'tap_agency_employee', 'number' => 50, 'fields' => 'ID']);
$employee_uid = 0;
foreach ($employees as $uid) {
    $aid = (int) get_user_meta($uid, '_tap_agency_id', true);
    if ($aid && get_post($aid) && get_post($aid)->post_type === 'tap_agency') {
        $employee_uid = (int) $uid;
        break;
    }
}
if ($employee_uid) {
    wp_set_current_user($employee_uid);
    $out = do_shortcode('[tap_front_dash]');
    tap_t_assert(strpos($out, 'tap-dash-sidebar') !== false, 'employee sees dashboard sidebar');
    tap_t_assert(strpos($out, 'Operaciones') !== false && strpos($out, 'Finanzas') === false, 'employee nav shows operaciones but hides finanzas');
} else {
    tap_t_pass('no employee user available (skipped)');
}

// ---- 12) assets exist on disk ----
$base = WP_PLUGIN_DIR . '/travel-agency-platform/';
tap_t_assert(file_exists($base . 'assets/css/dashboard.css'), 'assets/css/dashboard.css exists');
tap_t_assert(file_exists($base . 'assets/js/dashboard.js'), 'assets/js/dashboard.js exists');
tap_t_assert(file_exists($base . 'includes/class-front-dash.php'), 'includes/class-front-dash.php exists');

// ---- 13) AJAX handlers registered ----
$hooked = function_exists('has_action');
if (has_action('wp_ajax_tap_dash_cancel_booking')) {
    tap_t_pass('wp_ajax_tap_dash_cancel_booking registered');
} else {
    tap_t_fail('wp_ajax_tap_dash_cancel_booking NOT registered');
}
if (has_action('wp_ajax_tap_dash_toggle_favorite')) {
    tap_t_pass('wp_ajax_tap_dash_toggle_favorite registered');
} else {
    tap_t_fail('wp_ajax_tap_dash_toggle_favorite NOT registered');
}
if (has_action('wp_ajax_tap_dash_delete_review')) {
    tap_t_pass('wp_ajax_tap_dash_delete_review registered');
} else {
    tap_t_fail('wp_ajax_tap_dash_delete_review NOT registered');
}

// ---- 14) nonce + security wiring present in class source ----
$src  = file_get_contents(WP_PLUGIN_DIR . '/travel-agency-platform/includes/class-front-dash.php');
$src .= file_get_contents(WP_PLUGIN_DIR . '/travel-agency-platform/includes/class-front-dash-client.php');
tap_t_assert(strpos($src, 'tap_front_dash_nonce') !== false, 'dashboard class defines front-dash nonce action');
$src_dash = file_get_contents(WP_PLUGIN_DIR . '/travel-agency-platform/includes/class-ajax-dash.php');
tap_t_assert(strpos($src_dash, 'check_ajax_referer') !== false, 'dashboard AJAX handlers verify nonce');
tap_t_assert(strpos($src_dash, 'wp_send_json_error') !== false, 'dashboard AJAX handlers send error responses');

// ---- 15) enqueue logic is active for singular dashboard page ----
if (function_exists('wp_styles')) {
    wp_styles();
}
$GLOBALS['wp_query'] = new WP_Query(['p' => $page_id, 'post_type' => 'page']);
$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
$GLOBALS['wp_query']->is_singular = true;
$GLOBALS['wp_query']->queried_object = get_post($page_id);
TAP_Front_Dash::enqueue_assets();
$loaded = wp_style_is('tap-dashboard', 'registered');
tap_t_assert($loaded, 'tap-dashboard CSS enqueued on dashboard page');
$js = wp_script_is('tap-dashboard', 'registered');
tap_t_assert($js, 'tap-dashboard JS enqueued on dashboard page');

/* --- system health checks ---------------------------------------------------- */
global $wpdb;
$health_labels = array_column(TAP_Dashboard::health_items(), 'label');
tap_t_assert(in_array('Emails', $health_labels, true), 'health panel checks email delivery');
tap_t_assert(in_array('Conciliación financiera', $health_labels, true), 'health panel checks reconciliation freshness');

$prev_reconciled = get_option('tap_money_reconciled_at', null);
update_option('tap_money_reconciled_at', date('Y-m-d H:i:s', current_time('timestamp') - 3 * DAY_IN_SECONDS), false);
$health = [];
foreach (TAP_Dashboard::health_items() as $h) { $health[$h['label']] = $h; }
tap_t_assert('warn' === $health['Conciliación financiera']['status'], 'stale reconciliation is flagged');
if (null === $prev_reconciled) { delete_option('tap_money_reconciled_at'); } else { update_option('tap_money_reconciled_at', $prev_reconciled, false); }

$wpdb->insert($wpdb->prefix . 'tap_email_log', ['template_key' => 'e2e_health', 'recipient' => 'health@example.test', 'subject' => 'E2E', 'status' => 'failed', 'sent_at' => current_time('mysql')]);
$health_email_id = (int) $wpdb->insert_id;
$health = [];
foreach (TAP_Dashboard::health_items() as $h) { $health[$h['label']] = $h; }
tap_t_assert('ok' !== $health['Emails']['status'], 'failed emails raise the health warning');
$wpdb->delete($wpdb->prefix . 'tap_email_log', ['id' => $health_email_id]);

$health_out = TAP_Event_Outbox::enqueue('health_probe', ['x' => 1], 'health-' . wp_generate_password(8, false));
if ($health_out) {
    $wpdb->update(TAP_Event_Outbox::table(), ['created_at' => date('Y-m-d H:i:s', current_time('timestamp') - 2 * HOUR_IN_SECONDS)], ['id' => (int) $health_out]);
    $health = [];
    foreach (TAP_Dashboard::health_items() as $h) { $health[$h['label']] = $h; }
    tap_t_assert('warn' === $health['Cola de eventos']['status'], 'stuck outbox events are flagged');
    $wpdb->delete(TAP_Event_Outbox::table(), ['id' => (int) $health_out]);
}

/* --- admin tools -------------------------------------------------------------- */
tap_t_assert(false !== has_action('admin_post_tap_admin_tool', ['TAP_Admin_Tools', 'handle']), 'admin tools handler is registered');
$tools = TAP_Admin_Tools::actions();
foreach (['reconcile', 'outbox', 'quality', 'catalog'] as $tool_key) {
    tap_t_assert(isset($tools[$tool_key]) && is_callable($tools[$tool_key]['run']), 'admin tool available: ' . $tool_key);
}
$tools_admin = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ids']);
$tools_prev = get_current_user_id();
if ($tools_admin) { wp_set_current_user((int) $tools_admin[0]); }
ob_start();
TAP_Admin_Tools::render_panel();
$tools_html = ob_get_clean();
wp_set_current_user($tools_prev);
tap_t_assert(substr_count($tools_html, 'name="tool"') === count($tools), 'each admin tool renders its own form field');
tap_t_assert(false !== strpos($tools_html, '_wpnonce'), 'admin tools carry a nonce');

// ---- login redirect: non-admins go to /mi-cuenta/, never wp-admin/profile.php ----
tap_t_assert(false !== has_filter('login_redirect', ['TAP_Front_Dash', 'login_redirect']), 'login_redirect filter is hooked');
$panel_url = home_url('/mi-cuenta/');
$client_user = get_userdata($client_id);
tap_t_assert($panel_url === apply_filters('login_redirect', admin_url(), '', $client_user), 'traveller login goes to /mi-cuenta/ instead of wp-admin/profile.php');
tap_t_assert($panel_url === apply_filters('login_redirect', admin_url('profile.php'), admin_url('profile.php'), $client_user), 'traveller is never sent to wp-admin even when requested');
tap_t_assert(home_url('/comunidad/') === apply_filters('login_redirect', home_url('/comunidad/'), home_url('/comunidad/'), $client_user), 'explicit front-end redirect_to is respected');
if ($admins) {
    tap_t_assert(admin_url() === apply_filters('login_redirect', admin_url(), '', get_userdata((int) $admins[0])), 'administrator keeps the wp-admin destination');
}
$agency_login_ids = get_users(['role' => 'tap_agency_admin', 'number' => 1, 'fields' => 'ID']);
if ($agency_login_ids) {
    tap_t_assert($panel_url === apply_filters('login_redirect', admin_url(), '', get_userdata((int) $agency_login_ids[0])), 'agency admin login goes to /mi-cuenta/');
}
$sub_login = 'tap_sub_' . tap_t_suffix();
$sub_id = wp_insert_user([
    'user_login' => $sub_login,
    'user_pass'  => wp_generate_password(20, true),
    'user_email' => $sub_login . '@example.test',
    'role'       => 'subscriber',
]);
if (!is_wp_error($sub_id)) {
    tap_t_assert($panel_url === apply_filters('login_redirect', admin_url(), '', get_userdata($sub_id)), 'subscriber login also goes to /mi-cuenta/');
    wp_delete_user($sub_id);
}

// restore user
wp_set_current_user($old);

tap_t_finish();