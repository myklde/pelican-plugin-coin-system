<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Compatibility\PreflightService;
use Illuminate\Console\Command;

class PreflightCommand extends Command
{
    protected $signature = 'coin:preflight {--json : Output JSON} {--profile= : development or production}';

    protected $description = 'Check Coin-System compatibility and environment readiness.';

    public function handle(PreflightService $preflight): int
    {
        $result = $preflight->run($this->option('profile'));

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(
                ['ID', 'Status', 'Message'],
                array_map(fn (array $check): array => [$check['id'], strtoupper($check['status']), $check['message']], $result['checks'])
            );
            $this->line(sprintf(
                'Summary: %d pass, %d warn, %d fail, %d not configured',
                $result['summary']['pass'],
                $result['summary']['warn'],
                $result['summary']['fail'],
                $result['summary']['not_configured']
            ));
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
