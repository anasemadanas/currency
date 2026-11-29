<?php
require_once __DIR__ . "/security.php";

function application_base_url()
{
    $baseUrl = app_setting("APP_BASE_URL");
    if (!filter_var($baseUrl, FILTER_VALIDATE_URL)
        || parse_url($baseUrl, PHP_URL_QUERY) !== null
        || parse_url($baseUrl, PHP_URL_FRAGMENT) !== null
        || parse_url($baseUrl, PHP_URL_USER) !== null
        || parse_url($baseUrl, PHP_URL_PASS) !== null) {
        return null;
    }

    $scheme = strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME));
    $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
    $localHost = in_array($host, ["localhost", "127.0.0.1", "::1"], true);
    if ($scheme !== "https" && !($scheme === "http" && $localHost)) {
        return null;
    }

    return rtrim($baseUrl, "/");
}

function application_email_ready()
{
    return application_base_url() !== null && function_exists("mail")
        && filter_var(app_setting("MAIL_FROM"), FILTER_VALIDATE_EMAIL);
}

function application_action_url($page, $token)
{
    $baseUrl = application_base_url();
    if ($baseUrl === null || !preg_match('/^[a-z0-9-]+\.php$/iD', $page)
        || !preg_match('/^[a-f0-9]{64}$/iD', $token)) {
        return null;
    }
    return $baseUrl . "/" . $page . "#token=" . $token;
}

function send_application_email($recipient, $subject, $body)
{
    $sender = app_setting("MAIL_FROM");
    if (!function_exists("mail") || !filter_var($recipient, FILTER_VALIDATE_EMAIL)
        || !filter_var($sender, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $subject)) {
        return false;
    }

    $headers = "From: " . $sender . "\r\nContent-Type: text/plain; charset=UTF-8";
    if (!@mail($recipient, $subject, $body, $headers)) {
        // Keep addresses and action tokens out of application logs.
        error_log("Application email delivery failed.");
        return false;
    }
    return true;
}
