<?php

namespace CoinSystem\Support;

use InvalidArgumentException;

final class Micros
{
    public const PER_COIN = 1_000_000;

    /** Maximum supported Coin precision: one micro-coin (6 decimal places). */
    public const MAX_DECIMALS = 6;

    public static function parse(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value * self::PER_COIN;
        }

        $raw = trim((string) $value);
        $negative = str_starts_with($raw, '-');
        $raw = ltrim($raw, '+-');

        if ($raw === '' || ! preg_match('/^\d+(?:[.,]\d{0,' . self::MAX_DECIMALS . '})?$/', $raw)) {
            throw new InvalidArgumentException('Invalid coin amount: ' . $value);
        }

        $raw = str_replace(',', '.', $raw);
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, self::MAX_DECIMALS), self::MAX_DECIMALS, '0');

        $micros = ((int) $whole * self::PER_COIN) + (int) $fraction;

        return $negative ? -$micros : $micros;
    }

    public static function format(int $micros, int $decimals = 2): string
    {
        $sign = $micros < 0 ? '-' : '';
        $abs = abs($micros);
        $whole = intdiv($abs, self::PER_COIN);
        $fraction = $abs % self::PER_COIN;

        if ($decimals <= 0) {
            return $sign . number_format($whole, 0, '.', ',');
        }

        $decimals = min($decimals, self::MAX_DECIMALS);
        $fraction = str_pad((string) $fraction, self::MAX_DECIMALS, '0', STR_PAD_LEFT);
        $fraction = substr($fraction, 0, $decimals);

        return $sign . number_format($whole, 0, '.', ',') . '.' . $fraction;
    }

    /**
     * Exact editable Coin value without grouping or trailing zeros.
     *
     * Used for form inputs so a value can round-trip through parse() without
     * ever passing through a floating-point number.
     */
    public static function toCoins(int $micros): string
    {
        $sign = $micros < 0 ? '-' : '';
        $abs = abs($micros);
        $whole = intdiv($abs, self::PER_COIN);
        $fraction = $abs % self::PER_COIN;

        if ($fraction === 0) {
            return $sign . (string) $whole;
        }

        $fraction = rtrim(
            str_pad((string) $fraction, self::MAX_DECIMALS, '0', STR_PAD_LEFT),
            '0'
        );

        return $sign . $whole . '.' . $fraction;
    }

    /**
     * Human-readable Coin value with grouping. Keeps at least $minDecimals
     * and at most $maxDecimals, trimming non-significant trailing zeros.
     *
     * This is display-only; stored values remain integer micro-coins.
     */
    public static function formatCoins(int $micros, int $minDecimals = 2, int $maxDecimals = self::MAX_DECIMALS): string
    {
        $sign = $micros < 0 ? '-' : '';
        $abs = abs($micros);
        $whole = intdiv($abs, self::PER_COIN);
        $fraction = $abs % self::PER_COIN;

        $minDecimals = max(0, min($minDecimals, self::MAX_DECIMALS));
        $maxDecimals = max($minDecimals, min($maxDecimals, self::MAX_DECIMALS));

        $digits = str_pad((string) $fraction, self::MAX_DECIMALS, '0', STR_PAD_LEFT);
        $significant = rtrim($digits, '0');
        $decimals = min($maxDecimals, max($minDecimals, strlen($significant)));
        $fraction = $decimals > 0 ? substr($digits, 0, $decimals) : '';

        return $sign . number_format($whole, 0, '.', ',') . ($decimals > 0 ? '.' . $fraction : '');
    }
}
