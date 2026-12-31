<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.Security.NonceVerification
// phpcs:disable WordPress.Security.EscapeOutput
// phpcs:disable WordPress.WP.I18n.NonSingularStringLiteralText
/**
 * Plugin Name: Travel Agency Platform
 * Plugin URI: https://ivanchodev.com
 * Description: Multi-agency travel platform B2B & B2C. Manage accommodations, tours, transports, car rentals, boats and packages.
 * Version:           1.39.0
 * Requires at least: 6.4
 * Requires PHP:      8.2.35
 * Author: IvanchoDev
 * Text Domain: travel-agency-platform
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

// Standalone helpers (non-class files are not picked up by the classmap).
require_once __DIR__ . '/includes/support-email.php';
// New endpoint class: load explicitly so stale local classmaps cannot miss it.
require_once __DIR__ . '/includes/class-llms.php';
require_once __DIR__ . '/includes/class-simple-pdf.php';

define('TAP_VERSION', '1.39.52');
define('TAP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('TAP_PLUGIN_URL', plugin_dir_url(__FILE__));

// Composer classmap autoloader (see composer.json → autoload.classmap).
//
// Lookup order, most specific first:
//   1. A plugin-local vendor/ — the shape used when the plugin is shipped as a
//      standalone folder inside a regular WordPress install.
//   2. This repository's root vendor/ — the Local-by-Flywheel checkout, whose
//      composer.json lives at the repo root and points at the plugin's
//      includes/ directory.
$tap_autoload_candidates = [
    TAP_PLUGIN_DIR . 'vendor/autoload.php',
    dirname(__DIR__, 5) . '/vendor/autoload.php',
];
foreach ($tap_autoload_candidates as $tap_autoload) {
    if (file_exists($tap_autoload)) {
        require_once $tap_autoload;
        unset($tap_autoload);
        break;
    }
}
unset($tap_autoload_candidates);

// Trigger the autoloader once and check the class resolves. Without this the
// plugin would fatal later on the first TAP_* class it touches.
if (!class_exists('TAP_Booking')) {
    /**
     * The autoloader is what wires every class in includes/. Without it the
     * plugin cannot register anything, so surface the real cause instead of
     * letting WordPress die on the first missing class.
     */
    add_action('admin_notices', function () {
        echo '<div class="notice notice-error"><p><strong>Travel Agency Platform:</strong> '
            . esc_html__('no se encontró el autoloader de Composer. Ejecuta "composer dump-autoload -o".', 'travel-agency-platform')
            . '</p></div>';
    });
    return;
}

final class TravelAgencyPlatform {
    private static $instance = null;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        TAP_API::init();
        $this->init_hooks();
    }

    private function init_hooks() {
        TAP_Site_Hardening::init();
        TAP_Launch_Check::init();
        TAP_Legal::init();
        TAP_Dashboard_Content::init();
        TAP_Ops_Log::init();
        TAP_Agency_Payouts::init();
        TAP_Finance_Exceptions::init();
        TAP_Money_Ledger::init();
        TAP_Agency_Quality::init();
        TAP_Admin_Tools::init();
        TAP_Event_Outbox::init();
        TAP_Perf_Budget::init();
        TAP_Test_Data::init();
        TAP_User_Admin::init();
        TAP_KYC_Docs::init();
        TAP_Service_Extras::init();
        TAP_Social_Profiles::init();
        TAP_Follows::init();
        TAP_Community::init();

        register_activation_hook(__FILE__, ['TAP_Installer', 'activate']);
        register_activation_hook(__FILE__, ['TAP_Requirements', 'block_activation']);
        register_deactivation_hook(__FILE__, ['TAP_Installer', 'deactivate']);

        add_action('admin_notices', ['TAP_Requirements', 'admin_notice']);
        add_action('admin_notices', function () {
            $error = get_transient('tap_migration_error');
            if (!$error) { return; }
            echo '<div class="notice notice-error"><p><strong>Travel Agency Platform:</strong> '
                . esc_html__('la última actualización de base de datos falló y se reintentará.', 'travel-agency-platform')
                . ' ' . esc_html($error) . '</p></div>';
        });

        add_action('plugins_loaded', [$this, 'load_textdomain']);
        add_action('init', ['TAP_Localization', 'init'], 1);
        add_filter('locale', ['TAP_Localization', 'filter_locale'], 1);
        add_filter('determine_locale', ['TAP_Localization', 'filter_determine_locale'], 1);
        add_action('init', ['TAP_Post_Types', 'register'], 5);
        add_action('init', ['TAP_Destination_Spots', 'register'], 5);
        add_action('init', ['TAP_Taxonomies', 'register'], 6);
        // Seed/migration one-shots run once per version via a single guard,
        // instead of checking six options on every front-end request.
        add_action('init', [$this, 'run_one_time_seeds'], 7);
        add_action('init', ['TAP_Destination_Spots', 'ensure_page'], 30);
        add_action('template_redirect', ['TAP_Destination_Spots', 'redirect_linked_terms']);
        add_action('wp', [$this, 'enqueue_wizard_assets']);
        add_action('init', ['TAP_Destinations', 'init'], 7);

        add_action('init', ['TAP_Roles', 'setup'], 9);
        add_action('init', ['TAP_Shortcodes', 'init'], 8);
        add_action('init', ['TAP_Shortcode_Support', 'init'], 8);
        add_shortcode('tap_currency_selector', ['TAP_Currency', 'render_selector']);
        add_action('init', ['TAP_Dashboard', 'init'], 9);
        add_action('init', ['TAP_Pricing', 'init'], 10);
        add_action('init', ['TAP_Discounts', 'init'], 11);
        add_action('init', ['TAP_Referrals', 'init'], 12);
        add_action('init', ['TAP_ICal', 'init'], 13);
        add_action('init', ['TAP_ICal_Import', 'init'], 14);
        add_action('init', ['TAP_Shuttle', 'init'], 17);
        add_action('init', ['TAP_Forum', 'init'], 18);
        add_action('init', ['TAP_Itinerary_Collab', 'init'], 16);
        add_action('init', ['TAP_Travel_Insurance', 'init'], 19);
        add_action('init', ['TAP_Invoices', 'init'], 17);
        add_action('init', ['TAP_Push', 'init'], 15);
        // TAP_Waitlist has no init (static methods only).
        add_action('admin_post_tap_sign_waiver', ['TAP_Waiver', 'handle_sign']);
        add_action('admin_post_nopriv_tap_sign_waiver', ['TAP_Waiver', 'handle_sign']);
        add_action('init', ['TAP_Email_Campaigns', 'init'], 14);

        // One-time backfill of service index (after post types are registered).
        add_action('init', function () {
            if (get_option('tap_service_index_backfilled') === '1') return;
            if (!class_exists('TAP_Installer')) return;
            TAP_Installer::reindex_services();
            update_option('tap_service_index_backfilled', '1');
        }, 30);
        // Service index sync (scaling plan).
        add_action('save_post', ['TAP_Installer', 'sync_service_index'], 10, 1);
        add_action('before_delete_post', ['TAP_Installer', 'remove_service_index'], 10, 1);
        add_action('trashed_post', ['TAP_Installer', 'remove_service_index'], 10, 1);
        add_action('template_redirect', ['TAP_Post_Types', 'redirect_experience_to_tour']);
        add_action('template_redirect', ['TAP_LLMS', 'maybe_output']);
        add_action('init', ['TAP_Translations', 'init'], 15);
        add_shortcode('tap_lang_selector', ['TAP_Translations', 'render_selector']);
        add_shortcode('tap_push_subscribe', ['TAP_Push', 'render_subscribe_button']);
        add_action('init', ['TAP_Loyalty', 'init'], 13);
        add_action('init', ['TAP_Emails', 'init'], 12);
        add_action('init', ['TAP_SEO', 'init'], 13);
        add_action('init', ['TAP_Itinerary', 'init'], 14);
        add_action('init', ['TAP_Front_Dash', 'init'], 15);
        add_action('init', ['TAP_Customer_Referrals', 'init'], 15);
        add_action('init', ['TAP_Login_Guard', 'init'], 5);
        // Polylang integration: make our CPTs and taxonomies translatable.
        if (function_exists('pll_get_post_types')) {
            add_filter('pll_get_post_types', [$this, 'polylang_post_types'], 10, 2);
            add_filter('pll_get_taxonomies', [$this, 'polylang_taxonomies'], 10, 2);
        }
        add_action('init', ['TAP_Referral_Reports', 'init'], 15);
        add_action('init', ['TAP_Referral_Leaderboard', 'init'], 15);
        add_action('init', ['TAP_Coupons', 'init'], 15);
        add_action('init', ['TAP_Affiliates', 'init'], 15);
        add_action('init', ['TAP_Transport_Admin', 'init'], 15);
        add_action('init', ['TAP_Transport_Driver_Dashboard', 'init'], 15);
        add_action('init', ['TAP_Email_Templates', 'init'], 15);
        add_action('init', ['TAP_Security_Headers', 'init'], 15);
        add_action('plugins_loaded', [$this, 'maybe_update_tables'], 5);
        add_action('pre_get_posts', ['TAP_Archive_Query', 'filter_archive_query'], 10);
        add_filter('posts_clauses', ['TAP_Archive_Query', 'rating_sort_clauses'], 10, 2);
        add_filter('posts_clauses', ['TAP_Archive_Query', 'featured_sort_clauses'], 11, 2);
        add_filter('posts_where', ['TAP_Archive_Query', 'exclude_test_listings_where'], 10, 2);
        add_filter('cron_schedules', ['TAP_Automations', 'add_intervals']);
        add_action('init', function () {
            if (!wp_next_scheduled('tap_maintenance_hook')) {
                wp_schedule_event(time(), 'hourly', 'tap_maintenance_hook');
            }
            if (!wp_next_scheduled('tap_hold_sweep_hook')) {
                wp_schedule_event(time(), 'tap_every_5min', 'tap_hold_sweep_hook');
            }
            if (!wp_next_scheduled('tap_refund_retry_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tap_refund_retry_hook');
            }
            if (!wp_next_scheduled('tap_points_expiry_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tap_points_expiry_hook');
            }
            if (!wp_next_scheduled('tap_push_reminders_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tap_push_reminders_hook');
            }
            if (!wp_next_scheduled('tap_admin_alerts_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tap_admin_alerts_hook');
            }
            if (!wp_next_scheduled('tap_affiliate_release_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tap_affiliate_release_hook');
            }
            if (!wp_next_scheduled('tap_agency_registry_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tap_agency_registry_hook');
            }
            if (!wp_next_scheduled('tap_outbox_process_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'tap_outbox_process_hook');
            }
            if (!wp_next_scheduled('tap_agency_quality_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tap_agency_quality_hook');
            }
            if (!wp_next_scheduled('tap_money_reconcile_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tap_money_reconcile_hook');
            }
            if (!wp_next_scheduled('tap_data_retention_hook')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tap_data_retention_hook');
            }
        });
        add_action('tap_maintenance_hook', ['TAP_Installer', 'prune_orphans']);
        add_action('tap_maintenance_hook', ['TAP_Booking', 'cancel_stale_bookings']);
        add_action('tap_maintenance_hook', ['TAP_Booking', 'complete_past_bookings']);
        add_action('tap_hold_sweep_hook', ['TAP_Booking', 'sweep_expired_holds']);
        add_action('tap_refund_retry_hook', ['TAP_Booking', 'retry_pending_refunds']);
        add_action('tap_points_expiry_hook', ['TAP_Loyalty', 'expire_points']);
        add_action('tap_push_reminders_hook', ['TAP_Push', 'send_reminders']);
        add_action('tap_admin_alerts_hook', ['TAP_Dashboard_Insights', 'send_alerts']);
        add_action('tap_agency_registry_hook', ['TAP_Dashboard_Content', 'sync_agency_registry']);
        add_action('tap_data_retention_hook', static function () {
            TAP_Email_Templates::prune_log();
            TAP_Destination_Spots::purge_map_transients();
        });
        add_action('tap_payment_completed', ['TAP_Booking', 'mark_commission_owed'], 20, 1);
        add_action('add_meta_boxes', ['TAP_Metaboxes', 'register']);
        add_filter('default_hidden_meta_boxes', ['TAP_Metaboxes', 'unhide_tour_metabox'], 10, 2);
        add_action('save_post', ['TAP_Metaboxes', 'save'], 10, 2);
        add_action('admin_notices', ['TAP_Metaboxes', 'admin_validation_notice']);
        add_action('transition_post_status', ['TAP_Dashboard', 'sync_listing_active_on_status'], 10, 3);
        // Tanda D: drop the tap_agencies registry row when an agency is hard-deleted.
        add_action('deleted_post', ['TAP_Dashboard_Content', 'on_agency_deleted'], 10, 2);
        add_action('rest_api_init', ['TAP_API', 'register_routes']);
        // Payment webhook routes live at the bottom of class-payment.php. That
        // file is only autoloaded when TAP_Payment is used, so on a bare
        // webhook POST the class was never loaded and rest_api_init had no
        // routes to register -> rest_no_route (payments could never settle).
        // Force-load it before the REST bootstrap runs.
        add_action('init', static function () {
            class_exists('TAP_Payment');
        }, 1);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_public_assets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('send_headers', ['TAP_Security_Headers', 'send']);
        // wp-login.php never runs the main query, so send_headers does not
        // fire there: send the same hardened headers from login_init.
        add_action('login_init', ['TAP_Security_Headers', 'send']);
        // REST requests never reach send_headers, so emit the same hardening
        // headers (X-Frame-Options, Referrer-Policy, Permissions-Policy, CSP)
        // on /wp-json responses too.
        add_action('rest_api_init', ['TAP_Security_Headers', 'send']);
        add_action('wp_ajax_tap_booking_create', ['TAP_Ajax', 'create_booking']);
        add_action('wp_ajax_nopriv_tap_booking_create', ['TAP_Ajax', 'create_booking']);
        add_action('wp_ajax_tap_search_help', ['TAP_Shortcode_Support', 'ajax_search']);
        add_action('wp_ajax_nopriv_tap_search_help', ['TAP_Shortcode_Support', 'ajax_search']);
        add_action('wp_ajax_tap_check_payment_status', ['TAP_Ajax', 'check_payment_status']);
        add_action('wp_ajax_nopriv_tap_check_payment_status', ['TAP_Ajax', 'check_payment_status']);
        add_action('wp_ajax_tap_cancel_booking', ['TAP_Ajax', 'cancel_booking']);
        add_action('wp_ajax_nopriv_tap_cancel_booking', ['TAP_Ajax', 'cancel_booking']);
        add_action('wp_ajax_tap_chat_client_send', ['TAP_Ajax', 'chat_client_send']);
        add_action('wp_ajax_nopriv_tap_chat_client_send', ['TAP_Ajax', 'chat_client_send']);
        add_action('wp_ajax_tap_chat_client_thread', ['TAP_Ajax', 'chat_client_thread']);
        add_action('wp_ajax_nopriv_tap_chat_client_thread', ['TAP_Ajax', 'chat_client_thread']);
        add_action('wp_ajax_tap_search_services', ['TAP_Ajax_Public', 'search_services']);
        add_action('wp_ajax_nopriv_tap_search_services', ['TAP_Ajax_Public', 'search_services']);
        add_action('wp_ajax_tap_create_paypal_order', ['TAP_Ajax_Commerce', 'create_paypal_order']);
        add_action('wp_ajax_nopriv_tap_create_paypal_order', ['TAP_Ajax_Commerce', 'create_paypal_order']);
        add_action('wp_ajax_tap_create_onvo_checkout', ['TAP_Ajax_Commerce', 'create_onvo_checkout']);
        add_action('wp_ajax_nopriv_tap_create_onvo_checkout', ['TAP_Ajax_Commerce', 'create_onvo_checkout']);
        add_action('wp_ajax_tap_capture_paypal_order', ['TAP_Ajax_Commerce', 'capture_paypal_order']);
        add_action('wp_ajax_nopriv_tap_capture_paypal_order', ['TAP_Ajax_Commerce', 'capture_paypal_order']);
        add_action('wp_ajax_tap_calculate_booking_total', ['TAP_Ajax_Public', 'calculate_booking_total']);
        add_action('wp_ajax_nopriv_tap_calculate_booking_total', ['TAP_Ajax_Public', 'calculate_booking_total']);
        add_action('wp_ajax_tap_get_tour_slots', ['TAP_Ajax_Public', 'get_tour_slots']);
        add_action('wp_ajax_nopriv_tap_get_tour_slots', ['TAP_Ajax_Public', 'get_tour_slots']);
        add_action('wp_ajax_tap_tour_calendar', ['TAP_Ajax_Public', 'get_tour_calendar']);
        add_action('wp_ajax_nopriv_tap_tour_calendar', ['TAP_Ajax_Public', 'get_tour_calendar']);
        add_action('wp_ajax_tap_set_currency', ['TAP_Ajax_Public', 'set_currency']);
        add_action('wp_ajax_nopriv_tap_set_currency', ['TAP_Ajax_Public', 'set_currency']);
        add_action('wp_ajax_tap_push_subscribe_client', ['TAP_Ajax_Public', 'push_subscribe_client']);
        add_action('wp_ajax_tap_save_push_prefs', ['TAP_Ajax_Public', 'save_push_prefs']);
        add_action('wp_ajax_tap_submit_question', ['TAP_Ajax_Public', 'submit_question']);
        add_action('wp_ajax_nopriv_tap_submit_question', ['TAP_Ajax_Public', 'submit_question']);
        add_action('wp_ajax_tap_answer_question', ['TAP_Ajax_Public', 'answer_question']);
        add_action('wp_ajax_tap_get_rooms', ['TAP_Ajax_Public', 'get_rooms']);
        add_action('wp_ajax_nopriv_tap_get_rooms', ['TAP_Ajax_Public', 'get_rooms']);
        add_action('wp_ajax_tap_get_public_pricing', ['TAP_Ajax_Public', 'get_public_pricing']);
        add_action('wp_ajax_nopriv_tap_get_public_pricing', ['TAP_Ajax_Public', 'get_public_pricing']);
        add_action('wp_ajax_tap_search_suggestions', ['TAP_Ajax_Public', 'search_suggestions']);
        add_action('wp_ajax_nopriv_tap_search_suggestions', ['TAP_Ajax_Public', 'search_suggestions']);
        add_action('wp_ajax_tap_update_booking_status', ['TAP_Ajax', 'update_booking_status']);
        add_action('wp_ajax_tap_agency_register', ['TAP_Ajax', 'agency_register']);
        add_action('wp_ajax_nopriv_tap_agency_register', ['TAP_Ajax', 'agency_register']);
        add_action('wp_ajax_tap_agency_save_listing', ['TAP_Ajax_Listing', 'agency_save_listing']);
        add_action('wp_ajax_tap_agency_save_room', ['TAP_Ajax_Listing', 'agency_save_room']);
        add_action('wp_ajax_tap_agency_delete_room', ['TAP_Ajax_Listing', 'agency_delete_room']);
        add_action('wp_ajax_tap_agency_upload_image', ['TAP_Agency_Media', 'agency_upload_image']);
        add_action('wp_ajax_tap_agency_media_library', ['TAP_Agency_Media', 'agency_media_library']);
        add_action('wp_ajax_tap_agency_media_update', ['TAP_Agency_Media', 'agency_media_update']);
        add_action('wp_ajax_tap_agency_media_delete', ['TAP_Agency_Media', 'agency_media_delete']);
        add_action('wp_ajax_tap_agency_toggle_publish', ['TAP_Ajax_Listing', 'agency_toggle_publish']);
        add_action('wp_ajax_tap_agency_tour_schedule', ['TAP_Tour_Availability', 'ajax_schedule']);
        add_action('wp_ajax_tap_agency_tour_schedule_preview', ['TAP_Tour_Availability', 'ajax_schedule_preview']);
        add_action('wp_ajax_tap_agency_tour_slots_list', ['TAP_Tour_Availability', 'ajax_slots_list']);
        add_action('wp_ajax_tap_agency_tour_slot', ['TAP_Tour_Availability', 'ajax_slot']);
        add_action('wp_ajax_tap_toggle_favorite', ['TAP_Ajax', 'toggle_favorite']);
        add_action('wp_ajax_tap_transport_status', ['TAP_Transport_Ajax', 'update_status']);
        add_action('wp_ajax_tap_transport_position', ['TAP_Transport_Ajax', 'update_position']);
        add_action('wp_ajax_tap_transport_live', ['TAP_Transport_Ajax', 'live']);
        add_action('wp_ajax_tap_transport_checkin', ['TAP_Transport_Ajax', 'checkin']);
        add_action('wp_ajax_tap_save_internal_note', ['TAP_Ajax', 'save_internal_note']);
        add_action('wp_ajax_tap_onboarding_tour_done', ['TAP_Front_Dash_Agency', 'mark_onboarding_tour_seen']);
        add_action('wp_ajax_tap_agency_subscribe', ['TAP_Ajax_Commerce', 'agency_subscribe']);
        add_action('wp_ajax_tap_subscribe_paypal', ['TAP_Ajax_Commerce', 'subscribe_paypal']);
        add_action('wp_ajax_tap_capture_subscription_paypal', ['TAP_Ajax_Commerce', 'capture_subscription_paypal']);
        add_action('wp_ajax_tap_promo_request', ['TAP_Ajax_Commerce', 'promo_request']);
        add_action('wp_ajax_tap_promo_paypal', ['TAP_Ajax_Commerce', 'promo_request_paypal']);
        add_action('wp_ajax_tap_capture_promo_paypal', ['TAP_Ajax_Commerce', 'capture_promo_paypal']);
        add_action('wp_ajax_tap_chatbot_message', ['TAP_Ajax', 'chatbot_message']);
        add_action('wp_ajax_nopriv_tap_chatbot_message', ['TAP_Ajax', 'chatbot_message']);
        add_action('admin_init', ['TAP_Moderation', 'handle_admin_actions']);
        add_action('init', ['TAP_Subscriptions', 'init'], 14);
        add_action('init', ['TAP_Promotions', 'init'], 15);
        add_action('init', ['TAP_Analytics', 'init'], 16);
        add_action('init', ['TAP_Sitemap', 'init'], 17);
        add_action('init', ['TAP_Leads', 'init'], 18);
        add_action('init', ['TAP_Approval', 'init'], 19);
        add_action('init', ['TAP_Attribution', 'init'], 20);
        add_action('init', ['TAP_Privacy', 'init'], 21);
        add_action('init', ['TAP_Automations', 'init'], 22);
        add_action('wp_ajax_tap_lead_submit', ['TAP_Ajax', 'submit_lead']);
        add_action('wp_ajax_nopriv_tap_lead_submit', ['TAP_Ajax', 'submit_lead']);
        add_action('admin_post_tap_lead_form', ['TAP_Leads', 'handle_newsletter']);
        add_action('admin_post_nopriv_tap_lead_form', ['TAP_Leads', 'handle_newsletter']);
        add_action('admin_post_tap_export_leads', ['TAP_Leads', 'csv_download']);
        add_action('admin_post_tap_export_bookings', ['TAP_Front_Dash', 'bookings_csv_download']);
        add_action('admin_post_tap_export_finances', ['TAP_Front_Dash', 'finances_csv_download']);
        add_action('admin_post_tap_email_campaign_save', ['TAP_Email_Campaigns', 'handle_save']);
        add_action('admin_post_tap_email_campaign_delete', ['TAP_Email_Campaigns', 'handle_delete']);
        add_action('admin_post_tap_email_campaign_send', ['TAP_Email_Campaigns', 'handle_send']);
        add_action('admin_post_tap_email_campaign_schedule', ['TAP_Email_Campaigns', 'handle_schedule']);
        add_action('admin_post_tap_email_campaign_test', ['TAP_Email_Campaigns', 'handle_test']);
        // Kept on purpose: the handler enforces login + nonce + agency ownership
        // and this lets an expired session get the friendly /login/ redirect
        // instead of a blank admin-post response.
        add_action('admin_post_nopriv_tap_export_leads', ['TAP_Leads', 'csv_download']);
        add_shortcode('tap_checkout', [TAP_Shortcode_Booking::class, 'checkout']);
    }

    /**
     * Run seed/migration one-shots once per plugin version.
     *
     * Each underlying method is idempotent and guarded by its own option, but
     * calling six of them on every init meant six option reads (and several
     * `post_type_exists()`/taxonomy checks) on every public request. One
     * versioned flag collapses that to a single check once the work is done.
     */
    public function run_one_time_seeds() {
        $done = (string) get_option('tap_seeds_version', '');
        if ($done === TAP_VERSION) {
            return;
        }
        TAP_Taxonomies::seed();
        TAP_Taxonomies::migrate_tour_difficulty();
        TAP_Destination_Spots::seed_types();
        TAP_Destination_Spots::seed();
        TAP_Destination_Spots::sync_extra_spots();
        TAP_Destination_Spots::enrich_existing();
        TAP_Destination_Spots::apply_content_corrections();
        TAP_Destination_Spots::link_locations();
        TAP_Installer::migrate_experiences_to_tours();
        update_option('tap_seeds_version', TAP_VERSION, false);
    }

    /**
     * Enqueue wizard CSS in the head (not during shortcode rendering).
     */
    public function enqueue_wizard_assets() {
        if (is_admin()) return;
        // Enqueue on manage-listing page or when editing a service.
        $is_manage = is_page('manage-listing') || isset($_GET['id']) || isset($_GET['new']);
        if (!$is_manage) return;
        wp_enqueue_style('tap-agency-calendar', TAP_PLUGIN_URL . 'assets/css/agency-calendar.css', ['tap-public'], TAP_VERSION);
        wp_enqueue_script('tap-agency-wizard', TAP_PLUGIN_URL . 'assets/js/agency-wizard.js', [], TAP_VERSION, true);
    }

    public function maybe_update_tables() {
        if (get_option('tap_version') !== TAP_VERSION) {
            global $wpdb;
            $previous_error = (string) $wpdb->last_error;
            $wpdb->last_error = '';
            TAP_Installer::create_tables();
            $migration_error = (string) $wpdb->last_error;
            if ('' === $migration_error) {
                update_option('tap_version', TAP_VERSION);
            } else {
                // Keep the old version so the next request retries the repair;
                // never advance past a failed ALTER/index build.
                set_transient('tap_migration_error', $migration_error, DAY_IN_SECONDS);
                if ('' !== $previous_error) { $wpdb->last_error = $previous_error; }
            }
        }
        // Flush rewrite rules when the rewrite version changes (new CPTs, slugs).
        // This must run AFTER init registers the post types: flushing here on
        // plugins_loaded generated core-only rules and stamped the version, so
        // every CPT archive (tours, accommodations, destinations…) 404'd
        // forever with no retry.
        if (get_option('tap_rewrite_version') !== TAP_VERSION) {
            add_action('init', static function () {
                flush_rewrite_rules();
                update_option('tap_rewrite_version', TAP_VERSION);
            }, 100);
        }
    }

    public function polylang_post_types($types, $is_settings) {
        $ours = ['tap_accommodation', 'tap_tour', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment', 'tap_agency', 'tap_room'];
        foreach ($ours as $t) {
            if (!in_array($t, $types, true)) {
                $types[] = $t;
            }
        }
        return $types;
    }

    public function polylang_taxonomies($taxonomies, $is_settings) {
        $ours = ['tap_location', 'tap_service_cat', 'tap_property_type', 'tap_amenity', 'tap_tour_type', 'tap_vehicle_type', 'tap_boat_type', 'tap_tour_difficulty'];
        foreach ($ours as $t) {
            if (!in_array($t, $taxonomies, true)) {
                $taxonomies[] = $t;
            }
        }
        return $taxonomies;
    }

    public function load_textdomain() {
        load_plugin_textdomain('travel-agency-platform', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    public function enqueue_public_assets() {
        // Register once for the whole request; loaded in the footer and shared
        // by every chart (agency overview, finances) so no page downloads it twice.
        wp_register_script('tap-chart', TAP_PLUGIN_URL . 'assets/js/chart.umd.min.js', [], '4.4.1', true);
        wp_enqueue_style('tap-tokens', TAP_PLUGIN_URL . 'assets/css/tokens.css', [], TAP_VERSION);
        wp_enqueue_style('tap-public', TAP_PLUGIN_URL . 'assets/css/public.css', ['tap-tokens'], TAP_VERSION);
        // Contextual stylesheets: only pages that actually render these
        // components download them (was: 3 CSS files on every public page).
        global $post;
        $page_content = ($post && is_singular()) ? (string) $post->post_content : '';
        $needs_legal = false !== strpos($page_content, 'tap_privacy')
            || false !== strpos($page_content, 'tap_legal_doc')
            || false !== strpos($page_content, 'tap_waiver')
            || false !== strpos($page_content, '[tap_checkout')
            || false !== strpos($page_content, '[tap_booking')
            || false !== strpos($page_content, '[tap_booking_form')
            || false !== strpos($page_content, '[tap_my_bookings');
        if ($needs_legal) {
            wp_enqueue_style('tap-legal', TAP_PLUGIN_URL . 'assets/css/legal.css', ['tap-tokens'], TAP_VERSION);
        }
        $needs_affiliate = false !== strpos($page_content, 'tap_affiliate_portal')
            || false !== strpos($page_content, 'tap_referral_dashboard');
        if ($needs_affiliate) {
            wp_enqueue_style('tap-affiliate', TAP_PLUGIN_URL . 'assets/css/affiliate.css', ['tap-tokens'], TAP_VERSION);
        }
        $needs_agency_profile = (function_exists('is_page_template') && is_page_template('templates/agency-profile.php'))
            || false !== strpos($page_content, 'tap_agency_profile');
        if ($needs_agency_profile) {
            wp_enqueue_style('tap-agency-profile', TAP_PLUGIN_URL . 'assets/css/agency-profile.css', ['tap-public'], TAP_VERSION);
            wp_enqueue_script('tap-agency-profile', TAP_PLUGIN_URL . 'assets/js/agency-profile.js', [], TAP_VERSION, true);
        }
        wp_enqueue_script('tap-public', TAP_PLUGIN_URL . 'assets/js/public.js', ['jquery'], TAP_VERSION, true);
        if (is_singular(['tap_tour', 'tap_accommodation', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment'])) {
            wp_enqueue_script('tap-booking-widget', TAP_PLUGIN_URL . 'assets/js/booking-widget.js', ['jquery'], TAP_VERSION, true);
        }
        if (is_post_type_archive('tap_accommodation')) {
            wp_enqueue_script('tap-datepicker', TAP_PLUGIN_URL . 'assets/js/date-range-picker.js', [], TAP_VERSION, true);
        }
        if (is_singular('tap_accommodation')) {
            wp_enqueue_script('tap-calendar', TAP_PLUGIN_URL . 'assets/js/public-calendar.js', ['jquery'], TAP_VERSION, true);
        }
        if (is_singular('tap_tour')) {
            wp_enqueue_script('tap-tour-calendar', TAP_PLUGIN_URL . 'assets/js/tour-calendar.js', [], TAP_VERSION, true);
        }
        // The destinations map used to enqueue its CSS inside the shortcode,
        // i.e. after wp_head() had already printed: register it early instead.
        if (is_singular() && $post && false !== strpos((string) $post->post_content, 'tap_destinations_map')) {
            wp_enqueue_style('tap-leaflet', TAP_PLUGIN_URL . 'assets/leaflet/leaflet.css', [], '1.9.4');
            wp_enqueue_style('tap-leaflet-cluster', TAP_PLUGIN_URL . 'assets/leaflet/leaflet.markercluster.css', [], '1.5.3');
            wp_enqueue_style('tap-leaflet-cluster-default', TAP_PLUGIN_URL . 'assets/leaflet/leaflet.markercluster.default.css', [], '1.5.3');
        }
        if (is_post_type_archive('tap_accommodation') || is_post_type_archive('tap_tour') || is_page('tours') || is_tax(['tap_property_type', 'tap_amenity'])) {
            // Leaflet is loaded on demand by public-map.js when the visitor
            // actually opens the map view: ~220 KB of JS/CSS not paid by every
            // archive visitor.
            $map_asset_version = TAP_VERSION . '.' . (int) @filemtime(plugin_dir_path(__FILE__) . 'assets/js/public-map.js');
            wp_enqueue_script('tap-map', TAP_PLUGIN_URL . 'assets/js/public-map.js', ['jquery'], $map_asset_version, true);
            wp_localize_script('tap-map', 'tapMapData', [
                'pluginUrl' => TAP_PLUGIN_URL,
                'nonce'     => wp_create_nonce('tap_nonce'),
            ]);
        }
        wp_localize_script('tap-public', 'tap_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('tap_nonce'),
            'rest_nonce' => wp_create_nonce('wp_rest'),
            'agency_nonce' => wp_create_nonce('tap_agency_nonce'),
            'register_nonce' => wp_create_nonce('tap_register_nonce'),
            'listing_nonce' => wp_create_nonce('tap_agency_listing_nonce'),
            'currency_symbol' => TAP_Currency::symbol(),
            'currency_code' => TAP_Currency::code(),
            'currency_decimals' => TAP_Currency::decimals(),
            'is_logged_in' => is_user_logged_in() ? '1' : '0',
            'login_url' => wp_login_url(),
            'rest_url' => esc_url_raw(rest_url('tap/v1/')),
        ]);

        wp_localize_script('tap-public', 'tapI18n', [
            'searchAria'     => __('Buscar', 'travel-agency-platform'),
            'resultsFound'   => __('results found', 'travel-agency-platform'),
            'noResults'      => __('No results found', 'travel-agency-platform'),
            'favAdded'       => __('Guardado en favoritos', 'travel-agency-platform'),
            'favRemoved'     => __('Quitado de favoritos', 'travel-agency-platform'),
            'reviewsEmpty'   => __('Aún no hay reseñas.', 'travel-agency-platform'),
            'reviewsEmptyShare' => __('Aún no hay reseñas. Sé el primero en compartir tu experiencia.', 'travel-agency-platform'),
            'reviewOne'      => __('reseña', 'travel-agency-platform'),
            'reviewMany'     => __('reseñas', 'travel-agency-platform'),
            'anonymous'      => __('Anónimo', 'travel-agency-platform'),
            'reviewsSending' => __('Enviando...', 'travel-agency-platform'),
            'reviewsSent'    => __('¡Reseña enviada! Pendiente de aprobación.', 'travel-agency-platform'),
            'reviewsError'   => __('Error al enviar', 'travel-agency-platform'),
            'reviewSubmitted'=> __('Review submitted', 'travel-agency-platform'),
            'reviewError2'   => __('Error al enviar la reseña', 'travel-agency-platform'),
            /* translators: %s: nombre del servicio */
            'reviewThanks'   => __('Gracias por tu estancia (%s). ¡Cuéntanos cómo fue tu experiencia!', 'travel-agency-platform'),
            'reviewVerified' => __('Reseña verificada', 'travel-agency-platform'),
            /* translators: 1: cupos disponibles, 2: cupos totales */
            'capacityAvailable' => __('Cupos disponibles: %s de %s', 'travel-agency-platform'),
            /* translators: 1: cupos ocupados, 2: cupos totales */
            'capacityFull'   => __('Cupo completo para esta fecha (%s/%s). Elige otra fecha.', 'travel-agency-platform'),
            'tourFull'       => __('El tour está completo para esta fecha.', 'travel-agency-platform'),
            'bookNow'        => __('Book Now', 'travel-agency-platform'),
            'errorGeneric'   => __('Error', 'travel-agency-platform'),
            'galleryLabel'   => __('Image gallery', 'travel-agency-platform'),
            'closeLabel'     => __('Close image gallery', 'travel-agency-platform'),
            'prevLabel'      => __('Previous image', 'travel-agency-platform'),
            'nextLabel'      => __('Next image', 'travel-agency-platform'),
            'chatLabel'      => __('Asistente de viajes', 'travel-agency-platform'),
            'chatOpen'       => __('Abrir asistente', 'travel-agency-platform'),
            'chatClose'      => __('Cerrar asistente', 'travel-agency-platform'),
            'chatPlaceholder' => __('Escribe tu pregunta…', 'travel-agency-platform'),
            'chatSend'       => __('Enviar', 'travel-agency-platform'),
            'chatIntro'      => __('¡Hola! Soy el asistente de viajes. Pregunta por alojamientos, tours, bonos o agencias, o toca una sugerencia.', 'travel-agency-platform'),
            'chatThinking'   => __('Pensando…', 'travel-agency-platform'),
            'chatError'      => __('Hubo un problema. Inténtalo de nuevo.', 'travel-agency-platform'),
            'leadNameEmail'  => __('Completa tu nombre y correo.', 'travel-agency-platform'),
            'leadSending'    => __('Enviando…', 'travel-agency-platform'),
            'leadSent'       => __('Mensaje enviado. La agencia te contactará pronto.', 'travel-agency-platform'),
            'leadError'      => __('No se pudo enviar el mensaje.', 'travel-agency-platform'),
            'leadConnError'  => __('Error de conexión. Inténtalo de nuevo.', 'travel-agency-platform'),
            'supportEmpty'   => __('No se encontraron resultados.', 'travel-agency-platform'),
            'dpCheckin'        => __('Llegada', 'travel-agency-platform'),
            'dpCheckout'       => __('Salida', 'travel-agency-platform'),
            'dpSelectCheckout' => __('Selecciona la salida', 'travel-agency-platform'),
            'dpClear'          => __('Limpiar', 'travel-agency-platform'),
            'dpNight'          => __('noche', 'travel-agency-platform'),
            'dpNights'         => __('noches', 'travel-agency-platform'),
            'dpPrev'           => __('Mes anterior', 'travel-agency-platform'),
            'dpNext'           => __('Mes siguiente', 'travel-agency-platform'),
            'searching'        => __('Buscando…', 'travel-agency-platform'),
            'linkCopied'       => __('Enlace copiado ✓', 'travel-agency-platform'),
            'confirmYes'       => __('Confirmar', 'travel-agency-platform'),
            'confirmNo'        => __('Cancelar', 'travel-agency-platform'),
            'roomUnavailable' => __('No disponible', 'travel-agency-platform'),
            'noRoomsForDates' => __('No hay habitaciones disponibles para estas fechas o cantidad de huéspedes.', 'travel-agency-platform'),
            'totalForNights'  => __('Total (%d noches)', 'travel-agency-platform'),
            'perNight'        => __('/ noche', 'travel-agency-platform'),
        ]);
    }

    public function enqueue_admin_assets($hook) {
        wp_register_script('tap-chart', TAP_PLUGIN_URL . 'assets/js/chart.umd.min.js', [], '4.4.1', true);
        $is_tap_page = false !== strpos($hook, 'tap_') || false !== strpos($hook, 'tap-') || false !== strpos($hook, 'travel-platform');
        if (!$is_tap_page) {
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            $pt     = $screen && isset($screen->post_type) ? (string) $screen->post_type : '';
            $is_tap_page = $pt && in_array($pt, array_keys(TAP_Post_Types::get_service_types()), true);
        }
        if (!$is_tap_page) return;
        wp_enqueue_style('tap-admin', TAP_PLUGIN_URL . 'assets/css/admin.css', [], TAP_VERSION);
        wp_enqueue_style('tap-admin-modern', TAP_PLUGIN_URL . 'assets/css/admin-modern.css', ['tap-admin'], TAP_VERSION);
        if ('toplevel_page_travel-platform' === $hook || false !== strpos((string) $hook, 'tap-invoices')) {
            wp_enqueue_style('tap-admin-invoice', TAP_PLUGIN_URL . 'assets/css/admin-invoice.css', [], TAP_VERSION);
        }
        wp_enqueue_script('tap-admin', TAP_PLUGIN_URL . 'assets/js/admin.js', ['jquery'], TAP_VERSION, true);
        wp_localize_script('tap-admin', 'tapAdmin', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('tap_admin_booking'),
        ]);
    }
}

TravelAgencyPlatform::instance();
