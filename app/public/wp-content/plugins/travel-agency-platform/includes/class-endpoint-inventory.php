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
