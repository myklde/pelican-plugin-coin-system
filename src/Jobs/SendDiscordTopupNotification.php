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

class SendDiscordTopupNotification implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 180];

    public int $timeout = 15;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $requestId) {}

    public function uniqueId(): string
    {
        return 'discord-topup:' . $this->requestId;
    }

    public function handle(DiscordService $discord): void
    {
        if (! \CoinSystem\Support\PluginLifecycle::shouldRun()) {
            return;
        }

        $request = TopupRequest::query()->find($this->requestId);

        if (! $request || $request->discord_notified_at !== null) {
            return;
        }

        $request->forceFill([
            'discord_notification_attempts' => (int) $request->discord_notification_attempts + 1,
        ])->save();

        $result = $discord->notifyTopup($request);

        if ($result['ok']) {
            $request->forceFill([
                'discord_notified_at' => now('UTC'),
                'discord_notification_error' => null,
                'discord_message_id' => $result['message_id'] ?: null,
                'discord_message_channel_id' => $result['channel_id'] ?: null,
                'discord_message_status' => (string) $request->status,
                'discord_message_error' => null,
            ])->save();

            return;
        }

        if ($result['skipped'] ?? false) {
            $request->forceFill(['discord_notification_error' => null])->save();

            return;
        }

        $safeError = Str::limit($result['message'], 250);
        $request->forceFill(['discord_notification_error' => $safeError])->save();

        Log::warning('Discord top-up notification failed.', [
            'request_id' => $this->requestId,
            'status' => $result['status'] ?? null,
            'error' => $safeError,
        ]);

        throw new \RuntimeException($safeError);
    }
}
