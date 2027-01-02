<?php

namespace Tests\Feature;

use App\Models\MposShift;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShiftAutoCloseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Skema minimal: migrasi penuh proyek tidak bisa dijalankan di SQLite.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

        Schema::create('mpos_outlet', fn (Blueprint $t) => $t->increments('nid'));
        Schema::create('mpos_payment', function (Blueprint $t) {
            $t->increments('nid');
            $t->string('cname');
        });
        Schema::create('mpos_shift', function (Blueprint $t) {
            $t->increments('nid');
            $t->integer('nid_outlet');
            $t->integer('nid_user');
            $t->string('cshift_no');
            $t->dateTime('dopened_at');
            $t->dateTime('dclosed_at')->nullable();
            foreach (['nopening_cash', 'nsales_cash', 'nrefund_cash', 'ncancellation_cash', 'ncash_in', 'ncash_out', 'nexpected_cash', 'nactual_cash', 'ndifference'] as $column) {
                $t->decimal($column, 15, 2)->nullable();
            }
            $t->integer('nid_closed_by')->nullable();
            $t->string('cstatus');
            $t->timestamps();
        });
        foreach (['mpos_sales_h', 'mpos_sls_h'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->increments('nid');
                $t->integer('nid_shift');
                $t->integer('nid_parent_transaction')->nullable();
                $t->integer('nid_payment')->nullable();
                $t->integer('nid_payment_dual')->nullable();
                $t->decimal('ndp_amount', 15, 2)->nullable();
                $t->decimal('ngrandtotal', 15, 2);
                $t->string('cstatus');
            });
        }
    }

    public function test_auto_close_closes_open_shifts_without_counted_cash(): void
    {
        $open = $this->makeShift('SH-TEST-0001', 'OPEN');
        $closed = $this->makeShift('SH-TEST-0002', 'CLOSED');
        $cashId = DB::table('mpos_payment')->insertGetId(['cname' => 'CASH']);
        DB::table('mpos_sales_h')->insert([
            'nid_shift' => $open->nid,
            'nid_payment' => $cashId,
            'ngrandtotal' => 50000,
            'cstatus' => 'PAID',
        ]);

        $this->artisan('shift:auto-close')->assertExitCode(0);

        $open->refresh();
        $this->assertSame('CLOSED', $open->cstatus);
        $this->assertEquals(150000, (float) $open->nexpected_cash);
        $this->assertNull($open->nactual_cash);
        $this->assertNull($open->ndifference);
        $this->assertNull($open->nid_closed_by);
        $this->assertNotNull($open->dclosed_at);
        $this->assertNull($closed->refresh()->dclosed_at);
    }

    private function makeShift(string $number, string $status): MposShift
    {
        return MposShift::create([
            'nid_outlet' => 1,
            'nid_user' => 1,
            'cshift_no' => $number,
            'dopened_at' => now(),
            'nopening_cash' => 100000,
            'ncash_in' => 0,
            'ncash_out' => 0,
            'cstatus' => $status,
        ]);
    }
}
