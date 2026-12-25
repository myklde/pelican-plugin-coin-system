<?php

namespace CoinSystem\Models;

use CoinSystem\Models\Concerns\AppendOnly;

class AuditLog extends Model
{
    use AppendOnly;

    protected $table = 'coin_audit_log';

    public $timestamps = false;

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'created_at' => 'datetime',
    ];
}
