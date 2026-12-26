<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Filament\Concerns\EnglishOnly;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Discord\DiscordService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Crypt;

class CoinDiscord extends Page
{
    use CoinAdminPage;
    use EnglishOnly;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-brand-discord';

    protected static ?string $navigationLabel = 'Discord Notifications';

    protected static ?string $title = 'Discord Notifications';

    protected static ?string $slug = 'coin-system/discord';

    protected static string|\UnitEnum|null $navigationGroup = 'Coin-System';

    protected static ?int $navigationSort = 6;

    protected string $view = 'coin-system::admin.discord';

    protected static function coinPermission(): string
    {
        return Permissions::DISCORD_VIEW;
    }

    private function authorizeUpdate(): void
    {
        abort_unless(Permissions::allows(auth()->user(), Permissions::DISCORD_UPDATE), 403, 'Insufficient permissions.');
    }

    public string $guildId = '';

    public string $channelId = '';

    public string $botToken = '';

    public bool $enabled = false;

    public bool $hasToken = false;

    public string $testMessage = '';

    public bool $testOk = false;

    public bool $canUpdate = false;

    public function mount(): void
    {
        $settings = app(SettingsRepository::class);
        $this->guildId = (string) $settings->get('discord.guild_id', '');
        $this->channelId = (string) $settings->get('discord.channel_id', '');
        $this->enabled = $settings->bool('discord.enabled', false);
        $this->hasToken = trim((string) $settings->get('discord.bot_token', '')) !== '';
        $this->canUpdate = Permissions::allows(auth()->user(), Permissions::DISCORD_UPDATE);
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorizeUpdate();
        $settings = app(SettingsRepository::class);
        $guildId = trim($this->guildId);
        $channelId = trim($this->channelId);
        $token = trim($this->botToken);

        if ($this->enabled && ! $this->hasToken && $token === '') {
            Notification::make()->danger()->title('Bot token required.')->body('Save a bot token before enabling Discord notifications.')->send();

            return;
        }

        if (($this->enabled || $guildId !== '') && ! preg_match('/^\d{5,25}$/', $guildId)) {
            Notification::make()->danger()->title('Invalid Discord server ID.')->send();

            return;
        }

        if (($this->enabled || $channelId !== '') && ! preg_match('/^\d{5,25}$/', $channelId)) {
            Notification::make()->danger()->title('Invalid Discord channel ID.')->send();

            return;
        }

        $before = [
            'enabled' => $settings->bool('discord.enabled', false),
            'guild_id' => (string) $settings->get('discord.guild_id', ''),
            'channel_id' => (string) $settings->get('discord.channel_id', ''),
            'has_token' => trim((string) $settings->get('discord.bot_token', '')) !== '',
        ];

        try {
            $values = [
                'discord.enabled' => $this->enabled,
                'discord.guild_id' => $guildId,
                'discord.channel_id' => $channelId,
            ];

            if ($token !== '') {
                $values['discord.bot_token'] = Crypt::encryptString($token);
            }

            $settings->setMany($values, auth()->id());

            $audit->log(
                'discord.settings_updated',
                'global',
                null,
                $before,
                ['enabled' => $this->enabled, 'guild_id' => $guildId, 'channel_id' => $channelId, 'has_token' => $token !== '' || $this->hasToken],
                'Discord notification settings update',
                auth()->id(),
                'admin'
            );

            $this->hasToken = $token !== '' || $this->hasToken;
            $this->botToken = '';
            $this->testMessage = '';
            Notification::make()->success()->title('Discord settings saved successfully.')->send();
        } catch (\Throwable $exception) {
            report($exception);
            Notification::make()->danger()->title('Failed to save Discord settings.')->body('The changes were not saved. Please try again.')->send();
        }
    }

    public function testConnection(DiscordService $discord): void
    {
        $this->authorizeUpdate();
        $token = trim($this->botToken);

        if ($token === '') {
            $token = (string) ($discord->storedToken() ?? '');
        }

        $result = $discord->test($token, trim($this->guildId), trim($this->channelId));
        $this->testOk = (bool) ($result['ok'] ?? false);
        $this->testMessage = (string) ($result['message'] ?? 'Discord connection test failed.');

        if ($this->testOk) {
            Notification::make()->success()->title('Discord connection successful.')->body($this->testMessage)->send();
        } else {
            Notification::make()->danger()->title('Discord connection failed.')->body($this->testMessage)->send();
        }
    }
}
