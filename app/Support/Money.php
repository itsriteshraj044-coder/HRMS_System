<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Decimal-safe money helpers. Amounts are integers in the currency's minor
 * unit; all arithmetic that needs fractions goes through bcmath with
 * round-half-up (away from zero) to a whole minor unit.
 */
final class Money
{
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const THREE_DECIMAL = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    private const SYMBOLS = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'INR' => '₹', 'JPY' => '¥', 'AUD' => 'A$', 'CAD' => 'C$', 'SGD' => 'S$', 'AED' => 'AED ', 'SAR' => 'SAR ', 'ZAR' => 'R', 'NGN' => '₦', 'KES' => 'KSh ', 'BRL' => 'R$', 'CHF' => 'CHF ', 'CNY' => 'CN¥', 'MYR' => 'RM', 'PHP' => '₱', 'IDR' => 'Rp ', 'BDT' => '৳', 'PKR' => 'Rs ', 'LKR' => 'Rs ', 'NPR' => 'Rs '];

    public static function decimals(string $currency): int
    {
        $currency = strtoupper($currency);

        return in_array($currency, self::ZERO_DECIMAL, true) ? 0 : (in_array($currency, self::THREE_DECIMAL, true) ? 3 : 2);
    }

    /** "1234.5" (major units) → 123450 (minor units). Rejects anything that isn't a plain decimal. */
    public static function toMinor(string|int $amount, string $currency): int
    {
        $amount = trim((string) $amount);
        if (! preg_match('/^-?\d{1,15}(\.\d+)?$/', $amount)) {
            throw new InvalidArgumentException("Invalid amount [{$amount}].");
        }
        $decimals = self::decimals($currency);

        return (int) self::roundHalfUp(bcmul($amount, bcpow('10', (string) $decimals), 8));
    }

    /** 123450 → "1234.50" */
    public static function toDecimal(int $minor, string $currency): string
    {
        $decimals = self::decimals($currency);

        return bcdiv((string) $minor, bcpow('10', (string) $decimals), $decimals);
    }

    public static function format(int $minor, string $currency): string
    {
        $currency = strtoupper($currency);
        $decimals = self::decimals($currency);
        $negative = $minor < 0;
        $number = number_format((float) self::toDecimal(abs($minor), $currency), $decimals);
        $symbol = self::SYMBOLS[$currency] ?? $currency.' ';

        return ($negative ? '-' : '').$symbol.$number;
    }

    /** round(amount × numerator ÷ denominator), half away from zero. */
    public static function ratio(int $amount, int|string $numerator, int|string $denominator): int
    {
        if ((string) $denominator === '0') {
            throw new InvalidArgumentException('Division by zero.');
        }

        return (int) self::roundHalfUp(bcdiv(bcmul((string) $amount, (string) $numerator, 0), (string) $denominator, 8));
    }

    /** Percentage expressed in basis points (1800 = 18 %). */
    public static function basisPoints(int $amount, int $bp): int
    {
        return self::ratio($amount, $bp, 10000);
    }

    private static function roundHalfUp(string $value): string
    {
        $half = str_starts_with($value, '-') ? '-0.5' : '0.5';

        return bcadd($value, $half, 0);
    }
}
