<?php
ini_set("session.use_strict_mode", "1");
session_set_cookie_params([
    "httponly" => true,
    "secure" => !empty($_SERVER["HTTPS"]) && strtolower((string) $_SERVER["HTTPS"]) !== "off",
    "samesite" => "Lax",
]);
session_start();

if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = bin2hex(random_bytes(32));
}

function current_user()
{
    return $_SESSION["user"] ?? null;
}

function login_user($user)
{
    regenerate_session_security();
    $_SESSION["user"] = [
        "id" => (int) $user["id"],
        "username" => $user["username"],
        "role" => $user["role"],
    ];
}

function regenerate_session_security()
{
    session_regenerate_id(true);
    $_SESSION["csrf"] = bin2hex(random_bytes(32));
}

function update_session_username($username)
{
    if (isset($_SESSION["user"])) {
        $_SESSION["user"]["username"] = $username;
    }
}

function logout_user()
{
    $_SESSION = [];
    session_destroy();
}

function require_login()
{
    if (!current_user()) {
        header("Location: login.php");
        exit;
    }
}

function require_admin()
{
    require_login();
    if (current_user()["role"] !== "admin") {
        header("Location: index.php");
        exit;
    }
}

function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . htmlentities($_SESSION["csrf"]) . '">';
}

function csrf_check()
{
    if (!csrf_valid($_POST["csrf"] ?? null)) {
        require_once __DIR__ . "/i18n.php";
        http_response_code(400);
        die(htmlentities(app_text("csrf_invalid"), ENT_QUOTES, "UTF-8"));
    }
}

function csrf_valid($token)
{
    return is_string($token) && isset($_SESSION["csrf"]) && hash_equals($_SESSION["csrf"], $token);
}
