<?php

namespace App\Console\Commands;

use App\Services\SalesDetailEmailReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendSalesDetailReportCommand extends Command
{
    protected $signature = 'sales-report:send {--date= : Tanggal laporan (Y-m-d), default kemarin}';

    protected $description = 'Kirim ringkasan penjualan harian beserta Excel Rincian Penjualan dan Item Penjualan via email';

    public function handle(SalesDetailEmailReportService $service): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : now()->subDay();

        $this->info("Mengirim laporan rincian penjualan {$date->toDateString()}...");

        try {
            $result = $service->sendDaily($date);
        } catch (Throwable $e) {
            Log::error('sales-report:send gagal: '.$e->getMessage(), ['exception' => $e]);
            $this->error('Gagal mengirim laporan: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Terkirim: {$result['sent']} outlet, gagal: {$result['failed']} outlet.");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
