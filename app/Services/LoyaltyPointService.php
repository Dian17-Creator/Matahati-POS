<?php

namespace App\Services;

use App\Models\MposCust;
use App\Models\MposLoyaltyPoint;
use App\Models\MposLoyaltyRedemption;
use App\Models\MposOutlet;
use App\Models\MposSalesH;
use App\Models\MposSalesoffH;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Poin loyalty: dicatat per transaksi dari produk yang memiliki nilai poin (mpos_product.nloyalty_point).
 * Kunci member adalah nomor HP ternormalisasi, sehingga pelanggan yang sama di banyak outlet dalam satu
 * bisnis (mpos_business) berbagi saldo (outlet tanpa bisnis memakai saldo sendiri). Poin tidak kedaluwarsa.
 * Saldo = total poin didapat dikurangi penukaran reward berstatus ACTIVE (mpos_loyalty_redemption).
 */
class LoyaltyPointService
{
    /**
     * Hitung ulang poin satu transaksi dan simpan ke riwayat. Aman dipanggil berulang (idempoten).
     * Tidak pernah melempar error agar alur transaksi POS tidak terganggu.
     */
    public function syncTransactionSafely(MposSalesH|MposSalesoffH $transaction): void
    {
        try {
            $this->syncTransaction($transaction);
        } catch (Throwable $e) {
            Log::error('Gagal sinkron poin loyalty: '.$e->getMessage(), [
                'exception' => $e,
                'cnotransaction' => $transaction->cnotransaction ?? null,
            ]);
        }
    }

    public function syncTransaction(MposSalesH|MposSalesoffH $transaction): void
    {
        if (! empty($transaction->nid_parent_transaction)) {
            return;
        }

        $isOffline = $transaction instanceof MposSalesoffH;
        $headerTable = $isOffline ? 'mpos_sls_h' : 'mpos_sales_h';
        $detailTable = $isOffline ? 'mpos_sls_d' : 'mpos_sales_d';
        $source = $isOffline ? MposLoyaltyPoint::SOURCE_OFFLINE : MposLoyaltyPoint::SOURCE_ONLINE;

        $existing = MposLoyaltyPoint::where('ctransaction_source', $source)
            ->where('nid_transaction', $transaction->nid)
            ->first();

        $customer = $transaction->nid_customer ? MposCust::find($transaction->nid_customer) : null;
        $phone = MposCust::normalizePhone($customer?->cphone);
        $outlet = MposOutlet::find($transaction->nid_outlet);

        $points = 0.0;

        if ($phone !== null && $outlet !== null
            && in_array($transaction->cstatus, [MposSalesH::STATUS_PAID, MposSalesH::STATUS_COMPLETED], true)
            && ! $this->isFullyReversed($headerTable, (int) $transaction->nid)
            && ! $this->isCoveredByOpeningBalance($transaction, $phone, $outlet)
        ) {
            $points = $this->calculatePoints($detailTable, (int) $transaction->nid);
        }

        if ($existing === null && $points <= 0.0) {
            return;
        }

        MposLoyaltyPoint::updateOrCreate(
            ['ctransaction_source' => $source, 'nid_transaction' => (int) $transaction->nid],
            [
                'cphone_norm' => $phone ?? ($existing?->cphone_norm ?? ''),
                'nid_customer' => $customer?->nid ?? $existing?->nid_customer,
                'nid_outlet' => (int) $transaction->nid_outlet,
                'nid_dept' => $outlet?->nid_dept,
                'cnotransaction' => $transaction->cnotransaction,
                'ctype' => MposLoyaltyPoint::TYPE_TRANSACTION,
                'npoint_earned' => $points,
                'dtransaction' => $transaction->dtransaction ?? now(),
            ]
        );
    }

    /**
     * Transaksi import Olsera sebelum saldo awal dibuat sudah terhitung di saldo tersebut.
     */
    private function isCoveredByOpeningBalance(MposSalesH|MposSalesoffH $transaction, string $phoneNorm, MposOutlet $outlet): bool
    {
        if (strtoupper((string) $transaction->csource) !== 'OLSERA') {
            return false;
        }

        $openingBalance = $this->pointsQuery($phoneNorm, $outlet)->where('ctype', 'IMPORT')->first();

        return $openingBalance !== null
            && Carbon::parse($transaction->dtransaction)->lessThanOrEqualTo($openingBalance->dtransaction);
    }

    /**
     * Nolkan poin transaksi import Olsera yang sudah tercakup saldo awal yang baru disimpan.
     */
    private function clearImportedPointsCoveredByOpeningBalance(string $phoneNorm, MposOutlet $outlet): void
    {
        foreach ([
            MposLoyaltyPoint::SOURCE_ONLINE => MposSalesH::class,
            MposLoyaltyPoint::SOURCE_OFFLINE => MposSalesoffH::class,
        ] as $source => $headerModel) {
            $this->pointsQuery($phoneNorm, $outlet)
                ->where('ctransaction_source', $source)
                ->where('dtransaction', '<=', now())
                ->whereIn('nid_transaction', $headerModel::query()->where('csource', 'OLSERA')->select('nid'))
                ->update(['npoint_earned' => 0]);
        }
    }

    /**
     * Total poin: jumlah bersih item (qty - void - refund) dikali poin produk.
     */
    private function calculatePoints(string $detailTable, int $transactionId): float
    {
        $query = DB::table($detailTable)
            ->join('mpos_product', "{$detailTable}.nid_product", '=', 'mpos_product.nid')
            ->where("{$detailTable}.nid_transaction", $transactionId)
            ->where('mpos_product.nloyalty_point', '>', 0);

        // Item hasil tebus poin tidak menghasilkan poin.
        if (LoyaltyRedemptionService::detailHasRewardFlag($detailTable)) {
            $query->where("{$detailTable}.bis_reward", 0);
        }

        $total = $query
            ->selectRaw("COALESCE(SUM(GREATEST(0, {$detailTable}.nqty - {$detailTable}.nqty_void - {$detailTable}.nqty_refund) * mpos_product.nloyalty_point), 0) as total_points")
            ->value('total_points');

        return round((float) $total, 2);
    }

    private function isFullyReversed(string $headerTable, int $transactionId): bool
    {
        return DB::table($headerTable)
            ->where('nid_parent_transaction', $transactionId)
            ->where(function ($q): void {
                $q->where('cnotransaction', 'like', '%-VOID')
                    ->orWhere('cnotransaction', 'like', '%-REFUND');
            })
            ->exists();
    }

    /**
     * Set saldo awal hasil import. Satu baris IMPORT per nomor HP per cakupan
     * pool, sehingga import ulang (atau outlet lain di pool yang sama)
     * menimpa nilainya, bukan menambah.
     */
    public function setOpeningBalance(MposCust $customer, float $points): void
    {
        $phone = MposCust::normalizePhone($customer->cphone);
        $outlet = $customer->nid_outlet ? MposOutlet::find((int) $customer->nid_outlet) : null;

        if ($phone === null || $outlet === null || $points < 0) {
            return;
        }

        $existing = $this->pointsQuery($phone, $outlet)->where('ctype', 'IMPORT')->first();

        if ($existing === null && $points <= 0.0) {
            return;
        }

        MposLoyaltyPoint::updateOrCreate(
            ['nid' => $existing?->nid ?? 0],
            [
                'cphone_norm' => $phone,
                'nid_customer' => $customer->nid,
                'nid_outlet' => (int) $outlet->nid,
                'nid_dept' => $outlet->nid_dept,
                'ctype' => 'IMPORT',
                'npoint_earned' => $points,
                'dtransaction' => now(),
                'cnote' => 'Saldo awal import pelanggan',
            ]
        );

        $this->clearImportedPointsCoveredByOpeningBalance($phone, $outlet);
    }

    /**
     * Saldo poin satu nomor HP untuk cakupan bisnis (atau outlet bila tanpa bisnis).
     */
    public function balanceFor(?string $phoneNorm, ?MposOutlet $outlet): float
    {
        if ($phoneNorm === null || $outlet === null) {
            return 0.0;
        }

        $redeemedByReward = (float) $this->scopedRedemptionQuery(MposLoyaltyRedemption::query(), $outlet)
            ->where('cphone_norm', $phoneNorm)
            ->sum('npoint_used');

        return $this->balanceFromQuery($this->pointsQuery($phoneNorm, $outlet), $redeemedByReward);
    }

    /**
     * Saldo poin untuk banyak pelanggan sekaligus (halaman daftar).
     *
     * @param  Collection<int, MposCust>  $customers
     * @return array<int, float> Saldo per ID pelanggan.
     */
    public function balancesForCustomers(Collection $customers): array
    {
        $balances = [];

        foreach ($customers->groupBy('nid_outlet') as $outletId => $group) {
            $outlet = $outletId ? MposOutlet::find((int) $outletId) : null;
            $phonesByCustomer = [];

            foreach ($group as $customer) {
                $phone = MposCust::normalizePhone($customer->cphone);
                $balances[(int) $customer->nid] = 0.0;
                if ($phone !== null) {
                    $phonesByCustomer[(int) $customer->nid] = $phone;
                }
            }

            if ($outlet === null || $phonesByCustomer === []) {
                continue;
            }

            $phones = array_values(array_unique($phonesByCustomer));

            $rows = $this->scopedQuery(MposLoyaltyPoint::query(), $outlet)
                ->whereIn('cphone_norm', $phones)
                ->get(['cphone_norm', 'npoint_earned', 'npoint_redeemed']);

            $redeemedByPhone = $this->scopedRedemptionQuery(MposLoyaltyRedemption::query(), $outlet)
                ->whereIn('cphone_norm', $phones)
                ->selectRaw('cphone_norm, SUM(npoint_used) as total_used')
                ->groupBy('cphone_norm')
                ->pluck('total_used', 'cphone_norm');

            $byPhone = $rows->groupBy('cphone_norm')->map(
                fn (Collection $items, string $phone): float => $this->sumBalance($items, (float) ($redeemedByPhone[$phone] ?? 0.0))
            );

            foreach ($phonesByCustomer as $customerId => $phone) {
                $balances[$customerId] = (float) ($byPhone[$phone] ?? 0.0);
            }
        }

        return $balances;
    }

    /**
     * Riwayat poin satu nomor HP (terbaru dulu): poin didapat digabung dengan penukaran reward.
     * Penukaran yang dibatalkan tetap tampil, tetapi tidak mengurangi poin.
     *
     * @return Collection<int, object{dtransaction: ?Carbon, cnotransaction: ?string, npoint_earned: float, npoint_redeemed: float, keterangan: ?string, is_reversed: bool, npoint_returned: float, reversal_number: ?string}>
     */
    public function historyFor(?string $phoneNorm, ?MposOutlet $outlet, int $limit = 100): Collection
    {
        if ($phoneNorm === null || $outlet === null) {
            return collect();
        }

        $earned = $this->pointsQuery($phoneNorm, $outlet)
            ->orderByDesc('dtransaction')
            ->orderByDesc('nid')
            ->limit($limit)
            ->get()
            ->map(fn (MposLoyaltyPoint $row): object => (object) [
                'dtransaction' => $row->dtransaction,
                'cnotransaction' => $row->cnotransaction,
                'npoint_earned' => (float) $row->npoint_earned,
                'npoint_redeemed' => (float) $row->npoint_redeemed,
                'keterangan' => $row->cnote,
                'is_reversed' => false,
                'npoint_returned' => 0.0,
                'source' => $row->ctransaction_source,
                'transaction_id' => $row->nid_transaction ? (int) $row->nid_transaction : null,
            ]);

        $redeemed = $this->scopedRedemptionQuery(MposLoyaltyRedemption::query(), $outlet, onlyActive: false)
            ->where('cphone_norm', $phoneNorm)
            ->orderByDesc('dredeemed_at')
            ->orderByDesc('nid')
            ->limit($limit)
            ->get()
            ->map(function (MposLoyaltyRedemption $row): object {
                $isReversed = $row->cstatus === MposLoyaltyRedemption::STATUS_REVERSED;

                return (object) [
                    'dtransaction' => $row->dredeemed_at,
                    'cnotransaction' => $row->cnotransaction,
                    'npoint_earned' => 0.0,
                    'npoint_redeemed' => $isReversed ? 0.0 : (float) $row->npoint_used,
                    'keterangan' => 'Tukar: '.$row->cname_reward,
                    'is_reversed' => $isReversed,
                    'npoint_returned' => $isReversed ? (float) $row->npoint_used : 0.0,
                    'source' => $row->ctransaction_source,
                    'transaction_id' => (int) $row->nid_transaction,
                ];
            });

        $entries = $earned->concat($redeemed);
        $reversalNumbers = $this->reversalNumbersFor($entries);

        return $entries
            ->map(fn (object $entry): object => $this->describeReversal($entry, $reversalNumbers))
            ->sortByDesc(fn (object $entry): int => $entry->dtransaction?->getTimestamp() ?? 0)
            ->take($limit)
            ->values();
    }

    /**
     * Nomor transaksi void/refund (misalnya 5BD...-VOID) untuk transaksi asal yang dibatalkan penuh.
     *
     * @param  Collection<int, object>  $entries
     * @return array<string, string> Nomor pembatalan dengan kunci "SUMBER:id transaksi asal".
     */
    private function reversalNumbersFor(Collection $entries): array
    {
        $numbers = [];

        foreach ([
            MposLoyaltyPoint::SOURCE_ONLINE => 'mpos_sales_h',
            MposLoyaltyPoint::SOURCE_OFFLINE => 'mpos_sls_h',
        ] as $source => $headerTable) {
            $transactionIds = $entries
                ->where('source', $source)
                ->pluck('transaction_id')
                ->filter()
                ->unique()
                ->all();

            if ($transactionIds === []) {
                continue;
            }

            DB::table($headerTable)
                ->whereIn('nid_parent_transaction', $transactionIds)
                ->where(function ($q): void {
                    $q->where('cnotransaction', 'like', '%-VOID')
                        ->orWhere('cnotransaction', 'like', '%-REFUND');
                })
                ->orderBy('nid')
                ->get(['nid_parent_transaction', 'cnotransaction'])
                ->each(function (object $header) use (&$numbers, $source): void {
                    $numbers[$source.':'.$header->nid_parent_transaction] ??= $header->cnotransaction;
                });
        }

        return $numbers;
    }

    /**
     * Beri keterangan singkat dan nomor void/refund (reversal_number) pada baris yang terdampak pembatalan.
     * Baris poin didapat yang nilainya sudah menjadi 0 karena transaksinya dibatalkan juga dijelaskan.
     *
     * @param  array<string, string>  $reversalNumbers
     */
    private function describeReversal(object $entry, array $reversalNumbers): object
    {
        $reversalNumber = $reversalNumbers[$entry->source.':'.$entry->transaction_id] ?? null;
        $isEarnedRowCancelled = ! $entry->is_reversed && $entry->npoint_earned <= 0.0 && $entry->npoint_redeemed <= 0.0 && $reversalNumber !== null;

        $entry->reversal_number = null;

        if ($isEarnedRowCancelled) {
            $entry->is_reversed = true;
            $entry->keterangan = 'Poin dibatalkan';
            $entry->reversal_number = $reversalNumber;
        } elseif ($entry->is_reversed) {
            $entry->keterangan .= ' (dikembalikan)';
            $entry->reversal_number = $reversalNumber;
        }

        return $entry;
    }

    /**
     * Kunci baris poin satu nomor HP (cakupan bisnis/outlet) agar penukaran bersamaan berjalan berurutan.
     * Harus dipanggil di dalam DB transaction.
     */
    public function lockBalanceRows(string $phoneNorm, MposOutlet $outlet): void
    {
        $this->pointsQuery($phoneNorm, $outlet)->lockForUpdate()->get(['nid']);
    }

    private function pointsQuery(string $phoneNorm, MposOutlet $outlet): Builder
    {
        return $this->scopedQuery(MposLoyaltyPoint::query(), $outlet)->where('cphone_norm', $phoneNorm);
    }

    /**
     * Cakupan saldo = semua outlet dalam bisnis yang sama (outlet tanpa bisnis memakai saldo sendiri).
     */
    private function scopedQuery(Builder $query, MposOutlet $outlet): Builder
    {
        return $this->limitToOutletsInScope($query, $outlet);
    }

    /**
     * Penukaran dalam cakupan saldo yang sama (hanya yang aktif, kecuali $onlyActive false untuk riwayat).
     */
    private function scopedRedemptionQuery(Builder $query, MposOutlet $outlet, bool $onlyActive = true): Builder
    {
        if ($onlyActive) {
            $query->where('cstatus', MposLoyaltyRedemption::STATUS_ACTIVE);
        }

        return $this->limitToOutletsInScope($query, $outlet);
    }

    private function limitToOutletsInScope(Builder $query, MposOutlet $outlet): Builder
    {
        if (! empty($outlet->nid_business)) {
            return $query->whereIn('nid_outlet', MposOutlet::query()->where('nid_business', $outlet->nid_business)->select('nid'));
        }

        return $query->where('nid_outlet', $outlet->nid);
    }

    private function balanceFromQuery(Builder $query, float $redeemedByReward = 0.0): float
    {
        return $this->sumBalance($query->get(['npoint_earned', 'npoint_redeemed']), $redeemedByReward);
    }

    /**
     * @param  Collection<int, MposLoyaltyPoint>  $rows
     * @param  float  $redeemedByReward  Total poin yang sudah ditukar dengan reward (redemption ACTIVE).
     */
    private function sumBalance(Collection $rows, float $redeemedByReward = 0.0): float
    {
        $earned = $rows->sum(fn (MposLoyaltyPoint $row): float => (float) $row->npoint_earned);

        $redeemedLegacy = $rows->sum(fn (MposLoyaltyPoint $row): float => (float) $row->npoint_redeemed);

        return round(max(0.0, $earned - $redeemedLegacy - $redeemedByReward), 2);
    }
}
