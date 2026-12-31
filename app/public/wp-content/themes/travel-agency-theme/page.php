<?php get_header(); ?>

<?php while (have_posts()): the_post(); ?>
    <?php
    $tap_content = get_the_content();
    $tap_hide_title = false;
    if (has_shortcode($tap_content, 'tap_community') || has_shortcode($tap_content, 'tap_support_center') || has_shortcode($tap_content, 'tap_destinations_map')) {
        $tap_hide_title = true;
    }
    if (has_shortcode($tap_content, 'tap_front_dash')) {
        $tap_roles = (array) wp_get_current_user()->roles;
        $tap_is_agency = in_array('tap_agency_admin', $tap_roles, true) || in_array('tap_agency_employee', $tap_roles, true);
        if (!$tap_is_agency) {
            $tap_hide_title = true;
        }
    }
    ?>
    <?php if (!$tap_hide_title) : ?>
    <div class="tap-page-header">
        <div class="tap-container">
            <h1><?php the_title(); ?></h1>
        </div>
    </div>
    <?php endif; ?>
    <div class="entry-content">
        <?php
        // Shortcode-driven pages render their own containers; plain content
        // pages (FAQ, legal, about…) need one or they run edge to edge.
        if (preg_match('/\[tap_[a-z0-9_]+/i', $tap_content)) {
            echo apply_filters('the_content', $tap_content); // phpcs:ignore WordPress.Security.EscapeOutput -- core content filter.
        } else {
            echo '<div class="tap-container">';
            echo apply_filters('the_content', $tap_content); // phpcs:ignore WordPress.Security.EscapeOutput -- core content filter.
            echo '</div>';
        }
        ?>
    </div>
<?php endwhile; ?>

<?php get_footer(); ?>
