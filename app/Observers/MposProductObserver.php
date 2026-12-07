<?php

namespace App\Observers;

use App\Models\MposProduct;
use App\Services\DepartmentStockSyncService;

class MposProductObserver
{
    public function __construct(private readonly DepartmentStockSyncService $stockSyncService)
    {
    }

    /**
     * Handle the MposProduct "created" event.
     */
    public function created(MposProduct $product): void
    {
        if (DepartmentStockSyncService::isSyncing()) {
            return;
        }

        $this->stockSyncService->syncOnCreate($product);
    }

    /**
     * Handle the MposProduct "updated" event.
     */
    public function updated(MposProduct $product): void
    {
        if (DepartmentStockSyncService::isSyncing()) {
            return;
        }

        if (! $product->wasChanged('nqty')) {
            return;
        }

        $oldQty = (int) ($product->getOriginal('nqty') ?? 0);
        $newQty = (int) ($product->nqty ?? 0);
        $delta = $newQty - $oldQty;

        if ($delta !== 0) {
            $this->stockSyncService->syncDelta($product, $delta);
        }
    }
}
