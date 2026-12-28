<?php

namespace Tests\Feature;

use App\Services\SalesItemReportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesItemVoucherDiscountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', 'max');

        $tables = [
            'mpos_sales_h' => ['nid_customer', 'nid_user', 'nid_outlet', 'nid_voucher', 'nid_payment', 'nid_parent_transaction', 'cnotransaction', 'dtransaction', 'dpayment_date', 'csource', 'cstatus', 'cname_customer', 'cnote'],
            'mpos_sales_d' => ['nid_transaction', 'nid_product', 'cname', 'cnote'],
            'mpos_product' => ['nid_category', 'fcombo'],
            'mpos_voucher' => [],
            'mpos_cust' => ['cname'],
            'mpos_user' => ['nid_user'],
            'muser' => ['cname'],
            'mpos_outlet' => ['cname'],
            'mpos_combo' => ['nid_combo_product', 'nqty'],
            'mpos_voucher_grp_product' => ['nid_voucher', 'nid_grp_product'],
            'mpos_voucher_product' => ['nid_voucher', 'nid_product'],
            'mpos_voucher_combo' => ['nid_voucher', 'nid_combo_product'],
        ];
        $numeric = [
            'mpos_sales_h' => ['nsubtotal', 'ndiscount', 'ngrandtotal'],
            'mpos_sales_d' => ['nprice', 'ncost', 'nqty', 'nqty_void', 'nqty_refund', 'nsubtotal'],
            'mpos_voucher' => ['ndisc_percent', 'ndisc_amount'],
        ];

        $tables['mpos_sls_h'] = $tables['mpos_sales_h'];
        $tables['mpos_sls_d'] = $tables['mpos_sales_d'];
        $numeric['mpos_sls_h'] = $numeric['mpos_sales_h'];
        $numeric['mpos_sls_d'] = $numeric['mpos_sales_d'];

        foreach ($tables as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($name, $columns, $numeric): void {
                $table->increments('nid');
                foreach ($columns as $column) {
                    str_starts_with($column, 'n') || $column === 'fcombo'
                        ? $table->integer($column)->nullable()
                        : $table->string($column)->nullable();
                }
                foreach ($numeric[$name] ?? [] as $column) {
                    $table->decimal($column, 12, 2)->default(0);
                }
            });
        }

        DB::table('mpos_voucher')->insert(['nid' => 1, 'ndisc_percent' => 10]);
        DB::table('mpos_voucher_grp_product')->insert(['nid_voucher' => 1, 'nid_grp_product' => 1]);

        // [id, kategori, paket, harga]: 1 = MAKANAN.
        foreach ([[1, 1, 0, 28000], [2, 2, 1, 19000], [3, 3, 0, 16000], [4, 4, 0, 12000], [5, 1, 0, 20500], [6, 4, 0, 18000]] as [$id, $category, $combo, $price]) {
            DB::table('mpos_product')->insert(['nid' => $id, 'nid_category' => $category, 'fcombo' => $combo]);
            DB::table('mpos_sales_d')->insert(['nid_transaction' => 1, 'nid_product' => $id, 'cname' => "Item {$id}", 'nqty' => 1, 'nprice' => $price, 'nsubtotal' => $price]);
        }
    }

    /**
     * @return array<int, float>
     */
    private function discounts(int $headerDiscount): array
    {
        DB::table('mpos_sales_h')->insert([
            'nid' => 1, 'nid_voucher' => 1, 'cstatus' => 'PAID', 'dtransaction' => '2026-12-28 10:36:00',
            'nsubtotal' => 113500, 'ndiscount' => $headerDiscount, 'ngrandtotal' => 113500 - $headerDiscount,
        ]);

        $service = app(SalesItemReportService::class);
        $query = $service->buildBaseQuery('2026-12-28 00:00:00', '2026-12-28 23:59:59', null, null, null);

        // Tanpa filter outlet, tabel offline ikut dibaca (dibiarkan kosong).
        return $query->orderBy('nid_product')->pluck('item_discount', 'nid_product')
            ->map(fn ($discount): float => round((float) $discount, 2))
            ->all();
    }

    public function test_voucher_discount_is_only_split_over_eligible_items(): void
    {
        $this->assertEquals([1 => 2800, 2 => 1900, 3 => 0, 4 => 0, 5 => 2050, 6 => 0], $this->discounts(6750));
    }

    public function test_extra_manual_discount_is_split_over_all_items(): void
    {
        $discounts = $this->discounts(6750 + 11350);

        $this->assertEquals(2800 + 2800, $discounts[1]);
        $this->assertEquals(1200, $discounts[4]);
        $this->assertEquals(6750 + 11350, array_sum($discounts));
    }
}
