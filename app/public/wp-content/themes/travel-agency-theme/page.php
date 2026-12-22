<?php get_header(); ?>

<?php while (have_posts()): the_post(); ?>
    <div class="tap-page-header">
        <div class="tap-container">
            <h1><?php the_title(); ?></h1>
        </div>
    </div>
    <div class="entry-content">
        <?php
        // Shortcode-driven pages render their own containers; plain content
        // pages (FAQ, legal, about…) need one or they run edge to edge.
        $tap_content = get_the_content();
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
