<?php
/**
 * Nightly pricing calculations.
 *
 * @package Reservas_iCal
 */
if (!defined('ABSPATH')) {
    exit;
}

final class RIV_Pricing {
    /**
     * Calculate nightly prices for a stay.
     * Season boundaries are inclusive and use the MM-DD format.
     *
     * @return array|false Pricing breakdown, or false when dates/prices are invalid.
     */
    public static function calculate($seasons, $checkin, $checkout) {
        if (!is_array($seasons) || !self::is_valid_date($checkin) || !self::is_valid_date($checkout) || $checkout <= $checkin) {
            return false;
        }

        try {
            $date = new DateTimeImmutable($checkin, wp_timezone());
            $end = new DateTimeImmutable($checkout, wp_timezone());
        } catch (Exception $exception) {
            return false;
        }

        $nightly = [];
        $total = 0.0;
        $iterations = 0;

        while ($date < $end && $iterations < 800) {
            $month_day = $date->format('m-d');
            $price = null;

            foreach ($seasons as $season) {
                if (!isset($season['start'], $season['end'], $season['price'])) {
                    continue;
                }

                $start = (string) $season['start'];
                $finish = (string) $season['end'];
                $matches = $start <= $finish
                    ? ($month_day >= $start && $month_day <= $finish)
                    : ($month_day >= $start || $month_day <= $finish);

                if ($matches) {
                    $candidate = (float) $season['price'];
                    if (!is_finite($candidate) || $candidate < 0) {
                        return false;
                    }
                    $price = $candidate;
                    break;
                }
            }

            if ($price === null) {
                return false;
            }

            $nightly[] = [
                'date' => $date->format('Y-m-d'),
                'price' => $price,
            ];
            $total += $price;
            $date = $date->modify('+1 day');
            $iterations++;
        }

        if ($date < $end || empty($nightly)) {
            return false;
        }

        $segments = [];
        foreach ($nightly as $night) {
            $last_index = count($segments) - 1;
            $next_day = (new DateTimeImmutable($night['date'], wp_timezone()))->modify('+1 day')->format('Y-m-d');

            if ($last_index >= 0
                && (float) $segments[$last_index]['price'] === (float) $night['price']
                && $segments[$last_index]['end'] === $night['date']) {
                $segments[$last_index]['end'] = $next_day;
                $segments[$last_index]['nights']++;
            } else {
                $segments[] = [
                    'start' => $night['date'],
                    'end' => $next_day,
                    'price' => $night['price'],
                    'nights' => 1,
                ];
            }
        }

        return [
            'total' => round($total, 2),
            'nights' => count($nightly),
            'segments' => $segments,
        ];
    }

    /** Format a pricing breakdown for emails and frontend messages. */
    public static function format($pricing) {
        if (!is_array($pricing) || empty($pricing['segments']) || !is_array($pricing['segments'])) {
            return '';
        }

        $lines = [];
        foreach ($pricing['segments'] as $segment) {
            if (empty($segment['start']) || empty($segment['end'])) {
                continue;
            }

            try {
                $start = new DateTimeImmutable($segment['start'], wp_timezone());
                $last_night = (new DateTimeImmutable($segment['end'], wp_timezone()))->modify('-1 day');
            } catch (Exception $exception) {
                continue;
            }

            $from_day = wp_date('j', $start->getTimestamp());
            $to_day = wp_date('j', $last_night->getTimestamp());
            $from_month = wp_date('F', $start->getTimestamp());
            $to_month = wp_date('F', $last_night->getTimestamp());
            $range = $from_month === $to_month
                ? sprintf(__('From %1$s to %2$s %3$s', 'reservas-ical-vrbo'), $from_day, $to_day, $from_month)
                : sprintf(__('From %1$s %2$s to %3$s %4$s', 'reservas-ical-vrbo'), $from_day, $from_month, $to_day, $to_month);

            $lines[] = $range . ': ' . number_format_i18n((float) $segment['price'], 2) . ' € per night (' . absint($segment['nights']) . ' nights)';
        }

        return implode("\n", $lines);
    }

    /** Strict ISO date validation. */
    private static function is_valid_date($date) {
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, wp_timezone());
        return $parsed && $parsed->format('Y-m-d') === $date;
    }
}
