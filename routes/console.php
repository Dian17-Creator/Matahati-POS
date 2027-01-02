<?php

use App\Http\Controllers\Api\ShiftController;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tutup semua shift yang masih terbuka setiap jam 23:50
Artisan::command('shift:auto-close', function () {
    $closed = app(ShiftController::class)->closeAllOpenShifts();
    $this->info("{$closed} shift ditutup otomatis.");
})->purpose('Tutup otomatis semua shift yang masih OPEN');

Schedule::command('shift:auto-close')
    ->dailyAt('23:50')
    ->withoutOverlapping();

// Laporan rincian penjualan (Excel Online + Offline) via email setiap jam 07:00
Schedule::command('sales-report:send')
    ->dailyAt('07:00')
    ->withoutOverlapping();

// Rekap transaksi member bulan sebelumnya via email setiap tanggal 1 jam 07:30
Schedule::command('member-report:send')
    ->monthlyOn(1, '07:30')
    ->withoutOverlapping();
