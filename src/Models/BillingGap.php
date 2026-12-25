<?php

namespace CoinSystem\Models;

class BillingGap extends Model
{
    protected $table = 'coin_billing_gaps';

    public $timestamps = false;

    protected $casts = [
        'from_minute' => 'datetime',
        'to_minute' => 'datetime',
        'detail' => 'array',
        'minutes' => 'integer',
        'resolved_at' => 'datetime',
        'created_at' => 'datetime',
    ];
}
