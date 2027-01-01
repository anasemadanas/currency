<?php
require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/converter.php";

$cases = [["10", "USD", "JOD", 0.709, 7.090], ["1.234", "JOD", "USD", 1.41, 1.74], ["10", "USD", "JPY", 150.25, 1503], ["10.01", "USD", "EUR", 0.95, 9.51], ["1", "USD", "USD", 1, 1]];
$passed = 0; $failed = 0;
foreach ($cases as [$amount, $from, $to, $rate, $expected]) {
    $result = calculate_conversion_with_quote($amount, $from, $to, ["rate" => $rate]);
    if (($result["ok"] ?? false) && abs($result["result"]["converted"] - $expected) < 1e-9) $passed++;
    else { $failed++; fwrite(STDERR, "FAIL: $amount $from to $to\n"); }
}
$identity = perform_currency_conversion("1.234", "JOD", "JOD");
if (($identity["ok"] ?? false) && $identity["result"]["converted"] === 1.234) $passed++;
else { $failed++; fwrite(STDERR, "FAIL: identity conversion should not need an exchange-rate request\n"); }
foreach ([0, -1, INF, NAN, "bad"] as $rate) {
    $result = calculate_conversion_with_quote("1", "USD", "EUR", ["rate" => $rate]);
    if (!$result["ok"]) $passed++; else { $failed++; fwrite(STDERR, "FAIL: invalid rate accepted\n"); }
}
foreach ([["0", 1], ["-1", 1], ["0.00001", 100000], ["1000000000", 1], ["1000000001", 1], ["10", 1e308]] as [$amount, $rate]) {
    $result = calculate_conversion_with_quote($amount, "USD", "EUR", ["rate" => $rate]);
    if (($amount === "0" || $amount === "-1" || $amount === "1000000001" || $rate === 1e308) ? !$result["ok"] : $result["ok"]) $passed++;
    else { $failed++; fwrite(STDERR, "FAIL: boundary $amount x $rate\n"); }
}
$unknown = calculate_conversion_with_quote("1", "USD", "ZZZ", ["rate" => 1]);
if (!$unknown["ok"]) $passed++; else $failed++;
fwrite(STDOUT, "Currency conversion tests: $passed passed, $failed failed.\n");
exit($failed === 0 ? 0 : 1);
