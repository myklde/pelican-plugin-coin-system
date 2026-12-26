<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Topups\TopupService;
use Illuminate\Console\Command;

class TopupListCommand extends Command
{
    protected $signature = 'coin:topup:list {--status= : Filter by status}';

    protected $description = 'List manual top-up requests.';

    public function handle(): int
    {
        $query = TopupRequest::query()->orderByDesc('id');

        if ($this->option('status')) {
            $query->where('status', (string) $this->option('status'));
        }

        $service = app(TopupService::class);
        $rows = $query->limit(100)->get()->map(fn (TopupRequest $request): array => [
            $request->id,
            $request->user_id,
            $service->formatCoins($request->requestedMicros()),
            $request->status,
            $request->method,
            $request->note,
            $request->created_at?->toDateTimeString(),
        ]);

        $this->table(['ID', 'User', 'Requested coins', 'Status', 'Method', 'Message', 'Created'], $rows);

        return self::SUCCESS;
    }
}
