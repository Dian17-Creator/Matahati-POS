<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ShiftController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShiftDualPaymentReversalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['mpos_sales_h', 'mpos_sls_h'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->increments('nid');

                foreach (['nid_shift', 'nid_parent_transaction', 'nid_payment', 'nid_payment_dual', 'nvisitor'] as $column) {
                    $table->integer($column)->nullable();
                }

                // Float, supaya pembagian porsi di SQLite tidak menjadi pembagian bilangan bulat.
                foreach (['ngrandtotal', 'ndp_amount', 'nsubtotal', 'ndiscount', 'ntax', 'nshipping_cost'] as $column) {
                    $table->float($column)->default(0);
                }

                $table->string('cstatus');
            });
        }

        Schema::create('mpos_payment', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
        });

        DB::table('mpos_payment')->insert([['nid' => 1, 'cname' => 'CASH'], ['nid' => 2, 'cname' => 'QRIS']]);
    }

    public function test_voiding_a_dual_payment_reduces_each_method_by_its_own_portion(): void
    {
        $sale = ['nid_shift' => 1, 'nid_payment' => 1, 'nid_payment_dual' => 2, 'ndp_amount' => 200000, 'ngrandtotal' => 554000, 'cstatus' => 'PAID'];
        $saleId = DB::table('mpos_sales_h')->insertGetId($sale);
        // Baris reversal dibuat tanpa data dual payment, sama seperti TransactionController::voidTransaction().
        DB::table('mpos_sales_h')->insert([
            'nid_shift' => 1, 'nid_parent_transaction' => $saleId, 'nid_payment' => 1, 'ngrandtotal' => -554000, 'cstatus' => 'VOID',
        ]);

        $controller = new class extends ShiftController
        {
            /**
             * @return array<string, mixed>
             */
            public function metrics(): array
            {
                return $this->attachShiftMetrics([], 1, 'ONLINE');
            }
        };

        $metrics = $controller->metrics();
        $breakdown = $metrics['payment_breakdown']->keyBy('name');

        $this->assertEquals([200000, 200000, 0], [$breakdown['CASH']['sales'], $breakdown['CASH']['void'], $breakdown['CASH']['net']]);
        $this->assertEquals([354000, 354000, 0], [$breakdown['QRIS']['sales'], $breakdown['QRIS']['void'], $breakdown['QRIS']['net']]);
        $this->assertEquals(200000, $metrics['cash_cancellation']);
    }
}
