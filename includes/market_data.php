<?php
require_once __DIR__ . "/rates.php";

const MARKET_DATA_FRESH_SECONDS = 300;
const MARKET_DATA_MAX_STALE_SECONDS = 3600;
const MARKET_DATA_GOLD_HISTORY_FRESH_SECONDS = 21600;
const MARKET_DATA_CRYPTO_HISTORY_SHORT_SECONDS = 300;
const MARKET_DATA_CRYPTO_HISTORY_MEDIUM_SECONDS = 3600;
const MARKET_DATA_CRYPTO_HISTORY_LONG_SECONDS = 21600;
const MARKET_DATA_CACHE_MAX_AGE_SECONDS = 604800;
const MARKET_DATA_CACHE_MAX_BYTES = 67108864;
const MARKET_DATA_CACHE_MAX_FILES = 512;
const COINGECKO_MAX_REQUESTS_PER_MINUTE = 4;
const GOLDPRICEJO_MAX_REQUESTS_PER_MINUTE = 1;
const GOLD_TROY_OUNCE_GRAMS = 31.1034768;

function market_data_is_positive_number($value)
{
    return is_numeric($value) && is_finite((float) $value) && (float) $value > 0;
}

function market_format_usd($value)
{
    if (!market_data_is_positive_number($value)) {
        return "—";
    }
    $value = (float) $value;
    $decimals = $value >= 0.01 ? 2 : min(12, max(2, (int) ceil(-log10($value)) + 2));
    $formatted = number_format($value, $decimals, ".", ",");
    if ($value < 0.01) {
        $formatted = rtrim(rtrim($formatted, "0"), ".");
    }
    return "$" . $formatted;
}

function market_data_cache_path($key, $cacheDirectory = null)
{
    $directory = is_string($cacheDirectory) && $cacheDirectory !== "" ? $cacheDirectory : sys_get_temp_dir();
    return rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . "smart-currency-market-" . $key . ".json";
}

function market_data_read_cache($key, $validator, $cacheDirectory = null, $now = null)
{
    $path = market_data_cache_path($key, $cacheDirectory);
    $now = $now === null ? time() : (int) $now;
    foreach ([$path, $path . ".bak"] as $candidate) {
        if (!is_file($candidate) || (@filesize($candidate) ?: 0) > 4194304) {
            continue;
        }
        $contents = @file_get_contents($candidate);
        $cache = $contents === false ? null : json_decode($contents, true);
        $fetchedAt = $cache["fetched_at"] ?? null;
        if (!is_array($cache) || !is_numeric($fetchedAt) || (float) $fetchedAt < 1
            || (float) $fetchedAt > $now || !is_array($cache["data"] ?? null)
            || !$validator($cache["data"])) {
            continue;
        }
        return $cache;
    }
    return null;
}

function market_data_write_cache($key, $data, $cacheDirectory = null, $now = null)
{
    $path = market_data_cache_path($key, $cacheDirectory);
    $temporary = $path . "." . bin2hex(random_bytes(6)) . ".tmp";
    $payload = json_encode(["fetched_at" => $now === null ? time() : (int) $now, "data" => $data]);
    if ($payload === false || strlen($payload) > PROVIDER_RESPONSE_MAX_BYTES) {
        return;
    }

    $written = @file_put_contents($temporary, $payload, LOCK_EX);
    if ($written === false || $written !== strlen($payload)) {
        @unlink($temporary);
        return;
    }
    @chmod($temporary, 0600);
    $replaced = replace_cache_file($temporary, $path);
    if ($replaced) {
        market_data_prune_cache($cacheDirectory, $now);
    }
    return $replaced;
}

function market_data_prune_cache($cacheDirectory = null, $now = null)
{
    $directory = is_string($cacheDirectory) && $cacheDirectory !== "" ? $cacheDirectory : sys_get_temp_dir();
    $now = $now === null ? time() : (int) $now;
    $paths = glob(rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . "smart-currency-market-*.json*") ?: [];
    $entries = [];
    foreach ($paths as $path) {
        if (!preg_match('/\.json(?:\.bak)?$/D', $path) || !is_file($path)) {
            continue;
        }
        $modifiedAt = @filemtime($path);
        $size = @filesize($path);
        if ($modifiedAt === false || $size === false) {
            continue;
        }
        if ($now >= $modifiedAt && $now - $modifiedAt > MARKET_DATA_CACHE_MAX_AGE_SECONDS) {
            @unlink($path);
            continue;
        }
        $entries[] = ["path" => $path, "size" => $size, "modified_at" => $modifiedAt];
    }
    usort($entries, static function ($left, $right) {
        return $left["modified_at"] <=> $right["modified_at"];
    });
    $totalBytes = array_sum(array_column($entries, "size"));
    $remainingAttempts = count($entries);
    while ($remainingAttempts > 0
        && (count($entries) > MARKET_DATA_CACHE_MAX_FILES || $totalBytes > MARKET_DATA_CACHE_MAX_BYTES)) {
        $remainingAttempts--;
        $entry = array_shift($entries);
        if ($entry === null) {
            break;
        }
        $lockPath = preg_replace('/\.bak$/D', "", $entry["path"]);
        $lock = cache_refresh_lock($lockPath);
        if ($lock === false) {
            $entries[] = $entry;
            continue;
        }
        if (@unlink($entry["path"])) {
            $totalBytes -= $entry["size"];
        }
        cache_refresh_unlock($lock);
    }
}

function market_data_request_permitted($url, $cacheDirectory = null, $now = null)
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $now = $now === null ? time() : (int) $now;
    if (provider_cooldown_active($url, $cacheDirectory, $now)) {
        return false;
    }
    $requestPolicies = [
        "api.coingecko.com" => [
            "cache_key" => "coingecko-request-window",
            "limit" => COINGECKO_MAX_REQUESTS_PER_MINUTE,
        ],
        "goldpricejo.com" => [
            "cache_key" => "goldpricejo-request-window",
            "limit" => GOLDPRICEJO_MAX_REQUESTS_PER_MINUTE,
        ],
    ];
    if (!isset($requestPolicies[$host])) {
        return true;
    }

    $policy = $requestPolicies[$host];
    $path = market_data_cache_path($policy["cache_key"], $cacheDirectory) . ".lock";
    $handle = @fopen($path, "c+");
    if ($handle === false) {
        return false;
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return false;
    }

    rewind($handle);
    $stats = fstat($handle);
    $contents = is_array($stats) && ($stats["size"] ?? 0) <= 8192 ? stream_get_contents($handle) : false;
    $stored = is_string($contents) ? json_decode($contents, true) : null;
    $timestamps = is_array($stored) && is_array($stored["timestamps"] ?? null)
        ? $stored["timestamps"]
        : [];
    $recent = array_values(array_filter($timestamps, static function ($timestamp) use ($now) {
        return is_numeric($timestamp) && (int) $timestamp > $now - 60;
    }));
    $permitted = count($recent) < $policy["limit"];
    if ($permitted) {
        $recent[] = $now;
        $encoded = json_encode(["timestamps" => $recent]);
        rewind($handle);
        ftruncate($handle, 0);
        $written = $encoded !== false && fwrite($handle, $encoded) === strlen($encoded);
        fflush($handle);
        $permitted = $written;
    }

    flock($handle, LOCK_UN);
    fclose($handle);
    return $permitted;
}

function market_data_cached_json($key, $url, $validator, $options = [])
{
    $cacheDirectory = $options["cache_directory"] ?? null;
    $now = isset($options["now"]) ? (int) $options["now"] : time();
    $freshSeconds = isset($options["fresh_seconds"])
        ? max(0, min(86400, (int) $options["fresh_seconds"])) : MARKET_DATA_FRESH_SECONDS;
    $maxStaleSeconds = isset($options["max_stale_seconds"])
        ? max(0, min(604800, (int) $options["max_stale_seconds"])) : MARKET_DATA_MAX_STALE_SECONDS;
    $fetcher = is_callable($options["fetcher"] ?? null) ? $options["fetcher"] : "fetch_rate_response";
    $requestPermitted = is_callable($options["request_permitted"] ?? null)
        ? $options["request_permitted"] : "market_data_request_permitted";
    $cache = market_data_read_cache($key, $validator, $cacheDirectory, $now);
    if ($cache && $now - (int) $cache["fetched_at"] <= $freshSeconds) {
        return ["data" => $cache["data"], "stale" => false, "error" => null];
    }

    $lock = cache_refresh_lock(market_data_cache_path($key, $cacheDirectory));
    if ($lock === false) {
        if ($cache && $now >= (int) $cache["fetched_at"]
            && $now - (int) $cache["fetched_at"] <= $maxStaleSeconds) {
            return ["data" => $cache["data"], "stale" => true, "error" => "refresh_in_progress"];
        }
        return ["data" => null, "stale" => true, "error" => "refresh_in_progress"];
    }

    try {
        $cache = market_data_read_cache($key, $validator, $cacheDirectory, $now);
        if ($cache && $now - (int) $cache["fetched_at"] <= $freshSeconds) {
            return ["data" => $cache["data"], "stale" => false, "error" => null];
        }

        if (!$requestPermitted($url, $cacheDirectory, $now)) {
            if ($cache && $now >= (int) $cache["fetched_at"]
                && $now - (int) $cache["fetched_at"] <= $maxStaleSeconds) {
                return ["data" => $cache["data"], "stale" => true, "error" => "rate_limited"];
            }
            return ["data" => null, "stale" => true, "error" => "rate_limited"];
        }

        [$body, $warning, $httpStatus, $retryAfter] = $fetcher($url);
        $data = $body === null ? null : json_decode($body, true);
        if ($httpStatus >= 200 && $httpStatus < 300 && is_array($data) && $validator($data)) {
            market_data_write_cache($key, $data, $cacheDirectory, $now);
            return ["data" => $data, "stale" => false, "error" => null];
        }

        $error = $httpStatus === 429 ? "rate_limited"
            : ($httpStatus >= 500 ? "provider_unavailable"
                : ($body === null
                    ? (stripos($warning, "size limit") !== false ? "response_too_large" : "connection_or_timeout")
                    : "invalid_response"));
        if ($httpStatus === 429) {
            provider_record_rate_limit($url, $retryAfter, $cacheDirectory, $now);
        }
        if ($cache && $now >= (int) $cache["fetched_at"]
            && $now - (int) $cache["fetched_at"] <= $maxStaleSeconds) {
            return ["data" => $cache["data"], "stale" => true, "error" => $error];
        }
        return ["data" => null, "stale" => true, "error" => $error];
    } finally {
        cache_refresh_unlock($lock);
    }
}

function market_gold_data($includeHistory = true)
{
    $spot = market_data_cached_json(
        "gold-spot",
        "https://xaus.com/api/v1/spot?currency=USD&unit=gram&compact=1",
        static function ($data) {
            return is_array($data["xau"] ?? null)
                && market_data_is_positive_number($data["xau"]["price"] ?? null)
                && ($data["xau"]["currency"] ?? null) === "USD"
                && ($data["xau"]["unit"] ?? null) === "gram"
                && market_data_is_positive_number($data["spot_usd_oz"] ?? null);
        }
    );

    $history = $includeHistory
        ? market_data_cached_json(
            "gold-history-5y",
            "https://xaus.com/api/v1/history",
            static function ($data) {
                if (!is_array($data["points"] ?? null) || !array_is_list($data["points"])) {
                    return false;
                }
                foreach ($data["points"] as $point) {
                    if (!is_array($point) || !is_string($point["d"] ?? null)
                        || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $point["d"])
                        || !market_data_is_positive_number($point["c"] ?? null)) {
                        return false;
                    }
                }
                return true;
            },
            ["fresh_seconds" => MARKET_DATA_GOLD_HISTORY_FRESH_SECONDS]
        )
        : ["data" => null, "stale" => false];

    $spotData = $spot["data"];
    $historyData = $history["data"];
    $priceAsOf = is_array($spotData)
        ? ($spotData["price_as_of"] ?? $spotData["updated_at"] ?? null)
        : null;
    $providerStale = is_array($spotData) && (
        ($spotData["stale"] ?? false) === true
        || ($spotData["data_state"]["status"] ?? "fresh") !== "fresh"
    );

    return [
        "price_per_gram" => is_array($spotData)
            ? (float) $spotData["spot_usd_oz"] / GOLD_TROY_OUNCE_GRAMS
            : null,
        "price_per_ounce" => is_array($spotData) && market_data_is_positive_number($spotData["spot_usd_oz"] ?? null)
            ? (float) $spotData["spot_usd_oz"]
            : null,
        "price_per_kilogram" => is_array($spotData) && market_data_is_positive_number($spotData["per_kg_usd"] ?? null)
            ? (float) $spotData["per_kg_usd"]
            : null,
        "updated_at" => is_string($priceAsOf) ? $priceAsOf : null,
        "stale" => $spot["stale"] || $providerStale,
        "history" => is_array($historyData) ? $historyData["points"] : [],
        "history_stale" => $history["stale"],
    ];
}

function market_jordan_gold_bulletin()
{
    $result = market_data_cached_json(
        "goldpricejo-local-prices",
        "https://goldpricejo.com/api/v1/prices",
        static function ($data) {
            $local = $data["local"] ?? null;
            if (($data["source"] ?? null) !== "GoldPrice JO"
                || ($data["currency"] ?? null) !== "JOD"
                || !is_array($local)
                || !in_array($local["source"] ?? null, ["bulletin", "estimate"], true)
                || !is_array($local["sell"] ?? null)
                || !is_array($local["buy"] ?? null)) {
                return false;
            }

            foreach ([18, 21, 22, 24] as $karat) {
                if (!market_data_is_positive_number($local["sell"][$karat] ?? null)
                    || !market_data_is_positive_number($local["buy"][$karat] ?? null)) {
                    return false;
                }
            }
            return true;
        }
    );

    $data = $result["data"];
    if (!is_array($data)) {
        return [
            "available" => false,
            "source" => null,
            "sell" => [],
            "buy" => [],
            "bulletin_at" => null,
            "updated_at" => null,
            "stale" => true,
        ];
    }

    $bulletinAt = null;
    $bulletinTimestamp = null;
    $bulletins = is_array($data["bulletins"] ?? null) ? $data["bulletins"] : [];
    foreach ($bulletins as $bulletin) {
        $at = is_array($bulletin) && is_string($bulletin["at"] ?? null)
            ? $bulletin["at"]
            : null;
        $timestamp = $at === null ? false : strtotime($at);
        if ($timestamp !== false
            && ($bulletinTimestamp === null || $timestamp > $bulletinTimestamp)) {
            $bulletinAt = $at;
            $bulletinTimestamp = $timestamp;
        }
    }

    $sell = [];
    $buy = [];
    foreach ([18, 21, 22, 24] as $karat) {
        $sell[$karat] = (float) $data["local"]["sell"][$karat];
        $buy[$karat] = (float) $data["local"]["buy"][$karat];
    }

    return [
        "available" => true,
        "source" => $data["local"]["source"],
        "sell" => $sell,
        "buy" => $buy,
        "bulletin_at" => $bulletinAt,
        "updated_at" => is_string($data["updatedAt"] ?? null) ? $data["updatedAt"] : null,
        "stale" => $result["stale"],
    ];
}

function market_gold_coin_specs()
{
    return [
        [
            "name_key" => "gold_coin_rashadi",
            "weight_grams" => 7.216,
            "fineness" => 0.917,
            "source_url" => "https://en.numista.com/34989",
            "source_key" => "gold_coin_source_numista",
        ],
        [
            "name_key" => "gold_coin_sovereign",
            "weight_grams" => 7.98,
            "fineness" => 22 / 24,
            "source_url" => "https://www.royalmint.com/sovereign/all/1887-Victoria-Gold-Sovereign/",
            "source_key" => "gold_coin_source_royal_mint",
        ],
    ];
}

function market_crypto_market_list()
{
    $result = market_data_cached_json(
        "coingecko-markets-usd-top100",
        "https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&order=market_cap_desc&per_page=100&page=1&sparkline=false&price_change_percentage=24h",
        static function ($data) {
            if (!is_array($data) || !array_is_list($data) || count($data) === 0) {
                return false;
            }
            foreach ($data as $coin) {
                if (is_array($coin)
                    && is_string($coin["id"] ?? null)
                    && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $coin["id"])
                    && is_string($coin["name"] ?? null)
                    && is_string($coin["symbol"] ?? null)) {
                    return true;
                }
            }
            return false;
        }
    );

    $coins = [];
    foreach (($result["data"] ?? []) as $coin) {
        if (!is_array($coin)
            || !is_string($coin["id"] ?? null)
            || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $coin["id"])
            || !is_string($coin["name"] ?? null)
            || !is_string($coin["symbol"] ?? null)
            || !market_data_is_positive_number($coin["current_price"] ?? null)) {
            continue;
        }
        $change = $coin["price_change_percentage_24h"] ?? null;
        $coins[] = [
            "id" => $coin["id"],
            "name" => $coin["name"],
            "symbol" => strtoupper($coin["symbol"]),
            "price" => (float) $coin["current_price"],
            "change_24h" => is_numeric($change) && is_finite((float) $change) ? (float) $change : null,
        ];
    }

    return [
        "coins" => $coins,
        "available" => count($coins) > 0,
        "stale" => $result["stale"],
    ];
}

function market_crypto_history($coinId, $days)
{
    $allowedDays = ["1", "7", "30", "90", "365"];
    if (!is_string($coinId) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $coinId)
        || !in_array((string) $days, $allowedDays, true)) {
        return ["status" => "invalid"];
    }

    $market = market_crypto_market_list();
    if (!$market["available"]) {
        return ["status" => "unavailable"];
    }
    $coin = null;
    foreach ($market["coins"] as $listedCoin) {
        if ($listedCoin["id"] === $coinId) {
            $coin = $listedCoin;
            break;
        }
    }
    if ($coin === null) {
        return ["status" => "unsupported"];
    }

    $days = (string) $days;
    $freshSeconds = $days === "1" ? MARKET_DATA_CRYPTO_HISTORY_SHORT_SECONDS
        : ($days === "365" ? MARKET_DATA_CRYPTO_HISTORY_LONG_SECONDS : MARKET_DATA_CRYPTO_HISTORY_MEDIUM_SECONDS);
    $cacheKey = "coingecko-history-" . substr(hash("sha256", $coinId), 0, 20) . "-" . $days;
    $result = market_data_cached_json(
        $cacheKey,
        "https://api.coingecko.com/api/v3/coins/" . rawurlencode($coinId)
            . "/market_chart?vs_currency=usd&days=" . rawurlencode($days),
        static function ($data) {
            if (!is_array($data) || !is_array($data["prices"] ?? null)
                || !array_is_list($data["prices"]) || count($data["prices"]) < 2) {
                return false;
            }
            foreach ($data["prices"] as $point) {
                if (!is_array($point) || count($point) < 2
                    || !is_numeric($point[0]) || !is_finite((float) $point[0])
                    || !market_data_is_positive_number($point[1] ?? null)) {
                    return false;
                }
            }
            return true;
        },
        ["fresh_seconds" => $freshSeconds]
    );

    if (!is_array($result["data"])) {
        return ["status" => "unavailable", "coin" => $coin];
    }

    $points = [];
    foreach ($result["data"]["prices"] as [$timestamp, $price]) {
        $points[] = ["t" => (int) $timestamp, "price" => (float) $price];
    }

    return [
        "status" => "ok",
        "coin" => $coin,
        "points" => $points,
        "stale" => $result["stale"],
    ];
}
