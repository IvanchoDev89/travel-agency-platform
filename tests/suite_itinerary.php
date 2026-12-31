<?php
/**
 * suite_itinerary.php — itinerary builder (T3): taxonomy+price matching,
 * relaxed fallback, approved-agency exclusion, share view, i18n presence.
 */
require __DIR__ . '/bootstrap.php';

global $wpdb;
$pref = 'it_' . substr(md5(microtime(true)), 0, 6) . '_';

// ---- Presence & wiring ----
tap_t_assert(class_exists('TAP_Itinerary'), 'TAP_Itinerary loaded');
tap_t_assert(shortcode_exists('tap_itinerary_builder'), 'shortcode tap_itinerary_builder registered');
tap_t_assert(false !== has_action('wp_ajax_tap_itinerary_search'), 'wp_ajax_tap_itinerary_search hooked');
tap_t_assert(false !== has_action('wp_ajax_nopriv_tap_itinerary_search'), 'nopriv hook present');

$td = TAP_Itinerary::terms_data();
tap_t_assert(!empty($td['interests']), 'seeded tour types feed the interests step');
tap_t_assert(!empty($td['destinations']), 'CR location tree feeds the destinations step');
tap_t_assert(count($td['types']) >= 6, 'service type choices present');

// ---- param normalisation ----
$interestSlug = $td['interests'][0]['slug'];
$locTerm = get_terms(['taxonomy' => 'tap_location', 'hide_empty' => false]);
$locId = is_array($locTerm) && $locTerm ? (int) $locTerm[0]->term_id : 0;
tap_t_assert($locId > 0, 'a location term exists for fixtures');

$params = TAP_Itinerary::parse_params([
    'interests'  => [$interestSlug, 'no-such-interest'],
    'locations'  => [$locId, 'abc'],
    'min_price'  => '10',
    'max_price'  => '300',
]);
tap_t_assert($params['interests'] === [$interestSlug], 'bogus interest slug dropped');
tap_t_assert($params['locations'] === [$locId], 'bogus location dropped');
tap_t_assert($params['min_price'] === 10.0 && $params['max_price'] === 300.0, 'price band parsed');

// ---- fixtures: two agencies + services ----
function it_make_agency($title)
{
    $id = wp_insert_post(['post_type' => 'tap_agency', 'post_status' => 'publish', 'post_title' => $title]);
    return $id;
}
function it_make_service($title, $agency, $price, $active = '1')
{
    $id = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => $title]);
    update_post_meta($id, '_tap_tour_agency_id', $agency);
    update_post_meta($id, '_tap_tour_price_adult', $price);
    update_post_meta($id, '_tap_tour_is_active', $active);
    return $id;
}

$agOk   = it_make_agency($pref . 'Agencia OK');
$agNo   = it_make_agency($pref . 'Agencia Pendiente');
TAP_Approval::set_status($agOk, TAP_Approval::APPROVED);
TAP_Approval::set_status($agNo, TAP_Approval::PENDING);
TAP_Approval::reset_cache();

$s1 = it_make_service($pref . 'Tour 50', $agOk, 50);
$s2 = it_make_service($pref . 'Tour 150', $agOk, 150);
$s3 = it_make_service($pref . 'Tour sin tags', $agOk, 60);
$s4 = it_make_service($pref . 'Tour otro destino', $agOk, 80);
$s5 = it_make_service($pref . 'Tour caro', $agOk, 500);
$s6 = it_make_service($pref . 'Tour agencia pendiente', $agNo, 90);
$s7 = it_make_service($pref . 'Tour inactivo', $agOk, 120, '0');

$otherLocTerms = get_terms(['taxonomy' => 'tap_location', 'hide_empty' => false]);
$otherLoc = 0;
foreach ((array) $otherLocTerms as $t) {
    if ((int) $t->term_id !== $locId) { $otherLoc = (int) $t->term_id; break; }
}

wp_set_object_terms($s1, [$interestSlug], 'tap_tour_type');
wp_set_object_terms($s2, [$interestSlug], 'tap_tour_type');
wp_set_object_terms($s4, [$interestSlug], 'tap_tour_type');
wp_set_object_terms($s5, [$interestSlug], 'tap_tour_type');
wp_set_object_terms($s6, [$interestSlug], 'tap_tour_type');
wp_set_object_terms($s7, [$interestSlug], 'tap_tour_type');
wp_set_object_terms($s1, [$locId], 'tap_location');
wp_set_object_terms($s2, [$locId], 'tap_location');
wp_set_object_terms($s4, $otherLoc ? [$otherLoc] : [], 'tap_location');
wp_set_object_terms($s5, [$locId], 'tap_location');
wp_set_object_terms($s6, [$locId], 'tap_location');
wp_set_object_terms($s7, [$locId], 'tap_location');

// ---- strict matching ----
$strict = [
    'interests'  => [$interestSlug],
    'locations'  => [$locId],
    'min_price'  => null,
    'max_price'  => 300,
    'types'      => ['tap_tour'],
    'categories' => [],
];
$found = array_map(fn($p) => $p->ID, TAP_Itinerary::build_query($strict));
sort($found);
tap_t_assert($found === [$s1, $s2], 'strict query matches interest+location within price (got ' . implode(',', $found) . ')');
tap_t_assert(!in_array($s3, $found, true), 'untagged service excluded');
tap_t_assert(!in_array($s4, $found, true), 'other-destination service excluded');
tap_t_assert(!in_array($s5, $found, true), 'over-budget service excluded');
tap_t_assert(!in_array($s6, $found, true), 'pending-agency service excluded');
tap_t_assert(!in_array($s7, $found, true), 'inactive service excluded');

$wide = $strict; $wide['min_price'] = 90;
$foundWide = array_map(fn($p) => $p->ID, TAP_Itinerary::build_query($wide));
tap_t_assert(in_array($s2, $foundWide, true) && !in_array($s1, $foundWide, true), 'min price floors out cheaper tour');

// ---- relaxed keeps location+price, drops interests ----
$relaxed = array_map(fn($p) => $p->ID, TAP_Itinerary::build_query($strict, true));
sort($relaxed);
tap_t_assert($relaxed === [$s1, $s2], 'relaxed keeps location+price and drops interest (got ' . implode(',', $relaxed) . ')');

// ---- share view ----
$share = TAP_Itinerary::share_view($s1 . ',' . $s2 . ',999999,' . $s7);
tap_t_assert(false !== strpos($share, $pref . 'Tour 50'), 'share view lists selected service');
tap_t_assert(false !== strpos($share, $pref . 'Tour 150'), 'share view lists second service');
tap_t_assert(false === strpos($share, '999999'), 'share view ignores invalid ids');
tap_t_assert(false === strpos($share, $pref . 'Tour inactivo'), 'share view skips inactive service');
tap_t_assert(false !== strpos($share, 'Total estimado'), 'share view shows total');

$shareEmpty = TAP_Itinerary::share_view('0,abc');
tap_t_assert(false !== strpos($shareEmpty, 'vacío'), 'share view handles empty itinerario');

// ---- wizard renders ----
$GLOBALS['post'] = get_post($s1);
$_GET = [];
$wizard = TAP_Itinerary::render([]);
tap_t_assert(false !== strpos($wizard, 'data-itin-form'), 'wizard form rendered');
tap_t_assert(false !== strpos($wizard, 'tap-itin-side'), 'itinerary summary panel rendered');
tap_t_assert(false !== strpos($wizard, 'data-itin-view'), 'share-your-itinerary button present');
$itinJs = file_get_contents(__DIR__ . '/../app/public/wp-content/plugins/travel-agency-platform/assets/js/itinerary.js');
tap_t_assert(false !== strpos($itinJs, 'itin='), 'share URL scheme built by JS');
tap_t_assert(false === strpos($itinJs, 'box.innerHTML =') && false === strpos($itinJs, 'cat.innerHTML ='), 'itinerary JS renders chips through jQuery .html() (not .innerHTML on a jQuery object)');
tap_t_assert(false !== strpos($itinJs, "box.html(DATA.interests.map(") && false !== strpos($itinJs, 'box.html(list.map('), 'interests and destinations are rendered with .html()');
tap_t_assert(false !== strpos($itinJs, 'tapItinerary.currency_symbol') && false === strpos($itinJs, 'tapItinerary.currencySymbol'), 'itinerary JS reads the localized currency_symbol key');
$itin_data = TAP_Itinerary::terms_data();
$cat_names = array_column($itin_data['categories'], 'name');
tap_t_assert(in_array('Bienestar & Spa', $cat_names, true) && !in_array('Bienestar &amp; Spa', $cat_names, true), 'itinerary terms decode HTML entities in names');

// ---- i18n presence ----
TAP_Localization::set_lang('en');
$en = __('Mi itinerario', 'travel-agency-platform');
tap_t_assert('My itinerary' === $en, 'EN translation for Mi itinerario');
TAP_Localization::set_lang('es');
$es = __('Total estimado', 'travel-agency-platform');
tap_t_assert('Total estimado' === $es, 'ES identity for Total estimado');

// ---- shared itinerary: writes require auth, votes/comments validated --------
$collab_user = tap_t_make_subscriber();
$collab = TAP_Itinerary_Collab::create($collab_user, 'Collab E2E ' . $pref, [(int) $s1]);
tap_t_assert(!empty($collab['token']) && !empty($collab['id']), 'collaborative itinerary created');
$collab_token = (string) ($collab['token'] ?? '');
$collab_id = (int) ($collab['id'] ?? 0);

wp_set_current_user(0);
$anon_vote = tap_t_rest('POST', '/tap/v1/itinerary/vote', [
    'token' => $collab_token, 'service_id' => (int) $s1, 'email' => 'anon@example.test', 'vote' => 1,
]);
tap_t_assert('' !== tap_t_rest_error_code($anon_vote), 'anonymous itinerary vote is rejected');
$anon_comment = tap_t_rest('POST', '/tap/v1/itinerary/comment', [
    'token' => $collab_token, 'name' => 'Anon', 'comment' => 'spam',
]);
tap_t_assert('' !== tap_t_rest_error_code($anon_comment), 'anonymous itinerary comment is rejected');

wp_set_current_user($collab_user);
$bad_vote = tap_t_rest('POST', '/tap/v1/itinerary/vote', [
    'token' => $collab_token, 'service_id' => (int) $s1, 'vote' => 5,
]);
tap_t_assert('invalid' === tap_t_rest_error_code($bad_vote), 'out-of-range itinerary vote is rejected');
$foreign_vote = tap_t_rest('POST', '/tap/v1/itinerary/vote', [
    'token' => $collab_token, 'service_id' => 999999, 'vote' => 1,
]);
tap_t_assert('invalid' === tap_t_rest_error_code($foreign_vote), 'vote for a service outside the itinerary is rejected');
$good_vote = tap_t_rest('POST', '/tap/v1/itinerary/vote', [
    'token' => $collab_token, 'service_id' => (int) $s1, 'vote' => 1,
]);
tap_t_assert('' === tap_t_rest_error_code($good_vote), 'authenticated itinerary vote is accepted');
$good_comment = tap_t_rest('POST', '/tap/v1/itinerary/comment', [
    'token' => $collab_token, 'comment' => 'Buen plan',
]);
tap_t_assert('' === tap_t_rest_error_code($good_comment), 'authenticated itinerary comment is accepted');
$collab_read = tap_t_rest('GET', '/tap/v1/itinerary/' . $collab_token);
$collab_data = tap_t_rest_data($collab_read);
$first_comment = $collab_data['comments'][0] ?? [];
tap_t_assert(is_array($first_comment) && !empty($first_comment) && !array_key_exists('user_id', $first_comment), 'public itinerary comments do not expose user_id');
wp_set_current_user(0);

if ($collab_id) {
    $wpdb->delete(TAP_Itinerary_Collab::table_comments(), ['itinerary_id' => $collab_id]);
    $wpdb->delete(TAP_Itinerary_Collab::table_votes(), ['itinerary_id' => $collab_id]);
    $wpdb->delete(TAP_Itinerary_Collab::table_itineraries(), ['id' => $collab_id]);
}
if ($collab_user) { wp_delete_user((int) $collab_user); }

// ---- fixture listings are excluded from itinerary matches ----
$it_fixture = wp_insert_post(['post_type' => 'tap_tour', 'post_status' => 'publish', 'post_title' => 'Hotel de prueba ' . wp_generate_password(6, false)]);
update_post_meta($it_fixture, '_tap_tour_is_active', '1');
$it_rows = TAP_Itinerary::build_query(['types' => ['tap_tour'], 'min_price' => '0', 'max_price' => '999999']);
$it_ids = array_map(static function ($row) { return (int) $row->ID; }, $it_rows);
tap_t_assert(!empty($it_ids), 'itinerary returns matching services');
tap_t_assert(!in_array((int) $it_fixture, $it_ids, true), 'itinerary results exclude test/fixture listings');
$it_has_test_title = false;
foreach ($it_rows as $it_row) {
    foreach (TAP_Archive_Query::TEST_TITLE_PATTERNS as $it_pattern) {
        if (preg_match('/^' . str_replace('%', '.*', preg_quote($it_pattern, '/')) . '$/i', (string) $it_row->post_title)) {
            $it_has_test_title = true;
            break 2;
        }
    }
}
tap_t_assert(!$it_has_test_title, 'itinerary never returns fixture titles');
wp_delete_post($it_fixture, true);

// ---- cleanup ----
foreach ([$s1, $s2, $s3, $s4, $s5, $s6, $s7, $agOk, $agNo] as $id) {
    wp_delete_post($id, true);
}
tap_t_finish();