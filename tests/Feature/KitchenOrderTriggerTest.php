<?php

namespace Tests\Feature;

use App\Models\MposSalesD;
use App\Models\MposSalesH;
use App\Services\KitchenOrderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Pemicu layar dapur adalah "Kirim ke Dapur" (nqty_sent), bukan pembayaran.
 * Kolom dapur dibuat manual di DB production, jadi test ini menambahkannya sendiri bila belum ada.
 */
class KitchenOrderTriggerTest extends TestCase
{
    private const CATEGORY = 'ONLINE';

    private KitchenOrderService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureKitchenColumns();
        Cache::flush();
        $this->service = app(KitchenOrderService::class);
    }

    /**
     * Skema minimal untuk layar dapur. Migrasi proyek memakai sintaks khusus MySQL sehingga
     * RefreshDatabase tidak bisa jalan di SQLite in-memory; tabel dibuat langsung di sini.
     */
    private function ensureKitchenColumns(): void
    {
        foreach (['mpos_sales_h', 'mpos_sls_h'] as $table) {
            Schema::create($table, function (Blueprint $t): void {
                $t->increments('nid');
                $t->string('cnotransaction')->nullable();
                $t->dateTime('dtransaction')->nullable();
                $t->dateTime('dpayment_date')->nullable();
                $t->dateTime('dcompleted_at')->nullable();
                $t->integer('nid_outlet')->nullable();
                $t->integer('nid_user')->nullable();
                $t->integer('nid_shift')->nullable();
                $t->string('cordertype')->nullable();
                $t->string('ctable')->nullable();
                $t->string('cname_customer')->nullable();
                $t->integer('nqueue')->nullable();
                $t->string('cnote')->nullable();
                $t->decimal('nsubtotal', 15, 2)->default(0);
                $t->decimal('ngrandtotal', 15, 2)->default(0);
                $t->decimal('npaid', 15, 2)->default(0);
                $t->integer('nitem')->default(0);
                $t->string('cstatus')->nullable();
            });
        }

        foreach (['mpos_sales_d', 'mpos_sls_d'] as $table) {
            Schema::create($table, function (Blueprint $t): void {
                $t->increments('nid');
                $t->integer('nid_transaction');
                $t->integer('nid_product');
                $t->string('cname')->nullable();
                $t->integer('nqty')->default(1);
                $t->integer('nqty_void')->default(0);
                $t->integer('nqty_refund')->default(0);
                $t->decimal('nprice', 15, 2)->default(0);
                $t->decimal('ncost', 15, 2)->default(0);
                $t->decimal('nsubtotal', 15, 2)->default(0);
                $t->string('cnote')->nullable();
                $t->boolean('bis_reward')->default(false);
                $t->integer('nqty_sent')->default(0);
                $t->integer('nqty_served')->default(0);
                $t->dateTime('dserved_at')->nullable();
                $t->integer('nid_served_by')->nullable();
            });
        }

        Schema::create('mpos_product', function (Blueprint $t): void {
            $t->increments('nid');
            $t->integer('nid_category')->nullable();
            $t->string('cname')->nullable();
        });
        Schema::create('mpos_grp_product', function (Blueprint $t): void {
            $t->increments('nid');
            $t->string('cname')->nullable();
        });
    }

    private function makeOrder(string $status, array $items): MposSalesH
    {
        $order = MposSalesH::create([
            'cnotransaction' => 'TRX-KITCHEN-' . random_int(1000, 9999),
            'dtransaction' => now(),
            'dpayment_date' => $status === MposSalesH::STATUS_PAID ? now() : null,
            'nid_outlet' => 1,
            'nid_user' => 1,
            'nid_shift' => 1,
            'cordertype' => 'DINE_IN',
            'nsubtotal' => 0,
            'ngrandtotal' => 0,
            'npaid' => 0,
            'nitem' => count($items),
            'cstatus' => $status,
        ]);

        foreach ($items as $productId => $item) {
            MposSalesD::create([
                'nid_transaction' => $order->nid,
                'nid_product' => $productId,
                'cname' => $item['name'] ?? "Item {$productId}",
                'nqty' => $item['qty'] ?? 1,
                'nprice' => 1000,
                'nsubtotal' => 1000,
                'cnote' => $item['note'] ?? null,
                'nqty_sent' => $item['sent'] ?? 0,
                'nqty_served' => $item['served'] ?? 0,
            ]);
        }

        return $order;
    }

    /** @return array{active: array<int, array<string, mixed>>, completed: array<int, array<string, mixed>>} */
    private function list(): array
    {
        return $this->service->listOrders(self::CATEGORY, 1, Carbon::today(), 50);
    }

    private function activeItemNames(MposSalesH $order): array
    {
        $found = collect($this->list()['active'])->firstWhere('nid', $order->nid);

        return $found ? collect($found['items'])->pluck('cname')->all() : [];
    }

    public function test_draft_only_appears_after_items_are_sent_to_kitchen(): void
    {
        $draft = $this->makeOrder(MposSalesH::STATUS_DRAFT, [1 => ['qty' => 1], 2 => ['qty' => 1]]);
        $this->assertSame([], $this->activeItemNames($draft));

        MposSalesD::where('nid_transaction', $draft->nid)->update(['nqty_sent' => 1]);
        $this->assertSame(['Item 1', 'Item 2'], $this->activeItemNames($draft));
    }

    public function test_second_send_shows_only_new_items_after_first_were_checked(): void
    {
        $draft = $this->makeOrder(MposSalesH::STATUS_DRAFT, [1 => ['sent' => 1], 2 => ['sent' => 1]]);
        $details = MposSalesD::where('nid_transaction', $draft->nid)->orderBy('nid')->get();

        $this->service->toggleItemServed(self::CATEGORY, $draft->nid, $details[0]->nid, true, 9);
        $this->service->toggleItemServed(self::CATEGORY, $draft->nid, $details[1]->nid, true, 9);

        // Semua tersaji: pesanan draft tidak tampil lagi, dan statusnya tidak berubah.
        $this->assertSame([], $this->activeItemNames($draft));
        $this->assertSame(MposSalesH::STATUS_DRAFT, $draft->fresh()->cstatus);

        // Kasir menambah item 3 dan 4 lalu kirim lagi (draft disimpan ulang: detail dibuat ulang).
        $servedMap = $this->service->captureServedMap(MposSalesD::class, $draft->nid);
        MposSalesD::where('nid_transaction', $draft->nid)->delete();

        $rows = [
            ['nid_product' => 1, 'cname' => 'Item 1', 'nqty' => 1, 'nprice' => 1000, 'nsubtotal' => 1000, 'cnote' => '[SENT:1]', 'nqty_sent' => 1],
            ['nid_product' => 2, 'cname' => 'Item 2', 'nqty' => 1, 'nprice' => 1000, 'nsubtotal' => 1000, 'cnote' => '[SENT:1]', 'nqty_sent' => 1],
            ['nid_product' => 3, 'cname' => 'Item 3', 'nqty' => 1, 'nprice' => 1000, 'nsubtotal' => 1000, 'cnote' => '[SENT:1]', 'nqty_sent' => 1],
            ['nid_product' => 4, 'cname' => 'Item 4', 'nqty' => 1, 'nprice' => 1000, 'nsubtotal' => 1000, 'cnote' => '[SENT:1]', 'nqty_sent' => 1],
        ];
        foreach ($rows as $row) {
            $row['nid_transaction'] = $draft->nid;
            MposSalesD::create($this->service->carryOverServed($row, $servedMap));
        }

        $this->assertSame(['Item 3', 'Item 4'], $this->activeItemNames($draft));
    }

    public function test_quantity_increase_after_serving_shows_only_the_difference(): void
    {
        $draft = $this->makeOrder(MposSalesH::STATUS_DRAFT, [1 => ['qty' => 2, 'sent' => 2, 'served' => 2]]);
        $this->assertSame([], $this->activeItemNames($draft));

        MposSalesD::where('nid_transaction', $draft->nid)->update(['nqty' => 3, 'nqty_sent' => 3]);

        $order = collect($this->list()['active'])->firstWhere('nid', $draft->nid);
        $this->assertSame(1, $order['items'][0]['nqty']);
    }

    public function test_paid_order_completes_when_all_items_are_served(): void
    {
        $paid = $this->makeOrder(MposSalesH::STATUS_PAID, [1 => ['sent' => 1], 2 => ['sent' => 1]]);
        $details = MposSalesD::where('nid_transaction', $paid->nid)->orderBy('nid')->get();

        $first = $this->service->toggleItemServed(self::CATEGORY, $paid->nid, $details[0]->nid, true, 9);
        $this->assertFalse($first['completed']);

        $second = $this->service->toggleItemServed(self::CATEGORY, $paid->nid, $details[1]->nid, true, 9);
        $this->assertTrue($second['completed']);
        $this->assertSame(MposSalesH::STATUS_COMPLETED, $paid->fresh()->cstatus);

        $this->assertSame([], $this->activeItemNames($paid));
        $this->assertNotNull(collect($this->list()['completed'])->firstWhere('nid', $paid->nid));
    }

    public function test_served_item_moves_to_history_even_when_order_is_not_complete(): void
    {
        $paid = $this->makeOrder(MposSalesH::STATUS_PAID, [1 => ['sent' => 1], 2 => ['sent' => 1]]);
        $details = MposSalesD::where('nid_transaction', $paid->nid)->orderBy('nid')->get();

        $result = $this->service->toggleItemServed(self::CATEGORY, $paid->nid, $details[0]->nid, true, 9);
        $this->assertFalse($result['completed']);
        $this->assertSame(['Item 2'], collect($result['active_order']['items'])->pluck('cname')->all());
        $this->assertSame(['Item 1'], collect($result['history_order']['items'])->pluck('cname')->all());

        $this->assertSame(MposSalesH::STATUS_PAID, $paid->fresh()->cstatus);
        $this->assertSame(['Item 2'], $this->activeItemNames($paid));

        $history = collect($this->list()['completed'])->firstWhere('nid', $paid->nid);
        $this->assertNotNull($history);
        $this->assertSame(['Item 1'], collect($history['items'])->pluck('cname')->all());
        $this->assertTrue($history['items'][0]['fserved']);
    }

    public function test_legacy_paid_order_without_sent_data_shows_all_items(): void
    {
        $legacy = $this->makeOrder(MposSalesH::STATUS_PAID, [1 => ['qty' => 2], 2 => ['qty' => 1]]);

        $this->assertSame(['Item 1', 'Item 2'], $this->activeItemNames($legacy));
    }

    public function test_paid_order_hides_items_that_were_never_sent(): void
    {
        $paid = $this->makeOrder(MposSalesH::STATUS_PAID, [1 => ['sent' => 1], 2 => ['sent' => 0]]);

        $this->assertSame(['Item 1'], $this->activeItemNames($paid));
    }

    public function test_send_all_to_kitchen_marks_paid_order_items_as_sent(): void
    {
        $paid = $this->makeOrder(MposSalesH::STATUS_PAID, [1 => ['sent' => 1, 'served' => 1], 2 => ['sent' => 0]]);

        $this->assertSame([], $this->activeItemNames($paid));

        $this->service->sendAllToKitchen(self::CATEGORY, $paid->nid);

        $this->assertSame(['Item 2'], $this->activeItemNames($paid));
    }

    public function test_unchecking_reopens_the_item(): void
    {
        $draft = $this->makeOrder(MposSalesH::STATUS_DRAFT, [1 => ['qty' => 2, 'sent' => 2]]);
        $detail = MposSalesD::where('nid_transaction', $draft->nid)->first();

        $this->service->toggleItemServed(self::CATEGORY, $draft->nid, $detail->nid, true, 9);
        $this->assertSame([], $this->activeItemNames($draft));

        $this->service->toggleItemServed(self::CATEGORY, $draft->nid, $detail->nid, false, 9);
        $order = collect($this->list()['active'])->firstWhere('nid', $draft->nid);
        $this->assertSame(2, $order['items'][0]['nqty']);
    }

    public function test_item_can_be_served_partially_without_marking_all_served(): void
    {
        $draft = $this->makeOrder(MposSalesH::STATUS_DRAFT, [1 => ['qty' => 2, 'sent' => 2]]);
        $detail = MposSalesD::where('nid_transaction', $draft->nid)->first();

        $this->service->toggleItemServed(self::CATEGORY, $draft->nid, $detail->nid, false, 9, 1);

        $detail->refresh();
        $this->assertSame(1, (int) $detail->nqty_served);
        $this->assertNull($detail->dserved_at);

        // Sisa 1 porsi masih tampil di tab aktif, dengan total terkirim dan tersaji terbaca klien.
        $order = collect($this->list()['active'])->firstWhere('nid', $draft->nid);
        $this->assertSame(1, $order['items'][0]['nqty']);
        $this->assertFalse($order['items'][0]['fserved']);
        $this->assertSame(2, $order['items'][0]['nqty_sent']);
        $this->assertSame(1, $order['items'][0]['nqty_served']);

        // Porsi kedua disajikan: item tersaji penuh.
        $this->service->toggleItemServed(self::CATEGORY, $draft->nid, $detail->nid, true, 9, 2);
        $detail->refresh();
        $this->assertSame(2, (int) $detail->nqty_served);
        $this->assertNotNull($detail->dserved_at);
        $this->assertSame([], $this->activeItemNames($draft));
    }

    public function test_served_quantity_is_clamped_to_sent_quantity(): void
    {
        $draft = $this->makeOrder(MposSalesH::STATUS_DRAFT, [1 => ['qty' => 2, 'sent' => 2]]);
        $detail = MposSalesD::where('nid_transaction', $draft->nid)->first();

        $this->service->toggleItemServed(self::CATEGORY, $draft->nid, $detail->nid, true, 9, 99);

        $this->assertSame(2, (int) $detail->fresh()->nqty_served);
    }

    public function test_paid_order_completes_only_after_every_portion_is_served(): void
    {
        $paid = $this->makeOrder(MposSalesH::STATUS_PAID, [1 => ['qty' => 2, 'sent' => 2]]);
        $detail = MposSalesD::where('nid_transaction', $paid->nid)->first();

        $first = $this->service->toggleItemServed(self::CATEGORY, $paid->nid, $detail->nid, false, 9, 1);
        $this->assertFalse($first['completed']);
        $this->assertSame(MposSalesH::STATUS_PAID, $paid->fresh()->cstatus);

        $second = $this->service->toggleItemServed(self::CATEGORY, $paid->nid, $detail->nid, true, 9, 2);
        $this->assertTrue($second['completed']);
        $this->assertSame(MposSalesH::STATUS_COMPLETED, $paid->fresh()->cstatus);

        // Membatalkan satu porsi membuka kembali pesanan.
        $reopened = $this->service->toggleItemServed(self::CATEGORY, $paid->nid, $detail->nid, false, 9, 1);
        $this->assertFalse($reopened['completed']);
        $this->assertSame(MposSalesH::STATUS_PAID, $paid->fresh()->cstatus);
    }

    public function test_resolve_sent_qty_prefers_field_and_falls_back_to_note_marker(): void
    {
        $this->assertSame(2, $this->service->resolveSentQty(['nqty_sent' => 2], 3));
        $this->assertSame(3, $this->service->resolveSentQty(['nqty_sent' => 9], 3));
        $this->assertSame(2, $this->service->resolveSentQty(['cnote' => 'pedas [SENT:2]'], 3));
        $this->assertSame(0, $this->service->resolveSentQty(['cnote' => 'pedas'], 3));
    }
}
