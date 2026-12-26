<?php

namespace Tests\Feature;

use App\Imports\VoucherImport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoucherImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $tables = [
            'mpos_outlet' => ['cname'],
            'mpos_product' => ['cname', 'nid_outlet', 'fcombo'],
            'mpos_grp_product' => ['cname', 'nid_outlet'],
            'mpos_cust_type' => ['cname', 'nid_outlet'],
            'mpos_voucher' => ['nid_outlet', 'ckode', 'cdesc', 'dstart', 'dend', 'nqty', 'nredeem', 'nmin_spend', 'ndisc_percent', 'ndisc_amount', 'cstatus'],
            'mpos_voucher_product' => ['nid_voucher', 'nid_product'],
            'mpos_voucher_combo' => ['nid_voucher', 'nid_combo_product'],
            'mpos_voucher_grp_product' => ['nid_voucher', 'nid_grp_product'],
            'mpos_voucher_cust_type' => ['nid_voucher', 'nid_cust_type'],
            'mpos_activity_log' => ['dcreated_at', 'nid_user', 'cuser_name', 'nid_outlet', 'cmodule', 'caction', 'centity_type', 'nentity_id', 'nparent_entity_id', 'centity_label', 'cdescription', 'csource', 'crequest_url', 'cip_address', 'cuser_agent'],
            'mpos_activity_detail' => ['cdetail_type', 'cfield_label', 'cfield_name', 'cnew_value', 'cold_value', 'cref_label', 'nid_activity', 'nid_ref'],
        ];

        foreach ($tables as $tableName => $columns) {
            Schema::create($tableName, function (Blueprint $table) use ($columns): void {
                $table->increments('nid');
                foreach ($columns as $column) {
                    $table->text($column)->nullable();
                }
            });
        }

        DB::table('mpos_outlet')->insert(['nid' => 1, 'cname' => 'Outlet']);
        DB::table('mpos_product')->insert(['nid' => 10, 'cname' => 'Teh Ice', 'nid_outlet' => 1, 'fcombo' => 0]);
    }

    private function import(bool $includeExpired = false): array
    {
        $header = ['code', 'title', 'active_date', 'expiry_date', 'discount_percent', 'usage_limit', 'used_count', 'status', 'valid_for_all_products', 'valid_product_groups', 'valid_products'];

        $importer = new VoucherImport([1], $includeExpired);
        $importer->collection(collect([
            collect($header),
            collect(['COCOK', 'Gratis Teh', '2026-01-01', '', '100', '5', '2', 'A', '0', 'Minuman', 'TEH ICE']),
            collect(['HILANG', 'Gratis Kopi', '2026-01-01', '', '100', '', '0', 'A', '0', '', 'TEH ICE|Kopi']),
            collect(['LAMA', 'Kadaluarsa', '2024-01-01', '2024-01-31', '10', '', '0', 'A', '1', '', '']),
        ]));

        return $importer->results;
    }

    public function test_import_skips_voucher_with_unknown_product_expired_and_existing_code(): void
    {
        $results = $this->import();

        $this->assertSame([1, 1, 1, 0], [$results['imported'], $results['failed'], $results['expired'], $results['existing']]);
        $this->assertStringContainsString("produk 'Kopi'", $results['errors'][0]);
        $this->assertDatabaseCount('mpos_voucher', 1);
        $this->assertDatabaseHas('mpos_voucher', ['ckode' => 'COCOK', 'nqty' => 5, 'nredeem' => 2, 'cstatus' => 'Active']);
        $this->assertDatabaseHas('mpos_voucher_product', ['nid_product' => 10]);
        $this->assertDatabaseCount('mpos_voucher_grp_product', 0);

        $again = $this->import(true);

        $this->assertSame([1, 1], [$again['imported'], $again['existing']]);
        $this->assertDatabaseCount('mpos_voucher', 2);
    }
}
