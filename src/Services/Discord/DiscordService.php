<?php

namespace CoinSystem\Services\Discord;

use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Services\Topups\TopupService;
use CoinSystem\Support\Micros;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DiscordService
{
    private const API = 'https://discord.com/api/v10';

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * @return array{enabled: bool, guild_id: string, channel_id: string, token: ?string}
     */
    public function configuration(): array
    {
        return [
            'enabled' => $this->settings->bool('discord.enabled', false),
            'guild_id' => trim((string) $this->settings->get('discord.guild_id', '')),
            'channel_id' => trim((string) $this->settings->get('discord.channel_id', '')),
            'token' => $this->storedToken(),
        ];
    }

    public function storedToken(): ?string
    {
        $encrypted = (string) $this->settings->get('discord.bot_token', '');

        if ($encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            Log::warning('Discord bot token could not be decrypted.');

            return null;
        }
    }

    /**
     * Test the token, channel and send rights with a harmless test message.
     *
     * @return array{ok: bool, message: string, status: ?int}
     */
    public function test(string $token, string $guildId, string $channelId): array
    {
        $token = trim($token);
        $guildId = trim($guildId);
        $channelId = trim($channelId);

        if ($token === '') {
            return $this->failure('Enter a bot token or save one first.');
        }

        if (! preg_match('/^\d{5,25}$/', $guildId)) {
            return $this->failure('Enter a valid Discord server ID.');
        }

        if (! preg_match('/^\d{5,25}$/', $channelId)) {
            return $this->failure('Enter a valid Discord channel ID.');
        }

        $identity = $this->client($token)->get(self::API . '/users/@me');

        if (! $identity->successful()) {
            return $this->failure($this->httpError($identity, 'token'));
        }

        $channel = $this->client($token)->get(self::API . '/channels/' . $channelId);

        if (! $channel->successful()) {
            return $this->failure($this->httpError($channel, 'channel'));
        }

        if ((string) $channel->json('guild_id') !== $guildId) {
            return $this->failure('The channel does not belong to the configured Discord server.');
        }

        $message = $this->sendMessage($token, $channelId, $this->testPayload());

        if (! $message->successful()) {
            return $this->failure($this->httpError($message, 'message'));
        }

        return ['ok' => true, 'message' => 'Discord connection successful. Test message sent.', 'status' => $message->status()];
    }

    /**
     * Send a new-top-up notification. The Paysafecard PIN is never included.
     *
     * @return array<string, mixed>
     */
    public function notifyTopup(TopupRequest $request): array
    {
        $config = $this->configuration();

        if (! $config['enabled'] || ! $config['token'] || $config['channel_id'] === '') {
            return ['ok' => false, 'skipped' => true, 'message' => 'Discord notifications are disabled or incomplete.', 'status' => null];
        }

        $response = $this->sendMessage($config['token'], $config['channel_id'], $this->topupPayload($request));

        if (! $response->successful()) {
            return ['ok' => false, 'skipped' => false, 'message' => $this->httpError($response, 'message'), 'status' => $response->status()];
        }

        return [
            'ok' => true,
            'skipped' => false,
            'message' => 'Discord notification sent.',
            'status' => $response->status(),
            'message_id' => (string) ($response->json('id') ?? ''),
            'channel_id' => (string) ($response->json('channel_id') ?? $config['channel_id']),
        ];
    }

    /**
     * Edit the original Discord message after a status change. No new message
     * is ever created by this method.
     *
     * @return array<string, mixed>
     */
    public function updateTopup(TopupRequest $request): array
    {
        $config = $this->configuration();

        if (! $config['enabled'] || ! $config['token']) {
            return ['ok' => false, 'skipped' => true, 'message' => 'Discord notifications are disabled or incomplete.', 'status' => null];
        }

        $channelId = (string) $request->discord_message_channel_id;
        $messageId = (string) $request->discord_message_id;

        if ($channelId === '' || $messageId === '') {
            return ['ok' => false, 'skipped' => true, 'message' => 'No original Discord message reference exists.', 'status' => null];
        }

        $response = $this->client($config['token'])->patch(
            self::API . '/channels/' . $channelId . '/messages/' . $messageId,
            $this->topupPayload($request)
        );

        if (! $response->successful()) {
            return ['ok' => false, 'skipped' => false, 'message' => $this->httpError($response, 'update'), 'status' => $response->status()];
        }

        return [
            'ok' => true,
            'skipped' => false,
            'message' => 'Discord status updated.',
            'status' => $response->status(),
            'message_id' => $messageId,
            'channel_id' => $channelId,
        ];
    }

    private function client(string $token): PendingRequest
    {
        return Http::withToken($token, 'Bot')
            ->acceptJson()
            ->connectTimeout(4)
            ->timeout(8);
    }

    /** @param array<string, mixed> $payload */
    private function sendMessage(string $token, string $channelId, array $payload): Response
    {
        return $this->client($token)->post(self::API . '/channels/' . $channelId . '/messages', $payload);
    }

    /** @return array<string, mixed> */
    private function testPayload(): array
    {
        return [
            'content' => '',
            'embeds' => [[
                'title' => '🤖 Coin-System Discord test',
                'description' => 'The bot can reach this channel and send messages. No top-up request was created.',
                'color' => 0x22c55e,
                'timestamp' => now('UTC')->toIso8601String(),
            ]],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /** @return array<string, mixed> */
    private function topupPayload(TopupRequest $request): array
    {
        $request->loadMissing(['user', 'reviewer']);
        $symbol = (string) $this->settings->get('currency.symbol', '🪙');
        $decimals = $this->settings->int('currency.decimals', 2);
        $status = (string) $request->status;
        $statusLabel = $this->statusLabel($status);
        $processedBy = $request->reviewed_by
            ? ($request->reviewer?->username ?? ('Admin #' . $request->reviewed_by))
            : null;
        $processedAt = $request->reviewed_at?->format('Y-m-d H:i') . ' UTC';

        $fields = [
            ['name' => '👤 User', 'value' => $request->user?->username ?? ('User #' . $request->user_id), 'inline' => true],
            ['name' => '💳 Amount', 'value' => $this->formatPaymentAmount($request), 'inline' => true],
            ['name' => '🪙 Coins', 'value' => Micros::format((int) $request->coins_micros, $decimals) . ' ' . $symbol, 'inline' => true],
            ['name' => '📊 Status', 'value' => $statusLabel, 'inline' => true],
            ['name' => '🆔 Request ID', 'value' => '#' . $request->id, 'inline' => true],
            ['name' => '📅 Created', 'value' => $request->created_at?->format('Y-m-d H:i') . ' UTC', 'inline' => true],
        ];

        if ($processedBy !== null) {
            $fields[] = ['name' => '👮 Processed by', 'value' => $processedBy, 'inline' => true];
        }

        if ($request->reviewed_at !== null) {
            $fields[] = ['name' => '📅 Processed at', 'value' => $processedAt, 'inline' => true];
        }

        if ($status === 'pending') {
            $fields[] = ['name' => '📌 Action', 'value' => 'Please review this request in the Pelican Panel.', 'inline' => false];
        }

        return [
            'content' => '',
            'embeds' => [[
                'title' => '🪙 Coin Top-up Request #' . $request->id,
                'color' => $this->statusColor($status),
                'fields' => $fields,
                'footer' => ['text' => 'Coin-System · Manual verification'],
                'timestamp' => ($request->reviewed_at ?? $request->created_at)?->toIso8601String(),
            ]],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    private function paymentSymbol(TopupRequest $request): string
    {
        $symbol = trim((string) ($request->payment_currency_symbol ?? ''));

        return $symbol !== '' ? $symbol : TopupService::DEFAULT_CURRENCY_SYMBOL;
    }

    private function formatPaymentAmount(TopupRequest $request): string
    {
        return number_format($request->amount_eur_cents / 100, 2, '.', ',') . ' ' . $this->paymentSymbol($request);
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => '🟡 Pending',
            'approved' => '🟢 Approved',
            'rejected' => '🔴 Rejected',
            'cancelled' => '⚪ Cancelled',
            'reversed' => '🟠 Reversed',
            default => ucfirst($status),
        };
    }

    private function statusColor(string $status): int
    {
        return match ($status) {
            'approved' => 0x22c55e,
            'rejected' => 0xef4444,
            'cancelled' => 0x6b7280,
            'reversed' => 0xf97316,
            default => 0xf59e0b,
        };
    }

    private function httpError(Response $response, string $context): string
    {
        return match ($response->status()) {
            401 => 'Discord rejected the bot token.',
            403 => $context === 'channel'
                ? 'The bot cannot view this channel. Grant View Channel and Send Messages.'
                : 'The bot lacks permission to send messages or embeds in this channel.',
            404 => match ($context) {
                'channel' => 'The Discord channel was not found or is not visible to the bot.',
                'update' => 'The original Discord message was deleted or is no longer accessible.',
                default => 'Discord could not find the requested resource.',
            },
            429 => 'Discord rate limit reached. Try again shortly.',
            default => 'Discord returned HTTP ' . $response->status() . '.',
        };
    }

    /** @return array{ok: bool, message: string, status: null} */
    private function failure(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'status' => null];
    }
}
