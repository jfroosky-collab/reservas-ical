<?php
/**
 * Booking validation and persistence.
 *
 * @package Reservas_iCal
 */
if (!defined('ABSPATH')) {
    exit;
}

final class RIV_Booking_Manager {
    const POST_TYPE = 'riv_pedido';
    const LOCK_PREFIX = 'riv_booking_lock_';
    const LOCK_TTL = 30;

    /**
     * Validate and create a pending booking request.
     *
     * The per-property option lock serializes submissions handled by this plugin.
     * It does not lock external booking platforms or guarantee their availability.
     *
     * @param int   $property_id Property identifier.
     * @param array $property    Property settings.
     * @param array $data        Sanitized customer and date data.
     * @param array $blocked    Externally blocked dates from the latest successful iCal sync.
     * @return int|WP_Error New post ID or an error.
     */
    public static function create_request($property_id, $property, $data, $blocked = []) {
        $property_id = absint($property_id);
        $name = isset($data['name']) ? (string) $data['name'] : '';
        $email = isset($data['email']) ? (string) $data['email'] : '';
        $phone = isset($data['phone']) ? (string) $data['phone'] : '';
        $guests = isset($data['guests']) ? absint($data['guests']) : 0;
        $message = isset($data['message']) ? (string) $data['message'] : '';
        $checkin = isset($data['checkin']) ? (string) $data['checkin'] : '';
        $checkout = isset($data['checkout']) ? (string) $data['checkout'] : '';

        if ($property_id < 1 || $property_id > 3) {
            return new WP_Error('invalid_property', __('Invalid accommodation.', 'reservas-ical-vrbo'));
        }
        if (!$name || !is_email($email) || !$phone || $guests < 1 || $guests > 50) {
            return new WP_Error('invalid_customer_data', __('Please check the submitted contact and guest details.', 'reservas-ical-vrbo'));
        }
        if (!self::is_valid_date($checkin) || !self::is_valid_date($checkout) || $checkout <= $checkin) {
            return new WP_Error('invalid_dates', __('Please select valid check-in and check-out dates.', 'reservas-ical-vrbo'));
        }

        try {
            $start = new DateTimeImmutable($checkin, wp_timezone());
            $end = new DateTimeImmutable($checkout, wp_timezone());
        } catch (Exception $exception) {
            return new WP_Error('invalid_dates', __('The selected dates are invalid.', 'reservas-ical-vrbo'));
        }

        $nights = (int) $start->diff($end)->days;
        $minimum_nights = max(1, min(60, absint($property['min_nights'] ?? 1)));
        if ($nights < $minimum_nights) {
            return new WP_Error('minimum_nights', __('The stay does not meet the minimum number of nights.', 'reservas-ical-vrbo'));
        }
        if ($nights > 365) {
            return new WP_Error('stay_too_long', __('The requested stay is too long. Please contact the accommodation.', 'reservas-ical-vrbo'));
        }

        $pricing = RIV_Pricing::calculate($property['seasons'] ?? [], $checkin, $checkout);
        if (!$pricing) {
            return new WP_Error('pricing_unavailable', __('No price is configured for one or more selected nights.', 'reservas-ical-vrbo'));
        }

        $lock_name = self::LOCK_PREFIX . $property_id;
        if (!self::acquire_lock($lock_name)) {
            return new WP_Error('booking_busy', __('We are processing another request for this accommodation. Please try again shortly.', 'reservas-ical-vrbo'));
        }

        try {
            if (self::has_external_conflict($checkin, $checkout, $blocked)) {
                return new WP_Error('dates_unavailable', __('One or more selected dates are no longer available. Please refresh the calendar.', 'reservas-ical-vrbo'));
            }
            if (self::has_local_conflict($property_id, $checkin, $checkout)) {
                return new WP_Error('dates_unavailable', __('One or more selected dates are already requested or booked. Please choose different dates.', 'reservas-ical-vrbo'));
            }

            $post_id = wp_insert_post([
                'post_type' => self::POST_TYPE,
                'post_status' => 'publish',
                'post_title' => sprintf(__('Booking request — %1$s — %2$s', 'reservas-ical-vrbo'), $name, $checkin),
                'meta_input' => [
                    '_riv_property_id' => (string) $property_id,
                    '_riv_property_name' => sanitize_text_field($property['name'] ?? ''),
                    '_riv_name' => $name,
                    '_riv_email' => $email,
                    '_riv_phone' => $phone,
                    '_riv_guests' => $guests,
                    '_riv_message' => $message,
                    '_riv_checkin' => $checkin,
                    '_riv_checkout' => $checkout,
                    '_riv_total' => $pricing['total'],
                    '_riv_price_breakdown' => RIV_Pricing::format($pricing),
                    '_riv_status' => 'pending',
                    '_riv_consent_at' => current_time('mysql'),
                ],
            ], true);

            if (is_wp_error($post_id)) {
                return $post_id;
            }

            return (int) $post_id;
        } finally {
            delete_option($lock_name);
        }
    }

    /** Acquire an atomic per-property lock using the unique option name. */
    private static function acquire_lock($lock_name) {
        $now = time();
        if (add_option($lock_name, $now, '', false)) {
            return true;
        }

        $created = (int) get_option($lock_name, 0);
        if ($created && ($now - $created) > self::LOCK_TTL) {
            delete_option($lock_name);
            return add_option($lock_name, $now, '', false);
        }

        return false;
    }

    /** Check whether any night overlaps an externally blocked date. */
    private static function has_external_conflict($checkin, $checkout, $blocked_dates) {
        if (!is_array($blocked_dates)) {
            return false;
        }

        foreach ($blocked_dates as $blocked_date) {
            if (is_string($blocked_date) && $blocked_date >= $checkin && $blocked_date < $checkout) {
                return true;
            }
        }

        return false;
    }

    /** Query pending and confirmed local requests using half-open date intervals. */
    private static function has_local_conflict($property_id, $checkin, $checkout) {
        $conflicts = get_posts([
            'post_type' => self::POST_TYPE,
            'post_status' => ['publish', 'pending', 'draft'],
            'numberposts' => 1,
            'fields' => 'ids',
            'meta_query' => [
                'relation' => 'AND',
                ['key' => '_riv_property_id', 'value' => (string) $property_id, 'compare' => '='],
                ['key' => '_riv_status', 'value' => ['pending', 'confirmed'], 'compare' => 'IN'],
                ['key' => '_riv_checkin', 'value' => $checkout, 'compare' => '<', 'type' => 'DATE'],
                ['key' => '_riv_checkout', 'value' => $checkin, 'compare' => '>', 'type' => 'DATE'],
            ],
        ]);

        return !empty($conflicts);
    }

    /** Strict ISO date validation; check-in cannot be in the past. */
    private static function is_valid_date($date) {
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, wp_timezone());
        return $parsed && $parsed->format('Y-m-d') === $date && $date >= current_time('Y-m-d');
    }
}
