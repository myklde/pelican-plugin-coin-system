<?php

namespace CoinSystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopupRequest extends Model
{
    protected $table = 'coin_topup_requests';

    protected $casts = [
        'amount_eur_cents' => 'integer',
        'rate_micros_per_eur_cent' => 'integer',
        'coins_micros' => 'integer',
        'reviewed_at' => 'datetime',
        'quote_expires_at' => 'datetime',
        'paysafecard_code' => 'encrypted',
        'paysafecard_code_deleted_at' => 'datetime',
        'steam_code' => 'encrypted',
        'steam_code_deleted_at' => 'datetime',
        'discord_notified_at' => 'datetime',
        'discord_notification_attempts' => 'integer',
        'discord_message_attempts' => 'integer',
        'discord_message_updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
