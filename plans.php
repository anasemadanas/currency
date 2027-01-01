<?php
require_once "includes/db.php";
require_once "includes/auth.php";
require_once "includes/subscription.php";
require_once "includes/i18n.php";

$plans = active_subscription_plans($conn);
$user = current_user();
$currentPlan = $user ? subscription_for_user($conn, (int) $user["id"]) : null;
$featureCodes = subscription_plan_feature_codes();

$page_title = app_text("plans_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("plans_title"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("plans_description"), ENT_QUOTES, "UTF-8") ?></p>
    <p class="plans-price-note"><?= htmlentities(app_text("test_price_note"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="history-card public-features">
    <div class="history-header">
        <h2><?= htmlentities(app_text("public_features"), ENT_QUOTES, "UTF-8") ?></h2>
        <span class="plans-public-links">
            <a class="dashboard-link" href="gold.php"><?= htmlentities(app_text("nav_gold"), ENT_QUOTES, "UTF-8") ?></a>
            <a class="dashboard-link" href="crypto.php"><?= htmlentities(app_text("nav_crypto"), ENT_QUOTES, "UTF-8") ?></a>
        </span>
    </div>
    <p><?= htmlentities(app_text("public_features_note"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<?php if ($user): ?>
    <p class="plans-current-plan"><?= htmlentities(app_text("your_current_plan"), ENT_QUOTES, "UTF-8") ?> <strong><?= htmlentities(app_plan_name($currentPlan["plan_code"], $currentPlan["name"]), ENT_QUOTES, "UTF-8") ?></strong></p>
<?php else: ?>
    <p class="plans-current-plan"><?= htmlentities(app_text("plans_guest_note"), ENT_QUOTES, "UTF-8") ?></p>
<?php endif; ?>

<?php if ($plans === false): ?>
    <div class="alert alert-warning" role="status"><?= htmlentities(app_text("plan_unavailable"), ENT_QUOTES, "UTF-8") ?></div>
<?php else: ?>
    <section class="plans-billing" aria-label="<?= htmlentities(app_text("billing_interval_label"), ENT_QUOTES, "UTF-8") ?>">
        <div class="plans-billing-toggle" role="group" aria-label="<?= htmlentities(app_text("choose_interval"), ENT_QUOTES, "UTF-8") ?>">
            <button type="button" class="plans-billing-button is-selected" data-billing-interval="monthly" aria-pressed="true"><?= htmlentities(app_text("monthly"), ENT_QUOTES, "UTF-8") ?></button>
            <button type="button" class="plans-billing-button" data-billing-interval="annual" aria-pressed="false"><?= htmlentities(app_text("annual"), ENT_QUOTES, "UTF-8") ?></button>
        </div>
        <p><?= htmlentities(app_text("annual_savings_note"), ENT_QUOTES, "UTF-8") ?></p>
    </section>

    <section class="plans-grid" aria-label="<?= htmlentities(app_text("plans_available_aria"), ENT_QUOTES, "UTF-8") ?>">
        <?php foreach ($plans as $plan): ?>
            <?php
            $isCurrent = $currentPlan !== null && $currentPlan["plan_code"] === $plan["plan_code"];
            $monthly = $plan["prices"]["monthly"];
            $annual = $plan["prices"]["annual"];
            $discount = subscription_annual_savings_percentage($monthly["price"], $annual["price"]);
            $monthlyTerm = $plan["requires_expiration"]
                ? app_text("monthly_term", ["days" => $monthly["duration_days"]])
                : app_text("free_term");
            $annualTerm = $plan["requires_expiration"]
                ? app_text("annual_term", ["days" => $annual["duration_days"]])
                : app_text("free_term");
            $monthlyDisplay = $monthly["currency"] . " $" . number_format((float) $monthly["price"], 2, ".", ",");
            $annualDisplay = $annual["currency"] . " $" . number_format((float) $annual["price"], 2, ".", ",");
            $displayPlanName = app_plan_name($plan["plan_code"], $plan["name"]);
            ?>
            <article class="plans-card" data-plan-code="<?= htmlentities($plan["plan_code"], ENT_QUOTES, "UTF-8") ?>">
                <div class="plans-card-heading">
                    <h2><?= htmlentities($displayPlanName, ENT_QUOTES, "UTF-8") ?></h2>
                    <?php if ($isCurrent): ?><span class="plans-current-badge"><?= htmlentities(app_text("current_plan_badge"), ENT_QUOTES, "UTF-8") ?></span><?php endif; ?>
                </div>
                <p class="plans-price">
                    <span data-plan-price
                          data-monthly-display="<?= htmlentities($monthlyDisplay, ENT_QUOTES, "UTF-8") ?>"
                          data-annual-display="<?= htmlentities($annualDisplay, ENT_QUOTES, "UTF-8") ?>"><?= htmlentities($monthlyDisplay, ENT_QUOTES, "UTF-8") ?></span>
                </p>
                <p class="plans-term"
                   data-plan-term
                   data-monthly-term="<?= htmlentities($monthlyTerm, ENT_QUOTES, "UTF-8") ?>"
                   data-annual-term="<?= htmlentities($annualTerm, ENT_QUOTES, "UTF-8") ?>"><?= htmlentities($monthlyTerm, ENT_QUOTES, "UTF-8") ?></p>
                <?php if ($discount !== null && $discount > 0): ?>
                    <p class="plans-savings"><?= htmlentities(app_text("save_annual", ["percent" => number_format($discount)]), ENT_QUOTES, "UTF-8") ?></p>
                <?php endif; ?>
                <ul class="plans-features">
                    <?php foreach ($featureCodes as $featureCode): ?>
                        <?php
                        if ($featureCode === "crypto_access") {
                            echo '<li class="plans-feature-group"><strong>' . htmlentities(app_text("pro_features"), ENT_QUOTES, "UTF-8") . '</strong></li>';
                        } elseif ($featureCode === "gold_virtual_purchase") {
                            echo '<li class="plans-feature-group"><strong>' . htmlentities(app_text("premium_features"), ENT_QUOTES, "UTF-8") . '</strong></li>';
                        }
                        $entitlement = $plan["entitlements"][$featureCode] ?? null;
                        if ($entitlement === null) {
                            $value = app_text("not_included");
                        } elseif ($featureCode === "conversion_history") {
                            $value = app_text("unlimited");
                        } elseif (in_array($featureCode, ["favorite_currencies", "price_alerts"], true)) {
                            $value = app_text("up_to_count", ["count" => number_format((int) $entitlement["numeric_limit"])]);
                        } elseif (!$entitlement["is_enabled"]) {
                            $value = app_text("not_included");
                        } else {
                            $value = app_text("included");
                        }
                        if (subscription_feature_is_planned($featureCode)) {
                            $value = app_text("coming_soon") . " — " . $value;
                        }
                        ?>
                        <li>
                            <span><?= htmlentities(subscription_feature_label($featureCode, app_locale()), ENT_QUOTES, "UTF-8") ?></span>
                            <strong><?= htmlentities($value, ENT_QUOTES, "UTF-8") ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (!$user): ?>
                    <p class="plans-actions"><a class="history-button" href="register.php"><?= htmlentities(app_text("create_account"), ENT_QUOTES, "UTF-8") ?></a> <a class="dashboard-link" href="login.php"><?= htmlentities(app_text("login"), ENT_QUOTES, "UTF-8") ?></a></p>
                <?php elseif ($isCurrent): ?>
                    <p class="plans-plan-note"><?= htmlentities(app_text("plan_assigned_note"), ENT_QUOTES, "UTF-8") ?></p>
                <?php else: ?>
                    <p class="plans-plan-note"><?= htmlentities(app_text("plan_changes_unavailable"), ENT_QUOTES, "UTF-8") ?></p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>
    <p class="plans-plan-note"><?= htmlentities(app_text("unallocated_planned_features_note"), ENT_QUOTES, "UTF-8") ?></p>
<?php endif; ?>

<script src="assets/script.js"></script>

<?php include "includes/footer.php"; ?>
