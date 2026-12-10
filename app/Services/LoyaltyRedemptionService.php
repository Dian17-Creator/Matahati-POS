<?php

namespace App\Services;

use App\Models\MposCust;
use App\Models\MposLoyaltyRedemption;
use App\Models\MposLoyaltyReward;
use App\Models\MposOutlet;
use App\Models\MposProduct;
use App\Models\MposSalesD;
use App\Models\MposSalesH;
use App\Models\MposSalesoffD;
use App\Models\MposSalesoffH;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Penukaran poin loyalty dengan reward (diskon atau produk gratis) pada transaksi POS.
 *
 * Saldo = poin didapat - penukaran berstatus ACTIVE. Penukaran ditulis per unit reward
 * (satu baris per unit) di mpos_loyalty_redemption, dan dibatalkan (REVERSED) saat transaksi
 * di-void/refund. Semua method yang menulis harus dipanggil di dalam DB transaction milik pemanggil.
 */
class LoyaltyRedemptionService
{
    public const MAX_UNITS_PER_TRANSACTION = 20;

    /** @var array<string, bool> */
    private static array $columnCache = [];

    public function __construct(private LoyaltyPointService $points) {}

    /**
     * Apakah semua kolom penukaran sudah tersedia: nid_reward, nseq, cclient_ref di tabel redemption,
     * dan penanda bis_reward di kedua tabel detail. Tanpa bis_reward, baris produk gratis tidak bisa dibedakan
     * dari item berbayar (menghasilkan poin dan tidak ikut disesuaikan saat void/refund per item).
     */
    public static function isRedemptionSupported(): bool
    {
        return static::hasTable('mpos_loyalty_redemption')
            && static::hasColumn('mpos_loyalty_redemption', 'nid_reward')
            && static::hasColumn('mpos_loyalty_redemption', 'nseq')
            && static::hasColumn('mpos_loyalty_redemption', 'cclient_ref')
            && static::detailHasRewardFlag('mpos_sales_d')
            && static::detailHasRewardFlag('mpos_sls_d');
    }

    /**
     * Apakah tabel detail punya penanda baris reward (bis_reward).
     */
    public static function detailHasRewardFlag(string $detailTable): bool
    {
        return static::hasColumn($detailTable, 'bis_reward');
    }

    public static function sourceFor(MposSalesH|MposSalesoffH $transaction): string
    {
        return $transaction instanceof MposSalesoffH
            ? MposLoyaltyRedemption::SOURCE_OFFLINE
            : MposLoyaltyRedemption::SOURCE_ONLINE;
    }

    /**
     * Reward aktif yang berlaku di outlet (dan departemennya).
     *
     * @return Builder<MposLoyaltyReward>
     */
    public function activeRewardsQuery(MposOutlet $outlet): Builder
    {
        $query = MposLoyaltyReward::query()
            ->where('bactive', true)
            ->where(function (Builder $q) use ($outlet): void {
                $q->whereNull('nid_outlet')->orWhere('nid_outlet', $outlet->nid);
            });

        if (! empty($outlet->nid_dept)) {
            return $query->where(function (Builder $q) use ($outlet): void {
                $q->whereNull('nid_dept')->orWhere('nid_dept', $outlet->nid_dept);
            });
        }

        return $query->whereNull('nid_dept');
    }

    /**
     * Daftar reward berikut status bisa-tidaknya ditukar untuk saldo tertentu.
     *
     * @return list<array<string, mixed>>
     */
    public function describeRewards(MposOutlet $outlet, float $balance): array
    {
        $rewards = $this->activeRewardsQuery($outlet)->orderBy('npoint_required')->orderBy('nid')->get();

        $products = MposProduct::query()
            ->whereIn('nid', $rewards->pluck('nid_product')->filter()->unique()->all())
            ->get(['nid', 'cname', 'cstatus'])
            ->keyBy('nid');

        $items = [];

        foreach ($rewards as $reward) {
            $reason = null;
            $product = $reward->ctype === MposLoyaltyReward::TYPE_PRODUCT ? $products->get($reward->nid_product) : null;

            if ($reward->ctype === MposLoyaltyReward::TYPE_PRODUCT
                && ($product === null || strtoupper((string) $product->cstatus) !== 'ACTIVE')
            ) {
                $reason = 'PRODUCT_UNAVAILABLE';
            } elseif ($balance + 0.0001 < (float) $reward->npoint_required) {
                $reason = 'INSUFFICIENT_POINTS';
            }

            $items[] = [
                'nid' => (int) $reward->nid,
                'cname' => $reward->cname,
                'ctype' => $reward->ctype,
                'npoint_required' => (float) $reward->npoint_required,
                'cdiscount_type' => $reward->cdiscount_type,
                'ndiscount_value' => $reward->ndiscount_value !== null ? (float) $reward->ndiscount_value : null,
                'nid_product' => $reward->nid_product !== null ? (int) $reward->nid_product : null,
                'nproduct_qty' => $reward->nproduct_qty !== null ? (float) $reward->nproduct_qty : null,
                'product_name' => $product?->cname,
                'redeemable' => $reason === null,
                'reason' => $reason,
            ];
        }

        return $items;
    }

    /**
     * Validasi dan hitung penukaran. Mengunci baris poin pelanggan (harus di dalam DB transaction)
     * sehingga dua penukaran bersamaan untuk nomor HP yang sama berjalan berurutan.
     *
     * @param  list<array{nid_reward: int, qty?: int|null, cnote?: string|null}>  $requests
     * @param  float  $discountBase  Dasar diskon: subtotal setelah voucher dan diskon manual.
     * @return array{
     *     units: list<array<string, mixed>>,
     *     discount: float,
     *     points: float,
     *     phone: string,
     *     customer_id: int,
     *     reward_rows: list<array<string, mixed>>,
     *     cost: float,
     *     quantities: array<int, int>,
     *     item_count: int
     * }
     *
     * @throws LoyaltyRedemptionException
     */
    public function plan(?MposCust $customer, MposOutlet $outlet, array $requests, float $discountBase): array
    {
        if (! static::isRedemptionSupported()) {
            throw new LoyaltyRedemptionException('REDEMPTION_NOT_READY', 'Fitur tebus poin belum aktif di server (kolom database belum disiapkan).', 503);
        }

        $phone = MposCust::normalizePhone($customer?->cphone);
        if ($customer === null || $phone === null) {
            throw new LoyaltyRedemptionException('NO_CUSTOMER_PHONE', 'Tebus poin membutuhkan pelanggan dengan nomor HP.');
        }

        // Satu unit tebusan = satu entri, urut sesuai permintaan, masing-masing dengan catatannya sendiri.
        $requestedUnits = [];
        $quantityByReward = [];
        foreach ($requests as $request) {
            $rewardId = (int) ($request['nid_reward'] ?? 0);
            $qty = max(1, (int) ($request['qty'] ?? 1));
            $note = isset($request['cnote']) ? trim((string) $request['cnote']) : '';

            for ($i = 0; $i < $qty; $i++) {
                $requestedUnits[] = ['reward_id' => $rewardId, 'note' => $note !== '' ? $note : null];
            }
            $quantityByReward[$rewardId] = ($quantityByReward[$rewardId] ?? 0) + $qty;
        }

        if (array_sum($quantityByReward) > self::MAX_UNITS_PER_TRANSACTION) {
            throw new LoyaltyRedemptionException('TOO_MANY_REWARDS', 'Jumlah reward per transaksi melebihi batas '.self::MAX_UNITS_PER_TRANSACTION.'.');
        }

        $this->points->lockBalanceRows($phone, $outlet);

        $rewards = MposLoyaltyReward::query()->whereIn('nid', array_keys($quantityByReward))->get()->keyBy('nid');
        $productIds = $rewards->pluck('nid_product')->filter()->unique()->all();
        $products = MposProduct::with(['category', 'recipes.ingredient'])
            ->whereIn('nid', $productIds)
            ->lockForUpdate()
            ->get()
            ->keyBy('nid');

        $totalPoints = 0.0;
        foreach ($quantityByReward as $rewardId => $qty) {
            $reward = $rewards->get($rewardId);
            $this->assertRewardUsable($reward, $outlet, $products);
            $totalPoints += (float) $reward->npoint_required * $qty;
        }

        $balance = $this->points->balanceFor($phone, $outlet);
        if ($balance + 0.0001 < $totalPoints) {
            throw new LoyaltyRedemptionException('INSUFFICIENT_POINTS', 'Poin tidak cukup untuk menukar reward yang dipilih.');
        }

        $remainingBase = max(0.0, $discountBase);
        $totalDiscount = 0.0;
        $units = [];
        $quantities = [];

        $seqByReward = [];

        foreach ($requestedUnits as $requested) {
            $reward = $rewards->get($requested['reward_id']);
            $seqByReward[$requested['reward_id']] = ($seqByReward[$requested['reward_id']] ?? 0) + 1;
            $discount = 0.0;
            $productQty = null;

            if ($reward->ctype === MposLoyaltyReward::TYPE_DISCOUNT) {
                $discount = $reward->cdiscount_type === MposLoyaltyReward::DISCOUNT_PERCENT
                    ? round($discountBase * ((float) $reward->ndiscount_value / 100), 2)
                    : (float) $reward->ndiscount_value;
                $discount = round(min($discount, $remainingBase), 2);
                $remainingBase -= $discount;
                $totalDiscount += $discount;
            } else {
                $productQty = max(1, (int) ceil((float) $reward->nproduct_qty));
                $quantities[(int) $reward->nid_product] = ($quantities[(int) $reward->nid_product] ?? 0) + $productQty;
            }

            $units[] = [
                'reward' => $reward,
                'nseq' => $seqByReward[$requested['reward_id']],
                'discount' => $discount,
                'product_qty' => $productQty,
                'note' => $requested['note'],
            ];
        }

        $unitCosts = $quantities === []
            ? []
            : app(RecipeStockService::class)->calculateUnitCosts($products->only(array_keys($quantities)), (int) $outlet->nid);

        $rewardRows = [];
        $cost = 0.0;
        $itemCount = 0;

        // Satu baris detail per unit tebusan produk, agar tiap unit bisa punya catatan sendiri.
        foreach ($units as $unit) {
            if ($unit['product_qty'] === null) {
                continue;
            }

            $productId = (int) $unit['reward']->nid_product;
            $product = $products->get($productId);
            $unitCost = (float) ($unitCosts[$productId] ?? 0.0);
            $qty = (int) $unit['product_qty'];

            $rewardRows[] = [
                'nid_product' => (int) $product->nid,
                'cname' => $product->cname,
                'nqty' => $qty,
                'nprice' => 0,
                'nsubtotal' => 0,
                'unit_cost' => $unitCost,
                'note' => $unit['note'],
            ];
            $cost += $unitCost * $qty;
            $itemCount += $qty;
        }

        return [
            'units' => $units,
            'discount' => round($totalDiscount, 2),
            'points' => round($totalPoints, 2),
            'phone' => $phone,
            'customer_id' => (int) $customer->nid,
            'reward_rows' => $rewardRows,
            'cost' => $cost,
            'quantities' => $quantities,
            'item_count' => $itemCount,
        ];
    }

    /**
     * Simpan baris penukaran untuk transaksi yang sudah dibuat.
     *
     * @param  array<string, mixed>  $plan  Hasil plan().
     * @return list<array<string, mixed>> Ringkasan penukaran untuk respons API.
     */
    public function persist(MposSalesH|MposSalesoffH $transaction, MposOutlet $outlet, array $plan, ?string $clientRef): array
    {
        $summary = [];

        foreach ($plan['units'] as $unit) {
            /** @var MposLoyaltyReward $reward */
            $reward = $unit['reward'];

            $redemption = MposLoyaltyRedemption::create([
                'ctransaction_source' => static::sourceFor($transaction),
                'nid_transaction' => (int) $transaction->nid,
                'cnotransaction' => $transaction->cnotransaction,
                'nid_customer' => $plan['customer_id'],
                'cphone_norm' => $plan['phone'],
                'nid_outlet' => (int) $outlet->nid,
                'nid_reward' => (int) $reward->nid,
                'nseq' => $unit['nseq'],
                'cclient_ref' => $clientRef,
                'cname_reward' => $reward->cname,
                'ctype' => $reward->ctype,
                'npoint_used' => (float) $reward->npoint_required,
                'ndiscount_amount' => $unit['discount'],
                'nid_product' => $reward->ctype === MposLoyaltyReward::TYPE_PRODUCT ? (int) $reward->nid_product : null,
                'nproduct_qty' => $unit['product_qty'],
                'cstatus' => MposLoyaltyRedemption::STATUS_ACTIVE,
                'dredeemed_at' => now(),
            ]);

            $summary[] = [
                'nid' => (int) $redemption->nid,
                'nid_reward' => (int) $reward->nid,
                'cname_reward' => $reward->cname,
                'ctype' => $reward->ctype,
                'npoint_used' => (float) $reward->npoint_required,
                'ndiscount_amount' => (float) $unit['discount'],
                'nid_product' => $redemption->nid_product,
                'nproduct_qty' => $unit['product_qty'],
            ];
        }

        return $summary;
    }

    /**
     * Ringkasan penukaran aktif satu transaksi (untuk respons API dan replay idempoten).
     *
     * @return list<array<string, mixed>>
     */
    public function summaryFor(MposSalesH|MposSalesoffH $transaction): array
    {
        if (! static::hasTable('mpos_loyalty_redemption')) {
            return [];
        }

        return MposLoyaltyRedemption::query()
            ->where('ctransaction_source', static::sourceFor($transaction))
            ->where('nid_transaction', $transaction->nid)
            ->where('cstatus', MposLoyaltyRedemption::STATUS_ACTIVE)
            ->orderBy('nid')
            ->get()
            ->map(fn (MposLoyaltyRedemption $row): array => [
                'nid' => (int) $row->nid,
                'nid_reward' => $row->getAttribute('nid_reward') !== null ? (int) $row->getAttribute('nid_reward') : null,
                'cname_reward' => $row->cname_reward,
                'ctype' => $row->ctype,
                'npoint_used' => (float) $row->npoint_used,
                'ndiscount_amount' => (float) $row->ndiscount_amount,
                'nid_product' => $row->nid_product,
                'nproduct_qty' => $row->nproduct_qty !== null ? (float) $row->nproduct_qty : null,
            ])
            ->all();
    }

    /**
     * Cari transaksi yang sudah memakai client_ref tertentu (retry dari aplikasi).
     */
    public function findTransactionByClientRef(string $clientRef): MposSalesH|MposSalesoffH|null
    {
        if (! static::isRedemptionSupported()) {
            return null;
        }

        $row = MposLoyaltyRedemption::query()
            ->where('cclient_ref', $clientRef)
            ->where('cstatus', MposLoyaltyRedemption::STATUS_ACTIVE)
            ->orderBy('nid')
            ->first();

        if ($row === null) {
            return null;
        }

        $headerClass = $row->ctransaction_source === MposLoyaltyRedemption::SOURCE_OFFLINE
            ? MposSalesoffH::class
            : MposSalesH::class;

        return $headerClass::find($row->nid_transaction);
    }

    /**
     * Batalkan semua penukaran aktif satu transaksi sehingga poin kembali penuh.
     */
    public function reverseForTransaction(MposSalesH|MposSalesoffH $transaction): int
    {
        if (! static::hasTable('mpos_loyalty_redemption')) {
            return 0;
        }

        return MposLoyaltyRedemption::query()
            ->where('ctransaction_source', static::sourceFor($transaction))
            ->where('nid_transaction', $transaction->nid)
            ->where('cstatus', MposLoyaltyRedemption::STATUS_ACTIVE)
            ->update([
                'cstatus' => MposLoyaltyRedemption::STATUS_REVERSED,
                'dreversed_at' => now(),
            ]);
    }

    /**
     * Tolak void/refund per item yang menyisakan item hasil tebus poin tanpa satu pun item berbayar.
     * Kalau dibiarkan, seluruh penukaran dibatalkan (poin kembali) sementara produk gratisnya masih tercatat
     * di transaksi. Kasir harus membatalkan item hasil tebus juga, atau memakai void/refund transaksi.
     *
     * Harus dipanggil setelah qty void/refund tersimpan dan sebelum commit.
     *
     * @throws LoyaltyRedemptionException
     */
    public function assertItemActionKeepsRewardsConsistent(MposSalesH|MposSalesoffH $transaction): void
    {
        $state = $this->itemState($transaction);

        if ($state === null || ! $state['had_paid_items'] || $state['paid_remaining'] > 0) {
            return;
        }

        if ($state['reward_remaining'] > 0) {
            throw new LoyaltyRedemptionException(
                'REWARD_ITEMS_REMAIN',
                'Item berbayar terakhir tidak dapat dibatalkan selama masih ada item hasil tebus poin. Batalkan juga item hasil tebus poin, atau gunakan void/refund transaksi.',
                422
            );
        }
    }

    /**
     * Sesuaikan penukaran setelah void/refund per item. Aman dipanggil berulang (idempoten):
     * - semua item berbayar habis → seluruh penukaran dibatalkan;
     * - baris reward produk yang qty-nya habis → penukaran yang berpasangan dengan baris itu dibatalkan.
     *
     * Baris reward dan penukaran produk dibuat berurutan dari rencana yang sama, sehingga baris reward ke-n
     * untuk satu produk berpasangan dengan penukaran produk ke-n (urut nid), apa pun status penukarannya.
     */
    public function reconcileAfterItemAction(MposSalesH|MposSalesoffH $transaction): void
    {
        $state = $this->itemState($transaction);

        if ($state === null) {
            return;
        }

        if ($state['had_paid_items'] && $state['paid_remaining'] <= 0) {
            $this->reverseForTransaction($transaction);

            return;
        }

        foreach ($state['reward_lines']->groupBy(fn ($line): int => (int) $line->nid_product) as $productId => $lines) {
            $redemptions = MposLoyaltyRedemption::query()
                ->where('ctransaction_source', static::sourceFor($transaction))
                ->where('nid_transaction', $transaction->nid)
                ->where('ctype', MposLoyaltyReward::TYPE_PRODUCT)
                ->where('nid_product', $productId)
                ->orderBy('nid')
                ->get()
                ->values();

            foreach ($lines->values() as $index => $line) {
                $redemption = $redemptions->get($index);

                if ($redemption === null
                    || $redemption->cstatus !== MposLoyaltyRedemption::STATUS_ACTIVE
                    || $state['remaining_of']($line) > 0
                ) {
                    continue;
                }

                $redemption->update([
                    'cstatus' => MposLoyaltyRedemption::STATUS_REVERSED,
                    'dreversed_at' => now(),
                ]);
            }
        }
    }

    /**
     * Keadaan item transaksi untuk penyesuaian penukaran, atau null bila fitur belum siap.
     *
     * @return array{
     *     had_paid_items: bool,
     *     paid_remaining: int,
     *     reward_remaining: int,
     *     reward_lines: Collection<int, mixed>,
     *     remaining_of: \Closure
     * }|null
     */
    private function itemState(MposSalesH|MposSalesoffH $transaction): ?array
    {
        $isOffline = $transaction instanceof MposSalesoffH;
        $detailClass = $isOffline ? MposSalesoffD::class : MposSalesD::class;
        $detailTable = $isOffline ? 'mpos_sls_d' : 'mpos_sales_d';

        if (! static::hasTable('mpos_loyalty_redemption') || ! static::detailHasRewardFlag($detailTable)) {
            return null;
        }

        $details = $detailClass::where('nid_transaction', $transaction->nid)->orderBy('nid')->get();

        $remainingOf = static fn ($detail): int => max(0, (int) $detail->nqty - (int) $detail->nqty_void - (int) $detail->nqty_refund);

        $paidLines = $details->filter(fn ($d): bool => ! (int) $d->bis_reward);
        $rewardLines = $details->filter(fn ($d): bool => (int) $d->bis_reward === 1);

        return [
            'had_paid_items' => $paidLines->sum(fn ($d): int => (int) $d->nqty) > 0,
            'paid_remaining' => (int) $paidLines->sum($remainingOf),
            'reward_remaining' => (int) $rewardLines->sum($remainingOf),
            'reward_lines' => $rewardLines,
            'remaining_of' => $remainingOf,
        ];
    }

    /**
     * @param  Collection<int, MposProduct>  $products
     *
     * @throws LoyaltyRedemptionException
     */
    private function assertRewardUsable(?MposLoyaltyReward $reward, MposOutlet $outlet, $products): void
    {
        if ($reward === null) {
            throw new LoyaltyRedemptionException('REWARD_NOT_FOUND', 'Reward tidak ditemukan.');
        }

        if (! $reward->bactive) {
            throw new LoyaltyRedemptionException('REWARD_INACTIVE', "Reward '{$reward->cname}' sudah tidak aktif.");
        }

        $outletMatches = $reward->nid_outlet === null || (int) $reward->nid_outlet === (int) $outlet->nid;
        $deptMatches = ! empty($outlet->nid_dept)
            ? ($reward->nid_dept === null || (int) $reward->nid_dept === (int) $outlet->nid_dept)
            : $reward->nid_dept === null;

        if (! $outletMatches || ! $deptMatches) {
            throw new LoyaltyRedemptionException('REWARD_NOT_IN_OUTLET', "Reward '{$reward->cname}' tidak berlaku di outlet ini.");
        }

        if ($reward->ctype === MposLoyaltyReward::TYPE_PRODUCT) {
            $product = $products->get($reward->nid_product);

            if ($product === null || strtoupper((string) $product->cstatus) !== 'ACTIVE') {
                throw new LoyaltyRedemptionException('PRODUCT_UNAVAILABLE', "Produk reward '{$reward->cname}' tidak tersedia.");
            }
        }
    }

    private static function hasTable(string $table): bool
    {
        return static::$columnCache["t:{$table}"] ??= Schema::hasTable($table);
    }

    private static function hasColumn(string $table, string $column): bool
    {
        return static::$columnCache["c:{$table}.{$column}"] ??= Schema::hasColumn($table, $column);
    }
}
