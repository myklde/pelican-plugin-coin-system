<?php

namespace CoinSystem\Models;

class MaintenanceWindow extends Model
{
    protected $table = 'coin_maintenance_windows';

    public $timestamps = false;

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'created_at' => 'datetime',
    ];
}
