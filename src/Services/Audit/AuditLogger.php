<?php

namespace CoinSystem\Services\Audit;

use CoinSystem\Models\AuditLog;

class AuditLogger
{
    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    public function log(
        string $action,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $before = [],
        array $after = [],
        ?string $reason = null,
        ?int $actorId = null,
        string $actorKind = 'system',
    ): AuditLog {
        $user = function_exists('user') ? user() : null;

        return AuditLog::create([
            'actor_id' => $actorId ?? $user?->id,
            'actor_uuid' => $user?->uuid,
            'actor_kind' => $actorKind,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'before' => $before ?: null,
            'after' => $after ?: null,
            'reason' => $reason,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'created_at' => now('UTC'),
            'request_id' => function_exists('request') && request()->hasHeader('X-Request-Id')
                ? request()->header('X-Request-Id')
                : null,
        ]);
    }
}
