<?php
defined('ABSPATH') || exit;

class TAP_Dashboard {

    /**
     * Runtime health checks (cron, email delivery, reconciliation, outbox).
     *
     * @return array<int,array{label:string,status:string,detail:string,url:string}>
     */
    public static function health_items() {
        global $wpdb;
        $items = [];
        $add = static function ($label, $status, $detail, $url = '') use (&$items) {
            $items[] = ['label' => $label, 'status' => $status, 'detail' => $detail, 'url' => $url];
        };

        // Cron: an overdue platform event means wp-cron is not running.
        $overdue = 0;
        foreach ((array) _get_cron_array() as $timestamp => $hooks) {
            if ((int) $timestamp >= time() - 15 * MINUTE_IN_SECONDS) {
                continue;
            }
            foreach ((array) $hooks as $hook => $events) {
                if (0 !== strpos((string) $hook, 'tap_')) {
                    continue;
                }
                foreach ((array) $events as $event) {
                    if (empty($event['args'])) {
                        $overdue++;
                    }
                }
            }
        }
        $add(
            __('Tareas programadas', 'travel-agency-platform'),
            $overdue > 0 ? 'warn' : 'ok',
            /* translators: %d: number of overdue events */
            $overdue > 0 ? sprintf(__('%d tareas atrasadas', 'travel-agency-platform'), $overdue) : __('al día', 'travel-agency-platform'),
            admin_url('admin.php?page=tap-launch-check')
        );

        // Email delivery in the last 7 days.
        $email_table = $wpdb->prefix . 'tap_email_log';
        $failed = 0;
        $sent = 0;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $email_table)) === $email_table) {
            $since = gmdate('Y-m-d H:i:s', current_time('timestamp') - 7 * DAY_IN_SECONDS);
            $failed = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$email_table} WHERE status = %s AND sent_at >= %s", 'failed', $since));
            $sent = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$email_table} WHERE status = %s AND sent_at >= %s", 'sent', $since));
        }
        $mail_total = $failed + $sent;
        $mail_status = 'ok';
        if ($failed > 0) {
            $mail_status = ($mail_total > 0 && ($failed / $mail_total) >= 0.2) ? 'fail' : 'warn';
        }
        $add(
            __('Emails', 'travel-agency-platform'),
            $mail_status,
            /* translators: 1: failed emails, 2: total emails */
            sprintf(__('%1$d fallidos de %2$d en 7 días', 'travel-agency-platform'), $failed, $mail_total),
            admin_url('admin.php?page=tap-email-templates')
        );

        // Financial reconciliation freshness.
        $reconciled = (string) get_option('tap_money_reconciled_at', '');
        $reconciled_ts = $reconciled ? (int) strtotime($reconciled) : 0;
        $add(
            __('Conciliación financiera', 'travel-agency-platform'),
            $reconciled_ts && (time() - $reconciled_ts) < 2 * DAY_IN_SECONDS ? 'ok' : 'warn',
            /* translators: %s: human-readable time difference */
            $reconciled_ts ? sprintf(__('última hace %s', 'travel-agency-platform'), human_time_diff($reconciled_ts)) : __('nunca ejecutada', 'travel-agency-platform'),
            admin_url('admin.php?page=tap-finance-exceptions')
        );

        // Outbox backlog: pending events that nobody is delivering.
        if (class_exists('TAP_Event_Outbox')) {
            $table = TAP_Event_Outbox::table();
            $pending = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status = 'pending'");
            $stuck = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE status = 'pending' AND created_at < %s",
                gmdate('Y-m-d H:i:s', current_time('timestamp') - HOUR_IN_SECONDS)
            ));
            $add(
                __('Cola de eventos', 'travel-agency-platform'),
                $stuck > 0 ? 'warn' : 'ok',
                /* translators: 1: pending events, 2: stuck events */
                sprintf(__('%1$d pendientes (%2$d atascados)', 'travel-agency-platform'), $pending, $stuck)
            );
        }

        return $items;
    }

    /**
     * Actionable "needs attention" counters, shared by the dashboard panel
     * and the daily admin digest.
     *
     * @return array<int,array{label:string,count:int,url:string}>
     */
    public static function attention_items() {
        global $wpdb;
        $items = [];
        $add = static function ($label, $count, $url) use (&$items) {
            $count = (int) $count;
            if ($count > 0) {
                $items[] = ['label' => $label, 'count' => $count, 'url' => $url];
            }
        };
        $add(
            __('Disputas abiertas', 'travel-agency-platform'),
            $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}tap_disputes WHERE status = 'open'"),
            admin_url('admin.php?page=tap-disputes')
        );
        $add(
            __('Liquidaciones pendientes', 'travel-agency-platform'),
            $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}tap_agency_payouts WHERE status = 'pending'"),
            admin_url('admin.php?page=tap-agency-payouts')
        );
        $add(
            __('Agencias por aprobar', 'travel-agency-platform'),
            $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s
                 WHERE p.post_type = %s AND p.post_status = 'publish'",
                '_tap_agency_status', 'pending', 'tap_agency'
            )),
            admin_url('admin.php?page=tap-agencies')
        );
        $add(
            __('Reseñas por moderar', 'travel-agency-platform'),
            $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}tap_reviews WHERE is_approved = 0"),
            admin_url('admin.php?page=tap-reviews')
        );
        if (class_exists('TAP_Money_Ledger')) {
            $add(
                __('Incidencias financieras', 'travel-agency-platform'),
                count(TAP_Money_Ledger::stored_issues()),
                admin_url('admin.php?page=tap-finance-exceptions')
            );
        }
        if (class_exists('TAP_Booking_Meta')) {
            $meta_table = TAP_Booking_Meta::table();
            if ($meta_table && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $meta_table)) === $meta_table) {
                $add(
                    __('Reembolsos pendientes', 'travel-agency-platform'),
                    $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$meta_table} WHERE meta_key = %s", '_tap_refund_pending')),
                    admin_url('admin.php?page=tap-bookings')
                );
            }
        }
        return $items;
    }

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_admin_menu'], 30);
        // Runs after every submenu registration: pure reordering, no URL/permission changes.
        add_action('admin_menu', [__CLASS__, 'reorder_admin_menu'], 99);
        add_action('admin_init', [TAP_Dashboard_Settings::class, 'register_settings']);
        // options.php hardcodes manage_options; align it with the page caps.
        add_filter('option_page_capability_tap_settings', static function () {
            return 'tap_manage_settings';
        });
        add_filter('option_page_capability_tap_privacy_group', static function () {
            return 'tap_manage_settings';
        });
        add_action('admin_init', [TAP_Dashboard_Bookings::class, 'maybe_export_bookings'], 5);
        add_action('admin_init', [TAP_Dashboard_Insights::class, 'maybe_export_analytics'], 5);
        add_action('admin_post_tap_destinations_save', [TAP_Dashboard_Destinations::class, 'handle_save']);
        add_action('admin_post_tap_destinations_add', [TAP_Dashboard_Destinations::class, 'handle_add']);
        add_action('admin_post_tap_landing_save', [TAP_Landing_Builder::class, 'handle_save']);
        add_action('wp_ajax_tap_landing_save_ajax', [TAP_Landing_Builder::class, 'ajax_save']);
        add_action('wp_ajax_tap_landing_preset', [TAP_Landing_Builder::class, 'ajax_preset']);
        TAP_Dashboard_Market::init();
        add_filter('manage_tap_accommodation_posts_columns', [TAP_Dashboard_Content::class, 'add_agency_column']);
        add_action('manage_tap_accommodation_posts_custom_column', [TAP_Dashboard_Content::class, 'render_agency_column'], 10, 2);
        add_filter('manage_tap_tour_posts_columns', [TAP_Dashboard_Content::class, 'add_agency_column']);
        add_action('manage_tap_tour_posts_custom_column', [TAP_Dashboard_Content::class, 'render_agency_column'], 10, 2);
        add_filter('manage_tap_transport_posts_columns', [TAP_Dashboard_Content::class, 'add_agency_column']);
        add_action('manage_tap_transport_posts_custom_column', [TAP_Dashboard_Content::class, 'render_agency_column'], 10, 2);
        add_filter('manage_tap_car_rental_posts_columns', [TAP_Dashboard_Content::class, 'add_agency_column']);
        add_action('manage_tap_car_rental_posts_custom_column', [TAP_Dashboard_Content::class, 'render_agency_column'], 10, 2);
        add_filter('manage_tap_boat_posts_columns', [TAP_Dashboard_Content::class, 'add_agency_column']);
        add_action('manage_tap_boat_posts_custom_column', [TAP_Dashboard_Content::class, 'render_agency_column'], 10, 2);
        add_filter('manage_tap_package_posts_columns', [TAP_Dashboard_Content::class, 'add_agency_column']);
        add_action('manage_tap_package_posts_custom_column', [TAP_Dashboard_Content::class, 'render_agency_column'], 10, 2);
        add_filter('manage_tap_equipment_posts_columns', [TAP_Dashboard_Content::class, 'add_agency_column']);
        add_action('manage_tap_equipment_posts_custom_column', [TAP_Dashboard_Content::class, 'render_agency_column'], 10, 2);
        add_filter('manage_tap_experience_posts_columns', [TAP_Dashboard_Content::class, 'add_agency_column']);
        add_action('manage_tap_experience_posts_custom_column', [TAP_Dashboard_Content::class, 'render_agency_column'], 10, 2);

        // Bulk approve/unpublish for every service type.
        foreach (array_keys(TAP_Post_Types::get_service_types()) as $pt) {
            add_filter("bulk_actions-edit-{$pt}", [__CLASS__, 'add_bulk_actions']);
            add_filter("handle_bulk_actions-edit-{$pt}", [__CLASS__, 'handle_bulk_actions'], 10, 3);
        }
        add_action('admin_notices', [__CLASS__, 'bulk_admin_notice']);
    }

    /** Add publish/unpublish options to the CPT list-table bulk dropdown. */
    public static function add_bulk_actions($actions) {
        if (!current_user_can('publish_posts')) {
            return $actions;
        }
        $actions['tap_publish_listings'] = __('Publicar seleccionados', 'travel-agency-platform');
        $actions['tap_unpublish_listings'] = __('Despublicar seleccionados', 'travel-agency-platform');
        return $actions;
    }

    /** Apply the selected bulk action using the canonical publish helper. */
    public static function handle_bulk_actions($redirect_to, $action, $post_ids) {
        if (!in_array($action, ['tap_publish_listings', 'tap_unpublish_listings'], true)) {
            return $redirect_to;
        }
        if (!current_user_can('publish_posts')) {
            return $redirect_to;
        }
        $publish = 'tap_publish_listings' === $action;
        $done = 0;
        foreach ((array) $post_ids as $id) {
            $post = get_post($id);
            if (!$post || !array_key_exists($post->post_type, TAP_Post_Types::get_service_types())) {
                continue;
            }
            $result = TAP_Ajax_Listing::set_listing_published($id, $publish);
            if (!is_wp_error($result)) {
                ++$done;
            }
        }
        return add_query_arg('tap_bulk_done', $done, $redirect_to);
    }

    /** One-line confirmation after a bulk publish/unpublish. */
    public static function bulk_admin_notice() {
        if (!isset($_GET['tap_bulk_done'])) {
            return;
        }
        $done = absint($_GET['tap_bulk_done']);
        echo '<div class="notice notice-success is-dismissible"><p>'
            . esc_html(sprintf(
                /* translators: %d: número de servicios actualizados */
                __('Se actualizaron %d servicios.', 'travel-agency-platform'),
                $done
            ))
            . '</p></div>';
    }

    /**
     * Group the platform submenu by workflow (operations, money, setup,
     * catalog). Every entry keeps its page slug, capability and callback:
     * only the sidebar order changes, so nothing can break by moving.
     */
    public static function reorder_admin_menu() {
        global $submenu;
        if (empty($submenu['travel-platform']) || !is_array($submenu['travel-platform'])) {
            return;
        }
        $order = [
            'travel-platform',
            // Operaciones
            'tap-bookings', 'tap-disputes', 'tap-agencies', 'tap-reviews', 'tap-moderation',
            // Dinero
            'tap-commissions', 'tap-agency-payouts', 'tap-finance-exceptions', 'tap-invoices',
            'tap-subscriptions', 'tap-plans', 'tap-promotions',
            // Configuración y seguridad
            'tap-settings', 'tap-security-headers', 'tap-launch-check', 'tap-users',
            // Catálogo, contenido y mercado
            'tap-destinations', 'tap-landing', 'tap-market', 'tap-coupons', 'tap-affiliates',
            'tap-reports', 'tap-analytics', 'tap-logs', 'tap-legal', 'tap-privacy',
            'tap-email-campaigns', 'tap-email-templates', 'tap-test-data',
            'tap-vehicles', 'tap-drivers', 'tap-routes', 'tap-trips',
            'tap-endpoint-inventory', 'tap-pii-inventory',
        ];
        $position = array_flip($order);
        $items = $submenu['travel-platform'];
        usort($items, static function ($a, $b) use ($position) {
            $pa = $position[$a[2]] ?? 999;
            $pb = $position[$b[2]] ?? 999;
            return $pa <=> $pb;
        });
        $submenu['travel-platform'] = $items;
    }

    public static function add_admin_menu() {
        add_menu_page(
            __('Travel Platform', 'travel-agency-platform'),
            __('Travel Platform', 'travel-agency-platform'),
            'manage_options',
            'travel-platform',
            [TAP_Dashboard_Bookings::class, 'dashboard_page'],
            'dashicons-admin-multisite',
            25
        );

        add_submenu_page(
            'travel-platform',
            __('Bookings', 'travel-agency-platform'),
            __('Bookings', 'travel-agency-platform'),
            'tap_manage_bookings',
            'tap-bookings',
            [TAP_Dashboard_Bookings::class, 'bookings_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Commissions', 'travel-agency-platform'),
            __('Commissions', 'travel-agency-platform'),
            'tap_manage_commissions',
            'tap-commissions',
            [TAP_Dashboard_Money::class, 'commissions_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Reviews', 'travel-agency-platform'),
            __('Reviews', 'travel-agency-platform'),
            'tap_manage_reviews',
            'tap-reviews',
            [TAP_Dashboard_Content::class, 'reviews_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Moderation', 'travel-agency-platform'),
            __('Moderation', 'travel-agency-platform'),
            'manage_options',
            'tap-moderation',
            [TAP_Dashboard_Content::class, 'moderation_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Disputes', 'travel-agency-platform'),
            __('Disputes', 'travel-agency-platform'),
            'tap_manage_disputes',
            'tap-disputes',
            [TAP_Dashboard_Money::class, 'disputes_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Agencies', 'travel-agency-platform'),
            __('Agencies', 'travel-agency-platform'),
            'tap_manage_agencies',
            'tap-agencies',
            [TAP_Dashboard_Content::class, 'agencies_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Reports', 'travel-agency-platform'),
            __('Reports', 'travel-agency-platform'),
            'tap_view_reports',
            'tap-reports',
            [TAP_Dashboard_Insights::class, 'reports_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Analytics', 'travel-agency-platform'),
            __('Analytics', 'travel-agency-platform'),
            'tap_view_reports',
            'tap-analytics',
            [TAP_Dashboard_Insights::class, 'analytics_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Invoices', 'travel-agency-platform'),
            __('Invoices', 'travel-agency-platform'),
            'manage_options',
            'tap-invoices',
            [TAP_Invoices::class, 'invoices_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Email campaigns', 'travel-agency-platform'),
            __('Email campaigns', 'travel-agency-platform'),
            'manage_options',
            'tap-email-campaigns',
            [TAP_Email_Campaigns::class, 'campaigns_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Plans', 'travel-agency-platform'),
            __('Plans', 'travel-agency-platform'),
            'manage_options',
            'tap-plans',
            [TAP_Dashboard_Settings::class, 'plans_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Subscriptions', 'travel-agency-platform'),
            __('Subscriptions', 'travel-agency-platform'),
            'manage_options',
            'tap-subscriptions',
            [TAP_Dashboard_Settings::class, 'subscriptions_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Promotions', 'travel-agency-platform'),
            __('Promotions', 'travel-agency-platform'),
            'manage_options',
            'tap-promotions',
            [TAP_Dashboard_Settings::class, 'promotions_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Settings', 'travel-agency-platform'),
            __('Settings', 'travel-agency-platform'),
            'tap_manage_settings',
            'tap-settings',
            [TAP_Dashboard_Settings::class, 'settings_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Destinations', 'travel-agency-platform'),
            __('Destinations', 'travel-agency-platform'),
            TAP_Dashboard_Destinations::CAP,
            'tap-destinations',
            [TAP_Dashboard_Destinations::class, 'render_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Landing Page', 'travel-agency-platform'),
            __('Landing Page', 'travel-agency-platform'),
            'manage_options',
            'tap-landing',
            [TAP_Landing_Builder::class, 'admin_page']
        );

        add_submenu_page(
            'travel-platform',
            __('Market tools', 'travel-agency-platform'),
            __('Market tools', 'travel-agency-platform'),
            'manage_options',
            'tap-market',
            [TAP_Dashboard_Market::class, 'render_page']
        );
    }

    /**
     * Keep the per-type "_is_active" flag in sync with post status. The public
     * archive filters on that flag, so publishing in wp-admin used to leave the
     * listing invisible. Also drops the cached KPI so counts update at once.
     */
    public static function sync_listing_active_on_status($new_status, $old_status, $post) {
        if (!$post || !array_key_exists($post->post_type, TAP_Post_Types::get_service_types())) {
            return;
        }
        $prefix = TAP_Post_Types::meta_prefix($post->post_type);
        if ('' === $prefix) {
            return;
        }
        update_post_meta($post->ID, '_tap_' . $prefix . '_is_active', 'publish' === $new_status ? '1' : '0');
        delete_transient('tap_listing_counts');
    }

    public static function listing_counts() {
        global $wpdb;
        $cached = get_transient('tap_listing_counts');
        if (is_array($cached)) {
            return $cached;
        }
        $result = [];
        $total  = 0;
        // One grouped query for every type instead of one per post type.
        // "Active" means published AND flagged active, not merely published.
        $types = [];
        $meta_keys = [];
        foreach (array_keys(TAP_Post_Types::get_service_types()) as $pt) {
            if ('tap_agency' === $pt) {
                continue;
            }
            $prefix = TAP_Post_Types::meta_prefix($pt);
            if (!$prefix) {
                $result[$pt] = 0;
                continue;
            }
            $types[] = $pt;
            $meta_keys[] = '_tap_' . $prefix . '_is_active';
            $result[$pt] = 0;
        }
        if ($types) {
            $type_ph = implode(',', array_fill(0, count($types), '%s'));
            $key_ph  = implode(',', array_fill(0, count($meta_keys), '%s'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.post_type, COUNT(*) c FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
                   AND m.meta_key IN ({$key_ph}) AND m.meta_value = '1'
                 WHERE p.post_type IN ({$type_ph}) AND p.post_status = 'publish'
                 GROUP BY p.post_type",
                array_merge($meta_keys, $types)
            ));
            foreach ((array) $rows as $row) {
                $result[$row->post_type] = (int) $row->c;
                $total += (int) $row->c;
            }
        }
        $result['total_services'] = $total;
        set_transient('tap_listing_counts', $result, 10 * MINUTE_IN_SECONDS);
        return $result;
    }

    public static function paginate($total, $per_page, $paged, $arg = 'paged') {
        $pages = (int) ceil($total / $per_page);
        if ($pages <= 1) return '';
        /* translators: %d: número total de elementos paginados */
        return '<div class="tablenav"><div class="tablenav-pages"><span class="displaying-num">' . sprintf(esc_html__('%d items', 'travel-agency-platform'), (int) $total) . '</span>'
            . paginate_links([
                'base'      => add_query_arg($arg, '%#%'),
                'format'    => '',
                'current'   => max(1, (int) $paged),
                'total'     => $pages,
                'prev_text' => '&laquo;',
                'next_text' => '&raquo;',
            ])
            . '</div></div>';
    }

    public static function csv_cell($value) {
        return class_exists('TAP_Csv') ? TAP_Csv::cell($value) : (string) $value;
    }

    /**
     * Verify the nonce carried by an admin POST.
     *
     * Shared by every back-office form handler, which previously re-declared
     * the same isset/wp_unslash/sanitize/verify prologue nine times.
     */
    public static function post_nonce_ok($action) {
        if (!isset($_POST['_wpnonce'])) {
            return false;
        }
        $nonce = sanitize_text_field(wp_unslash($_POST['_wpnonce']));
        return (bool) wp_verify_nonce($nonce, $action);
    }

    /**
     * True when the form $trigger was submitted with a valid $action nonce.
     */
    public static function post_verified($trigger, $action) {
        if (!isset($_POST[$trigger])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return false;
        }
        return self::post_nonce_ok($action);
    }
}
