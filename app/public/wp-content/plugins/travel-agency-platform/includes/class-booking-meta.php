<?php
defined('ABSPATH') || exit;

/**
 * Booking metadata storage.
 *
 * Bookings live in their own table, but their metadata used to be written to
 * wp_postmeta keyed by the booking id. Booking ids and post ids are separate
 * sequences, so an id collision let an unrelated post own (and a post deletion
 * silently destroy) a booking's payment, refund or slot metadata.
 *
 * Writes now go to a dedicated table. Reads fall back to wp_postmeta while a
 * legacy row has not been rewritten yet, so existing bookings keep working
 * without a risky one-shot data migration.
 */
final class TAP_Booking_Meta {

    /**
     * Meta keys this platform has ever stored on bookings. Only these may be
     * removed from the shared wp_postmeta table: a colliding real post owns
     * the same numeric id and must keep its own metadata.
     */
    private const LEGACY_KEYS = [
        '_tap_affiliate_code', '_tap_booking_extras', '_tap_capture_issue',
        '_tap_commission_original', '_tap_commission_prorated',
        '_tap_dispute_clawbacks', '_tap_legal_snapshot', '_tap_net_received',
        '_tap_offline_settlement', '_tap_onvo_checkout_session_id',
        '_tap_onvo_expected_amount', '_tap_onvo_payment_intent_id',
        '_tap_onvo_refund_id', '_tap_overpayment', '_tap_payment_captures',
        '_tap_payment_details', '_tap_payment_gateway', '_tap_payment_mismatch',
        '_tap_paypal_capture_id', '_tap_paypal_order_id', '_tap_paypal_refund_id',
        '_tap_paypal_refund_seen', '_tap_processor_fee', '_tap_referral_code',
        '_tap_referral_discount', '_tap_referrer_user_id', '_tap_refund_amount',
        '_tap_refund_error', '_tap_refund_executed_hash', '_tap_refund_pending',
        '_tap_reminder_sent', '_tap_slot_booked', '_tap_auto_refund',
        '_tap_affiliate_commission_original', '_tap_referral_points_original',
    ];

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_booking_meta';
    }

    /** Booking payment-window meta changes affect the lazy hold sweep memo. */
    private static function after_write($key) {
        if (in_array((string) $key, ['_tap_payment_due_at', '_tap_payment_window_minutes'], true)
            && class_exists('TAP_Booking')) {
            TAP_Booking::reset_hold_sweep_memo();
        }
    }

    /** Whether the dedicated table exists (older installs before the upgrade). */
    private static function ready() {
        global $wpdb;
        static $ready = null;
        if (null === $ready) {
            $ready = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', self::table()));
        }
        return $ready;
    }

    /**
     * Read booking metadata.
     *
     * Mirrors get_post_meta(): $single returns the first value, otherwise an
     * array of every value. When the dedicated table has no row for the key,
     * the legacy wp_postmeta row is used so pre-migration bookings still see
     * their stored flags (for example _tap_slot_booked = 0).
     *
     * @return mixed
     */
    public static function get($booking_id, $key, $single = true) {
        $booking_id = (int) $booking_id;
        $key        = (string) $key;
        if ($booking_id <= 0 || '' === $key) {
            return $single ? '' : [];
        }
        if (self::ready()) {
            global $wpdb;
            // get_col()/get_var() normalise an empty string to null in current
            // WordPress, but an empty meta value is meaningful here (it is how
            // a cleared refund error is stored). Read rows directly.
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT meta_value FROM ' . self::table() . ' WHERE booking_id = %d AND meta_key = %s ORDER BY meta_id ASC',
                $booking_id,
                $key
            ));
            if ($rows) {
                $values = array_map(static function ($row) {
                    return maybe_unserialize((string) $row->meta_value);
                }, $rows);
                return $single ? $values[0] : $values;
            }
        }
        return get_post_meta($booking_id, $key, $single);
    }

    /**
     * Add booking metadata (mirrors add_post_meta()).
     *
     * @return bool
     */
    public static function add($booking_id, $key, $value, $unique = false) {
        $booking_id = (int) $booking_id;
        $key        = (string) $key;
        if ($booking_id <= 0 || '' === $key) {
            return false;
        }
        if (!self::ready()) {
            return add_post_meta($booking_id, $key, $value, $unique);
        }
        if ($unique && self::get($booking_id, $key, false)) {
            return false;
        }
        global $wpdb;
        $ok = $wpdb->insert(self::table(), [
            'booking_id' => $booking_id,
            'meta_key'   => $key,
            'meta_value' => maybe_serialize($value),
        ], ['%d', '%s', '%s']);
        self::after_write($key);
        return false !== $ok;
    }

    /**
     * Update booking metadata (mirrors update_post_meta()).
     *
     * With $prev_value only matching rows are replaced; without it every row
     * of the key is rewritten, exactly like the WordPress function.
     *
     * @return bool|int
     */
    public static function update($booking_id, $key, $value, $prev_value = '') {
        $booking_id = (int) $booking_id;
        $key        = (string) $key;
        if ($booking_id <= 0 || '' === $key) {
            return false;
        }
        if (!self::ready()) {
            return update_post_meta($booking_id, $key, $value, $prev_value);
        }
        global $wpdb;
        $rows = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . ' WHERE booking_id = %d AND meta_key = %s',
            $booking_id,
            $key
        ));
        if (!$rows) {
            // Only a legacy wp_postmeta row (or nothing) exists: write the new
            // value to the dedicated table so it wins over the read fallback.
            return self::add($booking_id, $key, $value) ? true : false;
        }
        $where = ['booking_id' => $booking_id, 'meta_key' => $key];
        $where_format = ['%d', '%s'];
        if ('' !== $prev_value) {
            $where['meta_value'] = maybe_serialize($prev_value);
            $where_format[] = '%s';
        }
        $updated = $wpdb->update(
            self::table(),
            ['meta_value' => maybe_serialize($value)],
            $where,
            ['%s'],
            $where_format
        );
        self::after_write($key);
        return false === $updated ? false : (int) $updated;
    }

    /**
     * Delete booking metadata (mirrors delete_post_meta()).
     *
     * Clears the dedicated row(s) AND the legacy wp_postmeta row(s): leaving
     * the legacy copy behind would resurrect the deleted value through the
     * read fallback.
     *
     * @return bool
     */
    public static function delete($booking_id, $key, $value = '') {
        $booking_id = (int) $booking_id;
        $key        = (string) $key;
        if ($booking_id <= 0 || '' === $key) {
            return false;
        }
        $deleted = false;
        if (self::ready()) {
            global $wpdb;
            $where = ['booking_id' => $booking_id, 'meta_key' => $key];
            $where_format = ['%d', '%s'];
            if ('' !== $value) {
                $where['meta_value'] = maybe_serialize($value);
                $where_format[] = '%s';
            }
            $deleted = false !== $wpdb->delete(self::table(), $where, $where_format);
        }
        $legacy = '' !== $value
            ? delete_post_meta($booking_id, $key, $value)
            : delete_post_meta($booking_id, $key);
        self::after_write($key);
        return $deleted || $legacy;
    }

    /**
     * Remove every metadata row of a booking from both stores.
     *
     * Used when the booking itself is deleted (privacy erasure, test-data
     * cleanup) so no orphan metadata outlives it and can leak into a booking
     * that later reuses the id.
     */
    public static function delete_all_for_booking($booking_id) {
        global $wpdb;
        $booking_id = (int) $booking_id;
        if ($booking_id <= 0) {
            return;
        }
        if (self::ready()) {
            $wpdb->delete(self::table(), ['booking_id' => $booking_id], ['%d']);
        }
        $placeholders = implode(',', array_fill(0, count(self::LEGACY_KEYS), '%s'));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ({$placeholders})",
            array_merge([$booking_id], self::LEGACY_KEYS)
        ));
    }

    /**
     * Remove metadata whose booking no longer exists.
     *
     * InnoDB can reuse ids after a restart (AUTO_INCREMENT is recalculated),
     * so meta left behind by deleted bookings could otherwise be inherited by
     * a brand-new booking with the same id.
     */
    public static function purge_orphans() {
        global $wpdb;
        if (self::ready()) {
            $wpdb->query(
                'DELETE x FROM ' . self::table() . " x
                 LEFT JOIN {$wpdb->prefix}tap_bookings b ON b.id = x.booking_id
                 WHERE b.id IS NULL"
            );
        }
        $placeholders = implode(',', array_fill(0, count(self::LEGACY_KEYS), '%s'));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->postmeta}
              WHERE meta_key IN ({$placeholders})
                AND post_id NOT IN (SELECT id FROM {$wpdb->prefix}tap_bookings)",
            self::LEGACY_KEYS
        ));
    }
}
