<?php
require_once __DIR__ . "/../includes/subscription.php";
require_once __DIR__ . "/../includes/i18n.php";

$passed = 0;
$failed = 0;

function expect_subscription($condition, $message)
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL: " . $message . "\n");
}

function entitlement_rows_for($planCode)
{
    $matrix = [
        "free" => [
            "conversion_history" => [null, 1], "favorite_currencies" => [3, 1],
            "price_alerts" => [0, 0], "historical_charts" => [null, 0],
            "advanced_statistics" => [null, 0], "crypto_access" => [null, 0],
            "gold_virtual_purchase" => [null, 0],
        ],
        "pro" => [
            "conversion_history" => [null, 1], "favorite_currencies" => [20, 1],
            "price_alerts" => [20, 1], "historical_charts" => [null, 1],
            "advanced_statistics" => [null, 1], "crypto_access" => [null, 1],
            "gold_virtual_purchase" => [null, 0],
        ],
        "premium" => [
            "conversion_history" => [null, 1], "favorite_currencies" => [20, 1],
            "price_alerts" => [20, 1], "historical_charts" => [null, 1],
            "advanced_statistics" => [null, 1], "crypto_access" => [null, 1],
            "gold_virtual_purchase" => [null, 1],
        ],
    ];
    $rows = [];
    foreach ($matrix[$planCode] as $code => $values) {
        $rows[] = ["feature_code" => $code, "numeric_limit" => $values[0], "is_enabled" => $values[1]];
    }
    return $rows;
}

$expectedPlanFeatures = [
    "conversion_history", "favorite_currencies", "price_alerts", "historical_charts",
    "advanced_statistics", "crypto_access", "gold_virtual_purchase",
];
expect_subscription(subscription_plan_feature_codes() === $expectedPlanFeatures, "one centralized set of plan entitlement identifiers");

$plans = [];
foreach (["free", "pro", "premium"] as $planCode) {
    $entitlements = subscription_normalize_entitlements(entitlement_rows_for($planCode));
    expect_subscription(is_array($entitlements), $planCode . " entitlement contract is complete");
    $plans[$planCode] = ["plan_code" => $planCode, "is_valid" => true, "entitlements" => $entitlements];
    expect_subscription($entitlements["conversion_history"]["is_enabled"] && $entitlements["conversion_history"]["numeric_limit"] === null, $planCode . " conversion history is unlimited");
}
expect_subscription($plans["free"]["entitlements"]["favorite_currencies"]["numeric_limit"] === 3, "Free favorite limit is three");
expect_subscription($plans["pro"]["entitlements"]["favorite_currencies"]["numeric_limit"] === 20, "Pro favorite limit is twenty");
expect_subscription($plans["premium"]["entitlements"]["favorite_currencies"]["numeric_limit"] === 20, "Premium favorite limit is twenty");
expect_subscription(!$plans["free"]["entitlements"]["historical_charts"]["is_enabled"], "Free historical charts are disabled");
expect_subscription(subscription_allows_historical_charts($plans["pro"]), "active Pro can access historical charts");
expect_subscription(subscription_allows_historical_charts($plans["premium"]), "active Premium can access historical charts");
expect_subscription(!$plans["free"]["entitlements"]["historical_charts"]["is_enabled"], "Free chart entitlement is disabled");
expect_subscription(!$plans["pro"]["entitlements"]["gold_virtual_purchase"]["is_enabled"], "Pro gold trading remains disabled");
expect_subscription($plans["pro"]["entitlements"]["crypto_access"]["is_enabled"], "Pro planned crypto access allocation is retained");
expect_subscription($plans["premium"]["entitlements"]["gold_virtual_purchase"]["is_enabled"], "Premium planned gold access allocation is retained");

$fallback = free_subscription_fallback();
expect_subscription(!$fallback["is_valid"] && !subscription_allows_historical_charts($fallback), "fallback display data cannot grant paid chart access");
expect_subscription($fallback["entitlements"]["conversion_history"]["numeric_limit"] === null, "fallback history is unlimited");
expect_subscription(subscription_normalize_entitlements(array_slice(entitlement_rows_for("free"), 1)) === false, "missing required entitlement fails closed");
$malformedRows = entitlement_rows_for("pro");
$malformedRows[0]["feature_code"] = "unrecognized_feature";
expect_subscription(subscription_normalize_entitlements($malformedRows) === false, "unknown entitlement fails closed");
$malformedRows = entitlement_rows_for("premium");
$malformedRows[1]["numeric_limit"] = "3.5";
expect_subscription(subscription_normalize_entitlements($malformedRows) === false, "malformed limit fails closed");

expect_subscription(subscription_assignment_is_active("2026-12-01 00:00:00", null, false, strtotime("2027-01-01 00:00:00")), "non-expiring Free assignment is active");
expect_subscription(subscription_assignment_is_active("2026-12-01 00:00:00", "2027-02-01 00:00:00", true, strtotime("2027-01-01 00:00:00")), "unexpired paid assignment is active");
expect_subscription(!subscription_assignment_is_active("2026-12-01 00:00:00", "2026-12-31 23:59:59", true, strtotime("2027-01-01 00:00:00")), "expired paid assignment is inactive");
expect_subscription(!subscription_assignment_is_active("2027-01-02 00:00:00", "2027-02-01 00:00:00", true, strtotime("2027-01-01 00:00:00")), "future paid assignment is inactive");
expect_subscription(!subscription_assignment_is_active("invalid", "2027-02-01 00:00:00", true, strtotime("2027-01-01 00:00:00")), "invalid assignment dates fail closed");

$fetchCount = 0;
$fetch = static function () use (&$fetchCount) {
    $fetchCount++;
    return ["status" => "ok"];
};
expect_subscription(subscription_historical_chart_request(null, $plans["pro"], $fetch)["status"] === 401, "guest chart requests are unauthorized");
expect_subscription(subscription_historical_chart_request(["id" => 5], $plans["free"], $fetch)["status"] === 403, "valid Free subscription is forbidden from charts");
expect_subscription(subscription_historical_chart_request(["id" => 1], $fallback, $fetch)["status"] === 403, "Free chart requests are forbidden");
expect_subscription($fetchCount === 0, "unauthorized chart requests never call the data fetcher");
expect_subscription(subscription_historical_chart_request(["id" => 1], $plans["pro"], $fetch)["status"] === 200, "Pro chart fetch succeeds");
expect_subscription(subscription_historical_chart_request(["id" => 2], $plans["premium"], $fetch)["status"] === 200, "Premium chart fetch succeeds");
expect_subscription($fetchCount === 2, "only authorized chart requests call the data fetcher");
$expiredSubscription = $plans["pro"];
$expiredSubscription["is_valid"] = false;
expect_subscription(subscription_historical_chart_request(["id" => 3], $expiredSubscription, $fetch)["status"] === 403, "expired or invalid subscription cannot fetch charts");
expect_subscription(subscription_historical_chart_request(["id" => 4], [], $fetch)["status"] === 403, "missing subscription cannot fetch charts");
expect_subscription($fetchCount === 2, "expired and missing subscriptions do not call the data fetcher");

expect_subscription(subscription_feature_is_planned("favorite_currencies"), "favorites are labelled as planned");
expect_subscription(subscription_feature_is_planned("price_alerts"), "alerts are labelled as planned");
expect_subscription(subscription_feature_is_planned("crypto_portfolio"), "unallocated portfolio remains planned");
expect_subscription(subscription_feature_is_planned("gold_transaction_history"), "unallocated transaction history remains planned");
expect_subscription(!subscription_feature_is_planned("historical_charts"), "historical charts are currently available to eligible plans");
$_SESSION["locale"] = "en";
expect_subscription(app_text("coming_soon") === "Coming soon", "planned features have an English coming-soon label");
expect_subscription(strpos(app_text("historical_chart_subscription_required"), "active Pro and Premium") !== false, "English chart access message identifies eligible plans");
$_SESSION["locale"] = "ar";
expect_subscription(app_text("coming_soon") === "قريباً", "planned features have an Arabic coming-soon label");
expect_subscription(strpos(app_text("historical_chart_subscription_required"), "برو ومميز") !== false, "Arabic chart access message identifies eligible plans");

$tierMigration = file_get_contents(__DIR__ . "/../migrations/20261127_subscription_tiers_usd.sql");
$priceRows = ["('free', 'monthly', 30, 0.00, 'USD')", "('free', 'annual', 365, 0.00, 'USD')", "('pro', 'monthly', 30, 5.00, 'USD')", "('pro', 'annual', 365, 48.00, 'USD')", "('premium', 'monthly', 30, 15.00, 'USD')", "('premium', 'annual', 365, 144.00, 'USD')"];
foreach ($priceRows as $priceRow) {
    expect_subscription(strpos($tierMigration, $priceRow) !== false, "existing plan price and duration preserved: " . $priceRow);
}

$consistencyMigration = file_get_contents(__DIR__ . "/../migrations/20270101_subscription_entitlement_consistency.sql");
preg_match_all("/\\('(free|pro|premium)', '([a-z_]+)', (NULL|[0-9]+), ([01])\\)/", $consistencyMigration, $migrationRows, PREG_SET_ORDER);
$actualRows = [];
foreach ($migrationRows as $row) {
    $actualRows[$row[1]][$row[2]] = [$row[3] === "NULL" ? null : (int) $row[3], (int) $row[4]];
}
foreach (["free", "pro", "premium"] as $planCode) {
    foreach (entitlement_rows_for($planCode) as $row) {
        $expected = [$row["numeric_limit"], (int) $row["is_enabled"]];
        expect_subscription(($actualRows[$planCode][$row["feature_code"]] ?? null) === $expected, $planCode . " migration matches approved entitlement " . $row["feature_code"]);
    }
}
expect_subscription(stripos($consistencyMigration, "ON DUPLICATE KEY UPDATE") !== false, "entitlement migration can be repeated safely");

fwrite(STDOUT, "Subscription entitlement tests: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
