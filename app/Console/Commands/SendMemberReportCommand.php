<?php

namespace App\Console\Commands;

use App\Models\MposOutlet;
use App\Services\MemberEmailReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendMemberReportCommand extends Command
{
    protected $signature = 'member-report:send
        {--month= : Bulan laporan (Y-m), default bulan lalu}
        {--outlet= : ID outlet, hanya kirim data yang memuat outlet ini (untuk uji coba)}';

    protected $description = 'Kirim rekap transaksi dan poin member bulanan via email';

    public function handle(MemberEmailReportService $service): int
    {
        $monthOption = (string) $this->option('month');

        if ($monthOption !== '' && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthOption)) {
            $this->error('Format --month harus Y-m, contoh 2026-12.');

            return self::FAILURE;
        }

        $month = $monthOption !== ''
            ? Carbon::createFromFormat('!Y-m', $monthOption)
            : now()->startOfMonth()->subMonth();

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

        $result = $service->send($month, $outletId);

        if (array_sum($result) === 0) {
            $this->warn('Tidak ada pengaturan Email Data Member yang aktif (cek toggle dan penerimanya).');
        }

        $this->info("Terkirim: {$result['sent']}, gagal: {$result['failed']}, dilewati (tanpa transaksi member): {$result['skipped']}.");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
