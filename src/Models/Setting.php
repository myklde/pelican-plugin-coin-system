<?php

namespace CoinSystem\Models;

class Setting extends Model
{
    protected $table = 'coin_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $casts = [
        'value' => 'json',
    ];
}
