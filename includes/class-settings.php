<?php
/**
 * Plugin settings and sanitization.
 *
 * @package Reservas_iCal
 */
if (!defined('ABSPATH')) {
    exit;
}

final class RIV_Settings {
    /** Return the default plugin configuration. */
    public static function defaults() {
        $email = get_option('admin_email');
        $properties = [];
        for ($i = 1; $i <= 3; $i++) {
            $properties[$i] = [
                'name' => sprintf(__('Accommodation %d', 'reservas-ical-vrbo'), $i),
                'ical' => '',
                'email' => $email,
                'min_nights' => 1,
                'seasons' => [],
                'price_notes' => '',
            ];
        }

        return [
            'sync_hours' => 1,
            'properties' => $properties,
        ];
    }

    /** Retrieve settings merged with defaults. */
    public static function get() {
        $saved = get_option('riv_settings', []);
        if (!is_array($saved)) {
            $saved = [];
        }

        $defaults = self::defaults();
        $settings = wp_parse_args($saved, $defaults);
        $saved_properties = isset($saved['properties']) && is_array($saved['properties']) ? $saved['properties'] : [];

        for ($i = 1; $i <= 3; $i++) {
            $property = isset($saved_properties[$i]) && is_array($saved_properties[$i]) ? $saved_properties[$i] : [];
            $settings['properties'][$i] = wp_parse_args($property, $defaults['properties'][$i]);
        }

        return $settings;
    }

    /** Sanitize the settings submitted through the WordPress Settings API. */
    public static function sanitize($input) {
        $defaults = self::defaults();
        $input = is_array($input) ? $input : [];
        $output = [
            'sync_hours' => max(1, min(24, absint($input['sync_hours'] ?? 1))),
            'properties' => [],
        ];

        for ($i = 1; $i <= 3; $i++) {
            $property = isset($input['properties'][$i]) && is_array($input['properties'][$i])
                ? $input['properties'][$i]
                : [];
            $ical = esc_url_raw(trim((string) ($property['ical'] ?? '')));
            if ($ical && !preg_match('#^https?://#i', $ical)) {
                $ical = '';
            }

            $email = sanitize_email($property['email'] ?? $defaults['properties'][$i]['email']);
            $output['properties'][$i] = [
                'name' => sanitize_text_field($property['name'] ?? $defaults['properties'][$i]['name']),
                'ical' => $ical,
                'email' => is_email($email) ? $email : $defaults['properties'][$i]['email'],
                'min_nights' => max(1, min(60, absint($property['min_nights'] ?? 1))),
                'seasons' => self::sanitize_seasons($property['seasons'] ?? []),
                'price_notes' => sanitize_textarea_field($property['price_notes'] ?? ''),
            ];
        }

        return $output;
    }

    /** Sanitize recurring annual pricing periods. */
    private static function sanitize_seasons($rows) {
        if (!is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $start = sanitize_text_field($row['start'] ?? '');
            $end = sanitize_text_field($row['end'] ?? '');
            $price = str_replace(',', '.', sanitize_text_field((string) ($row['price'] ?? '')));

            if (!preg_match('/^\d{2}-\d{2}$/', $start) || !preg_match('/^\d{2}-\d{2}$/', $end) || !is_numeric($price)) {
                continue;
            }

            [$start_month, $start_day] = array_map('intval', explode('-', $start));
            [$end_month, $end_day] = array_map('intval', explode('-', $end));
            $amount = (float) $price;

            if (!checkdate($start_month, $start_day, 2024) || !checkdate($end_month, $end_day, 2024) || !is_finite($amount) || $amount < 0) {
                continue;
            }

            $clean[] = [
                'start' => $start,
                'end' => $end,
                'price' => $amount,
            ];
        }

        return $clean;
    }
}
