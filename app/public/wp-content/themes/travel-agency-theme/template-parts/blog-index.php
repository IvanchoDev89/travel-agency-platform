<?php
/**
 * Shared blog listing: pillar chips + featured post + post cards + pagination.
 * Used by home.php (posts page) and category.php (pillar archives).
 * Expects to run inside a wrapper container.
 */
$blog_page     = get_post((int) get_option('page_for_posts'));
$pillarSlugs   = ['destinos', 'planificacion', 'aventura', 'cultura-y-gastronomia', 'consejos-de-viaje'];
$pillarTerms   = [];
foreach ($pillarSlugs as $pillarSlug) {
    $pillarTerm = get_category_by_slug($pillarSlug);
    if ($pillarTerm) {
        $pillarTerms[] = $pillarTerm;
    }
}
$currentCat = is_category() ? (int) get_queried_object()->term_id : 0;
// Generated "tap-cover-*" placeholders bake the title into the image; skip them so the
// card/hero does not print the title twice.
$is_generated_cover = function ($post_id = 0) {
    $post_id = $post_id ? (int) $post_id : (int) get_the_ID();
    $thumb_id = (int) get_post_thumbnail_id($post_id);
    if (!$thumb_id) {
        return false;
    }
    $url = (string) wp_get_attachment_url($thumb_id);
    $path = '' !== $url ? (string) wp_parse_url($url, PHP_URL_PATH) : '';
    return '' !== $path && 0 === strpos(basename($path), 'tap-cover-');
};

$blog_meta = function ($with_cat = true, $with_author = false) {
    echo '<p class="tap-blog-meta"><time datetime="' . esc_attr(get_the_date('c')) . '">' . esc_html(get_the_date()) . '</time>';
    if ($with_author && get_the_author()) {
        echo ' · <span class="tap-blog-author">' . esc_html(get_the_author()) . '</span>';
    }
    if ($with_cat) {
        $cats = get_the_category();
        if ($cats) {
            echo ' · <a class="tap-blog-cat" href="' . esc_url(get_category_link($cats[0])) . '">' . esc_html($cats[0]->name) . '</a>';
        }
    }
    if (function_exists('tap_reading_time')) {
        echo ' · <span class="tap-blog-reading">' . esc_html(sprintf(__('%d min de lectura', 'travel-agency-platform'), (int) tap_reading_time())) . '</span>';
    }
    echo '</p>';
};
?>

<?php if ($pillarTerms) : ?>
<nav class="tap-blog-pillars" aria-label="<?php esc_attr_e('Temas', 'travel-agency-platform'); ?>">
    <?php if (!$currentCat) : ?>
        <a class="tap-blog-pillar is-active" href="<?php echo esc_url($blog_page ? get_permalink($blog_page) : home_url('/blog/')); ?>"><?php esc_html_e('Todo', 'travel-agency-platform'); ?>
            <span class="tap-blog-pillar-count"><?php echo (int) wp_count_posts('post')->publish; ?></span></a>
    <?php endif; ?>
    <?php foreach ($pillarTerms as $pillarTerm) : ?>
        <a class="tap-blog-pillar tap-blog-pillar--<?php echo esc_attr($pillarTerm->slug); ?><?php echo $currentCat === (int) $pillarTerm->term_id ? ' is-active' : ''; ?>"
           href="<?php echo esc_url(get_category_link($pillarTerm)); ?>"><?php echo esc_html($pillarTerm->name); ?>
           <span class="tap-blog-pillar-count"><?php echo (int) $pillarTerm->count; ?></span></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if (have_posts()) : ?>
    <?php
    // The featured slot goes to the first post with an image (falls back to
    // the newest one) and is always rendered above the grid, whatever its
    // position in the loop.
    $featured_id = 0;
    if (!is_paged()) {
        foreach ($GLOBALS['wp_query']->posts as $maybe_post) {
            if (has_post_thumbnail($maybe_post) && !$is_generated_cover($maybe_post->ID)) {
                $featured_id = (int) $maybe_post->ID;
                break;
            }
        }
        if (!$featured_id && !empty($GLOBALS['wp_query']->posts[0])) {
            $featured_id = (int) $GLOBALS['wp_query']->posts[0]->ID;
        }
    }
    $featured_html = '';
    $cards_html = '';
    while (have_posts()) : the_post();
        ob_start();
        if ((int) get_the_ID() === $featured_id) :
            ?>
            <?php $has_cover = has_post_thumbnail() && !$is_generated_cover(); ?>
            <article <?php post_class('tap-blog-featured' . ($has_cover ? '' : ' tap-blog-featured--text')); ?>>
                <?php if ($has_cover) : ?>
                    <a class="tap-blog-featured-thumb" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true">
                        <?php the_post_thumbnail('large'); ?>
                        <span class="tap-blog-featured-overlay" aria-hidden="true"></span>
                    </a>
                <?php endif; ?>
                <div class="tap-blog-featured-body">
                    <p class="tap-blog-featured-kicker">★ <?php esc_html_e('Artículo destacado', 'travel-agency-platform'); ?></p>
                    <?php $blog_meta(true, true); ?>
                    <h2 class="tap-blog-featured-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
                    <p class="tap-blog-featured-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 40)); ?></p>
                    <a class="tap-btn tap-btn-primary" href="<?php the_permalink(); ?>"><?php esc_html_e('Leer más', 'travel-agency-platform'); ?> <span aria-hidden="true">→</span></a>
                </div>
            </article>
            <?php
        else :
            ?>
            <article <?php post_class('tap-blog-card'); ?>>
                <a class="tap-blog-thumb" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true">
                    <?php if (has_post_thumbnail() && !$is_generated_cover()) : ?>
                        <?php the_post_thumbnail('medium_large'); ?>
                    <?php else : ?>
                        <span class="tap-blog-thumb-ph" aria-hidden="true">
                            <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                        </span>
                    <?php endif; ?>
                    <?php $card_cats = get_the_category(); ?>
                    <?php if ($card_cats) : ?>
                        <span class="tap-blog-thumb-cat"><?php echo esc_html($card_cats[0]->name); ?></span>
                    <?php endif; ?>
                    <span class="tap-blog-thumb-cta"><?php esc_html_e('Leer artículo', 'travel-agency-platform'); ?></span>
                </a>
                <div class="tap-blog-card-body">
                    <?php $blog_meta(false); ?>
                    <h2 class="tap-blog-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
                    <p class="tap-blog-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 22)); ?></p>
                    <a class="tap-blog-more" href="<?php the_permalink(); ?>"><?php esc_html_e('Leer más', 'travel-agency-platform'); ?>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                    </a>
                </div>
            </article>
            <?php
        endif;
        $chunk = ob_get_clean();
        if ((int) get_the_ID() === $featured_id) {
            $featured_html = $chunk;
        } else {
            $cards_html .= $chunk;
        }
    endwhile;

    echo $featured_html; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered template chunk.
    if ('' !== $cards_html) {
        echo '<div class="tap-blog-grid-head"><h2>' . esc_html__('Más historias', 'travel-agency-platform') . '</h2><span class="tap-blog-grid-line" aria-hidden="true"></span></div>';
        echo '<div class="tap-blog-grid">' . $cards_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered template chunks.
    }
    ?>

    <?php the_posts_pagination(['prev_text' => __('← Anteriores', 'travel-agency-platform'), 'next_text' => __('Siguientes →', 'travel-agency-platform')]); ?>
<?php else : ?>
    <div class="tap-blog-empty">
        <span aria-hidden="true">📝</span>
        <p><?php esc_html_e('Aún no hay publicaciones en esta categoría.', 'travel-agency-platform'); ?></p>
        <a class="tap-btn tap-btn-primary" href="<?php echo esc_url(home_url('/blog/')); ?>"><?php esc_html_e('Ver todo el blog', 'travel-agency-platform'); ?></a>
    </div>
<?php endif; ?>
