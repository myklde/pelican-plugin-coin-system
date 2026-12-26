<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <div class="coin-admin-grid">
        <div class="coin-admin-card {{ $enabled ? 'coin-admin-card--accent' : '' }}">
            <div class="coin-admin-kicker">Notification bot</div>
            <div class="coin-admin-value">{{ $enabled ? 'Enabled' : 'Disabled' }}</div>
            <p>Outgoing top-up notifications via the Discord REST API. No permanent bot process is required.</p>
        </div>
        <div class="coin-admin-card">
            <div class="coin-admin-kicker">Bot token</div>
            <div class="coin-admin-value" style="font-size:1.15rem;">{{ $hasToken ? 'Saved (encrypted)' : 'Not configured' }}</div>
            <p>The full token is never shown again after saving.</p>
        </div>
        <div class="coin-admin-card">
            <div class="coin-admin-kicker">Channel</div>
            <div class="coin-admin-value" style="font-size:1.15rem;">{{ $channelId !== '' ? $channelId : 'Not configured' }}</div>
            <p>Server: {{ $guildId !== '' ? $guildId : 'not configured' }}</p>
        </div>
    </div>

    <x-filament::section>
        <x-slot name="heading">🤖 Discord Notifications</x-slot>
        <x-slot name="description">Optional admin-only notifications for new manual coin top-up requests. No payment credentials or user messages are sent to Discord.</x-slot>

        <div class="coin-admin-grid">
            <label class="coin-admin-field">
                <span>Bot token</span>
                <input class="coin-admin-input" type="password" wire:model="botToken" autocomplete="new-password" placeholder="{{ $hasToken ? '•••••••• saved — leave blank to keep' : 'Paste the Discord bot token' }}">
                <small>Encrypted with Laravel Encryption before storage. The saved value is not rendered into this form.</small>
            </label>
            <label class="coin-admin-field">
                <span>Discord Server ID (Guild ID)</span>
                <input class="coin-admin-input" type="text" wire:model="guildId" inputmode="numeric" placeholder="123456789012345678">
            </label>
            <label class="coin-admin-field">
                <span>Discord Channel ID</span>
                <input class="coin-admin-input" type="text" wire:model="channelId" inputmode="numeric" placeholder="123456789012345678">
            </label>
            <label class="coin-admin-field" style="align-self:end;">
                <span>Enabled</span>
                <span class="coin-admin-inline" style="padding:.45rem 0;font-size:.9rem;"><input type="checkbox" wire:model="enabled"> Send notifications for new top-up requests</span>
            </label>
        </div>

        <div class="coin-admin-actions">
            @if($canUpdate)<button type="button" wire:click="save" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.55rem .9rem;border-radius:.45rem;background:rgba(34,197,94,.16);font-weight:600;">Save Discord settings</button>@endif
            @if($canUpdate)<button type="button" wire:click="testConnection" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.55rem .9rem;border-radius:.45rem;background:rgba(59,130,246,.16);font-weight:600;">🔌 Test Discord Connection</button>@endif
            <span class="coin-admin-muted" style="align-self:center;">The test sends one harmless test message to the configured channel.</span>
        </div>

        @if($testMessage !== '')
            <div class="coin-admin-card {{ $testOk ? 'coin-admin-card--accent' : 'coin-admin-card--danger' }}" style="margin-top:1rem;">
                <div class="coin-admin-kicker">{{ $testOk ? 'Connection test passed' : 'Connection test failed' }}</div>
                <p>{{ $testMessage }}</p>
            </div>
        @endif
    </x-filament::section>

    <div class="coin-admin-grid">
        <x-filament::section>
            <x-slot name="heading">Required Discord permissions</x-slot>
            <ul class="coin-admin-muted" style="padding-left:1.1rem;line-height:1.8;margin:0;">
                <li><strong>View Channel</strong> — required</li>
                <li><strong>Send Messages</strong> — required</li>
                <li><strong>Embed Links</strong> — required because notifications use embeds</li>
            </ul>
            <p class="coin-admin-muted" style="margin-top:.7rem;">Not required: Administrator, Manage Server, Manage Channels, Manage Messages, Read Message History, Message Content Intent or privileged gateway intents.</p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Security and delivery</x-slot>
            <div class="coin-admin-muted" style="line-height:1.7;">
                <p>The bot token is encrypted at rest and never written to normal logs. Discord only receives the request ID, username, requested and credited coin amounts, status and creation time.</p>
                <p>Payment credentials and user messages are never sent to Discord. A Discord outage never blocks or rolls back a top-up request; failed notifications are recorded on the request and retried by the queue.</p>
                <p>Status changes edit the original Discord message in place. No additional message is created and no extra permission beyond Send Messages and Embed Links is required.</p>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
