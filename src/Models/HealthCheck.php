<?php

namespace CoinSystem\Models;

class HealthCheck extends Model
{
    protected $table = 'coin_health_checks';

    public $timestamps = false;

    protected $casts = [
        'payload' => 'array',
        'created_at' => 'datetime',
    ];
}
