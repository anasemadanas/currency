<?php
require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/market_data.php";

$passed = 0;
$failed = 0;

function expect_api_cache($condition, $message)
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL: " . $message . "\n");
}

function fake_rate_body($base, $updatedAt, $nextUpdate, $targetRate)
{
    return json_encode([
        "result" => "success",
        "base_code" => $base,
        "time_last_update_unix" => $updatedAt,
        "time_next_update_unix" => $nextUpdate,
        "rates" => [$base => 1, "EUR" => $targetRate],
    ]);
}

$cacheDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "currency-api-regression-" . bin2hex(random_bytes(6));
mkdir($cacheDirectory, 0700);
$validator = static function ($data) {
    return is_array($data) && is_int($data["value"] ?? null);
};

market_data_write_cache("fresh", ["value" => 11], $cacheDirectory, 10000);
$marketFetches = 0;
$marketFetcher = static function () use (&$marketFetches) {
    $marketFetches++;
    return [json_encode(["value" => 12]), "", 200, null];
};
$permitted = static function () { return true; };
$fresh = market_data_cached_json("fresh", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 10100,
    "fetcher" => $marketFetcher, "request_permitted" => $permitted,
]);
expect_api_cache($fresh["data"]["value"] === 11 && !$fresh["stale"] && $marketFetches === 0, "fresh market cache avoids a provider request");

$refreshed = market_data_cached_json("fresh", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 10301,
    "fetcher" => $marketFetcher, "request_permitted" => $permitted,
]);
expect_api_cache($refreshed["data"]["value"] === 12 && $marketFetches === 1, "expired market cache refreshes once");
$again = market_data_cached_json("fresh", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 10302,
    "fetcher" => $marketFetcher, "request_permitted" => $permitted,
]);
expect_api_cache($again["data"]["value"] === 12 && $marketFetches === 1, "identical subsequent request reuses refreshed data");

market_data_write_cache("long-ttl", ["value" => 13], $cacheDirectory, 10500);
$longTtl = market_data_cached_json("long-ttl", "https://fixture.test/history", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 10500 + 3601,
    "fresh_seconds" => 21600, "fetcher" => $marketFetcher, "request_permitted" => $permitted,
]);
expect_api_cache($longTtl["data"]["value"] === 13 && !$longTtl["stale"] && $marketFetches === 1, "configured six-hour market history TTL avoids unnecessary refresh");

$corruptPath = market_data_cache_path("corrupt", $cacheDirectory);
file_put_contents($corruptPath, "{broken json");
$recovered = market_data_cached_json("corrupt", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 11000,
    "fetcher" => $marketFetcher, "request_permitted" => $permitted,
]);
expect_api_cache($recovered["data"]["value"] === 12, "corrupt market cache is ignored and replaced");

market_data_write_cache("stale", ["value" => 21], $cacheDirectory, 12000);
$timeoutFetcher = static function () { return [null, "timed out", 0, null]; };
$stale = market_data_cached_json("stale", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 12301,
    "fetcher" => $timeoutFetcher, "request_permitted" => $permitted,
]);
expect_api_cache($stale["data"]["value"] === 21 && $stale["stale"] && $stale["error"] === "connection_or_timeout", "provider timeout uses recent stale market data");
$tooOld = market_data_cached_json("stale", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 16002,
    "fetcher" => $timeoutFetcher, "request_permitted" => $permitted,
]);
expect_api_cache($tooOld["data"] === null && $tooOld["stale"], "market cache older than the stale bound is not served");

$rateLimitedFetcher = static function () { return ["", "", 429, "120"]; };
$limited = market_data_cached_json("stale", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 12302,
    "fetcher" => $rateLimitedFetcher, "request_permitted" => $permitted,
]);
expect_api_cache($limited["stale"] && $limited["error"] === "rate_limited", "HTTP 429 is identified and stale market data is preserved");
expect_api_cache(provider_cooldown_active("https://fixture.test/data", $cacheDirectory, 12303), "429 Retry-After prevents immediate provider retries");

$invalid = market_data_cached_json("invalid", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 13000,
    "fetcher" => static function () { return ["{\"wrong\":true}", "", 200, null]; },
    "request_permitted" => $permitted,
]);
expect_api_cache($invalid["data"] === null && $invalid["error"] === "invalid_response", "invalid provider payload is not cached or fabricated");

$outage = market_data_cached_json("outage", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 15000,
    "fetcher" => static function () { return ["", "", 503, null]; },
    "request_permitted" => $permitted,
]);
expect_api_cache($outage["data"] === null && $outage["error"] === "provider_unavailable", "HTTP 5xx is surfaced as provider failure");

$old = market_data_read_cache("stale", $validator, $cacheDirectory, 11999);
expect_api_cache($old === null, "future cache timestamps are rejected");
file_put_contents(market_data_cache_path("oversized", $cacheDirectory), str_repeat("x", 4194305));
expect_api_cache(market_data_read_cache("oversized", $validator, $cacheDirectory, 16002) === null, "oversized cache file is rejected before parsing");
$expiredCachePath = market_data_cache_path("expired-on-disk", $cacheDirectory);
file_put_contents($expiredCachePath, "{} ");
touch($expiredCachePath, time() - MARKET_DATA_CACHE_MAX_AGE_SECONDS - 1);
market_data_prune_cache($cacheDirectory, time());
expect_api_cache(!is_file($expiredCachePath), "old market cache files are pruned");

$isolatedA = $cacheDirectory . DIRECTORY_SEPARATOR . "a";
$isolatedB = $cacheDirectory . DIRECTORY_SEPARATOR . "b";
mkdir($isolatedA, 0700);
mkdir($isolatedB, 0700);
market_data_write_cache("same", ["value" => 31], $isolatedA, 17000);
market_data_write_cache("same", ["value" => 32], $isolatedB, 17000);
expect_api_cache(market_data_read_cache("same", $validator, $isolatedA, 17001)["data"]["value"] === 31
    && market_data_read_cache("same", $validator, $isolatedB, 17001)["data"]["value"] === 32, "cache directories isolate otherwise identical keys");

$lock = cache_refresh_lock(market_data_cache_path("locked", $cacheDirectory));
$secondLock = cache_refresh_lock(market_data_cache_path("locked", $cacheDirectory));
expect_api_cache(is_resource($lock) && $secondLock === false, "nonblocking refresh lock prevents concurrent duplicate refresh");
cache_refresh_unlock($lock);

market_data_write_cache("lock-contention", ["value" => 41], $cacheDirectory, 18000);
$contentionPath = market_data_cache_path("lock-contention", $cacheDirectory);
$contentionLock = cache_refresh_lock($contentionPath);
$contentionFetches = 0;
$contentionResult = market_data_cached_json("lock-contention", "https://fixture.test/data", $validator, [
    "cache_directory" => $cacheDirectory, "now" => 18301,
    "fetcher" => static function () use (&$contentionFetches) {
        $contentionFetches++;
        return [json_encode(["value" => 42]), "", 200, null];
    },
    "request_permitted" => $permitted,
]);
expect_api_cache($contentionResult["data"]["value"] === 41 && $contentionResult["stale"]
    && $contentionResult["error"] === "refresh_in_progress" && $contentionFetches === 0,
    "concurrent market refresh serves bounded stale data without a second provider call");
cache_refresh_unlock($contentionLock);
expect_api_cache(is_file($contentionPath . ".refresh.lock"), "refresh lock file remains stable for safe inter-process locking");

market_data_write_cache("backup-recovery", ["value" => 51], $cacheDirectory, 19000);
$backupPath = market_data_cache_path("backup-recovery", $cacheDirectory);
rename($backupPath, $backupPath . ".bak");
$backupReadable = market_data_read_cache("backup-recovery", $validator, $cacheDirectory, 19001);
expect_api_cache($backupReadable["data"]["value"] === 51, "valid backup remains readable when primary cache is absent");
market_data_write_cache("backup-recovery", ["value" => 52], $cacheDirectory, 19002);
expect_api_cache(!is_file($backupPath . ".bak")
    && market_data_read_cache("backup-recovery", $validator, $cacheDirectory, 19003)["data"]["value"] === 52,
    "successful cache replacement removes a recovered backup");

$rateFetches = 0;
$rateFetcher = static function () use (&$rateFetches) {
    $rateFetches++;
    return [fake_rate_body("USD", 20000, 30000, 0.9), "", 200, null];
};
$rate = get_rate_quote("USD", "EUR", [
    "cache_directory" => $cacheDirectory, "now" => 20000, "fetcher" => $rateFetcher,
]);
$rateAgain = get_rate_quote("USD", "EUR", [
    "cache_directory" => $cacheDirectory, "now" => 20001, "fetcher" => $rateFetcher,
]);
expect_api_cache($rate["rate"] === 0.9 && $rateAgain["rate"] === 0.9 && $rateFetches === 1, "exchange-rate cache reuses one full base-rate response");

$rateExpired = get_rate_quote("USD", "EUR", [
    "cache_directory" => $cacheDirectory, "now" => 30061,
    "fetcher" => static function () { return ["", "", 429, "120"]; },
]);
expect_api_cache($rateExpired["rate"] === 0.9 && $rateExpired["stale"] && $rateExpired["error"] === null, "429 preserves a usable exchange quote as stale");
$rateCooldown = get_rate_quote("USD", "EUR", [
    "cache_directory" => $cacheDirectory, "now" => 30062,
    "fetcher" => static function () { throw new RuntimeException("fetcher must not run during cooldown"); },
]);
expect_api_cache($rateCooldown["rate"] === 0.9 && $rateCooldown["stale"], "rate-limit cooldown reuses stale exchange data without retrying");

$badRate = get_rate_quote("EUR", "USD", [
    "cache_directory" => $cacheDirectory, "now" => 40000,
    "fetcher" => static function () { return ["{bad", "", 200, null]; },
]);
expect_api_cache($badRate["rate"] === null && $badRate["error"] === "invalid_response", "malformed exchange-rate response fails without a fabricated rate");

$badStatus = get_rate_quote("GBP", "USD", [
    "cache_directory" => $cacheDirectory, "now" => 40001,
    "fetcher" => static function () { return [fake_rate_body("GBP", 40001, 50000, 1.2), "", 503, null]; },
]);
expect_api_cache($badStatus["rate"] === null && $badStatus["error"] === "provider_unavailable", "HTTP 5xx exchange response is rejected even when it contains valid-looking JSON");

foreach (glob($cacheDirectory . DIRECTORY_SEPARATOR . "*") ?: [] as $path) {
    if (is_file($path)) {
        @unlink($path);
    }
}
foreach ([$isolatedA, $isolatedB, $cacheDirectory] as $directory) {
    @rmdir($directory);
}

fwrite(STDOUT, "API cache tests: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
