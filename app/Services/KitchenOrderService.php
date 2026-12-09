<?php

namespace App\Services;

use App\Models\MposSalesD;
use App\Models\MposSalesH;
use App\Models\MposSalesoffD;
use App\Models\MposSalesoffH;
use App\Traits\ResolvesPosSalesModels;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Logika layar dapur (Pesanan Real-Time): daftar pesanan, centang per item, dan penyelesaian pesanan.
 *
 * Status centang disimpan di kolom mpos_sales_d / mpos_sls_d (dserved_at, nid_served_by),
 * waktu selesai pesanan di mpos_sales_h / mpos_sls_h (dcompleted_at). Kolom ditambahkan manual ke DB.
 */
class KitchenOrderService
{
    use ResolvesPosSalesModels;

    private const COLUMNS_CACHE_KEY = 'pos_kitchen_columns_ready';

    private const DATE_FORMAT = 'Y-m-d H:i:s';

    /** Relasi detail yang dimuat bersama pesanan (kategori produk dipakai untuk filter di layar dapur). */
    private const DETAIL_RELATIONS = ['details.product.category'];

    /**
     * Cek apakah kolom dapur sudah ditambahkan ke DB.
     * Hasil disimpan di cache 10 menit agar polling tidak terus-menerus query information_schema.
     */
    public static function kitchenColumnsAvailable(): bool
    {
        return Cache::remember(self::COLUMNS_CACHE_KEY, now()->addMinutes(10), function (): bool {
            return Schema::hasColumn('mpos_sales_h', 'dcompleted_at')
                && Schema::hasColumn('mpos_sls_h', 'dcompleted_at')
                && Schema::hasColumns('mpos_sales_d', ['dserved_at', 'nid_served_by'])
                && Schema::hasColumns('mpos_sls_d', ['dserved_at', 'nid_served_by']);
        });
    }

    /**
     * Daftar pesanan aktif (PAID, terlama di atas) dan riwayat (COMPLETED, terbaru di atas) pada satu hari.
     *
     * @return array{active: array<int, array<string, mixed>>, completed: array<int, array<string, mixed>>}
     */
    public function listOrders(string $category, int $outletId, Carbon $date, int $completedLimit): array
    {
        [$headerClass] = $this->modelClassesForCategory($category);
        $dayStart = $date->copy()->startOfDay();
        $dayEnd = $date->copy()->endOfDay();

        $baseQuery = function () use ($headerClass, $outletId, $dayStart, $dayEnd) {
            return $headerClass::query()
                ->with(self::DETAIL_RELATIONS)
                ->where('nid_outlet', $outletId)
                ->where(function ($dateQuery) use ($dayStart, $dayEnd): void {
                    $dateQuery->whereBetween('dtransaction', [$dayStart, $dayEnd])
                        ->orWhereBetween('dpayment_date', [$dayStart, $dayEnd]);
                });
        };

        $activeOrders = $baseQuery()
            ->where('cstatus', MposSalesH::STATUS_PAID)
            ->orderByRaw('COALESCE(dpayment_date, dtransaction) ASC')
            ->get();

        $completedOrders = $baseQuery()
            ->where('cstatus', MposSalesH::STATUS_COMPLETED)
            ->orderByRaw('COALESCE(dcompleted_at, dpayment_date, dtransaction) DESC')
            ->limit($completedLimit)
            ->get();

        return [
            'active' => $this->formatOrders($activeOrders, $category),
            'completed' => $this->formatOrders($completedOrders, $category),
        ];
    }

    /**
     * Centang / batalkan centang satu item.
     * - Pesanan PAID otomatis menjadi COMPLETED saat semua item tercentang.
     * - Membatalkan centang pada pesanan COMPLETED yang diselesaikan lewat dapur membuka kembali pesanan (PAID).
     *
     * @return array{order: array<string, mixed>|null, completed: bool}
     */
    public function toggleItemServed(string $category, int $transactionId, int $detailId, bool $served, ?int $servedById): array
    {
        [$headerClass, $detailClass] = $this->modelClassesForCategory($category);

        return DB::transaction(function () use ($headerClass, $detailClass, $category, $transactionId, $detailId, $served, $servedById): array {
            /** @var MposSalesH|MposSalesoffH|null $order */
            $order = $headerClass::query()->whereKey($transactionId)->lockForUpdate()->first();
            if (! $order) {
                abort(404, 'Transaksi tidak ditemukan.');
            }

            $wasCompleted = $order->cstatus === MposSalesH::STATUS_COMPLETED;
            if (! $wasCompleted && $order->cstatus !== MposSalesH::STATUS_PAID) {
                abort(409, "Pesanan tidak dapat diproses karena status saat ini: {$order->cstatus}.");
            }

            if ($wasCompleted && ! $served && $order->dcompleted_at === null) {
                abort(409, 'Pesanan ini diselesaikan di luar halaman dapur sehingga tidak dapat dibuka kembali.');
            }

            /** @var MposSalesD|MposSalesoffD|null $detail */
            $detail = $detailClass::query()
                ->whereKey($detailId)
                ->where('nid_transaction', $order->nid)
                ->first();
            if (! $detail) {
                abort(404, 'Item tidak ditemukan pada transaksi ini.');
            }

            if ($this->effectiveQty($detail) <= 0) {
                abort(422, 'Item sudah di-void/refund.');
            }

            if ($served && $detail->dserved_at === null) {
                $detail->dserved_at = now();
                $detail->nid_served_by = $servedById;
                $detail->save();
            } elseif (! $served && $detail->dserved_at !== null) {
                $detail->dserved_at = null;
                $detail->nid_served_by = null;
                $detail->save();
            }

            $order->load(self::DETAIL_RELATIONS);
            $allItemsServed = $order->details
                ->filter(fn (MposSalesD|MposSalesoffD $item): bool => $this->effectiveQty($item) > 0)
                ->every(fn (MposSalesD|MposSalesoffD $item): bool => $item->dserved_at !== null);

            if (! $wasCompleted && $allItemsServed) {
                $order->cstatus = MposSalesH::STATUS_COMPLETED;
                $order->dcompleted_at = now();
                $order->save();
            } elseif ($wasCompleted && ! $served) {
                $order->cstatus = MposSalesH::STATUS_PAID;
                $order->dcompleted_at = null;
                $order->save();
            }

            return [
                'order' => $this->formatOrder($order, $category),
                'completed' => $order->cstatus === MposSalesH::STATUS_COMPLETED,
            ];
        });
    }

    /**
     * Dipanggil saat pesanan diselesaikan sekaligus (endpoint /finish, tombol "Selesai" aplikasi lama):
     * semua item yang belum tercentang ditandai tersaji dan waktu selesai dicatat.
     * Pemanggil bertanggung jawab menyimpan $order. Tidak melakukan apa pun bila kolom dapur belum ada.
     */
    public function stampCompletion(MposSalesH|MposSalesoffH $order, ?int $servedById): void
    {
        if (! self::kitchenColumnsAvailable()) {
            return;
        }

        $now = now();
        $detailClass = $order instanceof MposSalesoffH ? MposSalesoffD::class : MposSalesD::class;

        $detailClass::query()
            ->where('nid_transaction', $order->nid)
            ->whereNull('dserved_at')
            ->whereRaw('(nqty - nqty_void - nqty_refund) > 0')
            ->update([
                'dserved_at' => $now,
                'nid_served_by' => $servedById,
            ]);

        if ($order->dcompleted_at === null) {
            $order->dcompleted_at = $now;
        }
    }

    /**
     * Format satu pesanan untuk layar dapur. Null bila semua item sudah di-void/refund.
     *
     * @return array<string, mixed>|null
     */
    public function formatOrder(MposSalesH|MposSalesoffH $order, string $category): ?array
    {
        $items = $order->details
            ->filter(fn (MposSalesD|MposSalesoffD $detail): bool => $this->effectiveQty($detail) > 0)
            ->map(fn (MposSalesD|MposSalesoffD $detail): array => [
                'nid' => (int) $detail->nid,
                'nid_product' => (int) $detail->nid_product,
                'nid_category' => $detail->product?->nid_category !== null ? (int) $detail->product->nid_category : null,
                'ccategory_name' => $detail->product?->category?->cname,
                'cname' => (string) $detail->cname,
                'nqty' => $this->effectiveQty($detail),
                'cnote' => $this->cleanNote($detail->cnote),
                'fserved' => $detail->dserved_at !== null,
                'dserved_at' => $detail->dserved_at?->format(self::DATE_FORMAT),
                'nid_served_by' => $detail->nid_served_by,
            ])
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        return [
            'nid' => (int) $order->nid,
            'ctransaction_category' => strtoupper($category),
            'cnotransaction' => (string) $order->cnotransaction,
            'cordertype' => $order->cordertype,
            'ctable' => $order->ctable,
            'cname_customer' => $order->cname_customer,
            'nqueue' => $order->nqueue,
            'cnote' => $this->cleanNote($order->cnote),
            'cstatus' => $order->cstatus,
            'dtransaction' => $order->dtransaction?->format(self::DATE_FORMAT),
            'dpayment_date' => $order->dpayment_date?->format(self::DATE_FORMAT),
            'dcompleted_at' => $order->dcompleted_at?->format(self::DATE_FORMAT),
            'nitem_count' => (int) $items->sum('nqty'),
            'nserved_count' => (int) $items->where('fserved', true)->sum('nqty'),
            'items' => $items->all(),
        ];
    }

    /**
     * @param  Collection<int, MposSalesH|MposSalesoffH>  $orders
     * @return array<int, array<string, mixed>>
     */
    private function formatOrders(Collection $orders, string $category): array
    {
        return $orders
            ->map(fn (MposSalesH|MposSalesoffH $order): ?array => $this->formatOrder($order, $category))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Qty yang masih harus disajikan (qty dikurangi void & refund).
     */
    private function effectiveQty(MposSalesD|MposSalesoffD $detail): int
    {
        return max(0, (int) $detail->nqty - (int) $detail->nqty_void - (int) $detail->nqty_refund);
    }

    /**
     * Hapus penanda internal "[SENT:n]" (qty terkirim ke dapur) dari catatan.
     */
    private function cleanNote(?string $note): ?string
    {
        $cleaned = trim((string) preg_replace('/\[SENT:\d+\]/', '', (string) $note));

        return $cleaned === '' ? null : $cleaned;
    }
}
