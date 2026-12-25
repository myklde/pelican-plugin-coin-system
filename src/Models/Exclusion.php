<?php

namespace CoinSystem\Models;

class Exclusion extends Model
{
    protected $table = 'coin_exclusions';

    public $timestamps = false;

    protected $casts = [
        'revoked_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function isActive(): bool
    {
        return $this->revoked_at === null || $this->revoked_at->timestamp === 0;
    }
}
