<?php

namespace CoinSystem\Services\Settings;

use CoinSystem\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SettingsRepository
{
    private const CACHE_KEY = 'coin-system.settings';

    /** @return array<string, mixed> */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $settings = [];

            foreach (Setting::query()->get() as $setting) {
                $settings[$setting->key] = $setting->value;
            }

            return $settings;
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        return filter_var($this->get($key, $default), FILTER_VALIDATE_BOOLEAN);
    }

    public function int(string $key, int $default = 0): int
    {
        return (int) $this->get($key, $default);
    }

    public function set(string $key, mixed $value, string $type = 'string', ?int $updatedBy = null): void
    {
        Setting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'type' => $type, 'updated_by' => $updatedBy]
        );

        Cache::forget(self::CACHE_KEY);

        // A concurrent web request can repopulate the cache with the old value
        // between this invalidation and the transaction commit. Clear it again
        // only after the database transaction has committed.
        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn (): bool => Cache::forget(self::CACHE_KEY));
        }
    }

    /** @param array<string, mixed> $values */
    public function setMany(array $values, ?int $updatedBy = null): void
    {
        foreach ($values as $key => $value) {
            $type = match (true) {
                is_bool($value) => 'bool',
                is_int($value) => 'int',
                is_array($value) => 'json',
                default => 'string',
            };

            $this->set($key, $value, $type, $updatedBy);
        }
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
