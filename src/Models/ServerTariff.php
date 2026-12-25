<?php

namespace CoinSystem\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerTariff extends Model
{
    protected $table = 'coin_server_tariffs';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = [
        'server_id' => 'integer',
        'tariff_id' => 'integer',
        'set_at' => 'datetime',
    ];

    public function tariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class, 'tariff_id');
    }
}
