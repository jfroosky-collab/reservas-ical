<?php
/**
 * Export local booking requests as private per-accommodation iCalendar feeds.
 *
 * @package Reservas_iCal
 */
if (!defined('ABSPATH')) {
    exit;
}

final class RIV_Calendar_Export {
    const TOKEN_OPTION = 'riv_export_tokens';
    const QUERY_VAR = 'riv_ical_export';

    /** Register token initialization and the public feed endpoint. */
    public function __construct() {
        add_action('init', [$this, 'ensure_tokens'], 20);
        add_action('template_redirect', [$this, 'maybe_export']);
    }

    /** Create missing per-property tokens without rotating existing URLs. */
    public function ensure_tokens() {
        $tokens = get_option(self::TOKEN_OPTION, []);
        if (!is_array($tokens)) {
            $tokens = [];
        }

        $changed = false;
        for ($property_id = 1; $property_id <= 3; $property_id++) {
            if (empty($tokens[$property_id]) || !is_string($tokens[$property_id])) {
                $tokens[$property_id] = wp_generate_password(48, false, false);
                $changed = true;
            }
        }

        if ($changed) {
            update_option(self::TOKEN_OPTION, $tokens, false);
        }
    }

    /** Return the private export URL for each accommodation. */
    public static function get_feed_urls() {
        $tokens = get_option(self::TOKEN_OPTION, []);
        $urls = [];

        for ($property_id = 1; $property_id <= 3; $property_id++) {
            $urls[$property_id] = add_query_arg([
                self::QUERY_VAR => '1',
                'property' => $property_id,
                'token' => isset($tokens[$property_id]) ? $tokens[$property_id] : '',
            ], home_url('/'));
        }

        return $urls;
    }

    /** Handle a feed request. Invalid property IDs return 404; invalid tokens 403. */
    public function maybe_export() {
        if (!isset($_GET[self::QUERY_VAR])) {
            return;
        }

        $property_id = absint($_GET['property'] ?? 0);
        $token = sanitize_text_field(wp_unslash($_GET['token'] ?? ''));

        if ($property_id < 1 || $property_id > 3) {
            status_header(404);
            exit;
        }

        $tokens = get_option(self::TOKEN_OPTION, []);
        $valid_token = is_array($tokens) ? ($tokens[$property_id] ?? '') : '';
        if (!is_string($valid_token) || $valid_token === '' || $token === '' || !hash_equals($valid_token, $token)) {
            status_header(403);
            exit;
        }

        $calendar = self::build_calendar($property_id);
        while (ob_get_level()) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: inline; filename="reservas-alojamento-' . $property_id . '.ics"');
        header('Content-Length: ' . strlen($calendar));
        echo $calendar;
        exit;
    }

    /** Build an iCalendar document containing pending and confirmed local requests. */
    public static function build_calendar($property_id) {
        $property_id = absint($property_id);
        if ($property_id < 1 || $property_id > 3) {
            return "";
        }

        $settings = RIV_Settings::get();
        $property_name = $settings['properties'][$property_id]['name'] ?? sprintf('Accommodation %d', $property_id);
        $bookings = get_posts([
            'post_type' => RIV_Booking_Manager::POST_TYPE,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'meta_value',
            'meta_key' => '_riv_checkin',
            'order' => 'ASC',
            'meta_query' => [
                'relation' => 'AND',
                ['key' => '_riv_property_id', 'value' => (string) $property_id, 'compare' => '='],
                ['key' => '_riv_status', 'value' => ['pending', 'confirmed'], 'compare' => 'IN'],
            ],
        ]);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Reservas iCal//Accommodation Booking Calendar//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escape_text($property_name),
        ];

        foreach ($bookings as $booking) {
            $checkin = (string) get_post_meta($booking->ID, '_riv_checkin', true);
            $checkout = (string) get_post_meta($booking->ID, '_riv_checkout', true);
            $start = DateTimeImmutable::createFromFormat('!Y-m-d', $checkin);
            $end = DateTimeImmutable::createFromFormat('!Y-m-d', $checkout);

            if (!$start || !$end || $start->format('Y-m-d') !== $checkin || $end->format('Y-m-d') !== $checkout || $end <= $start) {
                continue;
            }

            $post_date_gmt = isset($booking->post_date_gmt) ? $booking->post_date_gmt : '';
            $timestamp = $post_date_gmt && $post_date_gmt !== '0000-00-00 00:00:00'
                ? strtotime($post_date_gmt . ' GMT')
                : time();
            if (!$timestamp) {
                $timestamp = time();
            }

            $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
            $uid = 'riv-booking-' . absint($booking->ID) . '@' . ($host ?: 'wordpress.local');

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $uid;
            $lines[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z', $timestamp);
            $lines[] = 'DTSTART;VALUE=DATE:' . $start->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:' . $end->format('Ymd');
            $lines[] = 'SUMMARY:' . self::escape_text('Reserva - ' . $property_name);
            $lines[] = 'STATUS:CONFIRMED';
            $lines[] = 'TRANSP:OPAQUE';
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map([__CLASS__, 'fold_line'], $lines)) . "\r\n";
    }

    /** Escape iCalendar TEXT values as required by RFC 5545. */
    public static function escape_text($value) {
        $value = (string) $value;
        $value = str_replace('\\', '\\\\', $value);
        $value = str_replace(';', '\\;', $value);
        $value = str_replace(',', '\\,', $value);
        return str_replace(["\r\n", "\r", "\n"], '\\n', $value);
    }

    /** Fold long content lines at 75 octets, using CRLF plus one space. */
    public static function fold_line($line) {
        $line = (string) $line;
        $folded = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $folded .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        return $folded . $line;
    }
}
