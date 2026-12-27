<?php
defined('ABSPATH') || exit;

/**
 * Lightweight performance budget for front-end dashboards.
 *
 * Measures queries, wall time and response size only on dashboard pages and
 * records a bounded snapshot. No data is sent anywhere; admins get an early
 * warning before a slow panel reaches production.
 */
class TAP_Perf_Budget {

    const MAX_QUERIES = 60;
    const MAX_SECONDS = 2.0;

    private static $start = 0;
    private static $queries = 0;

    public static function init() {
        add_action('wp', [__CLASS__, 'start']);
        add_action('shutdown', [__CLASS__, 'finish']);
    }

    public static function is_dashboard_request() {
        if (!is_user_logged_in()) { return false; }
        if (isset($_GET['seccion'])) { return true; } // phpcs:ignore WordPress.Security.NonceVerification
        return is_page('mi-cuenta') || is_page('dashboard');
    }

    /** Stable label for the current public/dashboard context. */
    public static function context() {
        if (self::is_dashboard_request()) {
            return 'dash:' . sanitize_key(isset($_GET['seccion']) ? wp_unslash($_GET['seccion']) : 'overview'); // phpcs:ignore WordPress.Security.NonceVerification
        }
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) { return ''; }
        if (is_page()) {
            $page = get_queried_object();
            return 'page:' . ($page && isset($page->post_name) ? sanitize_key($page->post_name) : 'unknown');
        }
        if (is_singular()) {
            return 'single:' . get_post_type();
        }
        if (is_post_type_archive() || is_tax() || is_category() || is_home()) {
            return 'archive:' . (get_post_type() ?: 'posts');
        }
        if (is_search()) { return 'search'; }
        return '';
    }

    public static function start() {
        if ('' === self::context()) { return; }
        global $wpdb;
        self::$start = microtime(true);
        self::$queries = (int) $wpdb->num_queries;
    }

    public static function finish() {
        if (0 === self::$start) { return; }
        $context = self::context();
        if ('' === $context) { return; }
        global $wpdb;
        $elapsed = microtime(true) - self::$start;
        $queries = (int) $wpdb->num_queries - self::$queries;
        $snapshot = [
            'queries'  => $queries,
            'seconds'  => round($elapsed, 3),
            'peak_mb'  => round(memory_get_peak_usage(true) / 1048576, 1),
            'section'  => $context,
            'recorded_at' => current_time('mysql'),
        ];
        if (self::is_dashboard_request()) {
            set_transient('tap_dash_perf', $snapshot, DAY_IN_SECONDS);
            return;
        }
        // Public snapshots cost a DB write on every page view and are not
        // displayed anywhere in production, so they are opt-in (constant or
        // filter). The dashboard transient above stays always on.
        $record_public = defined('TAP_PERF_PUBLIC') && TAP_PERF_PUBLIC;
        if (!apply_filters('tap_perf_record_public', $record_public)) {
            return;
        }
        // Keep a small ring of public snapshots (bounded, on one option).
        $ring = get_option('tap_public_perf', []);
        if (!is_array($ring)) { $ring = []; }
        $ring[$context] = $snapshot;
        if (count($ring) > 12) {
            array_shift($ring);
        }
        update_option('tap_public_perf', $ring, false);
    }

    public static function public_snapshots() {
        $value = get_option('tap_public_perf', []);
        return is_array($value) ? $value : [];
    }

    public static function snapshot() {
        $value = get_transient('tap_dash_perf');
        return is_array($value) ? $value : [];
    }

    public static function issues() {
        $s = self::snapshot();
        if (!$s) { return []; }
        $out = [];
        if ((int) ($s['queries'] ?? 0) > self::MAX_QUERIES) {
            $out[] = [
                'label'  => __('Panel por encima del presupuesto de consultas', 'travel-agency-platform'),
                'detail' => sprintf(/* translators: 1: consultas, 2: límite */ __('%1$d consultas en la sección %2$s (límite %3$d).', 'travel-agency-platform'), (int) $s['queries'], (string) ($s['section'] ?? ''), self::MAX_QUERIES),
            ];
        }
        if ((float) ($s['seconds'] ?? 0) > self::MAX_SECONDS) {
            $out[] = [
                'label'  => __('Panel por encima del presupuesto de tiempo', 'travel-agency-platform'),
                'detail' => sprintf(/* translators: 1: segundos, 2: sección */ __('%1$s s en %2$s (límite %3$s s).', 'travel-agency-platform'), (string) $s['seconds'], (string) ($s['section'] ?? ''), (string) self::MAX_SECONDS),
            ];
        }
        return $out;
    }
}
