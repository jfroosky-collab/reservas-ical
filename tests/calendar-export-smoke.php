<?php
/** Smoke tests for private iCalendar export. Run: php tests/calendar-export-smoke.php */
define('ABSPATH', __DIR__);

$GLOBALS['riv_options'] = ['riv_export_tokens' => [1 => 'existing-token']];
$GLOBALS['riv_posts'] = [
    (object) ['ID' => 101, 'post_date_gmt' => '2026-12-01 10:00:00'],
    (object) ['ID' => 102, 'post_date_gmt' => '2026-12-02 10:00:00'],
    (object) ['ID' => 103, 'post_date_gmt' => '2026-12-03 10:00:00'],
];
$GLOBALS['riv_meta'] = [
    101 => ['_riv_checkin' => '2027-01-10', '_riv_checkout' => '2027-01-15'],
    102 => ['_riv_checkin' => '2027-02-01', '_riv_checkout' => '2027-02-04'],
    103 => ['_riv_checkin' => '2027-02-10', '_riv_checkout' => '2027-02-08'], // invalid interval
];
$GLOBALS['riv_last_query'] = [];

function add_action($hook, $callback, $priority = 10) {}
function get_option($key, $default = false) { return $GLOBALS['riv_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['riv_options'][$key] = $value; return true; }
function wp_generate_password($length, $special = true, $extra = false) { return str_repeat('x', $length); }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function home_url($path = '/') { return 'https://example.test' . $path; }
function absint($value) { return abs((int) $value); }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function wp_unslash($value) { return $value; }
function status_header($code) {}
function get_posts($args) { $GLOBALS['riv_last_query'] = $args; return $GLOBALS['riv_posts']; }
function get_post_meta($id, $key, $single = true) { return $GLOBALS['riv_meta'][$id][$key] ?? ''; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }

final class RIV_Settings {
    public static function get() { return ['properties' => [1 => ['name' => 'Casa, Mar; Sol\\Praia']]]; }
}
final class RIV_Booking_Manager { const POST_TYPE = 'riv_pedido'; }

require_once __DIR__ . '/../includes/class-calendar-export.php';

$tests = 0;
function check($condition, $message) {
    global $tests;
    $tests++;
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

$export = new RIV_Calendar_Export();
$export->ensure_tokens();
$tokens = get_option('riv_export_tokens');
check($tokens[1] === 'existing-token', 'existing export token remains stable');
check(strlen($tokens[2]) === 48 && strlen($tokens[3]) === 48, 'missing property tokens are generated');

$urls = RIV_Calendar_Export::get_feed_urls();
check(strpos($urls[1], 'riv_ical_export=1') !== false && strpos($urls[1], 'property=1') !== false, 'feed URL includes endpoint and property');
check(strpos($urls[1], 'token=existing-token') !== false, 'feed URL includes private token');

$ics = RIV_Calendar_Export::build_calendar(1);
check(strpos($ics, "BEGIN:VCALENDAR\r\n") === 0 && substr($ics, -15) === "END:VCALENDAR\r\n", 'calendar has valid envelope and CRLF endings');
check(strpos($ics, 'DTSTART;VALUE=DATE:20270110') !== false, 'booking check-in is exported as all-day event');
check(strpos($ics, 'DTEND;VALUE=DATE:20270115') !== false, 'checkout is exported as exclusive end date');
check(substr_count($ics, 'BEGIN:VEVENT') === 2, 'invalid date ranges are excluded');
check(strpos($ics, 'Casa\\, Mar\\; Sol\\\\Praia') !== false, 'calendar name escapes comma, semicolon and backslash');
check(strpos($ics, 'STATUS:CONFIRMED') !== false && strpos($ics, 'TRANSP:OPAQUE') !== false, 'events block availability in subscribed calendars');
check(in_array(['key' => '_riv_status', 'value' => ['pending', 'confirmed'], 'compare' => 'IN'], $GLOBALS['riv_last_query']['meta_query'], true), 'export query includes pending and confirmed statuses only');
check(strpos($ics, 'DTSTAMP:20261201T100000Z') !== false, 'event timestamp uses booking creation time');
check(RIV_Calendar_Export::build_calendar(4) === '', 'invalid property ID does not produce a feed');

$long_line = RIV_Calendar_Export::fold_line('SUMMARY:' . str_repeat('á', 50));
check(strpos($long_line, "\r\n ") !== false, 'long UTF-8 lines are folded without splitting continuation bytes');

echo "\n{$tests} calendar export smoke tests passed.\n";
