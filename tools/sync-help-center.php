<?php
/**
 * Sync the in-app help center (tap_help posts + tap_help_category terms)
 * from tools/help-center-content.php.
 *
 * Usage:
 *   wp --path=<wordpress> eval-file tools/sync-help-center.php
 *   TAP_HELP_DRY_RUN=1 wp --path=<wordpress> eval-file tools/sync-help-center.php
 *
 * Safe by design: articles are matched by slug and nothing is deleted.
 */
if (!defined('ABSPATH') || !function_exists('wp_insert_post')) {
    fwrite(STDERR, "Run this through WP-CLI: wp eval-file tools/sync-help-center.php\n");
    return;
}

$tap_dry_run = (bool) getenv('TAP_HELP_DRY_RUN');
$tap_data    = require __DIR__ . '/help-center-content.php';
$tap_cats    = $tap_data['categories'] ?? [];
$tap_articles = $tap_data['articles'] ?? [];

$tap_counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'terms_created' => 0, 'errors' => 0];
$tap_seen   = [];

foreach ($tap_articles as $tap_article) {
    $tap_slug    = sanitize_title((string) ($tap_article['slug'] ?? ''));
    $tap_title   = trim((string) ($tap_article['title'] ?? ''));
    $tap_content = (string) ($tap_article['content'] ?? '');
    $tap_cat     = sanitize_title((string) ($tap_article['category'] ?? ''));

    if ('' === $tap_slug || '' === $tap_title) {
        echo "skip: article without slug/title\n";
        $tap_counts['errors']++;
        continue;
    }
    if (isset($tap_seen[$tap_slug])) {
        echo "skip: duplicate slug {$tap_slug}\n";
        $tap_counts['errors']++;
        continue;
    }
    $tap_seen[$tap_slug] = true;

    $tap_term = '' !== $tap_cat ? get_term_by('slug', $tap_cat, 'tap_help_category') : null;
    if ('' !== $tap_cat && !$tap_term) {
        echo "category: {$tap_cat} (create)\n";
        $tap_counts['terms_created']++;
        if (!$tap_dry_run) {
            $tap_res = wp_insert_term($tap_cats[$tap_cat] ?? $tap_cat, 'tap_help_category', ['slug' => $tap_cat]);
            if (!is_wp_error($tap_res)) {
                $tap_term = get_term((int) $tap_res['term_id'], 'tap_help_category');
            } else {
                echo "  error: " . $tap_res->get_error_message() . "\n";
                $tap_counts['errors']++;
            }
        }
    }

    $tap_existing = get_page_by_path($tap_slug, OBJECT, 'tap_help');
    if ($tap_existing instanceof WP_Post) {
        $tap_changes = [];
        if ($tap_existing->post_title !== $tap_title) {
            $tap_changes['post_title'] = $tap_title;
        }
        if ($tap_existing->post_content !== $tap_content) {
            $tap_changes['post_content'] = $tap_content;
        }
        if ('publish' !== $tap_existing->post_status) {
            $tap_changes['post_status'] = 'publish';
        }
        if ($tap_changes) {
            echo "update: {$tap_slug}\n";
            $tap_counts['updated']++;
            if (!$tap_dry_run) {
                $tap_changes['ID'] = $tap_existing->ID;
                $tap_res = wp_update_post($tap_changes, true);
                if (is_wp_error($tap_res)) {
                    echo "  error: " . $tap_res->get_error_message() . "\n";
                    $tap_counts['errors']++;
                }
            }
        } else {
            $tap_counts['unchanged']++;
        }
        if (!$tap_dry_run && $tap_term) {
            wp_set_object_terms($tap_existing->ID, [(int) $tap_term->term_id], 'tap_help_category', false);
        }
    } else {
        echo "create: {$tap_slug}\n";
        $tap_counts['created']++;
        if (!$tap_dry_run) {
            $tap_id = wp_insert_post([
                'post_type'    => 'tap_help',
                'post_status'  => 'publish',
                'post_title'   => $tap_title,
                'post_name'    => $tap_slug,
                'post_content' => $tap_content,
            ], true);
            if (is_wp_error($tap_id)) {
                echo "  error: " . $tap_id->get_error_message() . "\n";
                $tap_counts['errors']++;
            } elseif ($tap_term) {
                wp_set_object_terms((int) $tap_id, [(int) $tap_term->term_id], 'tap_help_category', false);
            }
        }
    }
}

// Retired slugs: unpublish (draft), never delete.
foreach ((array) ($tap_data['retired'] ?? []) as $tap_slug) {
    $tap_slug = sanitize_title((string) $tap_slug);
    if ('' === $tap_slug) {
        continue;
    }
    $tap_post = get_page_by_path($tap_slug, OBJECT, 'tap_help');
    if ($tap_post instanceof WP_Post && 'draft' !== $tap_post->post_status) {
        echo "retire: {$tap_slug}\n";
        $tap_counts['updated']++;
        if (!$tap_dry_run) {
            wp_update_post(['ID' => $tap_post->ID, 'post_status' => 'draft']);
        }
    }
}

printf(
    "%s created=%d updated=%d unchanged=%d terms=%d errors=%d\n",
    $tap_dry_run ? '[dry-run]' : '[sync]',
    $tap_counts['created'],
    $tap_counts['updated'],
    $tap_counts['unchanged'],
    $tap_counts['terms_created'],
    $tap_counts['errors']
);
