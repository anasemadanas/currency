<?php
require_once "includes/db.php";
require_once "includes/auth.php";
require_once "includes/users.php";
require_once "includes/security.php";
require_once "includes/email.php";
require_once "includes/i18n.php";

$submitted = false;
$throttled = false;

if (is_string($_POST["identifier"] ?? null)) {
    csrf_check();
    $identifier = trim($_POST["identifier"]);
    $ipKey = request_ip_key();
    $throttled = !rate_limit_consume("reset-request-ip", $ipKey, 20, 3600)
        || !rate_limit_consume("reset-request-identifier", $ipKey . "\0" . strtolower($identifier), 5, 3600);
    if (!$throttled && strlen($identifier) <= 254) {
        $found = find_user_by_username($conn, $identifier) ?? find_user_by_email($conn, $identifier);
        if ($found && application_email_ready() && filter_var($found["email"], FILTER_VALIDATE_EMAIL)) {
            $token = bin2hex(random_bytes(32));
            if (set_reset_token($conn, $found["id"], hash("sha256", $token))) {
                $link = application_action_url("reset.php", $token);
                $subject = "Password reset request";
                $message = "A password reset was requested for your account.\n\n"
                    . "Use this link within 30 minutes to choose a new password:\n" . $link . "\n\n"
                    . "If you did not request this, you can ignore this email.";
                send_application_email($found["email"], $subject, $message);
            }
        }
    }
    $submitted = true;
}

$page_title = app_text("forgot_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("forgot_heading"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("forgot_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="converter-card auth-card">
    <?php if ($submitted): ?>
        <div class="alert alert-success" role="status"><?= htmlentities(app_text("forgot_success"), ENT_QUOTES, "UTF-8") ?></div>
        <?php if ($throttled): ?>
            <div class="alert alert-error" role="status"><?= htmlentities(app_text("auth_throttled"), ENT_QUOTES, "UTF-8") ?></div>
        <?php endif; ?>
    <?php endif; ?>

    <form method="post" action="forgot.php" class="form-stack">
        <?= csrf_field() ?>
        <div class="input-group amount-group">
            <label for="identifier"><?= htmlentities(app_text("username_or_email"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="text" id="identifier" name="identifier" maxlength="254" required autofocus>
        </div>
        <button type="submit" class="convert-button"><?= htmlentities(app_text("get_reset_link"), ENT_QUOTES, "UTF-8") ?></button>
    </form>

    <p class="form-links"><a href="login.php"><?= htmlentities(app_text("back_to_login"), ENT_QUOTES, "UTF-8") ?></a></p>
</section>

<?php include "includes/footer.php"; ?>
