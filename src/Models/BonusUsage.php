<?php

namespace CoinSystem\Models;

class BonusUsage extends Model
{
    protected $table = 'coin_bonus_usages';

    public $timestamps = false;

    protected $casts = [
        'amount_micros' => 'integer',
        'created_at' => 'datetime',
    ];
}
