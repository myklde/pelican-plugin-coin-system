<?php

namespace CoinSystem\Support;

final class TransactionLabels
{
    /** @return array<string, string> */
    public static function all(): array
    {
        return [
            'billing' => 'Server usage',
            'topup' => 'Top-up',
            'topup_reversal' => 'Top-up reversal',
            'transfer_in' => 'Transfer in',
            'transfer_out' => 'Transfer out',
            'signup' => 'Signup credit',
            'bonus_grant' => 'Bonus credit',
            'bonus_expire' => 'Bonus expiry',
            'admin_adjust' => 'Admin adjustment',
            'claim_settle' => 'Claim settled',
            'claim_writeoff' => 'Claim written off',
        ];
    }

    public static function label(?string $type): string
    {
        if ($type === null || $type === '') {
            return '-';
        }

        return self::all()[$type] ?? $type;
    }
}
