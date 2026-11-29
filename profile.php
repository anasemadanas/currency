<?php
require_once "includes/auth.php";
require_login();
require_once "includes/db.php";
require_once "includes/users.php";
require_once "includes/security.php";
require_once "includes/i18n.php";

$userId = (int) current_user()["id"];
$account = find_user_profile_by_id($conn, $userId);
if (!$account) {
    logout_user();
    header("Location: login.php");
    exit;
}

$error = "";
$success = "";
$usernameValue = $account["username"];
$currencyValue = $account["preferred_currency"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf_check();
    $action = is_string($_POST["action"] ?? null) ? $_POST["action"] : "";

    if ($action === "update_username") {
        $usernameValue = is_string($_POST["username"] ?? null) ? trim($_POST["username"]) : "";
        if (!rate_limit_consume("profile-username", request_ip_key() . "\0" . $userId, 10, 3600)) {
            $error = app_text("profile_username_rate_error");
        } elseif (!valid_username($usernameValue)) {
            $error = app_text("profile_username_invalid_error");
        } else {
            $existing = find_user_by_username($conn, $usernameValue);
            if ($existing && (int) $existing["id"] !== $userId) {
                $error = app_text("profile_username_taken_error");
            } elseif (update_username($conn, $userId, $usernameValue)) {
                update_session_username($usernameValue);
                $success = app_text("profile_username_updated");
            } else {
                $error = app_text("profile_username_save_error");
            }
        }
    } elseif ($action === "change_password") {
        $ipKey = request_ip_key();
        $allowed = rate_limit_consume("profile-password-ip", $ipKey, 10, 3600)
            && rate_limit_consume("profile-password-user", (string) $userId, 5, 3600);
        $currentPassword = is_string($_POST["current_password"] ?? null) ? $_POST["current_password"] : "";
        $newPassword = is_string($_POST["new_password"] ?? null) ? $_POST["new_password"] : "";
        $confirmPassword = is_string($_POST["confirm_password"] ?? null) ? $_POST["confirm_password"] : "";
        $passwordRow = $allowed ? find_user_password_hash($conn, $userId) : null;

        if (!$allowed) {
            $error = app_text("profile_password_rate_error");
        } elseif (!$passwordRow) {
            $error = app_text("profile_credentials_error");
        } elseif (strlen($currentPassword) > 1024 || !password_verify($currentPassword, $passwordRow["password_hash"])) {
            $error = app_text("profile_current_password_error");
        } else {
            $validationError = password_validation_error($newPassword, $confirmPassword);
            $passwordError = $validationError === null ? null : app_validation_message($validationError);
            if ($passwordError !== null) {
                $error = $passwordError;
            } elseif (password_verify($newPassword, $passwordRow["password_hash"])) {
                $error = app_text("profile_new_password_same_error");
            } elseif (update_password($conn, $userId, $newPassword)) {
                regenerate_session_security();
                $success = app_text("profile_password_changed");
            } else {
                $error = app_text("profile_password_save_error");
            }
        }
    } elseif ($action === "update_currency") {
        $currencyValue = is_string($_POST["preferred_currency"] ?? null) ? $_POST["preferred_currency"] : "";
        if (!isset(CURRENCIES[$currencyValue])) {
            $error = app_text("profile_currency_invalid_error");
        } elseif (update_preferred_currency($conn, $userId, $currencyValue)) {
            $success = app_text("profile_currency_updated");
        } else {
            $error = app_text("profile_currency_save_error");
        }
    } else {
        $error = app_text("profile_action_unavailable_error");
    }

    $updatedAccount = find_user_profile_by_id($conn, $userId);
    if ($updatedAccount) {
        $account = $updatedAccount;
        if ($success !== "" && $action === "update_username") {
            $usernameValue = $account["username"];
        }
        if ($success !== "" && $action === "update_currency") {
            $currencyValue = $account["preferred_currency"];
        }
    }
}

$createdAt = $account["created_at"] ? strtotime($account["created_at"]) : false;
$page_title = app_text("profile_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("profile_heading"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("profile_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="profile-overview history-card">
    <h2><?= htmlentities(app_text("account_information"), ENT_QUOTES, "UTF-8") ?></h2>
    <div class="profile-details">
        <strong><?= htmlentities(app_text("username"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities($account["username"]) ?></span>
        <strong><?= htmlentities(app_text("email"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities($account["email"]) ?></span>
        <strong><?= htmlentities(app_text("role"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities(app_text($account["role"] === "admin" ? "admin_role" : "user_role"), ENT_QUOTES, "UTF-8") ?></span>
        <strong><?= htmlentities(app_text("email_status"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities(app_text($account["email_verified_at"] ? "verified" : "not_verified"), ENT_QUOTES, "UTF-8") ?></span>
        <?php if ($createdAt !== false): ?>
            <strong><?= htmlentities(app_text("member_since"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities(date("M j, Y g:i A T", $createdAt)) ?></span>
        <?php endif; ?>
    </div>
    <p class="profile-note"><?= htmlentities(app_text("email_change_note"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<?php if ($error !== "" || $success !== ""): ?>
    <div class="alert <?= $error !== "" ? "alert-error" : "alert-success" ?> profile-message" role="<?= $error !== "" ? "alert" : "status" ?>">
        <?= htmlentities($error !== "" ? $error : $success) ?>
    </div>
<?php endif; ?>

<section class="converter-card profile-form-card">
    <h2><?= htmlentities(app_text("change_username"), ENT_QUOTES, "UTF-8") ?></h2>
    <form method="post" action="profile.php" class="form-stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_username">
        <div class="input-group amount-group">
            <label for="username"><?= htmlentities(app_text("username"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="text" id="username" name="username" value="<?= htmlentities($usernameValue) ?>"
                   minlength="3" maxlength="50" pattern="[A-Za-z0-9_][A-Za-z0-9_.-]{2,49}"
                   autocomplete="username" required>
        </div>
        <button type="submit" class="convert-button"><?= htmlentities(app_text("save_username"), ENT_QUOTES, "UTF-8") ?></button>
    </form>
</section>

<section class="converter-card profile-form-card">
    <h2><?= htmlentities(app_text("change_password"), ENT_QUOTES, "UTF-8") ?></h2>
    <form method="post" action="profile.php" class="form-stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">
        <div class="input-group amount-group">
            <label for="currentPassword"><?= htmlentities(app_text("current_password"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="password" id="currentPassword" name="current_password" maxlength="1024"
                   autocomplete="current-password" required>
        </div>
        <div class="input-group amount-group">
            <label for="newPassword"><?= htmlentities(app_text("new_password"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="password" id="newPassword" name="new_password" minlength="12" maxlength="1024"
                   autocomplete="new-password" required>
        </div>
        <div class="input-group amount-group">
            <label for="confirmPassword"><?= htmlentities(app_text("confirm_password"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="password" id="confirmPassword" name="confirm_password" minlength="12" maxlength="1024"
                   autocomplete="new-password" required>
        </div>
        <button type="submit" class="convert-button"><?= htmlentities(app_text("change_password_submit"), ENT_QUOTES, "UTF-8") ?></button>
    </form>
</section>

<section class="converter-card profile-form-card">
    <h2><?= htmlentities(app_text("preferred_currency"), ENT_QUOTES, "UTF-8") ?></h2>
    <p class="profile-note"><?= htmlentities(app_text("preferred_currency_description"), ENT_QUOTES, "UTF-8") ?></p>
    <form method="post" action="profile.php" class="form-stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_currency">
        <div class="input-group">
            <label for="preferredCurrency"><?= htmlentities(app_text("currency"), ENT_QUOTES, "UTF-8") ?></label>
            <div class="select-wrapper">
                <select id="preferredCurrency" name="preferred_currency" required>
                    <?php foreach (CURRENCIES as $code => [$label, $flag]): ?>
                        <option value="<?= htmlentities($code) ?>"<?= $currencyValue === $code ? " selected" : "" ?>>
                            <?= htmlentities($code . " - " . app_currency_name($code, $label), ENT_QUOTES, "UTF-8") ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <button type="submit" class="convert-button"><?= htmlentities(app_text("save_preferred_currency"), ENT_QUOTES, "UTF-8") ?></button>
    </form>
</section>

<?php include "includes/footer.php"; ?>
