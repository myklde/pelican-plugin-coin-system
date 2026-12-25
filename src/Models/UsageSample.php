<?php

namespace CoinSystem\Models;

class UsageSample extends Model
{
    protected $table = 'coin_usage_samples';

    public $timestamps = false;

    protected $casts = [
        'slot_at' => 'datetime',
        'measured_at' => 'datetime',
        'created_at' => 'datetime',
        'node_ok' => 'boolean',
        'cpu_milli_percent' => 'integer',
        'memory_bytes' => 'integer',
        'memory_limit_bytes' => 'integer',
        'disk_bytes' => 'integer',
    ];
}
