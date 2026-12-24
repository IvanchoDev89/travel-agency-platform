<?php
defined('ABSPATH') || exit;

/**
 * TAP_Admin_Tools - one-click maintenance actions for the platform admin.
 *
 * Every action is a small, idempotent callback behind a per-action nonce and
 * the `manage_options` capability. Results are shown as a one-shot notice on
 * the dashboard.
 */
class TAP_Admin_Tools {

    const NOTICE = 'tap_admin_tool_notice';
    const ACTION = 'tap_admin_tool';

    public static function init() {
        add_action('admin_post_' . self::ACTION, [__CLASS__, 'handle']);
    }

    /**
     * Available tools: machine name => label, description and callback.
     *
     * @return array<string,array{label:string,desc:string,run:callable}>
     */
    public static function actions() {
        return [
            'reconcile' => [
                'label' => __('Ejecutar conciliación', 'travel-agency-platform'),
                'desc'  => __('Revisa los invariantes de dinero, repara lo seguro y guarda el resultado.', 'travel-agency-platform'),
                'run'   => static function () {
                    $issues = TAP_Money_Ledger::run_reconciliation();
                    /* translators: %d: number of issues */
                    return sprintf(__('Conciliación ejecutada: %d incidencias.', 'travel-agency-platform'), count($issues));
                },
            ],
            'outbox' => [
                'label' => __('Procesar cola de eventos', 'travel-agency-platform'),
                'desc'  => __('Entrega ahora los eventos pendientes (hasta 50).', 'travel-agency-platform'),
                'run'   => static function () {
                    $res = TAP_Event_Outbox::process(50);
                    /* translators: %d: number of events */
                    return sprintf(__('Eventos procesados: %d.', 'travel-agency-platform'), (int) ($res['done'] ?? 0));
                },
            ],
            'quality' => [
                'label' => __('Recalcular calidad de agencias', 'travel-agency-platform'),
                'desc'  => __('Vuelve a calcular el score de todas las agencias.', 'travel-agency-platform'),
                'run'   => static function () {
                    $total = TAP_Agency_Quality::run_all();
                    /* translators: %d: number of agencies */
                    return sprintf(__('Agencias recalculadas: %d.', 'travel-agency-platform'), (int) $total);
                },
            ],
            'catalog' => [
                'label' => __('Limpiar caché del catálogo', 'travel-agency-platform'),
                'desc'  => __('Fuerza a releer listados y datos del catálogo en la próxima visita.', 'travel-agency-platform'),
                'run'   => static function () {
                    TAP_API::flush_catalog_cache();
                    return __('Caché del catálogo vaciada.', 'travel-agency-platform');
                },
            ],
        ];
    }

    /** Admin-post handler: nonce + capability + whitelisted tool. */
    public static function handle() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Acceso denegado.', 'travel-agency-platform'));
        }
        $key = isset($_POST['tool']) ? sanitize_key(wp_unslash($_POST['tool'])) : '';
        check_admin_referer(self::ACTION . '_' . $key);
        $actions = self::actions();
        if (!isset($actions[$key])) {
            wp_die(esc_html__('Herramienta desconocida.', 'travel-agency-platform'));
        }
        $message = call_user_func($actions[$key]['run']);
        set_transient(self::NOTICE, (string) $message, 60);
        wp_safe_redirect(admin_url('admin.php?page=travel-platform'));
        exit;
    }

    /** Dashboard card with one form per tool (POST + per-action nonce). */
    public static function render_panel() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $actions = self::actions();
        $notice  = get_transient(self::NOTICE);
        if (false !== $notice) {
            delete_transient(self::NOTICE);
        }
        ?>
        <div class="tap-dash-tools">
            <h2><?php esc_html_e('Control rápido', 'travel-agency-platform'); ?></h2>
            <?php if ($notice) : ?>
                <div class="notice notice-success inline"><p><?php echo esc_html($notice); ?></p></div>
            <?php endif; ?>
            <div class="tap-dash-tools-grid">
                <?php foreach ($actions as $key => $tool) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="tap-dash-tool">
                        <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                        <input type="hidden" name="tool" value="<?php echo esc_attr($key); ?>">
                        <?php wp_nonce_field(self::ACTION . '_' . $key); ?>
                        <button type="submit" class="button"><?php echo esc_html($tool['label']); ?></button>
                        <span class="tap-dash-tool-desc"><?php echo esc_html($tool['desc']); ?></span>
                    </form>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
}
