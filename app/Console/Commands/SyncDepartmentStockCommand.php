<?php

namespace App\Console\Commands;

use App\Services\DepartmentStockSyncService;
use Illuminate\Console\Command;

class SyncDepartmentStockCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stock:sync-department {source_outlet=5 : ID outlet sumber (default: 5 - Matahati Blitar)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Samakan stok awal produk ke semua outlet lain dalam 1 departemen (nid_dept) mengikuti outlet sumber';

    /**
     * Execute the console command.
     */
    public function handle(DepartmentStockSyncService $stockSyncService): int
    {
        $sourceOutletId = (int) $this->argument('source_outlet');
        $result = $stockSyncService->syncInitialFromOutlet($sourceOutletId);

        if (! $result['dept_id']) {
            $this->warn("Outlet {$result['source_outlet']} tidak memiliki nid_dept.");

            return self::SUCCESS;
        }

        if (empty($result['sibling_outlets'])) {
            $this->info("Outlet {$result['source_outlet']} (dept {$result['dept_id']}) tidak memiliki outlet saudara.");

            return self::SUCCESS;
        }

        $this->info("Sumber: {$result['source_outlet']} (nid_dept = {$result['dept_id']})");
        $this->info('Target outlet saudara: ' . implode(', ', $result['sibling_outlets']));
        $this->info("Produk diperbarui: {$result['updated']}");
        $this->info("Produk sudah sama: {$result['already_synced']}");

        if (! empty($result['missing_in_siblings'])) {
            $this->warn('Produk berikut ada di outlet sumber tetapi belum ditemukan di outlet target:');
            foreach (array_slice($result['missing_in_siblings'], 0, 20) as $missing) {
                $this->line(" - [{$missing['outlet']}] {$missing['product']}");
            }
            $totalMissing = count($result['missing_in_siblings']);
            if ($totalMissing > 20) {
                $this->line(" ... dan " . ($totalMissing - 20) . " produk lainnya.");
            }
        }

        return self::SUCCESS;
    }
}
