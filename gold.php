<?php
require_once "config.php";
require_once "includes/auth.php";
require_once "includes/i18n.php";
require_once "includes/market_data.php";
require_once "includes/subscription.php";

$user = current_user();
$subscription = null;
if ($user) {
    require_once "includes/db.php";
    $subscription = subscription_for_user($conn, (int) $user["id"]);
}
$canViewHistoricalCharts = subscription_allows_historical_charts($subscription ?? []);
$gold = market_gold_data($canViewHistoricalCharts);
$goldLocal = market_jordan_gold_bulletin();
$exchangeRates = get_supported_currency_rates("USD");
$currencyRates = $exchangeRates["rates"];
$defaultCurrency = isset($currencyRates["JOD"])
    ? "JOD"
    : (isset($currencyRates["USD"]) ? "USD" : null);
$currencyRatesJson = json_encode(
    $currencyRates,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
$spotUsdPerOunce = $gold["price_per_ounce"];
$goldAvailable = market_data_is_positive_number($spotUsdPerOunce);
$spotUsdPerGram24 = $goldAvailable ? $spotUsdPerOunce / GOLD_TROY_OUNCE_GRAMS : null;
$historyJson = json_encode(
    $gold["history"],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
$goldCoins = market_gold_coin_specs();
$goldKarats = [24, 22, 21, 18];
$goldSpotRows = [];
foreach ($goldKarats as $karat) {
    $usdPerGram = $goldAvailable ? $spotUsdPerGram24 * ($karat / 24) : null;
    $goldSpotRows[] = [
        "karat" => $karat,
        "unit_key" => "gold_per_gram",
        "value" => $usdPerGram,
    ];
}
$goldSpotRows[] = [
    "karat" => 24,
    "unit_key" => "gold_per_ounce",
    "value" => $goldAvailable ? $spotUsdPerOunce : null,
];
$usdPerKilogram24 = $goldAvailable
    ? (market_data_is_positive_number($gold["price_per_kilogram"] ?? null)
        ? (float) $gold["price_per_kilogram"]
        : $spotUsdPerGram24 * 1000)
    : null;
$goldSpotRows[] = [
    "karat" => 24,
    "unit_key" => "gold_per_kilogram",
    "value" => $usdPerKilogram24,
];

$goldLocalRows = [];
if ($goldLocal["available"]) {
    foreach ($goldKarats as $karat) {
        $sellJod = $goldLocal["sell"][$karat];
        $buyJod = $goldLocal["buy"][$karat];
        $goldLocalRows[] = [
            "karat" => $karat,
            "sell_jod" => $sellJod,
            "buy_jod" => $buyJod,
        ];
    }
}

$formatDefaultPrice = static function ($amount, $sourceCurrency) use ($currencyRates, $defaultCurrency) {
    if (!is_numeric($amount) || !is_finite((float) $amount)) {
        return app_text("market_value_unavailable");
    }
    if ($defaultCurrency !== null && isset($currencyRates[$sourceCurrency], $currencyRates[$defaultCurrency])) {
        $amount = (float) $amount * $currencyRates[$defaultCurrency] / $currencyRates[$sourceCurrency];
        $sourceCurrency = $defaultCurrency;
    }
    return number_format((float) $amount, 2) . " " . $sourceCurrency;
};
$exchangeRateUpdated = is_numeric($exchangeRates["updated_at"] ?? null)
    ? date("Y-m-d H:i:s", (int) $exchangeRates["updated_at"])
    : null;
$defaultCurrencyRate = $defaultCurrency === null ? null : ($currencyRates[$defaultCurrency] ?? null);
$localUpdatedAt = $goldLocal["bulletin_at"] ?? $goldLocal["updated_at"];
$localUpdatedAtTimestamp = is_string($localUpdatedAt) ? strtotime($localUpdatedAt) : false;
$localUpdatedAt = $localUpdatedAtTimestamp === false
    ? null
    : date("Y-m-d H:i:s", $localUpdatedAtTimestamp);
$localSourceKey = ($goldLocal["source"] ?? null) === "bulletin"
    ? "gold_local_source_bulletin"
    : "gold_local_source_estimate";
$page_title = app_text("gold_page_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("gold_page_title"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("gold_page_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="history-card gold-currency-card">
    <label class="gold-currency-control">
        <?= htmlentities(app_text("gold_display_currency"), ENT_QUOTES, "UTF-8") ?>
        <select id="goldCurrencySelect"
                data-gold-currency
                data-storage-unavailable-message="<?= htmlentities(app_text("gold_currency_storage_unavailable"), ENT_QUOTES, "UTF-8") ?>"
                data-unsupported-message="<?= htmlentities(app_text("gold_currency_unsupported"), ENT_QUOTES, "UTF-8") ?>"
                data-rates-unavailable-message="<?= htmlentities(app_text("gold_currency_rates_unavailable"), ENT_QUOTES, "UTF-8") ?>"
                <?= $defaultCurrency === null ? "disabled" : "" ?>>
            <?php foreach ($currencyRates as $currency => $rate): ?>
                <?php
                $knownCurrencyName = CURRENCIES[$currency][0] ?? "";
                $isDefaultCurrency = $currency === $defaultCurrency;
                ?>
                <option value="<?= htmlentities($currency, ENT_QUOTES, "UTF-8") ?>"
                        <?= $isDefaultCurrency ? "selected" : "" ?>
                        data-currency-name="<?= htmlentities($knownCurrencyName, ENT_QUOTES, "UTF-8") ?>"><?= htmlentities($currency, ENT_QUOTES, "UTF-8") ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <p><?= htmlentities(app_text("gold_currency_note"), ENT_QUOTES, "UTF-8") ?></p>
    <p class="alert alert-warning market-warning" data-gold-currency-status role="status" hidden></p>
    <?php if ($defaultCurrencyRate !== null): ?>
        <p class="market-updated">
            <?= htmlentities(app_text("gold_exchange_rate"), ENT_QUOTES, "UTF-8") ?>:
            <strong>1 USD = <span data-gold-usd-rate><?= htmlentities(number_format($defaultCurrencyRate, 6), ENT_QUOTES, "UTF-8") ?> <?= htmlentities($defaultCurrency, ENT_QUOTES, "UTF-8") ?></span></strong>
            <?php if ($exchangeRateUpdated): ?>
                · <?= htmlentities(app_text("gold_exchange_rate_updated"), ENT_QUOTES, "UTF-8") ?> <?= htmlentities($exchangeRateUpdated, ENT_QUOTES, "UTF-8") ?>
            <?php endif; ?>
            · <a href="https://www.exchangerate-api.com" rel="noopener noreferrer" target="_blank">ExchangeRate-API</a>
            <?php if (isset($currencyRates["JOD"])): ?>
                · <a href="https://www.cbj.gov.jo/en/Pages/foreignexchangerates" rel="noopener noreferrer" target="_blank">Central Bank of Jordan</a>
            <?php endif; ?>
        </p>
        <?php if ($exchangeRates["stale"]): ?>
            <p class="alert alert-warning market-warning" role="status"><?= htmlentities(app_text("market_stale"), ENT_QUOTES, "UTF-8") ?></p>
        <?php endif; ?>
    <?php else: ?>
        <p class="empty-state" role="status"><?= htmlentities(app_text("gold_currency_rates_unavailable"), ENT_QUOTES, "UTF-8") ?></p>
    <?php endif; ?>
</section>

<script type="application/json" id="goldCurrencyRates"><?= $currencyRatesJson === false ? "{}" : $currencyRatesJson ?></script>

<section class="history-card market-card">
    <h2><?= htmlentities(app_text("gold_international_spot_title"), ENT_QUOTES, "UTF-8") ?></h2>
    <p class="market-provider-note"><?= htmlentities(app_text("gold_international_spot_note"), ENT_QUOTES, "UTF-8") ?></p>
    <?php if ($goldAvailable): ?>
        <div class="table-container">
            <table class="gold-market-table">
                <thead>
                    <tr>
                        <th><?= htmlentities(app_text("gold_price_karat"), ENT_QUOTES, "UTF-8") ?></th>
                        <th><?= htmlentities(app_text("gold_price_unit"), ENT_QUOTES, "UTF-8") ?></th>
                        <th><?= htmlentities(app_text("gold_price_value"), ENT_QUOTES, "UTF-8") ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($goldSpotRows as $row): ?>
                        <tr>
                            <td><?= $row["karat"] ?>K</td>
                            <td><?= htmlentities(app_text($row["unit_key"]), ENT_QUOTES, "UTF-8") ?></td>
                            <td>
                                <strong data-gold-price
                                        data-source-currency="USD"
                                        data-source-value="<?= $row["value"] === null ? "" : htmlentities((string) $row["value"], ENT_QUOTES, "UTF-8") ?>"
                                        data-unavailable-label="<?= htmlentities(app_text("market_value_unavailable"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities($formatDefaultPrice($row["value"], "USD"), ENT_QUOTES, "UTF-8") ?></strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($gold["updated_at"]): ?>
            <p class="market-updated"><?= htmlentities(app_text("gold_spot_updated"), ENT_QUOTES, "UTF-8") ?>: <?= htmlentities($gold["updated_at"], ENT_QUOTES, "UTF-8") ?></p>
        <?php endif; ?>
        <?php if ($gold["stale"]): ?>
            <p class="alert alert-warning market-warning" role="status"><?= htmlentities(app_text("market_stale"), ENT_QUOTES, "UTF-8") ?></p>
        <?php endif; ?>
    <?php else: ?>
        <p class="empty-state"><?= htmlentities(app_text("market_unavailable"), ENT_QUOTES, "UTF-8") ?></p>
    <?php endif; ?>
    <p class="market-attribution">
        <a href="https://xaus.com/api" rel="noopener noreferrer" target="_blank"><?= htmlentities(app_text("market_source_gold"), ENT_QUOTES, "UTF-8") ?></a>
    </p>
</section>

<section class="history-card market-card">
    <h2><?= htmlentities(app_text("gold_jordan_prices_title"), ENT_QUOTES, "UTF-8") ?></h2>
    <p class="market-provider-note"><?= htmlentities(app_text("gold_local_price_note"), ENT_QUOTES, "UTF-8") ?></p>
    <?php if ($goldLocal["available"]): ?>
        <p class="market-provider-note"><?= htmlentities(app_text($localSourceKey), ENT_QUOTES, "UTF-8") ?></p>
        <?php if ($goldLocal["source"] === "estimate"): ?>
            <p class="alert alert-warning market-warning" role="status"><?= htmlentities(app_text("gold_local_estimate_notice"), ENT_QUOTES, "UTF-8") ?></p>
        <?php endif; ?>
        <?php if ($goldLocal["stale"]): ?>
            <p class="alert alert-warning market-warning" role="status"><?= htmlentities(app_text("market_stale"), ENT_QUOTES, "UTF-8") ?></p>
        <?php endif; ?>
        <div class="table-container">
            <table class="gold-market-table">
                <thead>
                    <tr>
                        <th><?= htmlentities(app_text("gold_price_karat"), ENT_QUOTES, "UTF-8") ?></th>
                        <th><?= htmlentities(app_text("gold_local_sell_price"), ENT_QUOTES, "UTF-8") ?> / <?= htmlentities(app_text("gold_per_gram"), ENT_QUOTES, "UTF-8") ?> (<span data-gold-currency-code><?= htmlentities($defaultCurrency ?? "JOD", ENT_QUOTES, "UTF-8") ?></span>)</th>
                        <th><?= htmlentities(app_text("gold_local_buy_price"), ENT_QUOTES, "UTF-8") ?> / <?= htmlentities(app_text("gold_per_gram"), ENT_QUOTES, "UTF-8") ?> (<span data-gold-currency-code><?= htmlentities($defaultCurrency ?? "JOD", ENT_QUOTES, "UTF-8") ?></span>)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($goldLocalRows as $row): ?>
                        <tr>
                            <td><?= $row["karat"] ?>K</td>
                            <td>
                                <strong data-gold-price
                                        data-source-currency="JOD"
                                        data-source-value="<?= htmlentities((string) $row["sell_jod"], ENT_QUOTES, "UTF-8") ?>"
                                        data-unavailable-label="<?= htmlentities(app_text("market_value_unavailable"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities($formatDefaultPrice($row["sell_jod"], "JOD"), ENT_QUOTES, "UTF-8") ?></strong>
                            </td>
                            <td>
                                <strong data-gold-price
                                        data-source-currency="JOD"
                                        data-source-value="<?= htmlentities((string) $row["buy_jod"], ENT_QUOTES, "UTF-8") ?>"
                                        data-unavailable-label="<?= htmlentities(app_text("market_value_unavailable"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities($formatDefaultPrice($row["buy_jod"], "JOD"), ENT_QUOTES, "UTF-8") ?></strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($localUpdatedAt): ?>
            <p class="market-updated"><?= htmlentities(app_text("gold_local_updated"), ENT_QUOTES, "UTF-8") ?>: <?= htmlentities($localUpdatedAt, ENT_QUOTES, "UTF-8") ?></p>
        <?php endif; ?>
    <?php else: ?>
        <p class="empty-state"><?= htmlentities(app_text("gold_local_unavailable"), ENT_QUOTES, "UTF-8") ?></p>
    <?php endif; ?>
    <p class="market-attribution">
        <a href="https://goldpricejo.com" rel="noopener noreferrer" target="_blank"><?= htmlentities(app_text("gold_source_goldpricejo"), ENT_QUOTES, "UTF-8") ?></a>
    </p>
</section>

<section class="market-grid market-coin-grid">
    <div class="market-section-heading">
        <h2><?= htmlentities(app_text("gold_coins"), ENT_QUOTES, "UTF-8") ?></h2>
        <p><?= htmlentities(app_text("gold_coin_value_notice"), ENT_QUOTES, "UTF-8") ?></p>
    </div>
    <?php foreach ($goldCoins as $coin): ?>
        <?php
        $fineGoldWeight = $coin["weight_grams"] * $coin["fineness"];
        $referenceUsd = $goldAvailable ? $spotUsdPerGram24 * $fineGoldWeight : null;
        ?>
        <article class="history-card gold-coin-card">
            <h3><?= htmlentities(app_text($coin["name_key"]), ENT_QUOTES, "UTF-8") ?></h3>
            <dl class="market-spec-list">
                <div><dt><?= htmlentities(app_text("gold_coin_gross_weight"), ENT_QUOTES, "UTF-8") ?></dt><dd><?= htmlentities(number_format($coin["weight_grams"], 3), ENT_QUOTES, "UTF-8") ?> g</dd></div>
                <div><dt><?= htmlentities(app_text("gold_coin_purity"), ENT_QUOTES, "UTF-8") ?></dt><dd><?= htmlentities(rtrim(rtrim(number_format($coin["fineness"] * 100, 2), "0"), "."), ENT_QUOTES, "UTF-8") ?>%</dd></div>
                <div><dt><?= htmlentities(app_text("gold_coin_fine_weight"), ENT_QUOTES, "UTF-8") ?></dt><dd><?= htmlentities(number_format($fineGoldWeight, 3), ENT_QUOTES, "UTF-8") ?> g</dd></div>
            </dl>
            <p class="coin-reference-value">
                <span><?= htmlentities(app_text("gold_coin_calculated_value"), ENT_QUOTES, "UTF-8") ?></span>
                <strong data-gold-price
                        data-source-currency="USD"
                        data-source-value="<?= $referenceUsd === null ? "" : htmlentities((string) $referenceUsd, ENT_QUOTES, "UTF-8") ?>"
                        data-unavailable-label="<?= htmlentities(app_text("market_unavailable"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities($formatDefaultPrice($referenceUsd, "USD"), ENT_QUOTES, "UTF-8") ?></strong>
            </p>
            <p class="market-source-note">
                <a href="<?= htmlentities($coin["source_url"], ENT_QUOTES, "UTF-8") ?>" rel="noopener noreferrer" target="_blank"><?= htmlentities(app_text($coin["source_key"]), ENT_QUOTES, "UTF-8") ?></a>
            </p>
        </article>
    <?php endforeach; ?>
</section>

<?php if ($goldAvailable): ?>
    <section class="history-card market-calculator"
             id="goldCalculator"
             data-price-per-gram-usd="<?= htmlentities((string) $spotUsdPerGram24, ENT_QUOTES, "UTF-8") ?>"
             data-locale="<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>"
             data-unavailable-label="<?= htmlentities(app_text("market_value_unavailable"), ENT_QUOTES, "UTF-8") ?>">
        <h2><?= htmlentities(app_text("gold_calculator"), ENT_QUOTES, "UTF-8") ?></h2>
        <div class="market-calculator-fields">
            <label>
                <?= htmlentities(app_text("gold_weight_grams"), ENT_QUOTES, "UTF-8") ?>
                <input type="number" min="0" step="any" value="1" data-gold-weight>
            </label>
            <label>
                <?= htmlentities(app_text("gold_karat"), ENT_QUOTES, "UTF-8") ?>
                <select data-gold-karat>
                    <?php foreach ($goldKarats as $karat): ?>
                        <option value="<?= $karat ?>"><?= $karat ?>K</option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <p class="market-calculator-result">
            <span><?= htmlentities(app_text("gold_estimated_value"), ENT_QUOTES, "UTF-8") ?>:</span>
            <strong data-gold-value aria-live="polite"></strong>
        </p>
    </section>
<?php endif; ?>

<?php if ($canViewHistoricalCharts): ?>
<section class="history-card market-chart"
         id="goldHistoryChart"
         data-market-chart
         data-chart-kind="gold"
         data-locale="<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>"
         data-currency="<?= htmlentities($defaultCurrency ?? "USD", ENT_QUOTES, "UTF-8") ?>"
         data-chart-stale="<?= $gold["history_stale"] ? "true" : "false" ?>"
         data-chart-summary-format="<?= htmlentities(app_text("market_chart_summary"), ENT_QUOTES, "UTF-8") ?>"
         data-chart-tooltip-format="<?= htmlentities(app_text("market_chart_tooltip"), ENT_QUOTES, "UTF-8") ?>"
         data-gold-asset-label="<?= htmlentities(app_text("gold_chart_asset"), ENT_QUOTES, "UTF-8") ?>"
         data-rate-unavailable-message="<?= htmlentities(app_text("gold_exchange_rate_unavailable"), ENT_QUOTES, "UTF-8") ?>"
         data-no-data-message="<?= htmlentities(app_text("history_unavailable"), ENT_QUOTES, "UTF-8") ?>">
    <div class="market-chart-heading">
        <div>
            <h2><?= htmlentities(app_text("gold_history_chart"), ENT_QUOTES, "UTF-8") ?></h2>
            <p><?= htmlentities(app_text("market_chart_currency"), ENT_QUOTES, "UTF-8") ?>: <span data-gold-currency-code><?= htmlentities($defaultCurrency ?? "USD", ENT_QUOTES, "UTF-8") ?></span></p>
        </div>
        <div class="market-chart-controls">
            <label class="market-chart-period">
                <?= htmlentities(app_text("gold_chart_karat"), ENT_QUOTES, "UTF-8") ?>
                <select data-chart-karat>
                    <?php foreach ($goldKarats as $karat): ?>
                        <option value="<?= $karat ?>"><?= $karat ?>K</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="market-chart-period">
                <?= htmlentities(app_text("market_chart_period"), ENT_QUOTES, "UTF-8") ?>
                <select data-chart-period>
                    <option value="7" data-range-label="<?= htmlentities(app_text("market_range_7d"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities(app_text("market_range_7d"), ENT_QUOTES, "UTF-8") ?></option>
                    <option value="30" data-range-label="<?= htmlentities(app_text("market_range_30d"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities(app_text("market_range_30d"), ENT_QUOTES, "UTF-8") ?></option>
                    <option value="90" data-range-label="<?= htmlentities(app_text("market_range_90d"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities(app_text("market_range_90d"), ENT_QUOTES, "UTF-8") ?></option>
                    <option value="365" data-range-label="<?= htmlentities(app_text("market_range_1y"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities(app_text("market_range_1y"), ENT_QUOTES, "UTF-8") ?></option>
                </select>
            </label>
        </div>
    </div>
    <p class="market-chart-summary" data-chart-summary></p>
    <p class="alert alert-warning market-warning" data-chart-stale hidden><?= htmlentities(app_text("market_stale"), ENT_QUOTES, "UTF-8") ?></p>
    <p class="empty-state" data-chart-status hidden></p>
    <div class="market-chart-frame" data-chart-frame>
        <svg data-chart-svg viewBox="0 0 1000 360" role="img"></svg>
        <div class="market-chart-tooltip" data-chart-tooltip hidden></div>
    </div>
    <label class="market-chart-explorer">
        <?= htmlentities(app_text("market_chart_explore"), ENT_QUOTES, "UTF-8") ?>
        <input type="range" min="0" max="0" value="0" step="1" data-chart-point-slider disabled>
    </label>
    <p class="market-chart-selected" data-chart-selected aria-live="polite"></p>
    <p class="market-attribution">
        <a href="https://xaus.com/api" rel="noopener noreferrer" target="_blank"><?= htmlentities(app_text("market_source_gold"), ENT_QUOTES, "UTF-8") ?></a>
    </p>
</section>

<script type="application/json" id="goldHistoryData"><?= $historyJson === false ? "[]" : $historyJson ?></script>
<?php else: ?>
<section class="history-card market-chart-access" role="status">
    <h2><?= htmlentities(app_text("gold_history_chart"), ENT_QUOTES, "UTF-8") ?></h2>
    <p><?= htmlentities(app_text("historical_chart_subscription_required"), ENT_QUOTES, "UTF-8") ?></p>
    <a class="history-button" href="plans.php"><?= htmlentities(app_text("compare_plans"), ENT_QUOTES, "UTF-8") ?></a>
</section>
<?php endif; ?>
<p class="market-disclaimer"><?= htmlentities(app_text("market_disclaimer"), ENT_QUOTES, "UTF-8") ?></p>

<script src="assets/market.js"></script>
<?php include "includes/footer.php"; ?>
