<?php
/** Lightweight booking-manager tests with WordPress function stubs. */
define('ABSPATH', __DIR__ . '/');
class WP_Error { private $code; private $message; public function __construct($code, $message) { $this->code = $code; $this->message = $message; } public function get_error_code() { return $this->code; } public function get_error_message() { return $this->message; } }
function is_wp_error($value) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function wp_timezone() { return new DateTimeZone('UTC'); }
function current_time($type) { return $type === 'Y-m-d' ? '2026-01-01' : '2026-01-01 00:00:00'; }
function is_email($email) { return (bool) filter_var($email, FILTER_VALIDATE_EMAIL); }
function absint($value) { return abs((int) $value); }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function sanitize_textarea_field($value) { return trim(strip_tags((string) $value)); }
function wp_insert_post($post, $return_error = false) {
    $id = count($GLOBALS['posts']) + 1;
    $GLOBALS['posts'][$id] = $post;
    return $id;
}
function get_posts($args) {
    foreach ($GLOBALS['posts'] as $id => $post) {
        $meta = $post['meta_input'];
        if (($meta['_riv_property_id'] ?? '') !== (string) $args['meta_query'][0]['value']) continue;
        if (!in_array($meta['_riv_status'] ?? '', ['pending', 'confirmed'], true)) continue;
        if (($meta['_riv_checkin'] ?? '') < $args['meta_query'][2]['value'] && ($meta['_riv_checkout'] ?? '') > $args['meta_query'][3]['value']) return [$id];
    }
    return [];
}
function add_option($name, $value, $deprecated = '', $autoload = 'yes') {
    if (array_key_exists($name, $GLOBALS['options'])) return false;
    $GLOBALS['options'][$name] = $value;
    return true;
}
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function delete_option($name) { unset($GLOBALS['options'][$name]); return true; }
function number_format_i18n($number, $decimals = 0) { return number_format($number, $decimals, '.', ','); }
function wp_date($format, $timestamp = null) { return date($format, $timestamp); }

$GLOBALS['posts'] = [];
$GLOBALS['options'] = [];
require_once __DIR__ . '/../includes/class-pricing.php';
require_once __DIR__ . '/../includes/class-booking-manager.php';

$property = [
    'name' => 'Test property',
    'min_nights' => 1,
    'seasons' => [['start' => '01-01', 'end' => '12-31', 'price' => 100]],
];
$customer = ['name' => 'Test User', 'email' => 'test@example.com', 'phone' => '123456789', 'guests' => 2, 'message' => '', 'checkin' => '2026-02-10', 'checkout' => '2026-02-13'];
$tests = [];
$first = RIV_Booking_Manager::create_request(1, $property, $customer, []);
$tests[] = ['first valid request is created', is_int($first) && $first === 1];
$overlap = RIV_Booking_Manager::create_request(1, $property, $customer, []);
$tests[] = ['overlapping local request is rejected', is_wp_error($overlap) && $overlap->get_error_code() === 'dates_unavailable'];
$adjacent = $customer;
$adjacent['checkin'] = '2026-02-13';
$adjacent['checkout'] = '2026-02-15';
$second = RIV_Booking_Manager::create_request(1, $property, $adjacent, []);
$tests[] = ['back-to-back stay is allowed', is_int($second) && $second === 2];
$external = $customer;
$external['checkin'] = '2026-03-10';
$external['checkout'] = '2026-03-12';
$blocked = RIV_Booking_Manager::create_request(2, $property, $external, ['2026-03-11']);
$tests[] = ['external blocked date is rejected', is_wp_error($blocked) && $blocked->get_error_code() === 'dates_unavailable'];
$invalid = $customer;
$invalid['guests'] = 51;
$bad_guests = RIV_Booking_Manager::create_request(3, $property, $invalid, []);
$tests[] = ['guest count above form maximum is rejected', is_wp_error($bad_guests) && $bad_guests->get_error_code() === 'invalid_customer_data'];

$failed = 0;
foreach ($tests as [$label, $passed]) {
    echo ($passed ? 'PASS' : 'FAIL') . ': ' . $label . PHP_EOL;
    if (!$passed) $failed++;
}
exit($failed ? 1 : 0);

