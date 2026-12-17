<?php
defined('ABSPATH') || exit;

/**
 * TAP_Rate_Limit — tiny transient-based per-IP throttle shared by the public
 * (logged-out) endpoints: search, autocomplete, pricing and the itinerary
 * wizard all run expensive WP_Query / price lookups that a scraper could
 * hammer.
 *
 * The bucket + optional id + client IP key keeps independent budgets per
 * feature. The Host header is deliberately NOT part of the key: it is
 * attacker-controlled and varying it would reset the bucket. Counting is
 * inclusive: the request that reaches the limit is the first one rejected.
 * The read-modify-write is serialized with a short MySQL advisory lock so
 * concurrent bursts cannot all read the same count and slip through.
 */
class TAP_Rate_Limit {

    /**
     * Transient key for a bucket/id pair. Exposed so callers and tests can
     * reset a bucket deterministically. Account-wide buckets (login username)
     * pass $ip_scoped = false so distributed attempts cannot reset them by
     * rotating source IPs.
     */
    public static function key($bucket, $id = '', $ip_scoped = true) {
        $base = $bucket . '|' . $id;
        if ($ip_scoped) {
            $base .= '|' . self::client_ip();
        }
        return 'tap_rl_' . md5($base);
    }

    /**
     * Increment the bucket and report whether the request should be blocked.
     *
     * @param string $bucket Feature name (e.g. 'search', 'chat').
     * @param int    $limit  Allowed requests inside the window.
     * @param int    $window Window length in seconds.
     * @param string $id     Optional extra discriminator (e.g. an email).
     * @return bool True when the caller is over the limit.
     */
    public static function too_many($bucket, $limit, $window, $id = '') {
        global $wpdb;
        $key  = self::key($bucket, $id);
        $lock = 'tap_rl_' . substr(md5($key), 0, 48);
        $locked = $wpdb && 1 === (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock));
        if (!$locked && $wpdb) {
            // Another request holds this bucket: fail closed briefly rather
            // than letting a parallel burst through unchecked.
            return true;
        }
        try {
            $data = get_transient($key);
            if (false === $data) {
                set_transient($key, 1, $window);
                return false;
            }
            if ((int) $data >= (int) $limit) {
                return true;
            }
            set_transient($key, (int) $data + 1, $window);
            return false;
        } finally {
            if ($locked) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        }
    }

    /** Best-effort client IP (no proxy headers: they are spoofable). */
    public static function client_ip() {
        return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    }
}
