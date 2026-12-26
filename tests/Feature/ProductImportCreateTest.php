<?php

namespace Tests\Feature;

use App\Imports\ProductsImport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductImportCreateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('mpos_outlet', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
            $table->unsignedInteger('nid_dept')->nullable();
        });
        Schema::create('mpos_grp_product', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
            $table->unsignedInteger('nid_outlet');
            $table->boolean('ftrack_stock')->default(true);
        });
        Schema::create('mpos_product', function (Blueprint $table): void {
            $table->increments('nid');
            $table->string('cname');
            $table->unsignedInteger('nid_category');
            $table->unsignedInteger('nid_outlet');
            $table->decimal('nprice', 12, 2)->default(0);
            $table->decimal('nprice_online', 12, 2)->default(0);
            $table->decimal('nprice_buy', 12, 2)->default(0);
            $table->integer('nqty')->default(0);
            $table->string('cstatus')->default('ACTIVE');
            $table->boolean('fcombo')->default(false);
            $table->boolean('ftrack_stock')->default(false);
            $table->string('cphotos')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('dcreated')->nullable();
        });

        foreach ([
            'mpos_activity_log' => ['dcreated_at', 'nid_user', 'cuser_name', 'nid_outlet', 'cmodule', 'caction', 'centity_type', 'nentity_id', 'nparent_entity_id', 'centity_label', 'cdescription', 'csource', 'crequest_url', 'cip_address', 'cuser_agent'],
            'mpos_activity_detail' => ['cdetail_type', 'cfield_label', 'cfield_name', 'cnew_value', 'cold_value', 'cref_label', 'nid_activity', 'nid_ref'],
        ] as $tableName => $columns) {
            Schema::create($tableName, function (Blueprint $table) use ($columns): void {
                $table->increments('nid');
                foreach ($columns as $column) {
                    $table->text($column)->nullable();
                }
            });
        }

        DB::table('mpos_outlet')->insert(['nid' => 1, 'cname' => 'Outlet']);
        DB::table('mpos_grp_product')->insert(['nid' => 1, 'cname' => 'MINUMAN', 'nid_outlet' => 1]);
    }

    private function import(bool $createMissing): array
    {
        $importer = new ProductsImport(1, createMissing: $createMissing);
        $importer->collection(collect([
            collect(['Nama Produk', 'Kategori', 'Harga POS', 'Stok / Qty']),
            collect(['Teh Baru', 'minuman', 5000, 99]),
            collect(['Kue', 'SNACK', 7000, 1]),
        ]));

        return $importer->results;
    }

    public function test_import_creates_missing_product_only_when_requested(): void
    {
        $this->assertSame(2, $this->import(false)['failed']);
        $this->assertDatabaseCount('mpos_product', 0);

        $results = $this->import(true);

        $this->assertSame(1, $results['success']);
        $this->assertSame(1, $results['failed']);
        $this->assertDatabaseHas('mpos_product', ['cname' => 'Teh Baru', 'nid_category' => 1, 'nprice' => 5000, 'nqty' => 0]);
        $this->assertSame(1, $this->import(true)['updated']);
        $this->assertDatabaseCount('mpos_product', 1);
    }

    public function test_import_downloads_photo_from_link(): void
    {
        Http::fake([
            'example.test/foto.jpg' => Http::response('gambar', 200, ['Content-Type' => 'image/jpeg']),
            'example.test/hilang.jpg' => Http::response('', 404),
        ]);
        $this->app->usePublicPath($publicPath = storage_path('framework/testing/import-photo'));

        $importer = new ProductsImport(1, createMissing: true);
        $importer->collection(collect([
            collect(['Nama Produk', 'Kategori', 'photo_1']),
            collect(['Teh Foto', 'MINUMAN', 'https://example.test/foto.jpg']),
            collect(['Teh Gagal', 'MINUMAN', 'https://example.test/hilang.jpg']),
        ]));

        $photo = DB::table('mpos_product')->where('cname', 'Teh Foto')->value('cphotos');
        $this->assertNotNull($photo);
        $this->assertFileExists(public_path($photo));
        $this->assertNull(DB::table('mpos_product')->where('cname', 'Teh Gagal')->value('cphotos'));
        $this->assertSame(2, $importer->results['success']);
        $this->assertCount(1, $importer->results['errors']);

        File::deleteDirectory($publicPath);
    }
}
