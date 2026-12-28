<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoucherApiComboTest extends TestCase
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

        DB::table('mpos_grp_product')->insert(['nid' => 1, 'cname' => 'MAKANAN']);
        DB::table('mpos_product')->insert([
            ['nid' => 1, 'cname' => 'Paket Outlet 1', 'nid_outlet' => 1, 'fcombo' => 1],
            ['nid' => 2, 'cname' => 'Paket Outlet 2', 'nid_outlet' => 2, 'fcombo' => 1],
            ['nid' => 3, 'cname' => 'Paket Lain', 'nid_outlet' => 1, 'fcombo' => 1],
            ['nid' => 4, 'cname' => 'Nasi', 'nid_outlet' => 1, 'fcombo' => 0],
        ]);
    }

    private function createVoucher(int $id): void
    {
        DB::table('mpos_voucher')->insert(['nid' => $id, 'nid_outlet' => 1, 'ckode' => "V{$id}", 'dstart' => now()->toDateString()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchVoucher(): array
    {
        return $this->getJson('/api/vouchers?nid_outlet=1')->assertOk()->json('data.0');
    }

    public function test_all_combos_are_listed_when_voucher_is_limited_to_a_category(): void
    {
        $this->createVoucher(1);
        DB::table('mpos_voucher_grp_product')->insert(['nid_voucher' => 1, 'nid_grp_product' => 1]);

        $voucher = $this->fetchVoucher();

        $this->assertEqualsCanonicalizing([1, 3], $voucher['combo_product_ids']);
        $this->assertSame(['Semua Paket'], $voucher['combo_product_names']);
    }

    public function test_selected_combos_are_kept_as_is(): void
    {
        $this->createVoucher(1);
        DB::table('mpos_voucher_grp_product')->insert(['nid_voucher' => 1, 'nid_grp_product' => 1]);
        DB::table('mpos_voucher_combo')->insert(['nid_voucher' => 1, 'nid_combo_product' => 3]);

        $this->assertSame([3], $this->fetchVoucher()['combo_product_ids']);
    }

    public function test_unrestricted_voucher_keeps_empty_combo_list(): void
    {
        $this->createVoucher(1);

        $this->assertSame([], $this->fetchVoucher()['combo_product_ids']);
    }
}
