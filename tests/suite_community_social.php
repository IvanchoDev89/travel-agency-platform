<?php
/**
 * suite_community_social.php — Community Phase 3: activity feed, follower
 * notifications, custom avatar, block/report and agency followers panel.
 * FUNCTIONAL: real users, real attachments, real emails (captured) and REST.
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$orig_uid = get_current_user_id();
$sfx = tap_t_suffix();

$make_user = static function ($login, $name, $role = 'tap_client') use ($sfx) {
    return wp_insert_user([
        'user_login'   => $login . '_' . $sfx,
        'user_pass'    => tap_t_unique_pass(),
        'user_email'   => $login . '_' . $sfx . '@example.test',
        'role'          => $role,
        'display_name' => $name,
    ]);
};

$u1_id = $make_user('cs1', 'Viajero Uno ' . $sfx);
$u2_id = $make_user('cs2', 'Viajero Dos ' . $sfx);
$agency_owner_id = $make_user('csa', 'Agencia Owner ' . $sfx, 'tap_agency_admin');
$service_id = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => 'Tour Feed ' . $sfx]);
$agency_id = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'Agencia Feed ' . $sfx]);
if ((int) $agency_id > 0) {
    update_post_meta((int) $agency_id, '_tap_agency_user_id', (int) $agency_owner_id);
    if (class_exists('TAP_Approval')) { TAP_Approval::approve((int) $agency_id); }
}

TAP_Social_Profiles::save_settings((int) $u1_id, ['enabled' => true, 'slug' => 'cs1-' . $sfx, 'city' => 'San José', 'bio' => 'Perfil de prueba uno']);
TAP_Social_Profiles::save_settings((int) $u2_id, ['enabled' => true, 'slug' => 'cs2-' . $sfx, 'city' => 'Cartago', 'bio' => 'Perfil de prueba dos']);
$u1_slug = TAP_Social_Profiles::slug((int) $u1_id);
$u2_slug = TAP_Social_Profiles::slug((int) $u2_id);

/* --- 1) activity feed merges recommendations and approved reviews ------------ */
$wpdb->insert(TAP_Community::table(), [
    'user_id' => (int) $u2_id, 'service_type' => 'tap_tour', 'service_id' => (int) $service_id,
    'created_at' => gmdate('Y-m-d H:i:s', time() - 120),
]);
$wpdb->insert($wpdb->prefix . 'tap_reviews', [
    'service_type' => 'tap_tour', 'service_id' => (int) $service_id, 'user_id' => (int) $u2_id,
    'booking_id' => 0, 'is_verified' => 1, 'rating' => 5, 'title' => 'Increíble',
    'content' => 'Reseña de feed ' . $sfx, 'images' => '', 'is_approved' => 1,
    'created_at' => gmdate('Y-m-d H:i:s', time() - 60),
]);
$review_id = (int) $wpdb->insert_id;

$feed = TAP_Community::activity_feed(12);
$types = array_column($feed, 'type');
tap_t_assert(in_array('recommend', $types, true), 'activity feed includes recommendations');
tap_t_assert(in_array('review', $types, true), 'activity feed includes approved reviews');
tap_t_assert('review' === $types[0], 'activity feed is ordered newest first');
$feed_html = TAP_Community::shortcode_community([]);
tap_t_assert(false !== strpos($feed_html, 'Actividad reciente'), 'community page renders the activity feed');
tap_t_assert(false !== strpos($feed_html, 'Tour Feed ' . $sfx), 'activity feed shows the service title');
$resp = tap_t_rest('GET', '/tap/v1/community');
$data = tap_t_rest_data($resp);
tap_t_assert(200 === $resp->get_status() && isset($data['activity']) && is_array($data['activity']), 'community REST includes the activity feed');

/* --- 2) in-site follower notifications (email captured, no real send) ------- */
$mails = [];
$mail_filter = static function ($return, $atts) use (&$mails) {
    $mails[] = $atts;
    return true;
};
add_filter('pre_wp_mail', $mail_filter, 10, 2);

tap_t_assert(true === TAP_Follows::follow((int) $u2_id, 'user', (int) $u1_id), 'u2 can follow u1');
tap_t_assert(count($mails) >= 1, 'following a user sends a notification');
$last = end($mails);
tap_t_assert(is_array($last) && !empty($last['to']) && $last['to'] === get_userdata((int) $u1_id)->user_email, 'follower notification goes to the followed user');
tap_t_assert(false !== stripos((string) $last['subject'], 'Nuevo seguidor') && false !== strpos((string) $last['subject'], get_userdata((int) $u2_id)->display_name), 'notification subject names the new follower');
tap_t_assert(false !== strpos((string) $last['message'], get_userdata((int) $u2_id)->display_name), 'notification body names the new follower');
$before_count = count($mails);
TAP_Follows::follow((int) $u2_id, 'user', (int) $u1_id);
tap_t_assert(count($mails) === $before_count, 'duplicate follow does not resend the notification');

$before_count = count($mails);
tap_t_assert(true === TAP_Follows::follow((int) $u1_id, 'agency', (int) $agency_id), 'traveller can follow an agency');
$last = end($mails);
tap_t_assert(count($mails) > $before_count && $last['to'] === get_userdata((int) $agency_owner_id)->user_email, 'agency owner is notified when their agency gets a follower');

/* --- 3) custom avatar ------------------------------------------------------- */
$png_base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFElEQVR4nGP8z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg==';
$tmp_avatar = wp_tempnam('tap-avatar.png');
file_put_contents($tmp_avatar, base64_decode($png_base64));
$bad_mime = TAP_Social_Profiles::store_avatar_file((int) $u1_id, $tmp_avatar, 'application/x-php');
tap_t_assert(is_wp_error($bad_mime), 'avatar rejects a non-image mime type');
$bad_upload = TAP_Social_Profiles::save_avatar_upload((int) $u1_id, ['name' => 'shell.php', 'tmp_name' => $tmp_avatar, 'size' => 100, 'error' => 0]);
tap_t_assert(is_wp_error($bad_upload), 'avatar upload rejects a non-image file');
$stored = TAP_Social_Profiles::store_avatar_file((int) $u1_id, $tmp_avatar, 'image/png');
tap_t_assert(is_array($stored) && !empty($stored['id']) && !empty($stored['url']), 'avatar is stored as an attachment');
$avatar_id = (int) ($stored['id'] ?? 0);
tap_t_assert($avatar_id > 0 && TAP_Social_Profiles::avatar_id((int) $u1_id) === $avatar_id, 'avatar id is saved in user meta');
$avatar_url = (string) get_avatar_url((int) $u1_id, ['size' => 96]);
tap_t_assert(false !== strpos($avatar_url, '/wp-content/uploads/'), 'get_avatar_url returns the uploaded avatar');
$prof = TAP_Social_Profiles::profile((int) $u1_id);
tap_t_assert($prof && $prof['avatar'] === $avatar_url, 'public profile uses the uploaded avatar');
tap_t_assert(false === strpos($avatar_url, 'gravatar.com'), 'uploaded avatar never uses Gravatar');
$card_uploaded = TAP_Social_Profiles::public_card((int) $u1_id);
tap_t_assert($card_uploaded && $card_uploaded['avatar'] === $avatar_url, 'public card uses the uploaded avatar');
$removed = TAP_Social_Profiles::remove_avatar((int) $u1_id);
tap_t_assert(0 === TAP_Social_Profiles::avatar_id((int) $u1_id), 'remove_avatar clears the meta');
tap_t_assert(null === get_post($avatar_id), 'remove_avatar deletes the owned attachment');
$prof_default = TAP_Social_Profiles::profile((int) $u1_id);
tap_t_assert($prof_default && false === strpos((string) $prof_default['avatar'], 'gravatar.com'), 'public profile fallback does not expose a Gravatar email hash');
tap_t_assert($prof_default && 0 === strpos((string) $prof_default['avatar'], home_url('/')), 'public profile fallback avatar is served locally');
$public_keys = $prof_default ? array_keys($prof_default) : [];
tap_t_assert(!in_array('email', $public_keys, true) && !in_array('user_email', $public_keys, true) && !in_array('user_login', $public_keys, true) && !in_array('user_pass', $public_keys, true), 'public profile payload has no private account keys');
if (file_exists($tmp_avatar)) { unlink($tmp_avatar); }

/* --- 4) block/unblock ------------------------------------------------------- */
tap_t_assert(is_wp_error(TAP_Social_Profiles::block((int) $u1_id, (int) $u1_id)), 'cannot block yourself');
tap_t_assert(true === TAP_Social_Profiles::block((int) $u2_id, (int) $u1_id), 'a user can block another user');
tap_t_assert(TAP_Social_Profiles::is_blocked((int) $u2_id, (int) $u1_id), 'block is stored');
tap_t_assert(!TAP_Follows::is_following((int) $u2_id, 'user', (int) $u1_id) && !TAP_Follows::is_following((int) $u1_id, 'user', (int) $u2_id), 'blocking removes follows in both directions');
wp_set_current_user((int) $u1_id);
tap_t_assert(null === TAP_Social_Profiles::get_by_slug($u2_slug), 'a blocked user cannot view the blocker profile');
tap_t_assert(null === TAP_Social_Profiles::public_card((int) $u2_id), 'a blocked user is hidden from lists');
$blocked_follow = TAP_Follows::follow((int) $u1_id, 'user', (int) $u2_id);
tap_t_assert(is_wp_error($blocked_follow), 'a blocked user cannot follow the blocker');
wp_set_current_user(0);
tap_t_assert(true === TAP_Social_Profiles::unblock((int) $u2_id, (int) $u1_id), 'a user can unblock another user');
tap_t_assert(!TAP_Social_Profiles::is_blocked((int) $u2_id, (int) $u1_id), 'block is removed');
tap_t_assert(true === TAP_Follows::follow((int) $u1_id, 'user', (int) $u2_id), 'after unblocking the user can follow again');

/* --- 5) report + moderation ------------------------------------------------ */
tap_t_assert(is_wp_error(TAP_Social_Profiles::report((int) $u1_id, (int) $u2_id, '   ')), 'empty report reason is rejected');
tap_t_assert(is_wp_error(TAP_Social_Profiles::report((int) $u1_id, (int) $u1_id, 'self')), 'cannot report yourself');
$report_id = TAP_Social_Profiles::report((int) $u1_id, (int) $u2_id, 'Perfil con spam ' . $sfx);
tap_t_assert(is_int($report_id) && $report_id > 0, 'a user can report a profile');
$report_id_2 = TAP_Social_Profiles::report((int) $u1_id, (int) $u2_id, 'Perfil con spam actualizado ' . $sfx);
tap_t_assert($report_id === $report_id_2, 'duplicate pending reports update the same row');
$pending = TAP_Social_Profiles::reports('pending');
$mine = array_values(array_filter($pending, static function ($r) use ($report_id) { return (int) $r->id === (int) $report_id; }));
tap_t_assert(count($mine) === 1 && (int) $mine[0]->target_user_id === (int) $u2_id, 'pending report is listed for moderators');
$mod_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-dashboard-content.php');
tap_t_assert(false !== strpos($mod_src, 'Reportes de perfiles públicos') && false !== strpos($mod_src, 'report_action='), 'moderation page renders profile reports with actions');
tap_t_assert(true === TAP_Social_Profiles::update_report((int) $report_id, 'dismissed'), 'moderator can dismiss a report');
$pending_after = array_values(array_filter(TAP_Social_Profiles::reports('pending'), static function ($r) use ($report_id) { return (int) $r->id === (int) $report_id; }));
tap_t_assert(0 === count($pending_after), 'dismissed report leaves the pending queue');

/* --- 6) agency followers panel ----------------------------------------------- */
$agency_html = TAP_Front_Dash_Agency::agency_profile(get_userdata((int) $agency_owner_id));
tap_t_assert(false !== strpos($agency_html, 'tap-agency-followers-card'), 'agency profile renders the followers card');
tap_t_assert(false !== strpos($agency_html, 'Seguidores') && false !== strpos($agency_html, 'Viajero Uno ' . $sfx), 'followers card lists public followers');
tap_t_assert(false !== strpos($agency_html, '/viajero/' . $u1_slug . '/'), 'followers card links to the follower public profile');

/* --- 6b) leaderboard never exposes Gravatar hashes ---------------------------- */
$wpdb->insert(TAP_Customer_Referrals::table(), [
    'referrer_user_id' => (int) $u1_id, 'referred_user_id' => (int) $u2_id,
    'referral_code' => TAP_Customer_Referrals::code_for_user((int) $u1_id),
    'booking_id' => null, 'status' => 'rewarded', 'points_awarded' => 40,
]);
$lb_html = do_shortcode('[tap_referral_leaderboard]');
tap_t_assert(false !== strpos($lb_html, 'default-avatar.svg'), 'leaderboard uses the local fallback avatar');
tap_t_assert(false === strpos($lb_html, 'gravatar.com'), 'leaderboard never exposes Gravatar email hashes');
$wpdb->delete(TAP_Customer_Referrals::table(), ['referrer_user_id' => (int) $u1_id]);

/* --- 7) AJAX/JS/CSS wiring --------------------------------------------------- */
foreach (['tap_social_avatar_upload', 'tap_social_avatar_remove', 'tap_block_toggle', 'tap_report_profile'] as $action) {
    tap_t_assert(false !== has_action('wp_ajax_' . $action), 'AJAX handler registered: ' . $action);
}
$social_js = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/assets/js/social.js');
foreach (['tap_social_avatar_upload', 'tap_social_avatar_remove', 'tap_block_toggle', 'tap_report_profile'] as $action) {
    tap_t_assert(false !== strpos($social_js, "'" . $action . "'"), 'social.js calls: ' . $action);
}
$social_css = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/assets/css/social.css');
tap_t_assert(false !== strpos($social_css, '.tap-social-avatar-row') && false !== strpos($social_css, '.tap-report-box'), 'social CSS covers avatar and report controls');

/* --- 8) privacy export/erase ------------------------------------------------- */
$export = TAP_Privacy::export_personal_data(get_userdata((int) $u1_id)->user_email);
$export_json = (string) wp_json_encode($export);
tap_t_assert(false !== strpos($export_json, 'tap_social'), 'privacy export includes social data');
TAP_Follows::follow((int) $u1_id, 'user', (int) $u2_id);
TAP_Social_Profiles::block((int) $u1_id, (int) $u2_id);
TAP_Privacy::erase_personal_data(get_userdata((int) $u1_id)->user_email);
tap_t_assert(!TAP_Social_Profiles::is_blocked((int) $u1_id, (int) $u2_id), 'erasing a user removes their block list');
tap_t_assert(0 === (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . TAP_Social_Profiles::reports_table() . ' WHERE reporter_id = %d OR target_user_id = %d', (int) $u1_id, (int) $u1_id)), 'erasing a user removes their profile reports');

/* --- cleanup ----------------------------------------------------------------- */
remove_filter('pre_wp_mail', $mail_filter, 10);
$all_ids = [(int) $u1_id, (int) $u2_id, (int) $agency_owner_id];
$in = implode(',', $all_ids);
$wpdb->query("DELETE FROM " . TAP_Community::table() . " WHERE user_id IN ({$in})");
$wpdb->query("DELETE FROM " . TAP_Follows::table() . " WHERE follower_id IN ({$in}) OR target_id IN ({$in})");
$wpdb->query("DELETE FROM " . TAP_Social_Profiles::reports_table() . " WHERE reporter_id IN ({$in}) OR target_user_id IN ({$in})");
$wpdb->query("DELETE FROM {$wpdb->prefix}tap_loyalty_points WHERE user_id IN ({$in})");
$wpdb->delete($wpdb->prefix . 'tap_reviews', ['id' => (int) $review_id]);
foreach ($all_ids as $uid) {
    if ($uid > 0) {
        wp_set_current_user($uid);
        TAP_Social_Profiles::remove_avatar($uid);
        wp_delete_user($uid);
    }
}
wp_delete_post((int) $service_id, true);
wp_delete_post((int) $agency_id, true);
wp_set_current_user($orig_uid);
tap_t_cleanup_test_consents();
tap_t_finish();
