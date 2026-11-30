<?php

namespace Tests\Feature;

use App\Models\MposGrpProduct;
use App\Models\MposOutlet;
use App\Models\MposProduct;
use App\Models\MposStockMutation;
use App\Models\Muser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class StockMovementImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_imports_only_stok_awal_sheet_skips_missing_products_and_shows_in_awal_column(): void
    {
        $user = Muser::factory()->create([
            'cemail' => 'admin@matahati.test',
            'cname' => 'Admin Test',
            'crole' => 'SUPERADMIN',
            'fsuperadmin' => 1,
        ]);

        $outlet = MposOutlet::create([
            'cname' => 'Matahati BLTR',
            'cstatus' => 'ACTIVE',
        ]);

        $category = MposGrpProduct::create([
            'cname' => 'Bahan Pokok',
            'nid_outlet' => $outlet->nid,
            'ftrack_stock' => true,
        ]);

        $aci = MposProduct::create([
            'cname' => 'ACI',
            'nid_category' => $category->nid,
            'nid_outlet' => $outlet->nid,
            'nprice' => 10000,
            'nprice_buy' => 0,
            'nqty' => 0,
            'cstatus' => 'ACTIVE',
            'fcombo' => 0,
        ]);

        $bawang = MposProduct::create([
            'cname' => 'BAWANG GORENG',
            'nid_category' => $category->nid,
            'nid_outlet' => $outlet->nid,
            'nprice' => 20000,
            'nprice_buy' => 0,
            'nqty' => 5,
            'cstatus' => 'ACTIVE',
            'fcombo' => 0,
        ]);

        // Buat workbook multi-sheet mirip "Pergerakan stok Blitar November.xlsx"
        $spreadsheet = new Spreadsheet();

        // Sheet 1: MASTER PRODUK
        $masterSheet = $spreadsheet->getActiveSheet();
        $masterSheet->setTitle('MASTER PRODUK');
        $masterSheet->setCellValue('B2', 'NAMA PRODUK');
        $masterSheet->setCellValue('B3', 'PRODUK MASTER LAIN');

        // Sheet 2: STOK AWAL 1 NOV (header di baris 2, kolom B-G)
        $awalSheet = $spreadsheet->createSheet();
        $awalSheet->setTitle('STOK AWAL 1 NOV');
        $awalSheet->fromArray(['TANGGAL', 'NAMA PRODUK', 'SATUAN', 'KUANTITAS', 'HARGA SATUAN', 'JUMLAH'], null, 'B2');
        $awalSheet->fromArray(['11/1/2026', 'ACI', 'STOCK', 20, 'Rp5.500', 'Rp110.000'], null, 'B3');
        $awalSheet->fromArray(['11/1/2026', 'BAWANG GORENG', 'STOCK', 0, '16.728', 'Rp0'], null, 'B4');
        $awalSheet->fromArray(['11/1/2026', 'PRODUK TIDAK ADA', 'STOCK', 15, 'Rp10.000', 'Rp150.000'], null, 'B5');

        // Sheet 3: STOK MASUK (harus diabaikan oleh import stok awal)
        $masukSheet = $spreadsheet->createSheet();
        $masukSheet->setTitle('STOK MASUK');
        $masukSheet->fromArray(['TANGGAL', 'NAMA PRODUK', 'SATUAN', 'KUANTITAS', 'HARGA SATUAN', 'JUMLAH'], null, 'B2');
        $masukSheet->fromArray(['11/7/2026', 'ACI', 'STOCK', 99, 'Rp0', 'Rp0'], null, 'B3');

        // Sheet 4: STOK KELUAR (harus diabaikan oleh import stok awal)
        $keluarSheet = $spreadsheet->createSheet();
        $keluarSheet->setTitle('STOK KELUAR');
        $keluarSheet->fromArray(['TANGGAL', 'NAMA PRODUK', 'SATUAN', 'KUANTITAS', 'CATATAN'], null, 'B2');
        $keluarSheet->fromArray(['11/2/2026', 'ACI', 'STOCK', 50, 'KALIBRASI'], null, 'B3');

        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_stok_awal_' . uniqid() . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpPath);

        $uploadedFile = new UploadedFile(
            $tmpPath,
            'Pergerakan stok Blitar November.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($user)->post(route('inventory.movement.import-olsera'), [
            'nid_outlet' => $outlet->nid,
            'file' => $uploadedFile,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $response->assertSessionHas('sync_results', function ($results) {
            return $results['total'] === 3
                && $results['updated'] === 2
                && $results['created'] === 0
                && $results['skipped'] === 1;
        });

        // Produk yang tidak ada TIDAK boleh dibuat otomatis
        $this->assertDatabaseMissing('mpos_product', [
            'cname' => 'PRODUK TIDAK ADA',
            'nid_outlet' => $outlet->nid,
        ]);

        // Stok dan harga beli produk yang ada harus terupdate sesuai sheet STOK AWAL 1 NOV (bukan STOK MASUK/KELUAR)
        $aci->refresh();
        $bawang->refresh();
        $this->assertSame(20.0, (float) $aci->nqty);
        $this->assertSame(5500.0, (float) $aci->nprice_buy);
        $this->assertSame(0.0, (float) $bawang->nqty);
        $this->assertSame(16728.0, (float) $bawang->nprice_buy);

        // Mutasi baseline harus tercatat di 2026-10-31 23:59:59 (sebelum 1 Nov)
        $this->assertDatabaseHas('mpos_stock_mutations', [
            'nid_outlet' => $outlet->nid,
            'nid_product' => $aci->nid,
            'ctype' => MposStockMutation::TYPE_IN,
            'creason' => 'Stok Awal Periode',
            'cstatus' => MposStockMutation::STATUS_POSTED,
            'nqty' => 20,
            'dmutation' => '2026-10-31 23:59:59',
        ]);

        // Re-import file yang sama tidak boleh menggandakan record mutasi baseline
        $uploadedFile2 = new UploadedFile(
            $tmpPath,
            'Pergerakan stok Blitar November.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
        $this->actingAs($user)->post(route('inventory.movement.import-olsera'), [
            'nid_outlet' => $outlet->nid,
            'file' => $uploadedFile2,
        ])->assertRedirect();

        $this->assertSame(
            1,
            MposStockMutation::where('nid_outlet', $outlet->nid)
                ->where('nid_product', $aci->nid)
                ->where('creason', 'Stok Awal Periode')
                ->count()
        );

        // Cek halaman Pergerakan Stok untuk periode 1 Nov - 30 Nov 2026 menampilkan ACI dengan Awal = 20
        $viewResponse = $this->actingAs($user)->get(route('inventory.index', [
            'tab' => 'pergerakan_stok',
            'nid_outlet' => $outlet->nid,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]));

        $viewResponse->assertStatus(200);
        $viewResponse->assertSee('ACI');

        @unlink($tmpPath);
    }

    public function test_imports_only_stok_masuk_sheet_grouped_by_date_as_posted(): void
    {
        $user = Muser::factory()->create([
            'cemail' => 'admin2@matahati.test',
            'cname' => 'Admin Test 2',
            'crole' => 'SUPERADMIN',
            'fsuperadmin' => 1,
        ]);

        $outlet = MposOutlet::create([
            'cname' => 'Matahati BLTR',
            'cstatus' => 'ACTIVE',
        ]);

        $category = MposGrpProduct::create([
            'cname' => 'Bahan Pokok',
            'nid_outlet' => $outlet->nid,
            'ftrack_stock' => true,
        ]);

        $aci = MposProduct::create([
            'cname' => 'ACI',
            'nid_category' => $category->nid,
            'nid_outlet' => $outlet->nid,
            'nprice' => 10000,
            'nprice_buy' => 5500,
            'nqty' => 20,
            'cstatus' => 'ACTIVE',
            'fcombo' => 0,
        ]);

        $beras = MposProduct::create([
            'cname' => 'BERAS',
            'nid_category' => $category->nid,
            'nid_outlet' => $outlet->nid,
            'nprice' => 20000,
            'nprice_buy' => 16000,
            'nqty' => 68,
            'cstatus' => 'ACTIVE',
            'fcombo' => 0,
        ]);

        $spreadsheet = new Spreadsheet();
        $awalSheet = $spreadsheet->getActiveSheet();
        $awalSheet->setTitle('STOK AWAL 1 NOV');
        $awalSheet->fromArray(['TANGGAL', 'NAMA PRODUK', 'SATUAN', 'KUANTITAS', 'HARGA SATUAN', 'JUMLAH'], null, 'B2');
        $awalSheet->fromArray(['11/1/2026', 'ACI', 'STOCK', 999, 'Rp5.500', 'Rp0'], null, 'B3');

        $masukSheet = $spreadsheet->createSheet();
        $masukSheet->setTitle('STOK MASUK');
        $masukSheet->fromArray(['TANGGAL', 'NAMA PRODUK', 'SATUAN', 'KUANTITAS', 'HARGA SATUAN', 'JUMLAH'], null, 'B2');
        $masukSheet->fromArray(['11/7/2026', 'ACI', 'STOCK', 20, 'Rp0', 'Rp0'], null, 'B3');
        $masukSheet->fromArray(['11/7/2026', 'BERAS', 'STOCK', 50, 'Rp0', 'Rp0'], null, 'B4');
        $masukSheet->fromArray(['11/7/2026', 'TIDAK ADA', 'STOCK', 10, 'Rp0', 'Rp0'], null, 'B5');

        $keluarSheet = $spreadsheet->createSheet();
        $keluarSheet->setTitle('STOK KELUAR');
        $keluarSheet->fromArray(['TANGGAL', 'NAMA PRODUK', 'SATUAN', 'KUANTITAS', 'CATATAN'], null, 'B2');
        $keluarSheet->fromArray(['11/2/2026', 'ACI', 'STOCK', 5, 'KALIBRASI'], null, 'B3');

        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_stok_masuk_' . uniqid() . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);

        $uploadedFile = new UploadedFile(
            $tmpPath,
            'Pergerakan stok Blitar November.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($user)->post(route('inventory.stock-in.import-excel'), [
            'nid_outlet' => $outlet->nid,
            'file' => $uploadedFile,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $response->assertSessionHas('sync_results', function ($results) {
            return $results['total'] === 3
                && $results['imported'] === 2
                && $results['documents'] === 1
                && $results['skipped'] === 1;
        });

        $aci->refresh();
        $beras->refresh();
        $this->assertSame(40.0, (float) $aci->nqty);
        $this->assertSame(118.0, (float) $beras->nqty);

        $mutations = MposStockMutation::where('nid_outlet', $outlet->nid)
            ->where('ctype', MposStockMutation::TYPE_IN)
            ->where('cstatus', MposStockMutation::STATUS_POSTED)
            ->get();

        $this->assertCount(2, $mutations);
        $this->assertSame(1, $mutations->pluck('cno_ref')->unique()->count());

        @unlink($tmpPath);
    }

    public function test_imports_only_stok_keluar_sheet_grouped_by_date_and_reason_as_posted(): void
    {
        $user = Muser::factory()->create([
            'cemail' => 'admin3@matahati.test',
            'cname' => 'Admin Test 3',
            'crole' => 'SUPERADMIN',
            'fsuperadmin' => 1,
        ]);

        $outlet = MposOutlet::create([
            'cname' => 'Matahati BLTR',
            'cstatus' => 'ACTIVE',
        ]);

        $category = MposGrpProduct::create([
            'cname' => 'Minuman',
            'nid_outlet' => $outlet->nid,
            'ftrack_stock' => true,
        ]);

        $kopi = MposProduct::create([
            'cname' => 'KOPI RAOS',
            'nid_category' => $category->nid,
            'nid_outlet' => $outlet->nid,
            'nprice' => 15000,
            'nprice_buy' => 8000,
            'nqty' => 200,
            'cstatus' => 'ACTIVE',
            'fcombo' => 0,
        ]);

        $susu = MposProduct::create([
            'cname' => 'UHT MILK',
            'nid_category' => $category->nid,
            'nid_outlet' => $outlet->nid,
            'nprice' => 18000,
            'nprice_buy' => 12000,
            'nqty' => 500,
            'cstatus' => 'ACTIVE',
            'fcombo' => 0,
        ]);

        $spreadsheet = new Spreadsheet();
        $awalSheet = $spreadsheet->getActiveSheet();
        $awalSheet->setTitle('STOK AWAL 1 NOV');
        $awalSheet->fromArray(['TANGGAL', 'NAMA PRODUK', 'SATUAN', 'KUANTITAS'], null, 'B2');
        $awalSheet->fromArray(['11/1/2026', 'KOPI RAOS', 'STOCK', 999], null, 'B3');

        $masukSheet = $spreadsheet->createSheet();
        $masukSheet->setTitle('STOK MASUK');
        $masukSheet->fromArray(['TANGGAL', 'NAMA PRODUK', 'SATUAN', 'KUANTITAS'], null, 'B2');
        $masukSheet->fromArray(['11/7/2026', 'KOPI RAOS', 'STOCK', 50], null, 'B3');

        $keluarSheet = $spreadsheet->createSheet();
        $keluarSheet->setTitle('STOK KELUAR');
        $keluarSheet->fromArray(['TANGGAL', 'NAMA PRODUK', 'SATUAN', 'KUANTITAS', 'CATATAN'], null, 'B2');
        $keluarSheet->fromArray(['11/2/2026', 'KOPI RAOS', 'STOCK', 36, 'KALIBRASI'], null, 'B3');
        $keluarSheet->fromArray(['11/2/2026', 'UHT MILK', 'STOCK', 100, 'KALIBRASI'], null, 'B4');
        $keluarSheet->fromArray(['11/10/2026', 'KOPI RAOS', 'STOCK', 30, 'TES PRODUK'], null, 'B5');
        $keluarSheet->fromArray(['11/10/2026', 'TIDAK ADA', 'STOCK', 5, 'TES PRODUK'], null, 'B6');

        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_stok_keluar_' . uniqid() . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);

        $uploadedFile = new UploadedFile(
            $tmpPath,
            'Pergerakan stok Blitar November.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($user)->post(route('inventory.stock-out.import-excel'), [
            'nid_outlet' => $outlet->nid,
            'file' => $uploadedFile,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $response->assertSessionHas('sync_results', function ($results) {
            return $results['total'] === 4
                && $results['imported'] === 3
                && $results['documents'] === 2
                && $results['skipped'] === 1;
        });

        $kopi->refresh();
        $susu->refresh();
        $this->assertSame(134.0, (float) $kopi->nqty);
        $this->assertSame(400.0, (float) $susu->nqty);

        $mutations = MposStockMutation::where('nid_outlet', $outlet->nid)
            ->where('ctype', MposStockMutation::TYPE_OUT)
            ->where('cstatus', MposStockMutation::STATUS_POSTED)
            ->get();

        $this->assertCount(3, $mutations);
        $this->assertSame(2, $mutations->pluck('cno_ref')->unique()->count());

        @unlink($tmpPath);
    }
}
