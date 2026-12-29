<?php
/**
 * suite_community.php — Community Phase 2: recommendations, points for
 * verified activity, badges, leaderboard, registration attribution and the
 * public /comunidad/ hub.
 * FUNCTIONAL: real users, real tables, real rendered shortcodes and REST.
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$orig_uid = get_current_user_id();
$sfx = tap_t_suffix();
$cleanup_users = [];
$cleanup_posts = [];
$cleanup_bookings = [];
$cleanup_reviews = [];

$make_user = static function ($login, $name) use ($sfx) {
    return wp_insert_user([
        'user_login'   => $login . '_' . $sfx,
        'user_pass'    => tap_t_unique_pass(),
        'user_email'   => $login . '_' . $sfx . '@example.test',
        'role'          => 'tap_client',
        'display_name' => $name,
    ]);
};

$ref_id  = $make_user('cref', 'Socio Referidor ' . $sfx);
$trav_id = $make_user('ctrav', 'Viajero Invitado ' . $sfx);
$new_id  = $make_user('cnew', 'Nuevo Invitado ' . $sfx);
foreach ([$ref_id, $trav_id, $new_id] as $uid) {
    if (is_int($uid) && $uid > 0) {
        $cleanup_users[] = $uid;
    }
}

$service_id = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => 'Tour Comunidad ' . $sfx]);
$draft_id   = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'draft', 'post_title' => 'Borrador Comunidad ' . $sfx]);
$agency_id  = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'Agencia Comunidad ' . $sfx]);
foreach ([$service_id, $draft_id, $agency_id] as $pid) {
    if ((int) $pid > 0) {
        $cleanup_posts[] = (int) $pid;
    }
}
if ((int) $agency_id > 0 && class_exists('TAP_Approval')) {
    TAP_Approval::approve((int) $agency_id);
}

/* --- 1) schema and community page ------------------------------------------- */
tap_t_assert(
    $wpdb->prefix . 'tap_recommendations' === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . 'tap_recommendations')),
    'recommendations table exists'
);
$community_page = get_page_by_path('comunidad');
tap_t_assert($community_page && false !== strpos((string) $community_page->post_content, '[tap_community]'), 'community page exists with the shortcode');

/* --- 2) recommendations ------------------------------------------------------ */
tap_t_assert(is_wp_error(TAP_Community::recommend(0, (int) $service_id)), 'anonymous user cannot recommend');
tap_t_assert(is_wp_error(TAP_Community::recommend((int) $trav_id, (int) $draft_id)), 'draft service cannot be recommended');
tap_t_assert(is_wp_error(TAP_Community::recommend((int) $trav_id, 999999)), 'missing service cannot be recommended');

$rec_id = TAP_Community::recommend((int) $trav_id, (int) $service_id);
tap_t_assert(is_int($rec_id) && $rec_id > 0, 'logged-in user can recommend a published service');
tap_t_assert(TAP_Community::has_recommended((int) $trav_id, (int) $service_id), 'has_recommended reflects the row');
$rec_id_2 = TAP_Community::recommend((int) $trav_id, (int) $service_id);
tap_t_assert($rec_id === $rec_id_2 && 1 === TAP_Community::count_for_user((int) $trav_id), 'recommend is idempotent per user and service');

$recs = TAP_Community::for_user((int) $trav_id, 10);
tap_t_assert(1 === count($recs) && (int) $recs[0]['service_id'] === (int) $service_id, 'for_user returns the recommended service');
tap_t_assert('Tour Comunidad ' . $sfx === $recs[0]['title'], 'for_user returns the service title');
$ref_code = TAP_Customer_Referrals::code_for_user((int) $trav_id);
$rec_url = TAP_Community::recommendation_url((int) $trav_id, (int) $service_id);
tap_t_assert(false !== strpos($rec_url, 'ref=' . $ref_code) && false !== strpos($rec_url, 'service=' . (int) $service_id), 'recommendation URL carries the referral code and service id');

/* --- 3) recommend box -------------------------------------------------------- */
wp_set_current_user((int) $trav_id);
$box = TAP_Community::recommend_box((int) $service_id);
tap_t_assert(false !== strpos($box, 'tap-recommend-btn') && false !== strpos($box, 'data-recommended="1"'), 'recommend box shows the already-recommended state');
tap_t_assert(false !== strpos($box, 'class="tap-recommend-share" data-service-id="' . (int) $service_id . '"'), 'recommend box shows the share row for the owner');
tap_t_assert(false !== strpos($box, 'data-tap-copy="' . esc_attr($rec_url) . '"'), 'recommend box offers the share URL');
wp_set_current_user(0);
$guest_box = TAP_Community::recommend_box((int) $service_id);
tap_t_assert(false !== strpos($guest_box, 'wp-login.php') && false === strpos($guest_box, 'tap-recommend-btn'), 'guest sees a login link instead of the recommend button');

/* --- 4) profile completion points (once) ------------------------------------- */
$cfg = TAP_Community::points_config();
tap_t_assert(TAP_Community::award_profile_points((int) $trav_id) === 0, 'private profile gets no points');
$save_incomplete = TAP_Social_Profiles::save_settings((int) $trav_id, ['enabled' => true, 'slug' => '', 'city' => '', 'bio' => '']);
tap_t_assert(is_array($save_incomplete) && 0 === (int) ($save_incomplete['points_awarded'] ?? 0), 'incomplete public profile gets no points');
$bal0 = TAP_Loyalty::balance((int) $trav_id);
$save_complete = TAP_Social_Profiles::save_settings((int) $trav_id, ['enabled' => true, 'slug' => '', 'city' => 'San José', 'bio' => 'Me encanta viajar por Costa Rica']);
tap_t_assert(is_array($save_complete) && (int) $cfg['profile'] === (int) ($save_complete['points_awarded'] ?? 0), 'completing the public profile awards the configured points');
tap_t_assert(TAP_Loyalty::balance((int) $trav_id) === $bal0 + (int) $cfg['profile'], 'profile points reach the loyalty balance');
$save_again = TAP_Social_Profiles::save_settings((int) $trav_id, ['enabled' => true, 'slug' => '', 'city' => 'San José', 'bio' => 'Me encanta viajar por Costa Rica']);
tap_t_assert(0 === (int) ($save_again['points_awarded'] ?? 0) && TAP_Loyalty::balance((int) $trav_id) === $bal0 + (int) $cfg['profile'], 'profile points are awarded only once');

/* --- 5) review points + clawback ------------------------------------------- */
$wpdb->insert($wpdb->prefix . 'tap_reviews', [
    'service_type' => 'tap_tour', 'service_id' => (int) $service_id, 'user_id' => (int) $trav_id,
    'booking_id' => 0, 'is_verified' => 1, 'rating' => 5, 'title' => 'Muy bueno',
    'content' => 'Excelente tour ' . $sfx, 'images' => '', 'is_approved' => 1,
]);
$review_id = (int) $wpdb->insert_id;
$cleanup_reviews[] = $review_id;
$bal1 = TAP_Loyalty::balance((int) $trav_id);
$awarded = TAP_Community::on_review_status_changed($review_id, true);
tap_t_assert($awarded === (int) $cfg['review'] && TAP_Loyalty::balance((int) $trav_id) === $bal1 + (int) $cfg['review'], 'approved verified review awards points');
tap_t_assert(0 === TAP_Community::on_review_status_changed($review_id, true) && TAP_Loyalty::balance((int) $trav_id) === $bal1 + (int) $cfg['review'], 'review points are idempotent');
$wpdb->update($wpdb->prefix . 'tap_reviews', ['is_approved' => 0], ['id' => $review_id]);
$revoked = TAP_Community::on_review_status_changed($review_id, false);
tap_t_assert($revoked === (int) $cfg['review'] && TAP_Loyalty::balance((int) $trav_id) === $bal1, 'unapproving a review removes its points');
tap_t_assert(0 === TAP_Community::on_review_status_changed($review_id, false), 'review clawback is idempotent');

$wpdb->insert($wpdb->prefix . 'tap_reviews', [
    'service_type' => 'tap_tour', 'service_id' => (int) $service_id, 'user_id' => (int) $trav_id,
    'booking_id' => 0, 'is_verified' => 1, 'rating' => 5, 'title' => 'Con foto',
    'content' => 'Excelente con foto ' . $sfx, 'images' => '123', 'is_approved' => 1,
]);
$review_photo_id = (int) $wpdb->insert_id;
$cleanup_reviews[] = $review_photo_id;
$bal2 = TAP_Loyalty::balance((int) $trav_id);
$photo_awarded = TAP_Community::on_review_status_changed($review_photo_id, true);
tap_t_assert($photo_awarded === (int) $cfg['review'] + (int) $cfg['photo'] && TAP_Loyalty::balance((int) $trav_id) === $bal2 + (int) $cfg['review'] + (int) $cfg['photo'], 'review with photo gets the photo bonus');

$wpdb->insert($wpdb->prefix . 'tap_reviews', [
    'service_type' => 'tap_tour', 'service_id' => (int) $service_id, 'user_id' => (int) $trav_id,
    'booking_id' => 0, 'is_verified' => 0, 'rating' => 4, 'title' => 'Sin verificar',
    'content' => 'Sin reserva ' . $sfx, 'images' => '', 'is_approved' => 1,
]);
$review_unverified_id = (int) $wpdb->insert_id;
$cleanup_reviews[] = $review_unverified_id;
tap_t_assert(0 === TAP_Community::award_review_points($review_unverified_id), 'unverified review earns no points');
foreach (['class-dashboard-content.php', 'class-moderation.php', 'class-ajax-dash.php'] as $hook_file) {
    $src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/' . $hook_file);
    tap_t_assert(false !== strpos($src, 'TAP_Community::on_review_status_changed'), 'review status hook wired in ' . $hook_file);
}
$admin_ids = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ids']);
if ($admin_ids) {
    wp_set_current_user((int) $admin_ids[0]);
    ob_start();
    TAP_Customer_Referrals::render_settings_page();
    $settings_html = ob_get_clean();
    tap_t_assert(false !== strpos($settings_html, 'tap_community_points_review') && false !== strpos($settings_html, 'tap_community_points_profile'), 'admin referral settings expose the community point values');
    wp_set_current_user((int) $trav_id);
}

/* --- 6) public profile includes recommendations and community badges -------- */
$profile = TAP_Social_Profiles::profile((int) $trav_id);
tap_t_assert($profile && 1 === count($profile['recommendations']), 'public profile includes the recommendations');
tap_t_assert($profile && (int) $profile['stats']['recommendations'] === 1, 'public profile counts recommendations');
tap_t_assert(false === strpos((string) wp_json_encode($profile), get_userdata((int) $trav_id)->user_email), 'public profile still hides the email');

/* --- 7) badges + leaderboard ------------------------------------------------ */
$ref_code = TAP_Customer_Referrals::code_for_user((int) $ref_id);
$wpdb->insert(TAP_Customer_Referrals::table(), [
    'referrer_user_id' => (int) $ref_id, 'referred_user_id' => (int) $new_id,
    'referral_code' => $ref_code, 'booking_id' => null, 'status' => 'rewarded', 'points_awarded' => 50,
]);
tap_t_assert(in_array('Embajador', TAP_Community::badges((int) $ref_id), true), 'rewarded referral grants the Embajador badge');
$ref_slug = 'socio-' . strtolower($sfx);
TAP_Social_Profiles::save_settings((int) $ref_id, ['enabled' => true, 'slug' => $ref_slug, 'city' => 'Liberia', 'bio' => 'Socio de la comunidad']);
$lb = do_shortcode('[tap_referral_leaderboard]');
tap_t_assert(false !== strpos($lb, 'Socio Referidor ' . $sfx), 'leaderboard lists the referrer');
tap_t_assert(false !== strpos($lb, '/viajero/' . $ref_slug . '/'), 'leaderboard links to the public profile');
tap_t_assert(false !== strpos($lb, '50 pts'), 'leaderboard shows the points');

$wpdb->insert(TAP_Community::table(), [
    'user_id' => (int) $ref_id, 'service_type' => 'tap_tour', 'service_id' => (int) $service_id,
]);
$org_booking = tap_t_seed_booking(['service_type' => 'tap_tour', 'service_id' => (int) $service_id, 'booking_code' => 'ORG-' . strtoupper($sfx)]);
$cleanup_bookings[] = (int) $org_booking;
$wpdb->insert(TAP_Customer_Referrals::table(), [
    'referrer_user_id' => (int) $ref_id, 'referred_user_id' => (int) $trav_id,
    'referral_code' => $ref_code, 'booking_id' => (int) $org_booking, 'status' => 'booked',
]);
tap_t_assert(in_array('Organizador', TAP_Community::badges((int) $ref_id), true), 'recommendation converted through a referral grants the Organizador badge');

/* --- 8) registration attribution -------------------------------------------- */
wp_set_current_user(0);
$_POST['tap_registration_ref'] = $ref_code;
$reg_login = 'cinv_' . $sfx;
$reg_id = wp_insert_user([
    'user_login' => $reg_login,
    'user_pass'  => tap_t_unique_pass(),
    'user_email' => $reg_login . '@example.test',
    'role'       => 'tap_client',
    'display_name' => 'Invitado por Código ' . $sfx,
]);
unset($_POST['tap_registration_ref']);
if (is_int($reg_id) && $reg_id > 0) {
    $cleanup_users[] = (int) $reg_id;
    $reg_row = $wpdb->get_row($wpdb->prepare(
        'SELECT * FROM ' . TAP_Customer_Referrals::table() . " WHERE referred_user_id = %d AND status = 'registered' ORDER BY id ASC LIMIT 1",
        (int) $reg_id
    ));
    tap_t_assert($reg_row && (int) $reg_row->referrer_user_id === (int) $ref_id && null === $reg_row->booking_id, 'registration with a referral code records the invited user');
    tap_t_assert((int) get_user_meta((int) $reg_id, '_tap_referred_by', true) === (int) $ref_id, 'invited user stores the referrer');
    $reg_booking = tap_t_seed_booking(['service_type' => 'tap_tour', 'service_id' => (int) $service_id, 'client_id' => (int) $reg_id, 'booking_code' => 'INV-' . strtoupper($sfx)]);
    $cleanup_bookings[] = (int) $reg_booking;
    $row_id = TAP_Customer_Referrals::on_booking_created((int) $reg_booking, (int) $reg_id, $ref_code, (int) $ref_id, 10.0);
    tap_t_assert($reg_row && $row_id === (int) $reg_row->id, 'booking reuses the registered referral row instead of duplicating it');
    $reg_row_after = $row_id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . TAP_Customer_Referrals::table() . ' WHERE id = %d', (int) $row_id)) : null;
    tap_t_assert($reg_row_after && 'booked' === $reg_row_after->status && (int) $reg_row_after->booking_id === (int) $reg_booking, 'registered referral becomes a booked referral');
} else {
    tap_t_assert(false, 'could not create invited user fixture');
}
tap_t_assert(__('Registrado', 'travel-agency-platform') === TAP_Customer_Referrals::status_label('registered'), 'referral status labels are translated');

/* --- 9) /comunidad/ shortcode + REST ---------------------------------------- */
wp_set_current_user((int) $trav_id);
$_GET = [];
$html = do_shortcode('[tap_community]');
tap_t_assert(false !== strpos($html, 'tap-community') && false !== strpos($html, 'Comunidad de viajeros'), 'community shortcode renders the hub');
tap_t_assert(false !== strpos($html, 'Viajero Invitado ' . $sfx), 'community hub lists public travellers');
tap_t_assert(false !== strpos($html, 'Tour Comunidad ' . $sfx), 'community hub lists recent recommendations');
tap_t_assert(false !== strpos($html, 'Top referidores') && false !== strpos($html, 'Socio Referidor ' . $sfx), 'community hub includes the referral leaderboard');
tap_t_assert(false !== strpos($html, 'tap-follow-btn'), 'logged-in visitors get follow buttons on the community hub');

wp_set_current_user(0);
$resp = tap_t_rest('GET', '/tap/v1/community');
tap_t_assert(200 === $resp->get_status(), 'community REST endpoint responds 200');
$data = tap_t_rest_data($resp);
tap_t_assert(is_array($data['travelers'] ?? null) && is_array($data['recent_recommendations'] ?? null), 'community REST returns travellers and recent recommendations');
tap_t_assert(false !== strpos((string) wp_json_encode($data), 'Viajero Invitado ' . $sfx), 'community REST lists public travellers');
tap_t_assert(false !== has_action('wp_ajax_tap_recommend_service', ['TAP_Community', 'ajax_recommend_service']), 'recommend AJAX handler is registered');

/* --- 10) privacy export/erase ------------------------------------------------ */
$export = TAP_Privacy::export_personal_data(get_userdata((int) $trav_id)->user_email);
tap_t_assert(false !== strpos((string) wp_json_encode($export), 'Recomendaciones de servicios'), 'privacy export includes recommendations');
TAP_Privacy::erase_personal_data(get_userdata((int) $trav_id)->user_email);
tap_t_assert(0 === TAP_Community::count_for_user((int) $trav_id), 'erasing a user removes their recommendations');

/* --- cleanup ----------------------------------------------------------------- */
$ids = implode(',', array_map('intval', array_merge($cleanup_users, [$ref_id, $trav_id, $new_id])));
if ($ids) {
    $wpdb->query("DELETE FROM " . TAP_Community::table() . " WHERE user_id IN ({$ids})");
    $wpdb->query("DELETE FROM " . TAP_Follows::table() . " WHERE follower_id IN ({$ids})");
    $wpdb->query("DELETE FROM {$wpdb->prefix}tap_loyalty_points WHERE user_id IN ({$ids})");
    $wpdb->query("DELETE FROM " . TAP_Customer_Referrals::table() . " WHERE referrer_user_id IN ({$ids})");
}
foreach ($cleanup_reviews as $review_id) {
    $wpdb->delete($wpdb->prefix . 'tap_reviews', ['id' => (int) $review_id]);
}
tap_t_cleanup_bookings($cleanup_bookings);
foreach ($cleanup_posts as $pid) {
    wp_delete_post((int) $pid, true);
}
foreach (array_unique(array_map('intval', $cleanup_users)) as $uid) {
    if ($uid > 0) {
        wp_delete_user($uid);
    }
}
wp_set_current_user($orig_uid);
tap_t_cleanup_test_consents();
tap_t_finish();
