<?php
require_once "includes/auth.php";
require_login();
require_once "includes/i18n.php";
require_once "includes/currency_metadata.php";

$userId = (int) current_user()["id"];
$historyOwnerKey = "account:" . $userId;
$page_title = app_text("logs_title");
include "includes/header.php";
?>

<section class="hero">
    <h1><?= htmlentities(app_text("history_all"), ENT_QUOTES, "UTF-8") ?></h1>
    <p><?= htmlentities(app_text("logs_description"), ENT_QUOTES, "UTF-8") ?></p>
</section>

<section class="history-card" data-local-history
         data-currency-minor-units="<?= htmlentities(json_encode(currency_minor_units_map()), ENT_QUOTES, "UTF-8") ?>"
         data-history-owner-key="<?= htmlentities($historyOwnerKey, ENT_QUOTES, "UTF-8") ?>"
         data-locale="<?= htmlentities(app_locale(), ENT_QUOTES, "UTF-8") ?>"
         data-allow-delete="true"
         data-empty="<?= htmlentities(app_text("history_empty"), ENT_QUOTES, "UTF-8") ?>"
         data-delete-label="<?= htmlentities(app_text("history_delete"), ENT_QUOTES, "UTF-8") ?>"
         data-delete-confirm="<?= htmlentities(app_text("history_delete_confirm"), ENT_QUOTES, "UTF-8") ?>"
         data-clear-confirm="<?= htmlentities(app_text("history_clear_confirm"), ENT_QUOTES, "UTF-8") ?>"
         data-unsupported-message="<?= htmlentities(app_text("local_storage_unavailable"), ENT_QUOTES, "UTF-8") ?>">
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
</section>

<script src="assets/history.js"></script>
<?php include "includes/footer.php"; ?>
