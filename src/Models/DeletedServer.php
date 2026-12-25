<?php

namespace CoinSystem\Models;

class DeletedServer extends Model
{
    protected $table = 'coin_deleted_servers';

    public $timestamps = false;

    protected $casts = [
        'deleted_at' => 'datetime',
    ];
}
