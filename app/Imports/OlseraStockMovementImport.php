<?php

namespace App\Imports;

use App\Models\MposGrpProduct;
use App\Models\MposProduct;
use App\Models\MposStockMutation;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class OlseraStockMovementImport implements ToCollection, WithMultipleSheets, WithCalculatedFormulas
{
    protected int $outletId;

    protected string|int $targetSheet;

    public array $results = [
        'total' => 0,
        'updated' => 0,
        'created' => 0,
        'skipped' => 0,
        'errors' => [],
    ];

    public function __construct(int $outletId, string|int $targetSheet = 0)
    {
        $this->outletId = $outletId;
        $this->targetSheet = $targetSheet;
    }

    /**
     * Hanya membaca 1 sheet target (mis. sheet "STOK AWAL ..." atau sheet pertama).
     *
     * @return array<string|int, self>
     */
    public function sheets(): array
    {
        return [
            $this->targetSheet => $this,
        ];
    }

    public function collection(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        [$headerIndex, $headers, $format] = $this->detectHeaderRow($rows);

        if ($headerIndex === null || empty($headers)) {
            $this->results['errors'][] = 'Header kolom tidak ditemukan. Pastikan terdapat kolom NAMA PRODUK / product serta KUANTITAS atau begining/balance.';
            return;
        }

        if ($format === 'stok_awal') {
            $this->processStokAwalRows($rows->slice($headerIndex + 1), $headers);
            return;
        }

        $this->processOlseraRows($rows->slice($headerIndex + 1), $headers);
    }

    /**
     * Deteksi baris header secara dinamis dan tentukan format file (stok_awal vs olsera).
     *
     * @return array{0: int|null, 1: array<int, string>, 2: string|null}
     */
    protected function detectHeaderRow(Collection $rows): array
    {
        $maxScan = min(15, $rows->count());

        for ($i = 0; $i < $maxScan; $i++) {
            $rawRow = $rows->get($i);
            $cells = $rawRow instanceof Collection ? $rawRow->toArray() : (array) $rawRow;

            $normalized = [];
            foreach ($cells as $colIdx => $cellVal) {
                $key = $this->normalizeHeader((string) $cellVal);
                if ($key !== '') {
                    $normalized[$colIdx] = $key;
                }
            }

            if (empty($normalized)) {
                continue;
            }

            $values = array_values($normalized);
            $hasProduct = in_array('nama_produk', $values, true)
                || in_array('product', $values, true)
                || in_array('produk', $values, true);

            if (!$hasProduct) {
                continue;
            }

            $hasKuantitas = in_array('kuantitas', $values, true)
                || in_array('qty', $values, true)
                || in_array('stok_awal', $values, true);

            $hasOlseraCols = in_array('begining', $values, true)
                || in_array('beginning', $values, true)
                || in_array('awal', $values, true)
                || in_array('balance', $values, true)
                || in_array('sisa', $values, true);

            if ($hasOlseraCols) {
                return [$i, $normalized, 'olsera'];
            }

            if ($hasKuantitas) {
                return [$i, $normalized, 'stok_awal'];
            }
        }

        return [null, [], null];
    }

    protected function normalizeHeader(string $header): string
    {
        $clean = strtolower(trim($header));
        $clean = preg_replace('/[^a-z0-9]+/', '_', $clean) ?? '';

        return trim($clean, '_');
    }

    /**
     * Petakan baris mentah berdasarkan index header yang terdeteksi.
     *
     * @param  mixed  $rawRow
     * @param  array<int, string>  $headers
     * @return array<string, mixed>
     */
    protected function mapRowWithHeaders(mixed $rawRow, array $headers): array
    {
        $cells = $rawRow instanceof Collection ? $rawRow->toArray() : (array) $rawRow;
        $mapped = [];

        foreach ($headers as $colIdx => $key) {
            $mapped[$key] = $cells[$colIdx] ?? null;
        }

        return $mapped;
    }

    /**
     * Proses format sheet STOK AWAL (TANGGAL, NAMA PRODUK, SATUAN, KUANTITAS, HARGA SATUAN, JUMLAH).
     *
     * @param  Collection<int, mixed>  $dataRows
     * @param  array<int, string>  $headers
     */
    protected function processStokAwalRows(Collection $dataRows, array $headers): void
    {
        $userId = Auth::id() ?? 1;

        DB::transaction(function () use ($dataRows, $headers, $userId) {
            foreach ($dataRows as $index => $rawRow) {
                $rowNum = $index + 1;
                $rowArray = $this->mapRowWithHeaders($rawRow, $headers);

                $productName = trim((string) ($rowArray['nama_produk'] ?? $rowArray['product'] ?? $rowArray['produk'] ?? ''));
                if ($productName === '') {
                    continue;
                }

                $this->results['total']++;

                $rawQty = $rowArray['kuantitas'] ?? $rowArray['qty'] ?? $rowArray['stok_awal'] ?? null;
                $qty = $this->parseNumber($rawQty);

                if ($qty === null) {
                    $this->results['skipped']++;
                    $this->results['errors'][] = "Baris {$rowNum} ({$productName}): Kolom 'KUANTITAS' kosong atau bukan angka.";
                    continue;
                }

                // Cari produk exact match (case-insensitive) di outlet tujuan; jika tidak ada, lewati.
                $product = MposProduct::lockForUpdate()
                    ->where('nid_outlet', $this->outletId)
                    ->whereRaw('LOWER(TRIM(cname)) = ?', [strtolower($productName)])
                    ->first();

                if (!$product) {
                    $this->results['skipped']++;
                    $this->results['errors'][] = "Baris {$rowNum} ({$productName}): Produk tidak ditemukan di outlet tujuan, dilewati.";
                    continue;
                }

                $date = $this->parseDate($rowArray['tanggal'] ?? null) ?? Carbon::now()->startOfMonth();
                // Simpan 1 detik sebelum tanggal stok awal (mis. 31 Okt 23:59:59 untuk 1 Nov) agar terbaca sebagai Awal periode.
                $baselineDate = $date->copy()->startOfDay()->subSecond();

                $rawCost = $rowArray['harga_satuan'] ?? null;
                $cost = $this->parseNumber($rawCost);
                if ($cost === null || $cost < 0) {
                    $cost = (float) ($product->nprice_buy ?? 0);
                }

                $product->nqty = $qty;
                if ($cost > 0) {
                    $product->nprice_buy = $cost;
                }
                $product->save();

                $subtotal = $qty * $cost;
                $itemType = MposStockMutation::normalizeItemType($product->cproduct_type ?? MposStockMutation::ITEM_PRODUK);

                $existingBaseline = MposStockMutation::where('nid_outlet', $this->outletId)
                    ->where('nid_product', $product->nid)
                    ->where('ctype', MposStockMutation::TYPE_IN)
                    ->where('creason', 'Stok Awal Periode')
                    ->whereBetween('dmutation', [
                        $baselineDate->copy()->startOfDay(),
                        $baselineDate->copy()->endOfDay(),
                    ])
                    ->first();

                if ($existingBaseline) {
                    $existingBaseline->update([
                        'dmutation' => $baselineDate,
                        'citem_type' => $itemType,
                        'nqty' => $qty,
                        'ncost' => $cost,
                        'nsubtotal' => $subtotal,
                        'cstatus' => MposStockMutation::STATUS_POSTED,
                        'cnote' => 'Import Stok Awal (' . $date->format('d/m/Y') . ')',
                        'dupdated' => Carbon::now(),
                    ]);
                } else {
                    MposStockMutation::create([
                        'cno_ref' => MposStockMutation::generateNumber('IN', $baselineDate),
                        'dmutation' => $baselineDate,
                        'ctype' => MposStockMutation::TYPE_IN,
                        'nid_outlet' => $this->outletId,
                        'nid_target_outlet' => null,
                        'nid_user' => $userId,
                        'citem_type' => $itemType,
                        'nid_product' => $product->nid,
                        'nid_ingredient' => null,
                        'nqty' => $qty,
                        'ncost' => $cost,
                        'nsubtotal' => $subtotal,
                        'creason' => 'Stok Awal Periode',
                        'cstatus' => MposStockMutation::STATUS_POSTED,
                        'cnote' => 'Import Stok Awal (' . $date->format('d/m/Y') . ')',
                        'dcreated' => Carbon::now(),
                        'dupdated' => Carbon::now(),
                    ]);
                }

                $this->results['updated']++;
            }
        });
    }

    /**
     * Proses format laporan pergerakan stok Olsera.
     *
     * @param  Collection<int, mixed>  $dataRows
     * @param  array<int, string>  $headers
     */
    protected function processOlseraRows(Collection $dataRows, array $headers): void
    {
        foreach ($dataRows as $index => $rawRow) {
            $rowNum = $index + 1;
            $rowArray = $this->mapRowWithHeaders($rawRow, $headers);

            $productName = isset($rowArray['product'])
                ? trim((string) $rowArray['product'])
                : (isset($rowArray['nama_produk']) ? trim((string) $rowArray['nama_produk']) : '');

            if ($productName === '') {
                continue;
            }

            $this->results['total']++;

            $beginning = $this->parseNumber($rowArray['begining'] ?? $rowArray['beginning'] ?? $rowArray['awal'] ?? null);
            $balance = $this->parseNumber($rowArray['balance'] ?? $rowArray['sisa'] ?? null);

            $incoming = $this->parseNumber($rowArray['incoming'] ?? null) ?? 0.0;
            $sales = $this->parseNumber($rowArray['sales'] ?? null) ?? 0.0;
            $outgoing = $this->parseNumber($rowArray['outgoing'] ?? null) ?? 0.0;

            if ($balance !== null) {
                $targetStock = $balance;
            } elseif ($beginning !== null) {
                $targetStock = $beginning + $incoming - $sales - $outgoing;
            } else {
                $this->results['skipped']++;
                $this->results['errors'][] = "Baris {$rowNum} ({$productName}): Kolom 'begining' atau 'balance' tidak ditemukan/bukan angka.";
                continue;
            }

            $product = MposProduct::where('nid_outlet', $this->outletId)
                ->whereRaw('LOWER(TRIM(cname)) = ?', [strtolower(trim($productName))])
                ->first();

            if (!$product) {
                $product = MposProduct::where('nid_outlet', $this->outletId)
                    ->where(function ($q) use ($productName) {
                        $q->whereRaw('LOWER(cname) LIKE ?', ['%' . strtolower(trim($productName)) . '%'])
                            ->orWhereRaw('LOWER(?) LIKE CONCAT("%", LOWER(cname), "%")', [strtolower(trim($productName))]);
                    })->first();
            }

            if (!$product) {
                $otherProduct = MposProduct::whereRaw('LOWER(TRIM(cname)) = ?', [strtolower(trim($productName))])
                    ->first();

                if ($otherProduct) {
                    $category = MposGrpProduct::where('nid_outlet', $this->outletId)
                        ->whereRaw('LOWER(TRIM(cname)) = ?', [strtolower(trim($otherProduct->category?->cname ?? 'TEREA'))])
                        ->first() ?? MposGrpProduct::where('nid_outlet', $this->outletId)->first() ?? MposGrpProduct::first();

                    MposProduct::create([
                        'cname' => $otherProduct->cname,
                        'nid_category' => $category ? $category->nid : 1,
                        'nid_outlet' => $this->outletId,
                        'nprice' => $otherProduct->nprice,
                        'nprice_online' => $otherProduct->nprice_online,
                        'nprice_buy' => $otherProduct->nprice_buy,
                        'nqty' => $targetStock,
                        'cstatus' => 'ACTIVE',
                        'fcombo' => 0,
                    ]);
                    $this->results['created']++;
                    continue;
                }

                $category = MposGrpProduct::where('nid_outlet', $this->outletId)->first() ?? MposGrpProduct::first();
                MposProduct::create([
                    'cname' => $productName,
                    'nid_category' => $category ? $category->nid : 1,
                    'nid_outlet' => $this->outletId,
                    'nprice' => 0,
                    'nprice_online' => 0,
                    'nprice_buy' => 0,
                    'nqty' => $targetStock,
                    'cstatus' => 'ACTIVE',
                    'fcombo' => 0,
                ]);
                $this->results['created']++;
                continue;
            }

            $product->nqty = $targetStock;
            $product->save();
            $this->results['updated']++;
        }
    }

    protected function parseNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $str = trim(str_replace("\xC2\xA0", ' ', (string) $value));
        if ($str === '') {
            return null;
        }

        // Bersihkan prefix mata uang "Rp", spasi, dll.
        $str = preg_replace('/^rp\.?\s*/i', '', $str) ?? $str;
        $str = str_replace(' ', '', $str);

        if (is_numeric($str)) {
            return (float) $str;
        }

        // Format ribuan Indonesia: 5.500 atau 1.088.000 atau 5.500,50
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $str)) {
            $normalized = str_replace('.', '', $str);
            $normalized = str_replace(',', '.', $normalized);
            return is_numeric($normalized) ? (float) $normalized : null;
        }

        // Format ribuan Inggris: 5,500 atau 1,088,000 atau 5,500.50
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $str)) {
            $normalized = str_replace(',', '', $str);
            return is_numeric($normalized) ? (float) $normalized : null;
        }

        // Format koma desimal sederhana: 12,5
        if (preg_match('/^-?\d+,\d+$/', $str)) {
            $normalized = str_replace(',', '.', $str);
            return is_numeric($normalized) ? (float) $normalized : null;
        }

        return null;
    }

    protected function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value));
            } catch (\Throwable) {
                return null;
            }
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        foreach (['Y-m-d', 'm/d/Y', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $str);
            } catch (\Throwable) {
                // Coba format berikutnya
            }
        }

        try {
            return Carbon::parse($str);
        } catch (\Throwable) {
            return null;
        }
    }
}
