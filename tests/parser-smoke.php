<?php
/** Lightweight parser regression tests; run with: php tests/parser-smoke.php */
define('ABSPATH', __DIR__);
require_once __DIR__ . '/../includes/class-ical-parser.php';

$tests = 0;
function assertSameValue($expected, $actual, $message) {
    global $tests;
    $tests++;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true) . "\n");
        exit(1);
    }
}

$basic = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20270110\r\nDTEND;VALUE=DATE:20270113\r\nEND:VEVENT\r\nEND:VCALENDAR";
assertSameValue(['2027-01-10', '2027-01-11', '2027-01-12'], RIV_ICAL_Parser::parse($basic), 'DTEND must be exclusive');

$cancelled = "BEGIN:VCALENDAR\nBEGIN:VEVENT\nSTATUS:CANCELLED\nDTSTART;VALUE=DATE:20270110\nDTEND;VALUE=DATE:20270112\nEND:VEVENT\nEND:VCALENDAR";
assertSameValue([], RIV_ICAL_Parser::parse($cancelled), 'Cancelled events must not block dates');

$folded = "BEGIN:VCALENDAR\nBEGIN:VEVENT\nSUMMARY:An event with a folded\n  description\nDTSTART;VALUE=DATE:20270201\nDTEND;VALUE=DATE:20270202\nEND:VEVENT\nEND:VCALENDAR";
assertSameValue(['2027-02-01'], RIV_ICAL_Parser::parse($folded), 'LF folded lines must be unfolded');

assertSameValue(null, RIV_ICAL_Parser::parse('not an iCalendar feed'), 'Invalid feeds must return null');

echo "OK: {$tests} parser smoke tests passed.\n";
