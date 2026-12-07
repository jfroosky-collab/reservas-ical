<?php
/**
 * Parses the subset of iCalendar used for external availability feeds.
 *
 * @package ReservasICal
 */
if (!defined('ABSPATH')) {
    exit;
}

final class RIV_ICAL_Parser {
    /**
     * Convert VEVENT date ranges into blocked YYYY-MM-DD dates.
     * DTEND is exclusive according to RFC 5545.
     *
     * @param string $ical Raw iCalendar feed.
     * @return array|null Array of blocked dates, or null for an invalid feed.
     */
    public static function parse($ical) {
        if (!is_string($ical) || stripos($ical, 'BEGIN:VCALENDAR') === false) {
            return null;
        }

        // Unfold continuation lines using CRLF, LF, or CR line endings.
        $ical = preg_replace("/(?:\r\n|\n|\r)[ \t]/", '', $ical);
        $lines = preg_split("/\r\n|\n|\r/", $ical);
        $events = [];
        $event = null;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === 'BEGIN:VEVENT') {
                $event = [];
                continue;
            }
            if ($line === 'END:VEVENT' && is_array($event)) {
                $events[] = $event;
                $event = null;
                continue;
            }
            if (is_array($event) && strpos($line, ':') !== false) {
                [$key, $value] = explode(':', $line, 2);
                $key = strtoupper(explode(';', $key)[0]);
                $event[$key] = trim($value);
            }
        }

        $blocked = [];
        foreach ($events as $item) {
            if (strtoupper($item['STATUS'] ?? '') === 'CANCELLED') {
                continue;
            }

            $start = self::parseDate($item['DTSTART'] ?? '');
            $end = self::parseDate($item['DTEND'] ?? '');
            if (!$start) {
                continue;
            }
            if (!$end) {
                $end = gmdate('Y-m-d', strtotime($start . ' +1 day'));
            }

            try {
                $date = new DateTimeImmutable($start, new DateTimeZone('UTC'));
                $stop = new DateTimeImmutable($end, new DateTimeZone('UTC'));
            } catch (Exception $exception) {
                continue;
            }

            // Safety limit prevents malformed feeds from producing huge ranges.
            for ($guard = 0; $date < $stop && $guard < 800; $guard++) {
                $blocked[] = $date->format('Y-m-d');
                $date = $date->modify('+1 day');
            }
        }

        return array_values(array_unique($blocked));
    }

    /** Convert an iCalendar date/date-time value into YYYY-MM-DD. */
    private static function parseDate($value) {
        if (!$value) {
            return '';
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $value, $matches)) {
            return $matches[1] . '-' . $matches[2] . '-' . $matches[3];
        }
        $timestamp = strtotime($value);
        return $timestamp ? gmdate('Y-m-d', $timestamp) : '';
    }
}
