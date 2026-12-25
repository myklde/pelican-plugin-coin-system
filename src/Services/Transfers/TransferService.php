<?php

namespace CoinSystem\Services\Transfers;

use App\Models\User;
use CoinSystem\Models\Transfer;
use CoinSystem\Models\Wallet;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Ledger\WalletService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class TransferService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly WalletService $wallets,
        private readonly SettingsRepository $settings,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function transfer(User $sender, User $recipient, int $amount, ?string $note = null, ?string $idempotencyKey = null): Transfer
    {
        if (! $this->settings->bool('billing.enabled', true)) {
            throw new \RuntimeException('The coin system is currently disabled.');
        }

        if (! $this->settings->bool('transfers.enabled', true)) {
            throw new \RuntimeException('Transfers are globally disabled.');
        }

        if ($amount <= 0) {
            throw new \RuntimeException('Amount must be positive.');
        }

        if ((int) $sender->id === (int) $recipient->id) {
            $this->rateLimitFailure((int) $sender->id);
            throw new \RuntimeException('You cannot transfer to yourself.');
        }

        $senderWallet = $this->wallets->findOrCreate((int) $sender->id);
        $recipientWallet = $this->wallets->findOrCreate((int) $recipient->id);

        if ($senderWallet->isFrozen()) {
            $this->rateLimitFailure((int) $sender->id);
            throw new \RuntimeException('Your wallet is frozen.');
        }

        if ($senderWallet->transfersBlocked()) {
            $this->rateLimitFailure((int) $sender->id);
            throw new \RuntimeException('Transfers are disabled for your wallet.');
        }

        if ($recipientWallet->isFrozen()) {
            $this->rateLimitFailure((int) $sender->id);
            throw new \RuntimeException('The recipient wallet is frozen.');
        }

        $key = $idempotencyKey ?: 'transfer:' . $sender->id . ':' . $recipient->id . ':' . $amount . ':' . now('UTC')->timestamp;

        if ($existing = Transfer::query()->where('idempotency_key', $key)->first()) {
            return $existing;
        }

        $minimumTransfer = max(0, $this->settings->int('transfers.min_micros', 0));

        if ($minimumTransfer > 0 && $amount < $minimumTransfer) {
            throw new \RuntimeException('Minimum transfer amount is ' . Micros::toCoins($minimumTransfer) . ' coins.');
        }

        $balance = $this->ledger->balances((int) $sender->id)['available'];

        if ($balance < $amount) {
            $this->rateLimitFailure((int) $sender->id);
            throw new \RuntimeException('Insufficient funds: available ' . Micros::format($balance) . '.');
        }

        try {
            $transfer = DB::transaction(function () use ($sender, $recipient, $amount, $note, $key): Transfer {
                // Lock wallets in ascending user_id order to avoid deadlocks.
                $ids = [(int) $sender->id, (int) $recipient->id];
                sort($ids);
                foreach ($ids as $id) {
                    Wallet::query()->where('user_id', $id)->lockForUpdate()->first();
                }

                try {
                    $transfer = Transfer::create([
                        'from_user_id' => (int) $sender->id,
                        'to_user_id' => (int) $recipient->id,
                        'amount_micros' => $amount,
                        'note' => $note,
                        'status' => 'completed',
                        'idempotency_key' => $key,
                        'created_at' => now('UTC'),
                    ]);
                } catch (QueryException $exception) {
                    if ((string) $exception->getCode() === '23000') {
                        return Transfer::query()->where('idempotency_key', $key)->firstOrFail();
                    }

                    throw $exception;
                }

                $out = $this->ledger->debit((int) $sender->id, $amount, 'transfer_out', 'transfer_out:' . $transfer->id, [
                    'actor_id' => (int) $sender->id,
                    'actor_kind' => 'user',
                    'meta' => ['transfer_id' => $transfer->id, 'to_user_id' => $recipient->id],
                ]);

                $in = $this->ledger->credit((int) $recipient->id, $amount, 'transfer_in', 'transfer_in:' . $transfer->id, [
                    'actor_id' => (int) $sender->id,
                    'actor_kind' => 'user',
                    'meta' => ['transfer_id' => $transfer->id, 'from_user_id' => $sender->id],
                    'settle_claims' => false,
                ]);

                $transfer->forceFill(['ledger_tx_out' => $out->id, 'ledger_tx_in' => $in->id])->save();

                return $transfer;
            }, 3);

            $this->notifyCompleted($transfer);

            return $transfer;
        } catch (\Throwable $exception) {
            $this->rateLimitFailure((int) $sender->id);
            $this->audit->log('transfer.failed', 'user', (int) $sender->id, [], ['to' => (int) $recipient->id, 'amount' => $amount, 'error' => $exception->getMessage()], 'Transfer failed', (int) $sender->id, 'user');
            throw $exception;
        }
    }

    public function notifyCompleted(Transfer $transfer): void
    {
        if ($transfer->from_user_id) {
            $this->notifications->toUser(
                $transfer->from_user_id,
                'transfer_out',
                'Coins transferred',
                'You transferred ' . Micros::format((int) $transfer->amount_micros) . ' coins.',
                'transfer_out:' . $transfer->id
            );
        }

        if ($transfer->to_user_id) {
            $this->notifications->toUser(
                $transfer->to_user_id,
                'transfer_in',
                'Coins received',
                'You received ' . Micros::format((int) $transfer->amount_micros) . ' coins.',
                'transfer_in:' . $transfer->id
            );
        }
    }

    private function rateLimitFailure(int $userId): void
    {
        $key = 'coin.transfer.fail:' . $userId;
        $count = (int) Cache::get($key, 0) + 1;
        Cache::put($key, $count, now()->addMinutes(10));

        if ($count > 5) {
            throw new \RuntimeException('Too many failed transfer attempts. Try again later.');
        }
    }
}
