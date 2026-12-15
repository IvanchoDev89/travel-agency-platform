<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
defined('ABSPATH') || exit;

/**
 * Loyalty program for travelers: points, levels, redemption.
 */
class TAP_Loyalty {

    public static function init() {
        add_action('tap_booking_status_updated', [__CLASS__, 'on_status_updated'], 10, 3);
    }

    /** Remove expired point rows. Called by daily cron. */
    public static function expire_points() {
        global $wpdb;
        $t = self::table();
        $wpdb->query("DELETE FROM {$t} WHERE expires_at IS NOT NULL AND expires_at <= NOW() AND points > 0");
        return true;
    }

    public static function on_status_updated($booking_id, $new_status, $prev_status) {
        if ('completed' === $new_status && 'completed' !== $prev_status) {
            self::on_booking_completed($booking_id);
        }
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_loyalty_points';
    }

    /** Points per currency unit (configurable). */
    public static function points_per_unit() {
        return (float) get_option('tap_loyalty_points_per_unit', 1.0);
    }

    /** Points needed to redeem 1 unit of currency. */
    public static function points_per_redemption_unit() {
        return (int) get_option('tap_loyalty_points_per_redemption_unit', 100);
    }

    /** Level thresholds. */
    public static function levels() {
        return [
            'bronze' => ['min' => 0, 'label' => __('Bronce', 'travel-agency-platform'), 'discount' => 0],
            'silver' => ['min' => 500, 'label' => __('Plata', 'travel-agency-platform'), 'discount' => 5],
            'gold'   => ['min' => 2000, 'label' => __('Oro', 'travel-agency-platform'), 'discount' => 10],
        ];
    }

    /** Get user's total points (non-expired). */
    public static function balance($user_id) {
        global $wpdb;
        $t = self::table();
        $sum = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(points),0) FROM {$t} WHERE user_id = %d AND (expires_at IS NULL OR expires_at > NOW())",
            (int) $user_id
        ));
        return (int) $sum;
    }

    /** Get user's level. */
    public static function level($user_id) {
        $bal = self::balance($user_id);
        $level = 'bronze';
        foreach (self::levels() as $key => $info) {
            if ($bal >= $info['min']) $level = $key;
        }
        return $level;
    }

    /** Award points for a booking. Idempotent per (user, source, source_id). */
    public static function award($user_id, $points, $source = 'booking', $source_id = 0) {
        global $wpdb;
        $points = (int) $points;
        if ($points <= 0) return 0;
        $user_id   = (int) $user_id;
        $source    = sanitize_key($source);
        $source_id = (int) $source_id;
        // Serialize the idempotency check + insert per user so two concurrent
        // completions/credits for the same source cannot both pass the check.
        $lock = '';
        if ($source_id > 0 && class_exists('TAP_Payouts')) {
            $lock = TAP_Payouts::acquire_lock('loyalty', $user_id);
            if ('' === $lock) {
                return 0;
            }
        }
        if ($source_id > 0) {
            $existing = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM ' . self::table() . ' WHERE user_id = %d AND source = %s AND source_id = %d AND points > 0',
                $user_id, $source, $source_id
            ));
            if ($existing > 0) {
                TAP_Payouts::release_lock($lock);
                return 0;
            }
        }
        $wpdb->insert(self::table(), [
            'user_id'    => $user_id,
            'points'     => $points,
            'source'     => $source,
            'source_id'  => $source_id,
            'expires_at' => gmdate('Y-m-d H:i:s', strtotime('+12 months')),
        ]);
        $id = (int) $wpdb->insert_id;
        TAP_Payouts::release_lock($lock);
        return $id;
    }

    /**
     * Deduct previously awarded points (refund clawback). Writes a negative
     * row so the balance can never silently drop below the awarded total;
     * callers guard against applying the same clawback twice.
     */
    public static function deduct($user_id, $points, $source = 'clawback', $source_id = 0) {
        global $wpdb;
        $points = (int) $points;
        if ($points <= 0) return 0;
        $wpdb->insert(self::table(), [
            'user_id'    => (int) $user_id,
            'points'     => -$points,
            'source'     => sanitize_key($source),
            'source_id'  => (int) $source_id,
            'expires_at' => null,
        ]);
        return (int) $wpdb->insert_id;
    }

    /** Redeem points for a discount. Returns discount amount or 0. */
    public static function redeem($user_id, $points) {
        global $wpdb;
        $points = (int) $points;
        if ($points <= 0) return 0;
        $user_id = (int) $user_id;
        // Serialize balance check + deduction per user: without the lock two
        // concurrent redemptions could both spend the same balance.
        $lock = '';
        if (class_exists('TAP_Payouts')) {
            $lock = TAP_Payouts::acquire_lock('loyalty', $user_id);
            if ('' === $lock) {
                return 0;
            }
        }
        $balance = self::balance($user_id);
        $rate = self::points_per_redemption_unit();
        $discount = $rate > 0 ? floor($points / $rate) : 0;
        if ($points > $balance || $discount <= 0) {
            TAP_Payouts::release_lock($lock);
            return 0;
        }
        $actual_points = $discount * $rate;
        $wpdb->insert(self::table(), [
            'user_id'    => $user_id,
            'points'     => -$actual_points,
            'source'     => 'redemption',
            'source_id'  => 0,
            'expires_at' => null,
        ]);
        TAP_Payouts::release_lock($lock);
        return (float) $discount;
    }

    /** Points earned for an amount. */
    public static function points_for_amount($amount) {
        return (int) floor((float) $amount * self::points_per_unit());
    }

    /** History for a user. */
    public static function history($user_id, $limit = 20) {
        global $wpdb;
        $t = self::table();
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$t} WHERE user_id = %d ORDER BY created_at DESC LIMIT %d",
            (int) $user_id, (int) $limit
        ));
    }

    /** Award points on booking completion. Hook into booking status change. */
    public static function on_booking_completed($booking_id) {
        global $wpdb;
        $booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}tap_bookings WHERE id = %d", (int) $booking_id));
        if (!$booking || !$booking->client_id) return;
        $points = self::points_for_amount($booking->total_amount);
        if ($points > 0) {
            self::award((int) $booking->client_id, $points, 'booking', (int) $booking_id);
        }
    }
}
