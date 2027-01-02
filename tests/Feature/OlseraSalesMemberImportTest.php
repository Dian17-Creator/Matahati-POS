<?php

namespace Tests\Feature;

use App\Imports\OlseraSalesImport;
use App\Models\MposCust;
use App\Models\MposLoyaltyPoint;
use App\Models\MposSalesH;
use App\Services\LoyaltyPointService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OlseraSalesMemberImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Log aktivitas (event model) di luar cakupan test ini.
        Event::fake();

        // Perhitungan poin memakai GREATEST milik MySQL.
        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', fn ($first, $second) => max($first, $second));

        // Migration lama project tidak bisa dijalankan di SQLite, jadi hanya tabel yang dipakai yang dibuat.
        $this->createTable('mpos_outlet', ['nid_business', 'nid_dept', 'ctransaction_type']);
        $this->createTable('mpos_business', []);
        $this->createTable('mpos_customer_business', ['nid_customer', 'nid_business']);
        $this->createTable('mpos_cust_type', ['cname', 'nid_outlet']);
        $this->createTable('mpos_cust', ['nid_type', 'nid_outlet', 'cname', 'cphone', 'cmembership_no', 'cemail', 'factive', 'dlast_transaction']);
        $this->createTable('mpos_user', ['nid_user', 'nid_outlet', 'fcashier']);
        $this->createTable('muser', ['cname', 'cfullname', 'cemail']);
        $this->createTable('mpos_payment', ['cname']);
        $this->createTable('mpos_product', ['nloyalty_point']);
        $this->createTable('mpos_sales_d', ['nid_transaction', 'nid_product', 'nqty', 'nqty_void', 'nqty_refund', 'bis_reward']);
        $this->createTable('mpos_sls_h', ['csource']);
        $this->createTable('mpos_sales_h', [
            'cnotransaction', 'dtransaction', 'nid_outlet', 'nid_user', 'nid_customer', 'cname_customer', 'nid_shift',
            'nid_payment', 'nid_voucher', 'nqueue', 'cordertype', 'nvisitor', 'ctable', 'nsubtotal', 'ndiscount', 'ntax',
            'nservice_charge', 'nrounding', 'ngrandtotal', 'npaid', 'nchange', 'nitem', 'cnote', 'cstatus', 'csource',
            'ntotal_cost', 'ntotal_profit', 'dcreated', 'nid_parent_transaction', 'nid_payment_dual', 'ndp_amount',
        ]);
        $this->createTable('mpos_loyalty_points', [
            'cphone_norm', 'nid_customer', 'nid_outlet', 'nid_dept', 'ctransaction_source', 'nid_transaction',
            'cnotransaction', 'ctype', 'npoint_earned', 'npoint_redeemed', 'dtransaction', 'dexpired_at', 'cnote',
            'created_at', 'updated_at',
        ]);

        DB::table('mpos_business')->insert(['nid' => 1]);
        DB::table('mpos_outlet')->insert(['nid' => 1, 'nid_business' => 1]);
        DB::table('mpos_user')->insert(['nid' => 1, 'nid_user' => 1, 'nid_outlet' => 1]);
        DB::table('mpos_product')->insert(['nid' => 1, 'nloyalty_point' => 1]);
        DB::table('mpos_cust_type')->insert([
            ['nid' => 1, 'cname' => 'Member', 'nid_outlet' => 1],
            ['nid' => 2, 'cname' => 'Reseller', 'nid_outlet' => 1],
        ]);
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function createTable(string $name, array $columns): void
    {
        Schema::create($name, function (Blueprint $table) use ($columns): void {
            $table->increments('nid');

            foreach ($columns as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function row(string $orderNo, array $overrides = []): Collection
    {
        return collect(array_merge([
            'order_no' => $orderNo,
            'order_date' => '2026-12-01',
            'order_time' => '10:00:00',
            'total_qty' => 2,
            'paid' => 1,
            'net_amount' => 36000,
            'customer_id' => '51413018',
            'customer_type' => 'member',
            'customer_name' => 'ica',
            'customer_phone' => '+6282234102226',
        ], $overrides));
    }

    private function import(Collection ...$rows): OlseraSalesImport
    {
        $import = new OlseraSalesImport(1, 1, false);
        $import->collection(collect($rows));

        return $import;
    }

    private function addDetail(int $transactionId, int $quantity): void
    {
        DB::table('mpos_sales_d')->insert([
            'nid_transaction' => $transactionId, 'nid_product' => 1, 'nqty' => $quantity,
            'nqty_void' => 0, 'nqty_refund' => 0, 'bis_reward' => 0,
        ]);
    }

    public function test_it_creates_each_member_once_and_maps_unknown_types_to_member(): void
    {
        $import = $this->import(
            $this->row('A1'),
            $this->row('A2', ['customer_phone' => '082234102226']),
            $this->row('A3', ['customer_id' => '2', 'customer_name' => 'emma', 'customer_phone' => '081994427520', 'customer_type' => 'reseller']),
            $this->row('A4', ['customer_id' => '3', 'customer_name' => 'emmy', 'customer_phone' => '', 'customer_type' => 'vip']),
            $this->row('A5', ['customer_id' => '', 'customer_name' => '', 'customer_phone' => '']),
        );

        $this->assertSame(3, $import->results['new_customer_count']);
        $this->assertSame(['ica' => 1, 'emma' => 2, 'emmy' => 1], MposCust::orderBy('nid')->get()->pluck('nid_type', 'cname')->all());
        $this->assertSame([1, 1, 2, 3, null], MposSalesH::orderBy('nid')->pluck('nid_customer')->map(fn ($id) => $id === null ? null : (int) $id)->all());
        $this->assertSame(3, DB::table('mpos_customer_business')->count());
    }

    public function test_it_matches_an_existing_member_by_local_phone_format(): void
    {
        MposCust::create(['cname' => 'Putri', 'cphone' => '085230659098', 'nid_outlet' => 1]);

        $import = $this->import($this->row('A1', ['customer_id' => '39572817', 'customer_name' => 'putri awalina', 'customer_phone' => '085230659098']));

        $this->assertSame(0, $import->results['new_customer_count']);
        $this->assertSame(1, MposCust::count());
        $this->assertSame('Putri', MposCust::first()->cname);
    }

    public function test_it_links_an_old_transaction_and_counts_its_points(): void
    {
        DB::table('mpos_sales_h')->insert([
            'nid' => 10, 'cnotransaction' => 'A1', 'dtransaction' => '2026-12-01 10:00:00', 'nid_outlet' => 1,
            'ngrandtotal' => 36000, 'cstatus' => MposSalesH::STATUS_PAID, 'csource' => 'OLSERA',
        ]);
        $this->addDetail(10, 2);

        $import = $this->import($this->row('A1'));
        $this->import($this->row('A1'));

        $this->assertSame(1, $import->results['linked_order_count']);
        $this->assertSame(1, MposCust::count());
        $this->assertSame(1, MposLoyaltyPoint::count());
        $this->assertSame(2.0, (float) MposLoyaltyPoint::sum('npoint_earned'));
    }

    public function test_it_splits_dual_payment_and_replaces_existing_transactions_when_asked(): void
    {
        DB::table('mpos_payment')->insert([['nid' => 1, 'cname' => 'CASH'], ['nid' => 2, 'cname' => 'QRIS']]);
        $singlePayment = $this->row('A1', ['payment_mode' => 'QRIS', 'total_amount' => 26400]);
        $dualPayment = $this->row('A1', [
            'net_amount' => 33000, 'total_amount' => 26400,
            'payment_mode' => 'QRIS', 'payment_amount' => 13200,
            'payment_mode_2' => 'CASH', 'payment_amount_2' => 13200,
        ]);

        $this->import($singlePayment);
        $this->assertSame(1, $this->import($dualPayment)->results['conflict_skipped']);
        $this->assertNull(MposSalesH::sole()->nid_payment_dual);

        $import = new OlseraSalesImport(1, 1, false, true);
        $import->collection(collect([$dualPayment]));

        $sale = MposSalesH::sole();
        $this->assertSame(1, $import->results['updated_count']);
        $this->assertSame([2, 1], [$sale->nid_payment, $sale->nid_payment_dual]);
        $this->assertSame(13200.0, (float) $sale->ndp_amount);
        $this->assertSame(26400.0, (float) $sale->ngrandtotal);
    }

    public function test_replacing_skips_voided_transactions(): void
    {
        $this->import($this->row('A1'));
        MposSalesH::query()->update(['cstatus' => MposSalesH::STATUS_VOID]);

        $import = new OlseraSalesImport(1, 1, false, true);
        $import->collection(collect([$this->row('A1')]));

        $this->assertSame(0, $import->results['updated_count']);
        $this->assertSame(MposSalesH::STATUS_VOID, MposSalesH::sole()->cstatus);
    }

    public function test_opening_balance_covers_earlier_imported_transactions_only(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        $this->import($this->row('A1'), $this->row('A2', ['order_date' => '2026-12-20']));
        [$before, $after] = MposSalesH::orderBy('nid')->get()->all();
        $this->addDetail($before->nid, 2);
        $this->addDetail($after->nid, 3);

        $points = app(LoyaltyPointService::class);
        $points->syncTransaction($before);
        $points->setOpeningBalance(MposCust::first(), 50);
        $points->syncTransaction($before);
        $points->syncTransaction($after);

        $this->assertSame(53.0, (float) MposLoyaltyPoint::sum('npoint_earned'));
    }
}
