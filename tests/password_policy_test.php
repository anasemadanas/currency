<?php
require_once __DIR__ . "/../includes/users.php";

$passed = 0;
$failed = 0;

function check_result($label, $condition)
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL: " . $label . "\n");
}

check_result("empty password is rejected", password_policy_error("") !== null);
check_result("11 Unicode characters are rejected", password_policy_error(str_repeat("a", 11)) !== null);
check_result("12 Unicode characters are accepted", password_policy_error(str_repeat("a", 12)) === null);
check_result("longer valid password is accepted", password_policy_error(str_repeat("x", 60)) === null);
check_result("12 multibyte Unicode characters are accepted", password_policy_error(str_repeat("é", 12)) === null);
check_result("12 supplementary Unicode characters are accepted", password_policy_error(str_repeat("🔐", 12)) === null);

check_result("72 ASCII bytes are accepted", password_policy_error(str_repeat("a", 72)) === null);
check_result("73 ASCII bytes are rejected", password_policy_error(str_repeat("a", 73)) !== null);
check_result("36 two-byte characters at the byte limit are accepted", password_policy_error(str_repeat("é", 36)) === null);
check_result("37 two-byte characters beyond the byte limit are rejected", password_policy_error(str_repeat("é", 37)) !== null);
check_result("18 four-byte characters at the byte limit are accepted", password_policy_error(str_repeat("🔐", 18)) === null);
check_result("19 four-byte characters beyond the byte limit are rejected", password_policy_error(str_repeat("🔐", 19)) !== null);
check_result("invalid UTF-8 is rejected", password_policy_error("\xC3\x28") !== null);
check_result("null bytes are rejected", password_policy_error(str_repeat("a", 12) . "\0") !== null);

$password = str_repeat("a", 72);
$passwordHash = hash_user_password($password);
check_result("valid byte-boundary password is hashed", is_string($passwordHash));
check_result("valid byte-boundary password verifies", is_string($passwordHash) && password_verify($password, $passwordHash));
check_result("over-limit password cannot be hashed", hash_user_password(str_repeat("a", 73)) === false);

check_result(
    "registration uses the shared minimum policy",
    registration_validation_error("test_user", "test@example.com", str_repeat("a", 11), str_repeat("a", 11)) !== null
);
check_result(
    "registration accepts the exact shared minimum",
    registration_validation_error("test_user", "test@example.com", str_repeat("a", 12), str_repeat("a", 12)) === null
);
check_result(
    "password reset/change validator accepts the shared policy",
    password_validation_error(str_repeat("é", 12), str_repeat("é", 12)) === null
);
foreach (["create_user", "register_user", "update_password"] as $writer) {
    $reflection = new ReflectionFunction($writer);
    $sourceLines = file($reflection->getFileName());
    $functionSource = implode("\n", array_slice(
        $sourceLines,
        $reflection->getStartLine() - 1,
        $reflection->getEndLine() - $reflection->getStartLine() + 1
    ));
    check_result($writer . " uses the shared password hash guard", str_contains($functionSource, 'hash_user_password($password)'));
}
check_result(
    "confirmation mismatch remains rejected",
    password_validation_error(str_repeat("a", 12), str_repeat("b", 12)) !== null
);

fwrite(STDOUT, "Password policy regression tests: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
