<?php
require_once "includes/auth.php";
require_once "includes/i18n.php";
require_once "includes/market_data.php";
require_once "includes/subscription.php";

header("Cache-Control: private, no-store, max-age=0");
header("Vary: Cookie");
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

$user = current_user();
if (!$user) {
    market_history_respond([
        "ok" => false,
        "message" => app_text("historical_chart_subscription_required"),
    ], 401);
}

require_once "includes/db.php";
$subscription = subscription_for_user($conn, (int) $user["id"]);
$authorizedResult = subscription_historical_chart_request(
    $user,
    $subscription,
    static function () use ($coinId, $days) {
        return market_crypto_history($coinId, $days);
    }
);
if ($authorizedResult["status"] !== 200) {
    market_history_respond([
        "ok" => false,
        "message" => app_text("historical_chart_subscription_required"),
    ], $authorizedResult["status"]);
}
$history = $authorizedResult["data"];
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
