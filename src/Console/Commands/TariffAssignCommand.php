<?php

namespace CoinSystem\Console\Commands;

use App\Models\Server;
use CoinSystem\Models\ServerTariff;
use CoinSystem\Models\Tariff;
use CoinSystem\Services\Audit\AuditLogger;
use Illuminate\Console\Command;

class TariffAssignCommand extends Command
{
    protected $signature = 'coin:tariff:assign {server : Server id} {tariff : Tariff id or name} {--remove : Use the default tariff}';

    protected $description = 'Assign a server-specific tariff or reset to the default.';

    public function handle(AuditLogger $audit): int
    {
        $server = Server::query()->find((int) $this->argument('server'));
        if (! $server) {
            $this->error('Server not found.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            ServerTariff::query()->where('server_id', $server->id)->delete();
            $audit->log('pricing.tariff_unassigned', 'server', (int) $server->id, [], [], 'Default tariff', auth()->id(), 'admin');
            $this->info('Server now uses the default tariff.');

            return self::SUCCESS;
        }

        $identifier = (string) $this->argument('tariff');
        $tariff = is_numeric($identifier) ? Tariff::query()->find((int) $identifier) : Tariff::query()->where('name', $identifier)->first();

        if (! $tariff) {
            $this->error('Tariff not found.');

            return self::FAILURE;
        }

        ServerTariff::query()->updateOrCreate(
            ['server_id' => $server->id],
            ['tariff_id' => $tariff->id, 'set_by' => auth()->id(), 'set_at' => now('UTC')]
        );

        $audit->log('pricing.tariff_assigned', 'server', (int) $server->id, [], ['tariff_id' => $tariff->id], 'Tariff assignment', auth()->id(), 'admin');
        $this->info('Assigned tariff ' . $tariff->name . ' to server ' . $server->id . '.');

        return self::SUCCESS;
    }
}
