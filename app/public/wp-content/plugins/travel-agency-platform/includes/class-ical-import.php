<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
defined('ABSPATH') || exit;

/**
 * ICal import: fetch a remote .ics feed and block dates in tap_daily_pricing.
 *
 * @package TravelAgencyPlatform
 */
class TAP_ICal_Import {


    /**
     * SSRF-safe HTTP request: resolve the host once, reject private/reserved
     * addresses, and pin that exact IP for the connection via cURL. Fails
     * closed when cURL is unavailable instead of falling back to a transport
     * where DNS could be rebound between validation and connect.
     *
     * @return array|WP_Error WordPress HTTP response or error.
     */
    public static function pinned_request($method, $url, $args = []) {
        $url = esc_url_raw($url);
        $parts = wp_parse_url($url);
        if (!$url || !is_array($parts)) {
            return new WP_Error('bad_url', __('URL inválida.', 'travel-agency-platform'));
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $host   = strtolower($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || '' === $host) {
            return new WP_Error('bad_scheme', __('Solo se permiten URLs http(s).', 'travel-agency-platform'));
        }
        $ip = self::safe_resolved_ip($host);
        if ('' === $ip) {
            return new WP_Error('unsafe_host', __('Host no permitido.', 'travel-agency-platform'));
        }
        if (!function_exists('curl_setopt') || !defined('CURLOPT_RESOLVE')) {
            return new WP_Error('unsafe_transport', __('Host no permitido.', 'travel-agency-platform'));
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : ('https' === $scheme ? 443 : 80);
        $addr = false !== strpos($ip, ':') ? '[' . $ip . ']' : $ip;
        $resolve = $host . ':' . $port . ':' . $addr;
        $applied = false;
        $pin = static function ($handle) use ($resolve, &$applied) {
            if (function_exists('curl_setopt') && defined('CURLOPT_RESOLVE')) {
                curl_setopt($handle, CURLOPT_RESOLVE, [$resolve]);
                $applied = true;
            }
        };
        // A pre_http_request short-circuit (tests, cache plugins) never opens a
        // socket, so it is safe even though the cURL pin hook does not run.
        $short_circuited = false;
        $pre_marker = static function ($pre) use (&$short_circuited) {
            if (false !== $pre) {
                $short_circuited = true;
            }
            return $pre;
        };
        add_action('http_api_curl', $pin, 10, 1);
        add_filter('pre_http_request', $pre_marker, PHP_INT_MAX, 1);
        $args = (array) $args;
        $args['redirection'] = 0;
        $args['method'] = strtoupper((string) $method);
        $resp = wp_remote_request($url, $args);
        remove_filter('pre_http_request', $pre_marker, PHP_INT_MAX);
        remove_action('http_api_curl', $pin, 10);
        if (is_wp_error($resp)) {
            return $resp;
        }
        if (!$applied && !$short_circuited) {
            return new WP_Error('pin_failed', __('Host no permitido.', 'travel-agency-platform'));
        }
        return $resp;
    }

    /**
     * SSRF-safe binary download. Returns ['body'=>string, 'type'=>string]
     * or WP_Error.
     */
    public static function fetch_binary($url, $timeout = 15) {
        $resp = self::pinned_request('GET', $url, ['timeout' => $timeout]);
        if (is_wp_error($resp)) return $resp;
        $code = (int) wp_remote_retrieve_response_code($resp);
        if ($code < 200 || $code >= 300) return new WP_Error('http_error', __('No se pudo descargar la imagen.', 'travel-agency-platform'));
        return [
            'body' => wp_remote_retrieve_body($resp),
            'type' => (string) wp_remote_retrieve_header($resp, 'content-type'),
        ];
    }

    /** Fetch and parse an iCal feed, return array of blocked date ranges. */
    public static function fetch($url) {
        $resp = self::pinned_request('GET', $url, ['timeout' => 15]);
        if (is_wp_error($resp)) return [];
        $code = (int) wp_remote_retrieve_response_code($resp);
        if ($code < 200 || $code >= 300) return [];
        $body = wp_remote_retrieve_body($resp);
        if (!$body) return [];
        return self::parse($body);
    }

    /**
     * SSRF guard: only allow public http(s) hosts, block private/reserved IPs
     * and localhost.
     */
    public static function is_safe_url($url) {
        $parts = wp_parse_url($url);
        if (!is_array($parts)) return false;
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) return false;
        $host = strtolower($parts['host'] ?? '');
        if ('' === $host) return false;
        return '' !== self::safe_resolved_ip($host);
    }

    /**
     * Resolve a host and return one public IP, or '' when the host is
     * localhost, unresolvable or resolves to any private/reserved address.
     */
    private static function safe_resolved_ip($host) {
        if (in_array($host, ['localhost', '0.0.0.0', '::', '[::]'], true)) return '';
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $resolved = gethostbynamel($host);
            if (is_array($resolved)) $ips = $resolved;
            // IPv6
            $v6 = @dns_get_record($host, DNS_AAAA);
            if (is_array($v6)) {
                foreach ($v6 as $r) {
                    if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
                }
            }
        }
        if (empty($ips)) return '';
        foreach ($ips as $ip) {
            if (self::is_private_ip($ip)) return '';
        }
        return (string) $ips[0];
    }

    private static function is_private_ip($ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }
        return false;
    }

    /** Parse iCal text into array of {start, end} date ranges. */
    public static function parse($ics) {
        $ranges = [];
        $lines = preg_split('/\r\n|\r|\n/', $ics);
        $in_event = false;
        $start = null;
		$end = null;
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === 'BEGIN:VEVENT') { $in_event = true;
				$start = null;
				$end = null;
				continue; }
            if ($line === 'END:VEVENT') {
                if ($in_event && $start) {
                    if (!$end) $end = $start;
                    $ranges[] = ['start' => $start, 'end' => $end];
                }
                $in_event = false;
                continue;
            }
            if (!$in_event) continue;
            if (strpos($line, 'DTSTART') === 0) {
                $start = self::parse_date($line);
            } elseif (strpos($line, 'DTEND') === 0) {
                $end = self::parse_date($line);
            }
        }
        return $ranges;
    }

    private static function parse_date($line) {
        // DTSTART:20260101 or DTSTART;VALUE=DATE:20260101
        if (preg_match('/:(\d{8})/', $line, $m)) {
            $d = $m[1];
            return substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2);
        }
        if (preg_match('/:(\d{4}-\d{2}-\d{2})/', $line, $m)) {
            return $m[1];
        }
        return null;
    }

    /** Apply blocked ranges to a room (block dates in tap_daily_pricing). */
    public static function apply_to_room($room_id, $ranges) {
        global $wpdb;
        $room_id = (int) $room_id;
        if (!$room_id) return 0;
        $count = 0;
        foreach ($ranges as $r) {
            $start = new DateTime($r['start']);
            $end   = new DateTime($r['end']);
            // iCal DTEND is exclusive for all-day events
            $end->modify('-1 day');
            $cur = clone $start;
            while ($cur <= $end) {
                $date = $cur->format('Y-m-d');
                // upsert blocked
                $existing = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}tap_daily_pricing WHERE room_id = %d AND date = %s",
                    $room_id, $date
                ));
                if ($existing) {
                    $wpdb->update("{$wpdb->prefix}tap_daily_pricing", ['is_blocked' => 1], ['id' => (int) $existing]);
                } else {
                    $wpdb->insert("{$wpdb->prefix}tap_daily_pricing", [
                        'room_id'    => $room_id,
                        'date'       => $date,
                        'price'      => null,
                        'is_blocked' => 1,
                    ]);
                }
                ++$count;
                $cur->modify('+1 day');
            }
        }
        if ($count > 0 && class_exists('TAP_API')) {
            TAP_API::flush_catalog_cache();
        }
        return $count;
    }

    /** Init: register REST endpoint. */
    public static function init() {
        add_action('rest_api_init', function () {
            register_rest_route('tap/v1', '/ical/import', [
                'methods'             => 'POST',
                'callback'            => [__CLASS__, 'rest_import'],
                'permission_callback' => function () {
					return current_user_can('edit_posts'); },
            ]);
        });
    }

    public static function rest_import($request) {
        $params = $request->get_params();
        $url    = esc_url_raw($params['url'] ?? '');
        $room_id = absint($params['room_id'] ?? 0);
        if (!$url || !$room_id) {
            return new WP_Error('invalid', __('URL y room_id requeridos.', 'travel-agency-platform'), ['status' => 400]);
        }
        // Ownership check.
        if (!current_user_can('manage_options')) {
            $uid = get_current_user_id();
            $room = get_post($room_id);
            $accommodation_id = $room ? (int) get_post_meta($room_id, '_tap_room_accommodation_id', true) : 0;
            $agency = $accommodation_id ? TAP_Booking::get_agency_for_user($uid) : 0;
            $listing_agency = $accommodation_id ? (int) get_post_meta($accommodation_id, '_tap_acc_agency_id', true) : 0;
            if (!$agency || $agency !== $listing_agency) {
                return new WP_Error('forbidden', __('No tienes permiso para este listado.', 'travel-agency-platform'), ['status' => 403]);
            }
        }
        $ranges = self::fetch($url);
        if (!$ranges) {
            return new WP_Error('no_data', __('No se pudieron obtener eventos del feed.', 'travel-agency-platform'), ['status' => 400]);
        }
        $count = self::apply_to_room($room_id, $ranges);
        return rest_ensure_response(['imported' => $count, 'ranges' => count($ranges)]);
    }
}
