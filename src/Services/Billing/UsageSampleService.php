<?php

namespace CoinSystem\Services\Billing;

use App\Models\Server;
use Carbon\CarbonInterface;
use CoinSystem\Models\UsageSample;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

class UsageSampleService
{
    public function __construct(
        private readonly NodeStateCollector $collector,
        private readonly SettingsRepository $settings,
    ) {}

    /**
     * Persist one point-in-time sample for every server on every node.
     *
     * The scheduled slot is kept separate from the real measurement time so that
     * queued jobs which run after a panel or queue restart cannot silently bill
     * an old minute with current values.
     *
     * @return array{status: string, slot_at: string, sampled: int, skipped: int, servers: int}
     */
    public function collect(CarbonInterface $slot, ?Collection $servers = null): array
    {
        $slot = $slot->copy()->utc()->startOfSecond();

        if (! $this->settings->bool('billing.enabled', false)) {
            return [
                'status' => 'disabled',
                'slot_at' => $slot->toIso8601String(),
                'sampled' => 0,
                'skipped' => 0,
                'servers' => 0,
            ];
        }

        $now = now('UTC');
        $skew = abs($now->diffInSeconds($slot, false));
        $maxSkew = max(1, (int) config('coin-system.billing.sample_stale_seconds', 30));

        if ($skew > $maxSkew) {
            return [
                'status' => 'stale',
                'slot_at' => $slot->toIso8601String(),
                'sampled' => 0,
                'skipped' => 0,
                'servers' => 0,
            ];
        }

        $servers ??= Server::query()->with('node')->orderBy('id')->get();
        $collected = $this->collector->collect($servers);
        $sampled = 0;
        $skipped = 0;

        foreach ($servers as $server) {
            $observed = $collected['servers'][(int) $server->id] ?? null;

            if (! is_array($observed)) {
                $skipped++;
                continue;
            }

            $sample = [
                'server_id' => (int) $server->id,
                'server_uuid' => $server->uuid,
                'owner_id' => (int) $server->owner_id,
                'node_id' => (int) $server->node_id,
                'slot_at' => $slot,
                'measured_at' => $now,
                'state' => $observed['state'] ?? 'unknown',
                'container_state' => $observed['container_state'] ?? 'unknown',
                'status' => $observed['status'] ?? 'missing',
                'node_ok' => (bool) ($observed['node_ok'] ?? false),
                'cpu_milli_percent' => $observed['usage']['cpu_milli_percent'] ?? null,
                'memory_bytes' => $observed['usage']['memory_bytes'] ?? null,
                'memory_limit_bytes' => $observed['usage']['memory_limit_bytes'] ?? null,
                'disk_bytes' => $observed['usage']['disk_bytes'] ?? null,
                'created_at' => $now,
            ];

            try {
                UsageSample::query()->create($sample);
                $sampled++;
            } catch (QueryException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    // Another job already stored this server/slot. First value wins.
                    $skipped++;
                    continue;
                }

                throw $exception;
            }
        }

        return [
            'status' => 'ok',
            'slot_at' => $slot->toIso8601String(),
            'sampled' => $sampled,
            'skipped' => $skipped,
            'servers' => $servers->count(),
        ];
    }
}
