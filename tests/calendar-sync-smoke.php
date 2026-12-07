<?php
/** Lightweight smoke tests for RIV_Calendar_Sync. */
if (!defined('ABSPATH')) define('ABSPATH', __DIR__);
if (!defined('HOUR_IN_SECONDS')) define('HOUR_IN_SECONDS', 3600);
class WP_Error {
    private $code; private $message;
    public function __construct($code, $message = '') { $this->code = $code; $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
$GLOBALS['riv_test_options'] = [
    'riv_settings' => ['sync_hours' => 6, 'properties' => [1 => ['ical' => 'https://example.test/feed.ics'], 2 => ['ical' => ''], 3 => ['ical' => '']]],
    'riv_blocked_dates' => [1 => ['dates' => ['2030-01-01'], 'synced' => 'old']],
];
$GLOBALS['riv_http_response'] = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20300102\r\nDTEND;VALUE=DATE:20300103\r\nEND:VEVENT\r\nEND:VCALENDAR";
function __($text) { return $text; }
function absint($value) { return abs((int) $value); }
function get_option($key, $default = false) { return $key === 'admin_email' ? 'admin@example.test' : ($GLOBALS['riv_test_options'][$key] ?? $default); }
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, is_array($args) ? $args : []); }
function update_option($key, $value, $autoload = null) { $GLOBALS['riv_test_options'][$key] = $value; return true; }
function add_option($key, $value, $deprecated = '', $autoload = 'yes') { if (array_key_exists($key, $GLOBALS['riv_test_options'])) return false; $GLOBALS['riv_test_options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['riv_test_options'][$key]); return true; }
function current_time($type) { return $type === 'mysql' ? '2026-12-07 12:00:00' : '2026-12-07'; }
function wp_http_validate_url($url) { return filter_var($url, FILTER_VALIDATE_URL) !== false; }
function wp_safe_remote_get($url, $args) { return ['response' => ['code' => 200], 'body' => $GLOBALS['riv_http_response'], 'args' => $args]; }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_remote_retrieve_response_code($response) { return $response['response']['code']; }
function wp_remote_retrieve_body($response) { return $response['body']; }
require_once __DIR__ . '/../includes/class-ical-parser.php';
require_once __DIR__ . '/../includes/class-settings.php';
require_once __DIR__ . '/../includes/class-calendar-sync.php';

$passed = 0;
function check($condition, $message) { global $passed; if (!$condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } echo "PASS: $message\n"; $passed++; }

$result = RIV_Calendar_Sync::sync_all();
check(is_array($result) && count($result) === 3, 'sync processes all configured property slots');
check(get_option('riv_blocked_dates')[1]['dates'] === ['2030-01-02'], 'successful feed replaces blocked-date snapshot');
check(strpos($result[1], 'no iCalendar URL') !== false, 'unconfigured feed is reported');

// Invalid feed must not overwrite the last successful snapshot.
$GLOBALS['riv_http_response'] = 'not an iCalendar document';
$result = RIV_Calendar_Sync::sync_all();
check(get_option('riv_blocked_dates')[1]['dates'] === ['2030-01-02'], 'invalid feed preserves previous successful snapshot');

// Existing lock prevents a second synchronization from running.
$GLOBALS['riv_test_options']['riv_calendar_sync_lock'] = time();
$result = RIV_Calendar_Sync::sync_all();
check(is_wp_error($result) && $result->get_error_message() !== '', 'active synchronization lock prevents concurrent run');

echo "OK: {$passed} calendar-sync smoke tests passed.\n";
