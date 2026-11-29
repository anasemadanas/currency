<?php

const RATE_CACHE_TTL = 3600;
const RATE_CACHE_MAX_STALE = 86400;

function valid_exchange_rate($value)
{
    return is_numeric($value) && is_finite((float) $value) && (float) $value > 0;
}

/** Fetch a provider response with a small timeout and without surfacing PHP warnings. */
function fetch_rate_response($url)
{
    $context = stream_context_create([
        "http" => [
            "timeout" => 8,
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
        $body = file_get_contents($url, false, $context);
    } finally {
        restore_error_handler();
    }

    if ($body === false) {
        return [null, $warning];
    }
    return [$body, ""];
}

function rate_cache_path($base)
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . "smart-currency-rates-" . strtolower($base) . ".json";
}

function read_rate_cache($base)
{
    $path = rate_cache_path($base);
    if (!is_file($path)) {
        return null;
    }
    $json = @file_get_contents($path);
    $cache = $json === false ? null : json_decode($json, true);
    if (!is_array($cache) || ($cache["base"] ?? null) !== $base
        || !is_array($cache["rates"] ?? null) || !is_numeric($cache["fetched_at"] ?? null)) {
        return null;
    }
    return $cache;
}

function write_rate_cache($base, $rates, $updated_at, $next_update)
{
    $path = rate_cache_path($base);
    $temporary = $path . "." . bin2hex(random_bytes(6)) . ".tmp";
    $fetchedAt = time();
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
    if ($payload === false) {
        return;
    }

    $written = @file_put_contents($temporary, $payload, LOCK_EX);
    if ($written !== false) {
        @chmod($temporary, 0600);
        if (!@rename($temporary, $path)) {
            // Windows does not replace an existing destination on rename.
            @unlink($path);
            if (!@rename($temporary, $path)) {
                @unlink($temporary);
            }
        }
    }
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
function get_rate_quote($from, $to)
{
    if (!isset(CURRENCIES[$from], CURRENCIES[$to])) {
        return ["rate" => null, "updated_at" => null, "stale" => false, "error" => "unsupported"];
    }

    $cache = read_rate_cache($from);
    $now = time();
    $refreshAt = $cache
        ? (int) ($cache["refresh_at"] ?? ((int) $cache["fetched_at"] + RATE_CACHE_TTL))
        : 0;
    if ($cache && $now < $refreshAt) {
        if (!isset($cache["rates"][$to]) || !valid_exchange_rate($cache["rates"][$to])) {
            return ["rate" => null, "updated_at" => $cache["updated_at"], "stale" => false, "error" => "unsupported"];
        }
        return ["rate" => (float) $cache["rates"][$to], "updated_at" => $cache["updated_at"], "stale" => false, "error" => null];
    }

    $url = "https://open.er-api.com/v6/latest/" . rawurlencode($from);
    [$body, $warning] = fetch_rate_response($url);
    $data = $body === null ? null : json_decode($body, true);

    if (is_array($data) && ($data["result"] ?? null) === "success"
        && ($data["base_code"] ?? $from) === $from && is_array($data["rates"] ?? null)) {
        $updatedAt = rate_quote_time($data);
        if ($updatedAt !== null && ($updatedAt > $now || $now - $updatedAt > RATE_CACHE_MAX_STALE)) {
            return ["rate" => null, "updated_at" => $updatedAt, "stale" => false, "error" => "stale"];
        }
        write_rate_cache($from, $data["rates"], $updatedAt, $data["time_next_update_unix"] ?? null);
        if (!isset($data["rates"][$to]) || !valid_exchange_rate($data["rates"][$to])) {
            return ["rate" => null, "updated_at" => $updatedAt, "stale" => false, "error" => "unsupported"];
        }
        return ["rate" => (float) $data["rates"][$to], "updated_at" => $updatedAt, "stale" => false, "error" => null];
    }

    $providerError = is_array($data) ? ($data["error-type"] ?? "invalid_response") : null;
    $reason = $body === null
        ? (preg_match('/timed.?out|timeout|operation timed/i', $warning) ? "timeout" : "connection")
        : ($providerError === "unsupported-code" ? "unsupported" : "invalid_response");

    $expiredCache = false;
    if ($cache && isset($cache["rates"][$to]) && valid_exchange_rate($cache["rates"][$to])) {
        $quoteAgeFrom = is_numeric($cache["updated_at"] ?? null) ? (int) $cache["updated_at"] : (int) $cache["fetched_at"];
        if ($now >= $quoteAgeFrom && ($now - $quoteAgeFrom) <= RATE_CACHE_MAX_STALE) {
            return ["rate" => (float) $cache["rates"][$to], "updated_at" => $cache["updated_at"], "stale" => true, "error" => null];
        }
        $expiredCache = true;
    }

    return ["rate" => null, "updated_at" => null, "stale" => false, "error" => $expiredCache ? "stale" : $reason];
}

function get_supported_currency_rates($base = "USD")
{
    if (!is_string($base) || !isset(CURRENCIES[$base])) {
        return ["base" => null, "rates" => [], "updated_at" => null, "stale" => false, "error" => "unsupported"];
    }

    $quote = get_rate_quote($base, $base);
    $cache = read_rate_cache($base);
    $rates = [];
    foreach (($cache["rates"] ?? []) as $currency => $rate) {
        if (is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency)
            && valid_exchange_rate($rate)) {
            $rates[$currency] = (float) $rate;
        }
    }

    if (!isset($rates[$base]) || $quote["rate"] === null) {
        return [
            "base" => $base,
            "rates" => [],
            "updated_at" => $cache["updated_at"] ?? $quote["updated_at"],
            "stale" => (bool) ($quote["stale"] ?? false),
            "error" => $quote["error"] ?? "rate_unavailable",
        ];
    }

    return [
        "base" => $base,
        "rates" => $rates,
        "updated_at" => $cache["updated_at"] ?? $quote["updated_at"],
        "stale" => (bool) $quote["stale"],
        "error" => null,
    ];
}
