<?php
require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/currency_metadata.php";

$passed = 0;
$failed = 0;

function expect_minor_units($code, $expected)
{
    global $passed, $failed;
    if (currency_minor_units($code) === $expected) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL: minor units for " . $code . "\n");
}

expect_minor_units("USD", 2);
expect_minor_units("EUR", 2);
expect_minor_units("JOD", 3);
expect_minor_units("KWD", 3);
expect_minor_units("BHD", 3);
expect_minor_units("JPY", 0);
expect_minor_units("CLF", 4);
expect_minor_units("XXX", null);
expect_minor_units("ZZZ", null);
expect_minor_units("usd", 2);

foreach (array_keys(CURRENCIES) as $code) {
    if (!array_key_exists($code, ISO_4217_MINOR_UNITS)) {
        $failed++;
        fwrite(STDERR, "FAIL: supported currency missing metadata: " . $code . "\n");
    } else {
        $passed++;
    }
}

$unknown = currency_metadata("ZZZ");
$undefined = currency_metadata("XXX");
if ($unknown["known"] === false && $undefined["known"] === true && $undefined["minor_units"] === null) {
    $passed++;
} else {
    $failed++;
    fwrite(STDERR, "FAIL: unknown and undefined-unit currencies are distinguishable\n");
}

fwrite(STDOUT, "Currency metadata tests: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
