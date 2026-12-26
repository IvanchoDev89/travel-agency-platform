<?php
/**
 * Regenerate the auto-generated `tap-cover-*.jpg` placeholder covers.
 *
 * The original generated covers baked the full post title at a huge fixed
 * size, so long titles were clipped ("...al Ama... r"). This redraws each
 * cover keeping its original gradient palette, with the title wrapped and
 * fitted inside the canvas.
 *
 * Usage:
 *   wp --path=<wordpress> eval-file tools/regenerate-covers.php
 *   TAP_COVERS_DRY_RUN=1 wp --path=<wordpress> eval-file tools/regenerate-covers.php
 *
 * After running, regenerate the attachment sizes, e.g.:
 *   wp media regenerate --yes <attachment ids...>
 */
if (!defined('ABSPATH') || !function_exists('get_attached_file')) {
    fwrite(STDERR, "Run this through WP-CLI: wp eval-file tools/regenerate-covers.php\n");
    return;
}

$dry_run = (bool) getenv('TAP_COVERS_DRY_RUN');
$font_candidates = [
    '/usr/share/fonts/truetype/crosextra/Carlito-Bold.ttf',
    '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
    '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
];
$font = '';
foreach ($font_candidates as $candidate) {
    if (is_readable($candidate)) {
        $font = $candidate;
        break;
    }
}
if ('' === $font || !function_exists('imagettftext')) {
    echo "GD with a TTF font is required.\n";
    return;
}

/**
 * Wrap a title into at most $max_lines lines for a given font size.
 *
 * @return string[]|null
 */
$wrap = static function ($text, $size, $font, $max_width, $max_lines) {
    $words = preg_split('/\s+/u', trim((string) $text));
    $lines = [];
    $current = '';
    foreach ($words as $word) {
        $try = '' === $current ? $word : $current . ' ' . $word;
        $box = imagettfbbox($size, 0, $font, $try);
        $width = abs($box[2] - $box[0]);
        if ($width <= $max_width || '' === $current) {
            $current = $try;
        } else {
            $lines[] = $current;
            $current = $word;
            if (count($lines) >= $max_lines) {
                return null;
            }
        }
    }
    if ('' !== $current) {
        $lines[] = $current;
    }
    return count($lines) <= $max_lines ? $lines : null;
};

$ids = get_posts([
    'post_type'      => 'attachment',
    'post_status'    => 'inherit',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'meta_query'     => [['key' => '_wp_attached_file', 'value' => 'tap-cover-', 'compare' => 'LIKE']],
]);

$done = 0;
$skipped = 0;
foreach ($ids as $attachment_id) {
    $file = get_attached_file((int) $attachment_id);
    if (!$file || !is_readable($file) || 0 !== strpos(basename($file), 'tap-cover-') || !preg_match('/\.jpe?g$/i', $file)) {
        continue;
    }
    $im = @imagecreatefromjpeg($file);
    if (!$im) {
        $skipped++;
        continue;
    }
    $w = imagesx($im);
    $h = imagesy($im);

    // Keep the original palette: sample the top-left and lower-middle colors.
    $sample = static function ($im, $x, $y) {
        $c = imagecolorat($im, $x, $y);
        return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
    };
    $c1 = $sample($im, 8, 8);
    $c2 = $sample($im, (int) ($w / 2), (int) ($h * 0.8));
    imagedestroy($im);

    // Attachment titles are the file slug ("tap-cover-kayak-...-Qm3T").
    // Prefer the real post title, else humanize the slug.
    $title = '';
    $parent = (int) wp_get_post_parent_id((int) $attachment_id);
    if ($parent) {
        $title = trim(wp_strip_all_tags((string) get_the_title($parent)));
    }
    if ('' === $title) {
        $base_slug = preg_replace('/^tap-cover-/', '', pathinfo($file, PATHINFO_FILENAME));
        $base_slug = preg_replace('/-[A-Za-z0-9]{4}$/', '', (string) $base_slug);
        global $wpdb;
        $match_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_status = 'publish' AND post_type NOT IN ('attachment', 'revision') ORDER BY ID ASC LIMIT 1",
            $base_slug
        ));
        if ($match_id) {
            $title = trim(wp_strip_all_tags((string) get_the_title($match_id)));
        }
        if ('' === $title) {
            $title = str_replace('-e28694-', ' – ', (string) $base_slug);
            $title = ucfirst(str_replace('-', ' ', $title));
        }
    }
    if ('' === $title) {
        $title = get_bloginfo('name');
    }

    // Gradient background (vertical), same palette as the original.
    $canvas = imagecreatetruecolor($w, $h);
    for ($y = 0; $y < $h; $y++) {
        $t = $y / max(1, $h - 1);
        $r = (int) round($c1[0] + ($c2[0] - $c1[0]) * $t);
        $g = (int) round($c1[1] + ($c2[1] - $c1[1]) * $t);
        $b = (int) round($c1[2] + ($c2[2] - $c1[2]) * $t);
        $col = imagecolorallocate($canvas, $r, $g, $b);
        imageline($canvas, 0, $y, $w, $y, $col);
    }

    // Soft decorative circles (same vibe as the originals).
    $glow = imagecolorallocatealpha($canvas, 255, 255, 255, 104);
    imagefilledellipse($canvas, (int) ($w * 0.88), (int) ($h * 0.12), (int) ($w * 0.42), (int) ($w * 0.42), $glow);
    $glow2 = imagecolorallocatealpha($canvas, 255, 255, 255, 110);
    imagefilledellipse($canvas, (int) ($w * 0.08), (int) ($h * 0.92), (int) ($w * 0.26), (int) ($w * 0.26), $glow2);

    // Fit the title: try decreasing font sizes until it fits in 3 lines.
    $max_width = (int) ($w * 0.84);
    $lines = null;
    $font_size = 56;
    for ($size = 56; $size >= 26; $size -= 2) {
        $lines = $wrap($title, $size, $font, $max_width, 3);
        if (null !== $lines) {
            $font_size = $size;
            break;
        }
    }
    if (null === $lines) {
        $lines = [$title];
        $font_size = 22;
    }

    $white = imagecolorallocate($canvas, 255, 255, 255);
    $line_height = (int) round($font_size * 1.22);
    $total_height = count($lines) * $line_height;
    $start_y = (int) round(($h - $total_height) / 2) + $font_size;
    foreach ($lines as $i => $line) {
        $box = imagettfbbox($font_size, 0, $font, $line);
        $text_width = abs($box[2] - $box[0]);
        $x = (int) round(($w - $text_width) / 2);
        $y = $start_y + $i * $line_height;
        imagettftext($canvas, $font_size, 0, $x, $y, $white, $font, $line);
    }

    // Footer brand.
    $brand = (string) get_bloginfo('name');
    if ('' === $brand) {
        $brand = rtrim(preg_replace('#^https?://#', '', home_url('/')), '/');
    }
    $brand_size = 26;
    $box = imagettfbbox($brand_size, 0, $font, $brand);
    $bx = (int) round(($w - abs($box[2] - $box[0])) / 2);
    imagettftext($canvas, $brand_size, 0, $bx, $h - 42, $white, $font, $brand);

    if (!$dry_run) {
        imagejpeg($canvas, $file, 82);
    }
    imagedestroy($canvas);
    $done++;
    echo ($dry_run ? '[dry-run] ' : '') . "cover #{$attachment_id}: {$title} (" . count($lines) . " lines, {$font_size}px)\n";
}
echo "covers processed={$done} skipped={$skipped}\n";
