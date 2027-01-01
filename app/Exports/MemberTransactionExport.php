<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class MemberTransactionExport implements Export, WithMultipleSheets
{
    /**
     * @param  Collection<int, array<string, mixed>>  $members  Rekap per member.
     * @param  Collection<int, array<string, mixed>>  $transactions
     */
    public function __construct(
        private Collection $members,
        private Collection $transactions,
        private bool $showOutlet = false,
    ) {
    }

    /**
     * @return array<int, MemberTransactionSheet>
     */
    public function sheets(): array
    {
        $summaryRows = $this->members->map(fn (array $member): array => [
            $member['member_name'],
            $member['category'],
            $member['count'],
            $member['total'],
            $member['point'],
        ])->all();

        $detailRows = $this->transactions->map(fn (array $transaction): array => [
            $transaction['member_name'],
            $transaction['cnotransaction'],
            $transaction['dtransaction']->format('d/m/Y H:i'),
            $transaction['total'],
            $transaction['point'],
            ...($this->showOutlet ? [$transaction['outlet_name']] : []),
        ])->all();

        return [
            new MemberTransactionSheet(
                'Rekap Member',
                ['Nama Member', 'Kategori', 'Jumlah Transaksi', 'Total Penjualan', 'Point'],
                $summaryRows,
            ),
            new MemberTransactionSheet(
                'Rincian Transaksi',
                ['Nama Member', 'Nomor Transaksi', 'Waktu Transaksi', 'Total Penjualan', 'Point', ...($this->showOutlet ? ['Outlet'] : [])],
                $detailRows,
            ),
        ];
    }
}
