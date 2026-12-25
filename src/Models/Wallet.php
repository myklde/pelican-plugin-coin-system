<?php

namespace CoinSystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    protected $table = 'coin_wallets';

    // Balances are only written by LedgerService via forceFill/guarded updates.
    protected $guarded = ['id', 'regular_micros', 'bonus_micros', 'version', 'created_at', 'updated_at'];

    protected $casts = [
        'regular_micros' => 'integer',
        'bonus_micros' => 'integer',
        'frozen_at' => 'datetime',
        'transfers_blocked_at' => 'datetime',
        'topups_blocked_at' => 'datetime',
        'billing_blocked_at' => 'datetime',
        'last_activity_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'wallet_id');
    }

    public function isFrozen(): bool
    {
        return $this->frozen_at !== null;
    }

    public function transfersBlocked(): bool
    {
        return $this->transfers_blocked_at !== null;
    }
}
