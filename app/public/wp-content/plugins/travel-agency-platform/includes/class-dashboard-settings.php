<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.EscapeOutput
// phpcs:disable WordPress.WP.I18n.NonSingularStringLiteralText
// phpcs:disable WordPress.WP.GlobalVariablesOverride
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.Security.NonceVerification
// phpcs:disable WordPress.Security.EscapeOutput
/**
 * TAP_Dashboard_Settings — admin pages of settings: plans, subscriptions,
 * promotions and the settings screen itself.
 *
 * Extracted from TAP_Dashboard (god class split, Fase 2).
 */
defined('ABSPATH') || exit;

class TAP_Dashboard_Settings {
    public static function register_settings() {
        register_setting('tap_settings', 'tap_commission_default');
        register_setting('tap_settings', 'tap_unpaid_alert_days', [
            'type' => 'integer',
            'sanitize_callback' => 'absint',
            'default' => 3,
        ]);
        // Volume incentive tiers (sanitized in save handler below).
        foreach ([
            'tap_volume_tier2_min', 'tap_volume_tier3_min',
            'tap_volume_tier2_discount', 'tap_volume_tier3_discount',
            'tap_volume_floor_pct',
        ] as $tap_vol_key) {
            register_setting('tap_settings', $tap_vol_key, [
                'type' => 'number',
                'sanitize_callback' => function ($v) use ($tap_vol_key) {
                    // Spanish keyboards type decimals with a comma.
                    $n = floatval(str_replace(',', '.', (string) $v));
                    $caps = [
                        'tap_volume_tier2_min' => [0, 100000],
                        'tap_volume_tier3_min' => [0, 100000],
                        'tap_volume_tier2_discount' => [0, 25],
                        'tap_volume_tier3_discount' => [0, 25],
                        'tap_volume_floor_pct' => [0, 100],
                    ];
                    $range = $caps[$tap_vol_key];
                    return max($range[0], min($range[1], $n));
                },
            ]);
        }
        register_setting('tap_settings', 'tap_currency', [
            'type' => 'string',
            'sanitize_callback' => function ($value) {
                $value = strtoupper(sanitize_key($value));
                return in_array($value, TAP_Currency::codes(), true) ? $value : 'USD';
            },
        ]);
        register_setting('tap_settings', 'tap_booking_auto_confirm');
        register_setting('tap_settings', 'tap_stale_booking_hours');
        register_setting('tap_settings', 'tap_payment_hold_minutes', [
            'type' => 'integer',
            // No hard minimum: 0 is a documented "disable the hold" value and
            // tests/automations use short windows. The form itself enforces 5.
            'sanitize_callback' => function ($value) {
                return max(0, absint($value));
            },
        ]);
        register_setting('tap_settings', 'tap_request_payment_hold_minutes');
        register_setting('tap_settings', 'tap_terms_page');
        register_setting('tap_settings', 'tap_paypal_enabled');
        register_setting('tap_settings', 'tap_paypal_sandbox');
        register_setting('tap_settings', 'tap_paypal_client_id');
        // Secret fields never echo the stored value back into the form. An
        // empty submit keeps the previous value instead of wiping it.
        $keep_secret = static function ($key) {
            return static function ($value) use ($key) {
                $value = is_string($value) ? trim($value) : '';
                return '' === $value ? get_option($key, '') : sanitize_text_field($value);
            };
        };
        register_setting('tap_settings', 'tap_paypal_secret', ['sanitize_callback' => $keep_secret('tap_paypal_secret')]);
        register_setting('tap_settings', 'tap_paypal_webhook_id');
        register_setting('tap_settings', 'tap_onvo_enabled');
        register_setting('tap_settings', 'tap_onvo_secret_key', ['sanitize_callback' => $keep_secret('tap_onvo_secret_key')]);
        register_setting('tap_settings', 'tap_onvo_publishable_key');
        register_setting('tap_settings', 'tap_onvo_webhook_secret', ['sanitize_callback' => $keep_secret('tap_onvo_webhook_secret')]);
        register_setting('tap_settings', 'tap_onvo_app_fee', [
            'type' => 'number',
            'sanitize_callback' => function ($value) {
                $n = floatval(str_replace(',', '.', (string) $value));
                return max(0, min(100, $n));
            },
        ]);
        register_setting('tap_settings', 'tap_sinpe_enabled');
        register_setting('tap_settings', 'tap_sinpe_phone');
        register_setting('tap_settings', 'tap_manual_payment_enabled');
        register_setting('tap_settings', 'tap_manual_bank_info');
        register_setting('tap_settings', 'tap_vapid_public');
        register_setting('tap_settings', 'tap_vapid_private', ['sanitize_callback' => $keep_secret('tap_vapid_private')]);
        register_setting('tap_settings', 'tap_default_gateway');
        register_setting('tap_settings', 'tap_booking_fee_type', [
            'type' => 'string',
            'sanitize_callback' => function ($value) {
                return in_array($value, ['none', 'fixed', 'percent'], true) ? $value : 'none';
            },
        ]);
        register_setting('tap_settings', 'tap_booking_fee_value', [
            'type' => 'number',
            'sanitize_callback' => function ($value) {
                return max(0, floatval(str_replace(',', '.', (string) $value)));
            },
        ]);
        register_setting('tap_settings', 'tap_auto_payment_reminders');
        register_setting('tap_settings', 'tap_payment_reminder_hours', [
            'type' => 'number',
            'sanitize_callback' => function ($value) {
                return max(1, (int) $value);
            },
        ]);
        register_setting('tap_settings', 'tap_auto_prearrival');
        register_setting('tap_settings', 'tap_auto_review_request');
        register_setting('tap_settings', 'tap_auto_expiry_warnings');
        register_setting('tap_settings', 'tap_expiry_warn_days', [
            'type' => 'number',
            'sanitize_callback' => function ($value) {
                return max(1, (int) $value);
            },
        ]);
        register_setting('tap_settings', 'tap_auto_lead_ack');
        register_setting('tap_settings', 'tap_admin_digest_enabled');
        register_setting('tap_settings', 'tap_admin_digest_email', [
            'type' => 'string',
            'sanitize_callback' => function ($value) {
                $email = sanitize_email((string) $value);
                return is_email($email) ? $email : '';
            },
        ]);

        foreach (TAP_Booking::service_type_slugs() as $slug) {
            register_setting('tap_settings', 'tap_cancel_policy_' . $slug, [
                'type' => 'string',
                'sanitize_callback' => function ($value) {
                    return in_array($value, array_keys(TAP_Refunds::cancellation_policies()), true) ? $value : 'flexible';
                },
            ]);
        }
        register_setting('tap_settings', 'tap_booking_auto_complete');
    }

    /**
     * Cached published-listing counts by post type (10 min transient) so the
     * dashboard does not run up to 13 wp_count_posts queries on every view.
     */

    public static function plans_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform'));
        }
        global $wpdb;
        $t = $wpdb->prefix . 'tap_plans';

        if (TAP_Dashboard::post_verified('tap_save_plans', 'tap_save_plans')) {
            foreach ((array) wp_unslash($_POST['tap_plans'] ?? []) as $id => $row) {
                $id = (int) $id;
                $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id = %d", $id));
                if (!$existing) {
                    continue;
                }
                $wpdb->update(
                    $t,
                    [
                        'name'           => sanitize_text_field(wp_unslash($row['name'] ?? $existing->name)),
                        'price_monthly'  => max(0, floatval($row['price_monthly'] ?? $existing->price_monthly)),
                        'commission_rate'=> (isset($row['commission_rate']) && $row['commission_rate'] !== '') ? max(0, floatval($row['commission_rate'])) : null,
                        'listing_limit'  => (int) ($row['listing_limit'] ?? $existing->listing_limit),
                        'featured_slots' => max(0, (int) ($row['featured_slots'] ?? $existing->featured_slots)),
                        'features'       => sanitize_textarea_field(wp_unslash($row['features'] ?? '')),
                        'is_active'      => !empty($row['is_active']) ? 1 : 0,
                    ],
                    ['id' => $id]
                );
            }
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Plans saved.', 'travel-agency-platform') . '</p></div>';
        }

        echo '<div class="wrap"><h1>' . esc_html__('Subscription Plans', 'travel-agency-platform') . '</h1>';
        echo '<p class="description">' . esc_html__('Commission rate (%) is used while the plan is active; leave blank to keep the agency/global commission. Listing limit -1 = unlimited.', 'travel-agency-platform') . '</p>';
        echo '<form method="post">';
        wp_nonce_field('tap_save_plans');
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
        foreach (['Plan', 'Precio/mes', 'Comisión %', 'Límite listados', 'Destacados', 'Características', 'Activo'] as $h) {
            echo '<th>' . esc_html($h) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ((array) $wpdb->get_results("SELECT * FROM $t ORDER BY price_monthly ASC, id ASC") as $p) {
            $features_txt = implode("\n", (array) json_decode($p->features ?: '', true)) ?: $p->features;
            echo '<tr>';
            echo '<td><input type="text" name="tap_plans[' . (int) $p->id . '][name]" value="' . esc_attr($p->name) . '" class="regular-text"></td>';
            echo '<td><input type="number" name="tap_plans[' . (int) $p->id . '][price_monthly]" value="' . esc_attr($p->price_monthly) . '" min="0" step="0.01" style="width:90px;"></td>';
            echo '<td><input type="number" name="tap_plans[' . (int) $p->id . '][commission_rate]" value="' . esc_attr($p->commission_rate === null ? '' : $p->commission_rate) . '" min="0" step="0.01" style="width:70px;" placeholder="' . esc_attr__('estándar', 'travel-agency-platform') . '"></td>';
            echo '<td><input type="number" name="tap_plans[' . (int) $p->id . '][listing_limit]" value="' . esc_attr($p->listing_limit) . '" style="width:80px;"></td>';
            echo '<td><input type="number" name="tap_plans[' . (int) $p->id . '][featured_slots]" value="' . esc_attr($p->featured_slots) . '" min="0" style="width:70px;"></td>';
            echo '<td><textarea name="tap_plans[' . (int) $p->id . '][features]" rows="3" cols="30" placeholder="' . esc_attr__('una por línea', 'travel-agency-platform') . '">' . esc_textarea($features_txt) . '</textarea></td>';
            echo '<td><input type="checkbox" name="tap_plans[' . (int) $p->id . '][is_active]" value="1" ' . checked(1, $p->is_active, false) . '></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        submit_button(__('Save plans', 'travel-agency-platform'), 'primary', 'tap_save_plans');
        echo '</form></div>';
    }


    public static function subscriptions_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform'));
        }
        global $wpdb;
        $t_sub  = $wpdb->prefix . 'tap_agency_subscriptions';
        $t_plan = $wpdb->prefix . 'tap_plans';
        $t_age  = $wpdb->prefix . 'tap_agencies';

        if (TAP_Dashboard::post_verified('tap_mark_paid', 'tap_mark_subscription_paid')) {
            $sub_id = intval($_POST['sub_id'] ?? 0);
            $months = intval($_POST['months'] ?? 1);
            $result = TAP_Subscriptions::mark_paid($sub_id, get_current_user_id(), $months);
            if (is_wp_error($result)) {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($result->get_error_message()) . '</p></div>';
            } else {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(/* translators: %s: fecha de vencimiento de la suscripción. */ __('Subscription marked as paid until %s', 'travel-agency-platform'), $result)) . '</p></div>';
            }
        }

        if (TAP_Dashboard::post_verified('tap_expire_sub', 'tap_expire_subscription')) {
            $wpdb->update($t_sub, ['status' => 'expired'], ['id' => intval($_POST['sub_id'] ?? 0)]);
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Subscription expired.', 'travel-agency-platform') . '</p></div>';
        }

        $sub_per_page = 50;
        $sub_paged    = max(1, absint($_GET['paged'] ?? 1));
        $sub_total    = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_sub");
        $subs = $wpdb->get_results($wpdb->prepare(
            "SELECT s.*, a.name AS agency_name, p.name AS plan_name, p.price_monthly
             FROM $t_sub s
             LEFT JOIN $t_age a ON a.id = s.agency_id
             LEFT JOIN $t_plan p ON p.id = s.plan_id
             ORDER BY s.created_at DESC LIMIT %d OFFSET %d",
            $sub_per_page,
            ($sub_paged - 1) * $sub_per_page
        ));
        $pending = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_sub WHERE status = 'pending'");
        $active  = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_sub WHERE status = 'active'");

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Agency Subscriptions', 'travel-agency-platform') . '</h1>';
        echo TAP_Dashboard::paginate($sub_total, $sub_per_page, $sub_paged);
        echo '<div class="tap-stat-grid" style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px;">';
        echo '<div class="tap-stat-card"><span class="tap-stat-number">' . esc_html($active) . '</span><span class="tap-stat-label">' . esc_html__('Activas', 'travel-agency-platform') . '</span></div>';
        echo '<div class="tap-stat-card"><span class="tap-stat-number" style="color:#b45309;">' . esc_html($pending) . '</span><span class="tap-stat-label">' . esc_html__('Pendientes de pago', 'travel-agency-platform') . '</span></div>';
        echo '</div>';
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
        foreach (['Agencia', 'Plan', 'Precio', 'Estado', 'Pagado hasta', 'Pago', 'Creado', 'Acciones'] as $h) {
            echo '<th>' . esc_html($h) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if (!$subs) {
            echo '<tr><td colspan="8">' . esc_html__('No subscriptions yet.', 'travel-agency-platform') . '</td></tr>';
        }
        foreach ($subs as $s) {
            $status_color = 'active' === $s->status ? '#047857' : ('pending' === $s->status ? '#b45309' : '#94a3b8');
            echo '<tr>';
            echo '<td>' . esc_html($s->agency_name ?: ('#' . $s->agency_id)) . '</td>';
            echo '<td>' . esc_html($s->plan_name ?: '—') . '</td>';
            echo '<td>' . esc_html(TAP_Currency::fmt($s->price_monthly)) . '/mes</td>';
            echo '<td style="color:' . esc_attr($status_color) . ';font-weight:600;">' . esc_html(TAP_Labels::status('subscription', $s->status)) . '</td>';
            echo '<td>' . esc_html($s->paid_until ?: '—') . '</td>';
            echo '<td>' . esc_html($s->payment_method . ' · ' . $s->payment_status) . '</td>';
            echo '<td>' . esc_html($s->created_at) . '</td>';
            echo '<td>';
            echo '<form method="post" style="display:inline-block;margin-right:8px;">';
            wp_nonce_field('tap_mark_subscription_paid');
            echo '<input type="hidden" name="sub_id" value="' . (int) $s->id . '">';
            echo '<input type="number" name="months" value="1" min="1" max="24" style="width:60px;">';
            submit_button(__('Marcar pagado', 'travel-agency-platform'), 'small', 'tap_mark_paid', false);
            echo '</form>';
            if ('expired' !== $s->status) {
                echo '<form method="post" style="display:inline-block;">';
                wp_nonce_field('tap_expire_subscription');
                echo '<input type="hidden" name="sub_id" value="' . (int) $s->id . '">';
                submit_button(__('Expirar', 'travel-agency-platform'), 'small', 'tap_expire_sub', false);
                echo '</form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }


    public static function promotions_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform'));
        }
        global $wpdb;
        $t_promo = $wpdb->prefix . 'tap_promos';
        $t_age   = $wpdb->prefix . 'tap_agencies';

        if (TAP_Dashboard::post_verified('tap_promo_activate', 'tap_promo_activate_nonce')) {
            $months = min(24, max(1, intval($_POST['months'] ?? 1)));
            $result = class_exists('TAP_Promotions') ? TAP_Promotions::activate(intval($_POST['promo_id'] ?? 0), get_current_user_id(), $months) : null;
            if (is_wp_error($result)) {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($result->get_error_message()) . '</p></div>';
            } else {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(/* translators: %s: fecha de vencimiento de la promoción. */ __('Promotion activated until %s', 'travel-agency-platform'), $result)) . '</p></div>';
            }
        }

        if (TAP_Dashboard::post_verified('tap_promo_expire', 'tap_promo_expire_nonce')) {
            if (class_exists('TAP_Promotions')) {
                TAP_Promotions::expire(intval($_POST['promo_id'] ?? 0));
            }
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Promotion expired.', 'travel-agency-platform') . '</p></div>';
        }

        $promo_per_page = 50;
        $promo_paged    = max(1, absint($_GET['paged'] ?? 1));
        $promo_total    = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_promo");
        $promos = $wpdb->get_results($wpdb->prepare(
            "SELECT p.*, a.name AS agency_name
             FROM $t_promo p
             LEFT JOIN $t_age a ON a.id = p.agency_id
             ORDER BY p.created_at DESC LIMIT %d OFFSET %d",
            $promo_per_page,
            ($promo_paged - 1) * $promo_per_page
        ));
        $pending = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_promo WHERE status = 'pending'");
        $active  = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_promo WHERE status = 'active'");
        $confirmed_total = (float) $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM $t_promo WHERE status = 'active'");
        $price = class_exists('TAP_Promotions') ? TAP_Promotions::get_price() : 0;

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Listado Promotions (Destacados)', 'travel-agency-platform') . '</h1>';
        echo TAP_Dashboard::paginate($promo_total, $promo_per_page, $promo_paged);
        /* translators: %s: precio mensual del destacado */
        echo '<p class="description">' . esc_html(sprintf(__('Precio por destacado: %s/mes por listado. Confirma el pago para activar la promoción hasta la fecha correspondiente.', 'travel-agency-platform'), TAP_Currency::fmt($price))) . '</p>';
        echo '<div class="tap-stat-grid" style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px;">';
        echo '<div class="tap-stat-card"><span class="tap-stat-number" style="color:#047857;">' . esc_html($active) . '</span><span class="tap-stat-label">' . esc_html__('Activos', 'travel-agency-platform') . '</span></div>';
        echo '<div class="tap-stat-card"><span class="tap-stat-number" style="color:#b45309;">' . esc_html($pending) . '</span><span class="tap-stat-label">' . esc_html__('Pendientes de pago', 'travel-agency-platform') . '</span></div>';
        echo '<div class="tap-stat-card"><span class="tap-stat-number">' . esc_html(TAP_Currency::fmt($confirmed_total)) . '</span><span class="tap-stat-label">' . esc_html__('Facturado en destacados', 'travel-agency-platform') . '</span></div>';
        echo '</div>';
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
        foreach (['Agencia', 'Listado', 'Meses', 'Monto', 'Estado', 'Hasta', 'Solicitado', 'Acciones'] as $h) {
            echo '<th>' . esc_html($h) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if (!$promos) {
            echo '<tr><td colspan="8">' . esc_html__('No promotions yet.', 'travel-agency-platform') . '</td></tr>';
        }
        foreach ($promos as $p) {
            $title = get_the_title($p->listing_id);
            if (empty($title)) {
                $title = __('Listado borrado', 'travel-agency-platform');
            }
            $status_color = 'active' === $p->status ? '#047857' : ('pending' === $p->status ? '#b45309' : '#94a3b8');
            $status_labels = [
                'pending'   => __('Pendiente de pago', 'travel-agency-platform'),
                'active'    => __('Activa', 'travel-agency-platform'),
                'expired'   => __('Expirada', 'travel-agency-platform'),
                'cancelled' => __('Cancelada', 'travel-agency-platform'),
                'refunded'  => __('Reembolsada', 'travel-agency-platform'),
            ];
            $status_label = $status_labels[$p->status] ?? ucfirst((string) $p->status);
            echo '<tr>';
            echo '<td>' . esc_html($p->agency_name ?: ('#' . $p->agency_id)) . '</td>';
            echo '<td>' . esc_html($title) . ' <small>(' . esc_html(str_replace('tap_', '', (string) get_post_type($p->listing_id))) . ')</small></td>';
            echo '<td>' . esc_html($p->months) . '</td>';
            echo '<td>' . esc_html(TAP_Currency::fmt($p->amount)) . '</td>';
            echo '<td style="color:' . esc_attr($status_color) . ';font-weight:600;">' . esc_html($status_label) . '</td>';
            echo '<td>' . esc_html($p->paid_until ?: '—') . '</td>';
            echo '<td>' . esc_html($p->created_at) . '</td>';
            echo '<td>';
            echo '<form method="post" style="display:inline-block;margin-right:8px;">';
            wp_nonce_field('tap_promo_activate_nonce');
            echo '<input type="hidden" name="promo_id" value="' . (int) $p->id . '">';
            echo '<input type="number" name="months" value="' . esc_attr($p->months) . '" min="1" max="24" style="width:60px;">';
            submit_button(__('Marcar activo', 'travel-agency-platform'), 'small', 'tap_promo_activate', false);
            echo '</form>';
            if ('expired' !== $p->status) {
                echo '<form method="post" style="display:inline-block;">';
                wp_nonce_field('tap_promo_expire_nonce');
                echo '<input type="hidden" name="promo_id" value="' . (int) $p->id . '">';
                submit_button(__('Expirar', 'travel-agency-platform'), 'small', 'tap_promo_expire', false);
                echo '</form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }


    public static function settings_page() {
        settings_errors();
        if (!current_user_can('tap_manage_settings') && !current_user_can('manage_options')) {
            wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform'));
        }
        // Secret fields always render empty (empty = keep the stored value),
        // so show whether a value is actually stored to avoid "it did not save".
        $tap_secret_state = static function ($option) {
            $set = '' !== (string) get_option($option, '');
            return '<span class="tap-secret-state' . ($set ? ' is-set' : '') . '">'
                . ($set ? esc_html__('Configurada', 'travel-agency-platform') : esc_html__('No configurada', 'travel-agency-platform'))
                . '</span>';
        };
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Travel Platform Settings', 'travel-agency-platform'); ?></h1>
            <nav class="tap-settings-tabs" style="margin-bottom:16px;">
                <a href="#tab-general" class="tap-settings-tab-link is-active" data-tab="general"><?php esc_html_e('General', 'travel-agency-platform'); ?></a>
                <a href="#tab-booking" class="tap-settings-tab-link" data-tab="booking"><?php esc_html_e('Booking', 'travel-agency-platform'); ?></a>
                <a href="#tab-cancel" class="tap-settings-tab-link" data-tab="cancel"><?php esc_html_e('Cancelación', 'travel-agency-platform'); ?></a>
                <a href="#tab-automations" class="tap-settings-tab-link" data-tab="automations"><?php esc_html_e('Automations', 'travel-agency-platform'); ?></a>
                <a href="#tab-payments" class="tap-settings-tab-link" data-tab="payments"><?php esc_html_e('Pagos', 'travel-agency-platform'); ?></a>
            </nav>
            <form method="post" action="options.php">
                <?php settings_fields('tap_settings'); ?>
                <div class="tap-settings-tab-content" data-tab="general">
                <table class="form-table">
                    <tr>
                        <th><label for="tap_commission_default"><?php esc_html_e('Default Commission %', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_commission_default" name="tap_commission_default" value="<?php echo esc_attr(get_option('tap_commission_default', '10')); ?>" min="0" max="100" step="0.01" class="regular-text"> <span aria-hidden="true">%</span></td>
                    </tr>
                    <tr>
                        <th><label for="tap_unpaid_alert_days"><?php esc_html_e('Alerta de pagos pendientes (días)', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <input type="number" id="tap_unpaid_alert_days" name="tap_unpaid_alert_days" value="<?php echo esc_attr(get_option('tap_unpaid_alert_days', 3)); ?>" min="1" step="1" class="small-text">
                            <p class="description"><?php esc_html_e('El administrador recibe un resumen diario de las reservas impagas más antiguas que este número de días.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th colspan="2"><h3><?php esc_html_e('Incentivo por volumen', 'travel-agency-platform'); ?></h3>
                            <p class="description"><?php esc_html_e('Las agencias con más reservas pagadas al mes pagan menos comisión. La tasa nunca baja del porcentaje mínimo de la tasa pactada.', 'travel-agency-platform'); ?></p>
                        </th>
                    </tr>
                    <tr>
                        <th><label for="tap_volume_tier2_min"><?php esc_html_e('Nivel 2 — desde reservas/mes', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_volume_tier2_min" name="tap_volume_tier2_min" value="<?php echo esc_attr(get_option('tap_volume_tier2_min', '11')); ?>" min="0" step="1" class="small-text"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_volume_tier2_discount"><?php esc_html_e('Nivel 2 — descuento (puntos)', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_volume_tier2_discount" name="tap_volume_tier2_discount" value="<?php echo esc_attr(get_option('tap_volume_tier2_discount', '1')); ?>" min="0" step="0.01" class="small-text"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_volume_tier3_min"><?php esc_html_e('Nivel 3 — desde reservas/mes', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_volume_tier3_min" name="tap_volume_tier3_min" value="<?php echo esc_attr(get_option('tap_volume_tier3_min', '31')); ?>" min="0" step="1" class="small-text"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_volume_tier3_discount"><?php esc_html_e('Nivel 3 — descuento (puntos)', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_volume_tier3_discount" name="tap_volume_tier3_discount" value="<?php echo esc_attr(get_option('tap_volume_tier3_discount', '2')); ?>" min="0" step="0.01" class="small-text"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_volume_floor_pct"><?php esc_html_e('Tasa mínima (% de la base)', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_volume_floor_pct" name="tap_volume_floor_pct" value="<?php echo esc_attr(get_option('tap_volume_floor_pct', '50')); ?>" min="0" max="100" step="1" class="small-text"> %</td>
                    </tr>
                    <tr>
                        <th><label for="tap_currency"><?php esc_html_e('Default Currency', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <select id="tap_currency" name="tap_currency">
                                <?php foreach (TAP_Currency::codes() as $tap_code): ?>
                                <option value="<?php echo esc_attr($tap_code); ?>" <?php selected(TAP_Currency::code(), $tap_code); ?>>
                                    <?php echo esc_html($tap_code . ' (' . TAP_Currency::symbol($tap_code) . ')'); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="tap_booking_auto_confirm"><?php esc_html_e('Auto-confirm Bookings', 'travel-agency-platform'); ?></label></th>
                        <td><input type="hidden" name="tap_booking_auto_confirm" value="0"><input type="checkbox" id="tap_booking_auto_confirm" name="tap_booking_auto_confirm" value="1" <?php checked('1', get_option('tap_booking_auto_confirm', '0')); ?>></td>
                    </tr>
                    <tr>
                        <th><label for="tap_stale_booking_hours"><?php esc_html_e('Cancelar pendientes tras (horas)', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_stale_booking_hours" name="tap_stale_booking_hours" value="<?php echo esc_attr(get_option('tap_stale_booking_hours', '24')); ?>" min="1" step="1" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_payment_hold_minutes"><?php esc_html_e('Hold de pago (minutos)', 'travel-agency-platform'); ?></label></th>
                        <?php $tap_hold = (string) get_option('tap_payment_hold_minutes', ''); ?>
                        <td><input type="number" id="tap_payment_hold_minutes" name="tap_payment_hold_minutes" value="<?php echo esc_attr('' === $tap_hold ? '30' : $tap_hold); ?>" min="5" step="5" class="regular-text">
                        <p class="description"><?php esc_html_e('Tiempo que un usuario tiene para completar el pago antes de que la reserva se cancele automáticamente y se libere el slot.', 'travel-agency-platform'); ?></p></td>
                    </tr>
                    <tr>
                        <th><label for="tap_request_payment_hold_minutes"><?php esc_html_e('Pago tras aceptar solicitud (minutos)', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_request_payment_hold_minutes" name="tap_request_payment_hold_minutes" value="<?php echo esc_attr(get_option('tap_request_payment_hold_minutes', '1440')); ?>" min="30" step="30" class="regular-text">
                        <p class="description"><?php esc_html_e('Ventana de pago que se abre cuando la agencia acepta una solicitud. Por defecto 24 horas (1440 minutos), porque la aceptación puede ocurrir horas después de la reserva.', 'travel-agency-platform'); ?></p></td>
                    </tr>
                    <tr>
                        <th><label for="tap_terms_page"><?php esc_html_e('Terms & Conditions Page', 'travel-agency-platform'); ?></label></th>
                        <td><?php wp_dropdown_pages(['name' => 'tap_terms_page', 'selected' => get_option('tap_terms_page', ''), 'show_option_none' => __('-- Select --', 'travel-agency-platform')]); ?></td>
                    </tr>
                    <tr>
                        <th><label for="tap_default_gateway"><?php esc_html_e('Default Payment Gateway', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <select id="tap_default_gateway" name="tap_default_gateway">
                                <option value="paypal" <?php selected('paypal', get_option('tap_default_gateway', 'paypal')); ?>><?php esc_html_e('PayPal', 'travel-agency-platform'); ?></option>
                                <option value="onvo" <?php selected('onvo', get_option('tap_default_gateway', 'paypal')); ?>><?php esc_html_e('Onvo Pay', 'travel-agency-platform'); ?></option>
                            </select>
                        </td>
                    </tr>
                </table>
                </div>

                <div class="tap-settings-tab-content" data-tab="booking" style="display:none;">
                <h2 style="margin-top: 30px;"><?php esc_html_e('Booking Fee (agency)', 'travel-agency-platform'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><label for="tap_booking_fee_type"><?php esc_html_e('Fee Type', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <select id="tap_booking_fee_type" name="tap_booking_fee_type">
                                <option value="none" <?php selected('none', get_option('tap_booking_fee_type', 'none')); ?>><?php esc_html_e('No fee', 'travel-agency-platform'); ?></option>
                                <option value="fixed" <?php selected('fixed', get_option('tap_booking_fee_type', 'none')); ?>><?php esc_html_e('Fixed amount', 'travel-agency-platform'); ?></option>
                                <option value="percent" <?php selected('percent', get_option('tap_booking_fee_type', 'none')); ?>><?php esc_html_e('Percentage of total', 'travel-agency-platform'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Se descuenta de la liquidación de la agencia y se registra en la reserva. No se suma al total que paga el viajero.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="tap_booking_fee_value"><?php esc_html_e('Fee Value', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_booking_fee_value" name="tap_booking_fee_value" min="0" step="0.01" value="<?php echo esc_attr(get_option('tap_booking_fee_value', '0')); ?>" class="regular-text" style="width: 140px;"> <span id="tap-fee-unit" aria-hidden="true"><?php echo esc_html('%' === get_option('tap_booking_fee_type', 'none') ? '%' : TAP_Currency::symbol()); ?></span></td>
                    </tr>
                </table>
                </div>

                <div class="tap-settings-tab-content" data-tab="cancel" style="display:none;">
                <h2 style="margin-top: 30px;"><?php esc_html_e('Cancellation policies (T7, booking lifecycle)', 'travel-agency-platform'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e('Definiciones', 'travel-agency-platform'); ?></th>
                        <td>
                            <ul style="margin:0;padding-left:18px;list-style:disc;">
                                <li><?php esc_html_e('Flexible — reembolso total si cancelas al menos 24h antes del check-in.', 'travel-agency-platform'); ?></li>
                                <li><?php esc_html_e('Moderada — reembolso total 5 días antes; 50% entre 2 y 5 días; 0% menos de 2 días.', 'travel-agency-platform'); ?></li>
                                <li><?php esc_html_e('Estricta — 50% de reembolso hasta 7 días antes; 0% después.', 'travel-agency-platform'); ?></li>
                                <li><?php esc_html_e('No reembolsable — sin reembolso.', 'travel-agency-platform'); ?></li>
                            </ul>
                            <p class="description"><?php esc_html_e('La política efectiva de un listado se resuelve así: política propia del listado → política por defecto del tipo de servicio (abajo). La agencia puede fijar una política distinta por listado en el editor de su alojamiento/tour.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                    <?php foreach (TAP_Booking::service_type_slugs() as $slug) : ?>
                        <tr>
                            <th><label for="tap_cancel_policy_<?php echo esc_attr($slug); ?>"><?php echo esc_html(TAP_Booking::service_type_labels()[$slug] ?? $slug); ?></label></th>
                            <td>
                                <select id="tap_cancel_policy_<?php echo esc_attr($slug); ?>" name="tap_cancel_policy_<?php echo esc_attr($slug); ?>">
                                    <?php foreach (TAP_Refunds::cancellation_policies() as $key => $label) : ?>
                                        <option value="<?php echo esc_attr($key); ?>" <?php selected($key, get_option('tap_cancel_policy_' . $slug, TAP_Refunds::default_cancellation_policy($slug))); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <th><label for="tap_booking_auto_complete"><?php esc_html_e('Auto-completar reservas', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <input type="hidden" name="tap_booking_auto_complete" value="0">
                            <input type="checkbox" id="tap_booking_auto_complete" name="tap_booking_auto_complete" value="1" <?php checked('1', get_option('tap_booking_auto_complete', '1')); ?>>
                            <p class="description"><?php esc_html_e('Marcar automáticamente como "completada" toda reserva confirmada cuya fecha de salida ya pasó.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                </table>
                </div>

                <div class="tap-settings-tab-content" data-tab="automations" style="display:none;">
                <h2 style="margin-top: 30px;"><?php esc_html_e('Automations (T4, daily cron)', 'travel-agency-platform'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><label for="tap_auto_payment_reminders"><?php esc_html_e('Payment reminders', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <input type="hidden" name="tap_auto_payment_reminders" value="0">
                            <input type="checkbox" id="tap_auto_payment_reminders" name="tap_auto_payment_reminders" value="1" <?php checked('1', get_option('tap_auto_payment_reminders', '0')); ?>>
                            <p class="description"><?php esc_html_e('Email guests with pending/request bookings that never got paid.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="tap_payment_reminder_hours"><?php esc_html_e('Remind after (hours)', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_payment_reminder_hours" name="tap_payment_reminder_hours" min="1" step="1" value="<?php echo esc_attr(get_option('tap_payment_reminder_hours', '12')); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_auto_prearrival"><?php esc_html_e('Pre-arrival message', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <input type="hidden" name="tap_auto_prearrival" value="0">
                            <input type="checkbox" id="tap_auto_prearrival" name="tap_auto_prearrival" value="1" <?php checked('1', get_option('tap_auto_prearrival', '0')); ?>>
                            <p class="description"><?php esc_html_e('Send guests a heads-up when their confirmed stay starts within 48h.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="tap_auto_review_request"><?php esc_html_e('Post-stay review request', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <input type="hidden" name="tap_auto_review_request" value="0">
                            <input type="checkbox" id="tap_auto_review_request" name="tap_auto_review_request" value="1" <?php checked('1', get_option('tap_auto_review_request', '0')); ?>>
                            <p class="description"><?php esc_html_e('Ask guests to leave a review a few days after a completed stay.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="tap_auto_expiry_warnings"><?php esc_html_e('Expiry warnings', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <input type="hidden" name="tap_auto_expiry_warnings" value="0">
                            <input type="checkbox" id="tap_auto_expiry_warnings" name="tap_auto_expiry_warnings" value="1" <?php checked('1', get_option('tap_auto_expiry_warnings', '0')); ?>>
                            <p class="description"><?php esc_html_e('Email agencies when their plan subscription or a featured listing is near expiry.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="tap_expiry_warn_days"><?php esc_html_e('Warn days before expiry', 'travel-agency-platform'); ?></label></th>
                        <td><input type="number" id="tap_expiry_warn_days" name="tap_expiry_warn_days" min="1" step="1" value="<?php echo esc_attr(get_option('tap_expiry_warn_days', '3')); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_auto_lead_ack"><?php esc_html_e('Contact auto-reply', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <input type="hidden" name="tap_auto_lead_ack" value="0">
                            <input type="checkbox" id="tap_auto_lead_ack" name="tap_auto_lead_ack" value="1" <?php checked('1', get_option('tap_auto_lead_ack', '1')); ?>>
                            <p class="description"><?php esc_html_e('Send an acknowledgment email to people who use the contact form.', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="tap_admin_digest_enabled"><?php esc_html_e('Resumen diario por email', 'travel-agency-platform'); ?></label></th>
                        <td>
                            <input type="hidden" name="tap_admin_digest_enabled" value="0">
                            <input type="checkbox" id="tap_admin_digest_enabled" name="tap_admin_digest_enabled" value="1" <?php checked('1', get_option('tap_admin_digest_enabled', '1')); ?>>
                            <p class="description"><?php esc_html_e('Un correo al día con lo que requiere atención (solo si hay pendientes).', 'travel-agency-platform'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="tap_admin_digest_email"><?php esc_html_e('Destinatario del resumen', 'travel-agency-platform'); ?></label></th>
                        <td><input type="email" id="tap_admin_digest_email" name="tap_admin_digest_email" value="<?php echo esc_attr(get_option('tap_admin_digest_email', get_option('admin_email'))); ?>" class="regular-text" placeholder="<?php echo esc_attr(get_option('admin_email')); ?>"></td>
                    </tr>
                </table>
                </div>

                <div class="tap-settings-tab-content" data-tab="payments" style="display:none;">
                <h2 style="margin-top: 30px;"><?php esc_html_e('PayPal Settings', 'travel-agency-platform'); ?></h2>
                <?php if (TAP_PayPal::has_placeholder_credentials()): ?>
                    <div class="notice notice-warning inline">
                        <p><strong><?php esc_html_e('PayPal no está configurado.', 'travel-agency-platform'); ?></strong>
                        <?php esc_html_e('Las credenciales guardadas son de ejemplo o están vacías, así que «Pagar con PayPal» fallará. Pega el Client ID y el Secret de tu aplicación de PayPal para activar los pagos.', 'travel-agency-platform'); ?></p>
                    </div>
                <?php endif; ?>
                <table class="form-table">
                    <tr>
                        <th><label for="tap_paypal_enabled"><?php esc_html_e('Enable PayPal', 'travel-agency-platform'); ?></label></th>
                        <td><input type="hidden" name="tap_paypal_enabled" value="0"><input type="checkbox" id="tap_paypal_enabled" name="tap_paypal_enabled" value="1" <?php checked('1', get_option('tap_paypal_enabled', '0')); ?>></td>
                    </tr>
                    <tr>
                        <th><label for="tap_paypal_sandbox"><?php esc_html_e('Sandbox Mode', 'travel-agency-platform'); ?></label></th>
                        <td><input type="hidden" name="tap_paypal_sandbox" value="0"><input type="checkbox" id="tap_paypal_sandbox" name="tap_paypal_sandbox" value="1" <?php checked('1', get_option('tap_paypal_sandbox', '1')); ?>> <span class="description"><?php esc_html_e('Enable to test payments in PayPal Sandbox', 'travel-agency-platform'); ?></span></td>
                    </tr>
                    <tr>
                        <th><label for="tap_paypal_client_id"><?php esc_html_e('Client ID', 'travel-agency-platform'); ?></label></th>
                        <td><input type="text" id="tap_paypal_client_id" name="tap_paypal_client_id" value="<?php echo esc_attr(get_option('tap_paypal_client_id', '')); ?>" class="regular-text" style="width: 400px;"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_paypal_secret"><?php esc_html_e('Secret Key', 'travel-agency-platform'); ?></label></th>
                        <td><input type="password" id="tap_paypal_secret" name="tap_paypal_secret" value="" placeholder="<?php esc_attr_e('Dejar vacío para mantener el valor actual.', 'travel-agency-platform'); ?>" class="regular-text" style="width: 400px;"><?php echo $tap_secret_state('tap_paypal_secret'); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped pill markup. ?></td>
                    </tr>
                    <tr>
                        <th><label for="tap_paypal_webhook_id"><?php esc_html_e('Webhook ID', 'travel-agency-platform'); ?></label></th>
                        <td><input type="text" id="tap_paypal_webhook_id" name="tap_paypal_webhook_id" value="<?php echo esc_attr(get_option('tap_paypal_webhook_id', '')); ?>" class="regular-text" style="width: 400px;">
                        <p class="description"><?php esc_html_e('Webhook URL:', 'travel-agency-platform'); ?> <code><?php echo esc_url(home_url('/wp-json/tap/v1/paypal-webhook')); ?></code></p>
                        </td>
                    </tr>
                </table>

                <h3><?php esc_html_e('Onvo Pay (Costa Rica)', 'travel-agency-platform'); ?></h3>
                <?php if (class_exists('TAP_Onvo') && TAP_Onvo::has_placeholder_credentials()): ?>
                    <div class="notice notice-warning inline">
                        <p><strong><?php esc_html_e('Onvo Pay no está configurado.', 'travel-agency-platform'); ?></strong>
                        <?php esc_html_e('Pega el Secret Key y el Publishable Key de tu cuenta de Onvo para activar los pagos.', 'travel-agency-platform'); ?></p>
                    </div>
                <?php endif; ?>
                <table class="form-table">
                    <tr>
                        <th><label for="tap_onvo_enabled"><?php esc_html_e('Enable Onvo Pay', 'travel-agency-platform'); ?></label></th>
                        <td><input type="hidden" name="tap_onvo_enabled" value="0"><input type="checkbox" id="tap_onvo_enabled" name="tap_onvo_enabled" value="1" <?php checked('1', get_option('tap_onvo_enabled', '0')); ?>></td>
                    </tr>
                    <tr>
                        <th><label for="tap_onvo_secret_key"><?php esc_html_e('Secret Key', 'travel-agency-platform'); ?></label></th>
                        <td><input type="password" id="tap_onvo_secret_key" name="tap_onvo_secret_key" value="" placeholder="<?php esc_attr_e('Dejar vacío para mantener el valor actual.', 'travel-agency-platform'); ?>" class="regular-text" style="width: 400px;"><?php echo $tap_secret_state('tap_onvo_secret_key'); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped pill markup. ?></td>
                    </tr>
                    <tr>
                        <th><label for="tap_onvo_publishable_key"><?php esc_html_e('Publishable Key', 'travel-agency-platform'); ?></label></th>
                        <td><input type="text" id="tap_onvo_publishable_key" name="tap_onvo_publishable_key" value="<?php echo esc_attr(get_option('tap_onvo_publishable_key', '')); ?>" class="regular-text" style="width: 400px;"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_onvo_webhook_secret"><?php esc_html_e('Webhook Secret', 'travel-agency-platform'); ?></label></th>
                        <td><input type="password" id="tap_onvo_webhook_secret" name="tap_onvo_webhook_secret" value="" placeholder="<?php esc_attr_e('Dejar vacío para mantener el valor actual.', 'travel-agency-platform'); ?>" class="regular-text" style="width: 400px;"><?php echo $tap_secret_state('tap_onvo_webhook_secret'); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped pill markup. ?>
                        <p class="description"><?php esc_html_e('Webhook URL:', 'travel-agency-platform'); ?> <code><?php echo esc_url(home_url('/wp-json/tap/v1/onvo-webhook')); ?></code></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="tap_onvo_app_fee"><?php esc_html_e('Comisión de plataforma (%)', 'travel-agency-platform'); ?></label></th>
                        <?php $tap_onvo_fee = (string) get_option('tap_onvo_app_fee', ''); ?>
                        <td><input type="number" id="tap_onvo_app_fee" name="tap_onvo_app_fee" value="<?php echo esc_attr('' === $tap_onvo_fee ? '5' : $tap_onvo_fee); ?>" class="small-text" min="0" max="100" step="0.01"> <span aria-hidden="true">%</span> <span class="description"><?php esc_html_e('Porcentaje que la plataforma retiene de cada pago (marketplaceAppFee).', 'travel-agency-platform'); ?></span></td>
                    </tr>
                </table>

                <h3><?php esc_html_e('SINPE Móvil (Costa Rica)', 'travel-agency-platform'); ?></h3>
                <table class="form-table">
                    <tr>
                        <th><label for="tap_sinpe_enabled"><?php esc_html_e('Enable SINPE Móvil', 'travel-agency-platform'); ?></label></th>
                        <td><input type="hidden" name="tap_sinpe_enabled" value="0"><input type="checkbox" id="tap_sinpe_enabled" name="tap_sinpe_enabled" value="1" <?php checked('1', get_option('tap_sinpe_enabled', '0')); ?>></td>
                    </tr>
                    <tr>
                        <th><label for="tap_sinpe_phone"><?php esc_html_e('Teléfono SINPE', 'travel-agency-platform'); ?></label></th>
                        <td><input type="text" id="tap_sinpe_phone" name="tap_sinpe_phone" value="<?php echo esc_attr(get_option('tap_sinpe_phone', '')); ?>" class="regular-text"></td>
                    </tr>
                </table>

                <h3><?php esc_html_e('Transferencia bancaria', 'travel-agency-platform'); ?></h3>
                <table class="form-table">
                    <tr>
                        <th><label for="tap_manual_payment_enabled"><?php esc_html_e('Enable transferencia', 'travel-agency-platform'); ?></label></th>
                        <td><input type="hidden" name="tap_manual_payment_enabled" value="0"><input type="checkbox" id="tap_manual_payment_enabled" name="tap_manual_payment_enabled" value="1" <?php checked('1', get_option('tap_manual_payment_enabled', '0')); ?>></td>
                    </tr>
                    <tr>
                        <th><label for="tap_manual_bank_info"><?php esc_html_e('Datos bancarios', 'travel-agency-platform'); ?></label></th>
                        <td><textarea id="tap_manual_bank_info" name="tap_manual_bank_info" rows="4" class="large-text"><?php echo esc_textarea(get_option('tap_manual_bank_info', '')); ?></textarea></td>
                    </tr>
                </table>

                <h3><?php esc_html_e('Web Push Notifications', 'travel-agency-platform'); ?></h3>
                <table class="form-table">
                    <tr>
                        <th><label for="tap_vapid_public"><?php esc_html_e('VAPID Public Key', 'travel-agency-platform'); ?></label></th>
                        <td><input type="text" id="tap_vapid_public" name="tap_vapid_public" value="<?php echo esc_attr(get_option('tap_vapid_public', '')); ?>" class="regular-text" style="width:400px;"></td>
                    </tr>
                    <tr>
                        <th><label for="tap_vapid_private"><?php esc_html_e('VAPID Private Key', 'travel-agency-platform'); ?></label></th>
                        <td><input type="password" id="tap_vapid_private" name="tap_vapid_private" value="" placeholder="<?php esc_attr_e('Dejar vacío para mantener el valor actual.', 'travel-agency-platform'); ?>" class="regular-text" style="width: 400px;"><?php echo $tap_secret_state('tap_vapid_private'); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped pill markup. ?>
                        <p class="description"><?php esc_html_e('Genera las claves en https://vapidkeys.com/ o con web-push. Sin ellas, las notificaciones caen a email.', 'travel-agency-platform'); ?></p></td>
                    </tr>
                </table>
                </div>

                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}
