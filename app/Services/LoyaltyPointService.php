<?php

namespace App\Services;

use App\Models\MposCust;
use App\Models\MposLoyaltyPoint;
use App\Models\MposLoyaltySetting;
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
 * Kunci member adalah nomor HP ternormalisasi, sehingga pelanggan yang sama di banyak outlet berbagi saldo
 * sesuai cakupan (outlet, departemen, atau semua outlet).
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
        $setting = $outlet ? $this->resolveSetting($outlet) : null;
        $isActive = $setting === null || $setting->bactive;

        if ($phone !== null && $outlet !== null && $isActive
            && in_array($transaction->cstatus, [MposSalesH::STATUS_PAID, MposSalesH::STATUS_COMPLETED], true)
            && ! $this->isFullyReversed($headerTable, (int) $transaction->nid)
        ) {
            $points = $this->calculatePoints($detailTable, (int) $transaction->nid);
        }

        if ($existing === null && $points <= 0.0) {
            return;
        }

        $expiredAt = $setting?->nexpiry_months
            ? now()->parse($transaction->dtransaction)->addMonths((int) $setting->nexpiry_months)->toDateString()
            : null;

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
                'dexpired_at' => $expiredAt,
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
     * Pengaturan yang berlaku: khusus outlet, lalu departemen, lalu semua outlet. Null berarti belum diatur.
     */
    public function resolveSetting(MposOutlet $outlet): ?MposLoyaltySetting
    {
        $setting = MposLoyaltySetting::where('cscope', MposLoyaltySetting::SCOPE_OUTLET)
            ->where('nid_outlet', $outlet->nid)
            ->first();

        if ($setting === null && ! empty($outlet->nid_dept)) {
            $setting = MposLoyaltySetting::where('cscope', MposLoyaltySetting::SCOPE_DEPARTMENT)
                ->where('nid_dept', $outlet->nid_dept)
                ->first();
        }

        return $setting ?? MposLoyaltySetting::where('cscope', MposLoyaltySetting::SCOPE_ALL)->first();
    }

    /**
     * Cakupan saldo poin untuk sebuah outlet. Bawaan: per departemen.
     */
    public function poolScopeFor(MposOutlet $outlet): string
    {
        return $this->resolveSetting($outlet)?->cscope ?? MposLoyaltySetting::SCOPE_DEPARTMENT;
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
     * Saldo poin satu nomor HP untuk cakupan outlet tertentu.
     */
    public function balanceFor(?string $phoneNorm, ?MposOutlet $outlet): float
    {
        if ($phoneNorm === null || $outlet === null) {
            return 0.0;
        }

        return $this->balanceFromQuery($this->pointsQuery($phoneNorm, $outlet));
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

            $rows = $this->scopedQuery(MposLoyaltyPoint::query(), $outlet)
                ->whereIn('cphone_norm', array_values(array_unique($phonesByCustomer)))
                ->get(['cphone_norm', 'npoint_earned', 'npoint_redeemed', 'dexpired_at']);

            $byPhone = $rows->groupBy('cphone_norm')->map(fn (Collection $items): float => $this->sumBalance($items));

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
        $scope = $this->poolScopeFor($outlet);

        if ($scope === MposLoyaltySetting::SCOPE_ALL) {
            return $query;
        }

        if ($scope === MposLoyaltySetting::SCOPE_DEPARTMENT && ! empty($outlet->nid_dept)) {
            return $query->where('nid_dept', $outlet->nid_dept);
        }

        return $query->where('nid_outlet', $outlet->nid);
    }

    private function balanceFromQuery(Builder $query): float
    {
        return $this->sumBalance($query->get(['npoint_earned', 'npoint_redeemed', 'dexpired_at']));
    }

    /**
     * @param  Collection<int, MposLoyaltyPoint>  $rows
     */
    private function sumBalance(Collection $rows): float
    {
        $today = now()->toDateString();

        $earned = $rows
            ->filter(fn (MposLoyaltyPoint $row): bool => $row->dexpired_at === null || $row->dexpired_at->toDateString() >= $today)
            ->sum(fn (MposLoyaltyPoint $row): float => (float) $row->npoint_earned);

        $redeemed = $rows->sum(fn (MposLoyaltyPoint $row): float => (float) $row->npoint_redeemed);

        return round(max(0.0, $earned - $redeemed), 2);
    }
}
