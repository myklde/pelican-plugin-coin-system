<?php

namespace CoinSystem\Services\Topups;

use App\Models\User;
use CoinSystem\Jobs\SendDiscordTopupNotification;
use CoinSystem\Jobs\UpdateDiscordTopupNotification;
use CoinSystem\Models\Claim;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use CoinSystem\Support\SafeText;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TopupService
{
    public const DEFAULT_INSTRUCTIONS = 'Enter your Paysafecard PIN or Steam Gift Card code with the top-up request. An administrator will verify it manually. Coins are credited only after successful verification. Never send payment codes outside this form.';

    public const DEFAULT_CURRENCY_SYMBOL = '€';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly LedgerService $ledger,
        private readonly NotificationService $notifications,
    ) {}

    /** @return array{min:int,max:int,rate:int,coins:int,ttl:int,symbol:string} */
    public function config(): array
    {
        return [
            'min' => max(1, $this->settings->int('topup.min_eur_cents', 500)),
            'max' => max(1, $this->settings->int('topup.max_eur_cents', 100000)),
            'rate' => max(1, $this->settings->int('topup.rate_micros_per_eur_cent', 1000000)),
            'ttl' => max(1, $this->settings->int('topup.quote_ttl_hours', 24)),
            'coins' => 0,
            'symbol' => $this->currencySymbol(),
        ];
    }

    public function currencySymbol(): string
    {
        $symbol = trim((string) $this->settings->get('topup.currency_symbol', self::DEFAULT_CURRENCY_SYMBOL));

        return $symbol !== '' ? $symbol : self::DEFAULT_CURRENCY_SYMBOL;
    }

    /**
     * Format a top-up amount with the configured payment symbol.
     *
     * The symbol is placed after the amount consistently across the plugin.
     */
    public function formatPayment(int $amountCents, ?string $symbol = null): string
    {
        $resolved = $symbol !== null ? trim($symbol) : '';

        if ($resolved === '') {
            $resolved = $this->currencySymbol();
        }

        return number_format(max(0, $amountCents) / 100, 2, '.', ',') . ' ' . $resolved;
    }

    public function requestCurrencySymbol(TopupRequest $request): string
    {
        $symbol = trim((string) ($request->payment_currency_symbol ?? ''));

        return $symbol !== '' ? $symbol : self::DEFAULT_CURRENCY_SYMBOL;
    }

    public function formatRequestAmount(TopupRequest $request): string
    {
        return $this->formatPayment((int) $request->amount_eur_cents, $this->requestCurrencySymbol($request));
    }

    public function quote(int $eurCents): array
    {
        $config = $this->config();
        $config['coins'] = max(0, $eurCents) * $config['rate'];

        return $config;
    }

    public function create(User $user, int $eurCents, string $method = 'paysafecard', ?string $reference = null, ?string $note = null, ?string $paysafecardCode = null, ?string $steamCode = null): TopupRequest
    {
        if (! $this->settings->bool('billing.enabled', true)) {
            throw new \RuntimeException('The coin system is currently disabled.');
        }

        $config = $this->config();

        if ($eurCents < $config['min'] || $eurCents > $config['max']) {
            throw new \RuntimeException(sprintf(
                'Amount must be between %s and %s.',
                $this->formatPayment($config['min']),
                $this->formatPayment($config['max'])
            ));
        }

        if (! in_array($method, ['paysafecard', 'steam'], true)) {
            throw new \RuntimeException('Only Paysafecard and Steam Gift Card top-up requests are available.');
        }

        $normalizedPaysafecard = null;
        $paysafecardHash = null;
        $normalizedSteam = null;
        $steamHash = null;

        if ($method === 'paysafecard') {
            $normalizedPaysafecard = $this->normalizePaysafecardCode($paysafecardCode);

            if ($normalizedPaysafecard === null) {
                throw new \RuntimeException('Enter a valid Paysafecard PIN.');
            }

            $paysafecardHash = $this->paysafecardHash($normalizedPaysafecard);

            if (TopupRequest::query()->where('paysafecard_code_hash', $paysafecardHash)->exists()) {
                throw new \RuntimeException('This Paysafecard PIN has already been submitted.');
            }
        } else {
            $normalizedSteam = $this->normalizeSteamCode($steamCode);

            if ($normalizedSteam === null) {
                throw new \RuntimeException('Enter a valid Steam Gift Card code.');
            }

            $steamHash = $this->steamHash($normalizedSteam);

            if (TopupRequest::query()->where('steam_code_hash', $steamHash)->exists()) {
                throw new \RuntimeException('This Steam Gift Card code has already been submitted.');
            }
        }

        $rateKey = 'coin.topup.create:' . $user->id;
        $attempts = (int) \Illuminate\Support\Facades\Cache::get($rateKey, 0);
        if ($attempts >= 5) {
            throw new \RuntimeException('Too many top-up requests. Try again later.');
        }
        \Illuminate\Support\Facades\Cache::put($rateKey, $attempts + 1, now()->addMinutes(10));

        try {
            $request = TopupRequest::create([
                'user_id' => (int) $user->id,
                'amount_eur_cents' => $eurCents,
                'payment_currency_symbol' => $config['symbol'],
                'rate_micros_per_eur_cent' => $config['rate'],
                'coins_micros' => $eurCents * $config['rate'],
                'method' => $method,
                'reference' => $reference,
                'note' => $note,
                'paysafecard_code' => $normalizedPaysafecard,
                'paysafecard_code_hash' => $paysafecardHash,
                'steam_code' => $normalizedSteam,
                'steam_code_hash' => $steamHash,
                'status' => 'pending',
                'quote_expires_at' => now('UTC')->addHours($config['ttl']),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw new \RuntimeException($method === 'steam'
                    ? 'This Steam Gift Card code has already been submitted.'
                    : 'This Paysafecard PIN has already been submitted.');
            }

            throw $exception;
        }

        try {
            SendDiscordTopupNotification::dispatch((int) $request->id);
        } catch (\Throwable $exception) {
            Log::warning('Discord top-up notification could not be queued.', ['request_id' => (int) $request->id, 'error' => class_basename($exception)]);
        }

        return $request;
    }

    public function cancel(User $user, int $requestId): TopupRequest
    {
        $cancelled = DB::transaction(function () use ($user, $requestId): TopupRequest {
            $request = TopupRequest::query()
                ->where('user_id', $user->id)
                ->where('id', $requestId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($request->status !== 'pending') {
                throw new \RuntimeException('Only pending requests can be cancelled.');
            }

            $request->forceFill([
                'status' => 'cancelled',
                'paysafecard_code' => null,
                'paysafecard_code_deleted_at' => now('UTC'),
                'steam_code' => null,
                'steam_code_deleted_at' => now('UTC'),
            ])->save();

            return $request;
        }, 3);

        $this->dispatchDiscordStatus($cancelled);

        return $cancelled;
    }

    public function approve(TopupRequest $request, User $admin, ?string $note = null): TopupRequest
    {
        $approved = DB::transaction(function () use ($request, $admin, $note): TopupRequest {
            $locked = TopupRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new \RuntimeException('Request is no longer pending.');
            }

            $tx = $this->ledger->credit(
                (int) $locked->user_id,
                (int) $locked->coins_micros,
                'topup',
                'topup:' . $locked->id,
                ['actor_id' => (int) $admin->id, 'actor_kind' => 'admin', 'meta' => ['request_id' => $locked->id]]
            );

            $locked->forceFill([
                'status' => 'approved',
                'reviewed_by' => (int) $admin->id,
                'reviewed_at' => now('UTC'),
                'review_note' => $note,
                'ledger_tx_id' => $tx->id,
                'paysafecard_code' => null,
                'paysafecard_code_deleted_at' => now('UTC'),
                'steam_code' => null,
                'steam_code_deleted_at' => now('UTC'),
            ])->save();

            return $locked;
        }, 3);

        $this->notifications->toUser(
            $approved->user_id,
            'topup_approved',
            'Top-up approved',
            Micros::format((int) $approved->coins_micros) . ' coins were credited to your wallet.',
            'topup_approved:' . $approved->id
        );

        $this->dispatchDiscordStatus($approved);

        return $approved;
    }

    public function reject(TopupRequest $request, User $admin, string $reason): TopupRequest
    {
        $rejected = DB::transaction(function () use ($request, $admin, $reason): TopupRequest {
            $locked = TopupRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new \RuntimeException('Request is no longer pending.');
            }

            $locked->forceFill([
                'status' => 'rejected',
                'reviewed_by' => (int) $admin->id,
                'reviewed_at' => now('UTC'),
                'review_note' => $reason,
                'paysafecard_code' => null,
                'paysafecard_code_deleted_at' => now('UTC'),
                'steam_code' => null,
                'steam_code_deleted_at' => now('UTC'),
            ])->save();

            return $locked;
        }, 3);

        $this->notifications->toUser($rejected->user_id, 'topup_rejected', 'Top-up rejected', 'Your top-up request was rejected: ' . $reason, 'topup_rejected:' . $rejected->id);

        $this->dispatchDiscordStatus($rejected);

        return $rejected;
    }

    public function reverse(TopupRequest $request, User $admin, string $reason): TopupRequest
    {
        $reversed = DB::transaction(function () use ($request, $admin, $reason): TopupRequest {
            $locked = TopupRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved') {
                throw new \RuntimeException('Only approved top-ups can be reversed.');
            }

            $balance = $this->ledger->balances((int) $locked->user_id)['available'];
            $debit = min((int) $locked->coins_micros, $balance);
            $reversalId = null;

            if ($debit > 0) {
                $tx = $this->ledger->debit(
                    (int) $locked->user_id,
                    $debit,
                    'topup_reversal',
                    'topup_reversal:' . $locked->id,
                    ['actor_id' => (int) $admin->id, 'actor_kind' => 'admin', 'meta' => ['request_id' => $locked->id, 'reason' => $reason]]
                );
                $reversalId = $tx->id;
            }

            $uncovered = (int) $locked->coins_micros - $debit;

            if ($uncovered > 0) {
                Claim::query()->firstOrCreate(
                    ['user_id' => (int) $locked->user_id, 'source_type' => 'topup_reversal', 'source_id' => (int) $locked->id],
                    ['amount_micros' => $uncovered, 'remaining_micros' => $uncovered, 'reason' => $reason, 'created_at' => now('UTC')]
                );
            }

            $locked->forceFill([
                'status' => 'reversed',
                'reviewed_by' => (int) $admin->id,
                'reviewed_at' => now('UTC'),
                'review_note' => $reason,
                'reversal_tx_id' => $reversalId,
            ])->save();

            $this->notifications->toUser($locked->user_id, 'topup_reversed', 'Top-up reversed', 'Your top-up was reversed: ' . $reason, 'topup_reversed:' . $locked->id);

            return $locked;
        }, 3);

        $this->dispatchDiscordStatus($reversed);

        return $reversed;
    }

    private function dispatchDiscordStatus(TopupRequest $request): void
    {
        try {
            UpdateDiscordTopupNotification::dispatch((int) $request->id);
        } catch (\Throwable $exception) {
            Log::warning('Discord status update could not be queued.', [
                'request_id' => (int) $request->id,
                'status' => $request->status,
                'error' => class_basename($exception),
            ]);
        }
    }

    private function normalizePaysafecardCode(?string $code): ?string
    {
        $normalized = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code) ?? '');

        if (strlen($normalized) < 8 || strlen($normalized) > 64) {
            return null;
        }

        return $normalized;
    }

    private function paysafecardHash(string $normalizedCode): string
    {
        return hash_hmac('sha256', $normalizedCode, (string) config('app.key'));
    }

    private function normalizeSteamCode(?string $code): ?string
    {
        $normalized = Str::upper(preg_replace('/\s+/', '', trim((string) $code)) ?? '');

        if (! preg_match('/^[A-Z0-9-]{5,64}$/', $normalized)) {
            return null;
        }

        return $normalized;
    }

    private function steamHash(string $normalizedCode): string
    {
        return hash_hmac('sha256', preg_replace('/[^A-Z0-9]/', '', $normalizedCode) ?? '', (string) config('app.key'));
    }

    /** @return array<string, array{label:string,enabled:bool}> */
    public function methods(): array
    {
        $value = $this->settings->get('topup.methods', []);
        $methods = [];

        if (! is_array($value)) {
            return $methods;
        }

        foreach ($value as $key => $method) {
            if (! is_string($key) || ! is_array($method)) {
                continue;
            }

            $label = trim((string) ($method['label'] ?? $key));

            $methods[$key] = [
                'label' => $label !== '' ? $label : $key,
                'enabled' => (bool) ($method['enabled'] ?? false),
            ];
        }

        return $methods;
    }

    public function methodLabel(string $key): string
    {
        $legacy = [
            'paysafecard' => 'Paysafecard',
            'steam' => 'Steam Gift Card',
            'bank_transfer' => 'Bank transfer',
            'paypal' => 'PayPal',
            'other' => 'Other',
        ];

        return $this->methods()[$key]['label'] ?? $legacy[$key] ?? $key;
    }

    public function instructions(): string
    {
        $text = trim((string) $this->settings->get('topup.instructions', ''));

        return $text !== '' ? $text : self::DEFAULT_INSTRUCTIONS;
    }

    public function instructionsHtml(): string
    {
        return SafeText::linkify($this->instructions());
    }


}
