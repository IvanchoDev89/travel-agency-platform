<?php
/**
 * TAP_Launch_Check — read-only launch readiness diagnostics for admins.
 *
 * Does not change any data. Surfaces configuration that must be set on the
 * production server (domain, real emails, HTTPS, SMTP, env hardening) so a
 * launch never ships localhost links or developer addresses to customers.
 */
defined('ABSPATH') || exit;

class TAP_Launch_Check {

    /** Return the list of pending launch tasks. */
    public static function issues() {
        $issues = [];

        // PHP core advisories are the first launch blocker: no code fix exists.
        if (class_exists('TAP_Requirements') && !TAP_Requirements::is_php_patched()) {
            $fixed = TAP_Requirements::patched_for();
            if ('' === $fixed) { $fixed = TAP_Requirements::patched_list(); }
            $issues[] = [
                'label' => __('PHP con vulnerabilidades críticas', 'travel-agency-platform'),
                'detail' => sprintf(
                    /* translators: 1: PHP version, 2: advisories, 3: patched version */
                    __('PHP %1$s está afectado por %2$s (RCE sin autenticación en PHP-FPM). Actualiza a %3$s o posterior antes de publicar.', 'travel-agency-platform'),
                    PHP_VERSION,
                    TAP_Requirements::ADVISORIES,
                    $fixed
                ),
            ];
        }

        $home = (string) get_option('home');
        if (preg_match('#localhost|127\.0\.0\.1|\.local#i', $home)) {
            $issues[] = [
                'label' => __('URLs del sitio en localhost', 'travel-agency-platform'),
                'detail' => sprintf(__('siteurl/home = %s. Configura el dominio real en producción (wp option update home … / siteurl …).', 'travel-agency-platform'), $home),
            ];
        }

        $contact = (string) get_option('tap_privacy_contact', '');
        $admin = (string) get_option('admin_email');
        if (!is_email($contact)) {
            $issues[] = [
                'label' => __('Correo de contacto legal no configurado', 'travel-agency-platform'),
                'detail' => sprintf(__('El pie legal de los correos usa admin_email (%s). Configura tap_privacy_contact con una casilla real y monitorizada.', 'travel-agency-platform'), $admin),
            ];
        }
        if (preg_match('#\.local$#i', $admin)) {
            $issues[] = [
                'label' => __('Email de administrador de desarrollo', 'travel-agency-platform'),
                'detail' => sprintf(__('admin_email = %s (no entregable). Cámbialo en producción.', 'travel-agency-platform'), $admin),
            ];
        }

        if (!is_ssl()) {
            $issues[] = [
                'label' => __('Sitio sin HTTPS', 'travel-agency-platform'),
                'detail' => __('Activa SSL y fuerza HTTPS antes de publicar.', 'travel-agency-platform'),
            ];
        }

        if (!defined('TAP_SMTP_HOST') || !TAP_SMTP_HOST) {
            $issues[] = [
                'label' => __('SMTP no configurado', 'travel-agency-platform'),
                'detail' => __('Define TAP_SMTP_HOST/USER/PASS en wp-config.php; sin ello wp_mail() depende del mail() del host y los correos pueden caer en spam.', 'travel-agency-platform'),
            ];
        }

        if (!defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON) {
            $issues[] = [
                'label'  => __('WP-Cron sin cron real', 'travel-agency-platform'),
                'detail' => __('Define DISABLE_WP_CRON en wp-config.php y programa una tarea del hosting cada 5 minutos que ejecute wp-cron.php (necesario para hold sweep y recordatorios).', 'travel-agency-platform'),
            ];
        }

        if (class_exists('TAP_Security_Headers') && method_exists('TAP_Security_Headers', 'launch_issues')) {
            foreach (TAP_Security_Headers::launch_issues() as $issue) {
                $issues[] = $issue;
            }
        }

        if (defined('WP_ENVIRONMENT_TYPE') && 'local' === WP_ENVIRONMENT_TYPE) {
            $issues[] = [
                'label' => __('Entorno local', 'travel-agency-platform'),
                'detail' => __('WP_ENVIRONMENT_TYPE=local: las constantes de producción (DISALLOW_FILE_EDIT/MODS, FORCE_SSL_ADMIN) no están activas.', 'travel-agency-platform'),
            ];
        }

        // Payment gateways: enabled but not ready means checkout is dead.
        // is_ready() accounts for credentials coming from wp-config constants.
        $gateways = [];
        if (class_exists('TAP_Onvo') && TAP_Onvo::is_ready()) $gateways[] = 'Onvo Pay';
        if (class_exists('TAP_PayPal') && TAP_PayPal::is_ready()) $gateways[] = 'PayPal';
        if (!$gateways) {
            $issues[] = [
                'label' => __('Ninguna pasarela de pago lista', 'travel-agency-platform'),
                'detail' => __('Configura Onvo o PayPal con credenciales reales (opciones o constantes TAP_*/ONVO_*) antes de publicar.', 'travel-agency-platform'),
            ];
        }

        // Hacienda electronic invoicing has no bundled provider: an enabled
        // switch without an integration hook would silently do nothing.
        if (get_option('tap_hacienda_enabled', '0') === '1' && !has_filter('tap_invoice_submit_hacienda')) {
            $issues[] = [
                'label'  => __('Facturación electrónica Hacienda sin integración', 'travel-agency-platform'),
                'detail' => __('tap_hacienda_enabled=1 pero no hay ningún proveedor conectado al hook tap_invoice_submit_hacienda. Las facturas se emiten sin envío electrónico.', 'travel-agency-platform'),
            ];
        }

        // Secret fields must never contain URLs (seen in local fixtures).
        foreach (['tap_onvo_webhook_secret', 'tap_paypal_webhook_id'] as $secret) {
            $value = (string) get_option($secret, '');
            if ($value !== '' && preg_match('#^https?://#i', $value)) {
                $issues[] = [
                    'label' => sprintf(__('Secreto inválido en %s', 'travel-agency-platform'), $secret),
                    'detail' => __('El campo contiene una URL en lugar de una clave/ID secreto. Corrígelo antes de publicar.', 'travel-agency-platform'),
                ];
            }
        }

        // Orphan reconciliation is opt-in by design. Show its state without
        // changing it so an operator knows whether cleanup is enabled.
        if (get_option('tap_orphan_pruning', '0') !== '1') {
            global $wpdb;
            $orphans = (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->prefix}tap_invoices
                  WHERE booking_id NOT IN (SELECT id FROM {$wpdb->prefix}tap_bookings)"
            );
            $issues[] = [
                'label'  => __('Limpieza de huérfanos desactivada', 'travel-agency-platform'),
                'detail' => sprintf(/* translators: %d: filas huérfanas */ __('Hay %d facturas huérfanas. La limpieza automática está desactivada; revísala antes de migrar.', 'travel-agency-platform'), $orphans),
            ];
        }

        if (class_exists('TAP_Endpoint_Inventory')) {
            foreach (TAP_Endpoint_Inventory::issues() as $issue) {
                $issues[] = $issue;
            }
        }
        if (class_exists('TAP_Perf_Budget')) {
            foreach (TAP_Perf_Budget::issues() as $issue) {
                $issues[] = $issue;
            }
        }
        if (class_exists('TAP_Journey_Audit')) {
            foreach (TAP_Journey_Audit::issues() as $issue) {
                $issues[] = $issue;
            }
        }

        return $issues;
    }

    public static function init() {
        // The parent 'travel-platform' menu is registered at priority 30 in
        // TAP_Dashboard; registering earlier leaves an orphan hook (403).
        add_action('admin_menu', [__CLASS__, 'add_page'], 31);
    }

    public static function add_page() {
        add_submenu_page(
            'travel-platform',
            __('Launch Check', 'travel-agency-platform'),
            __('Launch Check', 'travel-agency-platform'),
            'manage_options',
            'tap-launch-check',
            [__CLASS__, 'render']
        );
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;
        $issues = self::issues();
        echo '<div class="wrap"><h1>' . esc_html__('Launch Check', 'travel-agency-platform') . '</h1>';
        if (!$issues) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Todo listo para producción.', 'travel-agency-platform') . '</p></div>';
        } else {
            echo '<div class="notice notice-warning"><p>' . esc_html(sprintf(
                /* translators: %d: number of pending tasks */
                _n('%d tarea pendiente antes del lanzamiento.', '%d tareas pendientes antes del lanzamiento.', count($issues), 'travel-agency-platform'),
                count($issues)
            )) . '</p></div>';
            echo '<table class="widefat striped tap-launch-table"><thead><tr><th>' . esc_html__('Revisión', 'travel-agency-platform') . '</th><th>' . esc_html__('Detalle', 'travel-agency-platform') . '</th><th>' . esc_html__('Estado', 'travel-agency-platform') . '</th></tr></thead><tbody>';
            foreach ($issues as $issue) {
                echo '<tr><td><strong>' . esc_html($issue['label']) . '</strong></td><td>' . esc_html($issue['detail'])
                    . '</td><td><span class="tap-launch-pill"><span class="tap-launch-dot" aria-hidden="true"></span>'
                    . esc_html__('Pendiente', 'travel-agency-platform') . '</span></td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }
}
