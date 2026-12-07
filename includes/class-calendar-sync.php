<?php
/**
 * Fetches and stores external iCalendar availability feeds.
 *
 * @package ReservasICal
 */
if (!defined('ABSPATH')) {
    exit;
}

final class RIV_Calendar_Sync {
    const CRON_HOOK = 'riv_sync_ical_feeds';
    const LOCK_OPTION = 'riv_calendar_sync_lock';
    const LOCK_TTL = 120;
    const MAX_RESPONSE_SIZE = 2097152; // 2 MB per feed.

    /** Register the custom cron interval before WordPress schedules the event. */
    public static function register_schedules($schedules) {
        $settings = RIV_Settings::get();
        $hours = max(1, min(24, absint($settings['sync_hours'] ?? 6)));
        $key = 'riv_every_' . $hours . '_hours';
        $schedules[$key] = [
            'interval' => $hours * HOUR_IN_SECONDS,
            'display' => sprintf(__('Every %d hours', 'reservas-ical-vrbo'), $hours),
        ];
        return $schedules;
    }

    /** Ensure the scheduled event matches the configured interval. */
    public static function maybe_schedule() {
        $settings = RIV_Settings::get();
        $hours = max(1, min(24, absint($settings['sync_hours'] ?? 6)));
        $wanted = 'riv_every_' . $hours . '_hours';
        $current = wp_get_schedule(self::CRON_HOOK);

        if ($current !== $wanted) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
            wp_schedule_event(time() + 120, $wanted, self::CRON_HOOK);
        }
    }

    /** Synchronize all configured properties without discarding valid snapshots. */
    public static function sync_all() {
        if (!self::acquire_lock()) {
            return new WP_Error('sync_busy', __('A calendar synchronization is already running.', 'reservas-ical-vrbo'));
        }

        try {
            $settings = RIV_Settings::get();
            $all = get_option('riv_blocked_dates', []);
            if (!is_array($all)) {
                $all = [];
            }
            $messages = [];

            for ($property_id = 1; $property_id <= 3; $property_id++) {
                $url = trim((string) ($settings['properties'][$property_id]['ical'] ?? ''));
                if ($url === '') {
                    $messages[] = sprintf(__('Property %d: no iCalendar URL configured.', 'reservas-ical-vrbo'), $property_id);
                    continue;
                }

                $result = self::fetch_feed($url);
                if (is_wp_error($result)) {
                    $messages[] = sprintf(__('Property %1$d: synchronization failed (%2$s). The previous successful snapshot was preserved.', 'reservas-ical-vrbo'), $property_id, $result->get_error_message());
                    continue;
                }

                $all[$property_id] = [
                    'dates' => $result,
                    'synced' => current_time('mysql'),
                    'source' => 'ical',
                ];
                $messages[] = sprintf(__('Property %1$d: synchronized (%2$d blocked dates).', 'reservas-ical-vrbo'), $property_id, count($result));
            }

            update_option('riv_blocked_dates', $all, false);
            update_option('riv_last_sync', [
                'time' => current_time('mysql'),
                'messages' => $messages,
            ], false);

            return $messages;
        } finally {
            delete_option(self::LOCK_OPTION);
        }
    }

    /** Fetch and parse a single feed. Returns blocked dates or WP_Error. */
    private static function fetch_feed($url) {
        if (!wp_http_validate_url($url)) {
            return new WP_Error('invalid_feed_url', __('Invalid or unsafe feed URL.', 'reservas-ical-vrbo'));
        }

        $response = wp_safe_remote_get($url, [
            'timeout' => 20,
            'redirection' => 2,
            'limit_response_size' => self::MAX_RESPONSE_SIZE,
            'headers' => [
                'Accept' => 'text/calendar, text/plain;q=0.9, */*;q=0.1',
                'User-Agent' => 'Reservas-iCal-WordPress-Plugin',
            ],
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('feed_request_failed', $response->get_error_message());
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status < 200 || $status >= 300) {
            return new WP_Error('feed_http_error', sprintf(__('Feed returned HTTP status %d.', 'reservas-ical-vrbo'), $status));
        }

        $body = wp_remote_retrieve_body($response);
        if (!is_string($body) || $body === '' || strlen($body) >= self::MAX_RESPONSE_SIZE) {
            return new WP_Error('feed_too_large_or_empty', __('Feed response was empty or exceeded the 2 MB limit.', 'reservas-ical-vrbo'));
        }

        $dates = RIV_ICAL_Parser::parse($body);
        if ($dates === null) {
            return new WP_Error('invalid_ical_feed', __('Response is not a valid supported iCalendar feed.', 'reservas-ical-vrbo'));
        }

        return $dates;
    }

    /** Atomic option-based lock; stale locks can be recovered after the TTL. */
    private static function acquire_lock() {
        $now = time();
        if (add_option(self::LOCK_OPTION, $now, '', false)) {
            return true;
        }

        $created = (int) get_option(self::LOCK_OPTION, 0);
        if ($created > 0 && ($now - $created) > self::LOCK_TTL) {
            delete_option(self::LOCK_OPTION);
            return add_option(self::LOCK_OPTION, $now, '', false);
        }

        return false;
    }
}
