<?php

namespace CoinSystem\Jobs;

use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Discord\DiscordService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class UpdateDiscordTopupNotification implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 180];

    public int $timeout = 15;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $requestId) {}

    public function uniqueId(): string
    {
        return 'discord-status:' . $this->requestId;
    }

    public function handle(DiscordService $discord): void
    {
        if (! \CoinSystem\Support\PluginLifecycle::shouldRun()) {
            return;
        }

        $request = TopupRequest::query()->find($this->requestId);

        if (! $request || ! $request->discord_message_id || ! $request->discord_message_channel_id) {
            return;
        }

        if ($request->discord_message_status === $request->status) {
            return;
        }

        $request->forceFill([
            'discord_message_attempts' => (int) $request->discord_message_attempts + 1,
        ])->save();

        $result = $discord->updateTopup($request);

        if ($result['ok']) {
            $request->forceFill([
                'discord_message_status' => (string) $request->status,
                'discord_message_updated_at' => now('UTC'),
                'discord_message_error' => null,
            ])->save();

            return;
        }

        if ($result['skipped'] ?? false) {
            Log::info('Discord status update skipped.', [
                'request_id' => $this->requestId,
                'reason' => $result['message'] ?? 'skipped',
            ]);

            return;
        }

        $safeError = Str::limit($result['message'], 250);
        $request->forceFill(['discord_message_error' => $safeError])->save();

        Log::warning('Discord status update failed.', [
            'request_id' => $this->requestId,
            'status' => $request->status,
            'http_status' => $result['status'] ?? null,
            'error' => $safeError,
        ]);

        // Token, permission and deleted-message errors are not fixed by retrying.
        if (in_array((int) ($result['status'] ?? 0), [401, 403, 404], true)) {
            return;
        }

        throw new \RuntimeException($safeError);
    }
}
