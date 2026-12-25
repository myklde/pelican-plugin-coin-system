<?php

namespace CoinSystem\Policies;

use App\Policies\DefaultAdminPolicies;

class LedgerTransactionPolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'coinLedgerTransaction';
}
