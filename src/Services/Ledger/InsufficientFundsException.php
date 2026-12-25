<?php

namespace CoinSystem\Services\Ledger;

use RuntimeException;

class InsufficientFundsException extends RuntimeException
{
    public function __construct(
        public readonly int $availableMicros,
        public readonly int $requiredMicros,
    ) {
        parent::__construct(sprintf(
            'Insufficient funds: required %d micros, available %d micros.',
            $requiredMicros,
            $availableMicros
        ));
    }

    public function shortfallMicros(): int
    {
        return max(0, $this->requiredMicros - $this->availableMicros);
    }
}
