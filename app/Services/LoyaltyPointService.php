<?php

namespace App\Services;

use App\Models\MposCust;
use App\Models\MposLoyaltyPoint;
use App\Models\MposLoyaltyRedemption;
use App\Models\MposOutlet;
use App\Models\MposSalesH;
use App\Models\MposSalesoffH;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Poin loyalty: dicatat per transaksi dari produk yang memiliki nilai poin (mpos_product.nloyalty_point).
 * Kunci member adalah nomor HP ternormalisasi, sehingga pelanggan yang sama di banyak outlet dalam satu
 * departemen berbagi saldo (outlet tanpa departemen memakai saldo sendiri). Poin tidak kedaluwarsa.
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
        if (! empty($transaction->nid_parent_transaction) || strtoupper((string) $transaction->csource) === 'OLSERA') {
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
     * Total poin: jumlah bersih item (qty - void - refund) dikali poin produk.
     */
    private function calculatePoints(string $detailTable, int $transactionId): float
    {
        $total = DB::table($detailTable)
            ->join('mpos_product', "{$detailTable}.nid_product", '=', 'mpos_product.nid')
            ->where("{$detailTable}.nid_transaction", $transactionId)
            ->where('mpos_product.nloyalty_point', '>', 0)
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
    }

    /**
     * Saldo poin satu nomor HP untuk cakupan departemen (atau outlet bila tanpa departemen).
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
     * Riwayat poin satu nomor HP (terbaru dulu).
     *
     * @return Collection<int, MposLoyaltyPoint>
     */
    public function historyFor(?string $phoneNorm, ?MposOutlet $outlet, int $limit = 100): Collection
    {
        if ($phoneNorm === null || $outlet === null) {
            return collect();
        }

        return $this->pointsQuery($phoneNorm, $outlet)
            ->orderByDesc('dtransaction')
            ->orderByDesc('nid')
            ->limit($limit)
            ->get();
    }

    private function pointsQuery(string $phoneNorm, MposOutlet $outlet): Builder
    {
        return $this->scopedQuery(MposLoyaltyPoint::query(), $outlet)->where('cphone_norm', $phoneNorm);
    }

    private function scopedQuery(Builder $query, MposOutlet $outlet): Builder
    {
        if (! empty($outlet->nid_dept)) {
            return $query->where('nid_dept', $outlet->nid_dept);
        }

        return $query->where('nid_outlet', $outlet->nid);
    }

    /**
     * Penukaran aktif dalam cakupan saldo yang sama. Tabel redemption tidak menyimpan departemen,
     * sehingga cakupan departemen diterjemahkan menjadi daftar outlet di departemen tersebut.
     */
    private function scopedRedemptionQuery(Builder $query, MposOutlet $outlet): Builder
    {
        $query->where('cstatus', MposLoyaltyRedemption::STATUS_ACTIVE);

        if (! empty($outlet->nid_dept)) {
            return $query->whereIn('nid_outlet', MposOutlet::query()->where('nid_dept', $outlet->nid_dept)->select('nid'));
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
