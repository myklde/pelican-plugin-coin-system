<?php

namespace CoinSystem\Models\Concerns;

use RuntimeException;

trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function (): void {
            throw new RuntimeException('Append-only model cannot be updated: ' . static::class);
        });

        static::deleting(function (): void {
            throw new RuntimeException('Append-only model cannot be deleted: ' . static::class);
        });
    }
}
