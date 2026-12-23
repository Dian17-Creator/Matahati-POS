<?php

namespace App\Services;

use App\Models\MposOutlet;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun rekap penjualan harian satu outlet (kategori produk, detail item, kategori customer,
 * total transaksi, dan omset QR/EDC) beserta teks siap bagikan ke WhatsApp.
 *
 * Transaksi yang dihitung mengikuti Laporan Rincian Penjualan (VOID, REFUND, dan CANCELLED tidak dihitung),
 * dan nominal omset memakai penjualan nett (ongkos kirim ikut dihitung).
 */
class SalesRecapService
{
    private const EXCLUDED_DISPLAY_STATUSES = ['VOID', 'REFUND', 'CANCELLED', 'DRAFT'];

    public function __construct(private SalesDetailReportService $reportService)
    {
    }

    /**
     * @return array{
     *     outlet: array{nid: int, name: string},
     *     date: string,
     *     date_label: string,
     *     time_label: string,
     *     total_items_sold: int,
     *     categories: array<int, array{name: string, qty: int, items: array<int, array{name: string, qty: int}>}>,
     *     customer_categories: array<int, array{name: string, customers: int}>,
     *     total_transactions: int,
     *     omset: array{qr: float, edc: float, cash: float, other: float},
     *     grand_total: float,
     *     total_shipping: float,
     *     text: string
     * }
     */
    public function build(MposOutlet $outlet, Carbon $date): array
    {
        $start = $date->copy()->startOfDay();
        $end = $date->copy()->endOfDay();
        $outletId = (int) $outlet->nid;

        [$headerTable, $detailTable] = $outlet->isOfflineTransaction()
            ? ['mpos_sls_h', 'mpos_sls_d']
            : ['mpos_sales_h', 'mpos_sales_d'];

        $transactions = $this->reportService
            ->restrictToOutlets(null)
            ->buildTransactionsQuery($start, $end, '', $outletId, '', 'dtransaction', 'asc', '')
            ->get()
            ->reject(fn (object $row): bool => in_array(strtoupper((string) $row->display_status), self::EXCLUDED_DISPLAY_STATUSES, true))
            ->values();

        $transactionIds = $transactions->pluck('nid')->map(fn ($id): int => (int) $id)->all();

        $categories = $this->categoryBreakdown($detailTable, $transactionIds);
        $customerCategories = $this->customerCategoryBreakdown($headerTable, $transactionIds);
        $omset = $this->omsetByPayment($transactions);
        $grandTotal = array_sum($omset);

        $data = [
            'outlet' => ['nid' => $outletId, 'name' => (string) $outlet->cname],
            'date' => $date->toDateString(),
            'date_label' => $date->copy()->locale('id')->translatedFormat('l, d F Y'),
            'time_label' => now()->format('H.i'),
            'total_items_sold' => (int) collect($categories)->sum('qty'),
            'categories' => $categories,
            'customer_categories' => $customerCategories,
            'total_transactions' => $transactions->count(),
            'omset' => $omset,
            'grand_total' => $grandTotal,
            // Sudah termasuk dalam omset dan grand_total, hanya sebagai keterangan.
            'total_shipping' => (float) $transactions->sum('nshipping_cost'),
        ];

        $data['text'] = $this->formatText($data);

        return $data;
    }

    /**
     * Jumlah item terjual (setelah void/refund per item) per kategori produk beserta rincian per item.
     *
     * @param  array<int, int>  $transactionIds
     * @return array<int, array{name: string, qty: int, items: array<int, array{name: string, qty: int}>}>
     */
    private function categoryBreakdown(string $detailTable, array $transactionIds): array
    {
        if ($transactionIds === []) {
            return [];
        }

        $netQty = "SUM({$detailTable}.nqty - COALESCE({$detailTable}.nqty_void, 0) - COALESCE({$detailTable}.nqty_refund, 0))";

        $rows = DB::table($detailTable)
            ->leftJoin('mpos_product', "{$detailTable}.nid_product", '=', 'mpos_product.nid')
            ->leftJoin('mpos_grp_product', 'mpos_product.nid_category', '=', 'mpos_grp_product.nid')
            ->whereIn("{$detailTable}.nid_transaction", $transactionIds)
            ->select(
                DB::raw("COALESCE(NULLIF(TRIM(mpos_grp_product.cname), ''), 'Tanpa Kategori') as category_name"),
                DB::raw("COALESCE(NULLIF(TRIM({$detailTable}.cname), ''), 'Produk') as product_name"),
                DB::raw("{$netQty} as total_qty")
            )
            ->groupBy('category_name', 'product_name')
            ->havingRaw("{$netQty} > 0")
            ->get();

        return $rows
            ->groupBy('category_name')
            ->map(fn (Collection $items, string $category): array => [
                'name' => $category,
                'qty' => (int) $items->sum('total_qty'),
                'items' => $items
                    ->sortByDesc('total_qty')
                    ->map(fn (object $item): array => [
                        'name' => (string) $item->product_name,
                        'qty' => (int) $item->total_qty,
                    ])
                    ->values()
                    ->all(),
            ])
            ->sortByDesc('qty')
            ->values()
            ->all();
    }

    /**
     * Jumlah customer unik per kategori customer (tipe customer) yang bertransaksi.
     *
     * @param  array<int, int>  $transactionIds
     * @return array<int, array{name: string, customers: int}>
     */
    private function customerCategoryBreakdown(string $headerTable, array $transactionIds): array
    {
        if ($transactionIds === []) {
            return [];
        }

        return DB::table($headerTable)
            ->join('mpos_cust', "{$headerTable}.nid_customer", '=', 'mpos_cust.nid')
            ->leftJoin('mpos_cust_type', 'mpos_cust.nid_type', '=', 'mpos_cust_type.nid')
            ->whereIn("{$headerTable}.nid", $transactionIds)
            ->select(
                DB::raw("COALESCE(NULLIF(TRIM(mpos_cust_type.cname), ''), 'Tanpa Kategori') as type_name"),
                DB::raw('COUNT(DISTINCT mpos_cust.nid) as total_customers')
            )
            ->groupBy('type_name')
            ->orderByDesc('total_customers')
            ->get()
            ->map(fn (object $row): array => [
                'name' => (string) $row->type_name,
                'customers' => (int) $row->total_customers,
            ])
            ->all();
    }

    /**
     * @param  Collection<int, object>  $transactions
     * @return array{qr: float, edc: float, cash: float, other: float}
     */
    private function omsetByPayment(Collection $transactions): array
    {
        $omset = ['qr' => 0.0, 'edc' => 0.0, 'cash' => 0.0, 'other' => 0.0];

        foreach ($transactions as $row) {
            $omset[$this->classifyPayment((string) ($row->payment_name ?? ''))] += (float) $row->net_sales;
        }

        return $omset;
    }

    /**
     * @return 'qr'|'edc'|'cash'|'other'
     */
    private function classifyPayment(string $paymentName): string
    {
        $name = strtoupper(trim($paymentName));

        if (str_contains($name, 'QR')) {
            return 'qr';
        }

        if (str_contains($name, 'EDC') || str_contains($name, 'DEBIT') || str_contains($name, 'CREDIT') || str_contains($name, 'KARTU')) {
            return 'edc';
        }

        if (str_contains($name, 'CASH') || str_contains($name, 'TUNAI')) {
            return 'cash';
        }

        return 'other';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function formatText(array $data): string
    {
        $lines = [
            'Rekap Penjualan '.$data['outlet']['name'],
            '',
            $data['date_label'],
            'Jam '.$data['time_label'],
            '',
            'Total Penjualan',
        ];

        if ($data['categories'] === []) {
            $lines[] = '- Belum ada penjualan';
        }

        foreach ($data['categories'] as $category) {
            $lines[] = "- {$category['name']}: {$category['qty']}";
        }

        foreach ($data['categories'] as $category) {
            $lines[] = '';
            $lines[] = "Detail Item {$category['name']}:";
            foreach ($category['items'] as $item) {
                $lines[] = "- {$item['name']}: {$item['qty']}";
            }
        }

        $lines[] = '';
        $lines[] = 'Kategori Customer';

        if ($data['customer_categories'] === []) {
            $lines[] = '- Tidak ada customer';
        }

        foreach ($data['customer_categories'] as $customerCategory) {
            $lines[] = "- {$customerCategory['name']}: {$customerCategory['customers']} User";
        }

        $lines[] = '';
        $lines[] = "Total Transaksi : {$data['total_transactions']} Transaksi";
        $lines[] = '';
        $lines[] = 'Total Omset';

        // Hanya metode pembayaran yang punya nilai yang ditampilkan.
        $omsetLabels = ['qr' => 'QR', 'edc' => 'EDC', 'cash' => 'CASH', 'other' => 'Lainnya'];
        foreach ($omsetLabels as $key => $label) {
            if ((float) ($data['omset'][$key] ?? 0) > 0) {
                $lines[] = "{$label} : ".$this->rupiah((float) $data['omset'][$key]);
            }
        }

        $lines[] = '';
        $lines[] = 'Grand Total : '.$this->rupiah($data['grand_total']);

        if ($data['total_shipping'] > 0) {
            $lines[] = 'Termasuk Ongkos Kirim : '.$this->rupiah($data['total_shipping']);
        }

        return implode("\n", $lines);
    }

    private function rupiah(float $amount): string
    {
        return 'Rp. '.number_format($amount, 0, ',', '.').',-';
    }
}
