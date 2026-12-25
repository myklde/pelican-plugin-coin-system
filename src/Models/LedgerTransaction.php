<?php

namespace CoinSystem\Models;

use CoinSystem\Models\Concerns\AppendOnly;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerTransaction extends Model
{
    use AppendOnly;

    protected $table = 'coin_ledger_tx';

    public $timestamps = false;

    protected $casts = [
        'amount_micros' => 'integer',
        'regular_delta' => 'integer',
        'bonus_delta' => 'integer',
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'tx_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
