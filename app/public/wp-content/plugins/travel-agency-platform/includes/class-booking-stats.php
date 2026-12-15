<?php
defined('ABSPATH') || exit;

/**
 * Reporting queries for the back office dashboard: aggregate booking\n * counters, the monthly series, the status distribution and the breakdown by\n * service type. Read-only (wpdb get_results/get_var), with no lifecycle or\n * money logic, so they are kept out of TAP_Booking.
 */
class TAP_Booking_Stats {
    /**
     * Single source of truth for the "committed commission" SQL expression.
     * Every reporting view (Dashboard, Reports, Analytics, CSV export) must use
     * this so the numbers can never drift again: a commission is counted on
     * active bookings unless it was voided. It deliberately does NOT require
     * payment_status — the caller decides the paid/unpaid basis. All money
     * figures in get_booking_stats() now consistently use paid + not cancelled.
     *
     * @param string $alias Optional table alias prefix (e.g. 'b').
     */
    public static function commission_case($alias = '') {
        $p = $alias ? rtrim($alias, '.') . '.' : '';
        return "CASE WHEN {$p}commission_status <> 'void' THEN {$p}commission_amount ELSE 0 END";
    }

    /**
     * Single source of truth for the agency net of a booking:
     * total_amount - booking_fee - committed commission. Voided commissions do
     * not reduce the net, so revenue - fees - commission reconciles exactly.
     *
     * @param string $alias Optional table alias prefix (e.g. 'b').
     */
    public static function net_expr($alias = '') {
        $p = $alias ? rtrim($alias, '.') . '.' : '';
        return "({$p}total_amount - COALESCE({$p}refund_amount,0) - COALESCE({$p}insurance_premium,0))"
            . " - COALESCE({$p}booking_fee,0) - " . self::commission_case($alias);
    }

    /**
     * The ONE money basis for every report: actually paid and not
     * cancelled/refunded. Counters may keep all statuses; money may not.
     *
     * @param string $alias Optional table alias prefix (e.g. 'b').
     */
    public static function money_where($alias = '') {
        $p = $alias ? rtrim($alias, '.') . '.' : '';
        return "{$p}payment_status = 'paid' AND {$p}status NOT IN ('cancelled','refunded')";
    }

    /** Revenue net of refunds, so partial refunds stop overstating GMV. */
    public static function revenue_expr($alias = '') {
        $p = $alias ? rtrim($alias, '.') . '.' : '';
        return "({$p}total_amount - COALESCE({$p}refund_amount,0))";
    }

    public static function get_status_distribution() {
        global $wpdb;
        $table = $wpdb->prefix . 'tap_bookings';
        $rows = $wpdb->get_results("SELECT status, COUNT(*) as cnt FROM $table GROUP BY status");
        $out = ['pending' => 0, 'request' => 0, 'confirmed' => 0, 'completed' => 0, 'cancelled' => 0, 'refunded' => 0, 'no_show' => 0];
        foreach ($rows as $r) {
            if (isset($out[$r->status])) $out[$r->status] = (int) $r->cnt;
        }
        return $out;
    }

    public static function get_service_type_breakdown() {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT service_type, COUNT(*) as cnt, COALESCE(SUM(" . self::revenue_expr() . "), 0) as revenue
            FROM {$wpdb->prefix}tap_bookings
            WHERE " . self::money_where() . "
            GROUP BY service_type ORDER BY cnt DESC"
        );
        return $rows;
    }


    public static function get_monthly_series($months = 12) {
        global $wpdb;
        $table = $wpdb->prefix . 'tap_bookings';
        $rows = $wpdb->get_results(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') as month,
                    COUNT(*) as bookings,
                    COALESCE(SUM(CASE WHEN " . self::money_where() . " THEN " . self::revenue_expr() . " ELSE 0 END), 0) as revenue,
                    COALESCE(SUM(CASE WHEN " . self::money_where() . " THEN " . self::commission_case() . " ELSE 0 END), 0) as commission,
                    COALESCE(SUM(CASE WHEN status IN ('cancelled','refunded') THEN 1 ELSE 0 END), 0) as cancelled
            FROM $table
            GROUP BY month ORDER BY month ASC"
        );
        $by_month = [];
        foreach ($rows as $r) $by_month[$r->month] = $r;

        $labels = [];
        $bookings = [];
        $revenue = [];
        $commission = [];
        $cancelled = [];
        $ref = new DateTime('first day of this month');
        for ($i = $months - 1; $i >= 0; $i--) {
            $m = (clone $ref)->modify("-{$i} months")->format('Y-m');
            $labels[] = date_i18n('M Y', strtotime($m . '-01'));
            $row = $by_month[$m] ?? null;
            $bookings[] = $row ? (int) $row->bookings : 0;
            $revenue[] = $row ? (float) $row->revenue : 0;
            $commission[] = $row ? (float) $row->commission : 0;
            $cancelled[] = $row ? (int) $row->cancelled : 0;
        }

        return [
            'labels'     => $labels,
            'bookings'   => $bookings,
            'revenue'    => $revenue,
            'commission' => $commission,
            'cancelled'  => $cancelled,
        ];
    }


    public static function get_booking_stats($agency_id = null) {
        global $wpdb;
        $table = $wpdb->prefix . 'tap_bookings';
        $where = $agency_id ? $wpdb->prepare('WHERE agency_id = %d', $agency_id) : 'WHERE 1=1';

        // One pass instead of ten: status counters keep every status, while
        // all money figures share ONE basis (paid + not cancelled/refunded)
        // via conditional sums.
        $money_cond = "CASE WHEN payment_status = 'paid' AND status NOT IN ('cancelled', 'refunded') THEN %s ELSE 0 END";
        $row = $wpdb->get_row(
            "SELECT COUNT(*) total,
                    COALESCE(SUM(status = 'pending'), 0) pending,
                    COALESCE(SUM(status = 'request'), 0) request,
                    COALESCE(SUM(status = 'confirmed'), 0) confirmed,
                    COALESCE(SUM(status = 'completed'), 0) completed,
                    COALESCE(SUM(status = 'cancelled'), 0) cancelled,
                    COALESCE(SUM(" . sprintf($money_cond, self::revenue_expr()) . "), 0) revenue,
                    COALESCE(SUM(" . sprintf($money_cond, self::commission_case()) . "), 0) commission,
                    COALESCE(SUM(" . sprintf($money_cond, self::net_expr()) . "), 0) net,
                    COALESCE(SUM(" . sprintf($money_cond, 'booking_fee') . "), 0) fees
             FROM $table $where"
        );
        if (!$row) {
            return array_fill_keys(['total', 'pending', 'request', 'confirmed', 'completed', 'cancelled', 'revenue', 'commission', 'net', 'fees'], 0);
        }
        return [
            'total'      => (int) $row->total,
            'pending'    => (int) $row->pending,
            'request'    => (int) $row->request,
            'confirmed'  => (int) $row->confirmed,
            'completed'  => (int) $row->completed,
            'cancelled'  => (int) $row->cancelled,
            'revenue'    => (float) $row->revenue,
            'commission' => (float) $row->commission,
            'net'        => (float) $row->net,
            'fees'       => (float) $row->fees,
        ];
    }
}
