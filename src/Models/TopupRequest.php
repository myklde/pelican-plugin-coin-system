<?php

namespace CoinSystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopupRequest extends Model
{
    protected $table = 'coin_topup_requests';

    /**
     * All fields are written explicitly by TopupService. No request field is
     * mass-assignable from user input.
     */
    protected $fillable = [];

    protected $casts = [
        'amount_eur_cents' => 'integer',
        'rate_micros_per_eur_cent' => 'integer',
        'coins_micros' => 'integer',
        'requested_coins_micros' => 'integer',
        'credited_coins_micros' => 'integer',
        'reviewed_at' => 'datetime',
        'quote_expires_at' => 'datetime',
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

    public function requestedMicros(): int
    {
        return (int) ($this->requested_coins_micros ?? $this->coins_micros);
    }

    public function creditedMicros(): ?int
    {
        if ($this->credited_coins_micros !== null) {
            return (int) $this->credited_coins_micros;
        }

        return in_array($this->status, ['approved', 'reversed'], true) ? (int) $this->coins_micros : null;
    }
}
