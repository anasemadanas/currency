<?php

/** Entitlement schema shared by database validation and plan presentation. */
function subscription_entitlement_definitions()
{
    return [
        "conversion_history" => ["type" => "unlimited", "plan_visible" => true, "planned" => false],
        "favorite_currencies" => ["type" => "limit", "plan_visible" => true, "planned" => true],
        "price_alerts" => ["type" => "limit", "plan_visible" => true, "planned" => true],
        "historical_charts" => ["type" => "boolean", "plan_visible" => true, "planned" => false],
        "advanced_statistics" => ["type" => "boolean", "plan_visible" => true, "planned" => true],
        "crypto_access" => ["type" => "boolean", "plan_visible" => true, "planned" => true],
        "gold_virtual_purchase" => ["type" => "boolean", "plan_visible" => true, "planned" => true],
        "crypto_portfolio" => ["type" => "unallocated", "plan_visible" => false, "planned" => true],
        "crypto_transaction_history" => ["type" => "unallocated", "plan_visible" => false, "planned" => true],
        "gold_portfolio" => ["type" => "unallocated", "plan_visible" => false, "planned" => true],
        "gold_transaction_history" => ["type" => "unallocated", "plan_visible" => false, "planned" => true],
    ];
}

function subscription_normalize_entitlements($rows)
{
    if (!is_array($rows) || !$rows) {
        return false;
    }
    $definitions = subscription_entitlement_definitions();
    $entitlements = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !is_string($row["feature_code"] ?? null)) {
            return false;
        }
        $code = $row["feature_code"];
        if (!isset($definitions[$code]) || $definitions[$code]["type"] === "unallocated"
            || array_key_exists($code, $entitlements)) {
            return false;
        }
        $enabled = $row["is_enabled"] ?? null;
        if (!in_array($enabled, [0, 1, "0", "1", false, true], true)) {
            return false;
        }
        $limit = $row["numeric_limit"] ?? null;
        $type = $definitions[$code]["type"];
        if ($type === "boolean" && $limit !== null) {
            return false;
        }
        if ($type === "limit" && (!is_numeric($limit) || (int) $limit < 0 || (string) (int) $limit !== (string) $limit)) {
            return false;
        }
        if ($type === "unlimited" && $limit !== null) {
            return false;
        }
        $entitlements[$code] = [
            "numeric_limit" => $limit === null ? null : (int) $limit,
            "is_enabled" => (bool) $enabled,
        ];
    }
    foreach ($definitions as $code => $definition) {
        if ($definition["plan_visible"] && !array_key_exists($code, $entitlements)) {
            return false;
        }
    }
    return $entitlements;
}

/** Display-only fallback; never considered authoritative for paid access. */
function free_subscription_fallback()
{
    return [
        "is_valid" => false,
        "plan_code" => "free",
        "name" => "Free",
        "price" => "0.00",
        "price_currency" => "USD",
        "price_is_tentative" => false,
        "requires_expiration" => false,
        "billing_interval" => null,
        "duration_days" => null,
        "starts_at" => null,
        "ends_at" => null,
        "entitlements" => [
            "conversion_history" => ["numeric_limit" => null, "is_enabled" => true],
            "favorite_currencies" => ["numeric_limit" => 3, "is_enabled" => true],
            "price_alerts" => ["numeric_limit" => 0, "is_enabled" => false],
            "historical_charts" => ["numeric_limit" => null, "is_enabled" => false],
            "advanced_statistics" => ["numeric_limit" => null, "is_enabled" => false],
            "crypto_access" => ["numeric_limit" => null, "is_enabled" => false],
            "crypto_portfolio" => ["numeric_limit" => null, "is_enabled" => false],
            "crypto_transaction_history" => ["numeric_limit" => null, "is_enabled" => false],
            "gold_virtual_purchase" => ["numeric_limit" => null, "is_enabled" => false],
            "gold_portfolio" => ["numeric_limit" => null, "is_enabled" => false],
            "gold_transaction_history" => ["numeric_limit" => null, "is_enabled" => false],
        ],
    ];
}

function subscription_plan_entitlements($conn, $planCode)
{
    $stmt = db_run(
        $conn,
        "SELECT feature_code, numeric_limit, is_enabled FROM subscription_plan_entitlements WHERE plan_code = ?",
        "s",
        [$planCode]
    );
    if (!$stmt) {
        return false;
    }
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    if (!$rows) {
        return false;
    }

    return subscription_normalize_entitlements($rows);
}

function subscription_plan_prices($conn, $planCode)
{
    $stmt = db_run(
        $conn,
        "SELECT billing_interval, duration_days, price, currency
           FROM subscription_plan_prices
          WHERE plan_code = ?",
        "s",
        [$planCode]
    );
    if (!$stmt) {
        return false;
    }

    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    $prices = [];
    foreach ($rows as $row) {
        $interval = $row["billing_interval"];
        $expectedDuration = $interval === "monthly" ? 30 : ($interval === "annual" ? 365 : null);
        if ($expectedDuration === null || (int) $row["duration_days"] !== $expectedDuration) {
            return false;
        }
        $prices[$interval] = [
            "duration_days" => (int) $row["duration_days"],
            "price" => (string) $row["price"],
            "currency" => $row["currency"],
        ];
    }

    return isset($prices["monthly"], $prices["annual"]) ? $prices : false;
}

function subscription_annual_savings_percentage($monthlyPrice, $annualPrice)
{
    $toMinorUnits = static function ($price) {
        $price = (string) $price;
        if (!preg_match('/^([0-9]+)(?:\.([0-9]{1,2}))?$/D', $price, $matches)) {
            return null;
        }
        $fraction = str_pad($matches[2] ?? "", 2, "0");
        return ((int) $matches[1] * 100) + (int) $fraction;
    };

    $monthlyMinorUnits = $toMinorUnits($monthlyPrice);
    $annualMinorUnits = $toMinorUnits($annualPrice);
    if ($monthlyMinorUnits === null || $annualMinorUnits === null || $monthlyMinorUnits <= 0) {
        return null;
    }

    $yearlyMonthlyTotal = $monthlyMinorUnits * 12;
    $savings = $yearlyMonthlyTotal - $annualMinorUnits;
    if ($savings < 0) {
        return null;
    }

    return (int) round($savings * 100 / $yearlyMonthlyTotal);
}

/** Expired or invalid assignments safely resolve to Free without rewriting history. */
function subscription_assignment_is_active($startsAt, $endsAt, $requiresExpiration, $nowTimestamp)
{
    $startTimestamp = is_string($startsAt) ? strtotime($startsAt) : false;
    if ($startTimestamp === false || $startTimestamp > (int) $nowTimestamp) {
        return false;
    }
    if (!(bool) $requiresExpiration) {
        return $endsAt === null;
    }
    $endTimestamp = is_string($endsAt) ? strtotime($endsAt) : false;
    return $endTimestamp !== false && $endTimestamp > (int) $nowTimestamp;
}

function subscription_for_user($conn, $userId)
{
    static $cache = [];
    $userId = (int) $userId;
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    if ($userId < 1) {
        return free_subscription_fallback();
    }
    $stmt = db_run(
        $conn,
        "SELECT p.plan_code, p.name, pp.price, pp.currency AS price_currency,
                p.price_is_tentative, p.requires_expiration,
                a.billing_interval, a.duration_days, a.starts_at, a.ends_at
           FROM users u
           JOIN user_plan_assignments a
             ON a.id = (
                 SELECT a2.id
                   FROM user_plan_assignments a2
                   JOIN subscription_plans p2 ON p2.plan_code = a2.plan_code
                   LEFT JOIN subscription_plan_prices pp2
                     ON pp2.plan_code = a2.plan_code
                    AND pp2.billing_interval = a2.billing_interval
                  WHERE a2.user_id = u.id
                    AND a2.plan_code = u.plan_code
                    AND a2.starts_at <= CURRENT_TIMESTAMP()
                    AND (
                        (p2.requires_expiration = 0 AND a2.ends_at IS NULL)
                        OR (
                            p2.requires_expiration = 1
                            AND a2.ends_at > CURRENT_TIMESTAMP()
                            AND a2.billing_interval IS NOT NULL
                            AND a2.duration_days = pp2.duration_days
                        )
                    )
                  ORDER BY a2.starts_at DESC, a2.id DESC
                  LIMIT 1
             )
           JOIN subscription_plans p ON p.plan_code = a.plan_code
           JOIN subscription_plan_prices pp
             ON pp.plan_code = p.plan_code
            AND pp.billing_interval = COALESCE(a.billing_interval, 'monthly')
          WHERE u.id = ? AND p.is_active = 1",
        "i",
        [$userId]
    );
    if (!$stmt) {
        return $cache[$userId] = free_subscription_fallback();
    }
    $plan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$plan) {
        return $cache[$userId] = free_subscription_fallback();
    }
    if (!subscription_assignment_is_active(
        $plan["starts_at"],
        $plan["ends_at"],
        $plan["requires_expiration"],
        time()
    )) {
        return $cache[$userId] = free_subscription_fallback();
    }

    $entitlements = subscription_plan_entitlements($conn, $plan["plan_code"]);
    if ($entitlements === false) {
        return $cache[$userId] = free_subscription_fallback();
    }
    $plan["price_is_tentative"] = (bool) $plan["price_is_tentative"];
    $plan["requires_expiration"] = (bool) $plan["requires_expiration"];
    $plan["duration_days"] = $plan["duration_days"] === null ? null : (int) $plan["duration_days"];
    $plan["is_valid"] = true;
    $plan["entitlements"] = $entitlements;
    return $cache[$userId] = $plan;
}

function subscription_entitlement($subscription, $featureCode)
{
    return $subscription["entitlements"][$featureCode] ?? null;
}

function subscription_feature_enabled($subscription, $featureCode)
{
    $entitlement = subscription_entitlement($subscription, $featureCode);
    return $entitlement !== null && ($entitlement["is_enabled"] ?? false) === true;
}

/** Future crypto trade endpoints must check this helper on the server. */
function subscription_allows_crypto_trading($subscription)
{
    return ($subscription["is_valid"] ?? false) === true
        && in_array($subscription["plan_code"] ?? "", ["pro", "premium"], true)
        && subscription_feature_enabled($subscription, "crypto_access");
}

/** Future gold buy/sell endpoints must check this helper on the server. */
function subscription_allows_gold_virtual_trading($subscription)
{
    return ($subscription["is_valid"] ?? false) === true
        && ($subscription["plan_code"] ?? "") === "premium"
        && subscription_feature_enabled($subscription, "gold_virtual_purchase");
}

function subscription_allows_historical_charts($subscription)
{
    return ($subscription["is_valid"] ?? false) === true
        && in_array($subscription["plan_code"] ?? "", ["pro", "premium"], true)
        && subscription_feature_enabled($subscription, "historical_charts");
}

/** Runs protected history work only after a server-side user and plan check. */
function subscription_historical_chart_request($user, $subscription, callable $fetch)
{
    if (!is_array($user) || (int) ($user["id"] ?? 0) < 1) {
        return ["status" => 401, "data" => null];
    }
    if (!subscription_allows_historical_charts($subscription)) {
        return ["status" => 403, "data" => null];
    }
    return ["status" => 200, "data" => $fetch()];
}

function subscription_plan_feature_codes()
{
    $codes = [];
    foreach (subscription_entitlement_definitions() as $code => $definition) {
        if ($definition["plan_visible"]) {
            $codes[] = $code;
        }
    }
    return $codes;
}

function subscription_feature_is_planned($featureCode)
{
    $definition = subscription_entitlement_definitions()[$featureCode] ?? null;
    return is_array($definition) && $definition["planned"];
}

/** Null means unlimited; callers should separately check is_enabled for feature access. */
function subscription_feature_limit($subscription, $featureCode)
{
    $entitlement = subscription_entitlement($subscription, $featureCode);
    return $entitlement["numeric_limit"] ?? null;
}

function subscription_allows_count($subscription, $featureCode, $currentCount, $additional = 1)
{
    if (!subscription_feature_enabled($subscription, $featureCode)) {
        return false;
    }
    $limit = subscription_feature_limit($subscription, $featureCode);
    return $limit === null || (int) $currentCount + (int) $additional <= $limit;
}

/** Active plans with all configured prices and entitlements for plan comparison. */
function active_subscription_plans($conn)
{
    $stmt = db_run(
        $conn,
        "SELECT plan_code, name, price_is_tentative, requires_expiration
           FROM subscription_plans
          WHERE is_active = 1
          ORDER BY price ASC, plan_code ASC"
    );
    if (!$stmt) {
        return false;
    }
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    if (!$rows) {
        return false;
    }

    foreach ($rows as &$plan) {
        $plan["price_is_tentative"] = (bool) $plan["price_is_tentative"];
        $plan["requires_expiration"] = (bool) $plan["requires_expiration"];
        $plan["entitlements"] = subscription_plan_entitlements($conn, $plan["plan_code"]);
        $plan["prices"] = subscription_plan_prices($conn, $plan["plan_code"]);
        if ($plan["entitlements"] === false || $plan["prices"] === false) {
            unset($plan);
            return false;
        }
    }
    unset($plan);
    return $rows;
}

function subscription_feature_label($featureCode, $locale = "en")
{
    $labels = [
        "en" => [
            "favorite_currencies" => "Favorite currencies",
            "price_alerts" => "Price alerts",
            "historical_charts" => "Historical charts",
            "advanced_statistics" => "Advanced statistics",
            "crypto_access" => "Virtual cryptocurrency trading",
            "crypto_portfolio" => "Cryptocurrency portfolio (coming soon)",
            "crypto_transaction_history" => "Cryptocurrency transaction history (coming soon)",
            "gold_virtual_purchase" => "Virtual gold trading",
            "gold_portfolio" => "Gold portfolio (coming soon)",
            "gold_transaction_history" => "Gold transaction history (coming soon)",
        ],
        "ar" => [
            "favorite_currencies" => "العملات المفضلة",
            "price_alerts" => "تنبيهات الأسعار",
            "historical_charts" => "الرسوم البيانية التاريخية",
            "advanced_statistics" => "إحصاءات متقدمة",
            "crypto_access" => "تداول عملات رقمية افتراضي",
            "crypto_portfolio" => "محفظة عملات رقمية (قريباً)",
            "crypto_transaction_history" => "سجل معاملات العملات الرقمية (قريباً)",
            "gold_virtual_purchase" => "تداول ذهب افتراضي",
            "gold_portfolio" => "محفظة ذهب (قريباً)",
            "gold_transaction_history" => "سجل معاملات الذهب (قريباً)",
        ],
    ];
    return $labels[$locale][$featureCode] ?? ($locale === "ar" ? "ميزة" : "Feature");
}

function subscription_entitlement_display($subscription, $featureCode)
{
    $entitlement = subscription_entitlement($subscription, $featureCode);
    if ($entitlement === null) {
        return "Unavailable";
    }
    if ($entitlement["numeric_limit"] !== null) {
        return number_format($entitlement["numeric_limit"]);
    }
    return $entitlement["is_enabled"] ? "Included" : "Not included";
}
