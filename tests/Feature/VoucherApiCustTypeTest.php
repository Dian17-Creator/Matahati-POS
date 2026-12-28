<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoucherApiCustTypeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('mpos_voucher', function (Blueprint $table): void {
            $table->increments('nid');
            $table->unsignedInteger('nid_outlet')->nullable();
            $table->string('ckode');
            $table->date('dstart');
            $table->date('dend')->nullable();
            $table->integer('nqty')->nullable();
            $table->integer('nredeem')->default(0);
            $table->string('cstatus')->default('Active');
        });
        Schema::create('mpos_product', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
            $table->unsignedInteger('nid_outlet');
            $table->boolean('fcombo')->default(false);
        });

        foreach (['mpos_grp_product', 'mpos_cust_type'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->increments('nid');
                $table->string('cname');
            });
        }

        foreach ([
            'mpos_voucher_grp_product' => 'nid_grp_product',
            'mpos_voucher_product' => 'nid_product',
            'mpos_voucher_combo' => 'nid_combo_product',
            'mpos_voucher_cust_type' => 'nid_cust_type',
        ] as $tableName => $column) {
            Schema::create($tableName, function (Blueprint $table) use ($column): void {
                $table->unsignedInteger('nid_voucher');
                $table->unsignedInteger($column);
            });
        }

        DB::table('mpos_cust_type')->insert([
            ['nid' => 21, 'cname' => 'Karyawan'],
            ['nid' => 25, 'cname' => 'MEMBER'],
            ['nid' => 30, 'cname' => 'KARYAWAN '],
        ]);
        DB::table('mpos_voucher')->insert(['nid' => 1, 'nid_outlet' => 7, 'ckode' => 'keluargahati', 'dstart' => now()->toDateString()]);
    }

    public function test_it_returns_every_customer_type_id_sharing_the_same_name(): void
    {
        DB::table('mpos_voucher_cust_type')->insert(['nid_voucher' => 1, 'nid_cust_type' => 30]);

        $voucher = $this->getJson('/api/vouchers?nid_outlet=7')->assertOk()->json('data.0');

        $this->assertEqualsCanonicalizing([21, 30], $voucher['cust_type_ids']);
        $this->assertSame(['KARYAWAN '], $voucher['cust_type_names']);
    }

    public function test_voucher_without_customer_type_stays_unrestricted(): void
    {
        $voucher = $this->getJson('/api/vouchers?nid_outlet=7')->assertOk()->json('data.0');

        $this->assertSame([], $voucher['cust_type_ids']);
    }
}
