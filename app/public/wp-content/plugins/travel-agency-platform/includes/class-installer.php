<?php
defined('ABSPATH') || exit;

class TAP_Installer {
    public static function activate() {
        TAP_Post_Types::register();
        TAP_Taxonomies::register();
        TAP_Roles::setup();
        flush_rewrite_rules();

        // Only stamp the version after the schema really exists: bumping it
        // before a failed create_tables() would silently skip future upgrades.
        self::create_tables();
        add_option('tap_version', TAP_VERSION);
    }

    /**
     * Every cron hook the plugin can schedule (recurring + one-shot). Used by
     * deactivation and uninstall so no orphan event keeps firing.
     *
     * @return string[]
     */
    public static function scheduled_hooks() {
        return [
            'tap_maintenance_hook', 'tap_hold_sweep_hook', 'tap_auto_hook', 'tap_refund_retry_hook',
            'tap_points_expiry_hook', 'tap_push_reminders_hook', 'tap_admin_alerts_hook',
            'tap_affiliate_release_hook', 'tap_agency_registry_hook', 'tap_outbox_process_hook',
            'tap_money_reconcile_hook', 'tap_data_retention_hook', 'tap_agency_quality_hook',
            'tap_pay_reminder_hook', 'tap_process_email_campaigns',
            'tap_invoice_pdf_hook',
            'tap_agency_onboarding_day1', 'tap_agency_onboarding_day3', 'tap_agency_onboarding_day7',
        ];
    }

    public static function deactivate() {
        TAP_Roles::remove();
        // Clear EVERY scheduled hook, not just three: orphan events kept
        // firing after deactivation.
        foreach (self::scheduled_hooks() as $hook) {
            wp_clear_scheduled_hook($hook);
        }
        flush_rewrite_rules();
    }

    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        $tables = [
            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_bookings (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                booking_code varchar(32) NOT NULL,
                idempotency_key varchar(64) DEFAULT NULL,
                agency_id bigint(20) NOT NULL,
                client_id bigint(20) NOT NULL,
                guest_name varchar(150) DEFAULT NULL,
                service_type varchar(50) NOT NULL,
                service_id bigint(20) NOT NULL,
                room_id bigint(20) DEFAULT NULL,
                package_id bigint(20) DEFAULT NULL,
                check_in date DEFAULT NULL,
                check_out date DEFAULT NULL,
                adults int(11) DEFAULT 1,
                children int(11) DEFAULT 0,
                nights int(11) DEFAULT 0,
                bed_config text,
                total_amount decimal(15,2) NOT NULL,
                currency varchar(5) NOT NULL DEFAULT 'USD',
                amount_paid decimal(15,2) DEFAULT 0.00,
                booking_fee decimal(15,2) DEFAULT 0.00,
                commission_base decimal(15,2) DEFAULT NULL,
                insurance_premium decimal(15,2) DEFAULT 0,
                price_breakdown longtext NULL,
                commission_amount decimal(15,2) DEFAULT 0.00,
                commission_percent decimal(5,2) DEFAULT 0.00,
                status varchar(30) DEFAULT 'pending',
                payment_status varchar(30) DEFAULT 'pending',
                payment_method varchar(50) DEFAULT NULL,
                notes text,
                cancel_reason text,
                internal_notes text,
                utm_source varchar(100) DEFAULT NULL,
                utm_medium varchar(100) DEFAULT NULL,
                utm_campaign varchar(100) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY booking_code (booking_code),
                UNIQUE KEY idempotency_key (idempotency_key),
                KEY agency_id (agency_id),
                KEY agency_created (agency_id, created_at),
                KEY client_id (client_id),
                KEY service_type (service_type),
                KEY room_id (room_id),
                KEY status (status),
                KEY created_at (created_at),
                KEY check_in (check_in),
                KEY check_out (check_out),
                KEY status_payment (status, payment_status)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_booking_items (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                booking_id bigint(20) NOT NULL,
                service_type varchar(50) NOT NULL,
                service_id bigint(20) NOT NULL,
                quantity int(11) DEFAULT 1,
                unit_price decimal(15,2) NOT NULL,
                subtotal decimal(15,2) NOT NULL,
                date_from date DEFAULT NULL,
                date_to date DEFAULT NULL,
                time_from time DEFAULT NULL,
                time_to time DEFAULT NULL,
                PRIMARY KEY (id),
                KEY booking_id (booking_id)
            ) $charset;",

            // Booking metadata must never share the wp_postmeta id space: a
            // booking id can collide with a real post id and take over (or
            // lose) its payment/refund/slot flags. See TAP_Booking_Meta.
            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_booking_meta (
                meta_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                booking_id bigint(20) unsigned NOT NULL,
                meta_key varchar(255) DEFAULT NULL,
                meta_value longtext,
                PRIMARY KEY (meta_id),
                KEY booking_id (booking_id),
                KEY meta_key (meta_key(191))
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_agencies (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                user_id bigint(20) NOT NULL,
                name varchar(255) NOT NULL,
                slug varchar(255) NOT NULL,
                description text,
                logo_id bigint(20) DEFAULT NULL,
                email varchar(255) DEFAULT NULL,
                phone varchar(50) DEFAULT NULL,
                whatsapp varchar(50) DEFAULT NULL,
                website varchar(255) DEFAULT NULL,
                address text,
                city varchar(100) DEFAULT NULL,
                country varchar(100) DEFAULT NULL,
                commission_percent decimal(5,2) DEFAULT 10.00,
                is_verified tinyint(1) DEFAULT 0,
                is_active tinyint(1) DEFAULT 1,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY user_id (user_id),
                KEY slug (slug)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_reviews (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                service_type varchar(50) NOT NULL,
                service_id bigint(20) NOT NULL,
                user_id bigint(20) NOT NULL,
                booking_id bigint(20) DEFAULT NULL,
                is_verified tinyint(1) DEFAULT 0,
                rating decimal(2,1) NOT NULL,
                title varchar(255) DEFAULT NULL,
                content text,
                is_approved tinyint(1) DEFAULT 0,
                mod_status varchar(20) DEFAULT 'ok',
                mod_reason varchar(50) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY service_type_service_id (service_type, service_id),
                KEY service_approved (service_type, service_id, is_approved, created_at),
                KEY user_id (user_id)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_daily_pricing (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                room_id bigint(20) NOT NULL DEFAULT 0,
                service_type varchar(50) NOT NULL DEFAULT 'tap_accommodation',
                service_id bigint(20) NOT NULL DEFAULT 0,
                date date NOT NULL,
                time_slot time DEFAULT NULL,
                time_end time DEFAULT NULL,
                price decimal(15,2) DEFAULT NULL,
                min_stay int(11) DEFAULT NULL,
                is_blocked tinyint(1) DEFAULT 0,
                label varchar(100) DEFAULT NULL,
                capacity int(11) NOT NULL DEFAULT 0,
                booked int(11) NOT NULL DEFAULT 0,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY service_date (service_type, service_id, date),
                KEY service_slot (service_type, service_id, date, time_slot),
                KEY date (date)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_pricing_rules (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                service_type varchar(50) NOT NULL,
                service_id bigint(20) NOT NULL,
                rule_type varchar(30) NOT NULL,
                condition_json text NOT NULL,
                modifier_type varchar(10) NOT NULL DEFAULT 'percent',
                modifier_value decimal(10,2) NOT NULL DEFAULT 0,
                priority int(11) NOT NULL DEFAULT 0,
                is_active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY service (service_type, service_id),
                KEY active (is_active)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_referrals (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                referrer_agency_id bigint(20) NOT NULL,
                referred_agency_id bigint(20) DEFAULT NULL,
                referral_code varchar(16) NOT NULL,
                status varchar(20) NOT NULL DEFAULT 'clicked',
                commission_rate decimal(5,2) NOT NULL DEFAULT 10.00,
                commission_months int(11) NOT NULL DEFAULT 12,
                expires_at datetime DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                converted_at datetime DEFAULT NULL,
                PRIMARY KEY (id),
                KEY referrer (referrer_agency_id),
                KEY code (referral_code),
                KEY status (status)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_email_templates (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                template_key varchar(60) NOT NULL,
                subject varchar(200) NOT NULL,
                body longtext NOT NULL,
                locale varchar(10) NOT NULL DEFAULT 'es_ES',
                is_active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY template_key (template_key),
                KEY locale (locale)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_email_log (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                template_key varchar(60) DEFAULT NULL,
                recipient varchar(200) NOT NULL,
                subject varchar(200) NOT NULL,
                status varchar(20) NOT NULL DEFAULT 'sent',
                sent_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY template_key (template_key),
                KEY recipient (recipient)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_loyalty_points (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                user_id bigint(20) NOT NULL,
                points int(11) NOT NULL DEFAULT 0,
                source varchar(30) NOT NULL DEFAULT 'booking',
                source_id bigint(20) DEFAULT NULL,
                expires_at datetime DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY user_id (user_id),
                KEY expires (expires_at)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_affiliates (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                name varchar(150) NOT NULL,
                email varchar(200) NOT NULL,
                code varchar(32) NOT NULL,
                commission_pct decimal(5,2) NOT NULL DEFAULT 5.00,
                cap_per_booking decimal(10,2) NOT NULL DEFAULT 30.00,
                status varchar(20) NOT NULL DEFAULT 'pending',
                tax_form varchar(20) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY code (code),
                KEY status (status)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_affiliate_clicks (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                affiliate_id bigint(20) NOT NULL,
                ip varchar(64) DEFAULT NULL,
                user_agent varchar(255) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY affiliate (affiliate_id),
                KEY created (created_at)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_affiliate_conversions (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                affiliate_id bigint(20) NOT NULL,
                booking_id bigint(20) NOT NULL,
                commission_amount decimal(10,2) NOT NULL DEFAULT 0.00,
                status varchar(20) NOT NULL DEFAULT 'pending_release',
                release_at datetime DEFAULT NULL,
                paid_at datetime DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY booking (booking_id),
                KEY affiliate (affiliate_id),
                KEY status (status)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_coupons (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                code varchar(40) NOT NULL,
                discount_type varchar(20) NOT NULL DEFAULT 'percent',
                discount_value decimal(10,2) NOT NULL DEFAULT 0,
                max_uses int(11) NOT NULL DEFAULT 0,
                used_count int(11) NOT NULL DEFAULT 0,
                min_amount decimal(10,2) NOT NULL DEFAULT 0,
                expires_at datetime DEFAULT NULL,
                is_active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY code (code),
                KEY is_active (is_active)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_vehicles (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                agency_id bigint(20) NOT NULL,
                type varchar(20) NOT NULL DEFAULT 'land',
                plate varchar(20) NOT NULL,
                model varchar(100) NOT NULL,
                capacity int(11) NOT NULL DEFAULT 0,
                status varchar(20) NOT NULL DEFAULT 'active',
                driver_id bigint(20) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY agency (agency_id),
                KEY type (type),
                KEY driver (driver_id),
                UNIQUE KEY plate (plate)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_drivers (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                user_id bigint(20) NOT NULL,
                agency_id bigint(20) NOT NULL,
                license_number varchar(50) NOT NULL,
                license_type varchar(10) NOT NULL DEFAULT 'B1',
                status varchar(20) NOT NULL DEFAULT 'active',
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY user (user_id),
                KEY agency (agency_id)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_routes (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                origin varchar(200) NOT NULL,
                destination varchar(200) NOT NULL,
                distance_km decimal(8,2) DEFAULT NULL,
                estimated_duration int(11) DEFAULT NULL,
                type varchar(20) NOT NULL DEFAULT 'land',
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY origin_dest (origin, destination)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_trips (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                service_id bigint(20) NOT NULL,
                vehicle_id bigint(20) DEFAULT NULL,
                driver_id bigint(20) DEFAULT NULL,
                route_id bigint(20) DEFAULT NULL,
                departure_time datetime NOT NULL,
                arrival_time datetime DEFAULT NULL,
                status varchar(20) NOT NULL DEFAULT 'scheduled',
                notes text,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY service (service_id),
                KEY vehicle (vehicle_id),
                KEY driver (driver_id),
                KEY route (route_id),
                KEY status (status),
                KEY departure (departure_time)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_trip_passengers (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                trip_id bigint(20) NOT NULL,
                booking_id bigint(20) NOT NULL,
                passenger_name varchar(150) NOT NULL,
                seat varchar(10) DEFAULT NULL,
                checked_in tinyint(1) NOT NULL DEFAULT 0,
                checked_in_at datetime DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY trip (trip_id),
                KEY booking (booking_id),
                UNIQUE KEY trip_booking (trip_id, booking_id)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_trip_tracking (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                trip_id bigint(20) NOT NULL,
                lat decimal(10,7) NOT NULL,
                lng decimal(10,7) NOT NULL,
                speed decimal(6,2) DEFAULT NULL,
                heading int(11) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY trip (trip_id),
                KEY created (created_at)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_customer_referrals (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                referrer_user_id bigint(20) NOT NULL,
                referred_user_id bigint(20) DEFAULT NULL,
                referral_code varchar(32) NOT NULL,
                booking_id bigint(20) DEFAULT NULL,
                status varchar(20) NOT NULL DEFAULT 'clicked',
                discount_amount decimal(15,2) NOT NULL DEFAULT 0.00,
                points_awarded int(11) NOT NULL DEFAULT 0,
                fingerprint varchar(64) DEFAULT NULL,
                is_suspicious tinyint(1) NOT NULL DEFAULT 0,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY referrer (referrer_user_id),
                KEY referred (referred_user_id),
                KEY code (referral_code),
                KEY booking (booking_id),
                KEY status (status),
                UNIQUE KEY booking_unique (booking_id)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_email_campaigns (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                name varchar(120) NOT NULL,
                subject varchar(200) NOT NULL,
                body longtext NOT NULL,
                segment varchar(40) NOT NULL DEFAULT 'all',
                status varchar(20) NOT NULL DEFAULT 'draft',
                scheduled_at datetime DEFAULT NULL,
                sent_at datetime DEFAULT NULL,
                sent_count int(11) NOT NULL DEFAULT 0,
                open_count int(11) NOT NULL DEFAULT 0,
                click_count int(11) NOT NULL DEFAULT 0,
                created_by bigint(20) NOT NULL DEFAULT 0,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY status (status),
                KEY scheduled (scheduled_at)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_currencies (
                code varchar(5) NOT NULL,
                name varchar(60) NOT NULL,
                symbol varchar(10) NOT NULL,
                rate_to_usd decimal(12,6) NOT NULL DEFAULT 1.000000,
                decimals int(2) NOT NULL DEFAULT 2,
                is_active tinyint(1) NOT NULL DEFAULT 1,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (code)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_chat_events (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                intent varchar(40) NOT NULL,
                lang varchar(10) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY intent (intent),
                KEY created_at (created_at)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_leads (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                agency_id bigint(20) NOT NULL,
                service_id bigint(20) DEFAULT NULL,
                name varchar(150) NOT NULL,
                email varchar(150) NOT NULL,
                phone varchar(50) DEFAULT NULL,
                message text,
                ip varchar(64) DEFAULT NULL,
                source varchar(30) DEFAULT 'agency',
                mod_status varchar(20) DEFAULT 'ok',
                mod_reason varchar(50) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY agency_id (agency_id),
                KEY email (email),
                KEY created_at (created_at)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_consents (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                user_id bigint(20) NOT NULL DEFAULT 0,
                email varchar(150) NOT NULL,
                scope varchar(40) NOT NULL,
                policy_version varchar(20) DEFAULT NULL,
                ip varchar(64) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY email (email),
                KEY scope (scope),
                KEY created_at (created_at)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_privacy_requests (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                user_id bigint(20) NOT NULL DEFAULT 0,
                email varchar(150) NOT NULL,
                name varchar(150) DEFAULT NULL,
                rights varchar(100) NOT NULL,
                details text,
                status varchar(20) DEFAULT 'pending',
                ip varchar(64) DEFAULT NULL,
                handled_by bigint(20) DEFAULT 0,
                handled_note text DEFAULT NULL,
                exported_at datetime DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                handled_at datetime DEFAULT NULL,
                PRIMARY KEY (id),
                KEY email (email),
                KEY status (status)
            ) $charset;",

            "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_chat_messages (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                booking_id bigint(20) NOT NULL DEFAULT 0,
                author_type varchar(20) NOT NULL DEFAULT 'client',
                author_id bigint(20) NOT NULL DEFAULT 0,
                author_name varchar(190) DEFAULT NULL,
                message text NOT NULL,
                is_read tinyint(1) NOT NULL DEFAULT 0,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY booking_id (booking_id),
                KEY is_read (is_read),
                KEY created_at (created_at)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}tap_invoice_credit_notes (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                invoice_id bigint(20) NOT NULL,
                booking_id bigint(20) NOT NULL,
                amount decimal(15,2) NOT NULL DEFAULT 0,
                currency varchar(5) NOT NULL DEFAULT 'USD',
                reason varchar(120) DEFAULT NULL,
                refund_reference varchar(120) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY invoice (invoice_id),
                KEY booking (booking_id)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}tap_money_ledger (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                booking_id bigint(20) NOT NULL DEFAULT 0,
                event varchar(60) NOT NULL,
                amount decimal(15,2) NOT NULL DEFAULT 0,
                currency varchar(5) DEFAULT NULL,
                payment_status varchar(30) DEFAULT NULL,
                amount_paid decimal(15,2) NOT NULL DEFAULT 0,
                refund_amount decimal(15,2) NOT NULL DEFAULT 0,
                commission_status varchar(20) DEFAULT NULL,
                actor bigint(20) NOT NULL DEFAULT 0,
                reason varchar(255) DEFAULT NULL,
                reference varchar(120) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY booking (booking_id),
                KEY event (event),
                KEY created_at (created_at)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}tap_event_outbox (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                event varchar(60) NOT NULL,
                payload longtext NOT NULL,
                dedupe_key varchar(64) DEFAULT NULL,
                status varchar(20) NOT NULL DEFAULT 'pending',
                attempts int NOT NULL DEFAULT 0,
                available_at datetime DEFAULT CURRENT_TIMESTAMP,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                last_error varchar(255) DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY dedupe_key (dedupe_key),
                KEY status_available (status, available_at)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}tap_follows (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                follower_id bigint(20) NOT NULL,
                target_type varchar(20) NOT NULL DEFAULT 'user',
                target_id bigint(20) NOT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY follower_target (follower_id, target_type, target_id),
                KEY target (target_type, target_id)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}tap_recommendations (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                user_id bigint(20) NOT NULL,
                service_type varchar(50) NOT NULL,
                service_id bigint(20) NOT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY user_service (user_id, service_id),
                KEY user_created (user_id, created_at),
                KEY service (service_type, service_id)
            ) $charset;",
            "CREATE TABLE {$wpdb->prefix}tap_profile_reports (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                reporter_id bigint(20) NOT NULL,
                target_user_id bigint(20) NOT NULL,
                reason text NOT NULL,
                status varchar(20) NOT NULL DEFAULT 'pending',
                admin_note varchar(255) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                resolved_at datetime DEFAULT NULL,
                PRIMARY KEY (id),
                KEY target_status (target_user_id, status),
                KEY status_created (status, created_at)
            ) $charset;",
        ];

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        foreach ($tables as $sql) {
            dbDelta($sql);
        }

        // dbDelta can miss text columns on some MySQL versions: add the invoice
        // data snapshot idempotently so invoices stay complete after deletions.
        $inv_cols = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_invoices");
        if (!in_array('snapshot', (array) $inv_cols, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_invoices ADD COLUMN snapshot longtext NULL AFTER pdf_url");
        }

        // Backfill the normalized payout<->booking links from the legacy CSV
        // column so the index-backed joins have data on upgrade.
        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}tap_payout_bookings'") === "{$wpdb->prefix}tap_payout_bookings") {
            $legacy = $wpdb->get_results("SELECT id, booking_ids FROM {$wpdb->prefix}tap_commission_payments WHERE booking_ids IS NOT NULL AND booking_ids <> '' AND booking_ids <> '0'");
            foreach ((array) $legacy as $row) {
                foreach (array_filter(array_map('intval', explode(',', (string) $row->booking_ids))) as $bid) {
                    $wpdb->query($wpdb->prepare(
                        "INSERT IGNORE INTO {$wpdb->prefix}tap_payout_bookings (payout_id, booking_id) VALUES (%d, %d)",
                        (int) $row->id, $bid
                    ));
                }
            }
        }

        if (class_exists('TAP_Invoices')) { TAP_Invoices::backfill_snapshots(); }

        // Schema drift fixes: dbDelta does not widen columns or reliably add
        // every index, and availability/pricing queries filter on these.
        $gn = $wpdb->get_row("SHOW COLUMNS FROM {$wpdb->prefix}tap_bookings LIKE 'guest_name'");
        if ($gn && false === strpos((string) $gn->Type, '150')) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings MODIFY guest_name varchar(150) DEFAULT NULL");
        }
        if (!$wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_bookings WHERE Key_name = 'room_id'")) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD INDEX room_id (room_id)");
        }
        if (!$wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_daily_pricing WHERE Key_name = 'service_date'")) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_daily_pricing ADD INDEX service_date (service_type, service_id, date)");
        }
        if (!$wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_daily_pricing WHERE Key_name = 'service_slot'")) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_daily_pricing ADD INDEX service_slot (service_type, service_id, date, time_slot)");
        }

        // Backfill service_type/service_id for legacy room rows (idempotent).
        $wpdb->query("UPDATE {$wpdb->prefix}tap_daily_pricing SET service_type='tap_accommodation', service_id=room_id WHERE (service_type IS NULL OR service_type='' OR (service_type='tap_accommodation' AND service_id=0)) AND room_id > 0");

        // Indexes for performance (idempotent).
        if (!$wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_bookings WHERE Key_name = 'idx_bookings_service'")) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD INDEX idx_bookings_service (service_type, service_id)");
        }
        if (!$wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_booking_items WHERE Key_name = 'idx_booking_items_service'")) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_booking_items ADD INDEX idx_booking_items_service (service_type, service_id)");
        }
        if (!$wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_chat_messages WHERE Key_name = 'idx_chat_booking_read'")) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_chat_messages ADD INDEX idx_chat_booking_read (booking_id, is_read)");
        }

        // Internal notes column (idempotent).
        $has_notes = $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}tap_bookings LIKE 'internal_notes'");
        if (!$has_notes) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN internal_notes text");
        }

        // trip_id column on bookings (idempotent).
        $has_trip_id = $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}tap_bookings LIKE 'trip_id'");
        if (!$has_trip_id) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN trip_id bigint(20) DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD KEY trip_id (trip_id)");
        }

        // currency column on bookings (idempotent).
        $has_currency = $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}tap_bookings LIKE 'currency'");
        if (!$has_currency) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN currency varchar(5) NOT NULL DEFAULT 'USD' AFTER total_amount");
        }

        // UTM tracking columns (idempotent).
        foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $col) {
            $exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$wpdb->prefix}tap_bookings LIKE %s", $col));
            if (!$exists) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN {$col} varchar(100) DEFAULT NULL");
            }
        }

        // Unique constraint: one referral row per booking (idempotency).
        $has_unique = $wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_customer_referrals WHERE Key_name = 'booking_unique'");
        if (!$has_unique) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_customer_referrals ADD UNIQUE KEY booking_unique (booking_id)");
        }

        // KYC files are encrypted at rest; mark legacy rows for migration.
        $kyc_cols = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_kyc_documents");
        if (!in_array('is_encrypted', $kyc_cols, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_kyc_documents ADD COLUMN is_encrypted tinyint(1) NOT NULL DEFAULT 0 AFTER file_size");
        }
        if (class_exists('TAP_KYC_Docs')) { TAP_KYC_Docs::encrypt_legacy(20); }
        foreach (['tap_consents', 'tap_privacy_requests', 'tap_audit_log', 'tap_leads', 'tap_affiliate_clicks'] as $privacy_table) {
            $full = $wpdb->prefix . $privacy_table;
            $ip_col = $wpdb->get_row("DESCRIBE {$full} ip", ARRAY_A);
            if ($ip_col && false === strpos((string) ($ip_col['Type'] ?? ''), '64')) {
                $wpdb->query("ALTER TABLE {$full} MODIFY ip varchar(64) DEFAULT NULL");
            }
        }
        $waiver_ip = $wpdb->get_row("DESCRIBE {$wpdb->prefix}tap_waivers ip_address", ARRAY_A);
        if ($waiver_ip && false === strpos((string) ($waiver_ip['Type'] ?? ''), '64')) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_waivers MODIFY ip_address varchar(64) NOT NULL DEFAULT ''");
        }
        if (class_exists('TAP_Privacy')) { TAP_Privacy::hash_legacy_ips(100); }

        // Referral anti-fraud columns (idempotent).
        $ref_cols = [
            'fingerprint'   => 'varchar(64) DEFAULT NULL',
            'is_suspicious' => 'tinyint(1) NOT NULL DEFAULT 0',
        ];
        foreach ($ref_cols as $col => $def) {
            $exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$wpdb->prefix}tap_customer_referrals LIKE %s", $col));
            if (!$exists) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_customer_referrals ADD COLUMN {$col} {$def}");
            }
        }

        self::migrate();
    }

    /**
     * Sync a single service post into tap_service_index.
     * Called on save_post for service post types.
     */
    public static function sync_service_index($post_id) {
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        $post = get_post($post_id);
        if (!$post) return;

        $service_types = ['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment'];
        if (!in_array($post->post_type, $service_types, true)) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'tap_service_index';

        // If not published, remove from index.
        if ($post->post_status !== 'publish') {
            $wpdb->delete($table, ['post_id' => $post_id], ['%d']);
            return;
        }

        $agency_id = (int) get_post_meta($post_id, '_tap_agency_id', true);
        $location_id = (int) get_post_meta($post_id, '_tap_location', true);
        $service_type = get_post_meta($post_id, '_tap_service_type', true) ?: $post->post_type;
        $price = (float) get_post_meta($post_id, '_tap_price', true);
        $is_featured = (int) get_post_meta($post_id, '_tap_featured', true);

        // Try common price meta keys.
        if ($price <= 0) {
            foreach (['_tap_price_from', 'price', '_price'] as $key) {
                $val = get_post_meta($post_id, $key, true);
                if ($val !== '' && is_numeric($val)) {
                    $price = (float) $val;
                    break;
                }
            }
        }

        $wpdb->replace($table, [
            'post_id'      => $post_id,
            'post_type'    => $post->post_type,
            'status'       => $post->post_status,
            'agency_id'    => $agency_id,
            'location_id'  => $location_id,
            'service_type' => $service_type,
            'price'        => $price,
            'is_featured'  => $is_featured,
            'updated_at'   => current_time('mysql'),
        ], ['%d', '%s', '%s', '%d', '%d', '%s', '%f', '%d', '%s']);
    }

    /**
     * Remove a service from the index on deletion.
     */
    public static function remove_service_index($post_id) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'tap_service_index', ['post_id' => $post_id], ['%d']);
    }

    /**
     * Reindex all services (WP-CLI or admin action).
     */
    public static function reindex_services() {
        global $wpdb;
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}tap_service_index");

        $service_types = ['tap_accommodation', 'tap_tour', 'tap_experience', 'tap_transport', 'tap_car_rental', 'tap_boat', 'tap_package', 'tap_equipment'];
        $posts = get_posts([
            'post_type'      => $service_types,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]);
        foreach ($posts as $post_id) {
            self::sync_service_index($post_id);
        }
        return count($posts);
    }

    /** Daily reconciliation: remove rows whose parent booking/payout is gone. */
    public static function prune_orphans() {
        // Destructive reconciliation must be explicit: historical/orphan rows
        // are evidence and may still be needed for audits.
        if ('1' !== (string) get_option('tap_orphan_pruning', '0')) { return; }
        global $wpdb;
        $b = $wpdb->prefix . 'tap_bookings';
        foreach ([
            'tap_invoices', 'tap_chat_messages', 'tap_travel_insurance',
            'tap_waivers', 'tap_legal_acceptances', 'tap_disputes',
            'tap_booking_items', 'tap_payout_bookings',
        ] as $table) {
            $t = $wpdb->prefix . $table;
            if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t))) { continue; }
            $wpdb->query("DELETE FROM {$t} WHERE booking_id NOT IN (SELECT id FROM {$b})");
        }
        $p = $wpdb->prefix . 'tap_commission_payments';
        $pl = $wpdb->prefix . 'tap_payout_bookings';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pl))) {
            $wpdb->query("DELETE FROM {$pl} WHERE payout_id NOT IN (SELECT id FROM {$p})");
        }
    }

    public static function migrate() {
        global $wpdb;

        // Drop legacy unique key room_date (blocks multiple tour slots per date).
        $indexes = $wpdb->get_results("SHOW INDEX FROM {$wpdb->prefix}tap_daily_pricing WHERE Key_name = 'room_date'");
        if (!empty($indexes)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_daily_pricing DROP INDEX room_date");
        }

        $columns = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_bookings");
        if (!in_array('room_id', $columns, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN room_id bigint(20) DEFAULT NULL AFTER service_id");
        }
        if (!in_array('nights', $columns, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN nights int(11) DEFAULT 0 AFTER children");
        }
        if (!in_array('bed_config', $columns, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN bed_config text AFTER nights");
        }

        $columns_items = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_booking_items");
        if (!in_array('room_id', $columns_items, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_booking_items ADD COLUMN room_id bigint(20) DEFAULT NULL AFTER service_id");
        }

        // slot_id for tour/experience availability (Fase A).
        $cols_bk = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_bookings");
        if (!in_array('slot_id', $cols_bk, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN slot_id bigint(20) DEFAULT 0 AFTER room_id");
        }

        // currency column on bookings (idempotent).
        $cols_bk2 = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_bookings");
        if (!in_array('currency', $cols_bk2, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN currency varchar(5) NOT NULL DEFAULT 'USD' AFTER total_amount");
        }

        // Extend tap_daily_pricing for tours/experiences availability (Fase 2).
        $cols_dp = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_daily_pricing");
        if (!in_array('service_type', $cols_dp, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_daily_pricing ADD COLUMN service_type varchar(50) NOT NULL DEFAULT 'tap_accommodation' AFTER room_id");
        }
        if (!in_array('service_id', $cols_dp, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_daily_pricing ADD COLUMN service_id bigint(20) NOT NULL DEFAULT 0 AFTER service_type");
        }
        if (!in_array('time_slot', $cols_dp, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_daily_pricing ADD COLUMN time_slot time DEFAULT NULL AFTER date");
        }
        if (!in_array('time_end', $cols_dp, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_daily_pricing ADD COLUMN time_end time DEFAULT NULL AFTER time_slot");
        }
        if (!in_array('capacity', $cols_dp, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_daily_pricing ADD COLUMN capacity int(11) NOT NULL DEFAULT 0 AFTER label");
        }
        if (!in_array('booked', $cols_dp, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_daily_pricing ADD COLUMN booked int(11) NOT NULL DEFAULT 0 AFTER capacity");
        }
        // Backfill legacy rows.
        $wpdb->query("UPDATE {$wpdb->prefix}tap_daily_pricing SET service_type='tap_accommodation', service_id=room_id WHERE (service_type IS NULL OR service_type='' OR (service_type='tap_accommodation' AND service_id=0)) AND room_id > 0");

        $cols_bookings = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_bookings");
        if (!in_array('commission_status', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN commission_status varchar(20) DEFAULT 'waiting' AFTER commission_percent");
        }
        // Commission semantics: a commission is only 'owed' once the client
        // has actually paid (mark_commission_owed flips waiting → owed on
        // tap_payment_completed). Backfill unpaid bookings so "por cobrar"
        // totals stop counting money that was never collected.
        $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings MODIFY commission_status varchar(20) DEFAULT 'waiting'");
        // These backfills rewrite settled commissions; running them on every
        // version bump could resurrect a paid commission and pay it twice.
        // One-shot, guarded by a marker.
        if (!get_option('tap_commission_backfill_v2')) {
            $wpdb->query("UPDATE {$wpdb->prefix}tap_bookings SET commission_status = 'waiting' WHERE commission_status = 'owed' AND payment_status <> 'paid'");
            // A 'paid' commission means the platform already transferred that money
            // to the agency, and TAP_Payouts only ever settles bookings that are
            // both 'owed' AND payment_status = 'paid'. A 'paid' commission on a
            // booking whose payment is neither 'paid' nor 'refunded' (a NULL
            // payment_status counts as unconfirmed, not paid) is therefore
            // impossible (legacy / seed data): no money was ever collected, so the
            // commission was never earned. Return it to 'waiting' — the state an
            // unpaid booking's commission belongs in. This MUST run before the
            // cancel/refund pass below: a cancelled/refunded row normalized here to
            // 'waiting' is then flipped on to 'void', so it never keeps a live
            // commission. Refunded payments are left untouched: that money was
            // collected and given back, and a settled commission there is a
            // deliberate no-clawback decision (see TAP_Booking::void_commission).
            $wpdb->query("UPDATE {$wpdb->prefix}tap_bookings SET commission_status = 'waiting' WHERE commission_status = 'paid' AND (payment_status IS NULL OR payment_status NOT IN ('paid', 'refunded'))");
            // Cancelled/refunded bookings must never carry a live commission. Rows
            // written before the cancel path called void_commission() can still be
            // 'waiting'/'owed'/'disputed'; flip them to 'void' so the audit views
            // stay coherent. Settled commissions ('paid') are left untouched: the
            // platform already transferred that money and a clawback is a manual,
            // out-of-band decision.
            $wpdb->query("UPDATE {$wpdb->prefix}tap_bookings SET commission_status = 'void' WHERE status IN ('cancelled', 'refunded') AND commission_status IN ('waiting', 'owed', 'disputed')");
            update_option('tap_commission_backfill_v2', '1', false);
        }

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}tap_commission_payments'") !== "{$wpdb->prefix}tap_commission_payments") {
            $wpdb->query("CREATE TABLE {$wpdb->prefix}tap_commission_payments (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                agency_id bigint(20) NOT NULL,
                amount decimal(15,2) NOT NULL,
                booking_ids text,
                method varchar(50) DEFAULT 'bank_transfer',
                note text,
                source varchar(10) DEFAULT 'admin',
                created_by bigint(20) DEFAULT 0,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY agency_id (agency_id)
            ) {$wpdb->get_charset_collate()}");
        }

        $cols_payouts = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_commission_payments");
        if (!in_array('status', $cols_payouts, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_commission_payments ADD COLUMN status varchar(20) DEFAULT 'pending' AFTER method");
        }
        if (!in_array('paid_at', $cols_payouts, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_commission_payments ADD COLUMN paid_at datetime DEFAULT NULL AFTER status");
        }
        if (!in_array('source', $cols_payouts, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_commission_payments ADD COLUMN source varchar(10) DEFAULT 'admin' AFTER note");
        }

        // One-time index backfill for existing installs (CREATE blocks already
        // include them for new ones). Idempotent via SHOW INDEX lookups.
        $tap_index_backfill = [
            ["{$wpdb->prefix}tap_bookings", 'agency_created', 'agency_id, created_at'],
            ["{$wpdb->prefix}tap_reviews", 'service_approved', 'service_type, service_id, is_approved, created_at'],
            ["{$wpdb->prefix}tap_commission_payments", 'status', 'status'],
            // Performance indexes (scaling plan, 2026-11-10)
            ["{$wpdb->prefix}tap_bookings", 'idx_agency_date_status', 'agency_id, created_at, payment_status'],
            ["{$wpdb->prefix}tap_bookings", 'idx_client_date', 'client_id, created_at'],
            ["{$wpdb->prefix}tap_bookings", 'idx_booking_code', 'booking_code'],
            ["{$wpdb->prefix}tap_payment_orders", 'idx_order_id', 'paypal_order_id'],
            ["{$wpdb->prefix}tap_payment_orders", 'idx_object', 'object_type, object_id'],
            // Email-log retention cleanup filters by sent_at.
            ["{$wpdb->prefix}tap_email_log", 'sent_at', 'sent_at'],
        ];
        foreach ($tap_index_backfill as $idx) {
            $has_idx = $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE table_schema = %s AND table_name = %s AND index_name = %s',
                DB_NAME,
                $idx[0],
                $idx[1]
            ));
            if (!$has_idx) {
                $wpdb->query("ALTER TABLE {$idx[0]} ADD KEY {$idx[1]} ({$idx[2]})");
            }
        }

        // Denormalized service index for fast search (scaling plan, 2026-11-10).
        $svc_index_table = $wpdb->prefix . 'tap_service_index';
        if ($wpdb->get_var("SHOW TABLES LIKE '{$svc_index_table}'") !== $svc_index_table) {
            $wpdb->query("CREATE TABLE {$svc_index_table} (
                post_id bigint(20) NOT NULL,
                post_type varchar(20) NOT NULL,
                status varchar(20) NOT NULL DEFAULT 'publish',
                agency_id bigint(20) NOT NULL DEFAULT 0,
                location_id bigint(20) NOT NULL DEFAULT 0,
                service_type varchar(50) NOT NULL DEFAULT '',
                price decimal(12,2) NOT NULL DEFAULT 0,
                is_featured tinyint(1) NOT NULL DEFAULT 0,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (post_id),
                INDEX idx_type_status (post_type, status),
                INDEX idx_location (location_id, service_type),
                INDEX idx_price (price),
                INDEX idx_agency (agency_id)
            ) {$wpdb->get_charset_collate()}");
        }

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}tap_disputes'") !== "{$wpdb->prefix}tap_disputes") {
            $wpdb->query("CREATE TABLE {$wpdb->prefix}tap_disputes (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                booking_id bigint(20) NOT NULL,
                agency_id bigint(20) NOT NULL,
                client_id bigint(20) NOT NULL,
                guest_email varchar(190) DEFAULT NULL,
                reason varchar(50) NOT NULL,
                details text,
                status varchar(30) DEFAULT 'open',
                resolution_note text,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                resolved_at datetime DEFAULT NULL,
                PRIMARY KEY (id),
                KEY booking_id (booking_id),
                KEY agency_id (agency_id),
                KEY status (status)
            ) {$wpdb->get_charset_collate()}");
        }

        $cols_reviews = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_reviews");
        if (!in_array('reply', $cols_reviews, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_reviews ADD COLUMN reply text AFTER content");
        }
        if (!in_array('reply_author', $cols_reviews, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_reviews ADD COLUMN reply_author varchar(100) DEFAULT NULL AFTER reply");
        }
        if (!in_array('reply_at', $cols_reviews, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_reviews ADD COLUMN reply_at datetime DEFAULT NULL AFTER reply_author");
        }
        if (!in_array('mod_status', $cols_reviews, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_reviews ADD COLUMN mod_status varchar(20) DEFAULT 'ok' AFTER is_approved");
        }
        if (!in_array('mod_reason', $cols_reviews, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_reviews ADD COLUMN mod_reason varchar(50) DEFAULT NULL AFTER mod_status");
        }
        if (!in_array('is_verified', $cols_reviews, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_reviews ADD COLUMN is_verified tinyint(1) DEFAULT 0 AFTER booking_id");
        }

        if (!in_array('images', $cols_reviews, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_reviews ADD COLUMN images text DEFAULT NULL AFTER content");
        }

        // Q&A table for services.
        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_qa (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            service_type varchar(50) NOT NULL,
            service_id bigint(20) NOT NULL,
            user_id bigint(20) NOT NULL,
            question text NOT NULL,
            answer text DEFAULT NULL,
            answered_by bigint(20) DEFAULT NULL,
            answered_at datetime DEFAULT NULL,
            is_approved tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY service (service_type, service_id),
            KEY user (user_id)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_waitlist (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            service_type varchar(50) NOT NULL,
            service_id bigint(20) NOT NULL,
            room_id bigint(20) DEFAULT NULL,
            user_id bigint(20) DEFAULT NULL,
            guest_email varchar(150) DEFAULT NULL,
            check_in date NOT NULL,
            check_out date DEFAULT NULL,
            adults int(11) DEFAULT 1,
            status varchar(20) NOT NULL DEFAULT 'waiting',
            notified_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY service (service_type, service_id),
            KEY status (status)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_forum_posts (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            destination_id bigint(20) NOT NULL DEFAULT 0,
            user_id bigint(20) NOT NULL DEFAULT 0,
            author_name varchar(100) DEFAULT NULL,
            post_type varchar(20) NOT NULL DEFAULT 'tip',
            title varchar(200) DEFAULT NULL,
            content text NOT NULL,
            image_id bigint(20) DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            mod_status varchar(20) DEFAULT 'ok',
            mod_reason varchar(50) DEFAULT NULL,
            likes int(11) NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY destination (destination_id),
            KEY user (user_id),
            KEY status (status),
            KEY type (post_type)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_travel_insurance (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) NOT NULL,
            plan varchar(40) NOT NULL DEFAULT 'basic',
            provider varchar(60) NOT NULL DEFAULT 'internal',
            premium decimal(10,2) NOT NULL DEFAULT 0,
            commission decimal(10,2) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'quoted',
            policy_number varchar(60) DEFAULT NULL,
            issued_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY booking (booking_id),
            KEY status (status)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_service_extras (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            service_type varchar(50) NOT NULL DEFAULT '',
            service_id bigint(20) NOT NULL DEFAULT 0,
            name varchar(255) NOT NULL DEFAULT '',
            description text,
            price decimal(10,2) NOT NULL DEFAULT 0,
            currency varchar(10) NOT NULL DEFAULT 'USD',
            is_per_person tinyint(1) NOT NULL DEFAULT 1,
            is_required tinyint(1) NOT NULL DEFAULT 0,
            sort_order int(11) NOT NULL DEFAULT 0,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY service (service_type, service_id)
        ) {$wpdb->get_charset_collate()};");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_waivers (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) NOT NULL DEFAULT 0,
            service_type varchar(50) NOT NULL DEFAULT '',
            service_id bigint(20) NOT NULL DEFAULT 0,
            user_id bigint(20) NOT NULL DEFAULT 0,
            guest_email varchar(255) NOT NULL DEFAULT '',
            waiver_version varchar(64) NOT NULL DEFAULT '',
            waiver_text_hash varchar(64) NOT NULL DEFAULT '',
            signature_data longtext,
            signed_name varchar(255) NOT NULL DEFAULT '',
            signed_at datetime DEFAULT NULL,
            ip_address varchar(64) NOT NULL DEFAULT '',
            user_agent varchar(255) NOT NULL DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY booking_id (booking_id),
            KEY service (service_type, service_id)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_translations (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            entity_type varchar(50) NOT NULL,
            entity_id bigint(20) NOT NULL,
            lang varchar(5) NOT NULL,
            field varchar(60) NOT NULL,
            value longtext NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY entity_lang_field (entity_type, entity_id, lang, field),
            KEY entity (entity_type, entity_id)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_itineraries (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL DEFAULT 0,
            title varchar(120) NOT NULL DEFAULT '',
            service_ids text NOT NULL,
            share_token varchar(32) NOT NULL,
            is_public tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY share_token (share_token),
            KEY user (user_id)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_itinerary_votes (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            itinerary_id bigint(20) NOT NULL,
            service_id bigint(20) NOT NULL,
            voter_email varchar(150) NOT NULL DEFAULT '',
            voter_name varchar(100) DEFAULT NULL,
            vote tinyint(4) NOT NULL DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY itinerary (itinerary_id),
            KEY service (service_id),
            UNIQUE KEY voter_service (itinerary_id, service_id, voter_email)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_itinerary_comments (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            itinerary_id bigint(20) NOT NULL,
            user_id bigint(20) NOT NULL DEFAULT 0,
            author_name varchar(100) DEFAULT NULL,
            comment text NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY itinerary (itinerary_id)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_payout_bookings (
            payout_id bigint(20) NOT NULL,
            booking_id bigint(20) NOT NULL,
            PRIMARY KEY (payout_id, booking_id),
            KEY booking_id (booking_id)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_processed_events (
            event_id varchar(190) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (event_id),
            KEY created_at (created_at)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_kyc_documents (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            agency_id bigint(20) NOT NULL,
            doc_type varchar(40) NOT NULL,
            file_path varchar(500) NOT NULL,
            file_name varchar(255) NOT NULL,
            mime varchar(100) NOT NULL DEFAULT '',
            file_size bigint(20) NOT NULL DEFAULT 0,
            is_encrypted tinyint(1) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'pending',
            reviewer_note varchar(500) DEFAULT NULL,
            reviewed_by bigint(20) NOT NULL DEFAULT 0,
            reviewed_at datetime DEFAULT NULL,
            uploaded_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY agency_status (agency_id, status)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_agency_payouts (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            agency_id bigint(20) NOT NULL,
            amount decimal(15,2) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'pending',
            note varchar(255) DEFAULT NULL,
            requested_at datetime DEFAULT CURRENT_TIMESTAMP,
            paid_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY agency_status (agency_id, status)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_affiliate_payouts (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            affiliate_id bigint(20) NOT NULL,
            amount decimal(15,2) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'pending',
            note varchar(255) DEFAULT NULL,
            requested_at datetime DEFAULT CURRENT_TIMESTAMP,
            paid_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY affiliate_status (affiliate_id, status)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_affiliate_payout_items (
            payout_id bigint(20) NOT NULL,
            conversion_id bigint(20) NOT NULL,
            amount decimal(15,2) NOT NULL DEFAULT 0,
            PRIMARY KEY (payout_id, conversion_id),
            KEY conversion_id (conversion_id)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_legal_documents (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            doc_key varchar(80) NOT NULL,
            context varchar(40) NOT NULL,
            lang varchar(10) NOT NULL DEFAULT 'es',
            version int(11) NOT NULL DEFAULT 1,
            title varchar(200) NOT NULL,
            body longtext NOT NULL,
            sha256 char(64) NOT NULL,
            published tinyint(1) NOT NULL DEFAULT 1,
            effective_from datetime DEFAULT CURRENT_TIMESTAMP,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY doc_version (doc_key, lang, version),
            KEY context_lang (context, lang, published)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_legal_acceptances (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            document_id bigint(20) NOT NULL,
            doc_key varchar(80) NOT NULL,
            version int(11) NOT NULL,
            document_hash char(64) NOT NULL,
            booking_id bigint(20) NOT NULL DEFAULT 0,
            agency_id bigint(20) NOT NULL DEFAULT 0,
            user_id bigint(20) NOT NULL DEFAULT 0,
            guest_email varchar(190) DEFAULT NULL,
            context varchar(40) NOT NULL,
            signer_name varchar(200) NOT NULL,
            ip_hash char(64) DEFAULT NULL,
            ua_hash char(64) DEFAULT NULL,
            accepted_at datetime DEFAULT CURRENT_TIMESTAMP,
            email_sent_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY evidence_unique (document_id, booking_id, agency_id, version),
            KEY booking_context (booking_id, context),
            KEY agency_context (agency_id, context),
            KEY user_id (user_id)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_email_optouts (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            email varchar(190) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY email (email)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_invoices (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) NOT NULL,
            invoice_number varchar(40) NOT NULL,
            amount decimal(15,2) NOT NULL DEFAULT 0,
            currency varchar(5) NOT NULL DEFAULT 'USD',
            status varchar(20) NOT NULL DEFAULT 'issued',
            hacienda_key varchar(80) DEFAULT NULL,
            hacienda_status varchar(20) DEFAULT NULL,
            pdf_url varchar(500) DEFAULT NULL,
            snapshot longtext NULL,
            issued_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY booking (booking_id),
            UNIQUE KEY invoice_number (invoice_number)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_shuttle_groups (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            service_id bigint(20) NOT NULL,
            route_key varchar(120) NOT NULL,
            travel_date date NOT NULL,
            max_passengers int(11) NOT NULL DEFAULT 0,
            booked_passengers int(11) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'open',
            price_per_seat decimal(10,2) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY service (service_id),
            KEY route_date (route_key, travel_date),
            KEY status (status)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_audit_log (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL DEFAULT 0,
            agency_id bigint(20) NOT NULL DEFAULT 0,
            action varchar(60) NOT NULL,
            object_type varchar(40) DEFAULT NULL,
            object_id bigint(20) DEFAULT NULL,
            details text DEFAULT NULL,
            ip varchar(64) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY agency (agency_id),
            KEY user (user_id),
            KEY action (action),
            KEY created (created_at)
        ) {$wpdb->get_charset_collate()}");

        $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tap_push_subscriptions (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL DEFAULT 0,
            endpoint text NOT NULL,
            p256dh varchar(255) NOT NULL,
            auth varchar(255) NOT NULL,
            user_agent varchar(255) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            last_used datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY user_id (user_id)
        ) {$wpdb->get_charset_collate()}");

        $priv_cols = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_privacy_requests");
        if (!in_array('handled_note', $priv_cols, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_privacy_requests ADD COLUMN handled_note text DEFAULT NULL AFTER handled_by");
        }
        if (!in_array('exported_at', $priv_cols, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_privacy_requests ADD COLUMN exported_at datetime DEFAULT NULL AFTER handled_note");
        }

        $aff_cols = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_affiliates");
        if (!in_array('user_id', $aff_cols, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_affiliates ADD COLUMN user_id bigint(20) DEFAULT 0 AFTER email");
        }

        $cols_leads = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_leads");
        if (!in_array('mod_status', $cols_leads, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_leads ADD COLUMN mod_status varchar(20) DEFAULT 'ok' AFTER source");
        }
        if (!in_array('mod_reason', $cols_leads, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_leads ADD COLUMN mod_reason varchar(50) DEFAULT NULL AFTER mod_status");
        }

		$cols_bookings = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_bookings");
        if (!in_array('booking_fee', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN booking_fee decimal(15,2) DEFAULT 0.00 AFTER total_amount");
        }
        // Legal evidence must be unique: deduplicate before adding the key.
        if (!get_option('tap_legal_evidence_dedup')) {
            $wpdb->query(
                "DELETE a FROM {$wpdb->prefix}tap_legal_acceptances a
                 JOIN (
                   SELECT MIN(id) keep_id, document_id, booking_id, agency_id, version
                   FROM {$wpdb->prefix}tap_legal_acceptances
                   GROUP BY document_id, booking_id, agency_id, version HAVING COUNT(*) > 1
                 ) d ON a.document_id = d.document_id AND a.booking_id = d.booking_id
                   AND a.agency_id = d.agency_id AND a.version = d.version
                 WHERE a.id > d.keep_id"
            );
            update_option('tap_legal_evidence_dedup', '1', false);
        }
        if (!$wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_legal_acceptances WHERE Key_name = 'evidence_unique'")) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_legal_acceptances ADD UNIQUE KEY evidence_unique (document_id, booking_id, agency_id, version)");
        }

        if (!in_array('idempotency_key', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN idempotency_key varchar(64) DEFAULT NULL AFTER booking_code");
        }
        if (!$wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_bookings WHERE Key_name = 'idempotency_key'")) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD UNIQUE KEY idempotency_key (idempotency_key)");
        }
        if (!in_array('commission_base', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN commission_base decimal(15,2) DEFAULT NULL AFTER booking_fee");
        }
        if (!in_array('insurance_premium', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN insurance_premium decimal(15,2) DEFAULT 0 AFTER commission_base");
        }
        if (!in_array('price_breakdown', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN price_breakdown longtext NULL AFTER insurance_premium");
        }
        if (!in_array('amount_paid', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN amount_paid decimal(15,2) DEFAULT 0.00 AFTER total_amount");
            $wpdb->query("UPDATE {$wpdb->prefix}tap_bookings SET amount_paid = total_amount WHERE payment_status = 'paid'");
        }
        // One-shot repairs for legacy rows created before the v1.7.0 money model.
        if (!get_option('tap_legacy_money_backfill')) {
            $wpdb->query(
                "UPDATE {$wpdb->prefix}tap_bookings
                 SET commission_base = ROUND(commission_amount / NULLIF(commission_percent, 0) * 100, 2)
                 WHERE commission_base IS NULL AND commission_percent > 0 AND commission_amount > 0"
            );
            $wpdb->query(
                "UPDATE {$wpdb->prefix}tap_bookings
                 SET amount_paid = total_amount
                 WHERE payment_status = 'paid' AND (amount_paid IS NULL OR amount_paid = 0)"
            );
            update_option('tap_legacy_money_backfill', '1', false);
        }

        if (!in_array('cancel_reason', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN cancel_reason text AFTER notes");
        }
        // Reporting and settlement queries filter the commission lifecycle;
        // index it so those scans stay fast as tap_bookings grows.
        $has_commission_idx = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.statistics
              WHERE table_schema = DATABASE() AND table_name = %s AND index_name = %s",
            $wpdb->prefix . 'tap_bookings',
            'commission_status'
        ));
        if (!$has_commission_idx) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD KEY commission_status (commission_status, payment_status)");
        }

        $plans_table = $wpdb->prefix . 'tap_plans';
        if ($wpdb->get_var("SHOW TABLES LIKE '{$plans_table}'") !== $plans_table) {
            $wpdb->query("CREATE TABLE {$plans_table} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                name varchar(100) NOT NULL,
                slug varchar(50) NOT NULL,
                price_monthly decimal(10,2) NOT NULL DEFAULT 0,
                commission_rate decimal(5,2) DEFAULT NULL,
                listing_limit int(11) DEFAULT 3,
                featured_slots int(11) DEFAULT 0,
                features text,
                is_active tinyint(1) DEFAULT 1,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY slug (slug)
            ) {$wpdb->get_charset_collate()}");
        }

        $subs_table = $wpdb->prefix . 'tap_agency_subscriptions';
        if ($wpdb->get_var("SHOW TABLES LIKE '{$subs_table}'") !== $subs_table) {
            $wpdb->query("CREATE TABLE {$subs_table} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                agency_id bigint(20) NOT NULL,
                plan_id bigint(20) NOT NULL,
                status varchar(20) DEFAULT 'pending',
                paid_until date DEFAULT NULL,
                payment_status varchar(20) DEFAULT 'pending',
                payment_method varchar(20) DEFAULT 'manual',
                notes text,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY agency_id (agency_id)
            ) {$wpdb->get_charset_collate()}");
        }

        $promos_table = $wpdb->prefix . 'tap_promos';
        if ($wpdb->get_var("SHOW TABLES LIKE '{$promos_table}'") !== $promos_table) {
            $wpdb->query("CREATE TABLE {$promos_table} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                agency_id bigint(20) NOT NULL,
                listing_id bigint(20) NOT NULL,
                months int(11) NOT NULL DEFAULT 1,
                amount decimal(10,2) NOT NULL DEFAULT 0,
                status varchar(20) DEFAULT 'pending',
                paid_until date DEFAULT NULL,
                payment_status varchar(20) DEFAULT 'pending',
                payment_method varchar(20) DEFAULT 'manual',
                notes text,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY agency_id (agency_id),
                KEY listing_id (listing_id)
            ) {$wpdb->get_charset_collate()}");
        }

        $views_table = $wpdb->prefix . 'tap_listing_views';
        if ($wpdb->get_var("SHOW TABLES LIKE '{$views_table}'") !== $views_table) {
            $wpdb->query("CREATE TABLE {$views_table} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                listing_id bigint(20) NOT NULL,
                service_type varchar(50) NOT NULL,
                view_date date NOT NULL,
                views bigint(20) NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                UNIQUE KEY listing_date (listing_id, view_date),
                KEY view_date (view_date)
            ) {$wpdb->get_charset_collate()}");
        }

        $payment_orders = $wpdb->prefix . 'tap_payment_orders';
        if ($wpdb->get_var("SHOW TABLES LIKE '{$payment_orders}'") !== $payment_orders) {
            $wpdb->query("CREATE TABLE {$payment_orders} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                paypal_order_id varchar(64) NOT NULL,
                object_type varchar(30) NOT NULL,
                object_id bigint(20) NOT NULL,
                amount decimal(10,2) NOT NULL DEFAULT 0,
                status varchar(20) DEFAULT 'created',
                capture_id varchar(64) DEFAULT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY paypal_order (paypal_order_id),
                KEY object (object_type, object_id)
            ) {$wpdb->get_charset_collate()}");
        }

        add_option('tap_featured_price', 5.00);

        $plan_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$plans_table}");
        if (0 === $plan_count) {
            $wpdb->insert($plans_table, [
                'name' => 'Gratis', 'slug' => 'free', 'price_monthly' => 0,
                'commission_rate' => null, 'listing_limit' => 3, 'featured_slots' => 0,
                'features' => wp_json_encode(['3 listados', 'Comisión estándar', 'Sin destacados'], JSON_UNESCAPED_UNICODE),
                'is_active' => 1,
            ]);
            $wpdb->insert($plans_table, [
                'name' => 'Básico', 'slug' => 'basic', 'price_monthly' => 9,
                'commission_rate' => 8, 'listing_limit' => 10, 'featured_slots' => 1,
                'features' => wp_json_encode(['10 listados', 'Comisión 8%', '1 destacado / mes'], JSON_UNESCAPED_UNICODE),
                'is_active' => 1,
            ]);
            $wpdb->insert($plans_table, [
                'name' => 'Pro', 'slug' => 'pro', 'price_monthly' => 19,
                'commission_rate' => 5, 'listing_limit' => -1, 'featured_slots' => 3,
                'features' => wp_json_encode(['Listados ilimitados', 'Comisión 5%', '3 destacados / mes', 'Soporte prioritario'], JSON_UNESCAPED_UNICODE),
                'is_active' => 1,
            ]);
        }
        if (!in_array('guest_name', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN guest_name varchar(150) DEFAULT NULL AFTER client_id");
        }
        if (!in_array('guest_email', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN guest_email varchar(150) DEFAULT NULL AFTER guest_name");
        }
        if (!in_array('guest_phone', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN guest_phone varchar(50) DEFAULT NULL AFTER guest_email");
        }
        if (!in_array('cancel_requested_at', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN cancel_requested_at datetime DEFAULT NULL AFTER guest_phone");
        }
        if (!in_array('cancelled_by', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN cancelled_by varchar(20) DEFAULT NULL AFTER cancel_requested_at");
        }
        if (!in_array('lead_id', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN lead_id bigint(20) DEFAULT NULL AFTER cancelled_by");
        }
        if (!in_array('refund_amount', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN refund_amount decimal(15,2) DEFAULT 0.00 AFTER lead_id");
        }
        if (!in_array('refund_percent', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN refund_percent decimal(5,2) DEFAULT 0.00 AFTER refund_amount");
        }
        if (!in_array('cancellation_policy', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN cancellation_policy varchar(30) DEFAULT NULL AFTER refund_percent");
        }
        if (!in_array('refunded_at', $cols_bookings, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD COLUMN refunded_at datetime DEFAULT NULL AFTER cancellation_policy");
        }

        // 1.5.6+: enforce UNIQUE on booking_code. The column widens (codes went
        // from 22 to 30 chars), any pre-existing duplicates from the old 24-bit
        // generator are regenerated, then the unique key is applied (idempotent).
        $bc_col = $wpdb->get_row("SHOW COLUMNS FROM {$wpdb->prefix}tap_bookings LIKE 'booking_code'");
        if ($bc_col && false !== strpos($bc_col->Type, 'varchar(20)')) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings MODIFY booking_code varchar(32) NOT NULL");
        }
        $duplicates = $wpdb->get_results("SELECT booking_code FROM {$wpdb->prefix}tap_bookings GROUP BY booking_code HAVING COUNT(*) > 1");
        $gen_free_code = function ($wpdb) {
            for ($i = 0; $i < 50; $i++) {
                $code = class_exists('TAP_Booking') ? TAP_Booking::generate_booking_code() : ('TAP-' . strtoupper(wp_generate_password(12, false, false)) . '-' . gmdate('ymd'));
                $exists = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}tap_bookings WHERE booking_code = %s LIMIT 1",
                    $code
                ));
                if (!$exists) return $code;
            }
            return 'TAP-' . strtoupper(wp_generate_password(12, false, false)) . '-' . gmdate('ymd');
        };
        foreach ($duplicates as $dup) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}tap_bookings WHERE booking_code = %s ORDER BY id ASC",
                $dup->booking_code
            ));
            foreach (array_slice($rows, 1) as $row) {
                $wpdb->update(
                    $wpdb->prefix . 'tap_bookings',
                    ['booking_code' => $gen_free_code($wpdb)],
                    ['id' => (int) $row->id]
                );
            }
        }
        $bc_unique = $wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_bookings WHERE Key_name = 'booking_code' AND Non_unique = 0");
        if (!$bc_unique) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings DROP INDEX booking_code");
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD UNIQUE KEY booking_code (booking_code)");
        }

        // Cover the analytics / availability lookups that run per pageview.
        $book_indexes = [];
        foreach ((array) $wpdb->get_results("SHOW INDEX FROM {$wpdb->prefix}tap_bookings") as $idx) {
            $book_indexes[] = $idx->Key_name;
        }
        foreach (['created_at' => 'created_at', 'check_in' => 'check_in', 'check_out' => 'check_out'] as $key => $col) {
            if (!in_array($key, $book_indexes, true)) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD KEY {$key} ({$col})");
            }
        }
        if (!in_array('status_payment', $book_indexes, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_bookings ADD KEY status_payment (status, payment_status)");
        }

        $cols_disputes = $wpdb->get_col("DESCRIBE {$wpdb->prefix}tap_disputes");
        if (!in_array('prev_commission', $cols_disputes, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_disputes ADD COLUMN prev_commission varchar(20) DEFAULT NULL AFTER status");
        }

        $subs_idx = $wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}tap_agency_subscriptions WHERE Key_name = 'status_paid_until'");
        if (!$subs_idx) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}tap_agency_subscriptions ADD KEY status_paid_until (status, paid_until)");
        }

        // Retire the legacy tap_availability table. Availability has lived in
        // tap_daily_pricing since the per-room calendar shipped and nothing has
        // written to tap_availability for several releases. Drop it only when
        // it holds no rows, so an unknown third-party integration that still
        // feeds it keeps its data (and its table) instead of losing records.
        $legacy_availability = $wpdb->prefix . 'tap_availability';
        $exists = $wpdb->get_var($wpdb->prepare(
            'SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s',
            $legacy_availability
        ));
        if ($exists === $legacy_availability) {
            $legacy_rows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$legacy_availability}");
            if (0 === $legacy_rows) {
                $wpdb->query("DROP TABLE {$legacy_availability}");
            }
        }

        // Default cancellation policies per service type (1.5.1).
        $policy_defaults = [
            'tap_cancel_policy_tap_accommodation' => 'flexible',
            'tap_cancel_policy_tap_tour'          => 'strict',
            'tap_cancel_policy_tap_transport'     => 'moderate',
            'tap_cancel_policy_tap_car_rental'    => 'moderate',
            'tap_cancel_policy_tap_boat'          => 'strict',
            'tap_cancel_policy_tap_package'       => 'strict',
            'tap_cancel_policy_tap_equipment'     => 'flexible',
        ];
        foreach ($policy_defaults as $opt => $value) {
            if (!get_option($opt, false)) {
                add_option($opt, $value);
            }
        }
        if (!get_option('tap_booking_auto_complete', false)) {
            add_option('tap_booking_auto_complete', '1');
        }

        // Destination taxonomy hygiene (level = depth, order backfill, orphan
        // places reparented). Idempotent, guarded so it runs once per version.
        if (class_exists('TAP_Destinations')) {
            TAP_Destinations::normalize();
        }

        if (class_exists('TAP_Privacy')) {
            TAP_Privacy::ensure_privacy_page();
        }
    }

    /**
     * One-shot migration: tap_experience -> tap_tour.
     * Idempotent, guarded by option tap_experience_migrated.
     */
    public static function migrate_experiences_to_tours() {
        if (get_option('tap_experience_migrated')) {
            return;
        }
        global $wpdb;
        $exp_ids = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'tap_experience'");
        if (empty($exp_ids)) {
            update_option('tap_experience_migrated', '1');
            return;
        }
        $meta_map = [
            '_tap_exp_agency_id'     => '_tap_tour_agency_id',
            '_tap_exp_type'          => '_tap_tour_category',
            '_tap_exp_duration'      => '_tap_tour_duration',
            '_tap_exp_price_adult'   => '_tap_tour_price_adult',
            '_tap_exp_price_child'   => '_tap_tour_price_child',
            '_tap_exp_currency'      => '_tap_tour_currency',
            '_tap_exp_max_people'    => '_tap_tour_max_people',
            '_tap_exp_min_age'       => '_tap_tour_min_age',
            '_tap_exp_start_time'    => '_tap_tour_start_time',
            '_tap_exp_end_time'      => '_tap_tour_end_time',
            '_tap_exp_meeting_point' => '_tap_tour_meeting_point',
            '_tap_exp_includes'      => '_tap_tour_includes',
            '_tap_exp_excludes'      => '_tap_tour_excludes',
            '_tap_exp_what_bring'    => '_tap_tour_what_bring',
            '_tap_exp_lat'           => '_tap_tour_lat',
            '_tap_exp_lng'           => '_tap_tour_lng',
            '_tap_exp_is_active'     => '_tap_tour_is_active',
            '_tap_exp_capacity'      => '_tap_tour_capacity',
            '_tap_exp_min_people'    => '_tap_tour_min_people',
            '_tap_exp_max_per_booking' => '_tap_tour_max_per_booking',
            '_tap_exp_private'       => '_tap_tour_private',
            '_tap_exp_private_price' => '_tap_tour_private_price',
            '_tap_exp_price_senior'  => '_tap_tour_price_senior',
            '_tap_exp_price_student' => '_tap_tour_price_student',
            '_tap_exp_child_age'     => '_tap_tour_child_age',
            '_tap_exp_equipment'     => '_tap_tour_equipment',
            '_tap_exp_equipment_rental' => '_tap_tour_equipment_rental',
            '_tap_exp_leave_no_trace' => '_tap_tour_leave_no_trace',
            '_tap_exp_carbon_offset' => '_tap_tour_carbon_offset',
            '_tap_exp_local_community' => '_tap_tour_local_community',
            '_tap_exp_wildlife'      => '_tap_tour_wildlife',
            '_tap_exp_terms'         => '_tap_tour_terms',
            '_tap_exp_privacy'       => '_tap_tour_privacy',
            '_tap_exp_waiver'        => '_tap_tour_waiver',
            '_tap_exp_waiver_required' => '_tap_tour_waiver_required',
            '_tap_exp_waiver_min_age' => '_tap_tour_waiver_min_age',
            '_tap_seo_title'         => '_tap_seo_title',
            '_tap_seo_description'   => '_tap_seo_description',
        ];
        foreach ($exp_ids as $eid) {
            $eid = (int) $eid;
            // Copy meta.
            foreach ($meta_map as $from => $to) {
                $val = get_post_meta($eid, $from, true);
                if ($val !== '' && $val !== null && $val !== false) {
                    update_post_meta($eid, $to, $val);
                }
            }
            // Change post type.
            $wpdb->update($wpdb->posts, ['post_type' => 'tap_tour'], ['ID' => $eid], ['%s'], ['%d']);
            clean_post_cache($eid);
            // Migrate availability rows.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}tap_daily_pricing SET service_type='tap_tour', service_id=%d WHERE service_type='tap_experience' AND service_id=%d",
                $eid, $eid
            ));
            // Migrate extras.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}tap_service_extras SET service_type='tap_tour', service_id=%d WHERE service_type='tap_experience' AND service_id=%d",
                $eid, $eid
            ));
            // Migrate waivers.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}tap_waivers SET service_type='tap_tour', service_id=%d WHERE service_type='tap_experience' AND service_id=%d",
                $eid, $eid
            ));
        }
        // Flush rewrite rules.
        flush_rewrite_rules();
        update_option('tap_experience_migrated', '1');
    }
}
