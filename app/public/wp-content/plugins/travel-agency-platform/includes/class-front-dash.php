<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.Security.NonceVerification
// phpcs:disable WordPress.Security.EscapeOutput
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders
// phpcs:disable WordPress.WP.EnqueuedResources
/**
 * TAP_Front_Dash — Frontend role-based dashboard system.
 *
 * Provides a unified /mi-cuenta/ hub with:
 *  - Sidebar navigation scoped to the current user's role
 *  - Client dashboard: overview stats, recent bookings, favorites, reviews
 *  - Agency dashboard: wraps the existing agency_panel with a sidebar
 *  - Security: nonce verification on all mutations, capability checks, data sanitization
 *
 * @package TravelAgencyPlatform
 * @since 1.5.0
 */
defined('ABSPATH') || exit;

class TAP_Front_Dash {

    /* ── bootstrap ─────────────────────────────────────────────────── */

    public static function init() {
        add_shortcode('tap_front_dash', [__CLASS__, 'render']);

        // AJAX handlers (client actions)
        add_action('wp_ajax_tap_dash_cancel_booking', ['TAP_Ajax_Dash', 'ajax_cancel_booking']);
        add_action('wp_ajax_tap_dash_toggle_favorite', ['TAP_Ajax_Dash', 'ajax_toggle_favorite']);
        add_action('wp_ajax_tap_dash_client_profile_save', ['TAP_Ajax_Dash', 'ajax_client_profile_save']);
        add_action('wp_ajax_tap_social_profile_save', ['TAP_Ajax_Dash', 'ajax_social_profile_save']);
        add_action('wp_ajax_tap_follow_toggle', ['TAP_Ajax_Dash', 'ajax_follow_toggle']);
        add_action('wp_ajax_tap_recommend_service', ['TAP_Community', 'ajax_recommend_service']);
        add_action('wp_ajax_tap_social_avatar_upload', ['TAP_Ajax_Dash', 'ajax_social_avatar_upload']);
        add_action('wp_ajax_tap_social_avatar_remove', ['TAP_Ajax_Dash', 'ajax_social_avatar_remove']);
        add_action('wp_ajax_tap_block_toggle', ['TAP_Ajax_Dash', 'ajax_block_toggle']);
        add_action('wp_ajax_tap_report_profile', ['TAP_Ajax_Dash', 'ajax_report_profile']);
        add_action('wp_ajax_tap_dash_delete_review', ['TAP_Ajax_Dash', 'ajax_delete_review']);
        add_action('admin_post_tap_agency_review_reply', [__CLASS__, 'handle_review_reply']);

        // AJAX handlers (agency back-office, Fase 16)
        add_action('wp_ajax_tap_dash_agency_booking', ['TAP_Ajax_Dash', 'ajax_agency_booking']);
        add_action('wp_ajax_tap_dash_agency_profile_save', ['TAP_Ajax_Dash', 'ajax_agency_profile_save']);
        add_action('wp_ajax_tap_dash_agency_bulk_booking', ['TAP_Ajax_Dash', 'ajax_agency_bulk_booking']);
        add_action('wp_ajax_tap_dash_chat_thread', ['TAP_Ajax_Dash', 'ajax_chat_thread']);
        add_action('wp_ajax_tap_dash_chat_send', ['TAP_Ajax_Dash', 'ajax_chat_send']);
        add_action('wp_ajax_tap_dash_client_chat_thread', ['TAP_Ajax_Dash', 'ajax_client_chat_thread']);
        add_action('wp_ajax_tap_dash_client_chat_send', ['TAP_Ajax_Dash', 'ajax_client_chat_send']);
        add_action('wp_ajax_tap_calendar_download', ['TAP_Ajax_Dash', 'ajax_calendar_download']);
        add_action('wp_ajax_nopriv_tap_calendar_download', ['TAP_Ajax_Dash', 'ajax_calendar_download']);
        add_action('wp_ajax_tap_dash_chat_unread', ['TAP_Ajax_Dash', 'ajax_chat_unread']);
        add_action('wp_ajax_tap_dash_team_add', ['TAP_Ajax_Dash', 'ajax_team_add']);
        add_action('wp_ajax_tap_dash_team_remove', ['TAP_Ajax_Dash', 'ajax_team_remove']);
        add_action('wp_ajax_tap_dash_global_search', ['TAP_Ajax_Dash', 'ajax_global_search']);

        // 301 redirect legacy /dashboard/ page to the unified /mi-cuenta/ back-office
        add_action('template_redirect', [__CLASS__, 'dashboard_redirect']);
        add_action('admin_init', [__CLASS__, 'restrict_agency_admin_access']);
        add_filter('show_admin_bar', [__CLASS__, 'maybe_hide_admin_bar']);
        add_filter('login_redirect', [__CLASS__, 'login_redirect'], 10, 3);

        // Enqueue dashboard CSS on front-end dashboard pages
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_assets'], 20);
    }

    /* ── legacy dashboard redirect ────────────────────────────── */

    public static function dashboard_redirect() {
        if (is_admin() || empty($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'GET') {
            return;
        }
        $legacy = [
            'dashboard'   => home_url('/mi-cuenta/'),
            'my-bookings' => add_query_arg('seccion', 'bookings', home_url('/mi-cuenta/')),
            'favorites'   => add_query_arg('seccion', 'favorites', home_url('/mi-cuenta/')),
        ];
        foreach ($legacy as $slug => $target) {
            if (is_page($slug)) {
                wp_safe_redirect($target, 301);
                exit;
            }
        }
    }

    /**
     * Keep agency users out of wp-admin: everything they need lives in the
     * front-end panel (/mi-cuenta/). AJAX and REST requests are exempt so the
     * uploader, chat and bulk actions keep working.
     */
    public static function restrict_agency_admin_access() {
        if (wp_doing_ajax()) return;
        if (defined('REST_REQUEST') && REST_REQUEST) return;
        if (!is_user_logged_in()) return;
        $user = wp_get_current_user();
        $roles = (array) $user->roles;
        $is_agency = in_array('tap_agency_admin', $roles, true) || in_array('tap_agency_employee', $roles, true);
        if (!$is_agency) return;
        if (current_user_can('manage_options')) return; // platform admins keep access

        // Allow admin-post.php (CSV exports, etc.) to run, then redirect.
        $script = isset($_SERVER['SCRIPT_NAME']) ? basename(sanitize_text_field(wp_unslash($_SERVER['SCRIPT_NAME']))) : '';
        if (in_array($script, ['admin-post.php', 'admin-ajax.php'], true)) return;

        wp_safe_redirect(home_url('/mi-cuenta/'));
        exit;
    }

    /**
     * Send travellers and agency staff to the front-end panel right after
     * logging in. Without this, wp-login.php sends every user who cannot
     * edit posts to wp-admin/profile.php. Administrators keep the default
     * destination; an explicit redirect_to is respected unless it points to
     * wp-admin for a non-administrator.
     *
     * @param string         $redirect_to           Redirect destination.
     * @param string         $requested_redirect_to Requested redirect destination.
     * @param WP_User|mixed $user                  Logged-in user.
     * @return string
     */
    public static function login_redirect($redirect_to, $requested_redirect_to, $user) {
        if (!$user instanceof WP_User) {
            return $redirect_to;
        }
        if (user_can($user, 'manage_options')) {
            return $redirect_to;
        }

        $panel = home_url('/mi-cuenta/');
        $requested = (string) $requested_redirect_to;

        if ('' === $requested) {
            return $panel;
        }

        // Non-administrators never land inside wp-admin after logging in.
        if (preg_match('#(^|/)wp-admin(/|$)#', $requested)) {
            return $panel;
        }

        return $redirect_to;
    }

    public static function maybe_hide_admin_bar($show) {
        if (!is_user_logged_in()) return $show;
        // Administrators keep the WordPress toolbar; agency staff and
        // travellers use the front-end dashboard and never need it.
        if (current_user_can('manage_options')) return $show;
        $user = wp_get_current_user();
        $roles = (array) $user->roles;
        foreach (['tap_agency_admin', 'tap_agency_employee', 'tap_client', 'subscriber'] as $role) {
            if (in_array($role, $roles, true)) {
                return false;
            }
        }
        return $show;
    }

    /* ── assets ────────────────────────────────────────────────────── */

    public static function enqueue_assets() {
        // Enqueue on singular pages or when the dashboard shortcode is present
        $should_load = false;
        if (is_singular()) {
            $post = get_queried_object();
            if ($post && !empty($post->post_content) && has_shortcode($post->post_content, 'tap_front_dash')) {
                $should_load = true;
            }
        }
        // Also load when navigating dashboard sections (the query arg is set)
        if (!empty($_GET['seccion']) && is_user_logged_in()) {
            $should_load = true;
        }
        if (!$should_load) {
            return;
        }
        // The agency profile renders the digital contract signing form.
        $dash_css_file = TAP_PLUGIN_DIR . 'assets/css/dashboard.css';
        $legal_css_file = TAP_PLUGIN_DIR . 'assets/css/legal.css';
        $dash_js_file = TAP_PLUGIN_DIR . 'assets/js/dashboard.js';
        $dash_css_ver = TAP_VERSION . '.' . (file_exists($dash_css_file) ? (string) filemtime($dash_css_file) : '0');
        $legal_css_ver = TAP_VERSION . '.' . (file_exists($legal_css_file) ? (string) filemtime($legal_css_file) : '0');
        $dash_js_ver = TAP_VERSION . '.' . (file_exists($dash_js_file) ? (string) filemtime($dash_js_file) : '0');
        wp_enqueue_style('tap-legal', TAP_PLUGIN_URL . 'assets/css/legal.css', ['tap-tokens'], $legal_css_ver);
        wp_enqueue_style(
            'tap-dashboard',
            TAP_PLUGIN_URL . 'assets/css/dashboard.css',
            ['tap-public'],
            $dash_css_ver
        );
        wp_enqueue_script(
            'tap-dashboard',
            TAP_PLUGIN_URL . 'assets/js/dashboard.js',
            ['jquery'],
            $dash_js_ver,
            true
        );
        wp_localize_script('tap-dashboard', 'tapDash', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('tap_front_dash_nonce'),
            'i18n'     => [
                'confirm_cancel' => __('¿Estás seguro de cancelar esta reserva?', 'travel-agency-platform'),
                'confirm_delete' => __('¿Eliminar esta reseña?', 'travel-agency-platform'),
                'confirm_op'     => __('¿Realizar esta operación sobre la reserva?', 'travel-agency-platform'),
                'cancel_reason'  => __('Motivo de cancelación (opcional):', 'travel-agency-platform'),
                'no_messages'    => __('Aún no hay mensajes en esta conversación.', 'travel-agency-platform'),
                'error'          => __('Ocurrió un error. Intenta de nuevo.', 'travel-agency-platform'),
                'saved'          => __('Guardado', 'travel-agency-platform'),
                'saving'         => __('Guardando...', 'travel-agency-platform'),
                'confirm_team_remove' => __('¿Quitar a este usuario del equipo?', 'travel-agency-platform'),
                'confirm_title'  => __('Confirma la acción', 'travel-agency-platform'),
                'prompt_title'   => __('Indica los datos', 'travel-agency-platform'),
                'confirm_yes'    => __('Confirmar', 'travel-agency-platform'),
                'confirm_no'     => __('Cancelar', 'travel-agency-platform'),
                'reject_reason'  => __('Motivo del rechazo (se envía al viajero):', 'travel-agency-platform'),
                'offline_receipt'=> __('Comprobante de la liquidación offline (obligatorio):', 'travel-agency-platform'),
                'bulk_title'     => __('Aplicar acción masiva', 'travel-agency-platform'),
                'search_placeholder' => __('Buscar secciones, reservas o listados…', 'travel-agency-platform'),
                'search_hint'        => __('Esc para cerrar · ↑ ↓ para navegar · Enter para abrir', 'travel-agency-platform'),
                'search_empty'       => __('Sin resultados', 'travel-agency-platform'),
                'kind_section'       => __('Sección', 'travel-agency-platform'),
                'kind_booking'       => __('Reserva', 'travel-agency-platform'),
                'kind_row'           => __('Fila', 'travel-agency-platform'),
                'search_aria'        => __('Buscar en el panel', 'travel-agency-platform'),
                'op_confirmed'       => __('Confirmada', 'travel-agency-platform'),
                'op_completed'       => __('Completada', 'travel-agency-platform'),
                'op_cancelled'       => __('Cancelada', 'travel-agency-platform'),
                'op_rejected'        => __('Rechazada', 'travel-agency-platform'),
                'op_noshow'          => __('No show', 'travel-agency-platform'),
                'op_paid'            => __('Pagada', 'travel-agency-platform'),
            ],
        ]);
    }

    /* ── main render ───────────────────────────────────────────────── */

    public static function render($atts) {
        if (!is_user_logged_in()) {
            return self::render_login_prompt();
        }

        $user  = wp_get_current_user();
        $roles = (array) $user->roles;
        // Canonical role for routing/nav: agency roles win over the user's
        // original role (team members keep e.g. tap_client plus the employee
        // role added by team_add).
        $role = 'subscriber';
        if (in_array('tap_agency_admin', $roles, true)) {
            $role = 'tap_agency_admin';
        } elseif (in_array('tap_agency_employee', $roles, true)) {
            $role = 'tap_agency_employee';
        } elseif (in_array('tap_client', $roles, true)) {
            $role = 'tap_client';
        } elseif (current($roles)) {
            $role = current($roles);
        }

        // Determine active section from query var
        $section = sanitize_key(wp_unslash($_GET['seccion'] ?? 'overview'));

        // Route by role
        if (in_array('tap_agency_admin', $roles, true) || in_array('tap_agency_employee', $roles, true)) {
            return self::render_agency_dash($user, $role, $section);
        }

        if (current_user_can('manage_options')) {
            return self::render_admin_redirect();
        }

        return TAP_Front_Dash_Client::render_client_dash($user, $section);
    }

    /** Real notification items for an agency, derived from existing data. */
    private static function agency_notifications($user) {
        global $wpdb;
        $agency = (int) TAP_Booking::get_agency_for_user($user->ID);
        if (!$agency) { return []; }
        $base = home_url('/mi-cuenta/');
        $items = [];

        $pending = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}tap_bookings WHERE agency_id = %d AND status IN ('request','pending')", $agency
        ));
        if ($pending) {
            $items[] = [
                'count' => $pending,
                'text'  => sprintf(/* translators: %d: número de reservas */ __('Tienes %d reservas por atender (solicitudes y pendientes).', 'travel-agency-platform'), $pending),
                'url'   => add_query_arg(['seccion' => 'bo-operations', 'bo_status' => 'all'], $base),
            ];
        }
        $unread = (int) TAP_Chat::unread_total_for_agency($agency);
        if ($unread) {
            $items[] = [
                'count' => $unread,
                'text'  => sprintf(/* translators: %d: número de mensajes */ __('Tienes %d mensajes sin leer.', 'travel-agency-platform'), $unread),
                'url'   => add_query_arg('seccion', 'bo-operations', $base),
            ];
        }
        if (class_exists('TAP_Disputes')) {
            $open = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'tap_disputes WHERE agency_id = %d AND status = %s',
                $agency, TAP_Disputes::OPEN
            ));
            if ($open) {
                $items[] = [
                    'count' => $open,
                    'text'  => sprintf(/* translators: %d: número de disputas */ __('Tienes %d disputas abiertas.', 'travel-agency-platform'), $open),
                    'url'   => add_query_arg('seccion', 'bo-disputas', $base),
                ];
            }
        }
        $failed = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT b.id) FROM {$wpdb->prefix}tap_bookings b
              LEFT JOIN {$wpdb->prefix}tap_booking_meta bm ON bm.booking_id = b.id AND bm.meta_key = '_tap_refund_error'
              LEFT JOIN {$wpdb->postmeta} m ON m.post_id = b.id AND m.meta_key = '_tap_refund_error'
             WHERE b.agency_id = %d AND COALESCE(bm.meta_value, m.meta_value, '') <> ''", $agency
        ));
        if ($failed) {
            $items[] = [
                'count' => $failed,
                'text'  => sprintf(/* translators: %d: número de reembolsos */ __('Hay %d reembolsos que requieren atención.', 'travel-agency-platform'), $failed),
                'url'   => add_query_arg('seccion', 'bo-finances', $base),
            ];
        }
        if (class_exists('TAP_Subscriptions')) {
            $current = TAP_Subscriptions::current_subscription($agency);
            if ($current && 'pending' === $current->status) {
                $items[] = [
                    'count' => 1,
                    'text'  => __('Tu suscripción está pendiente de pago.', 'travel-agency-platform'),
                    'url'   => home_url('/planes/'),
                ];
            }
        }
        return $items;
    }

    /* ── login prompt ──────────────────────────────────────────────── */

    private static function render_login_prompt() {
        ob_start(); ?>
        <div class="tap-dash-login">
            <div class="tap-dash-login-card">
                <div class="tap-dash-login-icon">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </div>
                <h2><?php esc_html_e('Inicia sesión para acceder a tu panel', 'travel-agency-platform'); ?></h2>
                <p><?php esc_html_e('Gestiona tus reservas, favoritos y perfil desde un solo lugar.', 'travel-agency-platform'); ?></p>
                <a href="<?php echo esc_url(wp_login_url(home_url('/mi-cuenta/'))); ?>" class="tap-btn tap-btn-primary tap-btn-lg">
                    <?php esc_html_e('Iniciar sesión', 'travel-agency-platform'); ?>
                </a>
                <p class="tap-dash-login-register">
                    <?php
                    printf(
                        /* translators: %s: enlace de registro */
                        esc_html__('¿No tienes cuenta? %s', 'travel-agency-platform'),
                        '<a href="' . esc_url(home_url('/register/')) . '">' . esc_html__('Regístrate', 'travel-agency-platform') . '</a>'
                    );
                    ?>
                </p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /* ── admin redirect ────────────────────────────────────────────── */

    private static function render_admin_redirect() {
        ob_start();
        ?>
        <div class="tap-dash-admin-hint">
            <div class="tap-dash-login-card">
                <div class="tap-dash-login-icon">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15v2m-6 4h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2zm10-10V7a4 4 0 0 0-8 0v4h8z"/></svg>
                </div>
                <h2><?php esc_html_e('Panel de administración', 'travel-agency-platform'); ?></h2>
                <p><?php esc_html_e('Como administrador, gestiona la plataforma desde el panel de WordPress.', 'travel-agency-platform'); ?></p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=travel-platform')); ?>" class="tap-btn tap-btn-primary tap-btn-lg">
                    <?php esc_html_e('Ir al panel admin', 'travel-agency-platform'); ?>
                </a>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }


    /* ==================================================================
     *  AGENCY DASHBOARD
     * ================================================================== */

    private static function render_agency_dash($user, $role, $section) {
        // Agency-role users must resolve to an agency (owner or staff meta);
        // unmapped employees get a friendly dead-end instead of scattered errors.
        if (!TAP_Booking::get_agency_for_user($user->ID)) {
            $user_roles  = (array) $user->roles;
            $is_employee = in_array('tap_agency_employee', $user_roles, true) && !in_array('tap_agency_admin', $user_roles, true);
            $message = $is_employee
                ? __('Tu cuenta de empleado aún no está vinculada a una agencia. Pide al administrador que te agregue desde la sección Equipo de su panel.', 'travel-agency-platform')
                : __('Tu cuenta aún no está vinculada a una agencia. Si registraste una agencia, pide al administrador que confirme la vinculación; si aún no la creaste, puedes registrarla de nuevo.', 'travel-agency-platform');
            ob_start();
            ?>
            <div class="tap-dash tap-dash-agency">
                <div class="tap-dash-login-card tap-login-card-centered">
                    <h2><?php esc_html_e('Cuenta sin agencia vinculada', 'travel-agency-platform'); ?></h2>
                    <p><?php echo esc_html($message); ?></p>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }

        // Agency admin/employee get the existing panel wrapped in a sidebar
        $sections = class_exists('TAP_Dashboard_Nav') ? TAP_Dashboard_Nav::agency($section, $user->ID, $role) : self::agency_nav($role, $section);

        ob_start();
        ?>
        <div class="tap-dash tap-dash-agency" id="tap-dash-content">
            <?php self::render_sidebar($user, $sections, $section); ?>
            <main class="tap-dash-main">
                <h1 class="screen-reader-text"><?php esc_html_e('Panel de agencia', 'travel-agency-platform'); ?></h1>
                <?php
                $ctx_agency = (int) TAP_Booking::get_agency_for_user($user->ID);
                $ctx_post   = $ctx_agency ? get_post($ctx_agency) : null;
                $ctx_plan   = ($ctx_agency && class_exists('TAP_Subscriptions')) ? TAP_Subscriptions::active_plan($ctx_agency) : null;
                $ctx_status = $ctx_agency ? TAP_Approval::status($ctx_agency) : '';
                ?>
                <div class="tap-agency-context-bar">
                    <div class="tap-agency-context-id">
                        <strong><?php echo esc_html($ctx_post ? $ctx_post->post_title : __('Tu agencia', 'travel-agency-platform')); ?></strong>
                        <?php if ($ctx_plan && !empty($ctx_plan->name)): ?>
                            <span class="tap-context-chip"><?php echo esc_html($ctx_plan->name); ?></span>
                        <?php endif; ?>
                        <?php if ('' !== $ctx_status): ?>
                            <span class="tap-context-chip tap-context-chip-<?php echo esc_attr(sanitize_key($ctx_status)); ?>">
                                <?php
                                $ctx_labels = [
                                    'approved' => __('Aprobada', 'travel-agency-platform'),
                                    'pending'  => __('Aprobación en revisión', 'travel-agency-platform'),
                                    'rejected' => __('No aprobada', 'travel-agency-platform'),
                                ];
                                echo esc_html($ctx_labels[$ctx_status] ?? $ctx_status);
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php echo TAP_Dashboard_UI::notification_center(self::agency_notifications($user)); ?>
                </div>
                <?php
                // Approval status banner (C20): same notice the legacy panel
                // shows, on every section. Without it a freshly registered
                // agency has no idea /mi-cuenta/ is still waiting on review.
                $tap_ap_agency = (int) TAP_Booking::get_agency_for_user($user->ID);
                if ($tap_ap_agency && !current_user_can('manage_options')) {
                    $tap_ap_status = TAP_Approval::status($tap_ap_agency);
                    if ('pending' === $tap_ap_status) {
                        ?>
                        <div class="tap-notice"><span class="tap-notice-icon" aria-hidden="true">⚠</span><span><strong><?php esc_html_e('Tu agencia está en revisión', 'travel-agency-platform'); ?>.</strong> <?php esc_html_e('Puedes preparar tus listados, pero serán visibles para los viajeros solo cuando el administrador apruebe tu agencia.', 'travel-agency-platform'); ?></span></div>
                        <?php
                    } elseif ('rejected' === $tap_ap_status) {
                        ?>
                        <?php $tap_reject_reason = (string) get_post_meta($tap_ap_agency, 'tap_kyc_rejection_reason', true); ?>
                        <div class="tap-notice tap-notice-error"><span class="tap-notice-icon" aria-hidden="true">⚠</span><span><strong><?php esc_html_e('Tu agencia no fue aprobada', 'travel-agency-platform'); ?>.</strong>
                            <?php if ('' !== $tap_reject_reason): ?>
                                <?php echo esc_html(sprintf(__('Motivo: %s', 'travel-agency-platform'), $tap_reject_reason)); ?>
                                <?php esc_html_e('Corrige los documentos en tu perfil y vuelve a enviarlos para nueva revisión.', 'travel-agency-platform'); ?>
                            <?php else: ?>
                                <?php esc_html_e('Contacta a soporte para corregir tus datos y volver a solicitar la revisión.', 'travel-agency-platform'); ?>
                            <?php endif; ?>
                            <a class="tap-btn tap-btn-sm tap-btn-spaced" href="<?php echo esc_url(add_query_arg('seccion', 'bo-profile', home_url('/mi-cuenta/'))); ?>"><?php esc_html_e('Ir al perfil', 'travel-agency-platform'); ?></a>
                        </span></div>
                        <?php
                    }
                }
                // Back-office section routing (Fase 16)
                switch ($section) {
                    case 'bo-operations':
                        echo TAP_Front_Dash_Agency::agency_operations($user);
                        break;
                    case 'bo-calendar':
                        echo TAP_Front_Dash_Agency::agency_calendar($user);
                        break;
                    case 'bo-invoices':
                        echo TAP_Front_Dash_Agency::agency_invoices($user);
                        break;
                    case 'bo-reviews':
                        echo TAP_Front_Dash_Agency::agency_reviews($user);
                        break;
                    case 'bo-finances':
                        echo TAP_Front_Dash_Agency::agency_finances($user);
                        break;
                    case 'bo-analytics':
                        echo TAP_Front_Dash_Agency::agency_analytics($user);
                        break;
                    case 'bo-audit':
                        echo TAP_Front_Dash_Agency::agency_audit($user);
                        break;
                    case 'bo-disputas':
                        echo TAP_Front_Dash_Agency::agency_disputes($user);
                        break;
                    case 'bo-listings':
                        echo TAP_Listing_Editor::agency_manage([]);
                        break;
                    case 'bo-profile':
                        echo TAP_Front_Dash_Agency::agency_profile($user);
                        break;
                    case 'bo-promos':
                        echo TAP_Front_Dash_Agency::agency_promos($user);
                        break;
                    case 'bo-referrals':
                        echo TAP_Front_Dash_Agency::agency_referrals($user);
                        break;
                    case 'loyalty':
                        echo TAP_Front_Dash_Agency::agency_personal_loyalty($user);
                        break;
                    case 'bo-team':
                        echo TAP_Front_Dash_Agency::agency_team($user);
                        break;
                    default:
                        echo TAP_Front_Dash_Agency::agency_overview($user);
                }
                ?>
            </main>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Prime post caches.
     *
     * @internal Prime post caches so get_the_title()/get_post() inside a loop
     *           does not query per row. Shared with TAP_Front_Dash_Client.
     */
    public static function prime_titles($ids) {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
        if ($ids) {
            _prime_post_caches($ids, false, false);
        }
    }

    /* ── agency back-office delegates (implementation in TAP_Front_Dash_Agency) ── */

    public static function audit_action_label($code) {
        return TAP_Front_Dash_Agency::audit_action_label($code);
    }

    public static function agency_invoices($user) {
        return TAP_Front_Dash_Agency::agency_invoices($user);
    }

    public static function agency_reviews($user) {
        return TAP_Front_Dash_Agency::agency_reviews($user);
    }

    public static function handle_review_reply() {
        return TAP_Front_Dash_Agency::handle_review_reply();
    }

    public static function agency_calendar($user) {
        return TAP_Front_Dash_Agency::agency_calendar($user);
    }

    public static function mark_onboarding_tour_seen() {
        return TAP_Front_Dash_Agency::mark_onboarding_tour_seen();
    }

    private static function is_employee_only($user) {
        return TAP_Front_Dash_Agency::is_employee_only($user);
    }

    private static function agency_nav($role, $active) {
        $base = home_url('/mi-cuenta/');
        $agency = (int) TAP_Booking::get_agency_for_user(get_current_user_id());
        $unread = $agency ? TAP_Chat::unread_total_for_agency($agency) : 0;
        $new_bookings = 0;
        if ($agency) {
            global $wpdb;
            $new_bookings = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}tap_bookings WHERE agency_id = %d AND status IN ('request','pending')",
                $agency
            ));
        }
        $is_team_admin = ('tap_agency_employee' !== $role);
        $nav = [
            ['key' => 'overview', 'label' => __('Resumen', 'travel-agency-platform'), 'icon' => 'home', 'url' => $base],
            ['key' => 'bo-operations', 'label' => __('Operaciones', 'travel-agency-platform'), 'icon' => 'clipboard', 'url' => add_query_arg('seccion', 'bo-operations', $base), 'badge' => ($unread + $new_bookings)],
            ['key' => 'bo-calendar', 'label' => __('Calendario', 'travel-agency-platform'), 'icon' => 'calendar', 'url' => add_query_arg('seccion', 'bo-calendar', $base)],
        ];
        // Finanzas y Equipo son solo del administrador de la agencia;
        // los empleados ven Resumen, Operaciones y Listados.
        if ($is_team_admin) {
            $nav[] = ['key' => 'bo-finances', 'label' => __('Finanzas', 'travel-agency-platform'), 'icon' => 'wallet', 'url' => add_query_arg('seccion', 'bo-finances', $base)];
            $nav[] = ['key' => 'bo-invoices', 'label' => __('Facturas', 'travel-agency-platform'), 'icon' => 'receipt', 'url' => add_query_arg('seccion', 'bo-invoices', $base)];
            $nav[] = ['key' => 'bo-reviews', 'label' => __('Reseñas', 'travel-agency-platform'), 'icon' => 'chat', 'url' => add_query_arg('seccion', 'bo-reviews', $base)];
            $nav[] = ['key' => 'bo-analytics', 'label' => __('Analytics', 'travel-agency-platform'), 'icon' => 'chart', 'url' => add_query_arg('seccion', 'bo-analytics', $base)];
            $nav[] = ['key' => 'bo-audit', 'label' => __('Actividad', 'travel-agency-platform'), 'icon' => 'clock', 'url' => add_query_arg('seccion', 'bo-audit', $base)];
            $nav[] = ['key' => 'bo-disputas', 'label' => __('Disputas', 'travel-agency-platform'), 'icon' => 'flag', 'url' => add_query_arg('seccion', 'bo-disputas', $base)];
        }
        $nav[] = ['key' => 'bo-listings', 'label' => __('Listados', 'travel-agency-platform'), 'icon' => 'grid', 'url' => add_query_arg('seccion', 'bo-listings', $base)];
        $nav[] = ['key' => 'loyalty', 'label' => __('Mis puntos', 'travel-agency-platform'), 'icon' => 'award', 'url' => add_query_arg('seccion', 'loyalty', $base)];
        $nav[] = ['key' => 'help', 'label' => __('Ayuda', 'travel-agency-platform'), 'icon' => 'help', 'url' => home_url('/centro-de-soporte/')];
        if ($is_team_admin) {
            $nav[] = ['key' => 'bo-profile', 'label' => __('Perfil', 'travel-agency-platform'), 'icon' => 'user', 'url' => add_query_arg('seccion', 'bo-profile', $base)];
        }
        if ($is_team_admin) {
            $nav[] = ['key' => 'bo-promos', 'label' => __('Destacados', 'travel-agency-platform'), 'icon' => 'megaphone', 'url' => add_query_arg('seccion', 'bo-promos', $base)];
            $nav[] = ['key' => 'bo-referrals', 'label' => __('Referidos', 'travel-agency-platform'), 'icon' => 'link', 'url' => add_query_arg('seccion', 'bo-referrals', $base)];
            $nav[] = ['key' => 'bo-team', 'label' => __('Equipo', 'travel-agency-platform'), 'icon' => 'users', 'url' => add_query_arg('seccion', 'bo-team', $base)];
        }
        return $nav;
    }

    /* ==================================================================
     *  SIDEBAR
     * ================================================================== */

    /**
     * Shared sidebar shell for both dashboards.
     *
     * @internal Called by TAP_Front_Dash_Client as well; public only so the
     *           client renderer can reuse it. Not part of the plugin API.
     */
    public static function render_sidebar($user, $sections, $active_section) {
        $role_labels = [
            'tap_agency_admin'   => __('Agencia', 'travel-agency-platform'),
            'tap_agency_employee'=> __('Empleado', 'travel-agency-platform'),
            'tap_client'         => __('Viajero', 'travel-agency-platform'),
            'subscriber'         => __('Viajero', 'travel-agency-platform'),
        ];
        $role = 'subscriber';
        foreach (['tap_agency_admin', 'tap_agency_employee', 'tap_client'] as $candidate) {
            if (in_array($candidate, (array) $user->roles, true)) {
                $role = $candidate;
                break;
            }
        }
        $grouped = !empty($sections) && isset($sections[0]['items']);
        $flat = $grouped ? TAP_Dashboard_Nav::flatten($sections) : $sections;
        $primary_list = $grouped ? TAP_Dashboard_Nav::primary_keys() : TAP_Dashboard_Nav::client_primary_keys();
        $primary_keys = array_flip($primary_list);
        $avatar_url = class_exists('TAP_Social_Profiles')
            ? TAP_Social_Profiles::public_avatar_url((int) $user->ID, 48)
            : get_avatar_url((int) $user->ID, ['size' => 48]);

        $render_link = static function ($s) use ($active_section, $primary_keys) {
            $is_active = ($s['key'] === $active_section);
            $is_primary = isset($primary_keys[$s['key']]);
            ?>
            <a href="<?php echo esc_url($s['url']); ?>"
               class="tap-dash-nav-item <?php echo $is_active ? 'tap-dash-nav-active' : ''; ?> <?php echo $is_primary ? 'tap-dash-nav-primary' : ''; ?>"
               <?php echo $is_active ? 'aria-current="page"' : ''; ?>>
                <?php self::render_nav_icon($s['icon']); ?>
                <span><?php echo esc_html($s['label']); ?></span>
                <?php if (isset($s['badge'])): ?>
                    <span class="tap-chat-global-badge" data-tap-chat-nav<?php echo ((int) $s['badge'] > 0) ? '' : ' hidden'; ?>><?php echo (int) $s['badge']; ?></span>
                <?php endif; ?>
            </a>
            <?php
        };
        ?>
        <aside class="tap-dash-sidebar">
            <div class="tap-dash-sidebar-header">
                <img class="tap-dash-avatar" src="<?php echo esc_url($avatar_url); ?>" alt="" width="48" height="48">
                <div class="tap-dash-sidebar-user">
                    <strong><?php echo esc_html($user->display_name); ?></strong>
                    <span class="tap-dash-sidebar-role"><?php echo esc_html($role_labels[$role] ?? __('Usuario', 'travel-agency-platform')); ?></span>
                </div>
            </div>
            <nav class="tap-dash-sidebar-nav<?php echo $grouped ? ' tap-dash-nav-grouped' : ''; ?>" aria-label="<?php esc_attr_e('Navegación del panel', 'travel-agency-platform'); ?>">
                <?php if ($grouped): ?>
                    <?php foreach ($sections as $group): ?>
                        <div class="tap-dash-nav-group" data-group="<?php echo esc_attr($group['key']); ?>">
                            <button type="button" class="tap-dash-nav-group-toggle" aria-expanded="true">
                                <span><?php echo esc_html($group['label']); ?></span>
                                <svg class="tap-dash-nav-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="tap-dash-nav-group-items">
                                <?php foreach ((array) $group['items'] as $item) { $render_link($item); } ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <?php foreach ($flat as $item) { $render_link($item); } ?>
                <?php endif; ?>
                <button type="button" class="tap-dash-nav-more" aria-expanded="false" aria-controls="tap-dash-more-panel">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg>
                    <span><?php esc_html_e('Más', 'travel-agency-platform'); ?></span>
                </button>
            </nav>
            <div class="tap-dash-sidebar-footer">
                <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" class="tap-dash-nav-item tap-dash-nav-logout">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    <span><?php esc_html_e('Cerrar sesión', 'travel-agency-platform'); ?></span>
                </a>
            </div>
        </aside>
        <?php /* The mobile "Más" sheet lives outside the sidebar: the sidebar is a masked, scrollable strip on mobile and would clip a fixed child. */ ?>
        <div class="tap-dash-more-backdrop" hidden></div>
        <div class="tap-dash-more-panel" id="tap-dash-more-panel" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Más', 'travel-agency-platform'); ?>" hidden>
            <div class="tap-dash-more-head">
                <strong><?php esc_html_e('Más', 'travel-agency-platform'); ?></strong>
                <button type="button" class="tap-dash-more-close" aria-label="<?php esc_attr_e('Cerrar', 'travel-agency-platform'); ?>">&times;</button>
            </div>
            <?php foreach ($flat as $item) { if (!isset($primary_keys[$item['key']])) { $render_link($item); } } ?>
            <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" class="tap-dash-nav-item tap-dash-nav-logout">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            <span><?php esc_html_e('Cerrar sesión', 'travel-agency-platform'); ?></span>
        </a>
        </div>
        <?php
    }

    /** Render an SVG icon. @internal SVG icon renderer used by render_sidebar only. */
    public static function render_nav_icon($icon) {
        $icons = [
            'home'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>',
            'calendar' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
            'heart'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>',
            'star'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
            'building' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"/><line x1="9" y1="6" x2="9" y2="6.01"/><line x1="15" y1="6" x2="15" y2="6.01"/><line x1="9" y1="10" x2="9" y2="10.01"/><line x1="15" y1="10" x2="15" y2="10.01"/><line x1="9" y1="14" x2="9" y2="14.01"/><line x1="15" y1="14" x2="15" y2="14.01"/><line x1="9" y1="18" x2="15" y2="18"/></svg>',
            'settings' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
            'wallet'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="14" rx="2" ry="2"/><path d="M2 10h6a2 2 0 0 1 2 2 2 2 0 0 1-2 2H2"/><circle cx="17" cy="14" r="1"/></svg>',
            'grid'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
            'users'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
            'chart'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
            'list'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
            'user'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
            'help'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
            'map'      => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/></svg>',
            'flag'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>',
            'clipboard'=> '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="8" y1="16" x2="13" y2="16"/></svg>',
            'chat'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
            'clock'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>',
            'award'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><polyline points="8.5 13 7 22 12 19 17 22 15.5 13"/></svg>',
            'megaphone'=> '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11v2a1 1 0 0 0 1 1h2l2 5h3l-1-5 9 4V5L10 9H4a1 1 0 0 0-1 1z"/></svg>',
            'link'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7-7l-1 1"/><path d="M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7 7l1-1"/></svg>',
            'receipt'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2z"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="9" y1="12" x2="15" y2="12"/></svg>',
        ];
        echo $icons[$icon] ?? '';
    }

    /* ==================================================================
     *  AJAX HANDLERS (with nonce + capability checks)
     * ================================================================== */

    /* ── agency back-office AJAX: booking ops + payout request ───────── */

    /** Agency opens the guest chat thread for a booking. */
    /** Agency polls the global unread counter for the live nav badge. */
    /** Agency replies on the guest chat thread. */
    /* ── bookings CSV export ─────────────────────────────────────────── */


    public static function csv_cell($value) {
        $v = class_exists('TAP_Csv') ? TAP_Csv::cell($value) : (string) $value;
        if (false !== strpos($v, ',') || false !== strpos($v, '"') || false !== strpos($v, "\n")) {
            $v = '"' . str_replace('"', '""', $v) . '"';
        }
        return $v;
    }


    /* ── finances CSV export ─────────────────────────────────────────── */


    /* ── CSV export delegates (implementation in TAP_Front_Dash_Exports) ── */

    public static function export_bookings_csv($agency_id) {
        return TAP_Front_Dash_Exports::export_bookings_csv($agency_id);
    }

    public static function bookings_csv_download() {
        return TAP_Front_Dash_Exports::bookings_csv_download();
    }

    public static function export_finances_csv($agency_id) {
        return TAP_Front_Dash_Exports::export_finances_csv($agency_id);
    }

    public static function finances_csv_download() {
        return TAP_Front_Dash_Exports::finances_csv_download();
    }
}
