<?php

namespace CoinSystem\Support;

final class UsageFormat
{
    private const BYTES_PER_MIB = 1_048_576;
    private const BYTES_PER_GIB = 1_073_741_824;

    public static function bytes(int $bytes, int $decimals = 1): string
    {
        $bytes = max(0, $bytes);

        if ($bytes >= self::BYTES_PER_GIB) {
            return number_format($bytes / self::BYTES_PER_GIB, $decimals, '.', ',') . ' GiB';
        }

        return number_format($bytes / self::BYTES_PER_MIB, $decimals, '.', ',') . ' MiB';
    }

    public static function cpuPercent(int $milliPercent): string
    {
        $milliPercent = max(0, $milliPercent);
        $whole = intdiv($milliPercent, 1000);
        $fraction = $milliPercent % 1000;

        if ($fraction === 0) {
            return (string) $whole;
        }

        return rtrim(rtrim($whole . '.' . str_pad((string) $fraction, 3, '0', STR_PAD_LEFT), '0'), '.');
    }

    public static function mibToBytes(int $mib): int
    {
        return max(0, $mib) * self::BYTES_PER_MIB;
    }

    public static function barPercent(int|float $used, int|float $limit): int
    {
        if ($limit <= 0) {
            return 0;
        }

        return (int) max(0, min(100, round(($used / $limit) * 100)));
    }

    public static function age(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . 's ago';
        }

        $minutes = intdiv($seconds, 60);

        return $minutes . 'm ago';
    }
}
