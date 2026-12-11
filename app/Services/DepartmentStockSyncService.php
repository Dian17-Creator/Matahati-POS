<?php

namespace App\Services;

use App\Models\MposOutlet;
use App\Models\MposProduct;
use Illuminate\Support\Facades\DB;

class DepartmentStockSyncService
{
    /**
     * Prevent recursive observer calls when updating sibling outlet products.
     */
    private static bool $isSyncing = false;

    /**
     * Check whether stock synchronization is currently in progress.
     */
    public static function isSyncing(): bool
    {
        return self::$isSyncing;
    }

    /**
     * Apply a stock delta to all sibling outlets sharing the same nid_dept.
     */
    public function syncDelta(MposProduct $product, int $delta): void
    {
        if (self::$isSyncing || $delta === 0 || ! $product->isSharingStock()) {
            return;
        }

        $outletId = (int) ($product->nid_outlet ?? 0);
        $productName = trim((string) ($product->cname ?? ''));
        if ($outletId <= 0 || $productName === '') {
            return;
        }

        $siblingOutletIds = $this->getSiblingOutletIds($outletId);
        if (empty($siblingOutletIds)) {
            return;
        }

        $upperName = mb_strtoupper($productName);

        $unit = $product->csatuan ?? null;

        $applySync = function () use ($siblingOutletIds, $upperName, $unit, $delta): void {
            $siblings = $this->matchingProductsQuery($upperName, $unit)
                ->whereIn('nid_outlet', $siblingOutletIds)
                ->lockForUpdate()
                ->get();

            if ($siblings->isEmpty()) {
                return;
            }

            self::$isSyncing = true;
            try {
                foreach ($siblings as $sibling) {
                    $sibling->nqty = (int) ($sibling->nqty ?? 0) + $delta;
                    $sibling->save();
                }
            } finally {
                self::$isSyncing = false;
            }
        };

        if (DB::transactionLevel() > 0) {
            $applySync();
        } else {
            DB::transaction($applySync);
        }
    }

    /**
     * Align a newly created product's stock with existing sibling outlet products in the same department.
     */
    public function syncOnCreate(MposProduct $product): void
    {
        if (self::$isSyncing || ! $product->isSharingStock()) {
            return;
        }

        $outletId = (int) ($product->nid_outlet ?? 0);
        $productName = trim((string) ($product->cname ?? ''));
        if ($outletId <= 0 || $productName === '') {
            return;
        }

        $siblingOutletIds = $this->getSiblingOutletIds($outletId);
        if (empty($siblingOutletIds)) {
            return;
        }

        $upperName = mb_strtoupper($productName);
        $currentQty = (int) ($product->nqty ?? 0);

        $sibling = $this->matchingProductsQuery($upperName, $product->csatuan ?? null)
            ->whereIn('nid_outlet', $siblingOutletIds)
            ->first();

        if (! $sibling) {
            return;
        }

        $siblingQty = (int) ($sibling->nqty ?? 0);
        if ($currentQty === $siblingQty) {
            return;
        }

        self::$isSyncing = true;
        try {
            if ($currentQty === 0 && $siblingQty !== 0) {
                $product->nqty = $siblingQty;
                $product->saveQuietly();
            } else {
                $delta = $currentQty - $siblingQty;
                self::$isSyncing = false;
                $this->syncDelta($product, $delta);
            }
        } finally {
            self::$isSyncing = false;
        }
    }

    /**
     * Perform an initial one-way stock sync from a source outlet to all sibling outlets in the same department.
     *
     * @return array{
     *     source_outlet: string,
     *     dept_id: int|null,
     *     sibling_outlets: array<int, string>,
     *     updated: int,
     *     already_synced: int,
     *     missing_in_siblings: array<int, array{outlet: string, product: string}>
     * }
     */
    public function syncInitialFromOutlet(int $sourceOutletId): array
    {
        $sourceOutlet = MposOutlet::findOrFail($sourceOutletId);
        $deptId = $sourceOutlet->nid_dept ? (int) $sourceOutlet->nid_dept : null;

        if (! $deptId) {
            return [
                'source_outlet' => (string) $sourceOutlet->cname,
                'dept_id' => null,
                'sibling_outlets' => [],
                'updated' => 0,
                'already_synced' => 0,
                'missing_in_siblings' => [],
            ];
        }

        $siblingOutlets = MposOutlet::query()
            ->where('nid_dept', $deptId)
            ->where('nid', '!=', $sourceOutletId)
            ->get();

        if ($siblingOutlets->isEmpty()) {
            return [
                'source_outlet' => (string) $sourceOutlet->cname,
                'dept_id' => $deptId,
                'sibling_outlets' => [],
                'updated' => 0,
                'already_synced' => 0,
                'missing_in_siblings' => [],
            ];
        }

        $sourceProducts = MposProduct::query()
            ->sharingStock()
            ->where('nid_outlet', $sourceOutletId)
            ->whereNotNull('cname')
            ->where('cname', '!=', '')
            ->get();

        $updated = 0;
        $alreadySynced = 0;
        $missingInSiblings = [];

        DB::transaction(function () use ($sourceProducts, $siblingOutlets, &$updated, &$alreadySynced, &$missingInSiblings): void {
            self::$isSyncing = true;
            try {
                foreach ($sourceProducts as $sourceProduct) {
                    $upperName = mb_strtoupper(trim((string) $sourceProduct->cname));
                    $sourceQty = (int) ($sourceProduct->nqty ?? 0);

                    foreach ($siblingOutlets as $siblingOutlet) {
                        $targets = $this->matchingProductsQuery($upperName, $sourceProduct->csatuan ?? null)
                            ->where('nid_outlet', $siblingOutlet->nid)
                            ->lockForUpdate()
                            ->get();

                        if ($targets->isEmpty()) {
                            $missingInSiblings[] = [
                                'outlet' => (string) $siblingOutlet->cname,
                                'product' => (string) $sourceProduct->cname,
                            ];

                            continue;
                        }

                        foreach ($targets as $target) {
                            if ((int) ($target->nqty ?? 0) === $sourceQty) {
                                $alreadySynced++;
                            } else {
                                $target->nqty = $sourceQty;
                                $target->save();
                                $updated++;
                            }
                        }
                    }
                }
            } finally {
                self::$isSyncing = false;
            }
        });

        return [
            'source_outlet' => (string) $sourceOutlet->cname,
            'dept_id' => $deptId,
            'sibling_outlets' => $siblingOutlets->pluck('cname')->map(fn ($name): string => (string) $name)->all(),
            'updated' => $updated,
            'already_synced' => $alreadySynced,
            'missing_in_siblings' => $missingInSiblings,
        ];
    }

    /**
     * Query produk gabungan dengan nama dan satuan yang sama (nama sama tetapi satuan beda dianggap produk berbeda).
     *
     * @return \Illuminate\Database\Eloquent\Builder<MposProduct>
     */
    private function matchingProductsQuery(string $upperName, ?string $unit): \Illuminate\Database\Eloquent\Builder
    {
        $query = MposProduct::query()
            ->sharingStock()
            ->whereRaw('UPPER(TRIM(cname)) = ?', [$upperName]);

        if (MposProduct::hasSatuanColumn()) {
            $query->whereRaw("UPPER(TRIM(COALESCE(csatuan, 'PCS'))) = ?", [mb_strtoupper(trim($unit ?: 'PCS'))]);
        }

        return $query;
    }

    /**
     * Find all other outlet IDs sharing the same nid_dept as the given outlet.
     *
     * @return array<int, int>
     */
    private function getSiblingOutletIds(int $outletId): array
    {
        $deptId = MposOutlet::query()
            ->where('nid', $outletId)
            ->value('nid_dept');

        if (! $deptId) {
            return [];
        }

        return MposOutlet::query()
            ->where('nid_dept', (int) $deptId)
            ->where('nid', '!=', $outletId)
            ->pluck('nid')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
