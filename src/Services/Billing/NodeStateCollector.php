<?php

namespace CoinSystem\Services\Billing;

use App\Enums\ContainerStatus;
use App\Models\Node;
use App\Models\Server;
use App\Repositories\Daemon\DaemonServerRepository;
use Illuminate\Support\Collection;

class NodeStateCollector
{
    public function __construct(private readonly DaemonServerRepository $daemon) {}

    /**
     * @param  Collection<int, Server>  $servers
     * @return array{servers: array<int, array{state: string, container_state: string, node_ok: bool, usage: array<string, mixed>, status: string}>, nodes: array<int, array{ok: bool, error: ?string}>}
     */
    public function collect(Collection $servers, ?string $simulateState = null): array
    {
        $result = ['servers' => [], 'nodes' => []];

        if ($simulateState !== null) {
            $state = in_array($simulateState, ['running', 'stopped', 'unknown'], true) ? $simulateState : 'unknown';

            foreach ($servers as $server) {
                $result['servers'][(int) $server->id] = [
                    'state' => $state,
                    'container_state' => $state === 'running' ? 'running' : ($state === 'stopped' ? 'offline' : 'unknown'),
                    'node_ok' => $state !== 'unknown',
                    'usage' => $this->normalizeUsage(null, $state),
                    'status' => $state === 'unknown' ? 'unknown_state' : 'missing',
                ];
            }

            return $result;
        }

        /** @var array<int, array{node: Node, servers: Collection<int, Server>}> $byNode */
        $byNode = [];

        foreach ($servers as $server) {
            if (! $server->node) {
                $result['servers'][(int) $server->id] = [
                    'state' => 'unknown',
                    'container_state' => 'unknown',
                    'node_ok' => false,
                    'usage' => $this->normalizeUsage(null, 'unknown'),
                    'status' => 'node_missing',
                ];
                continue;
            }

            $byNode[(int) $server->node_id] ??= ['node' => $server->node, 'servers' => collect()];
            $byNode[(int) $server->node_id]['servers']->push($server);
        }

        foreach ($byNode as $nodeId => $group) {
            /** @var Node $node */
            $node = $group['node'];

            if ($node->isUnderMaintenance()) {
                $result['nodes'][$nodeId] = ['ok' => false, 'error' => 'node_maintenance'];

                foreach ($group['servers'] as $server) {
                    $result['servers'][(int) $server->id] = [
                        'state' => 'unknown',
                        'container_state' => 'maintenance',
                        'node_ok' => false,
                        'usage' => $this->normalizeUsage(null, 'unknown'),
                        'status' => 'node_maintenance',
                    ];
                }

                continue;
            }

            $details = $this->daemon->setNode($node)->getAllDetails(5, 1);

            if ($details === null) {
                $result['nodes'][$nodeId] = ['ok' => false, 'error' => 'node_unreachable'];

                foreach ($group['servers'] as $server) {
                    $result['servers'][(int) $server->id] = [
                        'state' => 'unknown',
                        'container_state' => 'unknown',
                        'node_ok' => false,
                        'usage' => $this->normalizeUsage(null, 'unknown'),
                        'status' => 'node_unreachable',
                    ];
                }

                continue;
            }

            $result['nodes'][$nodeId] = ['ok' => true, 'error' => null];

            foreach ($group['servers'] as $server) {
                $detail = $details[$server->uuid] ?? null;

                if ($detail === null) {
                    // A server absent from a successful node list is unknown, not "stopped".
                    $result['servers'][(int) $server->id] = [
                        'state' => 'unknown',
                        'container_state' => 'missing',
                        'node_ok' => true,
                        'usage' => $this->normalizeUsage(null, 'unknown'),
                        'status' => 'missing',
                    ];
                    continue;
                }

                /** @var ContainerStatus $status */
                $status = $detail['state'];
                $state = match (true) {
                    in_array($status, [ContainerStatus::Running, ContainerStatus::Starting, ContainerStatus::Restarting, ContainerStatus::Stopping], true) => 'running',
                    $status === ContainerStatus::Missing => 'unknown',
                    default => 'stopped',
                };

                $usage = $this->normalizeUsage($detail['utilization'] ?? null, $state);

                $result['servers'][(int) $server->id] = [
                    'state' => $state,
                    'container_state' => $status->value,
                    'node_ok' => true,
                    'usage' => $usage,
                    'status' => $state === 'unknown' ? 'unknown_state' : $usage['status'],
                ];
            }
        }

        return $result;
    }

    /**
     * @return array{cpu_milli_percent: ?int, memory_bytes: ?int, memory_limit_bytes: ?int, disk_bytes: ?int, status: string}
     */
    private function normalizeUsage(mixed $utilization, string $state): array
    {
        $usage = [
            'cpu_milli_percent' => null,
            'memory_bytes' => null,
            'memory_limit_bytes' => null,
            'disk_bytes' => null,
            'status' => 'missing',
        ];

        if (is_array($utilization)) {
            $usage['cpu_milli_percent'] = $this->milliPercent($utilization['cpu_absolute'] ?? null);
            $usage['memory_bytes'] = $this->bytes($utilization['memory_bytes'] ?? null);
            $usage['memory_limit_bytes'] = $this->bytes($utilization['memory_limit_bytes'] ?? null);
            $usage['disk_bytes'] = $this->bytes($utilization['disk_bytes'] ?? null);
        }

        $available = count(array_filter(
            [$usage['cpu_milli_percent'], $usage['memory_bytes'], $usage['disk_bytes']],
            fn (?int $value): bool => $value !== null
        ));

        if ($state === 'unknown') {
            $usage['status'] = 'unknown_state';
        } elseif ($available === 3) {
            $usage['status'] = 'ok';
        } elseif ($available > 0) {
            $usage['status'] = 'partial';
        }

        return $usage;
    }

    private function milliPercent(mixed $value): ?int
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            return null;
        }

        $number = (float) $value;

        if (! is_finite($number) || $number < 0) {
            return null;
        }

        // Wings reports cpu_absolute as percent of one core (100 = one full core,
        // 200 = two cores) and already rounds to three decimal places.
        return (int) round($number * 1000);
    }

    private function bytes(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (is_float($value) && is_finite($value) && $value >= 0) {
            return (int) round($value);
        }

        if (is_string($value) && preg_match('/^\d+$/', $value)) {
            return (int) $value;
        }

        return null;
    }
}
