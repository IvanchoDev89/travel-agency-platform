<?php
/**
 * Public UI polish regressions.
 * FUNCTIONAL: fixture filtering, rendered plans and itinerary builder.
 * SOURCE CONTRACTS: theme/plugin CSS and template markup.
 */
require_once __DIR__ . '/bootstrap.php';

$orig_uid = get_current_user_id();
wp_set_current_user(0);
$_GET = [];

$plugin = dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/';
$theme  = dirname(__DIR__) . '/app/public/wp-content/themes/travel-agency-theme/';

$public_css = (string) file_get_contents($plugin . 'assets/css/public.css');
$social_css = (string) file_get_contents($plugin . 'assets/css/social.css');
$theme_css  = (string) file_get_contents($theme . 'style.css');
$tours_tpl  = (string) file_get_contents($theme . 'page-tours.php');
$front_tpl  = (string) file_get_contents($theme . 'front-page.php');
$home_tpl   = (string) file_get_contents($theme . 'home.php');
$blog_tpl   = (string) file_get_contents($theme . 'template-parts/blog-index.php');
$itin_php   = (string) file_get_contents($plugin . 'includes/class-itinerary.php');
$plans_php  = (string) file_get_contents($plugin . 'includes/class-shortcode-account.php');

/* --- 1) fixture title filter ----------------------------------------------------- */
tap_t_assert(TAP_Archive_Query::is_test_title('TAP Invoice Seed 53'), 'listing fixture title is recognised');
tap_t_assert(TAP_Archive_Query::is_test_title('Tour Instant E2E xA5K9B'), 'E2E listing title is recognised');
tap_t_assert(!TAP_Archive_Query::is_test_title('Caminata al Volcán Arenal y Aguas Termales'), 'real listing title is kept');
tap_t_assert(TAP_Archive_Query::is_test_title('TAP Suite B Agency a', TAP_Archive_Query::TEST_AGENCY_PATTERNS), 'fixture agency title is recognised');
tap_t_assert(TAP_Archive_Query::is_test_title('Pay E2E Agency lJDLix', TAP_Archive_Query::TEST_AGENCY_PATTERNS), 'E2E agency title is recognised');
tap_t_assert(!TAP_Archive_Query::is_test_title('Turismo Aventura CR', TAP_Archive_Query::TEST_AGENCY_PATTERNS), 'real agency title is kept');

foreach (['tap_accommodation', 'tap_package'] as $pt) {
    $all = get_posts(['post_type' => $pt, 'post_status' => 'publish', 'numberposts' => -1]);
    $expected = count(array_filter($all, static function ($p) {
        return !TAP_Archive_Query::is_test_title($p->post_title);
    }));
    tap_t_assert(TAP_Archive_Query::count_public_listings([$pt]) === $expected, 'public listing count excludes fixtures: ' . $pt);
}
tap_t_assert(0 === TAP_Archive_Query::count_public_listings([]), 'empty post type list counts zero');

/* --- 2) home page template uses the filters ------------------------------------ */
tap_t_assert(false !== strpos($front_tpl, "'tap_exclude_test_listings' => 1"), 'front page excludes fixtures from experiences');
tap_t_assert(false !== strpos($front_tpl, 'TAP_Archive_Query::count_public_listings'), 'front page counts public listings without fixtures');
tap_t_assert(false !== strpos($front_tpl, 'TAP_Archive_Query::TEST_AGENCY_PATTERNS'), 'front page hides fixture agencies');
tap_t_assert(false !== strpos($front_tpl, 'tap-landing-hero-scrim'), 'front page hero includes the readability scrim');
tap_t_assert(false !== strpos($front_tpl, 'tap-cover-'), 'front page skips generated blog covers');

/* --- 3) plans shortcode -------------------------------------------------------- */
$plans_html = do_shortcode('[tap_plans]');
tap_t_assert(false !== strpos($plans_html, 'tap-container tap-plans-page'), 'plans are wrapped in the standard container');
tap_t_assert(false !== strpos($plans_html, 'Sin destacados'), 'free plan says "Sin destacados"');
tap_t_assert(false === strpos($plans_html, '0 destacado(s)'), 'free plan never renders "0 destacado(s)"');
tap_t_assert(false !== strpos($plans_html, 'Soporte prioritario'), 'extra stored features are still rendered');
preg_match_all('/<ul class="tap-plan-features">(.*?)<\/ul>/s', $plans_html, $feature_lists);
tap_t_assert(!empty($feature_lists[1]), 'plans render feature lists');
foreach ($feature_lists[1] as $list_html) {
    preg_match_all('/<li>(.*?)<\/li>/s', $list_html, $items);
    $labels = array_map(static function ($item) {
        return trim(html_entity_decode(wp_strip_all_tags($item), ENT_QUOTES, 'UTF-8'));
    }, $items[1]);
    tap_t_assert(count($labels) === count(array_unique($labels)), 'plan feature list has no duplicates: ' . implode(' | ', $labels));
}
tap_t_assert(false !== strpos($plans_php, 'Sin destacados'), 'plans template owns the zero-featured wording');

/* --- 4) itinerary builder H1 --------------------------------------------------- */
$itin_html = do_shortcode('[tap_itinerary_builder]');
tap_t_assert(false !== strpos($itin_html, '<h1>Armá tu itinerario</h1>'), 'itinerary builder renders its visible H1');
tap_t_assert(1 === preg_match('/<div class="tap-itin-head">.*?<h1>/s', $itin_html), 'itinerary header uses H1 inside .tap-itin-head');
tap_t_assert(false === strpos($itin_php, '<h2><?php echo $atts[\'title\']'), 'itinerary header no longer uses H2');
tap_t_assert(false !== strpos($theme_css, 'body:has(.tap-itin-head) .tap-page-header { display: none; }'), 'generic page header is hidden for the itinerary on all viewports');

/* --- 5) generated blog covers -------------------------------------------------- */
foreach (['home' => $home_tpl, 'index' => $blog_tpl] as $label => $src) {
    tap_t_assert(false !== strpos($src, 'tap-cover-'), 'generated blog covers are skipped in: ' . $label);
}
tap_t_assert(false !== strpos($blog_tpl, '$is_generated_cover'), 'blog index helper detects generated covers');

/* --- 6) CSS contracts ---------------------------------------------------------- */
foreach ([
    '.tap-landing-cta-card .tap-btn-ghost',
    '.tap-landing-hero-scrim',
    '.tap-blog-hero { position: relative; overflow: hidden; min-height: 320px; display: flex; align-items: center; background: linear-gradient(135deg, #0f766e 0%, #0f172a 100%); }',
    '.tap-blog-hero .tap-hero-overlay, .tap-blog-hero .tap-blog-hero-overlay { background: linear-gradient(180deg, rgba(0,0,0,.5) 0%, rgba(0,0,0,.65) 100%); }',
    'html.dark .tap-post-share-btn',
    'html.dark .tap-post-newsletter',
    'html.dark .tap-blog-featured-kicker',
    'html.dark .tap-skip-link',
] as $needle) {
    tap_t_assert(false !== strpos($theme_css, $needle), 'theme CSS contains: ' . $needle);
}
foreach ([
    '.tap-badge-success { background: var(--tap-success-bg); color: var(--tap-success-dark); }',
    '.tap-acc-stars { color: #b45309;',
    '.tap-review-stars-read { color: var(--tap-primary-text);',
    'scrollbar-width: none; -ms-overflow-style: none; -webkit-overflow-scrolling: touch; }',
    'html.dark .tap-search-type-chip.is-active { background: var(--tap-primary-dark);',
    '.tap-plans-page { padding-top:',
    'text-transform: uppercase; color: var(--tap-secondary-dark); }',
    '.tap-destmap .marker-cluster.marker-cluster-small div { background: #0f766e; }',
    '.tap-destmap .marker-cluster.marker-cluster-medium div { background: #115e59; }',
    '.tap-destmap .marker-cluster.marker-cluster-large div { background: #064e3b; }',
    '.tap-listing-qs-dates-btn { min-height: 40px; display: inline-flex; align-items: center; }',
    'html.dark .tap-badge-success {',
    'html.dark .tap-spot-block--conservation {',
    'html.dark .leaflet-control-attribution {',
    'html.dark .tap-acc-stars { color: #fbbf24; }',
    'html.dark .tap-itin-eyebrow { color: #fbbf24; }',
    'html.dark .tap-destmap-item-price { color: #fbbf24; }',
] as $needle) {
    tap_t_assert(false !== strpos($public_css, $needle), 'public CSS contains: ' . $needle);
}
tap_t_assert(false !== strpos($social_css, '.tap-social-stars { color: #b45309;') && false !== strpos($social_css, 'html.dark .tap-social-stars { color: #fbbf24; }'), 'social stars keep contrast in light and dark');
tap_t_assert(false !== strpos($tours_tpl, 'html.dark .tap-tours-filter-note{color:#94a3b8;}'), 'tours filter note has a dark-mode color');
tap_t_assert(false !== strpos($tours_tpl, '@media (max-width:768px){') && false !== strpos($tours_tpl, '.tap-tours-sort{font-size:16px;}'), 'tours controls keep 16px up to 768px');

$_GET = [];
wp_set_current_user($orig_uid);
tap_t_finish();
