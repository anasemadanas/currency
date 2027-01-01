<?php
require_once "includes/auth.php";
require_login();

require_once "includes/db.php";
require_once "includes/users.php";
require_once "includes/subscription.php";
require_once "includes/i18n.php";
require_once "includes/currency_metadata.php";

$userId = (int) current_user()["id"];
$historyOwnerKey = "account:" . $userId;
$account = find_user_profile_by_id($conn, $userId);

if (!$account) {
    http_response_code(503);
    $page_title = app_text("dashboard_title");
    include "includes/header.php";
    ?>
    <section class="hero">
        <h1><?= htmlentities(app_text("dashboard_unavailable"), ENT_QUOTES, "UTF-8") ?></h1>
        <p><?= htmlentities(app_text("dashboard_load_failed"), ENT_QUOTES, "UTF-8") ?></p>
    </section>
    <?php
    include "includes/footer.php";
    exit;
}
$subscription = subscription_for_user($conn, $userId);
$favoriteLimit = subscription_feature_limit($subscription, "favorite_currencies");
$billingIntervalLabel = $subscription["billing_interval"] === "monthly"
    ? app_text("monthly_days", ["days" => (int) $subscription["duration_days"]])
    : ($subscription["billing_interval"] === "annual"
        ? app_text("annual_days", ["days" => (int) $subscription["duration_days"]])
        : app_text("no_expiry"));
$subscriptionEndsAt = $subscription["ends_at"] ? strtotime($subscription["ends_at"]) : false;
$createdAt = $account["created_at"] ? strtotime($account["created_at"]) : false;
$preferredCurrency = $account["preferred_currency"];
$preferredLabel = isset(CURRENCIES[$preferredCurrency])
    ? $preferredCurrency . " — " . app_currency_name($preferredCurrency, CURRENCIES[$preferredCurrency][0])
    : $preferredCurrency;

$page_title = app_text("nav_dashboard");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("dashboard_welcome", ["username" => $account["username"]]), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("dashboard_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="dashboard-grid" aria-label="<?= htmlentities(app_text("account_overview"), ENT_QUOTES, "UTF-8") ?>">
    <article class="history-card dashboard-card">
        <h2><?= htmlentities(app_text("account_overview"), ENT_QUOTES, "UTF-8") ?></h2>
        <div class="profile-details">
            <strong><?= htmlentities(app_text("username"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities($account["username"], ENT_QUOTES, "UTF-8") ?></span>
            <strong><?= htmlentities(app_text("email"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities($account["email"], ENT_QUOTES, "UTF-8") ?></span>
            <strong><?= htmlentities(app_text("role"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities(app_text($account["role"] === "admin" ? "admin_role" : "user_role"), ENT_QUOTES, "UTF-8") ?></span>
            <strong><?= htmlentities(app_text("email_status"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities(app_text($account["email_verified_at"] ? "verified" : "not_verified"), ENT_QUOTES, "UTF-8") ?></span>
            <strong><?= htmlentities(app_text("preferred_currency"), ENT_QUOTES, "UTF-8") ?></strong><span><?= htmlentities($preferredLabel, ENT_QUOTES, "UTF-8") ?></span>
            <strong><?= htmlentities(app_text("member_since"), ENT_QUOTES, "UTF-8") ?></strong>
            <span><?= $createdAt !== false ? htmlentities(date("M j, Y g:i A T", $createdAt), ENT_QUOTES, "UTF-8") : htmlentities(app_text("dashboard_member_unavailable"), ENT_QUOTES, "UTF-8") ?></span>
        </div>
        <p><a class="dashboard-link" href="profile.php"><?= htmlentities(app_text("manage_profile"), ENT_QUOTES, "UTF-8") ?></a></p>
    </article>

    <article class="history-card dashboard-card">
        <h2><?= htmlentities(app_text("conversion_statistics"), ENT_QUOTES, "UTF-8") ?></h2>
        <div class="dashboard-stats" data-local-history-stats data-locale="<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>">
            <div><span class="dashboard-stat-value" data-stat="count">—</span><span><?= htmlentities(app_text("history_count"), ENT_QUOTES, "UTF-8") ?></span></div>
            <div><span class="dashboard-stat-value dashboard-stat-date" data-stat="latest">—</span><span><?= htmlentities(app_text("history_latest"), ENT_QUOTES, "UTF-8") ?></span></div>
            <div><span class="dashboard-stat-value dashboard-stat-date" data-stat="source">—</span><span><?= htmlentities(app_text("history_most_used"), ENT_QUOTES, "UTF-8") ?></span></div>
        </div>
    </article>
</section>

<section class="history-card dashboard-card dashboard-plan">
    <div class="history-header">
        <h2><?= htmlentities(app_text("current_plan", ["plan" => app_plan_name($subscription["plan_code"], $subscription["name"])]), ENT_QUOTES, "UTF-8") ?></h2>
        <a class="dashboard-link" href="plans.php"><?= htmlentities(app_text("compare_plans"), ENT_QUOTES, "UTF-8") ?></a>
    </div>
    <div class="dashboard-plan-limits">
        <p><strong><?= htmlentities(app_text("favorite_currencies"), ENT_QUOTES, "UTF-8") ?>:</strong> <?= htmlentities($favoriteLimit === null ? app_text("unlimited") : app_text("up_to_count", ["count" => number_format($favoriteLimit)]), ENT_QUOTES, "UTF-8") ?> (<?= htmlentities(app_text("coming_soon"), ENT_QUOTES, "UTF-8") ?>)</p>
        <p><strong><?= htmlentities(app_text("billing_interval"), ENT_QUOTES, "UTF-8") ?>:</strong> <?= htmlentities($billingIntervalLabel, ENT_QUOTES, "UTF-8") ?></p>
        <?php if ($subscriptionEndsAt !== false): ?>
            <p><strong><?= htmlentities(app_text("access_expires"), ENT_QUOTES, "UTF-8") ?>:</strong> <?= htmlentities(date("M j, Y g:i A T", $subscriptionEndsAt), ENT_QUOTES, "UTF-8") ?></p>
        <?php endif; ?>
    </div>
</section>

<section class="history-card dashboard-card dashboard-actions">
    <h2><?= htmlentities(app_text("quick_actions"), ENT_QUOTES, "UTF-8") ?></h2>
    <div class="dashboard-action-links">
        <a class="history-button" href="index.php"><?= htmlentities(app_text("currency_converter"), ENT_QUOTES, "UTF-8") ?></a>
        <a class="history-button" href="gold.php"><?= htmlentities(app_text("nav_gold"), ENT_QUOTES, "UTF-8") ?></a>
        <a class="history-button" href="crypto.php"><?= htmlentities(app_text("nav_crypto"), ENT_QUOTES, "UTF-8") ?></a>
        <a class="history-button" href="logs.php"><?= htmlentities(app_text("history_all"), ENT_QUOTES, "UTF-8") ?></a>
        <a class="history-button" href="profile.php"><?= htmlentities(app_text("profile_account"), ENT_QUOTES, "UTF-8") ?></a>
    </div>
</section>

<section class="history-card dashboard-card dashboard-recent" data-local-history
         data-currency-minor-units="<?= htmlentities(json_encode(currency_minor_units_map()), ENT_QUOTES, "UTF-8") ?>"
         data-history-owner-key="<?= htmlentities($historyOwnerKey, ENT_QUOTES, "UTF-8") ?>"
         data-locale="<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>"
         data-limit="8"
         data-allow-delete="true"
         data-empty="<?= htmlentities(app_text("history_empty"), ENT_QUOTES, "UTF-8") ?>"
         data-delete-label="<?= htmlentities(app_text("history_delete"), ENT_QUOTES, "UTF-8") ?>"
         data-delete-confirm="<?= htmlentities(app_text("history_delete_confirm"), ENT_QUOTES, "UTF-8") ?>"
         data-clear-confirm="<?= htmlentities(app_text("history_clear_confirm"), ENT_QUOTES, "UTF-8") ?>"
         data-unsupported-message="<?= htmlentities(app_text("local_storage_unavailable"), ENT_QUOTES, "UTF-8") ?>"
         data-history-error-text="<?= htmlentities(app_text("history_operation_failed"), ENT_QUOTES, "UTF-8") ?>">
    <div class="history-header">
        <h2><?= htmlentities(app_text("history_local_title"), ENT_QUOTES, "UTF-8") ?></h2>
        <button type="button" class="history-button" data-history-clear><?= htmlentities(app_text("history_clear"), ENT_QUOTES, "UTF-8") ?></button>
    </div>
    <p class="history-device-note"><?= htmlentities(app_text("history_device_notice"), ENT_QUOTES, "UTF-8") ?></p>
    <p class="history-legacy-note"><?= htmlentities(app_text("history_legacy_notice"), ENT_QUOTES, "UTF-8") ?></p>
    <p class="alert alert-warning" data-history-error hidden><?= htmlentities(app_text("history_operation_failed"), ENT_QUOTES, "UTF-8") ?></p>
    <p class="empty-state" data-history-empty hidden><?= htmlentities(app_text("history_empty"), ENT_QUOTES, "UTF-8") ?></p>
    <div class="table-container">
        <table data-history-table hidden>
            <thead>
                <tr>
                    <th><?= htmlentities(app_text("history_from"), ENT_QUOTES, "UTF-8") ?></th>
                    <th><?= htmlentities(app_text("history_to"), ENT_QUOTES, "UTF-8") ?></th>
                    <th><?= htmlentities(app_text("history_amount"), ENT_QUOTES, "UTF-8") ?></th>
                    <th><?= htmlentities(app_text("history_converted"), ENT_QUOTES, "UTF-8") ?></th>
                    <th><?= htmlentities(app_text("history_rate"), ENT_QUOTES, "UTF-8") ?></th>
                    <th><?= htmlentities(app_text("history_date"), ENT_QUOTES, "UTF-8") ?></th>
                    <th><?= htmlentities(app_text("history_delete"), ENT_QUOTES, "UTF-8") ?></th>
                </tr>
            </thead>
            <tbody data-history-body></tbody>
        </table>
    </div>
    <a class="dashboard-link" href="logs.php" data-history-more hidden><?= htmlentities(app_text("history_link_all"), ENT_QUOTES, "UTF-8") ?></a>
</section>

<script src="assets/history.js"></script>
<?php include "includes/footer.php"; ?>
