<?php
require_once "includes/db.php";
require_once "includes/auth.php";
require_once "includes/users.php";
require_once "includes/i18n.php";

require_admin();

$form = ["username" => "", "email" => "", "role" => "user"];
$error = "";
$success = "";

if (isset($_POST["username"], $_POST["email"], $_POST["password"], $_POST["role"])) {
    csrf_check();
    $form = ["username" => trim($_POST["username"]), "email" => trim($_POST["email"]), "role" => $_POST["role"]];
    $password = $_POST["password"];

    if ($form["username"] === "" || $form["email"] === "" || $password === "") {
        $error = app_text("admin_all_fields_error");
    } elseif (strlen($form["username"]) > 50) {
        $error = app_text("admin_username_length_error");
    } elseif (!filter_var($form["email"], FILTER_VALIDATE_EMAIL) || strlen($form["email"]) > 128) {
        $error = app_text("admin_email_invalid_error");
    } elseif (($passwordError = password_policy_error($password)) !== null) {
        $error = app_validation_message($passwordError);
    } elseif (!in_array($form["role"], ["admin", "user"], true)) {
        $error = app_text("admin_role_invalid_error");
    } elseif (find_user_by_username($conn, $form["username"])) {
        $error = app_text("admin_username_taken_error");
    } elseif (find_user_by_email($conn, $form["email"])) {
        $error = app_text("admin_email_taken_error");
    } elseif (!create_user($conn, $form["username"], $form["email"], $password, $form["role"])) {
        $error = app_text("admin_create_error");
    } else {
        $success = app_text("admin_create_success", ["username" => $form["username"]]);
        $form = ["username" => "", "email" => "", "role" => "user"];
    }
}

$users = list_users($conn);

$page_title = app_text("admin_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("admin_heading"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("admin_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="converter-card auth-card">
    <div class="history-header"><h2><?= htmlentities(app_text("admin_create_user"), ENT_QUOTES, "UTF-8") ?></h2></div>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlentities($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlentities($success) ?></div>
    <?php endif; ?>

    <form method="post" action="admin.php" class="form-stack">
        <?= csrf_field() ?>
        <div class="input-group amount-group">
            <label for="username"><?= htmlentities(app_text("username"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="text" id="username" name="username" maxlength="50" value="<?= htmlentities($form["username"]) ?>" required>
        </div>
        <div class="input-group amount-group">
            <label for="email"><?= htmlentities(app_text("email"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="email" id="email" name="email" maxlength="128" value="<?= htmlentities($form["email"]) ?>" required>
        </div>
        <div class="input-group amount-group">
            <label for="password"><?= htmlentities(app_text("admin_password_minimum"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="password" id="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required>
        </div>
        <div class="input-group">
            <label for="role"><?= htmlentities(app_text("role"), ENT_QUOTES, "UTF-8") ?></label>
            <div class="select-wrapper">
                <select id="role" name="role">
                    <option value="user"<?= $form["role"] === "user" ? " selected" : "" ?>><?= htmlentities(app_text("user_role"), ENT_QUOTES, "UTF-8") ?></option>
                    <option value="admin"<?= $form["role"] === "admin" ? " selected" : "" ?>><?= htmlentities(app_text("admin_role"), ENT_QUOTES, "UTF-8") ?></option>
                </select>
            </div>
        </div>
        <button type="submit" class="convert-button"><?= htmlentities(app_text("admin_create_user"), ENT_QUOTES, "UTF-8") ?></button>
    </form>
</section>

<section class="history-card">
    <div class="history-header">
        <h2><?= htmlentities(app_text("admin_users"), ENT_QUOTES, "UTF-8") ?></h2>
    </div>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th><?= htmlentities(app_text("username"), ENT_QUOTES, "UTF-8") ?></th>
                    <th><?= htmlentities(app_text("email"), ENT_QUOTES, "UTF-8") ?></th>
                    <th><?= htmlentities(app_text("role"), ENT_QUOTES, "UTF-8") ?></th>
                    <th><?= htmlentities(app_text("admin_created"), ENT_QUOTES, "UTF-8") ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $row): ?>
                    <tr>
                        <td><?= htmlentities($row["username"]) ?></td>
                        <td><?= htmlentities($row["email"]) ?></td>
                        <td><?= htmlentities(app_text($row["role"] === "admin" ? "admin_role" : "user_role"), ENT_QUOTES, "UTF-8") ?></td>
                        <td><?= htmlentities(date("M j, Y g:i A", strtotime($row["created_at"]))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php include "includes/footer.php"; ?>
