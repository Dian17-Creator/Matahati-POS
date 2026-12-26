<?php

namespace Tests\Feature;

use App\Models\MposPurchaseD;
use App\Models\MposPurchaseH;
use App\Services\ActivityLogService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurchaseShippingCostTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tabel pembelian tidak punya migration, jadi dibuat minimal di SQLite in-memory.
        $this->assertSame('sqlite', config('database.default'));

        Schema::create('mpos_purchase_h', function (Blueprint $table): void {
            $table->increments('nid');
            foreach (['cdoc_type', 'cno_purchase', 'cno_reference', 'cstatus', 'cpayment_status', 'cnote'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['dpurchase', 'ddue_date', 'dcreated'] as $column) {
                $table->dateTime($column)->nullable();
            }
            foreach (['nid_supplier', 'nid_outlet', 'nid_user'] as $column) {
                $table->integer($column)->nullable();
            }
            $table->decimal('ntotal_amount', 15, 2)->default(0);
            $table->decimal('nshipping_cost', 15, 2)->default(0);
        });

        Schema::create('mpos_purchase_d', function (Blueprint $table): void {
            $table->increments('nid');
            $table->integer('nid_purchase');
            $table->integer('nqty');
            $table->decimal('ncost', 15, 2);
            $table->decimal('nsubtotal', 15, 2);
        });

        foreach (['mpos_supplier', 'mpos_outlet'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->increments('nid');
                $table->string('cname')->nullable();
            });
            \DB::table($name)->insert(['nid' => 1, 'cname' => 'Test']);
        }

        $this->withoutMiddleware();
        $this->mock(ActivityLogService::class)->shouldIgnoreMissing();
    }

    private function createPurchase(string $status = MposPurchaseH::STATUS_PENDING): MposPurchaseH
    {
        $purchase = MposPurchaseH::create([
            'cno_purchase' => 'PO26122600000001',
            'nid_supplier' => 1,
            'nid_outlet' => 1,
            'cstatus' => $status,
            'ntotal_amount' => 20000,
        ]);

        MposPurchaseD::create(['nid_purchase' => $purchase->nid, 'nqty' => 2, 'ncost' => 10000, 'nsubtotal' => 20000]);

        return $purchase;
    }

    public function test_store_saves_shipping_cost_into_total_amount(): void
    {
        $this->post(route('purchases.store'), [
            'nid_supplier' => 1,
            'nid_outlet' => 1,
            'dpurchase' => '2026-12-26',
            'nshipping_cost' => 5000,
        ])->assertSessionHas('success');

        $purchase = MposPurchaseH::firstOrFail();

        $this->assertEquals(5000, (float) $purchase->nshipping_cost);
        $this->assertEquals(5000, (float) $purchase->ntotal_amount);
    }

    public function test_update_shipping_recalculates_total_of_pending_purchase(): void
    {
        $purchase = $this->createPurchase();

        $this->patch(route('purchases.update-shipping', $purchase->nid), ['nshipping_cost' => 7500])
            ->assertSessionHas('success');
        $this->assertEquals(27500, (float) $purchase->refresh()->ntotal_amount);

        $this->patch(route('purchases.update-shipping', $purchase->nid), ['nshipping_cost' => 0]);
        $this->assertEquals(20000, (float) $purchase->refresh()->ntotal_amount);
    }

    public function test_update_shipping_rejects_negative_value(): void
    {
        $purchase = $this->createPurchase();

        $this->patch(route('purchases.update-shipping', $purchase->nid), ['nshipping_cost' => -1])
            ->assertSessionHas('error');

        $this->assertEquals(20000, (float) $purchase->refresh()->ntotal_amount);
    }

    public function test_update_shipping_is_rejected_after_purchase_is_received(): void
    {
        $purchase = $this->createPurchase(MposPurchaseH::STATUS_RECEIVED);

        $this->patch(route('purchases.update-shipping', $purchase->nid), ['nshipping_cost' => 7500])
            ->assertSessionHas('error');

        $this->assertEquals(0, (float) $purchase->refresh()->nshipping_cost);
        $this->assertEquals(20000, (float) $purchase->ntotal_amount);
    }

    public function test_removing_item_keeps_shipping_cost_in_total(): void
    {
        $purchase = $this->createPurchase();
        $this->patch(route('purchases.update-shipping', $purchase->nid), ['nshipping_cost' => 7500]);

        $this->delete(route('purchases.remove-item', [$purchase->nid, $purchase->details()->first()->nid]))
            ->assertSessionHas('success');

        $this->assertEquals(7500, (float) $purchase->refresh()->ntotal_amount);
    }
}
