<?php

namespace App\Imports;

use App\Models\MposOutlet;
use App\Models\MposProduct;
use App\Models\MposCustType;
use App\Models\MposGrpProduct;
use App\Models\MposProductPrice;
use App\Services\ProductCostService;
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

    /** @var array<string, mixed> Baris yang sedang diproses, dipakai saat membuat produk baru. */
    protected array $currentRow = [];

    protected bool $createdProduct = false;

    protected bool $photoFailed = false;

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
        'synced' => 0,
        'errors' => []
    ];

    /** @var array<int, string> */
    protected array $outletNames = [];

    /**
     * @param  array<int, int|string>  $targetOutletIds  Outlet lain yang ikut di-update dengan isi file yang sama.
     */
    public function __construct($outletId, protected array $targetOutletIds = [], protected bool $syncBuyPrice = true, protected bool $createMissing = false)
    {
        $this->outletId = $outletId;
        $this->targetOutletIds = array_values(array_unique(array_map('intval', $targetOutletIds)));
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

            $buyPrice = $this->readPriceCell($rowArray, ['harga_beli', 'buy_price', 'buyprice']);
            $sellPrice = $this->readPriceCell($rowArray, ['harga_pos', 'pos_sell_price', 'harga_jual_include_pajak', 'harga_jual']);

            $this->currentRow = $rowArray;
            $this->photoFailed = false;
            $photoUrl = trim((string) ($rowArray['photo_1'] ?? ''));

            $isNewProduct = $this->createMissing && ! $this->nameExists((int) $this->outletId, $cname);

            if (! $isNewProduct && $loyaltyPoint === null && $buyPrice === null && $sellPrice === null && empty($priceTiers) && $photoUrl === '') {
                continue;
            }

            $satuan = null;
            if (array_key_exists('satuan', $rowArray) && trim((string) ($row['satuan'] ?? '')) !== '') {
                $satuan = $this->normalizeSatuan((string) $row['satuan']);
            }

            $primaryOutletId = (int) $this->outletId;
            $outletIds = array_values(array_unique(array_merge([$primaryOutletId], $this->targetOutletIds)));

            foreach ($outletIds as $targetOutletId) {
                $isPrimary = $targetOutletId === $primaryOutletId;
                $this->createdProduct = false;
                $error = $this->applyRowToOutlet(
                    $targetOutletId,
                    $cname,
                    $satuan,
                    $loyaltyPoint,
                    ($isPrimary || $this->syncBuyPrice) ? $buyPrice : null,
                    $sellPrice,
                    $priceTiers,
                    $photoUrl
                );

                $label = $isPrimary ? "Row {$rowNum} ({$cname})" : "Row {$rowNum} ({$cname}) [{$this->outletName($targetOutletId)}]";

                if ($error !== null) {
                    $this->results['failed']++;
                    $this->results['errors'][] = "{$label}: {$error}";
                } elseif ($isPrimary) {
                    $this->results[$this->createdProduct ? 'success' : 'updated']++;
                } else {
                    $this->results['synced']++;
                }
            }

            if ($this->photoFailed) {
                $this->results['errors'][] = "Row {$rowNum} ({$cname}): Gambar gagal diunduh, data lain tetap diimport.";
            }
        }
    }

    /**
     * Terapkan satu baris Excel ke produk (nama sama) di satu outlet. Mengembalikan pesan error, atau null bila berhasil.
     *
     * @param  array<int, array{type_slug: string, type_label: string, entries: array<int, array{qty: int, price: float}>}>  $priceTiers
     */
    protected function applyRowToOutlet(
        int $outletId,
        string $cname,
        ?string $satuan,
        ?float $loyaltyPoint,
        ?float $buyPrice,
        ?float $sellPrice,
        array $priceTiers,
        string $photoUrl = ''
    ): ?string {
        $existingQuery = MposProduct::where('cname', $cname)->where('nid_outlet', $outletId);
        if ($satuan !== null && MposProduct::hasSatuanColumn()) {
            $existingQuery->whereRaw("UPPER(COALESCE(csatuan, 'PCS')) = ?", [$satuan]);
        }
        $existing = $existingQuery->first();

        $newProduct = null;

        if (!$existing) {
            if (! $this->createMissing) {
                return 'Produk tidak ditemukan di outlet ini (import hanya meng-update produk yang sudah ada).';
            }

            $newProduct = $this->newProductAttributes($outletId, $cname, $satuan);
            if (is_string($newProduct)) {
                return $newProduct;
            }
        }


        $resolvedTiers = [];
        foreach ($priceTiers as $tier) {
            $custTypeId = $this->resolveCustTypeId($tier['type_slug'], $outletId);
            if ($custTypeId === null) {
                return "Kategori pelanggan '{$tier['type_label']}' tidak ditemukan di outlet ini.";
            }
            foreach ($tier['entries'] as $entry) {
                $resolvedTiers[] = [
                    'nid_cust_type' => $custTypeId,
                    'nqty_start' => $entry['qty'],
                    'nprice' => $entry['price'],
                ];
            }
        }

        $photo = null;
        if ($photoUrl !== '') {
            $photo = preg_match('#^https?://#i', $photoUrl) === 1 ? $this->downloadProductPhoto($photoUrl) : null;
            $this->photoFailed = $this->photoFailed || $photo === null;
        }

        try {
            DB::transaction(function () use ($existing, $newProduct, $loyaltyPoint, $buyPrice, $sellPrice, $resolvedTiers, $photo): void {
                if ($newProduct !== null) {
                    $existing = MposProduct::create($newProduct);
                    $this->createdProduct = true;
                }

                $productUpdates = [];
                if ($photo !== null) {
                    $productUpdates['cphotos'] = $photo;
                }
                if ($loyaltyPoint !== null) {
                    $productUpdates['nloyalty_point'] = $loyaltyPoint;
                }
                if ($buyPrice !== null) {
                    $productUpdates['nprice_buy'] = $buyPrice;
                }
                if ($sellPrice !== null) {
                    $productUpdates['nprice'] = $sellPrice;
                }
                if (!empty($productUpdates)) {
                    MposProduct::where('nid', $existing->nid)->update($productUpdates);
                }
                if ($buyPrice !== null) {
                    ProductCostService::logPriceChange('product_import', (int) $existing->nid, (float) ($existing->nprice_buy ?: 0), $buyPrice, [
                        'nid_outlet' => (int) $existing->nid_outlet,
                    ]);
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
        } catch (\Exception $e) {
            return 'Gagal update produk. Error: ' . $e->getMessage();
        }

        return null;
    }

    protected function nameExists(int $outletId, string $cname): bool
    {
        return MposProduct::where('nid_outlet', $outletId)
            ->whereRaw('LOWER(TRIM(cname)) = ?', [mb_strtolower(trim($cname))])
            ->exists();
    }

    /**
     * Data produk baru dari baris Excel dengan stok 0. Kategori harus sudah ada di outlet tujuan.
     *
     * @return array<string, mixed>|string pesan error bila produk tidak boleh dibuat
     */
    protected function newProductAttributes(int $outletId, string $cname, ?string $satuan): array|string
    {
        if ($this->nameExists($outletId, $cname)) {
            return 'Nama produk sudah ada dengan satuan berbeda, tidak dibuat agar tidak dobel.';
        }

        $row = $this->currentRow;

        if (strtolower(trim((string) ($row['kombo'] ?? ''))) === 'ya') {
            return 'Paket kombo tidak bisa dibuat lewat import.';
        }

        $categoryName = trim((string) ($row['kategori'] ?? $row['category'] ?? ''));
        $category = MposGrpProduct::where('nid_outlet', $outletId)
            ->whereRaw('LOWER(TRIM(cname)) = ?', [mb_strtolower($categoryName)])
            ->first();

        if (! $category) {
            return "Kategori '{$categoryName}' belum ada di outlet ini.";
        }

        $attributes = [
            'cname' => trim($cname),
            'nid_category' => $category->nid,
            'nid_outlet' => $outletId,
            'nprice' => 0,
            'nprice_online' => $this->readPriceCell($row, ['harga_online']) ?? 0,
            'nprice_buy' => 0,
            'nqty' => 0,
            'cstatus' => strtoupper(trim((string) ($row['status'] ?? ''))) === 'INACTIVE' ? 'INACTIVE' : 'ACTIVE',
            'fcombo' => 0,
            'ftrack_stock' => (int) ($category->ftrack_stock ?? true),
        ];

        if (MposProduct::hasSatuanColumn()) {
            $attributes['csatuan'] = $satuan ?: 'PCS';
        }

        if (MposProduct::hasProductTypeColumn()) {
            $type = Str::slug((string) ($row['tipe_produk'] ?? ''), '_');
            $attributes['cproduct_type'] = match ($type) {
                'setengah_jadi' => 'SETENGAH_JADI',
                'bahan_baku' => 'BAHAN_BAKU',
                default => 'PRODUK',
            };
        }

        return $attributes;
    }

    protected function outletName(int $outletId): string
    {
        return $this->outletNames[$outletId] ??= (string) (MposOutlet::find($outletId)?->cname ?? "Outlet #{$outletId}");
    }

    /**
     * Baca sel harga dari baris (header sudah dinormalisasi). Sel kosong/tidak valid → null (tidak diubah).
     *
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $keys
     */
    protected function readPriceCell(array $row, array $keys): ?float
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $row)) {
                continue;
            }

            $text = trim((string) $row[$key]);
            if ($text === '') {
                continue;
            }

            return $this->parsePrice($text);
        }

        return null;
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

        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $clean) === 1) {
            return (float) str_replace('.', '', $clean);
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
    protected function resolveCustTypeId(string $typeSlug, int $outletId): ?int
    {
        if ($this->custTypesBySlug === null) {
            $this->custTypesBySlug = [];
            foreach (MposCustType::query()->get() as $type) {
                $this->custTypesBySlug[Str::slug((string) $type->cname, '_')][] = $type;
            }
        }

        $candidates = $this->custTypesBySlug[$typeSlug] ?? [];

        foreach ($candidates as $type) {
            if ((int) $type->nid_outlet === $outletId) {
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
