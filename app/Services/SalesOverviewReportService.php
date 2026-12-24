<?php

namespace App\Services;

use App\Models\MposSalesH;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Query laporan keseluruhan penjualan: ringkasan diskon, pesanan dibatalkan, dan metode pembayaran.
 */
class SalesOverviewReportService extends SalesDetailReportService
{
    /**
     * Status transaksi yang dianggap pesanan batal (termasuk void dan refund).
     *
     * @var array<int, string>
     */
    private const CANCELLED_STATUSES = [
        MposSalesH::STATUS_CANCELLED,
        MposSalesH::STATUS_VOID,
        MposSalesH::STATUS_REFUND,
    ];

    /**
     * Diskon voucher per sumber penjualan (tipe pesanan) dan voucher.
     *
     * @param  array<int, int>|null  $outletIds
     * @return array{total_qty: int, total_discount: float, rows: Collection<int, object>}
     */
    public function discountSummary(string $startDate, $endDateParsed, ?array $outletIds, string $category = ''): array
    {
        $queries = [];
        foreach ($this->resolveSources($outletIds, $category) as [$headerTable, , , $sourceOutletIds]) {
            $query = DB::table($headerTable)
                ->join('mpos_voucher', 'mpos_voucher.nid', '=', "{$headerTable}.nid_voucher")
                ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' >= ?', [$startDate])
                ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' <= ?', [$endDateParsed])
                ->whereNull("{$headerTable}.nid_parent_transaction")
                ->whereIn("{$headerTable}.cstatus", [MposSalesH::STATUS_PAID, MposSalesH::STATUS_COMPLETED])
                ->where("{$headerTable}.ndiscount", '>', 0);

            $this->applyOutletFilter($query, $headerTable, $sourceOutletIds);

            $queries[] = $query->select([
                DB::raw("{$headerTable}.cordertype as order_type"),
                'mpos_voucher.ckode as discount_code',
                'mpos_voucher.cdesc as discount_name',
                DB::raw("{$headerTable}.ndiscount as discount_amount"),
            ]);
        }

        $rows = DB::query()
            ->fromSub($this->unionAll($queries), 'discount_rows')
            ->select([
                'order_type',
                'discount_code',
                'discount_name',
                DB::raw('SUM(discount_amount) as total_discount'),
                DB::raw('COUNT(*) as total_qty'),
            ])
            ->groupBy('order_type', 'discount_code', 'discount_name')
            ->orderBy('order_type')
            ->orderBy('discount_code')
            ->get()
            ->map(function (object $row): object {
                $row->source_label = $this->orderTypeLabel($row->order_type);

                return $row;
            });

        return [
            'total_qty' => (int) $rows->sum('total_qty'),
            'total_discount' => (float) $rows->sum('total_discount'),
            'rows' => $rows,
        ];
    }

    /**
     * Pesanan dibatalkan (CANCELLED, VOID, REFUND) per sumber penjualan.
     *
     * @param  array<int, int>|null  $outletIds
     * @return array{total_qty: int, total_amount: float, rows: Collection<int, object>}
     */
    public function cancelledOrders(string $startDate, $endDateParsed, ?array $outletIds, string $category = ''): array
    {
        $queries = [];
        foreach ($this->resolveSources($outletIds, $category) as [$headerTable, , , $sourceOutletIds]) {
            $reversals = DB::table($headerTable)
                ->select('nid_parent_transaction', DB::raw('SUM(ABS(ngrandtotal)) as reversal_amount'))
                ->whereNotNull('nid_parent_transaction')
                ->groupBy('nid_parent_transaction');

            // Transaksi induk yang statusnya masih PAID tapi sudah dibatalkan penuh lewat transaksi anak
            // (void/refund) juga dihitung, sama seperti filter VOID di Rincian Penjualan.
            $query = DB::table($headerTable)
                ->leftJoinSub($reversals, 'rev', function ($join) use ($headerTable) {
                    $join->on("{$headerTable}.nid", '=', 'rev.nid_parent_transaction');
                })
                ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' >= ?', [$startDate])
                ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' <= ?', [$endDateParsed])
                ->whereNull("{$headerTable}.nid_parent_transaction")
                ->where(function ($q) use ($headerTable) {
                    $q->whereIn("{$headerTable}.cstatus", self::CANCELLED_STATUSES)
                        ->orWhereRaw("COALESCE(rev.reversal_amount, 0) >= {$headerTable}.ngrandtotal AND {$headerTable}.ngrandtotal > 0");
                });

            $this->applyOutletFilter($query, $headerTable, $sourceOutletIds);

            $queries[] = $query->select([
                DB::raw("{$headerTable}.cordertype as order_type"),
                DB::raw("{$headerTable}.ngrandtotal as order_amount"),
            ]);
        }

        $rows = DB::query()
            ->fromSub($this->unionAll($queries), 'cancelled_rows')
            ->select([
                'order_type',
                DB::raw('SUM(order_amount) as total_amount'),
                DB::raw('COUNT(*) as total_qty'),
            ])
            ->groupBy('order_type')
            ->orderBy('order_type')
            ->get()
            ->map(function (object $row): object {
                $row->source_label = $this->orderTypeLabel($row->order_type);

                return $row;
            });

        return [
            'total_qty' => (int) $rows->sum('total_qty'),
            'total_amount' => (float) $rows->sum('total_amount'),
            'rows' => $rows,
        ];
    }

    /**
     * Total penjualan nett per metode bayar. Transaksi dual payment dipecah ke dua metode.
     *
     * @param  array<int, int>|null  $outletIds
     * @return array{total_amount: float, rows: Collection<int, object>}
     */
    public function paymentSummary(string $startDate, $endDateParsed, ?array $outletIds, string $category = ''): array
    {
        $transactions = DB::query()->fromSub(
            $this->buildTransactionsQuery($startDate, $endDateParsed, '', $outletIds, '', 'dtransaction', 'desc', $category)->reorder(),
            'sales_rows'
        )->whereIn('cstatus', [MposSalesH::STATUS_PAID, MposSalesH::STATUS_COMPLETED]);

        $first = (clone $transactions)
            ->select([
                DB::raw("COALESCE(payment_name, 'Tanpa Metode') as payment_label"),
                DB::raw('SUM(payment_amount) as total_amount'),
            ])
            ->groupBy('payment_name')
            ->get();

        $second = (clone $transactions)
            ->where('payment_dual_amount', '>', 0)
            ->select([
                DB::raw("COALESCE(payment_dual_name, 'Tanpa Metode') as payment_label"),
                DB::raw('SUM(payment_dual_amount) as total_amount'),
            ])
            ->groupBy('payment_dual_name')
            ->get();

        $rows = $first->concat($second)
            ->groupBy('payment_label')
            ->map(fn (Collection $group, string $label): object => (object) [
                'payment_label' => $label,
                'total_amount' => (float) $group->sum('total_amount'),
            ])
            ->sortByDesc('total_amount')
            ->values();

        return [
            'total_amount' => (float) $rows->sum('total_amount'),
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<int, \Illuminate\Database\Query\Builder>  $queries
     */
    private function unionAll(array $queries): \Illuminate\Database\Query\Builder
    {
        $combined = array_shift($queries);
        foreach ($queries as $query) {
            $combined->unionAll($query);
        }

        return $combined;
    }

    private function orderTypeLabel(?string $orderType): string
    {
        $label = trim(str_replace('_', ' ', (string) $orderType));

        return $label !== '' ? strtoupper($label) : '-';
    }
}
