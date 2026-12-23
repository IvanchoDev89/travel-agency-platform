<?php
/**
 * suite_automations.php — T4 daily-cron automations: cron registration,
 * payment reminders, pre-arrival messages, post-stay review requests and
 * expiry warnings for plans/promotions, all with the sent-log guard.
 */
require __DIR__ . '/bootstrap.php';
$tap_orig_lang = get_user_meta(get_current_user_id(), 'tap_lang', true);

global $wpdb;
$pref = 'auto_' . substr(md5(microtime(true)), 0, 6) . '_';

// ---- wiring & cron ----
tap_t_assert(class_exists('TAP_Automations'), 'TAP_Automations loaded');
tap_t_assert(false !== wp_next_scheduled('tap_auto_hook'), 'daily tap_auto_hook scheduled');
$sched = wp_get_schedule('tap_auto_hook');
tap_t_assert('daily' === $sched, 'tap_auto_hook uses daily recurrence (got ' . var_export($sched, true) . ')');

// capture outbound mail
$mails = [];
add_filter('pre_wp_mail', function ($null, $atts) use (&$mails) {
    $mails[] = isset($atts['to']) ? $atts['to'] : '';
    return true;
}, 10, 2);

$base = [
    'service_id'   => 37,
    'service_type' => 'tap_accommodation',
    'client_id'    => 0,
    'agency_id'    => 0,
    'total_amount' => 150.00,
    'adults'       => 2,
    'children'     => 0,
];
function auto_booking($wpdb, $base, $extra)
{
    return $extra + $base + ['booking_code' => 'AUTO-' . wp_generate_password(6, false, false), 'created_at' => date('Y-m-d H:i:s')];
}

/**
 * Cron fires each automation once per tick and the batch cursor persists
 * between ticks, so a fixture inserted behind BATCH older rows is never
 * reached by a single call. Drain the backlog the same way cron would.
 */
function tap_drain_automations(callable $fn)
{
    global $wpdb;
    $like  = $wpdb->esc_like('tap_auto_cursor_') . '%';
    $table = $wpdb->options;
    $guard = 200;
    do {
        $fn();
        $left = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE option_name LIKE %s",
            $like
        ));
    } while ($left > 0 && --$guard > 0);
}

// ---- 1) payment reminders ----
update_option('tap_auto_payment_reminders', '1');
update_option('tap_payment_reminder_hours', 12);
update_option('tap_stale_booking_hours', '');
delete_option('tap_auto_sent_pay');

$b1 = auto_booking($wpdb, $base, ['status' => 'pending', 'created_at' => date('Y-m-d H:i:s', current_time('timestamp') - 20 * 3600), 'guest_email' => 'auto-pay@example.com', 'guest_name' => 'Pago T4']);
$wpdb->insert($wpdb->prefix . 'tap_bookings', $b1);
$bid1 = $wpdb->insert_id;

$b2 = auto_booking($wpdb, $base, ['status' => 'pending', 'created_at' => date('Y-m-d H:i:s', current_time('timestamp') - HOUR_IN_SECONDS), 'guest_email' => 'auto-fresh@example.com', 'guest_name' => 'Nuevo T4']);
$wpdb->insert($wpdb->prefix . 'tap_bookings', $b2);
$bid2 = $wpdb->insert_id;

$mails = [];
tap_drain_automations(function () { TAP_Automations::payment_reminders(); });
$logPay = get_option('tap_auto_sent_pay', []);
tap_t_assert(in_array('auto-pay@example.com', $mails, true), 'reminder emailed stale pending booking');
tap_t_assert(!in_array('auto-fresh@example.com', $mails, true), 'too-recent booking skipped');
tap_t_assert(isset($logPay[(string) $bid1]), 'reminder logged for ageing booking');
tap_t_assert(!isset($logPay[(string) $bid2]), 'fresh booking not logged');
$count = count($mails);
tap_drain_automations(function () { TAP_Automations::payment_reminders(); });
tap_t_assert(count($mails) === $count, 'no duplicate reminder emails');

// ---- 2) pre-arrival ----
update_option('tap_auto_prearrival', '1');
delete_option('tap_auto_sent_pre');
$b3 = auto_booking($wpdb, $base, ['status' => 'confirmed', 'check_in' => date('Y-m-d', current_time('timestamp') + DAY_IN_SECONDS), 'check_out' => date('Y-m-d', current_time('timestamp') + 3 * DAY_IN_SECONDS), 'guest_email' => 'auto-pre@example.com', 'guest_name' => 'Pre T4']);
$wpdb->insert($wpdb->prefix . 'tap_bookings', $b3);
$bid3 = $wpdb->insert_id;

$mails = [];
tap_drain_automations(function () { TAP_Automations::prearrival_messages(); });
$logPre = get_option('tap_auto_sent_pre', []);
tap_t_assert(in_array('auto-pre@example.com', $mails, true), 'pre-arrival emailed guest');
tap_t_assert(isset($logPre[(string) $bid3]), 'pre-arrival logged');
$count = count($mails);
tap_drain_automations(function () { TAP_Automations::prearrival_messages(); });
tap_t_assert(count($mails) === $count, 'no duplicate pre-arrival emails');

// ---- 3) post-stay review requests ----
update_option('tap_auto_review_request', '1');
delete_option('tap_auto_sent_rev');
$b4 = auto_booking($wpdb, $base, ['status' => 'completed', 'check_in' => date('Y-m-d', current_time('timestamp') - 9 * DAY_IN_SECONDS), 'check_out' => date('Y-m-d', current_time('timestamp') - 6 * DAY_IN_SECONDS), 'created_at' => date('Y-m-d H:i:s', current_time('timestamp') - 9 * DAY_IN_SECONDS), 'guest_email' => 'auto-rev@example.com', 'guest_name' => 'Rev T4']);
$wpdb->insert($wpdb->prefix . 'tap_bookings', $b4);
$bid4 = $wpdb->insert_id;

$mails = [];
tap_drain_automations(function () { TAP_Automations::review_requests(); });
$logRev = get_option('tap_auto_sent_rev', []);
tap_t_assert(in_array('auto-rev@example.com', $mails, true), 'review request emailed guest');
tap_t_assert(isset($logRev[(string) $bid4]), 'review request logged');

// ---- 4) expiry warnings (subscription + promo) ----
update_option('tap_auto_expiry_warnings', '1');
update_option('tap_expiry_warn_days', 3);
delete_option('tap_auto_sent_exp');

$wpdb->insert($wpdb->prefix . 'tap_agencies', ['user_id' => 0, 'name' => $pref . 'Agencia', 'slug' => $pref . 'slug', 'email' => 'auto-agency@example.com', 'is_active' => 1]);
$aid = $wpdb->insert_id;
$soon = date('Y-m-d', current_time('timestamp') + 2 * DAY_IN_SECONDS);
$wpdb->insert($wpdb->prefix . 'tap_agency_subscriptions', ['agency_id' => $aid, 'plan_id' => 152, 'status' => 'active', 'paid_until' => $soon]);
$sid = $wpdb->insert_id;
$wpdb->insert($wpdb->prefix . 'tap_promos', ['agency_id' => $aid, 'listing_id' => 37, 'months' => 1, 'amount' => 50.00, 'status' => 'active', 'paid_until' => $soon, 'payment_status' => 'paid']);
$pid = $wpdb->insert_id;

$mails = [];
tap_drain_automations(function () { TAP_Automations::expiry_warnings(); });
$logExp = get_option('tap_auto_sent_exp', []);
tap_t_assert(count($mails) === 2 && in_array('auto-agency@example.com', $mails, true), 'expiry warnings emailed agency for plan and promo');
tap_t_assert(isset($logExp['sub:' . $sid . ':' . $soon]) && isset($logExp['prom:' . $pid . ':' . $soon]), 'expiry warnings logged with sub/promo keys');

// ---- toggles off restore state ----
update_option('tap_auto_payment_reminders', '0');
update_option('tap_auto_prearrival', '0');
update_option('tap_auto_review_request', '0');
update_option('tap_auto_expiry_warnings', '0');

// ---- i18n of automation strings ----
TAP_Localization::set_lang('en');
tap_t_assert('Payment failure' === __('Fallo de pago', 'travel-agency-platform'), 'EN translation for Fallo de pago');
TAP_Localization::set_lang('es');
tap_t_assert('Fallo de pago' === __('Fallo de pago', 'travel-agency-platform'), 'ES identity for Fallo de pago');

// ---- fast payment reminder (10-min hook) ----
tap_t_assert(false !== has_action('tap_pay_reminder_hook', ['TAP_Automations', 'payment_reminders_fast']), 'fast payment reminder hooked');
tap_t_assert(false !== has_filter('cron_schedules', ['TAP_Automations', 'add_intervals']), '10-minute cron interval registered');
// Deterministic window: the hold is a configurable option and a short value
// (e.g. 5 min) would put a 10-minute-old booking outside it.
$tap_prev_hold = get_option('tap_payment_hold_minutes', null);
$tap_prev_reminder = get_option('tap_payment_reminder_minutes', null);
update_option('tap_payment_hold_minutes', 30);
update_option('tap_payment_reminder_minutes', 10);
update_option('tap_auto_payment_reminders', '1');
delete_option('tap_auto_sent_pay');
$b_fast = auto_booking($wpdb, $base, [
    'status' => 'pending', 'payment_status' => 'pending',
    'created_at' => gmdate('Y-m-d H:i:s', current_time('timestamp') - 10 * MINUTE_IN_SECONDS),
    'guest_email' => 'auto-fast@example.com', 'guest_name' => 'Fast T4',
]);
$wpdb->insert($wpdb->prefix . 'tap_bookings', $b_fast);
$fast_id = $wpdb->insert_id;
$mails_before = count($mails);
tap_drain_automations(function () { TAP_Automations::payment_reminders_fast(); });
tap_t_assert(in_array('auto-fast@example.com', $mails, true), 'fast reminder sends an email within the payment hold window');
$logFast = get_option('tap_auto_sent_pay', []);
tap_t_assert(isset($logFast[(string) $fast_id]), 'fast reminder is deduped per booking');
$wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $fast_id]);
delete_option('tap_auto_sent_pay');

// cursors: fast and legacy reminder jobs must not share a pagination cursor
$src_auto = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-automations.php');
tap_t_assert(strpos($src_auto, "'pay_fast'") !== false, 'fast reminder uses a dedicated pay_fast cursor');
tap_t_assert(strpos($src_auto, "self::sent('pay', \$id)") !== false, 'fast reminder shares the pay sent-log to avoid duplicate emails');

// ---- resume URL carries guest email (inspect rendered email body) ----
$body_probe = '';
add_filter('wp_mail', function ($atts) use (&$body_probe) { $body_probe = $atts['message'] ?? ''; return $atts; }, 10);
TAP_Emails_Send::send_payment_reminder((object) [
    'booking_code' => 'RESUME-TEST', 'guest_email' => 'guest@example.com', 'guest_name' => 'Guest',
]);
remove_all_filters('wp_mail', 10);
tap_t_assert(strpos($body_probe, 'email=guest%40example.com') !== false, 'payment reminder resume link includes email for guest re-verification');

// ---- admin digest: the tap_admin_alerts_hook used to have no handler ----
tap_t_assert(false !== has_action('tap_admin_alerts_hook', ['TAP_Automations', 'admin_digest']), 'daily admin digest is hooked');
delete_transient('tap_admin_digest_sent');
$digest_prev_email = get_option('tap_admin_digest_email', null);
$digest_prev_enabled = get_option('tap_admin_digest_enabled', null);
update_option('tap_admin_digest_enabled', '1');
update_option('tap_admin_digest_email', 'digest@example.com');
$digest_agency = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => 'DIGEST Pending Agency ' . wp_generate_password(5, false)]);
update_post_meta($digest_agency, '_tap_agency_status', 'pending');
$digest_items = TAP_Dashboard::attention_items();
tap_t_assert((bool) array_filter($digest_items, function ($i) { return false !== strpos($i['label'], 'Agencias'); }), 'attention items include pending agencies');
tap_drain_automations(function () { TAP_Automations::admin_digest(); });
tap_t_assert(in_array('digest@example.com', $mails, true), 'admin digest emails pending work');
$digest_mails = count($mails);
tap_drain_automations(function () { TAP_Automations::admin_digest(); });
tap_t_assert(count($mails) === $digest_mails, 'admin digest is throttled to one email per window');
wp_delete_post($digest_agency, true);
delete_transient('tap_admin_digest_sent');
if (null === $digest_prev_email) { delete_option('tap_admin_digest_email'); } else { update_option('tap_admin_digest_email', $digest_prev_email); }
if (null === $digest_prev_enabled) { delete_option('tap_admin_digest_enabled'); } else { update_option('tap_admin_digest_enabled', $digest_prev_enabled); }

// ---- cleanup ----
foreach ([[$bid1, $b1], [$bid2, $b2], [$bid3, $b3], [$bid4, $b4]] as $pair) {
    $wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $pair[0]]);
}
$wpdb->delete($wpdb->prefix . 'tap_agency_subscriptions', ['id' => $sid]);
$wpdb->delete($wpdb->prefix . 'tap_promos', ['id' => $pid]);
$wpdb->delete($wpdb->prefix . 'tap_agencies', ['id' => $aid]);
foreach (['tap_auto_sent_pay', 'tap_auto_sent_pre', 'tap_auto_sent_rev', 'tap_auto_sent_exp', 'tap_stale_booking_hours'] as $opt) {
    delete_option($opt);
}
foreach (['tap_payment_hold_minutes' => $tap_prev_hold, 'tap_payment_reminder_minutes' => $tap_prev_reminder] as $opt => $prev) {
    if (null === $prev) { delete_option($opt); } else { update_option($opt, $prev); }
}

if ('' !== (string) $tap_orig_lang) { update_user_meta(get_current_user_id(), 'tap_lang', $tap_orig_lang); } else { delete_user_meta(get_current_user_id(), 'tap_lang'); }
tap_t_finish();