<?php

namespace App\Imports;

use App\Models\MposCustType;
use App\Models\MposGrpProduct;
use App\Models\MposOutlet;
use App\Models\MposProduct;
use App\Models\MposVoucher;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Import voucher dari file ekspor Olsera. Voucher dilewati (tidak dibuat) bila ada
 * produk, kategori, paket, atau tipe pelanggan yang tidak ditemukan di outlet tujuan.
 */
class VoucherImport implements ToCollection
{
    /** @var array{imported: int, existing: int, expired: int, failed: int, errors: array<int, string>} */
    public array $results = [
        'imported' => 0,
        'existing' => 0,
        'expired' => 0,
        'failed' => 0,
        'errors' => [],
    ];

    /** @var array<int, array<string, array<string, array<int, int>>>> */
    private array $lookups = [];

    /**
     * @param  array<int, int>  $outletIds
     */
    public function __construct(private array $outletIds, private bool $includeExpired = false) {}

    public function collection(Collection $rows): void
    {
        $headers = collect($rows->first())->map(fn ($cell): string => Str::slug(trim((string) $cell, " \t\n\r\0\x0B\"\u{FEFF}"), '_'));

        if (! $headers->contains('code') || ! $headers->contains('active_date')) {
            $this->results['failed']++;
            $this->results['errors'][] = 'Header tidak sesuai. Gunakan file ekspor voucher Olsera (kolom code, active_date, dan seterusnya).';

            return;
        }

        foreach ($rows->slice(1) as $index => $cells) {
            $row = [];
            foreach ($headers as $column => $header) {
                $row[$header] = trim((string) ($cells[$column] ?? ''));
            }

            if (($row['code'] ?? '') === '') {
                continue;
            }

            $this->importRow($row, $index + 1);
        }
    }

    /**
     * @param  array<string, string>  $row
     */
    private function importRow(array $row, int $rowNumber): void
    {
        $label = "Row {$rowNumber} ({$row['code']})";

        try {
            $start = $this->parseDate($row['active_date'] ?? '');
            $end = $this->parseDate($row['expiry_date'] ?? '');
        } catch (\Exception) {
            $this->fail("{$label}: format tanggal tidak dikenali.");

            return;
        }

        if ($start === null) {
            $this->fail("{$label}: tanggal mulai kosong.");

            return;
        }

        if (! $this->includeExpired && $end !== null && $end < now()->toDateString()) {
            $this->results['expired']++;

            return;
        }

        $percent = (float) ($row['discount_percent'] ?? 0);
        $amount = (float) ($row['discount_amount'] ?? 0);

        if (($percent > 0) === ($amount > 0) || $percent > 100) {
            $this->fail("{$label}: harus berisi salah satu diskon, persen (maksimal 100) atau nominal.");

            return;
        }

        $unsupported = $this->unsupportedRestriction($row);
        if ($unsupported !== null) {
            $this->fail("{$label}: {$unsupported} belum didukung.");

            return;
        }

        $productNames = ($row['valid_for_all_products'] ?? '') === '0' ? $this->splitNames($row['valid_products'] ?? '') : [];
        $comboNames = ($row['valid_for_all_product_combos'] ?? '') === '0' ? $this->splitNames($row['valid_product_combos'] ?? '') : [];
        // Bila produk/paket sudah disebut, kategori diabaikan agar diskon tidak melebar ke seluruh kategori.
        $categoryNames = ($row['valid_for_all_products'] ?? '') === '0' && ! $productNames && ! $comboNames
            ? $this->splitNames($row['valid_product_groups'] ?? '')
            : [];

        if (($row['valid_for_all_products'] ?? '') === '0' && ! $productNames && ! $comboNames && ! $categoryNames) {
            $this->fail("{$label}: dibatasi untuk produk tertentu tetapi daftar produknya kosong.");

            return;
        }

        $custTypeNames = ($row['valid_for_all_customers'] ?? '') === '0' ? $this->splitNames($row['valid_for_customer_types'] ?? '') : [];

        if (($row['valid_for_all_customers'] ?? '') === '0' && ! $custTypeNames) {
            $this->fail("{$label}: dibatasi untuk pelanggan tertentu tetapi tipe pelanggannya kosong.");

            return;
        }

        foreach ($this->outletIds as $outletId) {
            $this->createForOutlet($outletId, $row, $label, [
                'dstart' => $start,
                'dend' => $end,
                'ndisc_percent' => $percent,
                'ndisc_amount' => $amount,
            ], $productNames, $comboNames, $categoryNames, $custTypeNames);
        }
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, mixed>  $attributes
     * @param  array<int, string>  $productNames
     * @param  array<int, string>  $comboNames
     * @param  array<int, string>  $categoryNames
     * @param  array<int, string>  $custTypeNames
     */
    private function createForOutlet(
        int $outletId,
        array $row,
        string $label,
        array $attributes,
        array $productNames,
        array $comboNames,
        array $categoryNames,
        array $custTypeNames
    ): void {
        $exists = MposVoucher::whereRaw('LOWER(ckode) = ?', [mb_strtolower($row['code'])])
            ->where(function ($query) use ($outletId): void {
                $query->where('nid_outlet', $outletId)->orWhereNull('nid_outlet');
            })
            ->exists();

        if ($exists) {
            $this->results['existing']++;

            return;
        }

        $lookup = $this->lookup($outletId);
        $productIds = $comboIds = $categoryIds = $custTypeIds = $missing = [];

        foreach ($productNames as $name) {
            $key = $this->key($name);
            // Olsera kadang menaruh paket di kolom produk.
            if (isset($lookup['products'][$key])) {
                array_push($productIds, ...$lookup['products'][$key]);
            } elseif (isset($lookup['combos'][$key])) {
                array_push($comboIds, ...$lookup['combos'][$key]);
            } else {
                $missing[] = "produk '{$name}'";
            }
        }

        foreach ([
            ['combos', $comboNames, 'paket', &$comboIds],
            ['categories', $categoryNames, 'kategori', &$categoryIds],
            ['custTypes', $custTypeNames, 'tipe pelanggan', &$custTypeIds],
        ] as [$group, $names, $noun, &$ids]) {
            foreach ($names as $name) {
                if (isset($lookup[$group][$this->key($name)])) {
                    array_push($ids, ...$lookup[$group][$this->key($name)]);
                } else {
                    $missing[] = "{$noun} '{$name}'";
                }
            }
        }
        unset($ids);

        if ($missing) {
            $outletName = MposOutlet::find($outletId)?->cname ?? "Outlet #{$outletId}";
            $this->fail("{$label} [{$outletName}]: tidak ditemukan " . implode(', ', array_unique($missing)) . '.');

            return;
        }

        DB::transaction(function () use ($outletId, $row, $attributes, $productIds, $comboIds, $categoryIds, $custTypeIds): void {
            $usageLimit = (int) ($row['usage_limit'] ?? 0);

            $voucher = MposVoucher::create($attributes + [
                'nid_outlet' => $outletId,
                'ckode' => $row['code'],
                'cdesc' => $row['title'] ?? null,
                'nqty' => $usageLimit > 0 ? $usageLimit : null,
                'nredeem' => (int) ($row['used_count'] ?? 0),
                'nmin_spend' => (float) ($row['min_order_amount'] ?? 0),
                'cstatus' => strtoupper($row['status'] ?? '') === 'A' ? 'Active' : 'Inactive',
            ]);

            $voucher->products()->sync($productIds);
            $voucher->comboProducts()->sync($comboIds);
            $voucher->grpProducts()->sync($categoryIds);
            $voucher->custTypes()->sync($custTypeIds);
        });

        $this->results['imported']++;
    }

    /**
     * Batasan Olsera yang tidak bisa disimpan di voucher kita dan akan membuat diskon jadi lebih longgar.
     *
     * @param  array<string, string>  $row
     */
    private function unsupportedRestriction(array $row): ?string
    {
        return match (true) {
            (float) ($row['max_discount_amount'] ?? 0) > 0 => 'maksimal diskon',
            ($row['once_per_customer'] ?? '') === '1' => 'sekali per pelanggan',
            ($row['daily_reset_usage'] ?? '') === '1' => 'kuota reset harian',
            ($row['valid_customers'] ?? '') !== '' => 'pelanggan perorangan',
            ($row['valid_for_all_brands'] ?? '') === '0' => 'pembatasan brand',
            default => null,
        };
    }

    /**
     * @return array<string, array<string, array<int, int>>> nama (huruf besar) => daftar id, per jenis data
     */
    private function lookup(int $outletId): array
    {
        return $this->lookups[$outletId] ??= (function () use ($outletId): array {
            $group = fn (Collection $records): array => $records
                ->groupBy(fn ($record): string => $this->key((string) $record->cname))
                ->map(fn (Collection $same): array => $same->pluck('nid')->map(fn ($id): int => (int) $id)->all())
                ->all();

            $products = MposProduct::where('nid_outlet', $outletId)->get(['nid', 'cname', 'fcombo']);

            return [
                'products' => $group($products->where('fcombo', false)),
                'combos' => $group($products->where('fcombo', true)),
                'categories' => $group(MposGrpProduct::where('nid_outlet', $outletId)->get(['nid', 'cname'])),
                'custTypes' => $group(MposCustType::where('nid_outlet', $outletId)->get(['nid', 'cname'])),
            ];
        })();
    }

    private function key(string $name): string
    {
        return mb_strtoupper(trim($name));
    }

    /**
     * @return array<int, string>
     */
    private function splitNames(string $cell): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode('|', $cell)))));
    }

    private function parseDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        // File yang disimpan ulang lewat Excel menyimpan tanggal sebagai angka seri.
        if (is_numeric($value)) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        return Carbon::parse($value)->toDateString();
    }

    private function fail(string $message): void
    {
        $this->results['failed']++;
        $this->results['errors'][] = $message;
    }
}
