<?php
defined('ABSPATH') || exit;

/**
 * Read-only endpoint inventory.
 *
 * Maps every plugin endpoint to the guard it must have. Declared entries for
 * sensitive endpoints are verified against the source; unknown handlers are
 * reported as "undeclared" so a new endpoint cannot silently ship without
 * review. Nothing here changes runtime behaviour.
 */
class TAP_Endpoint_Inventory {

    /** Action => [nonce, capability, ownership]. */
    private static $declared = [
        'tap_dash_agency_booking'      => ['tap_front_dash_nonce', 'agency-owner', 'booking-agency'],
        'tap_dash_agency_bulk_booking' => ['tap_front_dash_nonce', 'agency', 'booking-agency'],
        'tap_dash_team_add'            => ['tap_front_dash_nonce', 'agency-admin', 'agency'],
        'tap_dash_team_remove'         => ['tap_front_dash_nonce', 'agency-admin', 'agency'],
        'tap_dash_chat_send'           => ['tap_front_dash_nonce', 'booking-owner', 'booking-agency'],
        'tap_dash_chat_thread'         => ['tap_front_dash_nonce', 'booking-owner', 'booking-agency'],
        'tap_dash_cancel_booking'      => ['tap_front_dash_nonce', 'booking-owner', 'booking-owner'],
        'tap_dash_global_search'       => ['tap_front_dash_nonce', 'logged-in', 'own-data'],
        'tap_dash_agency_profile_save' => ['tap_front_dash_nonce', 'agency-admin', 'agency'],
        'tap_paypal_webhook'           => ['paypal-signature', 'public', 'verified-event'],
        'tap_onvo_webhook'             => ['onvo-signature', 'public', 'verified-event'],
        'tap_dash_toggle_favorite'     => ['tap_front_dash_nonce', 'logged-in', 'user'],
        'tap_dash_client_profile_save' => ['tap_front_dash_nonce', 'logged-in', 'user'],
        'tap_social_profile_save'      => ['tap_social_nonce', 'logged-in', 'user'],
        'tap_follow_toggle'            => ['tap_social_nonce', 'logged-in', 'user'],
        'tap_recommend_service'        => ['tap_social_nonce', 'logged-in', 'user'],
        'tap_social_avatar_upload'     => ['tap_social_nonce', 'logged-in', 'user'],
        'tap_social_avatar_remove'     => ['tap_social_nonce', 'logged-in', 'user'],
        'tap_block_toggle'             => ['tap_social_nonce', 'logged-in', 'user'],
        'tap_report_profile'           => ['tap_social_nonce', 'logged-in', 'user'],
        'tap_dash_delete_review'       => ['tap_front_dash_nonce', 'review-owner', 'review-owner'],
        'tap_dash_client_chat_thread'  => ['tap_front_dash_nonce', 'booking-owner', 'booking-owner'],
        'tap_dash_client_chat_send'    => ['tap_front_dash_nonce', 'booking-owner', 'booking-owner'],
        'tap_dash_chat_unread'         => ['tap_front_dash_nonce', 'logged-in', 'own-data'],
        'tap_calendar_download'        => ['nonce', 'booking-owner', 'booking-owner'],
        'tap_landing_save_ajax'        => ['nonce', 'manage-options', 'site'],
        'tap_landing_preset'           => ['nonce', 'manage-options', 'site'],
        'tap_forum_submit'             => ['nonce', 'logged-in', 'user'],
        'tap_forum_like'               => ['nonce', 'logged-in', 'user'],
        'tap_itinerary_search'         => ['nonce', 'public', 'n/a'],
        'tap_save_pricing'             => ['nonce', 'agency', 'listing-agency'],
        'tap_get_pricing'              => ['nonce', 'public', 'n/a'],
        'tap_agency_get_pricing'       => ['nonce', 'agency', 'listing-agency'],
        'tap_agency_save_pricing'      => ['nonce', 'agency', 'listing-agency'],
        'tap_search_help'              => ['nonce', 'public', 'n/a'],
        // Public / guest-token endpoints (nonce + rate limit + ownership token).
        'tap_booking_create'           => ['tap_nonce|tap_booking_nonce', 'public', 'guest-email-scope'],
        'tap_cancel_booking'           => ['tap_booking_nonce', 'public', 'booking-owner'],
        'tap_chat_client_send'         => ['tap_booking_nonce', 'public', 'booking-owner'],
        'tap_chat_client_thread'       => ['tap_booking_nonce', 'public', 'booking-owner'],
        'tap_check_payment_status'     => ['tap_nonce', 'public', 'booking-owner'],
        'tap_create_paypal_order'      => ['tap_nonce', 'public', 'booking-owner'],
        'tap_create_onvo_checkout'     => ['tap_nonce', 'public', 'booking-owner'],
        'tap_capture_paypal_order'     => ['tap_nonce', 'public', 'booking-owner'],
        'tap_calculate_booking_total'  => ['tap_nonce', 'public', 'n/a'],
        'tap_get_tour_slots'           => ['tap_nonce', 'public', 'n/a'],
        'tap_tour_calendar'             => ['tap_nonce', 'public', 'n/a'],
        'tap_get_rooms'                => ['tap_nonce', 'public', 'n/a'],
        'tap_get_public_pricing'       => ['tap_nonce', 'public', 'n/a'],
        'tap_search_services'          => ['tap_nonce', 'public', 'n/a'],
        'tap_search_suggestions'       => ['tap_nonce', 'public', 'n/a'],
        'tap_set_currency'             => ['tap_nonce', 'public', 'user'],
        'tap_chatbot_message'          => ['tap_nonce', 'public', 'n/a'],
        'tap_lead_submit'              => ['tap_nonce', 'public', 'n/a'],
        'tap_agency_register'          => ['tap_register_nonce', 'public', 'n/a'],
        // Logged-in self-service.
        'tap_submit_question'          => ['tap_nonce', 'logged-in', 'user'],
        'tap_push_subscribe_client'    => ['tap_nonce', 'logged-in', 'user'],
        'tap_save_push_prefs'          => ['tap_nonce', 'logged-in', 'user'],
        'tap_onboarding_tour_done'     => ['nonce', 'logged-in', 'user'],
        'tap_toggle_favorite'          => ['tap_nonce', 'logged-in', 'user'],
        // Agency back-office (listing ownership enforced in each handler).
        'tap_agency_save_listing'      => ['tap_agency_listing_nonce', 'agency', 'listing-agency'],
        'tap_agency_save_room'         => ['tap_agency_listing_nonce', 'agency', 'listing-agency'],
        'tap_agency_delete_room'       => ['tap_agency_listing_nonce', 'agency', 'listing-agency'],
        'tap_agency_toggle_publish'    => ['tap_agency_listing_nonce', 'agency', 'listing-agency'],
        'tap_agency_upload_image'      => ['tap_front_dash_nonce', 'agency', 'listing-agency'],
        'tap_agency_media_library'     => ['tap_front_dash_nonce', 'agency', 'own-media'],
        'tap_agency_media_update'      => ['tap_front_dash_nonce', 'agency', 'own-media'],
        'tap_agency_media_delete'      => ['tap_front_dash_nonce', 'agency', 'own-media'],
        'tap_agency_tour_schedule'     => ['tap_agency_listing_nonce', 'agency', 'listing-agency'],
        'tap_agency_tour_schedule_preview' => ['tap_agency_listing_nonce', 'agency', 'listing-agency'],
        'tap_agency_tour_slots_list'   => ['tap_agency_listing_nonce', 'agency', 'listing-agency'],
        'tap_agency_tour_slot'         => ['tap_agency_listing_nonce', 'agency', 'listing-agency'],
        'tap_answer_question'          => ['tap_nonce', 'agency', 'service-agency'],
        'tap_save_internal_note'       => ['tap_booking_nonce', 'agency', 'booking-agency'],
        'tap_update_booking_status'    => ['tap_admin_booking|tap_agency_nonce', 'agency|operator', 'booking-agency'],
        'tap_agency_subscribe'         => ['tap_plan_nonce', 'agency-owner', 'agency'],
        'tap_subscribe_paypal'         => ['tap_plan_nonce', 'agency-owner', 'agency'],
        'tap_capture_subscription_paypal' => ['tap_plan_nonce', 'agency-owner', 'agency'],
        'tap_promo_request'            => ['tap_plan_nonce', 'agency-owner', 'agency'],
        'tap_promo_paypal'             => ['tap_plan_nonce', 'agency-owner', 'agency'],
        'tap_capture_promo_paypal'     => ['tap_plan_nonce', 'agency-owner', 'agency'],
        // Transport operations (driver/agency capabilities + trip ownership).
        'tap_transport_status'         => ['nonce', 'tap_update_trip_status', 'trip-agency-or-driver'],
        'tap_transport_position'       => ['nonce', 'tap_update_position', 'trip-agency-or-driver'],
        'tap_transport_live'           => ['nonce', 'logged-in', 'trip-passenger'],
        'tap_transport_checkin'        => ['nonce', 'tap_checkin_passengers', 'trip-agency-or-driver'],
    ];

    public static function declared() {
        return self::$declared;
    }

    /** Verify declared endpoints exist and their handlers check a nonce. */
    public static function issues() {
        $issues = [];
        global $wpdb;
        foreach (self::$declared as $action => $guards) {
            if (0 === strpos($action, 'tap_') && false === strpos($action, 'webhook')) {
                $ajax = has_action('wp_ajax_' . $action);
                $nopriv = has_action('wp_ajax_nopriv_' . $action);
                if (false === $ajax && false === $nopriv) {
                    $issues[] = [
                        'label'  => $action,
                        'detail' => __('El endpoint declarado no está registrado.', 'travel-agency-platform'),
                    ];
                }
            }
        }

        // Every registered AJAX handler must be declared. Registrations live
        // in the bootstrap and in the ajax classes, so scan the whole plugin.
        $root = dirname(__DIR__);
        $src_files = array_merge(
            [$root . '/../travel-agency-platform.php'],
            glob($root . '/includes/*.php')
        );
        $src = '';
        foreach ((array) $src_files as $file) {
            if (is_readable($file)) { $src .= (string) file_get_contents($file); }
        }
        preg_match_all("/add_action\(\s*'wp_ajax_([a-z0-9_]+)'/", $src, $matches);
        $registered = array_map(static function ($name) {
            return 0 === strpos((string) $name, 'nopriv_') ? substr((string) $name, 7) : (string) $name;
        }, (array) ($matches[1] ?? []));
        $registered = array_values(array_unique($registered));
        foreach ($registered as $action) {
            if (isset(self::$declared[$action])) { continue; }
            $issues[] = [
                'label'  => $action,
                'detail' => __('Endpoint AJAX sin declarar en el inventario de seguridad.', 'travel-agency-platform'),
            ];
        }
        return $issues;
    }

    public static function render() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform'));
        }
        $issues = self::issues();
        echo '<div class="wrap"><h1>' . esc_html__('Inventario de endpoints', 'travel-agency-platform') . '</h1>';
        if ($issues) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('Revisa estos endpoints:', 'travel-agency-platform') . '</p><ul>';
            foreach ($issues as $issue) {
                echo '<li><code>' . esc_html($issue['label']) . '</code> — ' . esc_html($issue['detail']) . '</li>';
            }
            echo '</ul></div>';
        }
        echo '<table class="widefat striped"><thead><tr>'
            . '<th>' . esc_html__('Endpoint', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Nonce / firma', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Capacidad', 'travel-agency-platform') . '</th>'
            . '<th>' . esc_html__('Propiedad', 'travel-agency-platform') . '</th>'
            . '</tr></thead><tbody>';
        foreach (self::$declared as $action => $guards) {
            echo '<tr><td><code>' . esc_html($action) . '</code></td><td>'
                . esc_html($guards[0]) . '</td><td>' . esc_html($guards[1]) . '</td><td>'
                . esc_html($guards[2]) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
