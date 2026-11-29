<?php
require_once "includes/db.php";
require_once "includes/auth.php";
require_once "includes/users.php";
require_once "includes/security.php";
require_once "includes/email.php";
require_once "includes/i18n.php";

if (current_user()) {
    header("Location: index.php");
    exit;
}

$username = "";
$email = "";
$error = "";
$submitted = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf_check();
    $username = is_string($_POST["username"] ?? null) ? trim($_POST["username"]) : "";
    $email = is_string($_POST["email"] ?? null) ? strtolower(trim($_POST["email"])) : "";
    $password = is_string($_POST["password"] ?? null) ? $_POST["password"] : "";
    $confirm = is_string($_POST["confirm"] ?? null) ? $_POST["confirm"] : "";

    $ipKey = request_ip_key();
    $allowed = rate_limit_consume("registration-ip", $ipKey, 10, 3600)
        && rate_limit_consume("registration-email", $email, 3, 3600);
    if (!$allowed) {
        $error = app_text("register_rate_error");
    } else {
        $validationError = registration_validation_error($username, $email, $password, $confirm);
        $error = $validationError === null ? "" : app_validation_message($validationError);
        if ($error === "") {
            $submitted = true;
            if (!find_user_by_username($conn, $username) && !find_user_by_email($conn, $email)) {
                $token = bin2hex(random_bytes(32));
                if (register_user($conn, $username, $email, $password, hash("sha256", $token))) {
                    $link = application_action_url("verify.php", $token);
                    if ($link !== null) {
                        $message = "Verify your email address to activate your Smart Currency Converter account.\n\n"
                            . "Use this link within 24 hours:\n" . $link . "\n\n"
                            . "If you did not create this account, you can ignore this email.";
                        send_application_email($email, "Verify your email address", $message);
                    }
                }
            }
        }
    }
}

$page_title = app_text("register_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("register_heading"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("register_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="converter-card auth-card">
    <?php if ($submitted): ?>
        <div class="alert alert-success" role="status"><?= htmlentities(app_text("register_success"), ENT_QUOTES, "UTF-8") ?></div>
        <p class="form-links"><a href="resend-verification.php"><?= htmlentities(app_text("register_resend_link"), ENT_QUOTES, "UTF-8") ?></a></p>
        <p class="form-links"><a href="login.php"><?= htmlentities(app_text("back_to_login"), ENT_QUOTES, "UTF-8") ?></a></p>
    <?php else: ?>
        <?php if ($error): ?>
            <div class="alert alert-error" role="alert"><?= htmlentities($error) ?></div>
        <?php endif; ?>

        <form method="post" action="register.php" class="form-stack">
            <?= csrf_field() ?>
            <div class="input-group amount-group">
                <label for="username"><?= htmlentities(app_text("username"), ENT_QUOTES, "UTF-8") ?></label>
                <input type="text" id="username" name="username" value="<?= htmlentities($username) ?>"
                       minlength="3" maxlength="50" pattern="[A-Za-z0-9_][A-Za-z0-9_.-]{2,49}"
                       autocomplete="username" required autofocus>
            </div>
            <div class="input-group amount-group">
                <label for="email"><?= htmlentities(app_text("email"), ENT_QUOTES, "UTF-8") ?></label>
                <input type="email" id="email" name="email" value="<?= htmlentities($email) ?>"
                       maxlength="128" autocomplete="email" required>
            </div>
            <div class="input-group amount-group">
                <label for="password"><?= htmlentities(app_text("password_minimum"), ENT_QUOTES, "UTF-8") ?></label>
                <input type="password" id="password" name="password" minlength="12" maxlength="1024"
                       autocomplete="new-password" required>
            </div>
            <div class="input-group amount-group">
                <label for="confirm"><?= htmlentities(app_text("confirm_password"), ENT_QUOTES, "UTF-8") ?></label>
                <input type="password" id="confirm" name="confirm" minlength="12" maxlength="1024"
                       autocomplete="new-password" required>
            </div>
            <button type="submit" class="convert-button"><?= htmlentities(app_text("create_account"), ENT_QUOTES, "UTF-8") ?></button>
        </form>
        <p class="form-links"><a href="login.php"><?= htmlentities(app_text("already_registered"), ENT_QUOTES, "UTF-8") ?></a></p>
    <?php endif; ?>
</section>

<?php include "includes/footer.php"; ?>
