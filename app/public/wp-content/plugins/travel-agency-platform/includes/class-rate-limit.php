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
     * @param bool   $ip_scoped Include the client IP in the key (default).
     *                         Pass false for account-scoped budgets (e.g.
     *                         password-reset emails) that must not be shared
     *                         across visitors behind one proxy address.
     * @return bool True when the caller is over the limit.
     */
    public static function too_many($bucket, $limit, $window, $id = '', $ip_scoped = true) {
        global $wpdb;
        $key  = self::key($bucket, $id, $ip_scoped);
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

    /**
     * Cloudflare edge ranges (https://www.cloudflare.com/ips/). Only used to
     * decide whether a proxy header can be trusted; keep them updated or
     * override with the `tap_trusted_proxy_ranges` filter.
     */
    const TRUSTED_PROXY_RANGES = [
        // IPv4
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        // IPv6
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** Trusted proxy ranges (filterable so ops can update them without a release). */
    public static function trusted_proxy_ranges() {
        return (array) apply_filters('tap_trusted_proxy_ranges', self::TRUSTED_PROXY_RANGES);
    }

    /** Whether an address belongs to a configured trusted proxy/edge. */
    public static function is_trusted_proxy($ip) {
        $ip = (string) $ip;
        if ('' === $ip) {
            return false;
        }
        foreach (self::trusted_proxy_ranges() as $cidr) {
            if (self::ip_in_cidr($ip, (string) $cidr)) {
                return true;
            }
        }
        return false;
    }

    /** Binary CIDR match that works for both IPv4 and IPv6. */
    private static function ip_in_cidr($ip, $cidr) {
        $parts = explode('/', $cidr, 2);
        if (2 !== count($parts)) {
            return false;
        }
        $ip_bin  = @inet_pton($ip);
        $net_bin = @inet_pton($parts[0]);
        $bits    = (int) $parts[1];
        if (false === $ip_bin || false === $net_bin || strlen($ip_bin) !== strlen($net_bin) || $bits < 0 || $bits > strlen($ip_bin) * 8) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        if ($bytes > 0 && strncmp($ip_bin, $net_bin, $bytes) !== 0) {
            return false;
        }
        $remainder = $bits % 8;
        if (0 === $remainder) {
            return true;
        }
        $mask = (0xff << (8 - $remainder)) & 0xff;
        return (ord($ip_bin[$bytes]) & $mask) === (ord($net_bin[$bytes]) & $mask);
    }

    /**
     * Client IP. Proxy headers are only trusted when the direct peer is a
     * known edge (Cloudflare), otherwise they are attacker-controlled and
     * ignored. This keeps per-IP budgets meaningful in production without
     * opening them up to spoofing.
     */
    public static function client_ip() {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '';
        if ('' === $remote) {
            return '';
        }
        $header = (string) apply_filters('tap_client_ip_header', 'HTTP_CF_CONNECTING_IP');
        if ('' !== $header && self::is_trusted_proxy($remote) && !empty($_SERVER[$header])) {
            $candidate = sanitize_text_field(wp_unslash((string) $_SERVER[$header]));
            $candidate = trim(explode(',', $candidate)[0]);
            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $candidate;
            }
        }
        return $remote;
    }
}
