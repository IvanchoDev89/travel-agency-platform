<?php
defined('ABSPATH') || exit;

/**
 * Agency quality score (0-100), recomputed daily by cron.
 *
 * Components:
 *  - rating (40): average of approved reviews on services that this agency
 *    actually booked; neutral 60% when there is no review yet.
 *  - reliability (30): share of the agency's bookings (180 days) not cancelled
 *    by the agency itself.
 *  - responsiveness (30): penalty for request/pending bookings left unanswered
 *    for more than 48h.
 *
 * Stored as `_tap_agency_quality` post meta so the admin table can render it
 * without re-running the queries.
 */
class TAP_Agency_Quality {

    const META = '_tap_agency_quality';
    const HOOK = 'tap_agency_quality_hook';
    const WINDOW_DAYS = 180;
    const STALE_HOURS = 48;

    public static function init() {
        add_action(self::HOOK, [__CLASS__, 'run_all']);
    }

    /** Compute and store the score for one agency. */
    public static function compute($agency_id) {
        global $wpdb;
        $agency_id = (int) $agency_id;
        if ($agency_id <= 0 || 'tap_agency' !== get_post_type($agency_id)) {
            return null;
        }
        $bookings = $wpdb->prefix . 'tap_bookings';
        $reviews  = $wpdb->prefix . 'tap_reviews';
        $since    = gmdate('Y-m-d H:i:s', current_time('timestamp') - self::WINDOW_DAYS * DAY_IN_SECONDS);

        // Rating (40): approved reviews of services this agency booked.
        $rating_row = $wpdb->get_row($wpdb->prepare(
            "SELECT AVG(rv.rating) AS avg_rating, COUNT(*) AS total
               FROM {$reviews} rv
              WHERE rv.is_approved = 1
                AND EXISTS (
                    SELECT 1 FROM {$bookings} bk
                     WHERE bk.agency_id = %d
                       AND bk.service_id = rv.service_id
                       AND bk.service_type = rv.service_type
                )",
            $agency_id
        ));
        $rating_avg   = $rating_row ? (float) $rating_row->avg_rating : 0.0;
        $rating_count = $rating_row ? (int) $rating_row->total : 0;
        $rating_points = $rating_count > 0 ? ($rating_avg / 5) * 40 : 24.0;

        // Reliability (30): bookings cancelled by the agency itself.
        $total_bookings = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$bookings} WHERE agency_id = %d AND created_at >= %s",
            $agency_id,
            $since
        ));
        $agency_cancelled = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$bookings} WHERE agency_id = %d AND created_at >= %s AND status = 'cancelled' AND cancelled_by = 'agency'",
            $agency_id,
            $since
        ));
        $reliability = $total_bookings > 0
            ? max(0.0, 1 - ($agency_cancelled / $total_bookings)) * 30
            : 30.0;

        // Responsiveness (30): unanswered requests go stale.
        $stale = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$bookings}
              WHERE agency_id = %d AND status IN ('request', 'pending') AND created_at < %s",
            $agency_id,
            gmdate('Y-m-d H:i:s', current_time('timestamp') - self::STALE_HOURS * HOUR_IN_SECONDS)
        ));
        $responsiveness = max(0.0, 30 - 5 * $stale);

        $score = (int) round(max(0, min(100, $rating_points + $reliability + $responsiveness)));
        $data = [
            'score'          => $score,
            'rating'         => round($rating_points, 1),
            'reliability'    => round($reliability, 1),
            'responsiveness' => round($responsiveness, 1),
            'rating_avg'     => round($rating_avg, 2),
            'rating_count'   => $rating_count,
            'bookings'       => $total_bookings,
            'agency_cancelled' => $agency_cancelled,
            'stale'          => $stale,
            'computed_at'    => current_time('mysql'),
        ];
        update_post_meta($agency_id, self::META, $data);
        return $data;
    }

    /** Cron entry point: recompute every published agency. */
    public static function run_all() {
        $ids = get_posts([
            'post_type'      => 'tap_agency',
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ]);
        foreach ($ids as $id) {
            self::compute((int) $id);
        }
        return count($ids);
    }

    /** Stored score for an agency (null when it was never computed). */
    public static function get($agency_id) {
        $data = get_post_meta((int) $agency_id, self::META, true);
        return is_array($data) && isset($data['score']) ? $data : null;
    }
}
