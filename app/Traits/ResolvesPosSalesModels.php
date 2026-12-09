<?php

namespace App\Traits;

use App\Models\MposSalesD;
use App\Models\MposSalesH;
use App\Models\MposSalesoffD;
use App\Models\MposSalesoffH;
use App\Models\MposTaxSetting;

trait ResolvesPosSalesModels
{
    /**
     * Pasangan model header & detail penjualan untuk kategori transaksi (ONLINE / OFFLINE).
     *
     * @return array{0: class-string<MposSalesH|MposSalesoffH>, 1: class-string<MposSalesD|MposSalesoffD>}
     */
    protected function modelClassesForCategory(string $category): array
    {
        if (strtoupper($category) === MposTaxSetting::CATEGORY_OFFLINE) {
            return [MposSalesoffH::class, MposSalesoffD::class];
        }

        return [MposSalesH::class, MposSalesD::class];
    }
}
