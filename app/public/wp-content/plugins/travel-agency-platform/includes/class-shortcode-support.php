<?php
defined('ABSPATH') || exit;

/**
 * Shortcode: [tap_support_center]
 *
 * Renders a professional support/knowledge-base hub page with:
 * - Search bar (AJAX instant)
 * - Category cards
 * - Featured articles
 * - FAQ accordion
 * - Contact form link
 */
class TAP_Shortcode_Support {

    public static function init() {
        add_shortcode('tap_support_center', [__CLASS__, 'render_center']);
        add_shortcode('tap_help_article', [__CLASS__, 'render_article']);
        add_action('wp_ajax_tap_search_help', [__CLASS__, 'ajax_search']);
        add_action('wp_ajax_nopriv_tap_search_help', [__CLASS__, 'ajax_search']);
    }

    /**
     * Render the support center hub.
     */
    public static function render_center($atts = []) {
        $categories = get_terms([
            'taxonomy'   => 'tap_help_category',
            'hide_empty' => false,
            'orderby'    => 'term_order',
            'order'      => 'ASC',
        ]);

        // Hidden categories for non-admins.
        $hidden_cats = current_user_can('manage_options') ? [] : ['primeros-pasos', 'administradores', 'desarrolladores'];

        // Featured articles.
        $featured = get_posts([
            'post_type'      => 'tap_help',
            'posts_per_page' => 6,
            'meta_key'       => '_tap_help_featured',
            'meta_value'     => '1',
            'post_status'    => 'publish',
        ]);
        // Filter out hidden categories.
        if (!empty($hidden_cats)) {
            $featured = array_filter($featured, function ($f) use ($hidden_cats) {
                $cats = wp_get_post_terms($f->ID, 'tap_help_category', ['fields' => 'slugs']);
                foreach ($cats as $c) {
                    if (in_array($c, $hidden_cats, true)) return false;
                }
                return true;
            });
        }

        // All articles grouped by category.
        $articles_by_cat = [];
        $all_articles = get_posts([
            'post_type'      => 'tap_help',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'menu_order',
            'order'          => 'ASC',
        ]);
        foreach ($all_articles as $a) {
            $cats = wp_get_post_terms($a->ID, 'tap_help_category', ['fields' => 'slugs']);
            foreach ($cats as $cat_slug) {
                $articles_by_cat[$cat_slug][] = $a;
            }
            if (empty($cats)) {
                $articles_by_cat['uncategorized'][] = $a;
            }
        }

        // Category icons and descriptions.
        $cat_meta = [
            'primeros-pasos'    => ['icon' => '🚀', 'desc' => __('Instalación, configuración y primeros pasos.', 'travel-agency-platform')],
            'viajeros'          => ['icon' => '🧳', 'desc' => __('Búsqueda, reserva, pago, cancelación y privacidad.', 'travel-agency-platform')],
            'agencias'          => ['icon' => '🏢', 'desc' => __('Registro, publicación, gestión, comisiones y planes.', 'travel-agency-platform')],
            'administradores'   => ['icon' => '⚙️', 'desc' => __('Back office, settings, moderación y analytics.', 'travel-agency-platform')],
            'desarrolladores'   => ['icon' => '💻', 'desc' => __('Arquitectura, API, hooks, shortcodes y contribución.', 'travel-agency-platform')],
            'faq'               => ['icon' => '❓', 'desc' => __('Preguntas frecuentes.', 'travel-agency-platform')],
        ];

        // Hide admin/developer/first-steps categories from non-admins.
        $is_admin = current_user_can('manage_options');
        $hidden_cats = ['primeros-pasos', 'administradores', 'desarrolladores'];
        if (!$is_admin) {
            foreach ($hidden_cats as $hc) {
                unset($cat_meta[$hc]);
            }
        }

        ob_start();
        ?>
        <div class="tap-support-center">
            <!-- Hero -->
            <section class="tap-support-hero">
                <h1><?php esc_html_e('Centro de Soporte', 'travel-agency-platform'); ?></h1>
                <p><?php esc_html_e('Encuentra respuestas y guías para viajeros y agencias.', 'travel-agency-platform'); ?></p>
                <form class="tap-support-search" role="search" method="get" action="<?php echo esc_url(home_url('/centro-de-soporte/')); ?>">
                    <div class="tap-support-search-wrap">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="search" name="s" id="tap-support-search-input" placeholder="<?php esc_attr_e('Buscar en la documentación...', 'travel-agency-platform'); ?>" aria-label="<?php esc_attr_e('Buscar', 'travel-agency-platform'); ?>" autocomplete="off">
                        <div id="tap-support-search-results" class="tap-support-search-dropdown" aria-live="polite"></div>
                    </div>
                </form>
            </section>

            <!-- Categories -->
            <section class="tap-support-categories">
                <h2><?php esc_html_e('Categorías', 'travel-agency-platform'); ?></h2>
                <div class="tap-support-cat-grid">
                    <?php foreach ($categories as $cat): ?>
                        <?php
                        $slug = $cat->slug;
                        if (!isset($cat_meta[$slug])) continue; // Skip hidden categories.
                        $meta = $cat_meta[$slug];
                        $count = isset($articles_by_cat[$slug]) ? count($articles_by_cat[$slug]) : 0;
                        if ($count < 1) continue; // Skip empty categories.
                        ?>
                        <a href="<?php echo esc_url(get_term_link($cat)); ?>" class="tap-support-cat-card">
                            <span class="tap-support-cat-icon" aria-hidden="true"><?php echo esc_html($meta['icon']); ?></span>
                            <h3 class="tap-support-cat-title"><?php echo esc_html($cat->name); ?></h3>
                            <p class="tap-support-cat-desc"><?php echo esc_html($meta['desc']); ?></p>
                            <span class="tap-support-cat-count"><?php echo (int) $count; ?> <?php esc_html_e('artículos', 'travel-agency-platform'); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- Featured articles -->
            <?php if ($featured): ?>
            <section class="tap-support-featured">
                <h2><?php esc_html_e('Artículos destacados', 'travel-agency-platform'); ?></h2>
                <ul class="tap-support-featured-list">
                    <?php foreach ($featured as $f): ?>
                        <li><a href="<?php echo esc_url(get_permalink($f)); ?>"><?php echo esc_html($f->post_title); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <!-- FAQ -->
            <section class="tap-support-faq">
                <h2><?php esc_html_e('Preguntas frecuentes', 'travel-agency-platform'); ?></h2>
                <div class="tap-support-faq-list">
                    <?php
                    $faqs = isset($articles_by_cat['faq']) ? $articles_by_cat['faq'] : [];
                    foreach ($faqs as $faq):
                    ?>
                    <details class="tap-support-faq-item">
                        <summary class="tap-support-faq-q"><?php echo esc_html($faq->post_title); ?></summary>
                        <div class="tap-support-faq-a"><?php echo apply_filters('the_content', $faq->post_content); ?></div>
                    </details>
                    <?php endforeach; ?>
                    <?php if (empty($faqs)): ?>
                        <p class="tap-empty"><?php esc_html_e('No hay preguntas frecuentes aún.', 'travel-agency-platform'); ?></p>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Contact -->
            <section class="tap-support-contact">
                <h2><?php esc_html_e('¿No encuentras lo que buscas?', 'travel-agency-platform'); ?></h2>
                <p><?php esc_html_e('Contáctanos y te ayudamos.', 'travel-agency-platform'); ?></p>
                <a href="mailto:<?php echo esc_attr(tap_support_email()); ?>" class="tap-btn tap-btn-primary"><?php esc_html_e('Contactar soporte', 'travel-agency-platform'); ?></a>
            </section>
        </div>


        <?php
        return ob_get_clean();
    }

    /**
     * Render a single help article: [tap_help_article id="123"] or
     * [tap_help_article slug="como-reservar"]. Honours the same hidden
     * categories as the support center and search.
     *
     * @param array $atts Shortcode attributes.
     * @return string
     */
    public static function render_article($atts = []) {
        $atts = shortcode_atts([
            'id'   => 0,
            'slug' => '',
        ], $atts, 'tap_help_article');

        $article = null;
        $id = (int) $atts['id'];
        if ($id > 0) {
            $article = get_post($id);
        } elseif ('' !== (string) $atts['slug']) {
            $article = get_page_by_path(sanitize_title((string) $atts['slug']), OBJECT, 'tap_help');
        }

        if (!$article || 'tap_help' !== $article->post_type || 'publish' !== $article->post_status) {
            return '<p class="tap-empty">' . esc_html__('Artículo no encontrado.', 'travel-agency-platform') . '</p>';
        }

        $hidden_cats = ['primeros-pasos', 'administradores', 'desarrolladores'];
        if (!current_user_can('manage_options')) {
            $cats = wp_get_post_terms($article->ID, 'tap_help_category', ['fields' => 'slugs']);
            foreach ($cats as $c) {
                if (in_array($c, $hidden_cats, true)) {
                    return '<p class="tap-empty">' . esc_html__('Artículo no encontrado.', 'travel-agency-platform') . '</p>';
                }
            }
        }

        $terms = wp_get_post_terms($article->ID, 'tap_help_category', ['fields' => 'names']);
        $home  = home_url('/centro-de-soporte/');

        ob_start();
        ?>
        <article class="tap-help-article">
            <p class="tap-help-breadcrumb">
                <a href="<?php echo esc_url($home); ?>"><?php esc_html_e('Centro de Soporte', 'travel-agency-platform'); ?></a>
                <?php if (!empty($terms) && !is_wp_error($terms)): ?>
                    <span aria-hidden="true"> / </span><?php echo esc_html($terms[0]); ?>
                <?php endif; ?>
            </p>
            <h1><?php echo esc_html(get_the_title($article)); ?></h1>
            <div class="tap-help-article-content"><?php echo apply_filters('the_content', $article->post_content); ?></div>
            <p class="tap-help-article-footer">
                <a href="<?php echo esc_url($home); ?>">&larr; <?php esc_html_e('Volver al centro de soporte', 'travel-agency-platform'); ?></a>
                &middot;
                <a href="mailto:<?php echo esc_attr(tap_support_email()); ?>"><?php esc_html_e('Contactar soporte', 'travel-agency-platform'); ?></a>
            </p>
        </article>
        <?php
        return ob_get_clean();
    }

    /**
     * AJAX search for help articles.
     */
    public static function ajax_search() {
        check_ajax_referer('tap_nonce', 'nonce');

        $q = sanitize_text_field(wp_unslash($_POST['q'] ?? ''));
        if (strlen($q) < 3) {
            wp_send_json_error(['message' => __('Query too short', 'travel-agency-platform')]);
        }

        $posts = get_posts([
            'post_type'      => 'tap_help',
            's'              => $q,
            'posts_per_page' => 10,
            'post_status'    => 'publish',
        ]);

        // Filter out hidden categories for non-admins.
        if (!current_user_can('manage_options')) {
            $hidden_cats = ['primeros-pasos', 'administradores', 'desarrolladores'];
            $posts = array_filter($posts, function ($p) use ($hidden_cats) {
                $cats = wp_get_post_terms($p->ID, 'tap_help_category', ['fields' => 'slugs']);
                foreach ($cats as $c) {
                    if (in_array($c, $hidden_cats, true)) return false;
                }
                return true;
            });
        }

        if (empty($posts)) {
            wp_send_json_success(['html' => '<p class="tap-support-search-empty">' . esc_html__('No se encontraron resultados.', 'travel-agency-platform') . '</p>']);
        }

        $html = '';
        foreach ($posts as $p) {
            $cats = wp_get_post_terms($p->ID, 'tap_help_category', ['fields' => 'names']);
            $cat_name = !empty($cats) ? $cats[0] : '';
            $html .= '<a href="' . esc_url(get_permalink($p)) . '">';
            $html .= '<div class="tap-support-search-result-title">' . esc_html($p->post_title) . '</div>';
            if ($cat_name) {
                $html .= '<div class="tap-support-search-result-cat">' . esc_html($cat_name) . '</div>';
            }
            $html .= '</a>';
        }

        wp_send_json_success(['html' => $html]);
    }
}

