<?php

namespace CoinSystem\Services\Billing;

use App\Models\Server;
use Carbon\CarbonInterface;
use CoinSystem\Models\UsageSample;

class UsageAggregator
{
    /**
     * Aggregate the measured Wings samples that belong to one billing minute.
     *
     * @return array<string, mixed>
     */
    public function forMinute(
        Server $server,
        CarbonInterface $minute,
        string $billingStatus = 'active',
        bool $diskOnly = false,
    ): array {
        $start = $minute->copy()->utc()->startOfMinute();

        return $this->forRange($server, $start, $start->copy()->addMinute(), $billingStatus, $diskOnly);
    }

    /**
     * Aggregate measured Wings samples over an arbitrary UTC range.
     *
     * Each accepted sample covers one configured sampling interval. Missing,
     * stale or invalid samples simply contribute no seconds; no usage is
     * invented for them. Short peaks are retained because the cost is built
     * from every sample's value multiplied by its covered seconds.
     *
     * @return array{
     *     has_data: bool,
     *     sample_count: int,
     *     cpu_seconds: int,
     *     memory_seconds: int,
     *     disk_seconds: int,
     *     covered_seconds: int,
     *     target_seconds: int,
     *     coverage_percent: int,
     *     cpu_milli_percent_seconds: int,
     *     memory_byte_seconds: int,
     *     disk_byte_seconds: int,
     *     cpu_milli_percent_avg: int,
     *     memory_bytes_avg: int,
     *     disk_bytes_avg: int,
     *     running_seconds: int,
     *     stopped_seconds: int,
     *     dominant_state: string
     * }
     */
    public function forRange(
        Server $server,
        CarbonInterface $from,
        CarbonInterface $to,
        string $billingStatus = 'active',
        bool $diskOnly = false,
    ): array {
        $start = $from->copy()->utc();
        $end = $to->copy()->utc();
        $targetSeconds = max(0, $end->getTimestamp() - $start->getTimestamp());
        $interval = max(1, (int) config('coin-system.billing.sample_interval_seconds', 10));
        $maxSkew = max(1, (int) config('coin-system.billing.sample_stale_seconds', 30));

        $result = [
            'has_data' => false,
            'sample_count' => 0,
            'cpu_seconds' => 0,
            'memory_seconds' => 0,
            'disk_seconds' => 0,
            'covered_seconds' => 0,
            'target_seconds' => $targetSeconds,
            'coverage_percent' => 0,
            'cpu_milli_percent_seconds' => 0,
            'memory_byte_seconds' => 0,
            'disk_byte_seconds' => 0,
            'cpu_milli_percent_avg' => 0,
            'memory_bytes_avg' => 0,
            'disk_bytes_avg' => 0,
            'running_seconds' => 0,
            'stopped_seconds' => 0,
            'dominant_state' => 'unknown',
        ];

        $samples = UsageSample::query()
            ->where('server_id', (int) $server->id)
            ->where('slot_at', '>=', $start)
            ->where('slot_at', '<', $end)
            ->orderBy('slot_at')
            ->get();

        $diskOnly = $diskOnly || $billingStatus === 'payment_suspended';
        $seenBuckets = [];

        foreach ($samples as $sample) {
            if ($sample->measured_at === null || $sample->slot_at === null) {
                continue;
            }

            $skew = abs($sample->measured_at->getTimestamp() - $sample->slot_at->getTimestamp());

            if ($skew > $maxSkew || in_array($sample->status, ['stale', 'unknown_state', 'node_unreachable', 'node_maintenance', 'node_missing'], true)) {
                continue;
            }

            $state = (string) $sample->state;

            if (! in_array($state, ['running', 'stopped'], true)) {
                continue;
            }

            // One measurement per sampling interval. A manual sample or a
            // duplicate queue job must not add extra seconds to the minute.
            $offset = $sample->slot_at->getTimestamp() - $start->getTimestamp();

            if ($offset < 0) {
                continue;
            }

            $bucket = intdiv($offset, $interval);

            if (isset($seenBuckets[$bucket])) {
                continue;
            }

            $seenBuckets[$bucket] = true;
            $full = ! $diskOnly && $state === 'running';
            $counted = false;

            if ($full && $sample->cpu_milli_percent !== null) {
                $result['cpu_seconds'] += $interval;
                $result['cpu_milli_percent_seconds'] += max(0, (int) $sample->cpu_milli_percent) * $interval;
                $counted = true;
            }

            if ($full && $sample->memory_bytes !== null) {
                $result['memory_seconds'] += $interval;
                $result['memory_byte_seconds'] += max(0, (int) $sample->memory_bytes) * $interval;
                $counted = true;
            }

            if ($sample->disk_bytes !== null) {
                $result['disk_seconds'] += $interval;
                $result['disk_byte_seconds'] += max(0, (int) $sample->disk_bytes) * $interval;
                $counted = true;
            }

            if ($counted) {
                $result['sample_count']++;
                $result[$state === 'running' ? 'running_seconds' : 'stopped_seconds'] += $interval;
            }
        }

        if ($targetSeconds > 0) {
            foreach (['cpu', 'memory', 'disk'] as $component) {
                $secondsKey = $component . '_seconds';
                $weightedKey = $component === 'cpu' ? 'cpu_milli_percent_seconds' : $component . '_byte_seconds';

                if ($result[$secondsKey] > $targetSeconds) {
                    $result[$weightedKey] = intdiv($result[$weightedKey] * $targetSeconds, $result[$secondsKey]);
                    $result[$secondsKey] = $targetSeconds;
                }
            }
        }

        $result['dominant_state'] = match (true) {
            $result['running_seconds'] > $result['stopped_seconds'] => 'running',
            $result['stopped_seconds'] > 0 => 'stopped',
            default => 'unknown',
        };
        $result['has_data'] = $result['cpu_seconds'] > 0
            || $result['memory_seconds'] > 0
            || $result['disk_seconds'] > 0;
        $result['covered_seconds'] = max($result['cpu_seconds'], $result['memory_seconds'], $result['disk_seconds']);
        $result['coverage_percent'] = $targetSeconds > 0
            ? (int) max(0, min(100, round(($result['covered_seconds'] / $targetSeconds) * 100)))
            : 0;
        $result['cpu_milli_percent_avg'] = $this->average($result['cpu_milli_percent_seconds'], $result['cpu_seconds']);
        $result['memory_bytes_avg'] = $this->average($result['memory_byte_seconds'], $result['memory_seconds']);
        $result['disk_bytes_avg'] = $this->average($result['disk_byte_seconds'], $result['disk_seconds']);

        return $result;
    }

    private function average(int $weighted, int $seconds): int
    {
        if ($seconds <= 0) {
            return 0;
        }

        return intdiv($weighted + intdiv($seconds, 2), $seconds);
    }
}
