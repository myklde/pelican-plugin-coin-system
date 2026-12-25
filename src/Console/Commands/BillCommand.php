<?php

namespace CoinSystem\Console\Commands;

use Carbon\CarbonImmutable;
use CoinSystem\Services\Billing\BillingEngine;
use Illuminate\Console\Command;

class BillCommand extends Command
{
    protected $signature = 'coin:bill {--simulate-state= : running|stopped|unknown for testing} {--dry-run : Compute without writing} {--at= : Fixed UTC timestamp for tests} {--json : JSON output}';

    protected $description = 'Run one minute of Coin-System server billing.';

    public function handle(BillingEngine $engine): int
    {
        $at = $this->option('at') ? CarbonImmutable::parse((string) $this->option('at'), 'UTC') : null;
        $result = $engine->run($at, $this->option('simulate-state'), (bool) $this->option('dry-run'));

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->line('Billing ' . ($result['status'] ?? 'unknown') . ' for ' . ($result['target'] ?? '-'));
            $this->line(sprintf(
                'seen=%d charged=%d suppressed=%d errors=%d',
                $result['seen'] ?? 0,
                $result['charged'] ?? 0,
                $result['suppressed'] ?? 0,
                $result['errors'] ?? 0
            ));
        }

        return ($result['errors'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
