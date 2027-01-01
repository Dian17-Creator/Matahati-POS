<?php

namespace App\Console\Commands;

use App\Models\MposOutlet;
use App\Services\MemberEmailReportService;
use Illuminate\Console\Command;

class SendMemberReportCommand extends Command
{
    protected $signature = 'member-report:send
        {--outlet= : ID outlet, hanya kirim data yang memuat outlet ini (untuk uji coba)}';

    protected $description = 'Kirim Excel data member (pelanggan berkategori) via email';

    public function handle(MemberEmailReportService $service): int
    {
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

        $result = $service->send($outletId);

        if (array_sum($result) === 0) {
            $this->warn('Tidak ada pengaturan Email Data Member yang aktif (cek toggle dan penerimanya).');
        }

        $this->info("Terkirim: {$result['sent']}, gagal: {$result['failed']}, dilewati (tanpa member): {$result['skipped']}.");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
