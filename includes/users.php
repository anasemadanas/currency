<?php

function find_user_by_username($conn, $username)
{
    return db_fetch_one(db_run($conn, "SELECT * FROM users WHERE username = ?", "s", [$username]));
}

function find_user_by_email($conn, $email)
{
    return db_fetch_one(db_run($conn, "SELECT * FROM users WHERE email = ?", "s", [$email]));
}

function list_users($conn)
{
    return db_fetch_all(db_run($conn, "SELECT id, username, email, role, created_at FROM users ORDER BY username"));
}

function find_user_profile_by_id($conn, $user_id)
{
    $sql = "SELECT id, username, email, role, email_verified_at, created_at, preferred_currency
            FROM users WHERE id = ?";
    return db_fetch_one(db_run($conn, $sql, "i", [$user_id]));
}

function find_user_password_hash($conn, $user_id)
{
    return db_fetch_one(db_run($conn, "SELECT password_hash FROM users WHERE id = ?", "i", [$user_id]));
}

function get_preferred_currency($conn, $user_id)
{
    $row = db_fetch_one(db_run($conn, "SELECT preferred_currency FROM users WHERE id = ?", "i", [$user_id]));
    return $row["preferred_currency"] ?? null;
}

function update_username($conn, $user_id, $username)
{
    return db_run($conn, "UPDATE users SET username = ? WHERE id = ?", "si", [$username, $user_id]) !== false;
}

function update_preferred_currency($conn, $user_id, $currency)
{
    return db_run($conn, "UPDATE users SET preferred_currency = ? WHERE id = ?", "si", [$currency, $user_id]) !== false;
}

function valid_username($username)
{
    return is_string($username) && preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]{2,49}$/D', $username) === 1;
}

function password_validation_error($password, $confirm)
{
    if (!is_string($password) || strlen($password) > 1024 || !preg_match('//u', $password)) {
        return "Password must be valid text no longer than 1024 bytes.";
    }
    preg_match_all('/./us', $password, $characters);
    if (count($characters[0]) < 12) {
        return "Password must be at least 12 characters long.";
    }
    if (!is_string($confirm) || !hash_equals($password, $confirm)) {
        return "Passwords do not match.";
    }
    return null;
}

function insert_initial_free_plan_assignment($conn, $userId, $source)
{
    $stmt = db_run(
        $conn,
        "INSERT INTO user_plan_assignments (user_id, plan_code, assignment_source) VALUES (?, 'free', ?)",
        "is",
        [(int) $userId, $source]
    );
    $assigned = $stmt !== false && mysqli_stmt_affected_rows($stmt) === 1;
    if ($stmt) {
        mysqli_stmt_close($stmt);
    }
    return $assigned;
}

function create_user($conn, $username, $email, $password, $role)
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!mysqli_begin_transaction($conn)) {
        return false;
    }
    $sql = "INSERT INTO users (username, email, password_hash, role, email_verified_at, plan_code)
            VALUES (?, ?, ?, ?, NOW(), 'free')";
    $stmt = db_run($conn, $sql, "ssss", [$username, $email, $hash, $role]);
    if (!$stmt || mysqli_stmt_affected_rows($stmt) !== 1) {
        if ($stmt) {
            mysqli_stmt_close($stmt);
        }
        mysqli_rollback($conn);
        return false;
    }
    mysqli_stmt_close($stmt);

    $userId = (int) mysqli_insert_id($conn);
    if (!insert_initial_free_plan_assignment($conn, $userId, "admin_provision") || !mysqli_commit($conn)) {
        mysqli_rollback($conn);
        return false;
    }
    return true;
}

function registration_validation_error($username, $email, $password, $confirm)
{
    if (!valid_username($username)) {
        return "Username must be 3–50 characters and use letters, numbers, underscores, dots, or hyphens.";
    }
    if (!is_string($email) || strlen($email) > 128 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return "Enter a valid email address of 128 characters or fewer.";
    }
    return password_validation_error($password, $confirm);
}

/** Registration always assigns the ordinary user role and stores only a token hash. */
function register_user($conn, $username, $email, $password, $verificationTokenHash)
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!mysqli_begin_transaction($conn)) {
        return false;
    }
    $sql = "INSERT INTO users
                (username, email, password_hash, role, email_verified_at, verification_token_hash, verification_expires, plan_code)
            VALUES (?, ?, ?, 'user', NULL, ?, NOW() + INTERVAL 24 HOUR, 'free')";
    $stmt = db_run($conn, $sql, "ssss", [$username, $email, $hash, $verificationTokenHash]);
    if (!$stmt) {
        mysqli_rollback($conn);
        return false;
    }
    $created = mysqli_stmt_affected_rows($stmt) === 1;
    mysqli_stmt_close($stmt);
    if (!$created) {
        mysqli_rollback($conn);
        return false;
    }

    $userId = (int) mysqli_insert_id($conn);
    if (!insert_initial_free_plan_assignment($conn, $userId, "registration") || !mysqli_commit($conn)) {
        mysqli_rollback($conn);
        return false;
    }
    return true;
}

function set_verification_token($conn, $user_id, $tokenHash)
{
    $sql = "UPDATE users
            SET verification_token_hash = ?, verification_expires = NOW() + INTERVAL 24 HOUR
            WHERE id = ? AND email_verified_at IS NULL";
    $stmt = db_run($conn, $sql, "si", [$tokenHash, $user_id]);
    if (!$stmt) {
        return false;
    }
    $updated = mysqli_stmt_affected_rows($stmt) === 1;
    mysqli_stmt_close($stmt);
    return $updated;
}

/** A conditional update makes verification single-use and enforces expiry atomically. */
function verify_user_email($conn, $tokenHash)
{
    $sql = "UPDATE users
            SET email_verified_at = NOW(), verification_token_hash = NULL, verification_expires = NULL
            WHERE verification_token_hash = ? AND verification_expires > NOW() AND email_verified_at IS NULL";
    $stmt = db_run($conn, $sql, "s", [$tokenHash]);
    if (!$stmt) {
        return false;
    }
    $verified = mysqli_stmt_affected_rows($stmt) === 1;
    mysqli_stmt_close($stmt);
    return $verified;
}

// Expiry is computed in MySQL so it is compared against the same clock.
function set_reset_token($conn, $user_id, $token_hash)
{
    $sql = "UPDATE users SET reset_token_hash = ?, reset_expires = NOW() + INTERVAL 30 MINUTE WHERE id = ?";
    return db_run($conn, $sql, "si", [$token_hash, $user_id]) !== false;
}

function find_user_by_reset_token($conn, $token_hash)
{
    $sql = "SELECT * FROM users WHERE reset_token_hash = ? AND reset_expires > NOW()";
    return db_fetch_one(db_run($conn, $sql, "s", [$token_hash]));
}

function update_password($conn, $user_id, $password)
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $sql = "UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires = NULL WHERE id = ?";
    return db_run($conn, $sql, "si", [$hash, $user_id]) !== false;
}
