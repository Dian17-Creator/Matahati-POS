<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Laporan rincian penjualan (Excel Online + Offline) via email setiap jam 07:00
Schedule::command('sales-report:send')
    ->dailyAt('07:00')
    ->withoutOverlapping();

// Rekap transaksi member bulan sebelumnya via email setiap tanggal 1 jam 07:30
Schedule::command('member-report:send')
    ->monthlyOn(1, '07:30')
    ->withoutOverlapping();
