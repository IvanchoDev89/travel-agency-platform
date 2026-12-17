<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/data/destination-spots.php';

/**
 * TAP_Destination_Spots_Seeder — one-time data seeding for destination spots.
 *
 * Extracted from TAP_Destination_Spots to keep the runtime map/query class
 * focused. Public entry points remain available on TAP_Destination_Spots as
 * thin delegates so existing callers and tests keep working.
 */
class TAP_Destination_Spots_Seeder {

    /**
     * Seed ~14 real Costa Rican protected places once (guarded by an option so
     * an admin's own edits are never overwritten on re-runs). Everything seeded
     * here is fully editable afterwards from wp-admin.
     */
    public static function seed() {
        if (!post_type_exists(TAP_Destination_Spots::CPT) || get_option(TAP_Destination_Spots::SEED_OPTION)) {
            return;
        }
        TAP_Destination_Spots::seed_types();

        foreach (self::seed_spots() as $slug => $spot) {
            self::insert_spot($slug, $spot);
        }

        update_option(TAP_Destination_Spots::SEED_OPTION, 1);
    }

    /**
     * Back-fill the richer educational fields on spots seeded before they
     * existed. Idempotent (guarded by a versioned option) and non-destructive:
     * it only writes a field when the stored value is still empty, so an
     * editor's own edits are never overwritten.
     */
    public static function enrich_existing() {
        if (!post_type_exists(TAP_Destination_Spots::CPT)) {
            return;
        }
        $done = (int) get_option(TAP_Destination_Spots::ENRICH_OPTION);
        if ($done >= TAP_Destination_Spots::ENRICH_VERSION) {
            return;
        }

        $list_keys = ['biodiversity', 'activities', 'tips'];
        $text_keys = ['region', 'ecosystem', 'altitude', 'best_season', 'conservation', 'accessibility', 'website'];

        foreach (self::seed_spots() as $slug => $spot) {
            $post = get_page_by_path($slug, OBJECT, TAP_Destination_Spots::CPT);
            if (!$post) {
                continue;
            }
            $id = (int) $post->ID;
            foreach ($list_keys as $k) {
                if (empty($spot[$k]) || !is_array($spot[$k])) {
                    continue;
                }
                if ((string) get_post_meta($id, '_tap_spot_' . $k, true) === '') {
                    update_post_meta($id, '_tap_spot_' . $k, implode("\n", $spot[$k]));
                }
            }
            foreach ($text_keys as $k) {
                if (empty($spot[$k])) {
                    continue;
                }
                if ((string) get_post_meta($id, '_tap_spot_' . $k, true) === '') {
                    update_post_meta($id, '_tap_spot_' . $k, $spot[$k]);
                }
            }
            // The editorial body lives in the post itself, not in meta.
            if (!empty($spot['content']) && '' === trim((string) $post->post_content)) {
                wp_update_post([
                    'ID'           => $id,
                    'post_content' => $spot['content'],
                ]);
            }
        }

        update_option(TAP_Destination_Spots::ENRICH_OPTION, TAP_Destination_Spots::ENRICH_VERSION);
    }

    /**
     * Insert the destinations added after the first release.
     *
     * Idempotent and non-destructive: a destination that already exists is
     * left untouched, so an editor's edits are never lost.
     *
     * Runs on `init` for every request, so it short-circuits on a stored
     * signature of the seed set. Adding a new destination to
     * seed_extra_spots() changes the signature and triggers exactly one sync;
     * every other request costs a single autoloaded option read and zero
     * queries.
     */
    public static function sync_extra_spots() {
        if (!post_type_exists(TAP_Destination_Spots::CPT)) {
            return;
        }

        $spots     = self::seed_extra_spots();
        $signature = md5(implode('|', array_keys($spots)));
        if (get_option(TAP_Destination_Spots::SPOTS_SIGNATURE_OPTION) === $signature) {
            return;
        }

        TAP_Destination_Spots::seed_types();
        foreach ($spots as $slug => $spot) {
            self::insert_spot($slug, $spot);
        }

        update_option(TAP_Destination_Spots::SPOTS_SIGNATURE_OPTION, $signature);
    }

    private static function insert_spot($slug, array $spot) {
        $existing = get_page_by_path($slug, OBJECT, TAP_Destination_Spots::CPT);
        if ($existing) {
            return (int) $existing->ID;
        }

        $post_id = wp_insert_post([
            'post_type'    => TAP_Destination_Spots::CPT,
            'post_status'  => 'publish',
            'post_title'   => $spot['title'],
            'post_name'    => $slug,
            'post_excerpt' => $spot['excerpt'],
            'post_content' => $spot['content'],
        ], true);
        if (is_wp_error($post_id)) {
            return 0;
        }
        $post_id = (int) $post_id;

        if (!empty($spot['type']) && term_exists($spot['type'], TAP_Destination_Spots::TAX)) {
            wp_set_object_terms($post_id, $spot['type'], TAP_Destination_Spots::TAX);
        }

        $list_keys = ['interest', 'biodiversity', 'activities', 'tips'];
        $text_keys = ['province', 'region', 'ecosystem', 'altitude', 'best_season', 'schedule', 'fee', 'area', 'created', 'accessibility', 'website', 'official_url', 'conservation'];

        update_post_meta($post_id, '_tap_spot_lat', $spot['lat']);
        update_post_meta($post_id, '_tap_spot_lng', $spot['lng']);
        foreach ($list_keys as $k) {
            if (!empty($spot[$k]) && is_array($spot[$k])) {
                update_post_meta($post_id, '_tap_spot_' . $k, implode("\n", $spot[$k]));
            }
        }
        foreach ($text_keys as $k) {
            if (!empty($spot[$k])) {
                update_post_meta($post_id, '_tap_spot_' . $k, $spot[$k]);
            }
        }
        return $post_id;
    }

    /**
     * The seed content: real places with real approximate coordinates and
     * factual educational notes. Coordinates are approximate centroids.
     */
    public static function seed_spots() {
        $spots = tap_destination_spot_seed_spots();
        $spots = array_merge($spots, self::seed_extra_spots());
        return self::merge_content($spots);
    }

    /**
     * Destinations added to the map after the first release.
     *
     * They live in their own method so the original seed stays readable and
     * both sets can be reviewed independently. Several of them sit on the same
     * towns where the platform's services are published, so the map connects
     * the protected areas with the bookable experiences around them.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function seed_extra_spots() {
        return tap_destination_spot_seed_extra_spots();
    }

    /**
     * Editorial body, accessibility note and official website per destination.
     *
     * Kept apart from the main seed so the factual tables stay readable and
     * the three fields can be reviewed (and translated) on their own.
     *
     * @return array<string,array<string,string>>
     */
    public static function seed_content() {
        return tap_destination_spot_seed_content();
    }

    /**
     * Merge the editorial content into the seed entries.
     *
     * @param array $spots Seed entries.
     * @return array
     */
    private static function merge_content(array $spots) {
        foreach (self::seed_content() as $slug => $content) {
            if (isset($spots[$slug]) && is_array($content)) {
                $spots[$slug] = array_merge($spots[$slug], $content);
            }
        }
        // Evidence-based corrections are part of the seed, not a separate
        // runtime patch: new installs and reseeds get the verified content.
        foreach (tap_destination_spot_corrections() as $slug => $correction) {
            if (isset($spots[$slug]) && is_array($correction)) {
                $spots[$slug] = array_replace_recursive($spots[$slug], $correction);
            }
        }
        return $spots;
    }
    /**
     * Apply the verified content corrections to spots already in the database.
     * Versioned and one-shot: the seed guard prevents reseeding, so existing
     * sites need this explicit sync. Only keys present in the map are touched.
     */
    public static function apply_content_corrections() {
        $version = 3;
        if ((int) get_option('tap_spot_corrections_version') >= $version) {
            return;
        }
        if (!post_type_exists(TAP_Destination_Spots::CPT)) {
            return;
        }

        $list_keys = ['interest', 'biodiversity', 'activities', 'tips'];
        $post_keys = ['title', 'excerpt', 'content'];

        foreach (tap_destination_spot_corrections() as $slug => $fields) {
            $post = get_page_by_path($slug, OBJECT, TAP_Destination_Spots::CPT);
            if (!$post) {
                continue;
            }
            $id = (int) $post->ID;
            $post_data = ['ID' => $id];
            foreach ($post_keys as $key) {
                if (isset($fields[$key])) {
                    $column = $key === 'title' ? 'post_title' : ($key === 'excerpt' ? 'post_excerpt' : 'post_content');
                    $post_data[$column] = $fields[$key];
                }
            }
            if (count($post_data) > 1) {
                wp_update_post($post_data);
            }

            foreach ($fields as $key => $value) {
                if (in_array($key, $post_keys, true)) {
                    continue;
                }
                $meta_key = '_tap_spot_' . $key;
                if ($value === '') {
                    delete_post_meta($id, $meta_key);
                    continue;
                }
                if (in_array($key, $list_keys, true) && is_array($value)) {
                    $value = implode("\n", $value);
                }
                if (is_scalar($value)) {
                    update_post_meta($id, $meta_key, $value);
                }
            }
        }

        TAP_Destination_Spots::clear_map_cache();
        update_option('tap_spot_corrections_version', $version);
    }
}
