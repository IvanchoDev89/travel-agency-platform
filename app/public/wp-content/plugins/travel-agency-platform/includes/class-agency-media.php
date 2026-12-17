<?php
defined('ABSPATH') || exit;

/**
 * Agency listing media: the upload handler, the media sideload used by the\n * listing and room savers, and the attachment/url helpers behind them. Split\n * from TAP_Ajax so the write handlers stay in one auditable file.
 */
class TAP_Agency_Media {
    public static function agency_upload_image() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Debes iniciar sesión para subir imágenes.', 'travel-agency-platform')], 403);
        }
        $user_id = get_current_user_id();
        if (!user_can($user_id, 'upload_files') && !user_can($user_id, 'manage_options')) {
            wp_send_json_error(['message' => __('Tu cuenta no tiene permiso para subir imágenes.', 'travel-agency-platform')], 403);
        }

        $listing_type = isset($_POST['listing_type']) ? sanitize_key(wp_unslash($_POST['listing_type'])) : 'tap_accommodation';
        $listing_id   = isset($_POST['listing_id']) ? absint($_POST['listing_id']) : 0;
        if ($listing_id && !TAP_Listing_Access::agency_owns_listing($listing_id, $listing_type)) {
            wp_send_json_error(['message' => __('Solo puedes adjuntar imágenes a tus propios listados.', 'travel-agency-platform')], 403);
        }

        // Unit images are parented to the unit, but ownership is always checked
        // against the accommodation they belong to.
        $parent_id = isset($_POST['parent_id']) ? absint($_POST['parent_id']) : 0;
        if ($parent_id && $parent_id !== $listing_id) {
            $parent_ok = 'tap_room' === get_post_type($parent_id)
                && (int) get_post_meta($parent_id, '_tap_room_accommodation_id', true) === $listing_id;
            if (!$parent_ok) {
                wp_send_json_error(['message' => __('No puedes adjuntar imágenes a esa unidad.', 'travel-agency-platform')], 403);
            }
        } else {
            $parent_id = $listing_id;
        }

        if (empty($_FILES['file']) || !is_array($_FILES['file'])) {
            wp_send_json_error(['message' => __('No se recibió ningún archivo.', 'travel-agency-platform')]);
        }

        $error = isset($_FILES['file']['error']) ? (int) $_FILES['file']['error'] : UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE   => __('La imagen supera el tamaño permitido por el servidor.', 'travel-agency-platform'),
                UPLOAD_ERR_FORM_SIZE  => __('La imagen supera el tamaño permitido.', 'travel-agency-platform'),
                UPLOAD_ERR_PARTIAL    => __('La imagen se subió incompleta. Intenta de nuevo.', 'travel-agency-platform'),
                UPLOAD_ERR_NO_FILE    => __('No se seleccionó ningún archivo.', 'travel-agency-platform'),
                UPLOAD_ERR_NO_TMP_DIR => __('Error del servidor: no hay carpeta temporal.', 'travel-agency-platform'),
                UPLOAD_ERR_CANT_WRITE => __('Error del servidor: no se pudo escribir el archivo.', 'travel-agency-platform'),
                UPLOAD_ERR_EXTENSION  => __('Una extensión de PHP bloqueó la subida.', 'travel-agency-platform'),
            ];
            wp_send_json_error(['message' => $messages[$error] ?? __('No se pudo subir la imagen.', 'travel-agency-platform')]);
        }

        $result = self::store_uploaded_image($_FILES['file'], $parent_id);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success($result);
    }


    public static function store_uploaded_image($file, $parent_id = 0) {
        $file = (array) $file;
        $name = isset($file['name']) ? sanitize_file_name((string) $file['name']) : '';
        $tmp  = isset($file['tmp_name']) ? (string) $file['tmp_name'] : '';

        if ('' === $name || '' === $tmp || !file_exists($tmp)) {
            return new WP_Error('tap_upload_missing', __('No se recibió ningún archivo.', 'travel-agency-platform'));
        }

        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, self::allowed_image_extensions(), true)) {
            return new WP_Error('tap_upload_type', __('Formato no permitido. Usa JPG, PNG, WEBP o GIF.', 'travel-agency-platform'));
        }

        $max   = self::agency_image_max_bytes();
        $bytes = isset($file['size']) && (int) $file['size'] > 0 ? (int) $file['size'] : (int) filesize($tmp);
        if ($max > 0 && $bytes > $max) {
            return new WP_Error('tap_upload_size', sprintf(
                /* translators: %s: formatted size limit */
                __('La imagen supera el tamaño máximo permitido (%s).', 'travel-agency-platform'),
                size_format($max)
            ));
        }

        // Verify it really is an image (blocks renamed executables).
        $check = wp_check_filetype_and_ext($tmp, $name);
        $mime  = !empty($check['type']) ? $check['type'] : '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return new WP_Error('tap_upload_invalid', __('El archivo no es una imagen válida.', 'travel-agency-platform'));
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $parent_id  = (int) $parent_id;
        $file_array = [
            'name'     => $name,
            'type'     => $mime,
            'tmp_name' => $tmp,
            'error'    => 0,
            'size'     => $bytes,
        ];

        $overrides = ['test_form' => false];
        if (function_exists('is_uploaded_file') && is_uploaded_file($tmp)) {
            $handled = wp_handle_upload($file_array, $overrides);
            if (isset($handled['error']) && !is_numeric($handled['error'])) {
                return $handled;
            }
            $file_array['tmp_name'] = $handled['file'];
        }

        $att_id = media_handle_sideload($file_array, $parent_id);
        if (is_wp_error($att_id)) {
            return $att_id;
        }

        $meta = wp_get_attachment_metadata($att_id);
        $url  = wp_get_attachment_url($att_id);
        return [
            'attachment_id' => (int) $att_id,
            'url'           => $url ? $url : '',
            'thumb'         => wp_get_attachment_image_url($att_id, 'medium') ?: $url,
            'width'         => isset($meta['width']) ? (int) $meta['width'] : 0,
            'height'        => isset($meta['height']) ? (int) $meta['height'] : 0,
        ];
    }


    /** Pure update used by the AJAX handler (and directly by E2E suites). */
    public static function update_attachment_meta($id, array $input) {
        if (isset($input['alt'])) {
            update_post_meta((int) $id, '_wp_attachment_image_alt', sanitize_text_field(wp_unslash($input['alt'])));
        }
        if (isset($input['title'])) {
            wp_update_post(['ID' => (int) $id, 'post_title' => sanitize_text_field(wp_unslash($input['title']))]);
        }
    }

    /** Pure delete used by the AJAX handler (and directly by E2E suites). */
    public static function delete_owned_attachment($id) {
        return wp_delete_attachment((int) $id, true);
    }

    /** True when the current user may manage this attachment. */
    public static function owns_attachment($attachment_id) {
        $att = get_post((int) $attachment_id);
        if (!$att || 'attachment' !== $att->post_type) {
            return false;
        }
        $uid = get_current_user_id();
        if ($uid <= 0) {
            return false;
        }
        if (user_can($uid, 'manage_options')) {
            return true;
        }
        if ((int) $att->post_author === $uid) {
            return true;
        }
        // Teammates of the same agency can manage each other's media.
        $author_agency = self::agency_id_for_user((int) $att->post_author);
        $caller_agency = self::agency_id_for_user($uid);
        return $author_agency > 0 && $author_agency === $caller_agency;
    }

    /** Resolve the attachment ids the current agency may browse. */
    public static function agency_media_author_ids() {
        $uid = get_current_user_id();
        $author_ids = [$uid];
        $agency = self::agency_id_for_user($uid);
        if ($agency) {
            foreach (get_users([
                'meta_key' => '_tap_agency_id', 'meta_value' => (int) $agency,
                'fields' => 'ids', 'number' => 200,
            ]) as $teammate) {
                $author_ids[] = (int) $teammate;
            }
            foreach (get_posts([
                'post_type' => 'tap_agency', 'post_status' => 'any', 'posts_per_page' => 1,
                'meta_key' => '_tap_agency_user_id', 'meta_value' => (int) $agency, 'fields' => 'ids',
            ]) as $owner) {
                $author_ids[] = (int) get_post_meta($owner, '_tap_agency_user_id', true);
            }
        }
        return array_values(array_unique(array_filter(array_map('intval', $author_ids))));
    }

    /** Pure data layer for the library picker (no wp_send_json). */
    public static function list_agency_media() {
        $ids = get_posts([
            'post_type' => 'attachment', 'post_status' => 'inherit',
            'post_mime_type' => 'image', 'author' => implode(',', self::agency_media_author_ids()),
            'posts_per_page' => 100, 'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids',
        ]);
        $items = [];
        foreach ($ids as $id) {
            $url = wp_get_attachment_url($id);
            if (!$url) { continue; }
            $items[] = [
                'id'    => (int) $id,
                'url'   => $url,
                'thumb' => wp_get_attachment_image_url($id, 'medium') ?: $url,
                'alt'   => (string) get_post_meta($id, '_wp_attachment_image_alt', true),
                'title' => (string) get_post_field('post_title', $id),
            ];
        }
        return $items;
    }

    /** List the current agency's images for the "choose from library" picker. */
    public static function agency_media_library() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!is_user_logged_in() || (!user_can(get_current_user_id(), 'upload_files') && !user_can(get_current_user_id(), 'manage_options'))) {
            wp_send_json_error(['message' => __('No tienes permiso para gestionar imágenes.', 'travel-agency-platform')], 403);
        }
        wp_send_json_success(['items' => self::list_agency_media()]);
    }

    /** Logged-in user with upload capability. */
    private static function can_manage_media() {
        $uid = get_current_user_id();
        return $uid > 0 && (user_can($uid, 'upload_files') || user_can($uid, 'manage_options'));
    }

    /** Update alt text / title of an attachment owned by the agency. */
    public static function agency_media_update() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!self::can_manage_media()) {
            wp_send_json_error(['message' => __('No tienes permiso para gestionar imágenes.', 'travel-agency-platform')], 403);
        }
        $id = absint($_POST['attachment_id'] ?? 0);
        if (!$id || !self::owns_attachment($id)) {
            wp_send_json_error(['message' => __('No puedes editar esta imagen.', 'travel-agency-platform')], 403);
        }
        self::update_attachment_meta($id, $_POST);
        wp_send_json_success(['message' => __('Imagen actualizada.', 'travel-agency-platform')]);
    }

    /** Delete an attachment owned by the agency. */
    public static function agency_media_delete() {
        check_ajax_referer('tap_front_dash_nonce', 'nonce');
        if (!self::can_manage_media()) {
            wp_send_json_error(['message' => __('No tienes permiso para gestionar imágenes.', 'travel-agency-platform')], 403);
        }
        $id = absint($_POST['attachment_id'] ?? 0);
        if (!$id || !self::owns_attachment($id)) {
            wp_send_json_error(['message' => __('No puedes borrar esta imagen.', 'travel-agency-platform')], 403);
        }
        self::delete_owned_attachment($id);
        wp_send_json_success(['message' => __('Imagen eliminada.', 'travel-agency-platform')]);
    }

    public static function agency_image_max_bytes() {
        return (int) apply_filters('tap_agency_image_max_bytes', 8 * MB_IN_BYTES);
    }


    public static function allowed_image_extensions() {
        return apply_filters('tap_allowed_image_extensions', ['jpg', 'jpeg', 'png', 'webp', 'gif']);
    }


    public static function sideload_image($url) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $url = esc_url_raw(trim((string) $url));
        if (!$url || !self::url_is_public_host($url)) {
            return 0;
        }

        // SSRF-safe: resolve+pin the validated IP (no redirects) instead of
        // download_url(), which re-resolves the host (DNS-rebind TOCTOU).
        $fetched = class_exists('TAP_ICal_Import')
            ? TAP_ICal_Import::fetch_binary($url, 15)
            : new WP_Error('no_fetcher', __('Descarga no disponible.', 'travel-agency-platform'));
        if (is_wp_error($fetched) || empty($fetched['body'])) {
            return 0;
        }
        $tmp = wp_tempnam('tap-sideload-');
        if (!$tmp || false === file_put_contents($tmp, $fetched['body'])) {
            if ($tmp) @unlink($tmp);
            return 0;
        }

        $parse = wp_parse_url($url);
        $name  = !empty($parse['path']) ? basename($parse['path']) : '';
        $file_array = [
            'name'     => $name ? sanitize_file_name($name) : 'tap-image.jpg',
            'tmp_name' => $tmp,
        ];

        $att_id = media_handle_sideload($file_array, 0);
        if (is_wp_error($att_id)) {
            @unlink($tmp);
            return 0;
        }
        return (int) $att_id;
    }


    public static function is_public_ip($ip) {
        $long = ip2long((string) $ip);
        if (false === $long) {
            return false;
        }
        // 100.64.0.0/10 (CGNAT / cloud metadata) is not in the standard ranges.
        if ($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255')) {
            return false;
        }
        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }


    public static function url_is_public_host($url) {
        $host = wp_parse_url((string) $url, PHP_URL_HOST);
        if (!$host || !wp_http_validate_url((string) $url)) {
            return false;
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP);
        if ($ip) {
            return self::is_public_ip($ip);
        }

        $resolved = gethostbynamel((string) $host);
        $ips = is_array($resolved) ? $resolved : [];
        // IPv6 (AAAA) records.
        $v6 = @dns_get_record($host, DNS_AAAA);
        if (is_array($v6)) {
            foreach ($v6 as $r) {
                if (!empty($r['ipv6'])) {
                    $ips[] = $r['ipv6'];
                }
            }
        }
        if (empty($ips)) {
            return false;
        }
        foreach ($ips as $address) {
            if (!self::is_public_ip($address)) {
                return false;
            }
        }
        return true;
    }


    public static function attachments_by_url($ids) {
        $map = [];
        foreach ((array) $ids as $id) {
            $url = wp_get_attachment_url((int) $id);
            if ($url) {
                $map[$url] = (int) $id;
            }
        }
        return $map;
    }


    /**
     * Filter attachment ids sent by the front-end uploader. Images owned by
     * the current user (or admins) are accepted, plus two safe exceptions so
     * a save never silently drops media: images already referenced by the
     * listing being edited, and images uploaded by a teammate of the same
     * agency. Other agencies' media stays blocked.
     *
     * @param mixed $raw       Array or comma separated list of attachment ids.
     * @param int   $limit     Max number of ids to keep (0 = unlimited).
     * @param int   $context_id Post (listing or room) the ids are saved into.
     * @return array<int,int> Ids as values, keyed by id.
     */
    public static function usable_attachment_ids($raw, $limit = 0, $context_id = 0) {
        $ids = is_array($raw) ? $raw : explode(',', (string) $raw);
        $uid = get_current_user_id();
        $is_admin = user_can($uid, 'manage_options');
        $out = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if (!$id || isset($out[$id])) {
                continue;
            }
            $att = get_post($id);
            if (!$att || 'attachment' !== $att->post_type) {
                continue;
            }
            if (0 !== strpos((string) get_post_mime_type($id), 'image/')) {
                continue;
            }
            if (!$is_admin && (int) $att->post_author !== $uid && !self::may_reuse_attachment($att, $uid, $context_id)) {
                continue;
            }
            $out[$id] = $id;
            if ($limit > 0 && count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /**
     * A foreign-authored image may still be kept when the listing already
     * uses it (the resubmitted gallery would otherwise drop it) or when its
     * author belongs to the same agency as the current user.
     */
    private static function may_reuse_attachment($att, $uid, $context_id) {
        $context_id = (int) $context_id;
        if ($context_id) {
            // Only trust the listing's own media if the caller actually owns it.
            $caller_agency = self::agency_id_for_user((int) $uid);
            $listing_agency = 0;
            foreach (['_tap_acc_agency_id', '_tap_tour_agency_id'] as $ak) {
                $v = (int) get_post_meta($context_id, $ak, true);
                if ($v > 0) { $listing_agency = $v;
break; }
            }
            if ($caller_agency > 0 && $listing_agency > 0 && $caller_agency === $listing_agency) {
                if ((int) get_post_thumbnail_id($context_id) === (int) $att->ID) {
                    return true;
                }
                $gallery_keys = ['_tap_acc_gallery', '_tap_room_gallery', '_tap_tour_gallery', '_tap_trans_gallery', '_tap_car_gallery', '_tap_boat_gallery', '_tap_pkg_gallery', '_tap_eq_gallery'];
                foreach ($gallery_keys as $gallery_key) {
                    $gallery = (string) get_post_meta($context_id, $gallery_key, true);
                    if ('' !== $gallery && in_array((string) $att->ID, array_map('trim', explode(',', $gallery)), true)) {
                        return true;
                    }
                }
            }
        }
        $author_agency = self::agency_id_for_user((int) $att->post_author);
        $caller_agency = self::agency_id_for_user((int) $uid);
        return $author_agency > 0 && $author_agency === $caller_agency;
    }

    /**
     * Agency post id that manages a user: staff meta first, then the agency
     * post owned by the user. 0 when the user belongs to no agency.
     */
    private static function agency_id_for_user($user_id) {
        if ($user_id <= 0) {
            return 0;
        }
        $staff = (int) get_user_meta($user_id, '_tap_agency_id', true);
        if ($staff > 0 && 'tap_agency' === get_post_type($staff)) {
            return $staff;
        }
        $posts = get_posts([
            'post_type'      => 'tap_agency',
            'post_status'    => 'any',
            'meta_key'       => '_tap_agency_user_id',
            'meta_value'     => $user_id,
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);
        return $posts ? (int) $posts[0] : 0;
    }
}
