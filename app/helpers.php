<?php

use App\Support\Money;

if (! function_exists('money')) {
    /** Format integer minor units for display, e.g. money(123450, 'INR') → ₹1,234.50 */
    function money(?int $minor, ?string $currency): string
    {
        return $minor === null || $currency === null ? '—' : Money::format($minor, $currency);
    }
}

if (! function_exists('money_input')) {
    /** Minor units → plain decimal for form inputs ("1234.50"). */
    function money_input(?int $minor, ?string $currency): string
    {
        return $minor === null || $currency === null ? '' : Money::toDecimal($minor, $currency);
    }
}
