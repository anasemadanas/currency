<?php
require_once "includes/db.php";
require_once "includes/auth.php";
require_once "includes/users.php";
require_once "includes/security.php";
require_once "includes/email.php";
require_once "includes/i18n.php";

$submitted = false;
$throttled = false;
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf_check();
    $email = is_string($_POST["email"] ?? null) ? strtolower(trim($_POST["email"])) : "";
    $ipKey = request_ip_key();
    $throttled = !rate_limit_consume("verification-resend-ip", $ipKey, 10, 3600)
        || !rate_limit_consume("verification-resend-email", $email, 3, 3600);

    if (!$throttled && strlen($email) <= 128 && filter_var($email, FILTER_VALIDATE_EMAIL) && application_email_ready()) {
        $user = find_user_by_email($conn, $email);
        if ($user && empty($user["email_verified_at"])) {
            $token = bin2hex(random_bytes(32));
            if (set_verification_token($conn, $user["id"], hash("sha256", $token))) {
                $link = application_action_url("verify.php", $token);
                if ($link !== null) {
                    $message = "Verify your email address to activate your Smart Currency Converter account.\n\n"
                        . "Use this link within 24 hours:\n" . $link . "\n\n"
                        . "If you did not request this, you can ignore this email.";
                    send_application_email($user["email"], "Verify your email address", $message);
                }
            }
        }
    }
    $submitted = true;
}

$page_title = app_text("resend_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("resend_heading"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("resend_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="converter-card auth-card">
    <?php if ($submitted): ?>
        <div class="alert alert-success" role="status"><?= htmlentities(app_text("resend_success"), ENT_QUOTES, "UTF-8") ?></div>
        <?php if ($throttled): ?>
            <div class="alert alert-error" role="status"><?= htmlentities(app_text("auth_throttled"), ENT_QUOTES, "UTF-8") ?></div>
        <?php endif; ?>
    <?php endif; ?>

    <form method="post" action="resend-verification.php" class="form-stack">
        <?= csrf_field() ?>
        <div class="input-group amount-group">
            <label for="email"><?= htmlentities(app_text("email"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="email" id="email" name="email" value="<?= htmlentities($email) ?>"
                   maxlength="128" autocomplete="email" required autofocus>
        </div>
        <button type="submit" class="convert-button"><?= htmlentities(app_text("resend_submit"), ENT_QUOTES, "UTF-8") ?></button>
    </form>
    <p class="form-links"><a href="login.php"><?= htmlentities(app_text("back_to_login"), ENT_QUOTES, "UTF-8") ?></a></p>
</section>

<?php include "includes/footer.php"; ?>
