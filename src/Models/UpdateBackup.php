<?php

namespace CoinSystem\Models;

class UpdateBackup extends Model
{
    protected $table = 'coin_update_backups';

    public $timestamps = false;

    protected $casts = [
        'bytes' => 'integer',
        'created_at' => 'datetime',
    ];
}
