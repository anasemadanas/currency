<?php

/** ISO 4217 minor units maintained by SIX, the official ISO 4217 agency. */
const ISO_4217_MINOR_UNITS = [
    "USD" => 2,
    "EUR" => 2,
    "GBP" => 2,
    "JPY" => 0,
    "CAD" => 2,
    "JOD" => 3,
    // Additional ISO codes kept here so precision behavior is testable and reusable.
    "KWD" => 3,
    "BHD" => 3,
    "CLF" => 4,
    "XXX" => null,
];

/** Return the ISO 4217 minor-unit count, or null when unknown/undefined. */
function currency_minor_units($currencyCode)
{
    if (!is_string($currencyCode)) {
        return null;
    }
    return ISO_4217_MINOR_UNITS[strtoupper($currencyCode)] ?? null;
}

/** Distinguish an unknown code from a known ISO code without a minor unit. */
function currency_metadata($currencyCode)
{
    if (!is_string($currencyCode)) {
        return ["known" => false, "minor_units" => null];
    }
    $code = strtoupper($currencyCode);
    if (!array_key_exists($code, ISO_4217_MINOR_UNITS)) {
        return ["known" => false, "minor_units" => null];
    }
    return ["known" => true, "minor_units" => ISO_4217_MINOR_UNITS[$code]];
}

/** Data for a page to embed as JSON; no metadata request or JS mapping needed. */
function currency_minor_units_map()
{
    return ISO_4217_MINOR_UNITS;
}
