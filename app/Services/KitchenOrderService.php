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
 * Pemicu pesanan masuk ke layar dapur adalah "Kirim ke Dapur" di aplikasi, bukan pembayaran:
 * - mpos_sales_d / mpos_sls_d.nqty_sent   : jumlah item yang sudah dikirim ke dapur,
 * - mpos_sales_d / mpos_sls_d.nqty_served : jumlah item yang sudah dicentang tersaji oleh dapur,
 * - mpos_sales_d / mpos_sls_d.dserved_at / nid_served_by : penanda "seluruh qty terkirim sudah tersaji",
 * - mpos_sales_h / mpos_sls_h.dcompleted_at : waktu selesai pesanan.
 * Kolom ditambahkan manual ke DB.
 *
 * Yang tampil di layar dapur hanya selisih (nqty_sent - nqty_served), sehingga item yang sudah tersaji
 * tidak muncul lagi dan penambahan item setelah kirim berikutnya tampil seperti "cetak perubahan".
 *
 * Pesanan lama (PAID/COMPLETED yang belum punya data kirim sama sekali) diperlakukan seperti sebelumnya:
 * seluruh item dianggap sudah dikirim.
 */
class KitchenOrderService
{
    use ResolvesPosSalesModels;

    private const COLUMNS_CACHE_KEY = 'pos_kitchen_columns_ready_v2';

    private const DATE_FORMAT = 'Y-m-d H:i:s';

    /** Status yang ditampilkan di tab pesanan aktif. DRAFT tampil bila sudah ada item yang dikirim ke dapur. */
    private const ACTIVE_STATUSES = [
        MposSalesH::STATUS_DRAFT,
        MposSalesH::STATUS_PAID,
    ];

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
                && Schema::hasColumns('mpos_sales_d', ['dserved_at', 'nid_served_by', 'nqty_sent', 'nqty_served'])
                && Schema::hasColumns('mpos_sls_d', ['dserved_at', 'nid_served_by', 'nqty_sent', 'nqty_served']);
        });
    }

    /**
     * Baca jumlah terkirim dari penanda "[SENT:n]" di catatan item (dikirim aplikasi bersama draft/checkout).
     */
    public static function parseSentQty(?string $note): int
    {
        if ($note !== null && preg_match('/\[SENT:(\d+)\]/', $note, $matches) === 1) {
            return (int) $matches[1];
        }

        return 0;
    }

    /**
     * Jumlah terkirim untuk satu baris request: field nqty_sent bila ada, jika tidak dari "[SENT:n]".
     * Tidak pernah melebihi qty baris.
     *
     * @param  array<string, mixed>  $item
     */
    public function resolveSentQty(array $item, int $qty): int
    {
        $sent = isset($item['nqty_sent'])
            ? (int) $item['nqty_sent']
            : self::parseSentQty($item['cnote'] ?? null);

        return max(0, min($sent, $qty));
    }

    /**
     * Rekam jumlah tersaji pada detail lama sebelum draft disimpan ulang (detail dihapus lalu dibuat ulang),
     * dikelompokkan per produk + catatan bersih agar bisa disalin ke baris baru.
     *
     * @param  class-string<MposSalesD|MposSalesoffD>  $detailClass
     * @return array<string, array<int, array{served: int, dserved_at: mixed, nid_served_by: mixed}>>
     */
    public function captureServedMap(string $detailClass, int $transactionId): array
    {
        $map = [];

        $details = $detailClass::query()
            ->where('nid_transaction', $transactionId)
            ->orderBy('nid')
            ->get();

        foreach ($details as $detail) {
            $served = $this->servedQty($detail, $this->effectiveQty($detail));
            if ($served <= 0) {
                continue;
            }

            $map[$this->carryKey((int) $detail->nid_product, $detail->cnote)][] = [
                'served' => $served,
                'dserved_at' => $detail->dserved_at,
                'nid_served_by' => $detail->nid_served_by,
            ];
        }

        return $map;
    }

    /**
     * Salin jumlah tersaji dari detail lama ke baris baru (mengonsumsi $servedMap berurutan).
     * Jumlah tersaji dibatasi oleh jumlah terkirim baris baru.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, array<int, array{served: int, dserved_at: mixed, nid_served_by: mixed}>>  $servedMap
     * @return array<string, mixed>
     */
    public function carryOverServed(array $row, array &$servedMap): array
    {
        $sent = (int) ($row['nqty_sent'] ?? 0);
        $row['nqty_served'] = 0;

        $key = $this->carryKey((int) $row['nid_product'], $row['cnote'] ?? null);
        if ($sent <= 0 || empty($servedMap[$key])) {
            return $row;
        }

        $previous = array_shift($servedMap[$key]);
        $served = min($previous['served'], $sent);
        $row['nqty_served'] = $served;

        if ($served >= $sent) {
            $row['dserved_at'] = $previous['dserved_at'] ?? now();
            $row['nid_served_by'] = $previous['nid_served_by'];
        }

        return $row;
    }

    /**
     * Daftar pesanan aktif (DRAFT/PAID yang masih ada item belum tersaji, terlama di atas)
     * dan riwayat (COMPLETED, terbaru di atas) pada satu hari.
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
            ->whereIn('cstatus', self::ACTIVE_STATUSES)
            ->orderByRaw('COALESCE(dpayment_date, dtransaction) ASC')
            ->get();

        $completedOrders = $baseQuery()
            ->where('cstatus', MposSalesH::STATUS_COMPLETED)
            ->orderByRaw('COALESCE(dcompleted_at, dpayment_date, dtransaction) DESC')
            ->limit($completedLimit)
            ->get();

        // Riwayat per item: pesanan COMPLETED tampil utuh, pesanan yang belum selesai ikut tampil
        // dengan item-item yang sudah tersaji saja (sisanya tetap di tab aktif).
        $history = [];
        foreach ($completedOrders as $order) {
            $formatted = $this->formatOrder($order, $category, null, true);
            if ($formatted !== null) {
                $history[] = [
                    'at' => ($order->dcompleted_at ?? $order->dpayment_date ?? $order->dtransaction)?->getTimestamp() ?? 0,
                    'order' => $formatted,
                ];
            }
        }
        foreach ($activeOrders as $order) {
            $formatted = $this->formatOrder($order, $category, null, true);
            if ($formatted !== null) {
                $history[] = [
                    'at' => (int) $order->details->max(fn ($detail): int => $detail->dserved_at?->getTimestamp() ?? 0),
                    'order' => $formatted,
                ];
            }
        }

        usort($history, fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return [
            'active' => $this->formatOrders($activeOrders, $category),
            'completed' => array_column(array_slice($history, 0, $completedLimit), 'order'),
        ];
    }

    /**
     * Centang / batalkan centang satu item.
     * - Tanpa $servedQty: mencentang menandai seluruh qty terkirim item itu tersaji; membatalkan membuka kembali seluruhnya.
     * - Dengan $servedQty: jumlah tersaji diatur ke nilai itu (dibatasi 0..nqty_sent), sehingga item bisa disajikan bertahap.
     * - Pesanan PAID otomatis menjadi COMPLETED saat semua item tersaji.
     * - Membatalkan centang pada pesanan COMPLETED yang diselesaikan lewat dapur membuka kembali pesanan (PAID).
     * - Pesanan DRAFT tidak pernah berubah status oleh dapur.
     *
     * @return array{order: array<string, mixed>|null, completed: bool}
     */
    public function toggleItemServed(string $category, int $transactionId, int $detailId, bool $served, ?int $servedById, ?int $servedQty = null): array
    {
        [$headerClass, $detailClass] = $this->modelClassesForCategory($category);

        return DB::transaction(function () use ($headerClass, $detailClass, $category, $transactionId, $detailId, $served, $servedById, $servedQty): array {
            /** @var MposSalesH|MposSalesoffH|null $order */
            $order = $headerClass::query()->whereKey($transactionId)->lockForUpdate()->first();
            if (! $order) {
                abort(404, 'Transaksi tidak ditemukan.');
            }

            $wasCompleted = $order->cstatus === MposSalesH::STATUS_COMPLETED;
            if (! $wasCompleted && ! in_array($order->cstatus, self::ACTIVE_STATUSES, true)) {
                abort(409, "Pesanan tidak dapat diproses karena status saat ini: {$order->cstatus}.");
            }

            // Pesanan lama tanpa data kirim: jadikan eksplisit agar perhitungan di bawah konsisten.
            $order->load('details');
            if ($this->isLegacyOrder($order)) {
                $this->markAllSent($detailClass, $order);
                $order->load('details');
            }

            /** @var MposSalesD|MposSalesoffD|null $detail */
            $detail = $order->details->firstWhere('nid', $detailId);
            if (! $detail) {
                abort(404, 'Item tidak ditemukan pada transaksi ini.');
            }

            $effective = $this->effectiveQty($detail);
            if ($effective <= 0) {
                abort(422, 'Item sudah di-void/refund.');
            }

            $sent = min((int) $detail->nqty_sent, $effective);
            $wantsServed = $servedQty !== null ? $servedQty > 0 : $served;
            if ($wantsServed && $sent <= 0) {
                abort(422, 'Item ini belum dikirim ke dapur.');
            }

            $targetServed = $servedQty !== null
                ? max(0, min($servedQty, $sent))
                : ($served ? $sent : 0);
            $fullyServed = $sent > 0 && $targetServed >= $sent;

            if ($wasCompleted && ! $fullyServed && $order->dcompleted_at === null) {
                abort(409, 'Pesanan ini diselesaikan di luar halaman dapur sehingga tidak dapat dibuka kembali.');
            }

            $detail->nqty_served = $targetServed;
            if ($fullyServed) {
                $detail->dserved_at ??= now();
                $detail->nid_served_by = $servedById;
            } elseif ($targetServed > 0) {
                $detail->dserved_at = null;
                $detail->nid_served_by = $servedById;
            } else {
                $detail->dserved_at = null;
                $detail->nid_served_by = null;
            }
            $detail->save();

            $order->load(self::DETAIL_RELATIONS);
            $allItemsServed = $order->details
                ->filter(fn (MposSalesD|MposSalesoffD $item): bool => $this->effectiveQty($item) > 0)
                ->every(fn (MposSalesD|MposSalesoffD $item): bool => $this->servedQty($item, $this->sentQty($item, false)) >= $this->effectiveQty($item));

            if ($order->cstatus === MposSalesH::STATUS_PAID && $allItemsServed) {
                $order->cstatus = MposSalesH::STATUS_COMPLETED;
                $order->dcompleted_at = now();
                $order->save();
            } elseif ($wasCompleted && ! $fullyServed) {
                $order->cstatus = MposSalesH::STATUS_PAID;
                $order->dcompleted_at = null;
                $order->save();
            }

            return [
                'order' => $this->formatOrder($order, $category, $detailId),
                'active_order' => $order->cstatus === MposSalesH::STATUS_COMPLETED ? null : $this->formatOrder($order, $category),
                'history_order' => $this->formatOrder($order, $category, null, true),
                'completed' => $order->cstatus === MposSalesH::STATUS_COMPLETED,
            ];
        });
    }

    /**
     * Tandai semua item pesanan yang belum terkirim sebagai terkirim ke dapur
     * (dipakai untuk "Kirim ke Dapur" setelah pesanan dibayar, saat detail tidak bisa diubah lagi).
     * Pesanan COMPLETED yang mendapat item terkirim baru dibuka kembali menjadi PAID.
     *
     * @return array{order: array<string, mixed>|null}
     */
    public function sendAllToKitchen(string $category, int $transactionId): array
    {
        [$headerClass, $detailClass] = $this->modelClassesForCategory($category);

        return DB::transaction(function () use ($headerClass, $detailClass, $category, $transactionId): array {
            /** @var MposSalesH|MposSalesoffH|null $order */
            $order = $headerClass::query()->whereKey($transactionId)->lockForUpdate()->first();
            if (! $order) {
                abort(404, 'Transaksi tidak ditemukan.');
            }

            $wasCompleted = $order->cstatus === MposSalesH::STATUS_COMPLETED;
            if (! $wasCompleted && ! in_array($order->cstatus, self::ACTIVE_STATUSES, true)) {
                abort(409, "Pesanan tidak dapat dikirim ke dapur karena status saat ini: {$order->cstatus}.");
            }

            $order->load('details');
            $legacy = $this->isLegacyOrder($order);
            $this->markAllSent($detailClass, $order);

            $order->load(self::DETAIL_RELATIONS);

            $hasPending = $order->details->contains(
                fn (MposSalesD|MposSalesoffD $item): bool => $this->sentQty($item, false) > $this->servedQty($item, $this->sentQty($item, false))
            );
            if ($wasCompleted && ! $legacy && $hasPending && $order->dcompleted_at !== null) {
                $order->cstatus = MposSalesH::STATUS_PAID;
                $order->dcompleted_at = null;
                $order->save();
            }

            return ['order' => $this->formatOrder($order, $category)];
        });
    }

    /**
     * Dipanggil saat pesanan diselesaikan sekaligus (endpoint /finish, tombol "Selesai" aplikasi lama):
     * semua item ditandai terkirim dan tersaji, lalu waktu selesai dicatat.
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
            ->whereRaw('(nqty - nqty_void - nqty_refund) > 0')
            ->whereRaw('(nqty_served < (nqty - nqty_void - nqty_refund) OR nqty_sent < (nqty - nqty_void - nqty_refund) OR dserved_at IS NULL)')
            ->update([
                'nqty_sent' => DB::raw('(nqty - nqty_void - nqty_refund)'),
                'nqty_served' => DB::raw('(nqty - nqty_void - nqty_refund)'),
                'dserved_at' => $now,
                'nid_served_by' => $servedById,
            ]);

        if ($order->dcompleted_at === null) {
            $order->dcompleted_at = $now;
        }
    }

    /**
     * Format satu pesanan untuk layar dapur. Null bila tidak ada item yang perlu ditampilkan.
     *
     * Pesanan aktif hanya menampilkan item yang masih belum tersaji (qty = terkirim - tersaji).
     * Pesanan COMPLETED menampilkan seluruh item terkirim. $keepDetailId menjaga satu item tetap
     * tampil setelah dicentang, supaya kasir/dapur masih bisa membatalkan centang yang tidak sengaja.
     *
     * Dengan $historyView = true yang dikembalikan hanya item yang sudah tersaji (tab Riwayat);
     * pesanan COMPLETED tetap menampilkan seluruh item terkirim.
     *
     * @return array<string, mixed>|null
     */
    public function formatOrder(MposSalesH|MposSalesoffH $order, string $category, ?int $keepDetailId = null, bool $historyView = false): ?array
    {
        $legacy = $this->isLegacyOrder($order);
        $isCompleted = $order->cstatus === MposSalesH::STATUS_COMPLETED;

        $items = $order->details
            ->map(function (MposSalesD|MposSalesoffD $detail) use ($legacy, $isCompleted, $keepDetailId, $historyView): ?array {
                $sent = $this->sentQty($detail, $legacy);
                if ($sent <= 0) {
                    return null;
                }

                $served = $this->servedQty($detail, $sent);
                $pending = $sent - $served;

                if ($historyView) {
                    if ($served <= 0 && ! $isCompleted) {
                        return null;
                    }
                } elseif ($pending <= 0 && ! $isCompleted && (int) $detail->nid !== $keepDetailId) {
                    return null;
                }

                $fserved = $historyView ? true : $pending <= 0;

                return [
                    'nid' => (int) $detail->nid,
                    'nid_product' => (int) $detail->nid_product,
                    'nid_category' => $detail->product?->nid_category !== null ? (int) $detail->product->nid_category : null,
                    'ccategory_name' => $detail->product?->category?->cname,
                    'cname' => (string) $detail->cname,
                    'nqty' => $historyView ? ($served > 0 ? $served : $sent) : ($fserved ? $sent : $pending),
                    'cnote' => $this->cleanNote($detail->cnote),
                    'nqty_sent' => $sent,
                    'nqty_served' => $served,
                    'fserved' => $fserved,
                    'dserved_at' => $fserved ? $detail->dserved_at?->format(self::DATE_FORMAT) : null,
                    'nid_served_by' => $fserved ? $detail->nid_served_by : null,
                ];
            })
            ->filter()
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
     * Pesanan lama: sudah dibayar/selesai tetapi tidak satu pun itemnya tercatat terkirim ke dapur.
     * Seluruh itemnya dianggap terkirim (perilaku sebelum pemicu "Kirim ke Dapur").
     */
    private function isLegacyOrder(MposSalesH|MposSalesoffH $order): bool
    {
        if (! in_array($order->cstatus, [MposSalesH::STATUS_PAID, MposSalesH::STATUS_COMPLETED], true)) {
            return false;
        }

        return $order->details->sum(fn (MposSalesD|MposSalesoffD $detail): int => (int) $detail->nqty_sent) <= 0;
    }

    /**
     * Set nqty_sent = qty efektif untuk semua baris pesanan yang belum terkirim penuh.
     *
     * @param  class-string<MposSalesD|MposSalesoffD>  $detailClass
     */
    private function markAllSent(string $detailClass, MposSalesH|MposSalesoffH $order): void
    {
        $detailClass::query()
            ->where('nid_transaction', $order->nid)
            ->whereRaw('(nqty - nqty_void - nqty_refund) > 0')
            ->whereRaw('nqty_sent < (nqty - nqty_void - nqty_refund)')
            ->update(['nqty_sent' => DB::raw('(nqty - nqty_void - nqty_refund)')]);
    }

    /**
     * Qty yang sudah dikirim ke dapur (dibatasi qty efektif setelah void & refund).
     */
    private function sentQty(MposSalesD|MposSalesoffD $detail, bool $legacy): int
    {
        $effective = $this->effectiveQty($detail);

        return $legacy ? $effective : min(max(0, (int) $detail->nqty_sent), $effective);
    }

    /**
     * Qty yang sudah tersaji. Baris lama yang hanya punya dserved_at dianggap tersaji penuh.
     */
    private function servedQty(MposSalesD|MposSalesoffD $detail, int $sent): int
    {
        $served = (int) $detail->nqty_served;
        if ($served <= 0 && $detail->dserved_at !== null) {
            $served = $sent;
        }

        return max(0, min($served, $sent));
    }

    /**
     * Qty yang masih berlaku (qty dikurangi void & refund).
     */
    private function effectiveQty(MposSalesD|MposSalesoffD $detail): int
    {
        return max(0, (int) $detail->nqty - (int) $detail->nqty_void - (int) $detail->nqty_refund);
    }

    private function carryKey(int $productId, ?string $note): string
    {
        return $productId . '|' . $this->cleanNote($note);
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
