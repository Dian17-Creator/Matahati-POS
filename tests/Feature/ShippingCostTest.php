<?php

namespace Tests\Feature;

use App\Models\MposCust;
use App\Models\MposSalesH;
use App\Models\MposShift;
use App\Models\MposUser;
use App\Models\Muser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShippingCostTest extends TestCase
{
    use RefreshDatabase;

    protected Muser $user;

    protected MposUser $mposUser;

    protected function setUp(): void
    {
        parent::setUp();

        // Kolom ongkir dibuat manual di database; untuk test (SQLite in-memory) ditambahkan di sini.
        foreach (['mpos_sales_h', 'mpos_sls_h'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'nshipping_cost')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->decimal('nshipping_cost', 15, 2)->default(0);
                    $blueprint->string('ccourier', 50)->nullable();
                });
            }
        }

        $this->user = Muser::factory()->create();
        $this->mposUser = MposUser::create([
            'nid_user' => $this->user->id,
            'nid_outlet' => 1,
            'cname' => 'Test User',
            'fcashier' => true,
        ]);

        MposShift::create([
            'nid_outlet' => 1,
            'nid_user' => $this->mposUser->nid,
            'cshift_no' => 'SH-SHIP-1',
            'dopened_at' => now(),
            'nopening_cash' => 0,
            'cstatus' => 'OPEN',
            'ncancellation_cash' => 0,
            'nrefund_cash' => 0,
        ]);
    }

    protected function createTransaction(string $status, ?int $customerId, float $shipping = 0): MposSalesH
    {
        return MposSalesH::create([
            'cnotransaction' => 'TRX-SHIP-'.random_int(1000, 9999),
            'dtransaction' => now(),
            'nid_outlet' => 1,
            'nid_user' => $this->mposUser->nid,
            'nid_customer' => $customerId,
            'cordertype' => 'DINE_IN',
            'nsubtotal' => 50000,
            'ngrandtotal' => 50000 + $shipping,
            'nshipping_cost' => $shipping,
            'npaid' => 0,
            'nremaining_amount' => 50000 + $shipping,
            'nitem' => 1,
            'cstatus' => $status,
        ]);
    }

    protected function createCustomer(): MposCust
    {
        return MposCust::create([
            'cname' => 'Abas Syahbana',
            'cphone' => '081558567630',
            'nid_outlet' => 1,
            'factive' => true,
        ]);
    }

    public function test_update_shipping_recalculates_grand_total_for_pending_transaction(): void
    {
        $customer = $this->createCustomer();
        $trx = $this->createTransaction(MposSalesH::STATUS_PENDING, $customer->nid, 10000);

        $response = $this->actingAs($this->user)->putJson("/api/pos/transactions/{$trx->nid}/shipping", [
            'nshipping_cost' => 15000,
            'ccourier' => 'JNE',
        ]);

        $response->assertOk();
        $trx->refresh();

        $this->assertEquals(15000, (float) $trx->nshipping_cost);
        $this->assertEquals(65000, (float) $trx->ngrandtotal);
        $this->assertEquals(65000, (float) $trx->nremaining_amount);
        $this->assertSame('JNE', $trx->ccourier);
    }

    public function test_update_shipping_to_zero_removes_courier_and_cost(): void
    {
        $customer = $this->createCustomer();
        $trx = $this->createTransaction(MposSalesH::STATUS_DRAFT, $customer->nid, 10000);

        $this->actingAs($this->user)->putJson("/api/pos/transactions/{$trx->nid}/shipping", [
            'nshipping_cost' => 0,
        ])->assertOk();

        $trx->refresh();

        $this->assertEquals(0, (float) $trx->nshipping_cost);
        $this->assertEquals(50000, (float) $trx->ngrandtotal);
        $this->assertNull($trx->ccourier);
    }

    public function test_update_shipping_is_rejected_for_paid_transaction(): void
    {
        $customer = $this->createCustomer();
        $trx = $this->createTransaction(MposSalesH::STATUS_PAID, $customer->nid, 10000);

        $this->actingAs($this->user)->putJson("/api/pos/transactions/{$trx->nid}/shipping", [
            'nshipping_cost' => 20000,
        ])->assertStatus(422);

        $trx->refresh();
        $this->assertEquals(10000, (float) $trx->nshipping_cost);
        $this->assertEquals(60000, (float) $trx->ngrandtotal);
    }

    public function test_update_shipping_requires_customer_on_transaction(): void
    {
        $trx = $this->createTransaction(MposSalesH::STATUS_PENDING, null);

        $this->actingAs($this->user)->putJson("/api/pos/transactions/{$trx->nid}/shipping", [
            'nshipping_cost' => 12000,
        ])->assertStatus(422);

        $trx->refresh();
        $this->assertEquals(0, (float) $trx->nshipping_cost);
    }

    public function test_current_shift_reports_shipping_separately_from_sales(): void
    {
        $customer = $this->createCustomer();
        $shift = MposShift::where('cstatus', 'OPEN')->firstOrFail();

        $paid = $this->createTransaction(MposSalesH::STATUS_PAID, $customer->nid, 50000);
        $paid->update(['nid_shift' => $shift->nid]);

        $response = $this->actingAs($this->user)->getJson('/api/shifts/current?nid_outlet=1');

        $response->assertOk();
        // Ongkir tetap ada di total gross (uang diterima) namun dilaporkan terpisah untuk penjualan nett.
        $this->assertEquals(100000, (float) $response->json('data.nsales_cash'));
        $this->assertEquals(50000, (float) $response->json('data.total_shipping'));
    }

    public function test_store_rejects_shipping_cost_without_customer(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/pos/transactions', [
            'nid_outlet' => 1,
            'cordertype' => 'DINE_IN',
            'nshipping_cost' => 12000,
            'details' => [],
        ]);

        $response->assertStatus(422);
        $this->assertSame(0, MposSalesH::count());
    }
}
