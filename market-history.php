<?php
require_once "includes/auth.php";
require_once "includes/i18n.php";
require_once "includes/market_data.php";

header("Cache-Control: no-store, max-age=0");
header("Content-Type: application/json; charset=UTF-8");

function market_history_respond($payload, $status)
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    market_history_respond([
        "ok" => false,
        "message" => app_text("market_history_invalid_request"),
    ], 405);
}

$type = is_string($_GET["type"] ?? null) ? $_GET["type"] : "";
$coinId = is_string($_GET["id"] ?? null) ? $_GET["id"] : "";
$days = is_string($_GET["days"] ?? null) ? $_GET["days"] : "";

if ($type !== "crypto" || $coinId === "" || $days === "") {
    market_history_respond([
        "ok" => false,
        "message" => app_text("market_history_invalid_request"),
    ], 400);
}

$history = market_crypto_history($coinId, $days);
if ($history["status"] === "invalid") {
    market_history_respond([
        "ok" => false,
        "message" => app_text("market_history_invalid_request"),
    ], 400);
}
if ($history["status"] === "unsupported") {
    market_history_respond([
        "ok" => false,
        "message" => app_text("market_coin_not_supported"),
    ], 404);
}
if ($history["status"] !== "ok") {
    market_history_respond([
        "ok" => false,
        "message" => app_text("history_unavailable"),
    ], 503);
}

market_history_respond([
    "ok" => true,
    "coin" => [
        "id" => $history["coin"]["id"],
        "name" => $history["coin"]["name"],
        "symbol" => $history["coin"]["symbol"],
    ],
    "days" => (int) $days,
    "points" => $history["points"],
    "stale" => $history["stale"],
], 200);
