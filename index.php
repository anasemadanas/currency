<?php
require_once "config.php";
require_once "includes/currency_metadata.php";
require_once "includes/auth.php";
require_once "includes/i18n.php";

$user = current_user();
$userId = $user ? (int) $user["id"] : null;
$historyOwnerKey = $userId === null ? "guest" : "account:" . $userId;
$preferredCurrency = null;
if ($userId !== null) {
    require_once "includes/db.php";
    require_once "includes/users.php";
    $preferredCurrency = get_preferred_currency($conn, $userId);
}
$defaultTo = is_string($preferredCurrency) && isset(CURRENCIES[$preferredCurrency]) ? $preferredCurrency : "EUR";
$defaultFrom = $defaultTo === "USD" ? "EUR" : "USD";
$flash = $_SESSION["converter_flash"] ?? [];
unset($_SESSION["converter_flash"]);
$flashOwnerKey = is_string($flash["history_owner_key"] ?? null) ? $flash["history_owner_key"] : null;

$amount = is_string($flash["amount"] ?? null) ? $flash["amount"] : "100";
$from = is_string($flash["from"] ?? null) && isset(CURRENCIES[$flash["from"]]) ? $flash["from"] : $defaultFrom;
$to = is_string($flash["to"] ?? null) && isset(CURRENCIES[$flash["to"]]) ? $flash["to"] : $defaultTo;
$error = is_string($flash["error"] ?? null) ? $flash["error"] : "";
$result = $flashOwnerKey === $historyOwnerKey && is_array($flash["result"] ?? null)
    ? $flash["result"]
    : null;
// Renders one currency <select> with its flag; flags travel in data-flag for script.js.
function currency_select($id, $name, $selected)
{
    $flag = CURRENCIES[$selected][1] ?? CURRENCIES[array_key_first(CURRENCIES)][1];
    echo '<div class="select-wrapper">';
    echo '<span class="currency-flag" id="' . $id . 'Flag">' . htmlentities($flag) . '</span>';
    echo '<select id="' . $id . '" name="' . $name . '" data-flag-target="' . $id . 'Flag">';
    foreach (CURRENCIES as $code => [$label, $code_flag]) {
        $attr = $code === $selected ? " selected" : "";
        echo '<option value="' . htmlentities($code) . '" data-flag="' . htmlentities($code_flag) . '"' . $attr . '>'
            . htmlentities($code . " - " . app_currency_name($code, $label), ENT_QUOTES, "UTF-8") . '</option>';
    }
    echo '</select></div>';
}

$page_title = app_text("converter_page_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("converter_title"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("converter_description"), ENT_QUOTES, "UTF-8") ?>
        <?php if (!$user): ?> <?= htmlentities(app_text("guest_history_notice"), ENT_QUOTES, "UTF-8") ?><?php endif; ?></p>
</section>

<section class="converter-card">
    <div class="alert alert-error" id="converterMessage" role="alert"<?= $error === "" ? " hidden" : "" ?>><?= htmlentities($error, ENT_QUOTES, "UTF-8") ?></div>

    <form method="post" action="convert.php" class="converter-inputs" id="converterForm"
          data-history-owner-key="<?= htmlentities($historyOwnerKey, ENT_QUOTES, "UTF-8") ?>"
          data-locale="<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>"
          data-rate-label="<?= htmlentities(app_text("exchange_rate"), ENT_QUOTES, "UTF-8") ?>"
          data-time-unavailable="<?= htmlentities(app_text("updated_time_unavailable"), ENT_QUOTES, "UTF-8") ?>"
          data-request-error="<?= htmlentities(app_text("conversion_request_failed"), ENT_QUOTES, "UTF-8") ?>"
          data-response-error="<?= htmlentities(app_text("conversion_response_failed"), ENT_QUOTES, "UTF-8") ?>"
          data-loading-text="<?= htmlentities(app_text("loading_rates"), ENT_QUOTES, "UTF-8") ?>"
          data-currency-minor-units="<?= htmlentities(json_encode(currency_minor_units_map()), ENT_QUOTES, "UTF-8") ?>"
          >
        <?= csrf_field() ?>

        <div class="input-group amount-group">
            <label for="amount"><?= htmlentities(app_text("amount"), ENT_QUOTES, "UTF-8") ?></label>
            <input type="number" id="amount" name="amount" value="<?= htmlentities($amount) ?>"
                   min="<?= currency_minor_units($from) === 0 ? "1" : "0.01" ?>" step="<?= currency_minor_units($from) === 0 ? "1" : "0." . str_repeat("0", currency_minor_units($from) - 1) . "1" ?>" placeholder="<?= htmlentities(app_text("amount_placeholder"), ENT_QUOTES, "UTF-8") ?>" required>
        </div>

        <div class="input-group currency-group">
            <label for="fromCurrency"><?= htmlentities(app_text("from"), ENT_QUOTES, "UTF-8") ?></label>
            <?php currency_select("fromCurrency", "from", $from); ?>
        </div>

        <button class="swap-button" id="swapButton" title="<?= htmlentities(app_text("swap"), ENT_QUOTES, "UTF-8") ?>" type="button">⇄</button>

        <div class="input-group currency-group">
            <label for="toCurrency"><?= htmlentities(app_text("to"), ENT_QUOTES, "UTF-8") ?></label>
            <?php currency_select("toCurrency", "to", $to); ?>
        </div>

        <button class="convert-button" type="submit"><span>⇄</span> <?= htmlentities(app_text("convert"), ENT_QUOTES, "UTF-8") ?></button>
    </form>

    <div class="result-box" id="conversionResult" aria-live="polite"<?= $result ? "" : " hidden" ?>
         <?php if ($result): ?>
         data-save-conversion
         data-history-owner-key="<?= htmlentities($historyOwnerKey, ENT_QUOTES, "UTF-8") ?>"
         data-amount="<?= htmlentities((string) $result["amount"], ENT_QUOTES, "UTF-8") ?>"
         data-from="<?= htmlentities($result["from"], ENT_QUOTES, "UTF-8") ?>"
         data-to="<?= htmlentities($result["to"], ENT_QUOTES, "UTF-8") ?>"
         data-rate="<?= htmlentities((string) $result["rate"], ENT_QUOTES, "UTF-8") ?>"
         data-converted="<?= htmlentities((string) $result["converted"], ENT_QUOTES, "UTF-8") ?>"
         <?php endif; ?>>
        <div class="result-label"><?= htmlentities(app_text("conversion_result"), ENT_QUOTES, "UTF-8") ?></div>
        <div class="result-main">
            <span id="resultOriginal"><?php if ($result): ?><?= htmlentities(number_format($result["amount"], 2) . " " . $result["from"]) ?><?php endif; ?></span>
            <span class="equals">=</span>
            <span class="converted-result" id="resultConverted"><?php if ($result): ?><?= htmlentities(number_format($result["converted"], 2) . " " . $result["to"]) ?><?php endif; ?></span>
        </div>
        <div class="result-details">
            <span id="resultRate"><?php if ($result): ?><?= htmlentities(app_text("exchange_rate") . ": 1 " . $result["from"] . " = " . number_format($result["rate"], 4) . " " . $result["to"]) ?><?php endif; ?></span>
            <span id="resultUpdated"><?php if ($result): ?>◷ <?= $result["updated_at"] === null ? htmlentities(app_text("updated_time_unavailable"), ENT_QUOTES, "UTF-8") : htmlentities(date("M j, Y g:i A T", $result["updated_at"])) ?><?php endif; ?></span>
        </div>
        <div class="alert alert-warning stale-rate" id="staleRateMessage" role="status"<?= !($result["stale"] ?? false) ? " hidden" : "" ?>><?= htmlentities(app_text("stale_rate_warning"), ENT_QUOTES, "UTF-8") ?></div>
        <div class="alert alert-warning stale-rate" data-history-save-warning hidden><?= htmlentities(app_text("history_save_failed"), ENT_QUOTES, "UTF-8") ?></div>
    </div>
</section>

<section class="history-card" data-local-history
         data-currency-minor-units="<?= htmlentities(json_encode(currency_minor_units_map()), ENT_QUOTES, "UTF-8") ?>"
         data-history-owner-key="<?= htmlentities($historyOwnerKey, ENT_QUOTES, "UTF-8") ?>"
         data-locale="<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>"
         data-limit="5"
         data-allow-delete="true"
         data-empty="<?= htmlentities(app_text("history_empty"), ENT_QUOTES, "UTF-8") ?>"
         data-delete-label="<?= htmlentities(app_text("history_delete"), ENT_QUOTES, "UTF-8") ?>"
         data-delete-confirm="<?= htmlentities(app_text("history_delete_confirm"), ENT_QUOTES, "UTF-8") ?>"
         data-clear-confirm="<?= htmlentities(app_text($user ? "history_clear_confirm" : "history_clear_guest_confirm"), ENT_QUOTES, "UTF-8") ?>"
         data-unsupported-message="<?= htmlentities(app_text("local_storage_unavailable"), ENT_QUOTES, "UTF-8") ?>">
    <div class="history-header">
        <h2><?= htmlentities(app_text("history_saved"), ENT_QUOTES, "UTF-8") ?></h2>
        <button type="button" class="history-button" data-history-clear><?= htmlentities(app_text("history_clear"), ENT_QUOTES, "UTF-8") ?></button>
    </div>
    <p class="history-device-note"><?= htmlentities(app_text("history_device_notice"), ENT_QUOTES, "UTF-8") ?></p>
    <?php if ($user): ?>
        <a class="history-button" href="logs.php" data-history-more hidden><?= htmlentities(app_text("history_link_all"), ENT_QUOTES, "UTF-8") ?> <span>›</span></a>
    <?php endif; ?>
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
</section>
<noscript><p class="alert alert-warning"><?= htmlentities(app_text("history_requires_javascript"), ENT_QUOTES, "UTF-8") ?></p></noscript>

<script src="assets/script.js"></script>
<script src="assets/history.js"></script>

<?php include "includes/footer.php"; ?>
