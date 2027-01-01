<?php
require_once __DIR__ . "/rates.php";
require_once __DIR__ . "/currency_metadata.php";

const MAX_CONVERSION_AMOUNT = 1000000000;

function conversion_error($code, $message, $status)
{
    return ["ok" => false, "status" => $status, "error" => ["code" => $code, "message" => $message]];
}

/** Calculate against a validated quote; split out for deterministic offline tests. */
function calculate_conversion_with_quote($amountInput, $fromInput, $toInput, $quote)
{
    if (!is_string($amountInput) || !is_string($fromInput) || !is_string($toInput)) {
        return conversion_error("invalid_input", "Please enter an amount and choose currencies from the list.", 422);
    }
    $amountInput = trim($amountInput);
    $from = strtoupper(trim($fromInput));
    $to = strtoupper(trim($toInput));
    if ($amountInput === "" || strlen($amountInput) > 32 || !is_numeric($amountInput) || !is_finite((float) $amountInput)) {
        return conversion_error("invalid_amount", "Please enter a valid amount greater than zero.", 422);
    }
    $amount = (float) $amountInput;
    if ($amount <= 0) {
        return conversion_error("invalid_amount", "Please enter an amount greater than zero.", 422);
    }
    if ($amount > MAX_CONVERSION_AMOUNT) {
        return conversion_error("amount_too_large", "Please enter an amount up to " . number_format(MAX_CONVERSION_AMOUNT) . ".", 422);
    }
    if (!isset(CURRENCIES[$from], CURRENCIES[$to]) || currency_minor_units($to) === null) {
        return conversion_error("unsupported_currency", "Please choose currencies from the list.", 422);
    }
    if ($from === $to) {
        return ["ok" => true, "status" => 200, "result" => [
            "amount" => $amount, "from" => $from, "to" => $to,
            "converted" => round($amount, currency_minor_units($to), PHP_ROUND_HALF_UP),
            "rate" => 1.0, "updated_at" => null, "stale" => false,
        ]];
    }
    if (!is_array($quote) || !is_numeric($quote["rate"] ?? null)
        || !is_finite((float) $quote["rate"]) || (float) $quote["rate"] <= 0) {
        return conversion_error("invalid_rate", "The exchange-rate service returned an invalid rate.", 503);
    }
    $rate = (float) $quote["rate"];
    $product = $amount * $rate;
    if (!is_finite($product) || $product < 0) {
        return conversion_error("invalid_rate", "The exchange-rate service returned an invalid rate.", 503);
    }
    $converted = round($product, currency_minor_units($to), PHP_ROUND_HALF_UP);
    if (!is_finite($converted)) {
        return conversion_error("invalid_rate", "The exchange-rate service returned an invalid rate.", 503);
    }
    return ["ok" => true, "status" => 200, "result" => [
        "amount" => $amount, "from" => $from, "to" => $to, "converted" => $converted,
        "rate" => $rate, "updated_at" => $quote["updated_at"] ?? null, "stale" => (bool) ($quote["stale"] ?? false),
    ]];
}

/** Validate inputs, obtain a rate, and calculate a result without persisting conversion details. */
function perform_currency_conversion($amountInput, $fromInput, $toInput)
{
    if (is_string($fromInput) && is_string($toInput) && strtoupper(trim($fromInput)) === strtoupper(trim($toInput)))
        return calculate_conversion_with_quote($amountInput, $fromInput, $toInput, null);
    if (!is_string($fromInput) || !is_string($toInput)) return calculate_conversion_with_quote($amountInput, $fromInput, $toInput, null);
    $from = strtoupper(trim($fromInput));
    $to = strtoupper(trim($toInput));
    $quote = get_rate_quote($from, $to);
    if ($quote["rate"] === null) {
        $messages = [
            "timeout" => ["rate_timeout", "The exchange-rate service took too long to respond. Please try again shortly."],
            "connection" => ["rate_unavailable", "The exchange-rate service cannot be reached right now. Please try again shortly."],
            "invalid_response" => ["invalid_rate_response", "The exchange-rate service returned an invalid response. Please try again shortly."],
            "unsupported" => ["unsupported_currency", "That currency is not currently supported by the exchange-rate service."],
            "stale" => ["stale_rate", "The exchange-rate service is unavailable and the saved rate is too old to use safely."],
        ];
        [$code, $message] = $messages[$quote["error"]] ?? ["rate_unavailable", "Exchange rates are unavailable right now. Please try again shortly."];
        return conversion_error($code, $message, 503);
    }

    return calculate_conversion_with_quote($amountInput, $from, $to, $quote);
}
