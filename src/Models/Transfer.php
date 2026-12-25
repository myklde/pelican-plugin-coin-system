<?php

namespace CoinSystem\Models;

class Transfer extends Model
{
    protected $table = 'coin_transfers';

    public $timestamps = false;

    protected $casts = [
        'amount_micros' => 'integer',
        'created_at' => 'datetime',
    ];
}
