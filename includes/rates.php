<?php

const RATE_CACHE_TTL = 3600;
const RATE_CACHE_MAX_STALE = 86400;
const PROVIDER_RESPONSE_MAX_BYTES = 4194304;

function valid_exchange_rate($value)
{
    return is_numeric($value) && is_finite((float) $value) && (float) $value > 0;
}

/** Fetch a provider response with a small timeout and without surfacing PHP warnings. */
function fetch_rate_response($url, $timeoutSeconds = 8)
{
    $context = stream_context_create([
        "http" => [
            "timeout" => max(1, min(15, (int) $timeoutSeconds)),
            "max_redirects" => 3,
            "ignore_errors" => true,
            "header" => "Accept: application/json\r\nUser-Agent: SmartCurrencyConverter/1.0\r\n",
        ],
    ]);

    $warning = "";
    set_error_handler(function ($severity, $message) use (&$warning) {
        $warning = $message;
        return true;
    });
    try {
        $stream = fopen($url, "rb", false, $context);
        $body = is_resource($stream) ? stream_get_contents($stream, PROVIDER_RESPONSE_MAX_BYTES + 1) : false;
        if (is_resource($stream)) {
            fclose($stream);
        }
        if (is_string($body) && strlen($body) > PROVIDER_RESPONSE_MAX_BYTES) {
            $body = false;
            $warning = "Provider response exceeded the configured size limit.";
        }
    } finally {
        restore_error_handler();
    }

    $status = 0;
    $retryAfter = null;
    foreach (($http_response_header ?? []) as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/i', $header, $matches)) {
            $status = (int) $matches[1];
        }
        if (preg_match('/^Retry-After:\s*(.+)$/i', $header, $matches)) {
            $retryAfter = trim($matches[1]);
        }
    }
    if ($body === false) {
        return [null, $warning, $status, $retryAfter];
    }
    return [$body, "", $status, $retryAfter];
}

function provider_cooldown_path($url, $cacheDirectory = null)
{
    $directory = is_string($cacheDirectory) && $cacheDirectory !== "" ? $cacheDirectory : sys_get_temp_dir();
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . "smart-currency-provider-cooldown-" . substr(hash("sha256", $host), 0, 16) . ".json";
}

function provider_cooldown_active($url, $cacheDirectory = null, $now = null)
{
    $path = provider_cooldown_path($url, $cacheDirectory);
    $now = $now === null ? time() : (int) $now;
    foreach ([$path, $path . ".bak"] as $candidate) {
        $contents = is_file($candidate) && (@filesize($candidate) ?: 0) <= 1024 ? @file_get_contents($candidate) : false;
        $cooldown = $contents === false ? null : json_decode($contents, true);
        if (is_array($cooldown) && is_numeric($cooldown["until"] ?? null)
            && (int) $cooldown["until"] > $now && (int) $cooldown["until"] <= $now + 3600) {
            return true;
        }
    }
    return false;
}

function provider_record_rate_limit($url, $retryAfter = null, $cacheDirectory = null, $now = null)
{
    $now = $now === null ? time() : (int) $now;
    $parsed = is_string($retryAfter) ? strtotime($retryAfter) : false;
    $until = is_numeric($retryAfter) ? $now + max(1, min(3600, (int) $retryAfter))
        : ($parsed !== false && $parsed > $now ? min($now + 3600, $parsed) : $now + 60);
    $path = provider_cooldown_path($url, $cacheDirectory);
    $temporary = $path . "." . bin2hex(random_bytes(5)) . ".tmp";
    $payload = json_encode(["until" => $until]);
    $written = $payload === false ? false : @file_put_contents($temporary, $payload, LOCK_EX);
    if ($payload === false || $written === false || $written !== strlen($payload)) {
        @unlink($temporary);
        return false;
    }
    @chmod($temporary, 0600);
    return replace_cache_file($temporary, $path);
}

function cache_refresh_lock($path)
{
    $handle = @fopen($path . ".refresh.lock", "c+");
    if ($handle === false) {
        return false;
    }
    @chmod($path . ".refresh.lock", 0600);
    @touch($path . ".refresh.lock");
    if (!flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);
        return false;
    }
    return $handle;
}

function cache_refresh_unlock($handle)
{
    if (is_resource($handle)) {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/** Atomic on POSIX; on Windows, a backup remains readable during replacement. */
function replace_cache_file($temporary, $path)
{
    if (@rename($temporary, $path)) {
        @unlink($path . ".bak");
        return true;
    }

    $backup = $path . ".bak";
    if (is_file($path)) {
        if (is_file($backup)) {
            @unlink($backup);
        }
        if (!@rename($path, $backup)) {
            @unlink($temporary);
            return false;
        }
    }
    if (@rename($temporary, $path)) {
        @unlink($backup);
        return true;
    }
    if (is_file($backup) && !is_file($path)) {
        @rename($backup, $path);
    }
    @unlink($temporary);
    return false;
}

function rate_cache_path($base, $cacheDirectory = null)
{
    $directory = is_string($cacheDirectory) && $cacheDirectory !== "" ? $cacheDirectory : sys_get_temp_dir();
    return rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . "smart-currency-rates-" . strtolower($base) . ".json";
}

function read_rate_cache($base, $cacheDirectory = null, $now = null)
{
    $path = rate_cache_path($base, $cacheDirectory);
    $now = $now === null ? time() : (int) $now;
    foreach ([$path, $path . ".bak"] as $candidate) {
        if (!is_file($candidate) || (@filesize($candidate) ?: 0) > 4194304) {
            continue;
        }
        $json = @file_get_contents($candidate);
        $cache = $json === false ? null : json_decode($json, true);
        $fetchedAt = $cache["fetched_at"] ?? null;
        if (!is_array($cache) || ($cache["base"] ?? null) !== $base
            || !is_array($cache["rates"] ?? null) || !is_numeric($fetchedAt)
            || (float) $fetchedAt < 1 || (float) $fetchedAt > $now) {
            continue;
        }
        foreach ($cache["rates"] as $currency => $rate) {
            if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency) || !valid_exchange_rate($rate)) {
                continue 2;
            }
        }
        $refreshAt = $cache["refresh_at"] ?? ((int) $fetchedAt + RATE_CACHE_TTL);
        if (!is_numeric($refreshAt) || (float) $refreshAt > (float) $fetchedAt + 93600) {
            continue;
        }
        $updatedAt = $cache["updated_at"] ?? null;
        if ($updatedAt !== null && (!is_numeric($updatedAt) || (float) $updatedAt > $now)) {
            continue;
        }
        return $cache;
    }
    return null;
}

function write_rate_cache($base, $rates, $updated_at, $next_update, $cacheDirectory = null, $now = null)
{
    $path = rate_cache_path($base, $cacheDirectory);
    $temporary = $path . "." . bin2hex(random_bytes(6)) . ".tmp";
    $fetchedAt = $now === null ? time() : (int) $now;
    $refreshAt = $fetchedAt + RATE_CACHE_TTL;
    if (is_numeric($next_update) && (int) $next_update > 0) {
        $refreshAt = max($fetchedAt + 60, min((int) $next_update + 60, $fetchedAt + 93600));
    }
    $payload = json_encode([
        "base" => $base,
        "rates" => $rates,
        "updated_at" => $updated_at,
        "fetched_at" => $fetchedAt,
        "refresh_at" => $refreshAt,
    ]);
    if ($payload === false || strlen($payload) > PROVIDER_RESPONSE_MAX_BYTES) {
        return;
    }

    $written = @file_put_contents($temporary, $payload, LOCK_EX);
    if ($written === false || $written !== strlen($payload)) {
        @unlink($temporary);
        return false;
    }
    @chmod($temporary, 0600);
    return replace_cache_file($temporary, $path);
}

function rate_quote_time($data)
{
    $unix = $data["time_last_update_unix"] ?? null;
    if (is_numeric($unix) && (int) $unix > 0) {
        return (int) $unix;
    }
    $date = $data["time_last_update_utc"] ?? null;
    if (is_string($date) && $date !== "") {
        $parsed = strtotime($date);
        return $parsed === false ? null : $parsed;
    }
    return null;
}

/**
 * Return a rate quote for a currency pair. Fresh quotes are cached until the provider's next update;
 * on provider failure, a quote up to 24 hours old can be used and is marked stale.
 */
function get_rate_quote($from, $to, $options = [])
{
    if (!isset(CURRENCIES[$from], CURRENCIES[$to])) {
        return ["rate" => null, "updated_at" => null, "stale" => false, "error" => "unsupported"];
    }

    $cacheDirectory = $options["cache_directory"] ?? null;
    $now = isset($options["now"]) ? (int) $options["now"] : time();
    $fetcher = is_callable($options["fetcher"] ?? null) ? $options["fetcher"] : "fetch_rate_response";
    $cache = read_rate_cache($from, $cacheDirectory, $now);
    $refreshAt = $cache
        ? (int) ($cache["refresh_at"] ?? ((int) $cache["fetched_at"] + RATE_CACHE_TTL))
        : 0;
    if ($cache && $now < $refreshAt) {
        if (!isset($cache["rates"][$to]) || !valid_exchange_rate($cache["rates"][$to])) {
            return ["rate" => null, "updated_at" => $cache["updated_at"], "stale" => false, "error" => "unsupported"];
        }
        return ["rate" => (float) $cache["rates"][$to], "rates" => $cache["rates"], "updated_at" => $cache["updated_at"] ?? null, "stale" => false, "error" => null];
    }

    $url = "https://open.er-api.com/v6/latest/" . rawurlencode($from);
    if (provider_cooldown_active($url, $cacheDirectory, $now)) {
        if ($cache && isset($cache["rates"][$to]) && valid_exchange_rate($cache["rates"][$to])) {
            $age = $now - (int) ($cache["updated_at"] ?? $cache["fetched_at"]);
            if ($age >= 0 && $age <= RATE_CACHE_MAX_STALE) {
                return ["rate" => (float) $cache["rates"][$to], "rates" => $cache["rates"], "updated_at" => $cache["updated_at"] ?? null, "stale" => true, "error" => null];
            }
        }
        return ["rate" => null, "updated_at" => null, "stale" => false, "error" => "rate_limited"];
    }
    $lock = cache_refresh_lock(rate_cache_path($from, $cacheDirectory));
    if ($lock === false) {
        if ($cache && isset($cache["rates"][$to]) && valid_exchange_rate($cache["rates"][$to])) {
            $age = $now - (int) ($cache["updated_at"] ?? $cache["fetched_at"]);
            if ($age >= 0 && $age <= RATE_CACHE_MAX_STALE) {
                return ["rate" => (float) $cache["rates"][$to], "rates" => $cache["rates"], "updated_at" => $cache["updated_at"] ?? null, "stale" => true, "error" => null];
            }
        }
        return ["rate" => null, "updated_at" => null, "stale" => false, "error" => "busy"];
    }

    try {
        $cache = read_rate_cache($from, $cacheDirectory, $now);
        $refreshAt = $cache ? (int) ($cache["refresh_at"] ?? ((int) $cache["fetched_at"] + RATE_CACHE_TTL)) : 0;
        if ($cache && $now < $refreshAt && isset($cache["rates"][$to]) && valid_exchange_rate($cache["rates"][$to])) {
            return ["rate" => (float) $cache["rates"][$to], "rates" => $cache["rates"], "updated_at" => $cache["updated_at"] ?? null, "stale" => false, "error" => null];
        }

        [$body, $warning, $httpStatus, $retryAfter] = $fetcher($url);
        $data = $body === null ? null : json_decode($body, true);

        if ($httpStatus >= 200 && $httpStatus < 300 && is_array($data) && ($data["result"] ?? null) === "success"
            && ($data["base_code"] ?? $from) === $from && is_array($data["rates"] ?? null)) {
            $updatedAt = rate_quote_time($data);
            if ($updatedAt !== null && ($updatedAt > $now || $now - $updatedAt > RATE_CACHE_MAX_STALE)) {
                return ["rate" => null, "updated_at" => $updatedAt, "stale" => false, "error" => "stale"];
            }
            $validRates = [];
            foreach ($data["rates"] as $code => $rate) {
                if (is_string($code) && preg_match('/^[A-Z]{3}$/D', $code) && valid_exchange_rate($rate)) {
                    $validRates[$code] = $rate;
                }
            }
            if (!isset($validRates[$from]) || !isset($validRates[$to])) {
                return ["rate" => null, "updated_at" => $updatedAt, "stale" => false, "error" => "unsupported"];
            }
            write_rate_cache($from, $validRates, $updatedAt, $data["time_next_update_unix"] ?? null, $cacheDirectory, $now);
            return ["rate" => (float) $validRates[$to], "rates" => $validRates, "updated_at" => $updatedAt, "stale" => false, "error" => null];
        }

        $providerError = is_array($data) ? ($data["error-type"] ?? "invalid_response") : null;
        $reason = $httpStatus === 429 ? "rate_limited"
            : ($httpStatus >= 500 ? "provider_unavailable"
                : ($body === null
                    ? (preg_match('/timed.?out|timeout|operation timed/i', $warning) ? "timeout"
                        : (stripos($warning, "size limit") !== false ? "invalid_response" : "connection"))
                    : ($providerError === "unsupported-code" ? "unsupported" : "invalid_response")));
        if ($httpStatus === 429) {
            provider_record_rate_limit($url, $retryAfter, $cacheDirectory, $now);
        }

        if ($cache && isset($cache["rates"][$to]) && valid_exchange_rate($cache["rates"][$to])) {
            $quoteAgeFrom = is_numeric($cache["updated_at"] ?? null) ? (int) $cache["updated_at"] : (int) $cache["fetched_at"];
            if ($now >= $quoteAgeFrom && ($now - $quoteAgeFrom) <= RATE_CACHE_MAX_STALE) {
                return ["rate" => (float) $cache["rates"][$to], "rates" => $cache["rates"], "updated_at" => $cache["updated_at"] ?? null, "stale" => true, "error" => null];
            }
            $reason = "stale";
        }
        return ["rate" => null, "updated_at" => null, "stale" => false, "error" => $reason];
    } finally {
        cache_refresh_unlock($lock);
    }
}

function get_supported_currency_rates($base = "USD")
{
    if (!is_string($base) || !isset(CURRENCIES[$base])) {
        return ["base" => null, "rates" => [], "updated_at" => null, "stale" => false, "error" => "unsupported"];
    }

    $quote = get_rate_quote($base, $base);
    $rates = [];
    foreach (($quote["rates"] ?? []) as $currency => $rate) {
        if (is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency)
            && valid_exchange_rate($rate)) {
            $rates[$currency] = (float) $rate;
        }
    }

    if (!isset($rates[$base]) || $quote["rate"] === null) {
        return [
            "base" => $base,
            "rates" => [],
            "updated_at" => $quote["updated_at"],
            "stale" => (bool) ($quote["stale"] ?? false),
            "error" => $quote["error"] ?? "rate_unavailable",
        ];
    }

    return [
        "base" => $base,
        "rates" => $rates,
        "updated_at" => $quote["updated_at"],
        "stale" => (bool) $quote["stale"],
        "error" => null,
    ];
}
