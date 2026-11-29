<?php
require_once "includes/db.php";
require_once "includes/auth.php";
require_once "includes/users.php";
require_once "includes/security.php";
require_once "includes/i18n.php";

header("Cache-Control: no-store, max-age=0");
header("Referrer-Policy: no-referrer");

$verified = false;
$message = app_text("verify_open_link");
$messageType = "alert-success";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf_check();
    $token = is_string($_POST["token"] ?? null) ? $_POST["token"] : "";
    if (!rate_limit_consume("email-verification-ip", request_ip_key(), 30, 3600)) {
        $message = app_text("verify_attempts_error");
        $messageType = "alert-error";
    } elseif (preg_match('/^[a-f0-9]{64}$/iD', $token) && verify_user_email($conn, hash("sha256", $token))) {
        $verified = true;
        $message = app_text("verify_success");
    } else {
        $message = app_text("verify_invalid_error");
        $messageType = "alert-error";
    }
}

$page_title = app_text("verify_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("verify_heading"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("verify_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="converter-card auth-card">
    <div class="alert <?= htmlentities($messageType) ?>" id="verificationMessage" role="status"><?= htmlentities($message) ?></div>
    <?php if ($verified): ?>
        <p class="form-links"><a href="login.php"><?= htmlentities(app_text("reset_go_login"), ENT_QUOTES, "UTF-8") ?></a></p>
    <?php else: ?>
        <form method="post" action="verify.php" class="form-stack" id="verifyEmailForm"
              data-verifying-text="<?= htmlentities(app_text("verifying_email"), ENT_QUOTES, "UTF-8") ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="token" id="verificationToken" value="">
            <button type="submit" class="convert-button"><?= htmlentities(app_text("verify_button"), ENT_QUOTES, "UTF-8") ?></button>
        </form>
        <p class="form-links"><a href="resend-verification.php"><?= htmlentities(app_text("request_verification_email"), ENT_QUOTES, "UTF-8") ?></a></p>
        <p class="form-links"><a href="login.php"><?= htmlentities(app_text("back_to_login"), ENT_QUOTES, "UTF-8") ?></a></p>
    <?php endif; ?>
</section>

<script src="assets/script.js"></script>

<?php include "includes/footer.php"; ?>
