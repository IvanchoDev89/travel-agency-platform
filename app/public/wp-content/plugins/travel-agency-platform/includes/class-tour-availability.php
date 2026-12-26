<?php
defined('ABSPATH') || exit;

/**
 * Tour/experience availability: slots per date/time with capacity tracking.
 *
 * Reuses tap_daily_pricing extended with service_type/service_id/time_slot.
 * One row = one bookable slot (date + optional time window).
 */
class TAP_Tour_Availability {

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tap_daily_pricing';
    }

    /** List slots for a service in a date range. */
    public static function slots_for($service_type, $service_id, $from = '', $to = '') {
        global $wpdb;
        $t = self::table();
        $service_type = sanitize_key($service_type);
        $service_id = (int) $service_id;
        if (!$service_type || !$service_id) return [];
        // Free expired unpaid holds so their seats count as available again.
        if (class_exists('TAP_Booking')) {
            TAP_Booking::release_expired_holds(50, ['service_type' => $service_type, 'service_id' => $service_id]);
        }
        $where = 'WHERE service_type = %s AND service_id = %d';
        $params = [$service_type, $service_id];
        if ($from) { $where .= ' AND date >= %s';
$params[] = $from; }
        if ($to) { $where .= ' AND date <= %s';
$params[] = $to; }
        $sql = "SELECT * FROM {$t} {$where} ORDER BY date ASC, time_slot ASC";
        return $wpdb->get_results($wpdb->prepare($sql, $params)) ?: [];
    }

    /** Get a single slot by id. */
    public static function get_slot($id) {
        global $wpdb;
        $t = self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id = %d", (int) $id));
    }

    /**
     * Whether the service has at least one slot row (any date).
     *
     * Tours created before the slot ledger existed have no rows at all; those
     * must stay bookable through the legacy date+capacity path instead of
     * showing an empty, permanently disabled calendar.
     */
    public static function has_slots($service_type, $service_id) {
        global $wpdb;
        $t = self::table();
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$t} WHERE service_type = %s AND service_id = %d LIMIT 1",
            sanitize_key((string) $service_type),
            (int) $service_id
        ));
    }

    /**
     * Service-level capacity for a date/slot.
     *
     * `_tap_*_capacity` is the real per-date capacity. Legacy listings only
     * have the group size (`_tap_*_max_people`) or no capacity at all; using
     * max(1, missing_meta) made every one of those tours sell a single seat.
     * The default is filterable so an operator can change it without editing
     * every listing.
     */
    public static function service_capacity($service_id, $service_type = 'tap_tour') {
        $service_id = (int) $service_id;
        $prefix = 'tap_experience' === $service_type ? '_tap_exp_' : '_tap_tour_';
        $capacity = (int) get_post_meta($service_id, $prefix . 'capacity', true);
        if ($capacity <= 0) {
            $capacity = (int) get_post_meta($service_id, $prefix . 'max_people', true);
        }
        if ($capacity <= 0) {
            $capacity = (int) apply_filters('tap_default_service_capacity', 20, $service_id, $service_type);
        }
        $over_pct = max(0, (int) get_post_meta($service_id, '_tap_tour_overbooking_pct', true));
        if ($over_pct > 0) {
            $capacity = (int) ceil($capacity * (1 + $over_pct / 100));
        }
        return max(1, $capacity);
    }

    /**
     * Resolve a slot that belongs to the given service and (optionally) date.
     * Prevents cross-tour/experience slot injection and stale date mismatches.
     *
     * @param string $service_type 'tap_tour' or 'tap_experience'.
     * @param int    $service_id
     * @param string $date         Y-m-d (optional). When non-empty, slot->date must match.
     * @param int    $slot_id
     * @param bool   $allow_blocked If false (default), blocked slots are rejected.
     * @return object|null
     */
    public static function get_valid_slot_for_service($service_type, $service_id, $date, $slot_id, $allow_blocked = false) {
        $slot_id = (int) $slot_id;
        if ($slot_id <= 0) {
            return null;
        }
        $slot = self::get_slot($slot_id);
        if (!$slot) {
            return null;
        }
        $service_type = sanitize_key((string) $service_type);
        if ((string) $slot->service_type !== $service_type || (int) $slot->service_id !== (int) $service_id) {
            return null;
        }
        $date = is_string($date) ? sanitize_text_field($date) : '';
        if ('' !== $date && (string) $slot->date !== $date) {
            return null;
        }
        if (!$allow_blocked && (int) $slot->is_blocked === 1) {
            return null;
        }
        return $slot;
    }

    /** Create a slot. Returns insert id or 0. */
    public static function create_slot($data) {
        global $wpdb;
        $t = self::table();
        $service_type = sanitize_key($data['service_type'] ?? '');
        $service_id = (int) ($data['service_id'] ?? 0);
        $date = sanitize_text_field($data['date'] ?? '');
        if (!$service_type || !$service_id || !$date) return 0;

        $capacity = isset($data['capacity']) ? (int) $data['capacity'] : 0;
        if ($capacity < 0) $capacity = 0;

        $wpdb->insert($t, [
            'room_id'      => 0,
            'service_type' => $service_type,
            'service_id'   => $service_id,
            'date'         => $date,
            'time_slot'    => !empty($data['time_slot']) ? sanitize_text_field($data['time_slot']) : null,
            'time_end'     => !empty($data['time_end']) ? sanitize_text_field($data['time_end']) : null,
            'price'        => isset($data['price']) && $data['price'] !== '' ? (float) $data['price'] : null,
            'min_stay'     => isset($data['min_stay']) ? (int) $data['min_stay'] : null,
            'is_blocked'   => !empty($data['is_blocked']) ? 1 : 0,
            'label'        => isset($data['label']) ? sanitize_text_field($data['label']) : null,
            'capacity'     => $capacity,
            'booked'       => 0,
        ]);
        return (int) $wpdb->insert_id;
    }

    /** A slot can never be edited below the seats already sold. */
    public static function validate_capacity($slot_id, $capacity) {
        $slot = self::get_slot($slot_id);
        if (!$slot) { return false; }
        $capacity = (int) $capacity;
        if ($capacity <= 0) { return false; }
        return $capacity >= (int) ($slot->booked ?? 0);
    }

    /** Update a slot. */
    public static function update_slot($id, $data) {
        global $wpdb;
        $t = self::table();
        $id = (int) $id;
        if (!$id) return false;

        // Check for duplicate date+time if both are being updated.
        $existing = self::get_slot($id);
        if (!$existing) return false;
        $new_date = isset($data['date']) ? sanitize_text_field($data['date']) : $existing->date;
        $new_time = array_key_exists('time_slot', $data) ? ($data['time_slot'] ? sanitize_text_field($data['time_slot']) : '') : (string) ($existing->time_slot ?? '');
        if ($new_date !== $existing->date || $new_time !== (string) ($existing->time_slot ?? '')) {
            global $wpdb;
            $t = self::table();
            if ($new_time === '') {
                $dup = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$t} WHERE service_type = %s AND service_id = %d AND date = %s AND (time_slot IS NULL OR time_slot = '') AND id != %d LIMIT 1",
                    $existing->service_type, (int) $existing->service_id, $new_date, $id
                ));
            } else {
                $dup = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$t} WHERE service_type = %s AND service_id = %d AND date = %s AND time_slot = %s AND id != %d LIMIT 1",
                    $existing->service_type, (int) $existing->service_id, $new_date, $new_time, $id
                ));
            }
            if ($dup) {
                return false; // Duplicate.
            }
        }

        $fields = [];
        $formats = [];
        if (isset($data['date'])) { $fields['date'] = sanitize_text_field($data['date']);
$formats[] = '%s'; }
        if (isset($data['time_slot'])) { $fields['time_slot'] = $data['time_slot'] ? sanitize_text_field($data['time_slot']) : null;
$formats[] = '%s'; }
        if (isset($data['time_end'])) { $fields['time_end'] = $data['time_end'] ? sanitize_text_field($data['time_end']) : null;
$formats[] = '%s'; }
        if (array_key_exists('price', $data)) { $fields['price'] = ($data['price'] === '' || $data['price'] === null) ? null : (float) $data['price'];
$formats[] = '%f'; }
        if (isset($data['is_blocked'])) { $fields['is_blocked'] = !empty($data['is_blocked']) ? 1 : 0;
$formats[] = '%d'; }
        if (isset($data['label'])) { $fields['label'] = sanitize_text_field($data['label']);
$formats[] = '%s'; }
        if (isset($data['capacity'])) {
            if (!self::validate_capacity($id, (int) $data['capacity'])) { return false; }
            $fields['capacity'] = (int) $data['capacity'];
            $formats[] = '%d';
        }
        if (empty($fields)) return false;
        $wpdb->update($t, $fields, ['id' => $id], $formats, ['%d']);
        return true;
    }

    /** Delete a slot (only if no bookings). */
    public static function delete_slot($id) {
        global $wpdb;
        $t = self::table();
        $id = (int) $id;
        $slot = self::get_slot($id);
        if (!$slot) return false;
        if ((int) $slot->booked > 0) return false;
        $wpdb->delete($t, ['id' => $id], ['%d']);
        return true;
    }

    /**
     * Compute the effective capacity for a slot.
     *
     * A slot with capacity 0 inherits the service capacity (capacity meta,
     * group size, then the filterable default). Overbooking is applied to
     * both slot-specific and inherited capacities.
     *
     * @param object $slot Row from tap_daily_pricing.
     * @return int Effective capacity (always >= 1).
     */
    public static function get_effective_capacity($slot) {
        if (!$slot) return 0;
        $capacity = (int) $slot->capacity;
        if ($capacity <= 0) {
            return self::service_capacity((int) $slot->service_id, (string) $slot->service_type);
        }
        $over_pct = max(0, (int) get_post_meta((int) $slot->service_id, '_tap_tour_overbooking_pct', true));
        if ($over_pct > 0) {
            $capacity = (int) ceil($capacity * (1 + $over_pct / 100));
        }
        return max(1, $capacity);
    }

    /** Check if a slot has enough capacity. */
    public static function is_available($slot_id, $adults = 1) {
        $slot = self::get_slot($slot_id);
        if (!$slot) return false;
        if ((int) $slot->is_blocked === 1) return false;
        $capacity = self::get_effective_capacity($slot);
        $booked = (int) $slot->booked;
        return ($booked + (int) $adults) <= $capacity;
    }

    /** Whether a slot row still has at least one free seat. */
    public static function has_free_seat($slot) {
        if (!$slot || (int) $slot->is_blocked === 1) return false;
        return (int) $slot->booked < self::get_effective_capacity($slot);
    }

    /**
     * Whether a slot's departure has already passed (site timezone).
     * All-day slots (no time) remain bookable for today.
     */
    public static function is_in_past($slot) {
        if (!$slot) return true;
        $date = (string) ($slot->date ?? '');
        if ('' === $date) return false;
        $today = current_time('Y-m-d');
        if ($date < $today) return true;
        if ($date > $today) return false;
        $time = trim((string) ($slot->time_slot ?? ''));
        if ('' === $time || '00:00:00' === $time) return false;
        $departure = strtotime($date . ' ' . $time);
        return $departure && current_time('timestamp') > $departure;
    }

    /** Book a slot (increment booked). Returns true on success. */
    public static function book_slot($slot_id, $adults = 1) {
        global $wpdb;
        $t = self::table();
        $slot_id = (int) $slot_id;
        $adults = max(1, (int) $adults);
        $slot = self::get_slot($slot_id);
        if (!$slot || (int) $slot->is_blocked === 1) return false;
        if (!self::is_available($slot_id, $adults)) return false;

        $capacity = self::get_effective_capacity($slot);

        $affected = $wpdb->query($wpdb->prepare(
            "UPDATE {$t} SET booked = booked + %d WHERE id = %d AND booked + %d <= %d",
            $adults, $slot_id, $adults, $capacity
        ));
        return $affected > 0;
    }

    /** Release a slot (decrement booked) on cancellation. */
    public static function release_slot($slot_id, $adults = 1) {
        global $wpdb;
        $t = self::table();
        $slot_id = (int) $slot_id;
        $adults = max(1, (int) $adults);
        $wpdb->query($wpdb->prepare(
            "UPDATE {$t} SET booked = GREATEST(0, booked - %d) WHERE id = %d",
            $adults, $slot_id
        ));
        return true;
    }

    /** Generate recurring slots from a rule. */
    public static function generate_recurring($service_type, $service_id, $rule) {
        $service_type = sanitize_key($service_type);
        $service_id = (int) $service_id;
        if (!$service_type || !$service_id) return 0;

        $tz = new DateTimeZone(wp_timezone_string() ?: 'UTC');
        $start = new DateTime($rule['start_date'] ?? 'today', $tz);
        $end = new DateTime($rule['end_date'] ?? '+3 months', $tz);
        $days_of_week = isset($rule['days']) && is_array($rule['days']) ? $rule['days'] : [1, 2, 3, 4, 5]; // Mon-Fri default
        $time_slot = sanitize_text_field($rule['time_slot'] ?? '');
        $time_end = sanitize_text_field($rule['time_end'] ?? '');
        $capacity = (int) ($rule['capacity'] ?? 0);
        $price = isset($rule['price']) && $rule['price'] !== '' ? (float) $rule['price'] : null;
        $label = sanitize_text_field($rule['label'] ?? '');

        $count = 0;
        $cur = clone $start;
        while ($cur <= $end) {
            $dow = (int) $cur->format('N'); // 1=Mon..7=Sun
            if (in_array($dow, $days_of_week, true)) {
                $date = $cur->format('Y-m-d');
                // Running the generator twice must not duplicate slots.
                if (!self::slot_exists($service_type, $service_id, $date, $time_slot)) {
                    self::create_slot([
                        'service_type' => $service_type,
                        'service_id'   => $service_id,
                        'date'         => $date,
                        'time_slot'    => $time_slot,
                        'time_end'     => $time_end,
                        'capacity'     => $capacity,
                        'price'        => $price,
                        'label'        => $label,
                    ]);
                    ++$count;
                }
            }
            $cur->modify('+1 day');
        }
        return $count;
    }

    /** Whether a slot already exists for a date + time. */
    public static function slot_exists($service_type, $service_id, $date, $time_slot = '') {
        global $wpdb;
        $t = self::table();
        $time_slot = (string) $time_slot;
        if ('' === $time_slot) {
            return (bool) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$t} WHERE service_type = %s AND service_id = %d AND date = %s AND (time_slot IS NULL OR time_slot = '') LIMIT 1",
                $service_type,
                (int) $service_id,
                $date
            ));
        }
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$t} WHERE service_type = %s AND service_id = %d AND date = %s AND time_slot = %s LIMIT 1",
            $service_type,
            (int) $service_id,
            $date,
            $time_slot
        ));
    }

    /** True when the current user may manage a tour's slots. */
    public static function can_manage($service_id) {
        $service_id = (int) $service_id;
        if (!$service_id || !is_user_logged_in()) {
            return false;
        }
        if (current_user_can('manage_options')) {
            return true;
        }
        return class_exists('TAP_Listing_Access') && TAP_Listing_Access::agency_owns_listing($service_id, 'tap_tour');
    }

    /**
     * Slots as a JSON-friendly payload, shared by the wizard initial
     * render and the AJAX refresh.
     *
     * @param int    $service_id Tour id.
     * @param int    $limit      Max rows.
     * @param string $from       Optional Y-m-d start.
     * @param string $to         Optional Y-m-d end.
     * @return array<int,array<string,mixed>>
     */
    public static function slots_payload($service_id, $limit = 120, $from = '', $to = '') {
        $today = current_time('Y-m-d');
        $from_q = $from ? sanitize_text_field($from) : $today;
        $to_q = $to ? sanitize_text_field($to) : '';
        $slots = self::slots_for('tap_tour', (int) $service_id, $from_q, $to_q);
        $out   = [];
        foreach (array_slice($slots, 0, max(1, (int) $limit)) as $slot) {
            if ((string) $slot->date < $today && !$from) {
                continue;
            }
            $out[] = self::slot_payload($slot);
        }
        return $out;
    }

    /**
     * Format one slot for the wizard list.
     *
     * @param object $slot Row from tap_daily_pricing.
     * @return array<string,mixed>
     */
    public static function slot_payload($slot) {
        $capacity_raw     = (int) $slot->capacity;
        $effective_capacity = self::get_effective_capacity($slot);
        $booked           = (int) $slot->booked;
        $full             = $effective_capacity > 0 && $booked >= $effective_capacity;
        if ($effective_capacity >= 999 && $capacity_raw <= 0) {
            // Unlimited in practice: do not mark as full by large number.
            $full = false;
        }
        return [
            'id'                 => (int) $slot->id,
            'date'               => (string) $slot->date,
            'date_label'         => date_i18n(get_option('date_format'), strtotime((string) $slot->date)),
            'time_slot'          => (string) ($slot->time_slot ?? ''),
            'time_end'           => (string) ($slot->time_end ?? ''),
            'capacity'           => $effective_capacity,
            'capacity_raw'       => $capacity_raw,
            'effective_capacity' => $effective_capacity,
            'booked'             => $booked,
            'price'              => null !== $slot->price ? (float) $slot->price : null,
            'price_label'        => null !== $slot->price ? TAP_Currency::fmt((float) $slot->price) : '',
            'is_blocked'         => (int) $slot->is_blocked,
            'label'              => (string) ($slot->label ?? ''),
            'full'               => $full,
        ];
    }

    /** AJAX: preview how many recurring slots would be generated. */
    public static function ajax_schedule_preview() {
        check_ajax_referer('tap_agency_listing_nonce', 'nonce');
        $service_id = isset($_POST['service_id']) ? absint($_POST['service_id']) : 0;
        if (!self::can_manage($service_id)) {
            wp_send_json_error(['message' => __('No tienes permiso para gestionar este tour.', 'travel-agency-platform')], 403);
        }

        $start = isset($_POST['start_date']) ? sanitize_text_field(wp_unslash($_POST['start_date'])) : '';
        $end   = isset($_POST['end_date']) ? sanitize_text_field(wp_unslash($_POST['end_date'])) : '';
        $days  = isset($_POST['days']) ? array_map('intval', (array) $_POST['days']) : [];
        $days  = array_values(array_filter($days, static function ($d) {
            return $d >= 1 && $d <= 7;
        }));

        $times = isset($_POST['times']) ? json_decode(wp_unslash((string) $_POST['times']), true) : [];
        $times = is_array($times) ? $times : [];
        $times = array_values(array_unique(array_filter(array_map(static function ($time) {
            $time = trim((string) $time);
            if (preg_match('/^(\d{1,2}):(\d{2})$/', $time, $m)) {
                $h = (int) $m[1];
                $i = (int) $m[2];
                if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59) {
                    return sprintf('%02d:%02d', $h, $i);
                }
            }
            return '';
        }, $times))));

        if (!$start || !$end || !$days || !$times) {
            wp_send_json_error(['message' => __('Indica el rango de fechas, los días y al menos un horario válido (HH:MM).', 'travel-agency-platform')]);
        }

        try {
            $from = new DateTime($start);
            $to   = new DateTime($end);
        } catch (Exception $e) {
            wp_send_json_error(['message' => __('Las fechas no son válidas.', 'travel-agency-platform')]);
        }
        if ($to < $from) {
            wp_send_json_error(['message' => __('La fecha final debe ser posterior a la inicial.', 'travel-agency-platform')]);
        }
        $max_days = 366;
        if ((int) $from->diff($to)->days > $max_days) {
            wp_send_json_error(['message' => __('Genera como máximo un año de disponibilidad por vez.', 'travel-agency-platform')]);
        }

        $to_create = 0;
        $skipped = 0;
        $sample = [];
        $cur = clone $from;
        while ($cur <= $to) {
            $dow = (int) $cur->format('N');
            if (in_array($dow, $days, true)) {
                foreach ($times as $time) {
                    $date = $cur->format('Y-m-d');
                    if (self::slot_exists('tap_tour', $service_id, $date, $time)) {
                        $skipped++;
                    } else {
                        $to_create++;
                        if (count($sample) < 8) {
                            $sample[] = date_i18n(get_option('date_format'), strtotime($date)) . ' ' . $time;
                        }
                    }
                }
            }
            $cur->modify('+1 day');
        }

        $message = sprintf(
            /* translators: 1: number of slots to create, 2: number skipped (already exist) */
            __('Se crearán %1$d horarios nuevos. Se omitirán %2$d que ya existen.', 'travel-agency-platform'),
            $to_create,
            $skipped
        );
        wp_send_json_success([
            'to_create' => $to_create,
            'skipped'   => $skipped,
            'sample'    => $sample,
            'message'   => $message,
        ]);
    }

    /** AJAX: generate recurring slots for a tour. */
    public static function ajax_schedule() {
        check_ajax_referer('tap_agency_listing_nonce', 'nonce');
        $service_id = isset($_POST['service_id']) ? absint($_POST['service_id']) : 0;
        if (!self::can_manage($service_id)) {
            wp_send_json_error(['message' => __('No tienes permiso para gestionar este tour.', 'travel-agency-platform')], 403);
        }

        $start = isset($_POST['start_date']) ? sanitize_text_field(wp_unslash($_POST['start_date'])) : '';
        $end   = isset($_POST['end_date']) ? sanitize_text_field(wp_unslash($_POST['end_date'])) : '';
        $days  = isset($_POST['days']) ? array_map('intval', (array) $_POST['days']) : [];
        $days  = array_values(array_filter($days, static function ($d) {
            return $d >= 1 && $d <= 7;
        }));

        $times = isset($_POST['times']) ? json_decode(wp_unslash((string) $_POST['times']), true) : [];
        $times = is_array($times) ? $times : [];
        $times = array_values(array_unique(array_filter(array_map(static function ($time) {
            $time = trim((string) $time);
            if (preg_match('/^(\d{1,2}):(\d{2})$/', $time, $m)) {
                $h = (int) $m[1];
                $i = (int) $m[2];
                if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59) {
                    return sprintf('%02d:%02d', $h, $i);
                }
            }
            return '';
        }, $times))));

        if (!$start || !$end || !$days || !$times) {
            wp_send_json_error(['message' => __('Indica el rango de fechas, los días y al menos un horario válido (HH:MM).', 'travel-agency-platform')]);
        }

        try {
            $from = new DateTime($start);
            $to   = new DateTime($end);
        } catch (Exception $e) {
            wp_send_json_error(['message' => __('Las fechas no son válidas.', 'travel-agency-platform')]);
        }
        if ($to < $from) {
            wp_send_json_error(['message' => __('La fecha final debe ser posterior a la inicial.', 'travel-agency-platform')]);
        }
        $max_days = 366;
        if ((int) $from->diff($to)->days > $max_days) {
            wp_send_json_error(['message' => __('Genera como máximo un año de disponibilidad por vez.', 'travel-agency-platform')]);
        }

        $capacity = isset($_POST['capacity']) ? max(0, absint($_POST['capacity'])) : 0;
        $price    = isset($_POST['price']) && '' !== $_POST['price'] ? (float) $_POST['price'] : null;
        $label    = isset($_POST['label']) ? sanitize_text_field(wp_unslash($_POST['label'])) : '';
        $time_end = isset($_POST['time_end']) ? sanitize_text_field(wp_unslash($_POST['time_end'])) : '';

        $created = 0;
        foreach ($times as $time) {
            $created += self::generate_recurring('tap_tour', $service_id, [
                'start_date' => $start,
                'end_date'   => $end,
                'days'       => $days,
                'time_slot'  => $time,
                'time_end'   => $time_end,
                'capacity'   => $capacity,
                'price'      => null === $price ? '' : $price,
                'label'      => $label,
            ]);
        }

        wp_send_json_success([
            'message' => $created > 0
                /* translators: %d: number of slots created */
                ? sprintf(__('Se crearon %d horarios.', 'travel-agency-platform'), $created)
                : __('No había horarios nuevos que crear.', 'travel-agency-platform'),
            'created' => $created,
            'total'   => count(self::slots_for('tap_tour', (int) $service_id, current_time('Y-m-d'))),
            'slots'   => self::slots_payload($service_id),
        ]);
    }

    /** AJAX: list slots for a range (calendar). */
    public static function ajax_slots_list() {
        check_ajax_referer('tap_agency_listing_nonce', 'nonce');
        $service_id = isset($_POST['service_id']) ? absint($_POST['service_id']) : 0;
        if (!self::can_manage($service_id)) {
            wp_send_json_error(['message' => __('No tienes permiso para gestionar este tour.', 'travel-agency-platform')], 403);
        }
        $from = isset($_POST['from']) ? sanitize_text_field(wp_unslash($_POST['from'])) : '';
        $to   = isset($_POST['to']) ? sanitize_text_field(wp_unslash($_POST['to'])) : '';
        $slots = self::slots_payload($service_id, 200, $from, $to);
        wp_send_json_success(['slots' => $slots]);
    }

    /** AJAX: block, unblock, delete or update a single slot. */
    public static function ajax_slot() {
        check_ajax_referer('tap_agency_listing_nonce', 'nonce');
        $service_id = isset($_POST['service_id']) ? absint($_POST['service_id']) : 0;
        $slot_id    = isset($_POST['slot_id']) ? absint($_POST['slot_id']) : 0;
        $op         = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
        $slot       = self::get_slot($slot_id);

        if (!$slot || (int) $slot->service_id !== $service_id || 'tap_tour' !== $slot->service_type || !self::can_manage($service_id)) {
            wp_send_json_error(['message' => __('Horario no encontrado.', 'travel-agency-platform')], 404);
        }

        if ('delete' === $op) {
            if (!self::delete_slot($slot_id)) {
                wp_send_json_error(['message' => __('No se puede eliminar un horario con reservas.', 'travel-agency-platform')]);
            }
            $message = __('Horario eliminado.', 'travel-agency-platform');
        } elseif ('block' === $op || 'unblock' === $op) {
            self::update_slot($slot_id, ['is_blocked' => 'block' === $op ? 1 : 0]);
            $message = 'block' === $op
                ? __('Horario bloqueado.', 'travel-agency-platform')
                : __('Horario disponible de nuevo.', 'travel-agency-platform');
        } elseif ('update' === $op) {
            $data = [];
            if (isset($_POST['time_slot'])) {
                $ts = sanitize_text_field(wp_unslash($_POST['time_slot']));
                $data['time_slot'] = (preg_match('/^\d{1,2}:\d{2}$/', $ts)) ? sprintf('%02d:%02d', (int) substr($ts, 0, 2), (int) substr($ts, 3, 2)) : $ts;
            }
            if (isset($_POST['time_end'])) {
                $te = sanitize_text_field(wp_unslash($_POST['time_end']));
                $data['time_end'] = $te === '' ? null : (preg_match('/^\d{1,2}:\d{2}$/', $te) ? sprintf('%02d:%02d', (int) substr($te, 0, 2), (int) substr($te, 3, 2)) : $te);
            }
            if (!empty($data['time_slot']) && !empty($data['time_end']) && $data['time_end'] <= $data['time_slot']) {
                wp_send_json_error(['message' => __('La hora de fin debe ser posterior a la hora de inicio.', 'travel-agency-platform')]);
            }
            if (isset($_POST['capacity'])) {
                $data['capacity'] = max(0, absint($_POST['capacity']));
            }
            if (array_key_exists('price', $_POST)) {
                $p = wp_unslash((string) $_POST['price']);
                $data['price'] = ($p === '' ? null : (float) $p);
            }
            if (isset($_POST['label'])) {
                $data['label'] = sanitize_text_field(wp_unslash($_POST['label']));
            }
            if (isset($_POST['is_blocked'])) {
                $data['is_blocked'] = !empty($_POST['is_blocked']) ? 1 : 0;
            }
            if (empty($data)) {
                wp_send_json_error(['message' => __('No hay cambios.', 'travel-agency-platform')]);
            }
            $ok = self::update_slot($slot_id, $data);
            if (false === $ok) {
                wp_send_json_error(['message' => __('No se pudo actualizar. Verifica capacidad (no menor a reservados) o que no haya otro horario igual ese día.', 'travel-agency-platform')]);
            }
            $message = __('Horario actualizado.', 'travel-agency-platform');
        } else {
            wp_send_json_error(['message' => __('Acción no válida.', 'travel-agency-platform')]);
        }

        wp_send_json_success([
            'message' => $message,
            'slots'   => self::slots_payload($service_id),
        ]);
    }

    /** Get price for a slot (override or service base). */
    public static function slot_price($slot) {
        if (!$slot) return 0;
        if ($slot->price !== null) return (float) $slot->price;
        $meta_key = $slot->service_type === 'tap_experience' ? '_tap_exp_price_adult' : '_tap_tour_price_adult';
        return (float) get_post_meta((int) $slot->service_id, $meta_key, true);
    }

    /**
     * Lowest price of an actually bookable slot for a service.
     *
     * Listings with per-date slots often carry seasonal overrides; showing the
     * base meta price as "desde" can advertise a fare that cannot be booked.
     * Returns 0 when the service has no slots or no priced availability, so
     * callers keep their existing base-price fallback.
     */
    public static function lowest_available_price($service_type, $service_id) {
        $slots = self::slots_for($service_type, (int) $service_id, current_time('Y-m-d'));
        $min = 0;
        foreach ($slots as $slot) {
            if ((int) $slot->is_blocked === 1) continue;
            if (!self::is_available((int) $slot->id, 1)) continue;
            $price = self::slot_price($slot);
            if ($price > 0 && (0 === $min || $price < $min)) {
                $min = $price;
            }
        }
        return $min;
    }

    /**
     * Render one month of the public availability calendar for a tour.
     * Shared by single-tap_tour.php and the AJAX month navigation.
     *
     * @return array{label:string,prev:string,next:string,month:string,html:string}
     */
    public static function calendar_month($tour_id, $year, $month) {
        $tour_id = (int) $tour_id;
        $year    = (int) $year;
        $month   = (int) $month;
        if ($month < 1 || $month > 12) {
            $month = (int) current_time('n');
        }
        if ($year < 2000 || $year > 2100) {
            $year = (int) current_time('Y');
        }
        $first_day    = mktime(0, 0, 0, $month, 1, $year);
        $days_in_month = (int) wp_date('t', $first_day);
        $start_dow    = (int) wp_date('w', $first_day);
        $prev_month   = wp_date('Y-m', strtotime('-1 month', $first_day));
        $next_month   = wp_date('Y-m', strtotime('+1 month', $first_day));
        $month_label  = date_i18n('F Y', $first_day);

        $from = sprintf('%04d-%02d-01', $year, $month);
        $to   = sprintf('%04d-%02d-%02d', $year, $month, $days_in_month);
        $tour_has_slots = self::has_slots('tap_tour', $tour_id);
        $month_slots = $tour_has_slots ? self::slots_for('tap_tour', $tour_id, $from, $to) : [];
        $slots_by_date = [];
        foreach ($month_slots as $sl) {
            $slots_by_date[$sl->date][] = $sl;
        }
        $base_price = (float) get_post_meta($tour_id, '_tap_tour_price_adult', true);
        $cal_today  = current_time('Y-m-d');

        ob_start();
        for ($p = 0; $p < 7; $p++) {
            echo '<div class="tap-avcal-weekday">' . esc_html(date_i18n('D', strtotime('sunday +' . $p . ' days'))) . '</div>';
        }
        for ($p = 0; $p < $start_dow; $p++) {
            echo '<div class="tap-avcal-day disabled"></div>';
        }
        for ($d = 1; $d <= $days_in_month; $d++) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $d);
            $day_slots = isset($slots_by_date[$date]) ? $slots_by_date[$date] : [];
            $is_blocked = false;
            $has_avail = false;
            $total_cap = 0;
            $total_booked = 0;
            $min_price = 0;
            $is_past = $date < $cal_today;
            if ($is_past) {
                // Past days are never bookable, even if slots were generated
                // retrospectively. Hide their departure rows too.
                $day_slots = [];
            } elseif (!$tour_has_slots) {
                // Legacy tour: no slot rows, so every future date is
                // bookable until the date pool reaches its capacity.
                $legacy = TAP_Booking::tour_slots($tour_id, $date);
                $has_avail    = $legacy['capacity'] > 0;
                $total_cap    = (int) $legacy['capacity'];
                $total_booked = (int) $legacy['booked'];
                if ($base_price > 0) {
                    $min_price = $base_price;
                }
            } else {
                foreach ($day_slots as $sl) {
                    if (self::is_in_past($sl)) {
                        continue;
                    }
                    if ($sl->is_blocked) {
                        $is_blocked = true;
                    } else {
                        $has_avail = true;
                        $total_cap += self::get_effective_capacity($sl);
                        $total_booked += (int) $sl->booked;
                    }
                }
                foreach ($day_slots as $sl) {
                    if ($sl->is_blocked || self::is_in_past($sl)) {
                        continue;
                    }
                    $p = ($sl->price !== null) ? (float) $sl->price : $base_price;
                    if ($p > 0 && ($min_price === 0 || $p < $min_price)) {
                        $min_price = $p;
                    }
                }
            }
            $cls = 'tap-avcal-day';
            if ($is_past) {
                $cls .= ' disabled';
            } elseif ($is_blocked && !$has_avail) {
                $cls .= ' blocked';
            } elseif ($has_avail && $total_booked >= $total_cap) {
                $cls .= ' full';
            } elseif ($has_avail) {
                $cls .= ' available';
            } else {
                $cls .= ' disabled';
            }
            if ($date === $cal_today) {
                $cls .= ' today';
            }
            ?>
            <div class="<?php echo esc_attr($cls); ?>" data-date="<?php echo esc_attr($date); ?>"<?php if (false !== strpos($cls, ' available')): ?> tabindex="0" role="button" aria-label="<?php echo esc_attr(sprintf(__('Ver salidas del %s', 'travel-agency-platform'), $date)); ?>"<?php endif; ?>>
                <span class="tap-avcal-num"><?php echo (int) $d; ?></span>
                <?php if ($day_slots): ?>
                    <?php foreach ($day_slots as $sl): ?>
                        <?php $slot_cap = self::get_effective_capacity($sl); ?>
                        <div class="tap-avcal-slot">
                            <?php if ($sl->time_slot): ?><span class="tap-avcal-time"><?php echo esc_html(substr($sl->time_slot, 0, 5)); ?></span><?php endif; ?>
                            <?php if ($sl->label): ?><span class="tap-avcal-slotlabel"><?php echo esc_html($sl->label); ?></span><?php endif; ?>
                            <?php if (!$sl->is_blocked): ?>
                                <span class="tap-avcal-cap"><?php echo (int) $sl->booked; ?>/<?php echo (int) $slot_cap; ?></span>
                            <?php else: ?>
                                <span class="tap-avcal-blocked">🚫</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if ($min_price > 0): ?>
                    <span class="tap-avcal-price"><?php echo esc_html(TAP_Currency::fmt0($min_price)); ?></span>
                <?php endif; ?>
            </div>
            <?php
        }
        return [
            'label' => $month_label,
            'prev'  => $prev_month,
            'next'  => $next_month,
            'month' => sprintf('%04d-%02d', $year, $month),
            'html'  => ob_get_clean(),
        ];
    }
}
