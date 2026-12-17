<?php
/**
 * TAP_Front_Dash_Exports — agency CSV export builders and download handlers.
 *
 * Extracted from TAP_Front_Dash; public delegates stay on the dashboard class
 * because admin-post hooks and tests call them there.
 */
defined('ABSPATH') || exit;

class TAP_Front_Dash_Exports {

    public static function export_bookings_csv($agency_id) {
        global $wpdb;
        $agency_id = (int) $agency_id;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_bookings WHERE agency_id = %d ORDER BY created_at DESC",
            $agency_id
        ));
        $fh = fopen('php://temp', 'r+');
        if (class_exists('TAP_Csv')) {
            TAP_Csv::row($fh, ['codigo', 'servicio', 'check_in', 'check_out', 'adultos', 'ninos', 'total', 'pago', 'estado', 'creado']);
        } else {
            fputcsv($fh, ['codigo', 'servicio', 'check_in', 'check_out', 'adultos', 'ninos', 'total', 'pago', 'estado', 'creado']);
        }
        foreach ((array) $rows as $r) {
            $title = get_the_title((int) $r->service_id);
            $fields = [
                $r->booking_code,
                $title,
                $r->check_in,
                $r->check_out,
                (int) $r->adults,
                (int) $r->children,
                $r->total_amount,
                $r->payment_status,
                $r->status,
                $r->created_at,
            ];
            if (class_exists('TAP_Csv')) {
                TAP_Csv::row($fh, $fields);
            } else {
                fputcsv($fh, $fields);
            }
        }
        rewind($fh);
        $out = stream_get_contents($fh);
        fclose($fh);
        return (string) $out;
    }

    public static function bookings_csv_download() {
        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url(home_url('/mi-cuenta/')));
            exit;
        }
        $user_agency = (int) TAP_Booking::get_agency_for_user(get_current_user_id());
        $agency_id   = isset($_GET['agency']) ? (int) $_GET['agency'] : 0;
        $nonce       = sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? ''));
        if (!$user_agency || $agency_id !== $user_agency || !wp_verify_nonce($nonce, 'tap_export_bookings_' . get_current_user_id())) {
            wp_die(__('Acceso denegado.', 'travel-agency-platform'), '', ['response' => 403]);
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="tap-bookings-' . (int) $agency_id . '.csv"');
        echo self::export_bookings_csv($agency_id);
        exit;
    }

    public static function export_finances_csv($agency_id) {
        global $wpdb;
        $agency_id = (int) $agency_id;
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}tap_commission_payments WHERE agency_id = %d ORDER BY created_at DESC",
            $agency_id
        ));
        $fh = fopen('php://temp', 'r+');
        if (class_exists('TAP_Csv')) {
            TAP_Csv::row($fh, ['id', 'monto', 'metodo', 'origen', 'nota', 'estado', 'fecha']);
        } else {
            fputcsv($fh, ['id', 'monto', 'metodo', 'origen', 'nota', 'estado', 'fecha']);
        }
        foreach ((array) $history as $h) {
            $fields = [
                (int) $h->id,
                $h->amount,
                $h->method,
                ('agency' === ($h->source ?? 'admin')) ? 'Solicitud agencia' : 'Admin',
                $h->note,
                $h->status,
                $h->created_at,
            ];
            if (class_exists('TAP_Csv')) {
                TAP_Csv::row($fh, $fields);
            } else {
                fputcsv($fh, $fields);
            }
        }
        rewind($fh);
        $out = stream_get_contents($fh);
        fclose($fh);
        return (string) $out;
    }

    public static function finances_csv_download() {
        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url(home_url('/mi-cuenta/')));
            exit;
        }
        $user_agency = (int) TAP_Booking::get_agency_for_user(get_current_user_id());
        $agency_id   = isset($_GET['agency']) ? (int) $_GET['agency'] : 0;
        $nonce       = sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? ''));
        if (!$user_agency || $agency_id !== $user_agency || !wp_verify_nonce($nonce, 'tap_export_finances_' . get_current_user_id())) {
            wp_die(__('Acceso denegado.', 'travel-agency-platform'), '', ['response' => 403]);
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="tap-finances-' . (int) $agency_id . '.csv"');
        echo self::export_finances_csv($agency_id);
        exit;
    }
}
