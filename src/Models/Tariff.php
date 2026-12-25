<?php

namespace CoinSystem\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Tariff extends Model
{
    protected $table = 'coin_tariffs';

    protected $casts = [
        'is_default' => 'boolean',
        'enabled' => 'boolean',
        'memory_price_micros' => 'integer',
        'memory_price_pico' => 'integer',
        'cpu_price_micros' => 'integer',
        'cpu_price_pico' => 'integer',
        'disk_price_micros' => 'integer',
        'disk_price_pico' => 'integer',
        'unlimited_memory_mib' => 'integer',
        'unlimited_cpu_percent' => 'integer',
        'unlimited_disk_mib' => 'integer',
    ];

    public function prices(): HasMany
    {
        return $this->hasMany(TariffPrice::class, 'tariff_id');
    }

    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->first() ?? static::query()->orderBy('id')->first();
    }
}
