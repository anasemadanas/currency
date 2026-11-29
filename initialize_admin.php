<?php
// One-time, CLI-only bootstrap. It never modifies an existing account.
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

require_once __DIR__ . "/includes/db.php";
require_once __DIR__ . "/includes/users.php";

$lock = mysqli_query($conn, "SELECT GET_LOCK('smart_currency_admin_init', 5) AS acquired");
$lockRow = $lock ? mysqli_fetch_assoc($lock) : null;
if (($lockRow["acquired"] ?? null) != 1) {
    fwrite(STDERR, "Could not acquire the administrator setup lock. Try again.\n");
    exit(1);
}

try {
    $count = db_fetch_one(db_run($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'admin'"));
    if (!$count || (int) $count["total"] > 0) {
        fwrite(STDERR, "An administrator already exists. No account was changed.\n");
        exit(1);
    }

    fwrite(STDOUT, "Administrator username: ");
    $username = trim((string) fgets(STDIN));
    fwrite(STDOUT, "Administrator email: ");
    $email = trim((string) fgets(STDIN));
    $password = getenv("ADMIN_INITIAL_PASSWORD");
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 1024) {
        fwrite(STDERR, "Set ADMIN_INITIAL_PASSWORD to a password between 12 and 1024 characters, then rerun.\n");
        exit(1);
    }
    if ($username === "" || strlen($username) > 50 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 128) {
        fwrite(STDERR, "Enter a username of 1–50 characters and a valid email address of at most 128 characters.\n");
        exit(1);
    }

    $created = create_user($conn, $username, $email, $password, "admin");
    if (!$created) {
        fwrite(STDERR, "Administrator initialization failed. Check for a duplicate username or email.\n");
        exit(1);
    }
    fwrite(STDOUT, "Administrator account created. Keep the password secret and remove it from the environment.\n");
} finally {
    putenv("ADMIN_INITIAL_PASSWORD");
    mysqli_query($conn, "SELECT RELEASE_LOCK('smart_currency_admin_init')");
}
