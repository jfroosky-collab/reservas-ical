<?php
/**
 * Plugin Name: Reservas iCal para Alojamentos
 * Description: Accommodation availability calendars synchronized with iCalendar feeds and booking requests subject to confirmation.
 * Version: 1.1.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: João Gomes
 * Text Domain: reservas-ical
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-ical-parser.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-pricing.php';
require_once __DIR__ . '/includes/class-booking-manager.php';
require_once __DIR__ . '/includes/class-calendar-sync.php';
require_once __DIR__ . '/includes/class-calendar-export.php';
require_once __DIR__ . '/admin/class-admin.php';
require_once __DIR__ . '/public/class-public.php';

final class RIV_Reservas_iCal {
    const OPTION = 'riv_settings';
    const CRON_HOOK = 'riv_sync_ical_feeds';
    const CPT = 'riv_pedido';

    public function __construct() {
        new RIV_Admin();
        new RIV_Public();
        new RIV_Calendar_Export();

        add_action('init', [$this, 'register_post_type']);
        add_action('init', ['RIV_Calendar_Sync', 'maybe_schedule']);
        add_filter('cron_schedules', ['RIV_Calendar_Sync', 'register_schedules']);
        add_action(self::CRON_HOOK, ['RIV_Calendar_Sync', 'sync_all']);
    }

    /** Register the private post type used to store booking requests. */
    public function register_post_type() {
        register_post_type(self::CPT, [
            'labels' => [
                'name' => __('Booking requests', 'reservas-ical-vrbo'),
                'singular_name' => __('Booking request', 'reservas-ical-vrbo'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'menu_icon' => 'dashicons-calendar-alt',
            'supports' => ['title'],
            'capability_type' => 'post',
            'map_meta_cap' => true,
        ]);
    }
}

/** Clear the scheduled event when the plugin is deactivated. */
function riv_deactivate_plugin() {
    wp_clear_scheduled_hook(RIV_Reservas_iCal::CRON_HOOK);
    delete_option(RIV_Calendar_Sync::LOCK_OPTION);
}
register_deactivation_hook(__FILE__, 'riv_deactivate_plugin');

new RIV_Reservas_iCal();
