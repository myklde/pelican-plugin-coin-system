<?php

namespace CoinSystem\Services\Ledger;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class TransactionFeedService
{
    /**
     * Build a display feed in which billing ledger debits are grouped by
     * server and UTC billing day, while every other ledger entry remains
     * individual.
     *
     * The grouping is presentation-only: coin_billing_charges and
     * coin_ledger_entries are never modified.
     */
    public function feed(
        ?int $userId = null,
        ?int $serverId = null,
        string $type = '',
        ?string $from = null,
        ?string $to = null,
        int $perPage = 25,
    ): LengthAwarePaginator {
        $billing = null;
        $entries = null;

        if ($type === '' || $type === 'billing') {
            $billing = $this->billingGroups($userId, $serverId, $from, $to);
        }

        if ($type === '' || $type !== 'billing') {
            $entries = $this->entries($userId, $serverId, $type, $from, $to);
        }

        $query = match (true) {
            $billing !== null && $entries !== null => $billing->unionAll($entries),
            $billing !== null => $billing,
            $entries !== null => $entries,
            default => DB::table('coin_ledger_entries')->selectRaw('1 as entry_type')->whereRaw('1 = 0'),
        };

        $paginator = DB::query()
            ->fromSub($query, 'transaction_feed')
            ->orderByDesc('sort_at')
            ->orderByDesc('entry_id')
            ->paginate($perPage);

        return $paginator->through(function (object $row): array {
            $data = (array) $row;
            $data['amount_micros'] = (int) ($data['amount_micros'] ?? 0);
            $data['balance_after_micros'] = $data['balance_after_micros'] !== null ? (int) $data['balance_after_micros'] : null;
            $data['minute_count'] = (int) ($data['minute_count'] ?? 0);
            $data['is_billing'] = ($data['entry_type'] ?? '') === 'billing';
            $data['sort_at'] = isset($data['sort_at']) ? CarbonImmutable::parse((string) $data['sort_at'], 'UTC') : null;
            $data['created_at'] = isset($data['created_at']) ? CarbonImmutable::parse((string) $data['created_at'], 'UTC') : null;
            $data['meta'] = is_string($data['meta'] ?? null) ? (json_decode($data['meta'], true) ?: []) : (is_array($data['meta'] ?? null) ? $data['meta'] : []);
            $data['server_name'] = $data['server_name'] ?: ($data['server_uuid'] ? 'Server ' . substr((string) $data['server_uuid'], 0, 8) : null);

            return $data;
        });
    }

    private function billingGroups(?int $userId, ?int $serverId, ?string $from, ?string $to): Builder
    {
        // First group charges by ledger transaction and UTC usage day. A
        // normal billing transaction covers one server/day, so its exact
        // ledger amount is used. If an older catch-up transaction spans
        // multiple days, its amount is split proportionally across those day
        // groups. The outer query then merges all transactions of a server/day
        // into the single visible row.
        $chargeDays = DB::table('coin_billing_charges as c')
            ->join('coin_ledger_tx as t', 't.id', '=', 'c.ledger_tx_id')
            ->leftJoin('servers as s', 's.id', '=', 'c.server_id')
            ->whereNotNull('c.ledger_tx_id')
            ->when($userId !== null, fn (Builder $builder) => $builder->where('c.owner_id', $userId))
            ->when($serverId !== null, fn (Builder $builder) => $builder->where('c.server_id', $serverId))
            ->when($from !== null && $from !== '', fn (Builder $builder) => $builder->whereDate('c.minute_at', '>=', $from))
            ->when($to !== null && $to !== '', fn (Builder $builder) => $builder->whereDate('c.minute_at', '<=', $to))
            ->selectRaw('c.ledger_tx_id')
            ->addSelect('c.server_id', 'c.server_uuid')
            ->selectRaw('DATE(c.minute_at) as day')
            ->selectRaw('MAX(c.minute_at) as sort_at')
            ->selectRaw('MAX(t.amount_micros) as tx_amount')
            ->selectRaw('SUM(c.total_micros) as charge_sum')
            ->selectRaw('COUNT(*) as minute_count')
            ->selectRaw('COUNT(*) OVER (PARTITION BY c.ledger_tx_id) as tx_day_groups')
            ->selectRaw('SUM(SUM(c.total_micros)) OVER (PARTITION BY c.ledger_tx_id) as tx_charge_total')
            ->selectRaw('MAX(s.name) as server_name')
            ->selectRaw('MAX(t.username) as username')
            ->selectRaw('MAX(c.created_at) as created_at')
            ->groupBy('c.ledger_tx_id', 'c.server_id', 'c.server_uuid', DB::raw('DATE(c.minute_at)'));

        // Older audit/test data can contain a billing ledger transaction with
        // no linked charge row. Include it in the same server/day group so the
        // visible day total stays exactly equal to the wallet debits.
        $orphanTransactions = DB::table('coin_ledger_tx as t')
            ->leftJoin('coin_billing_charges as c', 'c.ledger_tx_id', '=', 't.id')
            ->leftJoin('servers as s', 's.id', '=', 't.server_id')
            ->where('t.type', 'billing')
            ->whereNull('c.id')
            ->when($userId !== null, fn (Builder $builder) => $builder->where('t.user_id', $userId))
            ->when($serverId !== null, fn (Builder $builder) => $builder->where('t.server_id', $serverId))
            ->when($from !== null && $from !== '', fn (Builder $builder) => $builder->whereDate('t.created_at', '>=', $from))
            ->when($to !== null && $to !== '', fn (Builder $builder) => $builder->whereDate('t.created_at', '<=', $to))
            ->selectRaw('t.id as ledger_tx_id')
            ->addSelect('t.server_id', 't.server_uuid')
            ->selectRaw('DATE(t.created_at) as day')
            ->selectRaw('t.created_at as sort_at')
            ->selectRaw('t.amount_micros as tx_amount')
            ->selectRaw('0 as charge_sum')
            ->selectRaw('0 as minute_count')
            ->selectRaw('1 as tx_day_groups')
            ->selectRaw('0 as tx_charge_total')
            ->selectRaw('s.name as server_name')
            ->selectRaw('t.username as username')
            ->selectRaw('t.created_at as created_at');

        $inner = $chargeDays->unionAll($orphanTransactions);

        return DB::query()
            ->fromSub($inner, 'billing_days')
            ->selectRaw("'billing' as entry_type")
            ->selectRaw('MAX(ledger_tx_id) as entry_id')
            ->addSelect('server_id', 'server_uuid')
            ->addSelect('day')
            ->selectRaw('MAX(sort_at) as sort_at')
            ->selectRaw('SUM(CASE WHEN tx_day_groups = 1 THEN tx_amount ELSE ROUND(charge_sum * tx_amount / NULLIF(tx_charge_total, 0)) END) as amount_micros')
            ->selectRaw('NULL as balance_after_micros')
            ->selectRaw('SUM(minute_count) as minute_count')
            ->selectRaw("'billing' as tx_type")
            ->selectRaw('MAX(server_name) as server_name')
            ->selectRaw('MAX(username) as username')
            ->selectRaw('NULL as meta')
            ->selectRaw('MAX(created_at) as created_at')
            ->groupBy('server_id', 'server_uuid', 'day');
    }

    private function entries(?int $userId, ?int $serverId, string $type, ?string $from, ?string $to): Builder
    {
        return DB::table('coin_ledger_entries as e')
            ->join('coin_ledger_tx as t', 't.id', '=', 'e.tx_id')
            ->leftJoin('servers as s', 's.id', '=', 'e.server_id')
            ->where('t.type', '!=', 'billing')
            ->when($userId !== null, fn (Builder $builder) => $builder->where('e.user_id', $userId))
            ->when($serverId !== null, fn (Builder $builder) => $builder->where('e.server_id', $serverId))
            ->when($type !== '' && $type !== 'billing', fn (Builder $builder) => $builder->where('t.type', $type))
            ->when($from !== null && $from !== '', fn (Builder $builder) => $builder->whereDate('e.created_at', '>=', $from))
            ->when($to !== null && $to !== '', fn (Builder $builder) => $builder->whereDate('e.created_at', '<=', $to))
            ->selectRaw("'entry' as entry_type")
            ->addSelect('e.id as entry_id', 'e.server_id', 't.server_uuid')
            ->selectRaw('DATE(e.created_at) as day')
            ->addSelect('e.created_at as sort_at')
            ->addSelect('e.amount_micros as amount_micros')
            ->addSelect('e.balance_after_micros as balance_after_micros')
            ->selectRaw('0 as minute_count')
            ->addSelect('t.type as tx_type')
            ->addSelect('s.name as server_name')
            ->addSelect('t.username as username')
            ->addSelect('t.meta as meta')
            ->addSelect('e.created_at as created_at');
    }
}
