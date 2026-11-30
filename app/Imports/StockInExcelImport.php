<?php

namespace App\Imports;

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

class StockInExcelImport implements ToCollection, WithMultipleSheets, WithCalculatedFormulas
{
    protected int $outletId;

    protected string|int $targetSheet;

    public array $results = [
        'total' => 0,
        'imported' => 0,
        'documents' => 0,
        'skipped' => 0,
        'errors' => [],
    ];

    public function __construct(int $outletId, string|int $targetSheet = 0)
    {
        $this->outletId = $outletId;
        $this->targetSheet = $targetSheet;
    }

    /**
     * Hanya membaca 1 sheet target (mis. sheet "STOK MASUK" atau sheet pertama).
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

        [$headerIndex, $headers] = $this->detectHeaderRow($rows);

        if ($headerIndex === null || empty($headers)) {
            $this->results['errors'][] = 'Header kolom tidak ditemukan. Pastikan terdapat kolom TANGGAL, NAMA PRODUK, dan KUANTITAS.';
            return;
        }

        $userId = Auth::id() ?? 1;
        $dataRows = $rows->slice($headerIndex + 1);

        DB::transaction(function () use ($dataRows, $headers, $userId) {
            /** @var array<string, string> $docNumbersByDate */
            $docNumbersByDate = [];

            foreach ($dataRows as $index => $rawRow) {
                $rowNum = $index + 1;
                $rowArray = $this->mapRowWithHeaders($rawRow, $headers);

                $productName = trim((string) ($rowArray['nama_produk'] ?? $rowArray['product'] ?? $rowArray['produk'] ?? ''));
                if ($productName === '') {
                    continue;
                }

                $this->results['total']++;

                $rawQty = $rowArray['kuantitas'] ?? $rowArray['qty'] ?? $rowArray['jumlah_masuk'] ?? null;
                $qty = $this->parseNumber($rawQty);
                if ($qty === null || $qty <= 0) {
                    $this->results['skipped']++;
                    $rawDisplay = $rawQty === null || $rawQty === '' ? '(kosong)' : (string) $rawQty;
                    $this->results['errors'][] = "Baris {$rowNum} ({$productName}): Kolom 'KUANTITAS' ({$rawDisplay}) harus berupa angka lebih dari 0.";
                    continue;
                }

                $product = MposProduct::lockForUpdate()
                    ->where('nid_outlet', $this->outletId)
                    ->whereRaw('LOWER(TRIM(cname)) = ?', [strtolower($productName)])
                    ->first();

                if (!$product) {
                    $this->results['skipped']++;
                    $this->results['errors'][] = "Baris {$rowNum} ({$productName}): Produk tidak ditemukan di outlet tujuan, dilewati.";
                    continue;
                }

                $date = $this->parseDate($rowArray['tanggal'] ?? null) ?? Carbon::now();
                $dateKey = $date->format('Y-m-d');

                if (!isset($docNumbersByDate[$dateKey])) {
                    $docNumbersByDate[$dateKey] = MposStockMutation::generateNumber('IN', $date);
                    $this->results['documents']++;
                }

                $docNo = $docNumbersByDate[$dateKey];
                $dMutation = $date->copy()->setTimeFrom(Carbon::now());

                $rawCost = $this->parseNumber($rowArray['harga_satuan'] ?? null);
                $cost = ($rawCost !== null && $rawCost > 0) ? $rawCost : (float) ($product->nprice_buy ?? 0);

                $rawSubtotal = $this->parseNumber($rowArray['jumlah'] ?? null);
                $subtotal = ($rawSubtotal !== null && $rawSubtotal > 0) ? $rawSubtotal : ($qty * $cost);

                $catatan = trim((string) ($rowArray['catatan'] ?? ''));
                $reason = $catatan !== '' ? $catatan : 'Import Stok Masuk';

                $itemType = MposStockMutation::normalizeItemType($product->cproduct_type ?? MposStockMutation::ITEM_PRODUK);

                MposStockMutation::create([
                    'cno_ref' => $docNo,
                    'dmutation' => $dMutation,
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
                    'creason' => $reason,
                    'cstatus' => MposStockMutation::STATUS_POSTED,
                    'cnote' => 'Import Excel Stok Masuk (' . $date->format('d/m/Y') . ')' . ($catatan !== '' ? ' - ' . $catatan : ''),
                    'dcreated' => Carbon::now(),
                    'dupdated' => Carbon::now(),
                ]);

                $product->nqty = (float) $product->nqty + $qty;
                if ($rawCost !== null && $rawCost > 0 && empty($product->nprice_buy)) {
                    $product->nprice_buy = $rawCost;
                }
                $product->save();

                $this->results['imported']++;
            }
        });
    }

    /**
     * Deteksi baris header secara dinamis.
     *
     * @return array{0: int|null, 1: array<int, string>}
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

            $hasQty = in_array('kuantitas', $values, true)
                || in_array('qty', $values, true)
                || in_array('jumlah_masuk', $values, true);

            if ($hasProduct && $hasQty) {
                return [$i, $normalized];
            }
        }

        return [null, []];
    }

    protected function normalizeHeader(string $header): string
    {
        $clean = strtolower(trim($header));
        $clean = preg_replace('/[^a-z0-9]+/', '_', $clean) ?? '';

        return trim($clean, '_');
    }

    /**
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
