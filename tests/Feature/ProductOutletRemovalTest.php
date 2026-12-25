<?php

namespace Tests\Feature;

use App\Models\MposProduct;
use App\Models\MposUser;
use App\Models\Muser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductOutletRemovalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('mpos_activity_log', function (Blueprint $table): void {
            $table->increments('nid');
            foreach (['dcreated_at', 'nid_user', 'cuser_name', 'nid_outlet', 'cmodule', 'caction', 'centity_type', 'nentity_id', 'nparent_entity_id', 'centity_label', 'cdescription', 'csource', 'crequest_url', 'cip_address', 'cuser_agent', 'jchanges', 'jold', 'jnew', 'cold_values', 'cnew_values'] as $column) {
                $table->text($column)->nullable();
            }
        });
        Schema::create('mpos_activity_detail', function (Blueprint $table): void {
            $table->increments('nid');
            foreach (['cdetail_type', 'cfield_label', 'cfield_name', 'cnew_value', 'cold_value', 'cref_label', 'nid_activity', 'nid_ref'] as $column) {
                $table->text($column)->nullable();
            }
        });
        Schema::create('muser', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname')->nullable();
            $table->boolean('fadmin')->default(false);
            $table->boolean('fsuper')->default(false);
            $table->boolean('factive')->default(true);
        });
        Schema::create('mpos_user', function (Blueprint $table): void {
            $table->increments('nid');
            $table->unsignedInteger('nid_user');
            $table->unsignedInteger('nid_outlet')->nullable();
            $table->boolean('fowner')->default(false);
            $table->boolean('fspv')->default(false);
            $table->boolean('fcashier')->default(false);
            $table->boolean('fcaptain')->default(false);
            $table->boolean('factive')->default(true);
        });
        Schema::create('mpos_user_spv', function (Blueprint $table): void {
            $table->increments('nid');
            $table->unsignedInteger('nid_user');
            $table->unsignedInteger('nid_outlet');
        });
        Schema::create('mpos_outlet', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
            $table->unsignedInteger('nid_dept')->nullable();
        });
        Schema::create('mpos_grp_product', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
        });
        Schema::create('mpos_product', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
            $table->unsignedInteger('nid_category')->nullable();
            $table->unsignedInteger('nid_outlet');
            $table->decimal('nprice', 12, 2)->default(0);
            $table->decimal('nprice_online', 12, 2)->default(0);
            $table->decimal('nprice_buy', 12, 2)->default(0);
            $table->integer('nqty')->default(0);
            $table->string('cphotos')->nullable();
            $table->string('cstatus')->default('ACTIVE');
            $table->boolean('fcombo')->default(false);
            $table->boolean('ftrack_stock')->default(false);
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('dcreated')->nullable();
        });
        Schema::create('mpos_recipe', function (Blueprint $table): void {
            $table->increments('nid');
            $table->unsignedInteger('nid_product');
            $table->unsignedInteger('nid_ingredient');
            $table->decimal('nqty', 12, 2);
        });
        Schema::create('mpos_sales_d', function (Blueprint $table): void {
            $table->increments('nid');
            $table->unsignedInteger('nid_product');
            $table->foreign('nid_product')->references('nid')->on('mpos_product');
        });

        DB::table('mpos_outlet')->insert([
            ['nid' => 1, 'cname' => 'Diakses'],
            ['nid' => 2, 'cname' => 'Tidak Diakses'],
            ['nid' => 3, 'cname' => 'Diakses Terjual'],
        ]);
        DB::table('mpos_grp_product')->insert(['nid' => 1, 'cname' => 'MINUMAN']);
        DB::table('muser')->insert(['nid' => 1, 'cname' => 'SPV']);
        MposUser::create(['nid_user' => 1, 'nid_outlet' => 1, 'fspv' => true, 'factive' => true]);
        DB::table('mpos_user_spv')->insert([
            ['nid_user' => 1, 'nid_outlet' => 1],
            ['nid_user' => 1, 'nid_outlet' => 3],
        ]);

        foreach ([1, 2, 3] as $outletId) {
            DB::table('mpos_product')->insert(['nid' => $outletId, 'cname' => 'Matcha', 'nid_outlet' => $outletId, 'nid_category' => 1]);
        }
        DB::table('mpos_sales_d')->insert([['nid_product' => 2], ['nid_product' => 3]]);

        $this->withoutMiddleware();
        $this->actingAs(Muser::findOrFail(1));
    }

    public function test_rename_keeps_inaccessible_outlet_and_deactivates_sold_unchecked_product(): void
    {
        $this->put(route('products.update', 1), [
            'cname' => 'Matcha Baru',
            'nid_category' => 1,
            'nprice' => 20000,
            'cstatus' => 'ACTIVE',
            'outlet_ids' => [1],
        ])->assertSessionMissing('error')->assertSessionHas('success');

        $this->assertDatabaseHas('mpos_product', ['nid' => 1, 'cname' => 'Matcha Baru']);
        $this->assertDatabaseHas('mpos_product', ['nid' => 2, 'cname' => 'Matcha', 'cstatus' => 'ACTIVE']);
        $this->assertDatabaseHas('mpos_product', ['nid' => 3, 'cstatus' => 'INACTIVE']);
        $this->assertSame([2], (new MposProduct(['cname' => 'Matcha', 'cstatus' => 'ACTIVE']))->sellingOutletIds());
    }

    public function test_copy_copies_product_with_zero_stock_and_skips_missing_category(): void
    {
        Schema::table('mpos_grp_product', function (Blueprint $table): void {
            $table->unsignedInteger('nid_outlet')->nullable();
        });
        DB::table('mpos_grp_product')->where('nid', 1)->update(['nid_outlet' => 1]);
        DB::table('mpos_grp_product')->insert([
            ['nid' => 2, 'cname' => 'MINUMAN', 'nid_outlet' => 3],
            ['nid' => 3, 'cname' => 'SNACK', 'nid_outlet' => 1],
        ]);
        DB::table('mpos_product')->insert([
            ['nid' => 10, 'cname' => 'Teh', 'nid_outlet' => 1, 'nid_category' => 1, 'nqty' => 9],
            ['nid' => 11, 'cname' => 'Aci', 'nid_outlet' => 1, 'nid_category' => 3, 'nqty' => 9],
        ]);
        DB::table('mpos_product')->insert(['nid' => 12, 'cname' => 'Gula', 'nid_outlet' => 1, 'nid_category' => 1, 'nqty' => 50]);
        DB::table('mpos_recipe')->insert(['nid_product' => 10, 'nid_ingredient' => 12, 'nqty' => 2]);

        $this->post(route('products.copy'), [
            'source_outlet_id' => 1,
            'target_outlet_ids' => [3],
            'product_ids' => '10,11',
        ])->assertSessionHas('success');

        $copy = MposProduct::where('nid_outlet', 3)->where('cname', 'Teh')->firstOrFail();
        $this->assertSame(0, $copy->nqty);
        $this->assertSame(2, (int) $copy->nid_category);
        $this->assertDatabaseMissing('mpos_product', ['nid_outlet' => 3, 'cname' => 'Aci']);
        $sugar = MposProduct::where('nid_outlet', 3)->where('cname', 'Gula')->firstOrFail();
        $this->assertSame(0, $sugar->nqty);
        $this->assertDatabaseHas('mpos_recipe', ['nid_product' => $copy->nid, 'nid_ingredient' => $sugar->nid]);
    }

    public function test_destroy_deactivates_sold_product_and_deletes_unsold_product(): void
    {
        $this->delete(route('products.destroy', 3))->assertSessionHas('success');
        $this->delete(route('products.destroy', 1))->assertSessionHas('success');

        $this->assertDatabaseHas('mpos_product', ['nid' => 3, 'cstatus' => 'INACTIVE']);
        $this->assertDatabaseMissing('mpos_product', ['nid' => 1]);
    }
}
