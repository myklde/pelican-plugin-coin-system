<?php

namespace CoinSystem\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TariffPrice extends Model
{
    protected $table = 'coin_tariff_prices';

    public $timestamps = false;

    protected $casts = [
        'effective_from' => 'datetime',
        'memory_price_micros' => 'integer',
        'memory_price_pico' => 'integer',
        'cpu_price_micros' => 'integer',
        'cpu_price_pico' => 'integer',
        'disk_price_micros' => 'integer',
        'disk_price_pico' => 'integer',
        'created_at' => 'datetime',
    ];

    public function tariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class, 'tariff_id');
    }
}
