<?php

namespace CoinSystem\Models;

class BillingPeriod extends Model
{
    protected $table = 'coin_billing_periods';

    public $timestamps = false;

    protected $casts = [
        'period_date' => 'date',
        'closed_at' => 'datetime',
    ];
}
