<?php
/** Lightweight pricing regression tests; run with: php tests/pricing-smoke.php */
define('ABSPATH', __DIR__);
function wp_timezone() { return new DateTimeZone('UTC'); }
function wp_date($format, $timestamp) { return date($format, $timestamp); }
function number_format_i18n($number, $decimals = 0) { return number_format($number, $decimals, '.', ','); }
function __($text, $domain = null) { return $text; }
function absint($value) { return abs((int) $value); }
require_once __DIR__ . '/../includes/class-pricing.php';

$tests = 0;
function assertPricing($expected, $actual, $message) {
    global $tests;
    $tests++;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true) . "\n");
        exit(1);
    }
}

$seasons = [
    ['start' => '01-01', 'end' => '06-30', 'price' => 100.0],
    ['start' => '07-01', 'end' => '12-31', 'price' => 150.0],
];
$pricing = RIV_Pricing::calculate($seasons, '2027-06-30', '2027-07-02');
assertPricing(250.0, $pricing['total'], 'A stay crossing seasons must apply the nightly rate for each night');
assertPricing(2, $pricing['nights'], 'Checkout date must be exclusive');
assertPricing(2, count($pricing['segments']), 'Different nightly rates must produce separate segments');

$cross_year = RIV_Pricing::calculate([
    ['start' => '12-26', 'end' => '01-02', 'price' => 200.0],
], '2027-12-31', '2028-01-03');
assertPricing(600.0, $cross_year['total'], 'A season crossing the year boundary must match both dates');

assertPricing(false, RIV_Pricing::calculate($seasons, '2027-02-30', '2027-03-02'), 'Invalid calendar dates must be rejected');
assertPricing(false, RIV_Pricing::calculate($seasons, '2027-07-02', '2027-07-02'), 'Zero-night stays must be rejected');
assertPricing(false, RIV_Pricing::calculate([], '2027-01-01', '2027-01-02'), 'A stay without a configured nightly rate must be rejected');

$formatted = RIV_Pricing::format($pricing);
assertPricing(true, is_string($formatted) && strpos($formatted, '100.00') !== false && strpos($formatted, '150.00') !== false, 'Formatted breakdown must include both nightly rates');

echo "OK: {$tests} pricing smoke tests passed.\n";
