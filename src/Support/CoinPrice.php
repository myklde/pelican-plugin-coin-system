<?php

namespace CoinSystem\Support;

use InvalidArgumentException;

/**
 * Fixed-point Coin price handling for tariff rates.
 *
 * Prices are stored as integer pico-coins (1e-12 coin). The admin interface
 * accepts at most 10 decimal places, so every accepted value is an exact
 * multiple of 100 pico-coins.
 */
final class CoinPrice
{
    public const PICO_PER_COIN = 1_000_000_000_000;
    public const PICO_PER_MICRO = 1_000_000;

    /** Maximum user-facing Coin price precision. */
    public const MAX_DECIMALS = 10;

    /**
     * Parse a Coin price string into exact integer pico-coins.
     *
     * String math only: no float conversion and no rounding.
     */
    public static function parse(string|int|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value * self::PICO_PER_COIN;
        }

        $raw = trim((string) $value);
        $negative = str_starts_with($raw, '-');
        $raw = ltrim($raw, '+-');

        if ($raw === '' || ! preg_match('/^\d+(?:[.,]\d{0,' . self::MAX_DECIMALS . '})?$/', $raw)) {
            throw new InvalidArgumentException('Invalid coin price: ' . $value);
        }

        $raw = str_replace(',', '.', $raw);
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, self::MAX_DECIMALS), 12, '0', STR_PAD_RIGHT);

        $pico = bcadd(bcmul($whole, (string) self::PICO_PER_COIN, 0), $fraction, 0);

        if (bccomp($pico, (string) PHP_INT_MAX, 0) > 0) {
            throw new InvalidArgumentException('Coin price is too large: ' . $value);
        }

        $pico = (int) $pico;

        return $negative ? -$pico : $pico;
    }

    public static function fromMicros(int $micros): int
    {
        return $micros * self::PICO_PER_MICRO;
    }

    /**
     * Legacy micro-coin value for backward-compatible columns.
     * Sub-micro precision is intentionally kept in the pico column.
     */
    public static function toMicros(int $pico): int
    {
        return intdiv($pico, self::PICO_PER_MICRO);
    }

    /**
     * Exact editable Coin value without grouping or trailing zeros.
     */
    public static function toCoins(int $pico): string
    {
        $sign = $pico < 0 ? '-' : '';
        $abs = abs($pico);
        $whole = intdiv($abs, self::PICO_PER_COIN);
        $fraction = $abs % self::PICO_PER_COIN;

        if ($fraction === 0) {
            return $sign . (string) $whole;
        }

        $fraction = rtrim(
            str_pad((string) $fraction, 12, '0', STR_PAD_LEFT),
            '0'
        );

        return $sign . $whole . '.' . $fraction;
    }

    /**
     * Human-readable Coin price with grouping.
     *
     * Keeps at least $minDecimals and at most $maxDecimals, trimming
     * non-significant trailing zeros.
     */
    public static function formatCoins(int $pico, int $minDecimals = 2, int $maxDecimals = self::MAX_DECIMALS): string
    {
        $sign = $pico < 0 ? '-' : '';
        $abs = abs($pico);
        $whole = intdiv($abs, self::PICO_PER_COIN);
        $fraction = $abs % self::PICO_PER_COIN;

        $minDecimals = max(0, min($minDecimals, self::MAX_DECIMALS));
        $maxDecimals = max($minDecimals, min($maxDecimals, self::MAX_DECIMALS));

        $digits = str_pad((string) $fraction, 12, '0', STR_PAD_LEFT);
        $significant = rtrim($digits, '0');
        $decimals = min($maxDecimals, max($minDecimals, strlen($significant)));
        $fraction = $decimals > 0 ? substr($digits, 0, $decimals) : '';

        return $sign . number_format($whole, 0, '.', ',') . ($decimals > 0 ? '.' . $fraction : '');
    }
}
