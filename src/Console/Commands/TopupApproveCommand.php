<?php

namespace CoinSystem\Console\Commands;

use App\Models\Role;
use App\Models\User;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Topups\TopupService;
use CoinSystem\Support\Micros;
use Illuminate\Console\Command;

class TopupApproveCommand extends Command
{
    protected $signature = 'coin:topup:approve {id : Top-up request id} {--coins= : Coins to credit (defaults to the requested amount)} {--note= : Optional administrative note}';

    protected $description = 'Approve a pending manual top-up and credit the wallet exactly once.';

    public function handle(TopupService $topups): int
    {
        $request = TopupRequest::query()->find((int) $this->argument('id'));

        if (! $request) {
            $this->error('Request not found.');

            return self::FAILURE;
        }

        $admin = User::query()->role(Role::ROOT_ADMIN)->first();

        if (! $admin) {
            $this->error('No root admin user available.');

            return self::FAILURE;
        }

        $coins = null;

        if ($this->option('coins') !== null && trim((string) $this->option('coins')) !== '') {
            try {
                $coins = Micros::parse((string) $this->option('coins'));
            } catch (\Throwable $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

            if ($coins <= 0) {
                $this->error('Coins to credit must be greater than zero.');

                return self::FAILURE;
            }
        }

        try {
            $topups->approve($request, $admin, $this->option('note'), $coins);
            $this->info('Top-up ' . $request->id . ' approved.');
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
