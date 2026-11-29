<?php
require_once "config.php";
require_once "includes/auth.php";
require_once "includes/converter.php";
require_once "includes/i18n.php";

header("Cache-Control: no-store, max-age=0");

function respond_json($payload, $status)
{
    http_response_code($status);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode($payload);
    exit;
}

function localized_converter_error($code)
{
    $keys = [
        "method_not_allowed" => "conversion_error_method_not_allowed",
        "invalid_csrf" => "conversion_error_invalid_csrf",
        "invalid_input" => "conversion_error_invalid_input",
        "invalid_amount" => "conversion_error_invalid_amount",
        "amount_too_large" => "conversion_error_amount_too_large",
        "unsupported_currency" => "conversion_error_unsupported_currency",
        "same_currency" => "conversion_error_same_currency",
        "rate_timeout" => "conversion_error_rate_timeout",
        "rate_unavailable" => "conversion_error_rate_unavailable",
        "invalid_rate_response" => "conversion_error_invalid_response",
        "stale_rate" => "conversion_error_stale_rate",
        "invalid_rate" => "conversion_error_invalid_rate",
    ];
    return app_text($keys[$code] ?? "conversion_error_unknown");
}

function redirect_with_conversion_flash($state)
{
    $_SESSION["converter_flash"] = $state;
    header("Location: index.php", true, 303);
    exit;
}

$accept = $_SERVER["HTTP_ACCEPT"] ?? "";
$wantsJson = str_contains($accept, "application/json")
    || (($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") === "XMLHttpRequest");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond_json([
        "ok" => false,
        "error" => [
            "code" => "method_not_allowed",
            "message" => localized_converter_error("method_not_allowed"),
        ],
    ], 405);
}

$amount = is_string($_POST["amount"] ?? null) ? $_POST["amount"] : "";
$from = is_string($_POST["from"] ?? null) ? $_POST["from"] : "";
$to = is_string($_POST["to"] ?? null) ? $_POST["to"] : "";

if (!csrf_valid($_POST["csrf"] ?? null)) {
    $failure = [
        "ok" => false,
        "status" => 400,
        "error" => [
            "code" => "invalid_csrf",
            "message" => localized_converter_error("invalid_csrf"),
        ],
    ];
} else {
    $failure = null;
}

if ($failure !== null) {
    if ($wantsJson) {
        respond_json(["ok" => false, "error" => $failure["error"]], $failure["status"]);
    }
    redirect_with_conversion_flash(["amount" => $amount, "from" => $from, "to" => $to, "error" => $failure["error"]["message"]]);
}

$outcome = perform_currency_conversion($_POST["amount"] ?? null, $_POST["from"] ?? null, $_POST["to"] ?? null);

if (!$outcome["ok"]) {
    $error = $outcome["error"];
    $error["message"] = localized_converter_error($error["code"]);
    if ($wantsJson) {
        respond_json(["ok" => false, "error" => $error], $outcome["status"]);
    }
    redirect_with_conversion_flash(["amount" => $amount, "from" => $from, "to" => $to, "error" => $error["message"]]);
}

if ($wantsJson) {
    respond_json(["ok" => true, "result" => $outcome["result"]], $outcome["status"]);
}

$_SESSION["converter_flash"] = [
    "history_owner_key" => current_user()
        ? "account:" . (int) current_user()["id"]
        : "guest",
    "amount" => (string) $outcome["result"]["amount"],
    "from" => $outcome["result"]["from"],
    "to" => $outcome["result"]["to"],
    "result" => $outcome["result"],
];
header("Location: index.php", true, 303);
exit;
