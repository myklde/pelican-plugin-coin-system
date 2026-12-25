<?php

namespace CoinSystem\Support;

use Carbon\CarbonInterface;
use CoinSystem\Models\BillingState;

final class Countdown
{
    /** @return array{seconds: int, text: string, deadline: CarbonInterface}|null */
    public static function deletion(?BillingState $state, bool $autoDeleteEnabled, ?CarbonInterface $now = null): ?array
    {
        if (! $autoDeleteEnabled || ! self::isEligible($state)) {
            return null;
        }

        $deadline = $state->scheduled_delete_at;
        $seconds = self::seconds($deadline, $now);
        $text = self::format($deadline, $now);

        if ($seconds === null || $text === null) {
            return null;
        }

        return ['seconds' => $seconds, 'text' => $text, 'deadline' => $deadline];
    }

    public static function isEligible(?BillingState $state): bool
    {
        return $state !== null
            && $state->status === 'payment_suspended'
            && $state->suspend_source === 'coin_payment'
            && $state->scheduled_delete_at !== null;
    }

    public static function seconds(?CarbonInterface $deadline, ?CarbonInterface $now = null): ?int
    {
        if ($deadline === null) {
            return null;
        }

        return max(0, $deadline->getTimestamp() - ($now ?? now('UTC'))->getTimestamp());
    }

    public static function format(?CarbonInterface $deadline, ?CarbonInterface $now = null): ?string
    {
        $seconds = self::seconds($deadline, $now);

        if ($seconds === null) {
            return null;
        }

        if ($seconds < 60) {
            return 'Less than 1 minute';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $parts = [];

        if ($days > 0) {
            $parts[] = $days . ' ' . ($days === 1 ? 'day' : 'days');
        }

        if ($hours > 0) {
            $parts[] = $hours . ' ' . ($hours === 1 ? 'hour' : 'hours');
        }

        if ($minutes > 0) {
            $parts[] = $minutes . ' ' . ($minutes === 1 ? 'minute' : 'minutes');
        }

        return $parts === [] ? 'Less than 1 minute' : implode(', ', $parts);
    }
}
