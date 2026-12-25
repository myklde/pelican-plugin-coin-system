<?php

namespace CoinSystem\Models;

class BillingCharge extends Model
{
    protected $table = 'coin_billing_charges';

    public $timestamps = false;

    protected $casts = [
        'minute_at' => 'datetime',
        'memory_mib' => 'integer',
        'cpu_percent' => 'integer',
        'disk_mib' => 'integer',
        'cpu_seconds' => 'integer',
        'memory_seconds' => 'integer',
        'disk_seconds' => 'integer',
        'billed_seconds' => 'integer',
        'cpu_milli_percent' => 'integer',
        'memory_bytes' => 'integer',
        'disk_bytes' => 'integer',
        'sample_count' => 'integer',
        'memory_price_pico' => 'integer',
        'cpu_price_pico' => 'integer',
        'disk_price_pico' => 'integer',
        'memory_charge_micros' => 'integer',
        'cpu_charge_micros' => 'integer',
        'disk_charge_micros' => 'integer',
        'total_micros' => 'integer',
        'claim_micros' => 'integer',
        'assumed_running' => 'boolean',
        'created_at' => 'datetime',
    ];
}
