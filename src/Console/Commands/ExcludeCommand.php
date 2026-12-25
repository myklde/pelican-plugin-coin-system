<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Models\Exclusion;
use CoinSystem\Services\Audit\AuditLogger;
use Illuminate\Console\Command;

class ExcludeCommand extends Command
{
    protected $signature = 'coin:exclude {scope : user|server|node} {target : id} {--reason= : Mandatory reason} {--remove : Revoke the active exclusion}';

    protected $description = 'Exclude a user, server or node from billing, or revoke it.';

    public function handle(AuditLogger $audit): int
    {
        $reason = trim((string) $this->option('reason'));
        if ($reason === '') {
            $this->error('A mandatory --reason is required.');

            return self::FAILURE;
        }

        $scope = (string) $this->argument('scope');
        if (! in_array($scope, ['user', 'server', 'node'], true)) {
            $this->error('Scope must be user, server or node.');

            return self::FAILURE;
        }

        $target = (int) $this->argument('target');

        if ($this->option('remove')) {
            $exclusion = Exclusion::query()
                ->where('scope', $scope)
                ->where('target_id', $target)
                ->where(function ($query): void {
                    $query->whereNull('revoked_at')->orWhere('revoked_at', '1970-01-01 00:00:00');
                })
                ->first();

            if (! $exclusion) {
                $this->error('No active exclusion found.');

                return self::FAILURE;
            }

            $exclusion->forceFill(['revoked_at' => now('UTC')])->save();
            $audit->log('billing.exclusion_revoked', $scope, $target, ['exclusion_id' => $exclusion->id], [], $reason, auth()->id(), 'admin');
            $this->info('Exclusion revoked.');

            return self::SUCCESS;
        }

        $exclusion = Exclusion::create([
            'scope' => $scope,
            'target_id' => $target,
            'reason' => $reason,
            'created_by' => auth()->id(),
            'revoked_at' => '1970-01-01 00:00:00',
            'created_at' => now('UTC'),
        ]);

        $audit->log('billing.exclusion_created', $scope, $target, [], ['exclusion_id' => $exclusion->id], $reason, auth()->id(), 'admin');
        $this->info('Exclusion created for ' . $scope . ' ' . $target . '.');

        return self::SUCCESS;
    }
}
