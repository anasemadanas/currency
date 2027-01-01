<?php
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

$market = market_crypto_market_list();
$cryptoCoins = $market["coins"];
$cryptoCoinsJson = json_encode(
    $cryptoCoins,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
$firstPageCoins = array_slice($cryptoCoins, 0, 20);
$page_title = app_text("crypto_page_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("crypto_page_title"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("crypto_page_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="history-card market-card">
    <div class="market-chart-heading">
        <h2><?= htmlentities(app_text("crypto_prices"), ENT_QUOTES, "UTF-8") ?></h2>
        <p><?= htmlentities(app_text("market_chart_currency"), ENT_QUOTES, "UTF-8") ?>: USD</p>
    </div>
    <?php if ($market["stale"] && $market["available"]): ?>
        <p class="alert alert-warning market-warning" role="status"><?= htmlentities(app_text("market_stale"), ENT_QUOTES, "UTF-8") ?></p>
    <?php endif; ?>
    <?php if ($market["available"]): ?>
        <p class="market-provider-note"><?= htmlentities(app_text("crypto_market_list_note"), ENT_QUOTES, "UTF-8") ?></p>
        <div class="crypto-market-controls" id="cryptoMarketControls"
             data-unavailable-label="<?= htmlentities(app_text("market_value_unavailable"), ENT_QUOTES, "UTF-8") ?>">
            <label>
                <?= htmlentities(app_text("crypto_search"), ENT_QUOTES, "UTF-8") ?>
                <input type="search" id="cryptoSearch" autocomplete="off" placeholder="<?= htmlentities(app_text("crypto_search_placeholder"), ENT_QUOTES, "UTF-8") ?>">
            </label>
            <label>
                <?= htmlentities(app_text("crypto_sort"), ENT_QUOTES, "UTF-8") ?>
                <select id="cryptoSort">
                    <option value="market-cap"><?= htmlentities(app_text("crypto_sort_market_cap"), ENT_QUOTES, "UTF-8") ?></option>
                    <option value="price-desc"><?= htmlentities(app_text("crypto_sort_price_desc"), ENT_QUOTES, "UTF-8") ?></option>
                    <option value="price-asc"><?= htmlentities(app_text("crypto_sort_price_asc"), ENT_QUOTES, "UTF-8") ?></option>
                    <option value="change-desc"><?= htmlentities(app_text("crypto_sort_change_desc"), ENT_QUOTES, "UTF-8") ?></option>
                    <option value="change-asc"><?= htmlentities(app_text("crypto_sort_change_asc"), ENT_QUOTES, "UTF-8") ?></option>
                </select>
            </label>
        </div>
        <p class="market-results-summary" id="cryptoResultsSummary"
           data-showing-format="<?= htmlentities(app_text("crypto_showing_results"), ENT_QUOTES, "UTF-8") ?>"
           data-page-format="<?= htmlentities(app_text("crypto_page_status"), ENT_QUOTES, "UTF-8") ?>"></p>
        <p class="empty-state" id="cryptoSearchEmpty" hidden><?= htmlentities(app_text("crypto_no_search_results"), ENT_QUOTES, "UTF-8") ?></p>
        <div class="table-container">
            <table class="crypto-market-table" id="cryptoMarketTable">
                <thead>
                    <tr>
                        <th><?= htmlentities(app_text("crypto_name"), ENT_QUOTES, "UTF-8") ?></th>
                        <th><?= htmlentities(app_text("crypto_symbol"), ENT_QUOTES, "UTF-8") ?></th>
                        <th><?= htmlentities(app_text("crypto_current_price"), ENT_QUOTES, "UTF-8") ?></th>
                        <th><?= htmlentities(app_text("crypto_change_24h"), ENT_QUOTES, "UTF-8") ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($firstPageCoins as $coin): ?>
                        <?php $change = $coin["change_24h"]; ?>
                        <tr>
                            <td><?= htmlentities($coin["name"], ENT_QUOTES, "UTF-8") ?></td>
                            <td><?= htmlentities($coin["symbol"], ENT_QUOTES, "UTF-8") ?></td>
                            <td><?= htmlentities(market_format_usd($coin["price"]), ENT_QUOTES, "UTF-8") ?></td>
                            <td<?= $change === null ? "" : ($change >= 0 ? ' class="positive-change"' : ' class="negative-change"') ?>>
                                <?= $change === null ? htmlentities(app_text("market_value_unavailable"), ENT_QUOTES, "UTF-8") : htmlentities(number_format($change, 2), ENT_QUOTES, "UTF-8") . "%" ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <nav class="market-pagination" id="cryptoPagination" aria-label="<?= htmlentities(app_text("crypto_pagination"), ENT_QUOTES, "UTF-8") ?>">
            <button type="button" class="history-button" id="cryptoPrevious" disabled><?= htmlentities(app_text("previous_page"), ENT_QUOTES, "UTF-8") ?></button>
            <span id="cryptoPageStatus" aria-live="polite"></span>
            <button type="button" class="history-button" id="cryptoNext"><?= htmlentities(app_text("next_page"), ENT_QUOTES, "UTF-8") ?></button>
        </nav>
    <?php else: ?>
        <p class="empty-state"><?= htmlentities(app_text("market_unavailable"), ENT_QUOTES, "UTF-8") ?></p>
    <?php endif; ?>
    <p class="market-attribution">
        <a href="https://www.coingecko.com/en/api" rel="noopener noreferrer" target="_blank"><?= htmlentities(app_text("market_source_crypto"), ENT_QUOTES, "UTF-8") ?></a>
    </p>
</section>

<?php if ($market["available"]): ?>
    <section class="history-card market-calculator" id="cryptoCalculator" data-locale="<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>">
        <h2><?= htmlentities(app_text("crypto_calculator"), ENT_QUOTES, "UTF-8") ?></h2>
        <div class="market-calculator-fields">
            <label>
                <?= htmlentities(app_text("crypto_coin"), ENT_QUOTES, "UTF-8") ?>
                <select data-crypto-symbol>
                    <?php foreach ($cryptoCoins as $coin): ?>
                        <option value="<?= htmlentities($coin["id"], ENT_QUOTES, "UTF-8") ?>"
                                data-price="<?= htmlentities((string) $coin["price"], ENT_QUOTES, "UTF-8") ?>">
                            <?= htmlentities($coin["name"] . " (" . $coin["symbol"] . ")", ENT_QUOTES, "UTF-8") ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <?= htmlentities(app_text("crypto_quantity"), ENT_QUOTES, "UTF-8") ?>
                <input type="number" min="0" step="any" value="1" data-crypto-quantity>
            </label>
        </div>
        <p class="market-calculator-result">
            <span><?= htmlentities(app_text("crypto_estimated_value"), ENT_QUOTES, "UTF-8") ?>:</span>
            <strong data-crypto-value aria-live="polite"></strong>
        </p>
    </section>

    <?php if ($canViewHistoricalCharts): ?>
    <section class="history-card market-chart"
             id="cryptoHistoryChart"
             data-market-chart
             data-chart-kind="crypto"
             data-locale="<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>"
             data-currency="USD"
             data-history-url="market-history.php?lang=<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>"
             data-chart-summary-format="<?= htmlentities(app_text("market_chart_summary"), ENT_QUOTES, "UTF-8") ?>"
             data-chart-tooltip-format="<?= htmlentities(app_text("market_chart_tooltip"), ENT_QUOTES, "UTF-8") ?>"
             data-no-data-message="<?= htmlentities(app_text("history_unavailable"), ENT_QUOTES, "UTF-8") ?>"
             data-request-error="<?= htmlentities(app_text("market_chart_request_error"), ENT_QUOTES, "UTF-8") ?>"
             data-loading-message="<?= htmlentities(app_text("market_chart_loading"), ENT_QUOTES, "UTF-8") ?>"
             data-select-coin-message="<?= htmlentities(app_text("market_chart_select_coin"), ENT_QUOTES, "UTF-8") ?>">
        <div class="market-chart-heading">
            <div>
                <h2><?= htmlentities(app_text("crypto_history_chart"), ENT_QUOTES, "UTF-8") ?></h2>
                <p><?= htmlentities(app_text("market_chart_currency"), ENT_QUOTES, "UTF-8") ?>: USD</p>
            </div>
            <div class="market-chart-controls">
                <label class="market-chart-period">
                    <?= htmlentities(app_text("crypto_coin"), ENT_QUOTES, "UTF-8") ?>
                    <select data-chart-coin>
                        <?php foreach ($cryptoCoins as $coin): ?>
                            <option value="<?= htmlentities($coin["id"], ENT_QUOTES, "UTF-8") ?>"><?= htmlentities($coin["name"] . " (" . $coin["symbol"] . ")", ENT_QUOTES, "UTF-8") ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="market-chart-period">
                    <?= htmlentities(app_text("market_chart_period"), ENT_QUOTES, "UTF-8") ?>
                    <select data-chart-period>
                        <option value="1" data-range-label="<?= htmlentities(app_text("market_range_24h"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities(app_text("market_range_24h"), ENT_QUOTES, "UTF-8") ?></option>
                        <option value="7" data-range-label="<?= htmlentities(app_text("market_range_7d"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities(app_text("market_range_7d"), ENT_QUOTES, "UTF-8") ?></option>
                        <option value="30" data-range-label="<?= htmlentities(app_text("market_range_30d"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities(app_text("market_range_30d"), ENT_QUOTES, "UTF-8") ?></option>
                        <option value="90" data-range-label="<?= htmlentities(app_text("market_range_90d"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities(app_text("market_range_90d"), ENT_QUOTES, "UTF-8") ?></option>
                        <option value="365" data-range-label="<?= htmlentities(app_text("market_range_1y"), ENT_QUOTES, "UTF-8") ?>"><?= htmlentities(app_text("market_range_1y"), ENT_QUOTES, "UTF-8") ?></option>
                    </select>
                </label>
                <button type="button" class="history-button" data-chart-load><?= htmlentities(app_text("market_load_chart"), ENT_QUOTES, "UTF-8") ?></button>
            </div>
        </div>
        <p class="market-chart-summary" data-chart-summary><?= htmlentities(app_text("market_chart_select_coin"), ENT_QUOTES, "UTF-8") ?></p>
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
            <a href="https://www.coingecko.com/en/api" rel="noopener noreferrer" target="_blank"><?= htmlentities(app_text("market_source_crypto"), ENT_QUOTES, "UTF-8") ?></a>
        </p>
    </section>
    <?php endif; ?>
<?php endif; ?>

<?php if (!$canViewHistoricalCharts): ?>
    <section class="history-card market-chart-access" role="status">
        <h2><?= htmlentities(app_text("crypto_history_chart"), ENT_QUOTES, "UTF-8") ?></h2>
        <p><?= htmlentities(app_text("historical_chart_subscription_required"), ENT_QUOTES, "UTF-8") ?></p>
        <a class="history-button" href="plans.php"><?= htmlentities(app_text("compare_plans"), ENT_QUOTES, "UTF-8") ?></a>
    </section>
<?php endif; ?>

<?php if ($market["available"] && $cryptoCoinsJson !== false): ?>
    <script type="application/json" id="cryptoMarketData"><?= $cryptoCoinsJson ?></script>
<?php endif; ?>
    <?php if ($market["available"]): ?>
        <p class="market-provider-note"><?= htmlentities(app_text("crypto_api_limit_notice"), ENT_QUOTES, "UTF-8") ?></p>
    <?php endif; ?>
<p class="market-disclaimer"><?= htmlentities(app_text("market_disclaimer"), ENT_QUOTES, "UTF-8") ?></p>

<script src="assets/market.js"></script>
<?php include "includes/footer.php"; ?>
