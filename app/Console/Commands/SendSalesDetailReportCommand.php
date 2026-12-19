<?php

namespace App\Console\Commands;

use App\Models\MposOutlet;
use App\Services\SalesDetailEmailReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendSalesDetailReportCommand extends Command
{
    protected $signature = 'sales-report:send {--date= : Tanggal laporan (Y-m-d), default kemarin}
        {--outlet= : ID outlet, hanya kirim laporan yang memuat outlet ini (untuk uji coba)}';

    protected $description = 'Kirim ringkasan penjualan harian beserta Excel Rincian Penjualan dan Item Penjualan via email';

    public function handle(SalesDetailEmailReportService $service): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : now()->subDay();

        $outletId = null;
        if ($this->option('outlet') !== null && $this->option('outlet') !== '') {
            $outletId = (int) $this->option('outlet');
            $outlet = MposOutlet::find($outletId);

            if ($outlet === null) {
                $this->error("Outlet dengan ID {$outletId} tidak ditemukan.");

                return self::FAILURE;
            }

            $this->info("Dibatasi ke outlet: {$outlet->cname}");
        }

        $this->info("Mengirim laporan rincian penjualan {$date->toDateString()}...");

        try {
            $result = $service->sendDaily($date, $outletId);
        } catch (Throwable $e) {
            Log::error('sales-report:send gagal: '.$e->getMessage(), ['exception' => $e]);
            $this->error('Gagal mengirim laporan: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($outletId !== null && $result['sent'] === 0 && $result['failed'] === 0) {
            $this->warn('Tidak ada laporan aktif untuk outlet ini (cek pengaturan email laporan dan penerimanya).');
        }

        $this->info("Terkirim: {$result['sent']} laporan, gagal: {$result['failed']} laporan.");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
