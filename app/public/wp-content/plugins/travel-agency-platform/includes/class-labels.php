<?php
defined('ABSPATH') || exit;

/**
 * Single source of truth for status labels shown to users.
 *
 * Source strings are Spanish; catalogs translate them. Every renderer (admin
 * tables, voucher, checkout, metaboxes, emails) must use these helpers so a
 * new status is added once instead of drifting across a dozen templates.
 */
class TAP_Labels {

    public static function booking_statuses() {
        return [
            'pending'   => __('Pendiente', 'travel-agency-platform'),
            'request'   => __('Solicitud', 'travel-agency-platform'),
            'confirmed' => __('Confirmada', 'travel-agency-platform'),
            'cancelled' => __('Cancelada', 'travel-agency-platform'),
            'completed' => __('Completada', 'travel-agency-platform'),
            'refunded'  => __('Reembolsada', 'travel-agency-platform'),
            'no_show'   => __('No show', 'travel-agency-platform'),
        ];
    }

    public static function booking_status($status) {
        $labels = self::booking_statuses();
        return $labels[(string) $status] ?? (string) $status;
    }

    public static function payment_statuses() {
        return [
            'pending'  => __('Pendiente', 'travel-agency-platform'),
            'paid'     => __('Pagada', 'travel-agency-platform'),
            'partial'  => __('Parcial', 'travel-agency-platform'),
            'refunded' => __('Reembolsada', 'travel-agency-platform'),
            'failed'   => __('Fallida', 'travel-agency-platform'),
        ];
    }

    public static function payment_status($status) {
        $labels = self::payment_statuses();
        return $labels[(string) $status] ?? (string) $status;
    }

    public static function invoice_statuses() {
        return [
            'draft'     => __('Borrador', 'travel-agency-platform'),
            'issued'    => __('Emitida', 'travel-agency-platform'),
            'paid'      => __('Pagada', 'travel-agency-platform'),
            'void'      => __('Anulada', 'travel-agency-platform'),
            'cancelled' => __('Cancelada', 'travel-agency-platform'),
            'refunded'  => __('Reembolsada', 'travel-agency-platform'),
        ];
    }

    public static function invoice_status($status) {
        $labels = self::invoice_statuses();
        return $labels[(string) $status] ?? (string) $status;
    }

    /** Status vocabularies shared by the admin tables. */
    public static function status_maps() {
        return [
            'affiliate' => [
                'pending'   => __('Pendiente', 'travel-agency-platform'),
                'active'    => __('Activo', 'travel-agency-platform'),
                'inactive'  => __('Inactivo', 'travel-agency-platform'),
                'suspended' => __('Suspendido', 'travel-agency-platform'),
                'rejected'  => __('Rechazado', 'travel-agency-platform'),
            ],
            'conversion' => [
                'pending'  => __('Pendiente', 'travel-agency-platform'),
                'approved' => __('Aprobada', 'travel-agency-platform'),
                'rejected' => __('Rechazada', 'travel-agency-platform'),
                'paid'     => __('Pagada', 'travel-agency-platform'),
            ],
            'payout' => [
                'pending'    => __('Pendiente', 'travel-agency-platform'),
                'processing' => __('En proceso', 'travel-agency-platform'),
                'completed'  => __('Completada', 'travel-agency-platform'),
                'cancelled'  => __('Cancelada', 'travel-agency-platform'),
                'failed'     => __('Fallida', 'travel-agency-platform'),
            ],
            'vehicle' => [
                'active'      => __('Activo', 'travel-agency-platform'),
                'inactive'    => __('Inactivo', 'travel-agency-platform'),
                'maintenance' => __('En mantenimiento', 'travel-agency-platform'),
                'suspended'   => __('Suspendido', 'travel-agency-platform'),
            ],
            'driver' => [
                'active'    => __('Activo', 'travel-agency-platform'),
                'available' => __('Disponible', 'travel-agency-platform'),
                'busy'      => __('Ocupado', 'travel-agency-platform'),
                'offline'   => __('Desconectado', 'travel-agency-platform'),
                'inactive'  => __('Inactivo', 'travel-agency-platform'),
                'suspended' => __('Suspendido', 'travel-agency-platform'),
            ],
            'trip' => [
                'scheduled'  => __('Programado', 'travel-agency-platform'),
                'boarding'   => __('Abordando', 'travel-agency-platform'),
                'in_transit' => __('En ruta', 'travel-agency-platform'),
                'completed'  => __('Completado', 'travel-agency-platform'),
                'cancelled'  => __('Cancelado', 'travel-agency-platform'),
            ],
            'subscription' => [
                'pending'   => __('Pendiente', 'travel-agency-platform'),
                'active'    => __('Activa', 'travel-agency-platform'),
                'expired'   => __('Expirada', 'travel-agency-platform'),
                'cancelled' => __('Cancelada', 'travel-agency-platform'),
            ],
        ];
    }

    /** Human label for a machine status; unknown values stay readable. */
    public static function status($group, $value) {
        $maps = self::status_maps();
        $labels = $maps[(string) $group] ?? [];
        $value = (string) $value;
        return $labels[$value] ?? ucfirst(str_replace('_', ' ', $value));
    }
}
