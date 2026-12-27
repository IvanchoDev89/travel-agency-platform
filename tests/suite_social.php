<?php
/**
 * suite_social.php — public traveller profiles + follow graph (Phase 1).
 * FUNCTIONAL: real users, real table, rendered dashboard and REST requests.
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$orig_uid = get_current_user_id();
$sfx = tap_t_suffix();
$cleanup_users = [];
$cleanup_posts = [];
$rl_key = class_exists('TAP_Rate_Limit') ? TAP_Rate_Limit::key('social_follow', '') : '';
if ($rl_key) { delete_transient($rl_key); }

$u1_id = wp_insert_user([
    'user_login' => 'soc_a_' . $sfx,
    'user_pass'  => tap_t_unique_pass(),
    'user_email' => 'soc_a_' . $sfx . '@example.test',
    'role'        => 'tap_client',
    'display_name' => 'Viajero Social A ' . $sfx,
]);
$u2_id = wp_insert_user([
    'user_login' => 'soc_b_' . $sfx,
    'user_pass'  => tap_t_unique_pass(),
    'user_email' => 'soc_b_' . $sfx . '@example.test',
    'role'        => 'tap_client',
    'display_name' => 'Viajero Social B ' . $sfx,
]);
if (!is_wp_error($u1_id)) { $cleanup_users[] = (int) $u1_id; }
if (!is_wp_error($u2_id)) { $cleanup_users[] = (int) $u2_id; }

$agency_id = wp_insert_post([
    'post_type'   => 'tap_agency',
    'post_status' => 'publish',
    'post_title'  => 'Social E2E Agency ' . $sfx,
]);
if ((int) $agency_id > 0) {
    $cleanup_posts[] = (int) $agency_id;
    if (class_exists('TAP_Approval')) { TAP_Approval::approve((int) $agency_id); }
}

/* --- 1) schema ---------------------------------------------------------------- */
tap_t_assert(
    $wpdb->prefix . 'tap_follows' === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . 'tap_follows')),
    'follows table exists'
);

/* --- 2) public profile settings ---------------------------------------------- */
tap_t_assert(!TAP_Social_Profiles::is_public($u1_id), 'travellers are private by default');
tap_t_assert(null === TAP_Social_Profiles::get_by_slug(sanitize_title(get_userdata($u1_id)->user_login)), 'private profiles are not resolvable');

$enabled = TAP_Social_Profiles::save_settings($u1_id, [
    'enabled' => true, 'slug' => '', 'city' => 'La Fortuna', 'bio' => 'Amante de los volcanes',
]);
tap_t_assert(is_array($enabled) && true === $enabled['enabled'] && '' !== $enabled['slug'], 'enabling creates a slug from the user login');
tap_t_assert(TAP_Social_Profiles::normalize_slug(get_userdata($u1_id)->user_login) === $enabled['slug'], 'default slug is the normalized login');
tap_t_assert(0 === strpos($enabled['url'], home_url('/viajero/')), 'public URL uses the /viajero/ route');
tap_t_assert(TAP_Social_Profiles::is_public($u1_id), 'profile is public after enabling');

tap_t_assert(is_wp_error(TAP_Social_Profiles::save_settings($u1_id, ['enabled' => true, 'slug' => 'admin'])), 'reserved slug is rejected');
tap_t_assert(is_wp_error(TAP_Social_Profiles::save_settings($u1_id, ['enabled' => true, 'slug' => 'ab'])), 'too short slug is rejected');
tap_t_assert(is_wp_error(TAP_Social_Profiles::save_settings($u1_id, ['enabled' => true, 'slug' => str_repeat('a', 41)])), 'too long slug is rejected');
$normalized = TAP_Social_Profiles::save_settings($u1_id, ['enabled' => true, 'slug' => 'Mi Perfil 2026!', 'city' => 'La Fortuna', 'bio' => 'Amante de los volcanes']);
tap_t_assert(is_array($normalized) && 'mi-perfil-2026' === $normalized['slug'], 'slug is normalized to lowercase letters, digits and hyphens');
TAP_Social_Profiles::save_settings($u1_id, ['enabled' => true, 'slug' => $enabled['slug'], 'city' => 'La Fortuna', 'bio' => 'Amante de los volcanes']);
tap_t_assert(is_wp_error(TAP_Social_Profiles::save_settings($u2_id, ['enabled' => true, 'slug' => $enabled['slug']])), 'duplicate slug is rejected');
tap_t_assert(!TAP_Social_Profiles::is_public($u2_id), 'failed save does not enable the second user');

$profile = TAP_Social_Profiles::get_by_slug($enabled['slug']);
tap_t_assert(is_array($profile), 'get_by_slug resolves a public profile');
tap_t_assert(get_userdata($u1_id)->display_name === $profile['name'], 'profile exposes the display name');
tap_t_assert('La Fortuna' === $profile['city'] && 'Amante de los volcanes' === $profile['bio'], 'profile stores city and bio');
tap_t_assert(!isset($profile['email']) && !isset($profile['user_email']), 'profile has no email keys');
tap_t_assert(false === strpos((string) wp_json_encode($profile), get_userdata($u1_id)->user_email), 'profile never exposes the email');
tap_t_assert(isset($profile['stats']['followers']), 'profile includes follower stats');

TAP_Social_Profiles::save_settings($u1_id, ['enabled' => false, 'slug' => $enabled['slug']]);
tap_t_assert(!TAP_Social_Profiles::is_public($u1_id), 'disabling makes the profile private');
tap_t_assert(null === TAP_Social_Profiles::get_by_slug($enabled['slug']), 'disabled profile is not resolvable');
TAP_Social_Profiles::save_settings($u1_id, ['enabled' => true, 'slug' => $enabled['slug'], 'city' => 'La Fortuna', 'bio' => 'Amante de los volcanes']);

/* --- 3) follow rules ---------------------------------------------------------- */
tap_t_assert(is_wp_error(TAP_Follows::follow($u1_id, 'user', $u1_id)), 'cannot follow yourself');
tap_t_assert(is_wp_error(TAP_Follows::follow($u1_id, 'user', $u2_id)), 'cannot follow a private user');
tap_t_assert(is_wp_error(TAP_Follows::follow($u1_id, 'user', 999999)), 'cannot follow a missing user');
tap_t_assert(is_wp_error(TAP_Follows::follow($u1_id, 'agency', 999999)), 'cannot follow a missing agency');
tap_t_assert(is_wp_error(TAP_Follows::follow($u1_id, 'bogus', 1)), 'invalid target type is rejected');

tap_t_assert(true === TAP_Follows::follow($u2_id, 'user', $u1_id), 'can follow a public traveller');
tap_t_assert(TAP_Follows::is_following($u2_id, 'user', $u1_id), 'follow row exists');
tap_t_assert(1 === TAP_Follows::count_followers('user', $u1_id), 'follower count is 1');
tap_t_assert(1 === TAP_Follows::count_following($u2_id, 'user'), 'following count is 1');
TAP_Follows::follow($u2_id, 'user', $u1_id);
tap_t_assert(1 === TAP_Follows::count_followers('user', $u1_id), 'duplicate follow is idempotent');

tap_t_assert(true === TAP_Follows::follow($u1_id, 'agency', $agency_id), 'can follow an agency');
tap_t_assert(1 === TAP_Follows::count_followers('agency', $agency_id), 'agency follower count is 1');
tap_t_assert([(int) $agency_id] === TAP_Follows::following_ids($u1_id, 'agency'), 'following_ids lists the agency');

$toggled = TAP_Follows::toggle($u2_id, 'user', $u1_id);
tap_t_assert(is_array($toggled) && false === $toggled['following'] && 0 === $toggled['followers'], 'toggle unfollows and returns the new count');
TAP_Follows::follow($u2_id, 'user', $u1_id);

/* --- 4) follow button --------------------------------------------------------- */
wp_set_current_user(0);
$guest_btn = TAP_Follows::button('user', $u1_id);
tap_t_assert(false !== strpos($guest_btn, 'wp-login.php') && false === strpos($guest_btn, 'tap-follow-btn'), 'guest sees a login link instead of a follow button');
wp_set_current_user($u2_id);
$btn = TAP_Follows::button('user', $u1_id);
tap_t_assert(false !== strpos($btn, 'tap-follow-btn') && false !== strpos($btn, 'data-follow-type="user"') && false !== strpos($btn, 'aria-pressed="true"'), 'following state is reflected in the button');
tap_t_assert('' === TAP_Follows::button('user', $u2_id), 'own profile has no follow button');
TAP_Follows::unfollow($u2_id, 'user', $u1_id);
$btn2 = TAP_Follows::button('user', $u1_id);
tap_t_assert(false !== strpos($btn2, 'aria-pressed="false"'), 'not-following state is reflected in the button');
TAP_Follows::follow($u2_id, 'user', $u1_id);

/* --- 5) dashboard UI ----------------------------------------------------------- */
wp_set_current_user($u1_id);
$_GET['seccion'] = 'profile';
$profile_html = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($profile_html, 'tap-social-profile-form'), 'dashboard renders the public profile form');
tap_t_assert(false !== strpos($profile_html, 'tap-public-slug') && false !== strpos($profile_html, 'tap-public-bio') && false !== strpos($profile_html, 'tap-public-city'), 'dashboard has slug, city and bio inputs');
unset($_GET['seccion']);
$overview_html = TAP_Front_Dash::render([]);
tap_t_assert(false !== strpos($overview_html, 'tap-social-following'), 'overview renders the following section');
tap_t_assert(false !== strpos($overview_html, 'data-follow-type="agency" data-follow-target="' . (int) $agency_id . '"'), 'overview lists the followed agency with its unfollow button');

/* --- 6) REST API --------------------------------------------------------------- */
wp_set_current_user(0);
$resp = tap_t_rest('GET', '/tap/v1/users/' . $enabled['slug']);
tap_t_assert(200 === $resp->get_status(), 'REST public profile responds 200');
$data = tap_t_rest_data($resp);
tap_t_assert(get_userdata($u1_id)->display_name === ($data['name'] ?? ''), 'REST profile returns the display name');
tap_t_assert(false === strpos((string) wp_json_encode($data), get_userdata($u1_id)->user_email), 'REST profile never exposes the email');
tap_t_assert(null === ($data['is_following'] ?? null), 'guest REST profile has no is_following');

$resp = tap_t_rest('GET', '/tap/v1/users/' . $u1_id . '/followers');
tap_t_assert(200 === $resp->get_status() && isset(tap_t_rest_data($resp)['followers']), 'REST followers list responds by user id');
$resp = tap_t_rest('GET', '/tap/v1/users/' . $enabled['slug'] . '/followers');
tap_t_assert(200 === $resp->get_status() && isset(tap_t_rest_data($resp)['followers']), 'REST followers list resolves a slug');
$resp = tap_t_rest('GET', '/tap/v1/users/' . $enabled['slug'] . '/following');
tap_t_assert(200 === $resp->get_status() && isset(tap_t_rest_data($resp)['following_agencies']), 'REST following list resolves a slug');
$resp = tap_t_rest('GET', '/tap/v1/users/' . $u1_id . '/following');
tap_t_assert(200 === $resp->get_status() && isset(tap_t_rest_data($resp)['following_agencies']), 'REST following list responds');

wp_set_current_user(0);
$resp = tap_t_rest('POST', '/tap/v1/users/' . $u1_id . '/follow');
tap_t_assert(in_array($resp->get_status(), [401, 403], true), 'anonymous REST follow is rejected');
$resp = tap_t_rest('GET', '/tap/v1/users/' . sanitize_title(get_userdata($u2_id)->user_login));
tap_t_assert(404 === $resp->get_status(), 'REST private profile is 404');

wp_set_current_user($u2_id);
$resp = tap_t_rest('DELETE', '/tap/v1/users/' . $u1_id . '/follow');
tap_t_assert(200 === $resp->get_status() && false === (tap_t_rest_data($resp)['following'] ?? null), 'authenticated REST unfollow works');
tap_t_assert(!TAP_Follows::is_following($u2_id, 'user', $u1_id), 'REST unfollow removed the row');
$resp = tap_t_rest('POST', '/tap/v1/users/' . $u1_id . '/follow');
tap_t_assert(200 === $resp->get_status() && true === (tap_t_rest_data($resp)['following'] ?? null), 'authenticated REST follow works');
$resp = tap_t_rest('DELETE', '/tap/v1/agencies/' . $agency_id . '/follow');
tap_t_assert(200 === $resp->get_status() && false === (tap_t_rest_data($resp)['following'] ?? null), 'authenticated REST agency unfollow works');

wp_set_current_user(0);
$resp = tap_t_rest('GET', '/tap/v1/users/' . $enabled['slug']);
tap_t_assert(200 === $resp->get_status() && null === (tap_t_rest_data($resp)['is_following'] ?? null), 'guest profile response keeps is_following null even when logged out');

/* --- 7) template routing & assets ---------------------------------------------- */
set_query_var('tap_traveler', $enabled['slug']);
$tpl = TAP_Social_Profiles::maybe_template('theme-page.php');
tap_t_assert(false !== strpos($tpl, 'templates/social/traveler-profile.php'), 'template_include routes /viajero/{slug}/ to the profile template');
set_query_var('tap_traveler', '');
tap_t_assert('theme-page.php' === TAP_Social_Profiles::maybe_template('theme-page.php'), 'other routes keep their own template');

$social_css = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/assets/css/social.css');
$social_js  = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/assets/js/social.js');
tap_t_assert(false !== strpos($social_css, '.tap-social-profile') && false !== strpos($social_css, 'html.dark .tap-social-hero'), 'social CSS covers the public profile and dark mode');
tap_t_assert(false !== strpos($social_js, "action: 'tap_follow_toggle'") && false !== strpos($social_js, "action: 'tap_social_profile_save'"), 'social.js talks to the AJAX handlers');
tap_t_assert(false !== has_action('wp_ajax_tap_follow_toggle', ['TAP_Ajax_Dash', 'ajax_follow_toggle']), 'follow AJAX handler is registered');
tap_t_assert(false !== has_action('wp_ajax_tap_social_profile_save', ['TAP_Ajax_Dash', 'ajax_social_profile_save']), 'profile AJAX handler is registered');
$main_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/travel-agency-platform.php');
tap_t_assert(false !== strpos($main_src, 'TAP_Social_Profiles::init()') && false !== strpos($main_src, 'TAP_Follows::init()'), 'social classes are initialized by the plugin');

/* --- 8) privacy export/erase -------------------------------------------------- */
$export = TAP_Privacy::export_personal_data(get_userdata($u1_id)->user_email);
tap_t_assert(false !== strpos((string) wp_json_encode($export), 'tap_social'), 'privacy export includes the social profile group');
TAP_Follows::follow($u2_id, 'user', $u1_id);
TAP_Privacy::erase_personal_data(get_userdata($u2_id)->user_email);
tap_t_assert(0 === TAP_Follows::count_followers('user', $u1_id), 'erasing a user removes their follows');
tap_t_assert(!TAP_Social_Profiles::is_public($u2_id), 'erasing a user removes their public profile meta');

/* --- cleanup ------------------------------------------------------------------ */
if ($rl_key) { delete_transient($rl_key); }
$wpdb->delete($wpdb->prefix . 'tap_follows', ['follower_id' => (int) $u1_id]);
$wpdb->delete($wpdb->prefix . 'tap_follows', ['follower_id' => (int) $u2_id]);
$wpdb->delete($wpdb->prefix . 'tap_follows', ['target_id' => (int) $u1_id]);
$wpdb->delete($wpdb->prefix . 'tap_follows', ['target_id' => (int) $agency_id]);
wp_set_current_user($orig_uid);
foreach ($cleanup_users as $uid) { wp_delete_user($uid); }
foreach ($cleanup_posts as $pid) { wp_delete_post($pid, true); }
tap_t_cleanup_test_consents();
tap_t_finish();
