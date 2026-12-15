<?php

namespace App\Imports;

use App\Models\MposProduct;
use App\Models\MposCustType;
use App\Models\MposGrpProduct;
use App\Models\MposProductPrice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;

class ProductsImport implements ToCollection
{
    protected $outletId;

    /** @var array<string, ?string> */
    protected array $downloadedPhotoCache = [];

    /** @var array<string, array<int, MposCustType>>|null */
    protected ?array $custTypesBySlug = null;

    public $results = [
        'total' => 0,
        'success' => 0,
        'updated' => 0,
        'failed' => 0,
        'duplicate' => 0,
        'errors' => []
    ];

    public function __construct($outletId)
    {
        $this->outletId = $outletId;
    }

    public function collection(Collection $rows): void
    {
        @set_time_limit(300);

        if ($this->isSheetEmpty($rows)) {
            return;
        }

        [$headerIndex, $headers] = $this->detectHeaderRow($rows);
        if ($headerIndex === null || empty($headers)) {
            // Only report missing header if no previous worksheet in the workbook had valid product rows.
            if ($this->results['total'] === 0) {
                $this->results['failed']++;
                $this->results['errors'][] = 'Header kolom tidak ditemukan. Pastikan terdapat kolom NAMA PRODUK / name dan KATEGORI / category.';
            }

            return;
        }

        $tierColumns = $this->detectTierColumns($headers);

        foreach ($rows->slice($headerIndex + 1) as $index => $rawRow) {
            $row = $this->mapRowWithHeaders($rawRow, $headers);

            // Kita skip jika row kosong semua (mendukung format kita maupun format Olsera)
            if (
                !isset($row['name'])
                && !isset($row['nama_produk'])
                && !isset($row['category'])
                && !isset($row['kategori'])
            ) {
                continue;
            }

            $this->results['total']++;
            $rowNum = $index + 1; // +1 untuk 1-based Excel row number

            // Validasi nama (mendukung 'nama_produk' dan 'name')
            $rawName = $row['nama_produk'] ?? $row['name'] ?? null;
            $name = $rawName !== null ? trim((string) $rawName) : null;
            if (empty($name)) {
                $this->results['failed']++;
                $this->results['errors'][] = "Row {$rowNum}: Nama product kosong";
                continue;
            }

            // Combine name and variant
            $variantName = isset($row['variant_names']) ? trim((string)$row['variant_names']) : null;
            if (empty($variantName) && isset($row['alternative_variant_name'])) {
                $variantName = trim((string)$row['alternative_variant_name']);
            }
            if (empty($variantName) || strtolower($variantName) === 'null' || strtolower($variantName) === 'kosong') {
                $cname = $name;
            } else {
                $cname = $name . ' - ' . $variantName;
            }

            // Mode sementara: hanya update loyalty point produk yang sudah ada
            // (tidak menambah produk/kategori baru atau mengubah field lain).
            $rowArray = is_array($row) ? $row : ($row instanceof Collection ? $row->toArray() : (array) $row);

            $rawPoint = $rowArray['loyalty_points'] ?? $rowArray['loyalty_point'] ?? null;
            $loyaltyPoint = null;
            if ($rawPoint !== null && trim((string) $rawPoint) !== '' && is_numeric(str_replace(',', '.', trim((string) $rawPoint)))) {
                $loyaltyPoint = max(0, (float) str_replace(',', '.', trim((string) $rawPoint)));
            }

            $priceTiers = $this->extractPriceTiers($rawRow, $tierColumns);

            if ($loyaltyPoint === null && empty($priceTiers)) {
                continue;
            }

            $satuan = null;
            if (array_key_exists('satuan', $rowArray) && trim((string) ($row['satuan'] ?? '')) !== '') {
                $satuan = $this->normalizeSatuan((string) $row['satuan']);
            }

            $existingQuery = MposProduct::where('cname', $cname)
                ->where('nid_outlet', $this->outletId);
            if ($satuan !== null && MposProduct::hasSatuanColumn()) {
                $existingQuery->whereRaw("UPPER(COALESCE(csatuan, 'PCS')) = ?", [$satuan]);
            }
            $existing = $existingQuery->first();

            if (!$existing) {
                $this->results['failed']++;
                $this->results['errors'][] = "Row {$rowNum} ({$cname}): Produk tidak ditemukan di outlet ini (mode hanya update loyalty point & tingkatan harga).";
                continue;
            }

            $resolvedTiers = [];
            $tierError = null;
            foreach ($priceTiers as $tier) {
                $custTypeId = $this->resolveCustTypeId($tier['type_slug']);
                if ($custTypeId === null) {
                    $tierError = "Row {$rowNum} ({$cname}): Kategori pelanggan '{$tier['type_label']}' tidak ditemukan di outlet ini.";
                    break;
                }
                foreach ($tier['entries'] as $entry) {
                    $resolvedTiers[] = [
                        'nid_cust_type' => $custTypeId,
                        'nqty_start' => $entry['qty'],
                        'nprice' => $entry['price'],
                    ];
                }
            }

            if ($tierError !== null) {
                $this->results['failed']++;
                $this->results['errors'][] = $tierError;
                continue;
            }

            try {
                DB::transaction(function () use ($existing, $loyaltyPoint, $resolvedTiers): void {
                    if ($loyaltyPoint !== null) {
                        MposProduct::where('nid', $existing->nid)->update(['nloyalty_point' => $loyaltyPoint]);
                    }

                    foreach ($resolvedTiers as $tier) {
                        MposProductPrice::updateOrCreate(
                            [
                                'nid_product' => $existing->nid,
                                'nid_cust_type' => $tier['nid_cust_type'],
                                'nqty_start' => $tier['nqty_start'],
                            ],
                            ['nprice' => $tier['nprice']]
                        );
                    }
                });
                $this->results['updated']++;
            } catch (\Exception $e) {
                $this->results['failed']++;
                $this->results['errors'][] = "Row {$rowNum} ({$cname}): Gagal update loyalty point / tingkatan harga. Error: " . $e->getMessage();
            }
        }
    }

    /**
     * Cari pasangan kolom "Kategori Tingkatan Harga" + "Harga <Kategori>" (kolom harga persis di kanan kolom kategori).
     *
     * @param  array<int, string>  $headers
     * @return array<int, array{category_col: int, price_col: int, header_slug: string}>
     */
    protected function detectTierColumns(array $headers): array
    {
        $columns = [];

        foreach ($headers as $colIndex => $slug) {
            if ($slug !== 'kategori_tingkatan_harga') {
                continue;
            }

            $priceSlug = $headers[$colIndex + 1] ?? '';
            if (! str_starts_with($priceSlug, 'harga_')) {
                continue;
            }

            $columns[] = [
                'category_col' => (int) $colIndex,
                'price_col' => (int) $colIndex + 1,
                'header_slug' => substr($priceSlug, strlen('harga_')),
            ];
        }

        return $columns;
    }

    /**
     * Baca tingkatan harga satu baris. Sel harga berisi angka (Qty Mulai 1) atau teks "Min 1: 25000 | Min 10: 23000".
     * Sel kosong dilewati (tingkatan harga yang sudah ada tidak dihapus).
     *
     * @param  array<int, array{category_col: int, price_col: int, header_slug: string}>  $tierColumns
     * @return array<int, array{type_slug: string, type_label: string, entries: array<int, array{qty: int, price: float}>}>
     */
    protected function extractPriceTiers(mixed $rawRow, array $tierColumns): array
    {
        if (empty($tierColumns)) {
            return [];
        }

        $cells = $rawRow instanceof Collection ? $rawRow->toArray() : (array) $rawRow;
        $tiers = [];

        foreach ($tierColumns as $column) {
            $priceCell = trim((string) ($cells[$column['price_col']] ?? ''));
            if ($priceCell === '') {
                continue;
            }

            $label = trim((string) ($cells[$column['category_col']] ?? ''));
            if ($label === '') {
                $label = str_replace('_', ' ', $column['header_slug']);
            }

            $entries = $this->parseTierPrices($priceCell);
            if (empty($entries)) {
                continue;
            }

            $tiers[] = [
                'type_slug' => Str::slug($label, '_'),
                'type_label' => $label,
                'entries' => $entries,
            ];
        }

        return $tiers;
    }

    /**
     * @return array<int, array{qty: int, price: float}>
     */
    protected function parseTierPrices(string $cell): array
    {
        $entries = [];

        foreach (explode('|', $cell) as $part) {
            if (preg_match('/min\s*(\d+)\s*:\s*(.+)$/i', trim($part), $match)) {
                $qty = max(1, (int) $match[1]);
                $priceText = $match[2];
            } else {
                $qty = 1;
                $priceText = $part;
            }

            $price = $this->parsePrice($priceText);
            if ($price !== null) {
                $entries[] = ['qty' => $qty, 'price' => $price];
            }
        }

        return $entries;
    }

    protected function parsePrice(string $text): ?float
    {
        $clean = trim(preg_replace('/[^0-9,.\-]/', '', $text) ?? '');
        if ($clean === '') {
            return null;
        }

        if (is_numeric($clean)) {
            return max(0, (float) $clean);
        }

        // Format Indonesia: 25.000 atau 25.000,50
        $clean = str_replace('.', '', $clean);
        $clean = str_replace(',', '.', $clean);

        return is_numeric($clean) ? max(0, (float) $clean) : null;
    }

    /**
     * Cari kategori pelanggan berdasarkan nama (tanpa beda huruf besar/kecil), diprioritaskan milik outlet import.
     */
    protected function resolveCustTypeId(string $typeSlug): ?int
    {
        if ($this->custTypesBySlug === null) {
            $this->custTypesBySlug = [];
            foreach (MposCustType::query()->get() as $type) {
                $this->custTypesBySlug[Str::slug((string) $type->cname, '_')][] = $type;
            }
        }

        $candidates = $this->custTypesBySlug[$typeSlug] ?? [];

        foreach ($candidates as $type) {
            if ((int) $type->nid_outlet === (int) $this->outletId) {
                return (int) $type->nid;
            }
        }

        foreach ($candidates as $type) {
            if (empty($type->nid_outlet)) {
                return (int) $type->nid;
            }
        }

        return null;
    }

    /**
     * Download remote product image and store it in local & shared VPS product directories.
     */
    protected function normalizeSatuan(string $rawSatuan): string
    {
        $clean = strtoupper(trim($rawSatuan));

        return match ($clean) {
            'KILOGRAM', 'KILOGRAMS' => 'KG',
            default => $clean,
        };
    }

    protected function isSheetEmpty(Collection $rows): bool
    {
        if ($rows->isEmpty()) {
            return true;
        }

        foreach ($rows->take(10) as $rawRow) {
            $cells = $rawRow instanceof Collection ? $rawRow->toArray() : (array) $rawRow;
            foreach ($cells as $cell) {
                if (trim((string) $cell) !== '') {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Auto-detect header row (supports row 1, row 2, etc.) and normalize column slugs.
     *
     * @return array{0: int|null, 1: array<int, string>}
     */
    protected function detectHeaderRow(Collection $rows): array
    {
        $knownNameKeys = ['nama_produk', 'name'];
        $knownCategoryKeys = ['kategori', 'category'];

        foreach ($rows->take(10) as $index => $rawRow) {
            $cells = $rawRow instanceof Collection ? $rawRow->toArray() : (array) $rawRow;
            $headers = [];

            foreach ($cells as $colIndex => $cell) {
                $slug = Str::slug(trim((string) $cell), '_');
                if ($slug !== '') {
                    $headers[(int) $colIndex] = $slug;
                }
            }

            if (
                !empty(array_intersect($knownNameKeys, $headers))
                && !empty(array_intersect($knownCategoryKeys, $headers))
            ) {
                return [(int) $index, $headers];
            }
        }

        return [null, []];
    }

    /**
     * Map indexed row cells to normalized header keys.
     *
     * @param  array<int, string>  $headers
     * @return array<string, mixed>
     */
    protected function mapRowWithHeaders(mixed $rawRow, array $headers): array
    {
        $cells = $rawRow instanceof Collection ? $rawRow->toArray() : (array) $rawRow;
        $mapped = [];

        foreach ($headers as $colIndex => $headerKey) {
            if (array_key_exists($colIndex, $cells)) {
                $mapped[$headerKey] = $cells[$colIndex];
            }
        }

        return $mapped;
    }

    protected function downloadProductPhoto(string $url): ?string
    {
        if (array_key_exists($url, $this->downloadedPhotoCache)) {
            return $this->downloadedPhotoCache[$url];
        }

        $localDir = public_path('uploads' . DIRECTORY_SEPARATOR . 'product');
        $sharedDir = '/var/www/shared/pos/product';

        if (!File::isDirectory($localDir)) {
            @File::makeDirectory($localDir, 0775, true, true);
        }

        $targetDirs = [$localDir];
        if (is_dir('/var/www/shared/pos') || is_dir($sharedDir)) {
            if (!File::isDirectory($sharedDir)) {
                @File::makeDirectory($sharedDir, 0775, true, true);
            }
            $localReal = realpath($localDir);
            $sharedReal = realpath($sharedDir);
            if ($sharedReal && $sharedReal !== $localReal) {
                $targetDirs[] = $sharedDir;
            }
        }

        $hash = substr(md5($url), 0, 16);
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $urlExt = strtolower((string) pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

        // Reuse existing downloaded file if already present in any target directory
        foreach ($allowedExtensions as $ext) {
            $candidate = "import_{$hash}.{$ext}";
            $foundPath = null;
            foreach ($targetDirs as $dir) {
                $fullPath = $dir . DIRECTORY_SEPARATOR . $candidate;
                if (is_file($fullPath) && filesize($fullPath) > 0) {
                    $foundPath = $fullPath;
                    break;
                }
            }
            if ($foundPath !== null) {
                foreach ($targetDirs as $dir) {
                    $destPath = $dir . DIRECTORY_SEPARATOR . $candidate;
                    if (!is_file($destPath)) {
                        @copy($foundPath, $destPath);
                    }
                }
                return $this->downloadedPhotoCache[$url] = 'uploads/product/' . $candidate;
            }
        }

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->get($url);

            if (!$response->successful()) {
                return $this->downloadedPhotoCache[$url] = null;
            }

            $body = $response->body();
            if ($body === '') {
                return $this->downloadedPhotoCache[$url] = null;
            }

            $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            $mimeMap = [
                'image/jpeg' => 'jpg',
                'image/jpg' => 'jpg',
                'image/pjpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];

            $ext = $mimeMap[$contentType] ?? null;
            if ($ext === null && in_array($urlExt, $allowedExtensions, true) && ($contentType === '' || str_starts_with($contentType, 'image/') || $contentType === 'application/octet-stream')) {
                $ext = $urlExt === 'jpeg' ? 'jpg' : $urlExt;
            }

            if ($ext === null) {
                return $this->downloadedPhotoCache[$url] = null;
            }

            $filename = "import_{$hash}.{$ext}";
            $savedAny = false;

            foreach ($targetDirs as $dir) {
                if (is_dir($dir) && @file_put_contents($dir . DIRECTORY_SEPARATOR . $filename, $body) !== false) {
                    $savedAny = true;
                }
            }

            if (!$savedAny) {
                return $this->downloadedPhotoCache[$url] = null;
            }

            return $this->downloadedPhotoCache[$url] = 'uploads/product/' . $filename;
        } catch (\Throwable $e) {
            Log::warning('ProductsImport failed to download photo', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return $this->downloadedPhotoCache[$url] = null;
        }
    }
}
