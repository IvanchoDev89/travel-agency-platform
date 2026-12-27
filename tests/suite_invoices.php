<?php
/**
 * suite_invoices.php — invoices are self-contained, complete and styled.
 * FUNCTIONAL: real issue -> snapshot -> deleted booking -> HTML + PDF.
 * Run: wp --path="<site>/app/public" eval-file tests/suite_invoices.php
 */
require_once __DIR__ . '/bootstrap.php';

global $wpdb;
$orig_uid = get_current_user_id();
$admin = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ids']);
if ($admin) { wp_set_current_user((int) $admin[0]); }

$sfx = wp_generate_password(6, false);
$agency_id = tap_t_test_agency();

/* --- service + booking with full billing data -------------------------------- */
$service_id = wp_insert_post([
    'post_type' => 'tap_tour', 'post_status' => 'publish',
    'post_title' => 'Tour factura E2E ' . $sfx,
]);
$code = 'TAP-FACT-' . strtoupper($sfx);
$bid = tap_t_seed_booking([
    'booking_code' => $code,
    'agency_id'    => $agency_id,
    'service_type' => 'tap_tour',
    'service_id'   => (int) $service_id,
    'guest_name'   => 'Huésped Factura ' . $sfx,
    'guest_email'  => 'factura-' . strtolower($sfx) . '@example.test',
    'total_amount' => 123.45,
    'currency'     => 'EUR',
    'check_in'     => '2026-12-01',
    'check_out'    => '2026-12-05',
    'nights'       => 4,
    'adults'       => 2,
]);

$inv_id = TAP_Invoices::issue($bid);
tap_t_assert(is_int($inv_id) && $inv_id > 0, 'issue() creates an invoice');
$inv = TAP_Invoices::get($inv_id);
tap_t_assert('EUR' === $inv->currency, 'invoice keeps its own currency');

/* --- snapshot is frozen at issue time ---------------------------------------- */
$snap = json_decode((string) $inv->snapshot, true);
tap_t_assert(is_array($snap), 'invoice stores a data snapshot');
tap_t_assert($code === ($snap['booking_code'] ?? ''), 'snapshot has the booking code');
tap_t_assert(false !== strpos((string) ($snap['guest_name'] ?? ''), $sfx), 'snapshot has the guest name');
tap_t_assert(false !== strpos((string) ($snap['service_title'] ?? ''), $sfx), 'snapshot has the service title');
tap_t_assert('EUR' === ($snap['currency'] ?? ''), 'snapshot has the invoice currency');

/* --- simulate the real failure: booking + listing deleted -------------------- */
$wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => $bid]);
wp_delete_post((int) $service_id, true);

$html = TAP_Invoices::render_html($inv_id);
tap_t_assert(false !== strpos($html, $code), 'deleted booking: HTML still shows the booking code');
tap_t_assert(false !== strpos($html, $sfx), 'deleted booking: HTML still shows guest and service');
tap_t_assert(false !== strpos($html, 'Datos de facturación'), 'HTML has a billing-details section');
tap_t_assert(false !== strpos($html, 'Detalle del servicio'), 'HTML has a service-detail section');
tap_t_assert(false !== strpos($html, 'tap-invoice-brand'), 'HTML renders the styled brand band');
tap_t_assert(false !== strpos($html, 'tap-invoice-total'), 'HTML renders the highlighted total');
tap_t_assert(false === strpos($html, 'Los datos de la reserva original'), 'no missing-data notice when snapshot is complete');
tap_t_assert(false !== strpos($html, '&euro;') || false !== strpos($html, '€'), 'HTML uses the invoice currency, not the site default');

/* --- PDF is styled and self-contained ---------------------------------------- */
$before = (string) $wpdb->get_var($wpdb->prepare("SELECT pdf_url FROM {$wpdb->prefix}tap_invoices WHERE id=%d", $inv_id));
$ref = TAP_Invoices::generate_pdf($inv_id);
tap_t_assert('' !== $ref, 'generate_pdf() returns a private reference');
tap_t_assert(0 === strpos($ref, 'tap-private/invoices/'), 'generate_pdf() stores the PDF under tap-private/invoices');
tap_t_assert(false === strpos($ref, 'http') && false === strpos($ref, 'wp-content/uploads/'), 'generate_pdf() never returns a public URL');
$inv_row = TAP_Invoices::get($inv_id);
$path = TAP_Invoices::pdf_path($inv_row);
tap_t_assert('' !== $path && is_file($path), 'PDF file exists in the private directory');
$public_old = trailingslashit(wp_upload_dir()['basedir']) . gmdate('Y/m', strtotime((string) $inv_row->issued_at)) . '/factura-' . $inv_row->invoice_number . '.pdf';
tap_t_assert(!file_exists($public_old), 'no PDF is written to the public uploads tree');
if ('' !== $ref) {
    $bytes = '';
    if ('' !== $path && is_file($path)) { $bytes = (string) file_get_contents($path); }
    tap_t_assert(false !== strpos($bytes, '/F2'), 'PDF embeds the bold font');
    tap_t_assert(false !== strpos($bytes, 're f'), 'PDF draws filled style bands');
    tap_t_assert(false !== strpos($bytes, 'RG'), 'PDF draws rules');
    tap_t_assert(false !== strpos($bytes, $code), 'PDF contains the booking code');
    tap_t_assert(strlen($bytes) > 1500, 'PDF is richer than the old plain-text one (' . strlen($bytes) . ' bytes)');
    if ('' !== $path && file_exists($path)) { wp_delete_file($path); }
    $wpdb->update($wpdb->prefix . 'tap_invoices', ['pdf_url' => $before], ['id' => $inv_id]);
}

/* --- legacy public PDFs are migrated to private storage ---------------------- */
$legacy_number = 'TAP-20990101-' . str_pad((string) wp_rand(1, 9999), 4, '0', STR_PAD_LEFT);
$legacy_public_repo = trailingslashit(wp_upload_dir()['basedir']) . '2099/01';
wp_mkdir_p($legacy_public_repo);
$legacy_public = $legacy_public_repo . '/factura-' . $legacy_number . '.pdf';
file_put_contents($legacy_public, "%PDF-1.4\nlegacy public invoice\n%%EOF");
$wpdb->insert($wpdb->prefix . 'tap_invoices', [
    'booking_id' => 0, 'invoice_number' => $legacy_number,
    'amount' => 10, 'currency' => 'USD', 'status' => 'issued',
    'issued_at' => '2099-01-01 00:00:00',
    'pdf_url' => home_url('/wp-content/uploads/2099/01/factura-' . $legacy_number . '.pdf'),
]);
$legacy_id = (int) $wpdb->insert_id;
$opt_before = get_option('tap_invoice_pdfs_private', null);
delete_option('tap_invoice_pdfs_private');
TAP_Invoices::migrate_public_pdfs(5000);
$legacy_row = TAP_Invoices::get($legacy_id);
$legacy_private = TAP_Invoices::pdf_path($legacy_row);
tap_t_assert(false === strpos((string) $legacy_row->pdf_url, 'http'), 'migration rewrites the stored public URL to a private reference');
tap_t_assert(0 === strpos((string) $legacy_row->pdf_url, 'tap-private/invoices/'), 'migration stores tap-private/invoices references');
tap_t_assert('' !== $legacy_private && is_file($legacy_private), 'migration moves the PDF into the private directory');
tap_t_assert(!file_exists($legacy_public), 'migration removes the public copy');
if ('' !== $legacy_private && file_exists($legacy_private)) { wp_delete_file($legacy_private); }
@rmdir(dirname($legacy_private));
@rmdir(dirname(dirname($legacy_private)));
@rmdir($legacy_public_repo);
@rmdir(dirname($legacy_public_repo));
$wpdb->delete($wpdb->prefix . 'tap_invoices', ['id' => $legacy_id]);
if (null === $opt_before) { delete_option('tap_invoice_pdfs_private'); } else { update_option('tap_invoice_pdfs_private', $opt_before, false); }

/* --- printable admin view isolates the invoice ------------------------------- */
$css = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/assets/css/admin-invoice.css');
tap_t_assert(false !== strpos($css, '@media print'), 'print stylesheet exists');
tap_t_assert(false !== strpos($css, '#wpadminbar'), 'print stylesheet hides the admin chrome');

/* --- the PDF button always regenerates the current layout -------------------- */
$invoices_src = (string) file_get_contents(dirname(__DIR__) . '/app/public/wp-content/plugins/travel-agency-platform/includes/class-invoices.php');
tap_t_assert(false !== strpos($invoices_src, "'tap_download_pdf_'"), 'PDF download link is nonce guarded');
tap_t_assert(false !== strpos($invoices_src, "add_action('admin_init', [__CLASS__, 'maybe_download_pdf'])"), 'PDF regeneration handler is hooked');
tap_t_assert(false === strpos($invoices_src, 'wp_safe_redirect(esc_url_raw($url))'), 'admin PDF download never redirects to a public file URL');
tap_t_assert(false !== strpos($invoices_src, 'function serve_pdf'), 'invoice PDFs are streamed from a private handler');
tap_t_assert(false !== strpos($invoices_src, 'function migrate_public_pdfs'), 'legacy public invoice PDFs have a migration');
ob_start();
TAP_Invoices::invoices_page();
$list_html = ob_get_clean();
tap_t_assert(false !== strpos($list_html, 'download_pdf='), 'list PDF button regenerates instead of serving stale bytes');

/* --- Hacienda placeholder is explicit and hookable -------------------------- */
$hacienda_orig = get_option('tap_hacienda_enabled', '0');
update_option('tap_hacienda_enabled', '1');
$hacienda_labels = array_column(TAP_Launch_Check::issues(), 'label');
tap_t_assert(in_array('Facturación electrónica Hacienda sin integración', $hacienda_labels, true), 'Launch Check flags Hacienda enabled without a provider hook');
$hacienda_bids = [];
foreach (['A', 'B'] as $hb_suffix) {
    $hacienda_bids[] = tap_t_seed_booking([
        'booking_code' => 'TAP-HAC' . $hb_suffix . '-' . strtoupper($sfx), 'agency_id' => $agency_id,
        'service_type' => 'tap_tour', 'service_id' => 0,
        'guest_name' => 'Huésped Hacienda ' . $hb_suffix . ' ' . $sfx, 'guest_email' => 'hacienda-' . strtolower($sfx) . '@example.test',
        'total_amount' => 50, 'currency' => 'CRC',
    ]);
}
$extra_invoices = [];
$hacienda_hook = function ($key, $inv_id, $booking) { return 'CLAVE-HACIENDA-' . (int) $inv_id; };
add_filter('tap_invoice_submit_hacienda', $hacienda_hook, 10, 3);
$inv_h = TAP_Invoices::issue($hacienda_bids[0]);
$extra_invoices[] = (int) $inv_h;
$row_h = TAP_Invoices::get($inv_h);
tap_t_assert($row_h && 'accepted' === $row_h->hacienda_status && 0 === strpos((string) $row_h->hacienda_key, 'CLAVE-HACIENDA-'), 'Hacienda provider hook can accept an invoice');
remove_filter('tap_invoice_submit_hacienda', $hacienda_hook, 10);
$inv_no = TAP_Invoices::issue($hacienda_bids[1]);
$extra_invoices[] = (int) $inv_no;
$row_no = TAP_Invoices::get($inv_no);
tap_t_assert($row_no && empty($row_no->hacienda_status), 'enabled Hacienda without a provider does not pretend to submit');
update_option('tap_hacienda_enabled', $hacienda_orig);

/* --- cleanup ----------------------------------------------------------------- */
$wpdb->delete($wpdb->prefix . 'tap_invoices', ['id' => $inv_id]);
foreach ($extra_invoices as $eid) { $wpdb->delete($wpdb->prefix . 'tap_invoices', ['id' => $eid]); }
foreach ($hacienda_bids as $hbid) { $wpdb->delete($wpdb->prefix . 'tap_bookings', ['id' => (int) $hbid]); }
tap_t_cleanup_test_consents();
wp_set_current_user($orig_uid);
tap_t_finish();
