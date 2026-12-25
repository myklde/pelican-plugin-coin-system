<?php

namespace CoinSystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BonusGrant extends Model
{
    protected $table = 'coin_bonus_grants';

    protected $casts = [
        'amount_micros' => 'integer',
        'remaining_micros' => 'integer',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'expired_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
