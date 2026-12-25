<?php

namespace CoinSystem\Console\Commands;

use App\Models\Role;
use App\Models\User;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Topups\TopupService;
use Illuminate\Console\Command;

class TopupApproveCommand extends Command
{
    protected $signature = 'coin:topup:approve {id : Top-up request id} {--note= : Optional note}';

    protected $description = 'Approve a pending top-up and credit the wallet exactly once.';

    public function handle(TopupService $topups): int
    {
        $request = TopupRequest::query()->find((int) $this->argument('id'));
        if (! $request) {
            $this->error('Request not found.');

            return self::FAILURE;
        }

        $admin = User::query()->role(Role::ROOT_ADMIN)->first() ?? User::query()->first();
        if (! $admin) {
            $this->error('No admin user available.');

            return self::FAILURE;
        }

        try {
            $topups->approve($request, $admin, $this->option('note'));
            $this->info('Top-up ' . $request->id . ' approved.');
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
