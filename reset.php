<?php
require_once "includes/db.php";
require_once "includes/auth.php";
require_once "includes/users.php";
require_once "includes/security.php";
require_once "includes/i18n.php";

header("Cache-Control: no-store, max-age=0");
header("Referrer-Policy: no-referrer");

$isPost = $_SERVER["REQUEST_METHOD"] === "POST";
$token = $isPost && is_string($_POST["token"] ?? null) ? $_POST["token"] : "";
$found = preg_match('/^[a-f0-9]{64}$/i', $token) ? find_user_by_reset_token($conn, hash("sha256", $token)) : null;
$error = "";
$done = false;

if ($isPost && is_string($_POST["password"] ?? null) && is_string($_POST["confirm"] ?? null)) {
    csrf_check();
    $ipAllowed = rate_limit_consume("reset-submit-ip", request_ip_key(), 20, 3600);
    $tokenAllowed = rate_limit_consume("reset-submit-token", hash("sha256", $token), 10, 3600);
    if (!$ipAllowed || !$tokenAllowed) {
        $error = app_text("reset_attempts_error");
    } elseif (!$found) {
        $error = app_text("reset_invalid_error");
    } elseif (strlen($_POST["password"]) < 8 || strlen($_POST["password"]) > 1024) {
        $error = app_text("reset_password_length_error");
    } elseif ($_POST["password"] !== $_POST["confirm"]) {
        $error = app_text("reset_password_mismatch_error");
    } elseif (update_password($conn, $found["id"], $_POST["password"])) {
        $done = true;
        logout_user();
    } else {
        $error = app_text("reset_password_save_error");
    }
}

$page_title = app_text("reset_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("reset_heading"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("reset_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="converter-card auth-card">
    <?php if ($done): ?>
        <div class="alert alert-success"><?= htmlentities(app_text("reset_success"), ENT_QUOTES, "UTF-8") ?></div>
        <p class="form-links"><a href="login.php"><?= htmlentities(app_text("reset_go_login"), ENT_QUOTES, "UTF-8") ?></a></p>
    <?php else: ?>
        <?php if ($error): ?>
            <div class="alert alert-error" role="alert"><?= htmlentities($error) ?></div>
        <?php endif; ?>
        <div class="alert alert-error" id="resetLinkMessage" role="alert" hidden><?= htmlentities(app_text("reset_open_link"), ENT_QUOTES, "UTF-8") ?></div>
        <form method="post" action="reset.php" class="form-stack" id="resetForm">
            <?= csrf_field() ?>
            <input type="hidden" name="token" id="resetToken" value="<?= htmlentities($token) ?>">
            <div class="input-group amount-group">
                <label for="password"><?= htmlentities(app_text("reset_new_password"), ENT_QUOTES, "UTF-8") ?></label>
                <input type="password" id="password" name="password" minlength="8" maxlength="1024" autocomplete="new-password" required>
            </div>
            <div class="input-group amount-group">
                <label for="confirm"><?= htmlentities(app_text("reset_confirm_password"), ENT_QUOTES, "UTF-8") ?></label>
                <input type="password" id="confirm" name="confirm" minlength="8" maxlength="1024" autocomplete="new-password" required>
            </div>
            <button type="submit" class="convert-button"><?= htmlentities(app_text("change_password_submit"), ENT_QUOTES, "UTF-8") ?></button>
        </form>
    <?php endif; ?>
    <p class="form-links"><a href="forgot.php"><?= htmlentities(app_text("request_reset_email"), ENT_QUOTES, "UTF-8") ?></a></p>
</section>

<script>
(() => {
    const match = location.hash.match(/^#token=([a-f0-9]{64})$/i);
    if (match) document.getElementById("resetToken").value = match[1];
    if (!match && <?= $isPost ? "true" : "false" ?> === false) {
        document.getElementById("resetForm").hidden = true;
        document.getElementById("resetLinkMessage").hidden = false;
    }
    if (location.hash) history.replaceState(null, "", location.pathname + location.search);
})();
</script>

<?php include "includes/footer.php"; ?>
