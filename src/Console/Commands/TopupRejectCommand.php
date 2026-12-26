<?php

namespace CoinSystem\Console\Commands;

use App\Models\Role;
use App\Models\User;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Topups\TopupService;
use Illuminate\Console\Command;

class TopupRejectCommand extends Command
{
    protected $signature = 'coin:topup:reject {id : Top-up request id} {--reason= : Optional rejection reason}';

    protected $description = 'Reject a pending manual top-up without crediting coins.';

    public function handle(TopupService $topups): int
    {
        $request = TopupRequest::query()->find((int) $this->argument('id'));
        $admin = User::query()->role(Role::ROOT_ADMIN)->first();

        if (! $request || ! $admin) {
            $this->error('Request or root admin not found.');

            return self::FAILURE;
        }

        try {
            $topups->reject($request, $admin, $this->option('reason'));
            $this->info('Top-up ' . $request->id . ' rejected.');
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
