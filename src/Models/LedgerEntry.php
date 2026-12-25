<?php

namespace CoinSystem\Models;

use CoinSystem\Models\Concerns\AppendOnly;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends Model
{
    use AppendOnly;

    protected $table = 'coin_ledger_entries';

    public $timestamps = false;

    protected $casts = [
        'amount_micros' => 'integer',
        'balance_after_micros' => 'integer',
        'created_at' => 'datetime',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'tx_id');
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(BonusGrant::class, 'bonus_grant_id');
    }
}
