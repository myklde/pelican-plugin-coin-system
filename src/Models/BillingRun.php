<?php

namespace CoinSystem\Models;

class BillingRun extends Model
{
    protected $table = 'coin_billing_runs';

    public $timestamps = false;

    protected $casts = [
        'target_minute' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'detail' => 'array',
        'created_at' => 'datetime',
    ];
}
