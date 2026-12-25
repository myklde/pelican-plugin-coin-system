<?php

namespace CoinSystem\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingState extends Model
{
    protected $table = 'coin_billing_state';

    protected $casts = [
        'cursor_minute' => 'datetime',
        'suspended_at' => 'datetime',
        'last_warning_at' => 'datetime',
        'grace_until' => 'datetime',
        'scheduled_delete_at' => 'datetime',
        'delete_pending_since' => 'datetime',
        'deletion_paused_at' => 'datetime',
        'last_billed_at' => 'datetime',
        'last_state_at' => 'datetime',
        'last_charge_micros' => 'integer',
        'rounding_residual_micros' => 'decimal:24',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Server::class, 'server_id');
    }
}
