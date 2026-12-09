<?php

namespace App\Services;

use App\Models\MposOutlet;
use App\Models\MposSalesH;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun data ringkasan penjualan harian (closing) per outlet untuk badan email.
 */
class SalesClosingSummaryService
{
    private const TOP_LIMIT = 3;

    /**
     * @param  Collection<int, object>  $transactions  Hasil buildTransactionsQuery untuk outlet dan tanggal yang sama.
     * @return array{
     *     outletName: string,
     *     dateLabel: string,
     *     payments: array<int, array{name: string, amount: float}>,
     *     totalPenjualan: float,
     *     voidRefund: float,
     *     diskon: float,
     *     penjualanNett: float,
     *     totalTransaksi: int,
     *     topGroups: array<int, array{name: string, amount: float, qty: float}>,
     *     topProducts: array<int, array{name: string, amount: float, qty: float}>,
     *     cashMovements: array<int, array{type: string, amount: float, description: string, time: string}>,
     *     totalCashIn: float,
     *     totalCashOut: float
     * }
     */
    public function build(MposOutlet $outlet, Carbon $date, Collection $transactions, ?object $summary): array
    {
        $start = $date->copy()->startOfDay();
        $end = $date->copy()->endOfDay();
        $outletId = (int) $outlet->nid;

        $cashMovements = $this->cashMovements($outletId, $start, $end);

        return [
            'outletName' => (string) $outlet->cname,
            'dateLabel' => $date->copy()->locale('id')->translatedFormat('l, d F Y'),
            'payments' => $this->paymentBreakdown($transactions),
            'totalPenjualan' => (float) ($summary->gross_sales ?? 0),
            'voidRefund' => (float) ($summary->total_void_refund ?? 0),
            'diskon' => (float) ($summary->total_discount ?? 0),
            'penjualanNett' => (float) ($summary->net_sales ?? 0),
            'totalTransaksi' => (int) ($summary->total_transaksi ?? 0),
            'topGroups' => $this->topItems($outlet, $start, $end, 'category_name'),
            'topProducts' => $this->topItems($outlet, $start, $end, 'product_name'),
            'cashMovements' => $cashMovements,
            'totalCashIn' => (float) collect($cashMovements)->where('type', 'CASH_IN')->sum('amount'),
            'totalCashOut' => (float) collect($cashMovements)->where('type', 'CASH_OUT')->sum('amount'),
        ];
    }

    /**
     * @param  Collection<int, object>  $transactions
     * @return array<int, array{name: string, amount: float}>
     */
    private function paymentBreakdown(Collection $transactions): array
    {
        return $transactions
            ->groupBy(fn (object $row): string => trim((string) ($row->payment_name ?? '')) ?: 'Lainnya')
            ->map(fn (Collection $rows, string $name): array => [
                'name' => $name,
                'amount' => (float) $rows->sum('net_sales'),
            ])
            ->filter(fn (array $row): bool => $row['amount'] != 0.0)
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * Top grup produk atau top produk berdasarkan nilai penjualan bersih (setelah void/refund).
     *
     * @param  'category_name'|'product_name'  $groupColumn
     * @return array<int, array{name: string, amount: float, qty: float}>
     */
    private function topItems(MposOutlet $outlet, Carbon $start, Carbon $end, string $groupColumn): array
    {
        [$headerTable, $detailTable] = $outlet->isOfflineTransaction()
            ? ['mpos_sls_h', 'mpos_sls_d']
            : ['mpos_sales_h', 'mpos_sales_d'];

        $base = $this->itemSalesQuery($headerTable, $detailTable, (int) $outlet->nid, $start, $end);

        return DB::query()
            ->fromSub($base, 'sub')
            ->select($groupColumn.' as name', DB::raw('SUM(net_qty) as total_qty'), DB::raw('SUM(net_amount) as total_amount'))
            ->groupBy($groupColumn)
            ->havingRaw('SUM(net_qty) > 0')
            ->orderByDesc('total_amount')
            ->limit(self::TOP_LIMIT)
            ->get()
            ->map(fn (object $row): array => [
                'name' => (string) $row->name,
                'amount' => (float) $row->total_amount,
                'qty' => (float) $row->total_qty,
            ])
            ->all();
    }

    private function itemSalesQuery(string $headerTable, string $detailTable, int $outletId, Carbon $start, Carbon $end): Builder
    {
        return DB::table($detailTable)
            ->join($headerTable, "{$detailTable}.nid_transaction", '=', "{$headerTable}.nid")
            ->leftJoin('mpos_product', "{$detailTable}.nid_product", '=', 'mpos_product.nid')
            ->leftJoin('mpos_grp_product', 'mpos_product.nid_category', '=', 'mpos_grp_product.nid')
            ->where("{$headerTable}.nid_outlet", $outletId)
            ->where("{$headerTable}.dtransaction", '>=', $start)
            ->where("{$headerTable}.dtransaction", '<=', $end)
            ->whereNull("{$headerTable}.nid_parent_transaction")
            ->where(function ($q) use ($headerTable): void {
                $q->whereIn("{$headerTable}.cstatus", [
                    MposSalesH::STATUS_PAID,
                    MposSalesH::STATUS_COMPLETED,
                ])->orWhere(function ($sub) use ($headerTable): void {
                    $sub->whereNotIn("{$headerTable}.cstatus", [
                        MposSalesH::STATUS_CANCELLED,
                        MposSalesH::STATUS_DRAFT,
                        MposSalesH::STATUS_VOID,
                        MposSalesH::STATUS_REFUND,
                    ])->whereNotNull("{$headerTable}.nid_payment");
                });
            })
            ->select(
                DB::raw("UPPER(TRIM(COALESCE(NULLIF(TRIM(mpos_grp_product.cname), ''), 'Tanpa Kategori'))) as category_name"),
                DB::raw("COALESCE(NULLIF(TRIM({$detailTable}.cname), ''), 'Produk') as product_name"),
                DB::raw("({$detailTable}.nqty - {$detailTable}.nqty_void - {$detailTable}.nqty_refund) as net_qty"),
                DB::raw("(({$detailTable}.nqty - {$detailTable}.nqty_void - {$detailTable}.nqty_refund) * {$detailTable}.nprice) as net_amount")
            );
    }

    /**
     * @return array<int, array{type: string, amount: float, description: string, time: string}>
     */
    private function cashMovements(int $outletId, Carbon $start, Carbon $end): array
    {
        return DB::table('mpos_cash_movement')
            ->join('mpos_shift', 'mpos_cash_movement.nid_shift', '=', 'mpos_shift.nid')
            ->where('mpos_shift.nid_outlet', $outletId)
            ->where('mpos_cash_movement.dcreated_at', '>=', $start)
            ->where('mpos_cash_movement.dcreated_at', '<=', $end)
            ->orderBy('mpos_cash_movement.dcreated_at')
            ->select(
                'mpos_cash_movement.ctype',
                'mpos_cash_movement.namount',
                'mpos_cash_movement.cdescription',
                'mpos_cash_movement.dcreated_at'
            )
            ->get()
            ->map(fn (object $row): array => [
                'type' => (string) $row->ctype,
                'amount' => (float) $row->namount,
                'description' => trim((string) $row->cdescription) ?: '-',
                'time' => Carbon::parse($row->dcreated_at)->format('H:i'),
            ])
            ->all();
    }
}
