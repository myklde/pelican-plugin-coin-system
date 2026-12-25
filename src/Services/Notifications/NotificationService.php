<?php

namespace CoinSystem\Services\Notifications;

use App\Models\Role;
use App\Models\User;
use CoinSystem\Models\NotificationDedupe;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public function toUser(User|int $user, string $type, string $title, string $body, string $dedupeKey, ?string $url = null): bool
    {
        $user = $user instanceof User ? $user : User::query()->find($user);

        if (! $user) {
            return false;
        }

        if (! $this->reserve((int) $user->id, $type, $dedupeKey)) {
            return false;
        }

        try {
            $notification = Notification::make()->title($title)->body($body)->icon('tabler-coin');

            if ($url) {
                $notification->actions([
                    \Filament\Actions\Action::make('open')->label('Open')->url($url),
                ]);
            }

            $notification->sendToDatabase($user);

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Coin notification failed: ' . $exception->getMessage());
            NotificationDedupe::query()
                ->where('user_id', $user->id)
                ->where('type', $type)
                ->where('dedupe_key', $dedupeKey)
                ->delete();

            return false;
        }
    }

    public function toAdmins(string $type, string $title, string $body, string $dedupeKey, ?string $url = null): int
    {
        $sent = 0;

        try {
            $admins = User::query()->role(Role::ROOT_ADMIN)->get();
        } catch (\Throwable) {
            return 0;
        }

        foreach ($admins as $admin) {
            if ($this->toUser($admin, 'admin:' . $type, $title, $body, $dedupeKey, $url)) {
                $sent++;
            }
        }

        return $sent;
    }

    private function reserve(int $userId, string $type, string $dedupeKey): bool
    {
        try {
            NotificationDedupe::create([
                'user_id' => $userId,
                'type' => $type,
                'dedupe_key' => mb_substr($dedupeKey, 0, 160),
                'sent_at' => now('UTC'),
            ]);

            return true;
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                return false;
            }

            report($exception);

            return false;
        }
    }
}
