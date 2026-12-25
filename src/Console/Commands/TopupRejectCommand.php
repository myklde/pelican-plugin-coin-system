<?php

namespace CoinSystem\Console\Commands;

use App\Models\Role;
use App\Models\User;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Topups\TopupService;
use Illuminate\Console\Command;

class TopupRejectCommand extends Command
{
    protected $signature = 'coin:topup:reject {id : Top-up request id} {--reason= : Mandatory reason}';

    protected $description = 'Reject a pending top-up with a mandatory reason.';

    public function handle(TopupService $topups): int
    {
        $reason = trim((string) $this->option('reason'));
        if ($reason === '') {
            $this->error('A mandatory --reason is required.');

            return self::FAILURE;
        }

        $request = TopupRequest::query()->find((int) $this->argument('id'));
        $admin = User::query()->role(Role::ROOT_ADMIN)->first() ?? User::query()->first();

        if (! $request || ! $admin) {
            $this->error('Request or admin not found.');

            return self::FAILURE;
        }

        try {
            $topups->reject($request, $admin, $reason);
            $this->info('Top-up ' . $request->id . ' rejected.');
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
