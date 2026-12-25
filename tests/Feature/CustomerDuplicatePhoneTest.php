<?php

namespace Tests\Feature;

use App\Imports\CustomersImport;
use App\Models\MposCust;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerDuplicatePhoneTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Log aktivitas (event model) di luar cakupan test ini.
        Event::fake();

        // Migration lama project tidak bisa dijalankan di SQLite, jadi hanya tabel yang dipakai yang dibuat.
        Schema::create('mpos_outlet', function (Blueprint $table): void {
            $table->increments('nid');
            $table->integer('nid_business')->nullable();
        });

        Schema::create('mpos_business', function (Blueprint $table): void {
            $table->increments('nid');
        });

        Schema::create('mpos_customer_business', function (Blueprint $table): void {
            $table->integer('nid_customer');
            $table->integer('nid_business');
        });

        Schema::create('mpos_cust_type', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
        });

        Schema::create('mpos_cust', function (Blueprint $table): void {
            $table->increments('nid');
            $table->integer('nid_type')->nullable();
            $table->integer('nid_outlet')->nullable();
            $table->string('cname');

            foreach (['cphone', 'cmembership_no', 'cemail', 'cgender', 'dbirth', 'caddress', 'cpostal_code', 'cdistrict', 'ccity', 'cprovince', 'ccountry', 'dlast_transaction'] as $column) {
                $table->string($column)->nullable();
            }

            $table->boolean('factive')->default(true);
        });

        // Outlet 1 dan 2 satu bisnis, outlet 3 bisnis lain.
        \DB::table('mpos_business')->insert([['nid' => 1], ['nid' => 2]]);
        \DB::table('mpos_outlet')->insert([
            ['nid' => 1, 'nid_business' => 1],
            ['nid' => 2, 'nid_business' => 1],
            ['nid' => 3, 'nid_business' => 2],
        ]);
    }

    public function test_import_rejects_phone_numbers_that_are_already_registered(): void
    {
        MposCust::create(['cname' => 'Budi', 'cphone' => '081200001111', 'nid_outlet' => 2]);

        $import = new CustomersImport(1);
        $import->collection(collect([
            collect(['name' => 'Budi S', 'phone' => '6281200001111']),
            collect(['name' => 'Sari', 'phone' => '081200002222']),
            collect(['name' => 'Sari Kembar', 'phone' => '+62 812-0000-2222']),
            collect(['name' => 'Tanpa Nomor', 'phone' => null]),
        ]));

        $this->assertSame(2, $import->importedCount);
        $this->assertSame([2, 4], array_column($import->rejectedRows, 'row'));
        $this->assertSame(['Budi', 'Sari', 'Tanpa Nomor'], MposCust::orderBy('nid')->pluck('cname')->all());
    }

    public function test_import_allows_phone_number_registered_in_another_business(): void
    {
        MposCust::create(['cname' => 'Budi', 'cphone' => '081200001111', 'nid_outlet' => 3]);

        $import = new CustomersImport(1);
        $import->collection(collect([collect(['name' => 'Budi', 'phone' => '081200001111'])]));

        $this->assertSame(1, $import->importedCount);
        $this->assertSame([], $import->rejectedRows);
    }

    public function test_adding_from_web_rejects_registered_phone_number(): void
    {
        MposCust::create(['cname' => 'Budi', 'cphone' => '081200001111', 'nid_outlet' => 2]);

        $this->startSession();

        $this->withoutMiddleware()
            ->post(route('customers.store'), ['cname' => 'Andi', 'cphone' => '81200001111', 'outlet_ids' => [1]])
            ->assertSessionHasErrors('cphone');

        $this->assertSame('Nomor HP sudah terdaftar atas nama Budi.', session('errors')->first('cphone'));

        $this->assertSame(1, MposCust::count());
    }
}
