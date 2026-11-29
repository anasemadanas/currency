<?php

/** Filesystem-backed throttling keeps authentication limits independent of schema changes. */
function rate_limit_consume($bucket, $key, $limit, $windowSeconds)
{
    $appKey = hash("sha256", __DIR__ . DIRECTORY_SEPARATOR . "smart-currency");
    $fileKey = hash_hmac("sha256", $bucket . "\0" . $key, $appKey);
    $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . "smart-currency-limit-" . $fileKey . ".json";
    $handle = @fopen($path, "c+");
    if (!$handle) {
        // Fail closed for authentication endpoints if the local rate-limit store is unavailable.
        return false;
    }
    @chmod($path, 0600);
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return false;
    }

    $contents = stream_get_contents($handle);
    $state = $contents === false ? null : json_decode($contents, true);
    $now = time();
    if (!is_array($state) || !is_numeric($state["started"] ?? null) || $now - (int) $state["started"] >= $windowSeconds) {
        $state = ["started" => $now, "count" => 0];
    }
    $allowed = (int) ($state["count"] ?? 0) < $limit;
    if ($allowed) {
        $state["count"] = (int) $state["count"] + 1;
        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, json_encode($state));
        fflush($handle);
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    return $allowed;
}

function request_ip_key()
{
    // Do not trust X-Forwarded-For unless a trusted proxy is explicitly configured.
    return $_SERVER["REMOTE_ADDR"] ?? "unknown";
}

function app_setting($name, $default = "")
{
    $value = getenv($name);
    if ($value !== false) {
        return trim($value);
    }
    return defined($name) ? trim((string) constant($name)) : $default;
}
