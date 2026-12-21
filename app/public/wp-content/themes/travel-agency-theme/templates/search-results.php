<?php
/**
 * Template Name: Search Results
 */
get_header();
?>

<div class="tap-page-header">
    <div class="tap-container">
        <nav class="tap-breadcrumb" aria-label="<?php esc_attr_e('Breadcrumb', 'travel-agency-platform'); ?>">
            <a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Inicio', 'travel-agency-platform'); ?></a>
            <span class="tap-breadcrumb-sep">›</span>
            <span class="tap-breadcrumb-current"><?php esc_html_e('Resultados de búsqueda', 'travel-agency-platform'); ?></span>
        </nav>
        <h1><?php esc_html_e('Resultados de búsqueda', 'travel-agency-platform'); ?></h1>
        <p class="tap-page-sub"><?php esc_html_e('Encuentra alojamientos, tours, transporte y más en Costa Rica.', 'travel-agency-platform'); ?></p>
    </div>
</div>

<div class="entry-content">
    <div class="tap-container">
        <?php echo do_shortcode('[tap_search_results per_page="20"]'); ?>
    </div>
</div>

<?php get_footer(); ?>
