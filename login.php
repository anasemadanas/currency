<?php
require_once "includes/db.php";
require_once "includes/auth.php";
require_once "includes/users.php";
require_once "includes/security.php";
require_once "includes/i18n.php";

if (current_user()) {
    header("Location: index.php");
    exit;
}

$username = "";
$error = "";

if (is_string($_POST["username"] ?? null) && is_string($_POST["password"] ?? null)) {
    csrf_check();
    $username = trim($_POST["username"]);
    $ipKey = request_ip_key();
    $identifierKey = strtolower($username);
    if (!rate_limit_consume("login-ip", $ipKey, 30, 900)
        || !rate_limit_consume("login-account", $ipKey . "\0" . $identifierKey, 10, 900)) {
        $error = app_text("login_rate_error");
    } else {
        $found = find_user_by_username($conn, $username);
        if (strlen($_POST["password"]) <= 1024 && $found && !empty($found["email_verified_at"])
            && password_verify($_POST["password"], $found["password_hash"])) {
            login_user($found);
            header("Location: index.php");
            exit;
        }
        $error = app_text("login_invalid_error");
    }
}

$page_title = app_text("login_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("login_heading"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("login_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="converter-card auth-card">
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlentities($error) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" class="form-stack">
        <?= csrf_field() ?>
        <div class="input-group amount-group">
            <label for="username"><?= htmlentities(app_text("username"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="text" id="username" name="username" value="<?= htmlentities($username) ?>"
                   maxlength="50" autocomplete="username" required autofocus>
        </div>
        <div class="input-group amount-group">
            <label for="password"><?= htmlentities(app_text("password"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="password" id="password" name="password" maxlength="1024" autocomplete="current-password" required>
        </div>
        <button type="submit" class="convert-button"><?= htmlentities(app_text("login_submit"), ENT_QUOTES, "UTF-8") ?></button>
    </form>

    <p class="form-links"><a href="register.php"><?= htmlentities(app_text("create_account"), ENT_QUOTES, "UTF-8") ?></a></p>
    <p class="form-links"><a href="resend-verification.php"><?= htmlentities(app_text("resend_verification_link"), ENT_QUOTES, "UTF-8") ?></a></p>
    <p class="form-links"><a href="forgot.php"><?= htmlentities(app_text("forgot_password_link"), ENT_QUOTES, "UTF-8") ?></a></p>
</section>

<?php include "includes/footer.php"; ?>
