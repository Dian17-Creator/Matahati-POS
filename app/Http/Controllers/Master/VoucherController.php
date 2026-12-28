<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Imports\VoucherImport;
use App\Models\MposCustType;
use App\Models\MposGrpProduct;
use App\Models\MposProduct;
use App\Models\MposVoucher;
use App\Traits\ResolvesOutletScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class VoucherController extends Controller
{
    use ResolvesOutletScope;

    public function apiIndex(Request $request)
    {
        $today = now()->toDateString();

        $query = MposVoucher::with(['custTypes', 'grpProducts', 'products', 'comboProducts'])
            ->whereRaw('LOWER(cstatus) = ?', ['active'])
            ->whereDate('dstart', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('dend')
                  ->orWhereDate('dend', '>=', $today);
            })
            ->where(function ($q) {
                $q->whereNull('nqty')
                  ->orWhereColumn('nredeem', '<', 'nqty');
            });

        $outletId = $request->input('nid_outlet') ?? $request->input('outlet_id');
        if ($outletId !== null && $outletId !== '') {
            $query->where(function ($q) use ($outletId) {
                $q->whereNull('nid_outlet')
                  ->orWhere('nid_outlet', (int) $outletId);
            });
        }

        if ($request->filled('code')) {
            $query->where('ckode', $request->query('code'));
        }

        $combos = MposProduct::query()->where('fcombo', 1)->get(['nid', 'nid_outlet']);

        $custTypeIdsByName = MposCustType::query()
            ->get(['nid', 'cname'])
            ->groupBy(fn (MposCustType $type): string => mb_strtoupper(trim((string) $type->cname)))
            ->map(fn ($types): array => $types->map(fn (MposCustType $type): int => (int) $type->nid)->all());

        $vouchers = $query
            ->orderByRaw('CASE WHEN dend IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('dend', 'asc')
            ->get()
            ->map(function (MposVoucher $voucher) use ($combos, $custTypeIdsByName): MposVoucher {
                $voucher->setAttribute('is_unlimited_date', is_null($voucher->dend));
                $voucher->setAttribute('is_unlimited_qty', is_null($voucher->nqty));

                // Ensure non-null values in API JSON so APK models/filters expecting date & int do not fail
                if (is_null($voucher->dend)) {
                    $voucher->dend = '2099-12-31';
                }

                if (is_null($voucher->nqty)) {
                    $voucher->nqty = 999999;
                }

                if (is_null($voucher->nredeem)) {
                    $voucher->nredeem = 0;
                }

                $grpProductIds = $voucher->grpProducts
                    ->pluck('nid')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all();
                $grpProductNames = $voucher->grpProducts
                    ->pluck('cname')
                    ->filter()
                    ->unique(fn ($name): string => mb_strtoupper(trim((string) $name)))
                    ->values()
                    ->all();

                $voucher->setAttribute('grp_product_ids', $grpProductIds);
                $voucher->setAttribute('grp_product_names', $grpProductNames);
                $voucher->unsetRelation('grpProducts');

                $productIds = $voucher->products
                    ->pluck('nid')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all();
                $productNames = $voucher->products
                    ->pluck('cname')
                    ->filter()
                    ->unique(fn ($name): string => mb_strtoupper(trim((string) $name)))
                    ->values()
                    ->all();

                $voucher->setAttribute('product_ids', $productIds);
                $voucher->setAttribute('product_names', $productNames);
                $voucher->unsetRelation('products');

                // Tipe pelanggan dibuat per outlet, sedangkan member dipakai lintas outlet: kirim semua ID senama.
                $custTypeIds = $voucher->custTypes
                    ->flatMap(fn (MposCustType $type) => $custTypeIdsByName->get(mb_strtoupper(trim((string) $type->cname)), []))
                    ->unique()
                    ->values()
                    ->all();
                $custTypeNames = $voucher->custTypes
                    ->pluck('cname')
                    ->filter()
                    ->unique(fn ($name): string => mb_strtoupper(trim((string) $name)))
                    ->values()
                    ->all();

                $voucher->setAttribute('cust_type_ids', $custTypeIds);
                $voucher->setAttribute('cust_type_names', $custTypeNames);
                $voucher->unsetRelation('custTypes');

                $comboProductIds = $voucher->comboProducts
                    ->pluck('nid')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all();
                $comboProductNames = $voucher->comboProducts
                    ->pluck('cname')
                    ->filter()
                    ->unique(fn ($name): string => mb_strtoupper(trim((string) $name)))
                    ->values()
                    ->all();

                /*
                 * Daftar paket kosong berarti "semua paket". Aplikasi kasir baru menganggapnya begitu jika
                 * grup dan produk juga kosong, jadi selain itu ID paket harus dikirim satu per satu.
                 */
                if ($comboProductIds === [] && ($grpProductIds !== [] || $productIds !== [])) {
                    $comboProductIds = $combos
                        ->when($voucher->nid_outlet !== null, fn ($items) => $items->where('nid_outlet', $voucher->nid_outlet))
                        ->pluck('nid')
                        ->map(fn ($id): int => (int) $id)
                        ->values()
                        ->all();
                    $comboProductNames = $comboProductIds === [] ? [] : ['Semua Paket'];
                }

                $voucher->setAttribute('combo_product_ids', $comboProductIds);
                $voucher->setAttribute('combo_product_names', $comboProductNames);
                $voucher->unsetRelation('comboProducts');

                return $voucher;
            });

        return response()->json([
            'success' => true,
            'message' => 'Daftar voucher tersedia berhasil diambil.',
            'data' => $vouchers
        ], 200);
    }

    public function index(Request $request)
    {
        $selectedOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet');
        $isSuperAdmin = $this->isSuperAdminUser();
        $outlets = $this->getAvailableOutlets();
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        $query = MposVoucher::with(['outlet', 'custTypes', 'grpProducts', 'products', 'comboProducts'])
            ->leftJoin('mpos_outlet', 'mpos_voucher.nid_outlet', '=', 'mpos_outlet.nid')
            ->select('mpos_voucher.*');

        if ($selectedOutletId !== null) {
            $query->where(function ($q) use ($selectedOutletId) {
                $q->whereNull('mpos_voucher.nid_outlet')
                  ->orWhere('mpos_voucher.nid_outlet', $selectedOutletId);
            });
        } elseif (! $isSuperAdmin) {
            $query->where(function ($q) use ($allowedOutletIds) {
                $q->whereNull('mpos_voucher.nid_outlet');
                if (! empty($allowedOutletIds)) {
                    $q->orWhereIn('mpos_voucher.nid_outlet', $allowedOutletIds);
                }
            });
        }

        $vouchers = $query
            ->orderBy('mpos_voucher.ckode', 'asc')
            ->orderByRaw('CASE WHEN mpos_voucher.nid_outlet IS NULL THEN 0 ELSE 1 END ASC')
            ->orderBy('mpos_outlet.cname', 'asc')
            ->orderBy('mpos_voucher.nid', 'desc')
            ->paginate(10);

        return view('vouchers.index', compact('vouchers', 'outlets', 'selectedOutletId', 'isSuperAdmin'));
    }

    public function import(Request $request)
    {
        $validated = $request->validate([
            'outlet_ids' => 'required|array|min:1',
            'outlet_ids.*' => 'integer|exists:mpos_outlet,nid',
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:5120',
        ], [
            'outlet_ids.required' => 'Pilih minimal 1 outlet tujuan import.',
        ]);

        $outletIds = array_values(array_unique(array_map('intval', $validated['outlet_ids'])));

        if (! $this->isSuperAdminUser() && array_diff($outletIds, $this->getUserAllowedOutletIds())) {
            return redirect()->back()->with('error', 'Anda tidak memiliki akses ke salah satu outlet yang dipilih.');
        }

        try {
            $importer = new VoucherImport($outletIds, $request->boolean('include_expired'));
            Excel::import($importer, $request->file('file'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Terjadi kesalahan saat import: ' . $e->getMessage());
        }

        return redirect()->route('vouchers.index')->with('voucher_import_results', $importer->results);
    }

    public function create(Request $request)
    {
        $selectedOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet');
        $isSuperAdmin = $this->isSuperAdminUser();
        $outlets = $this->getAvailableOutlets();
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        [$custTypes, $categories, $products, $comboProducts] = $this->getFormOptions($selectedOutletId, $isSuperAdmin, $allowedOutletIds);

        return view('vouchers.create', compact('outlets', 'custTypes', 'categories', 'products', 'comboProducts', 'selectedOutletId', 'isSuperAdmin'));
    }

    public function show(string $id)
    {
        $voucher = MposVoucher::with(['outlet', 'custTypes', 'grpProducts', 'products', 'comboProducts'])->findOrFail($id);
        $isSuperAdmin = $this->isSuperAdminUser();
        $outlets = $this->getAvailableOutlets();
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        [$custTypes, $categories, $products, $comboProducts] = $this->getFormOptions($voucher->nid_outlet, $isSuperAdmin, $allowedOutletIds);

        return view('vouchers.show', compact('voucher', 'outlets', 'custTypes', 'categories', 'products', 'comboProducts', 'isSuperAdmin'));
    }

    public function edit(string $id)
    {
        $voucher = MposVoucher::with(['outlet', 'custTypes', 'grpProducts', 'products', 'comboProducts'])->findOrFail($id);
        $isSuperAdmin = $this->isSuperAdminUser();
        $outlets = $this->getAvailableOutlets();
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        [$custTypes, $categories, $products, $comboProducts] = $this->getFormOptions($voucher->nid_outlet, $isSuperAdmin, $allowedOutletIds);

        return view('vouchers.edit', compact('voucher', 'outlets', 'custTypes', 'categories', 'products', 'comboProducts', 'isSuperAdmin'));
    }

    public function store(Request $request)
    {
        [$data, $targetOutlets, $custTypeNames, $categoryNames, $productNames, $comboNames] = $this->validateVoucher($request);

        DB::transaction(function () use ($data, $targetOutlets, $custTypeNames, $categoryNames, $productNames, $comboNames): void {
            foreach ($targetOutlets as $outletId) {
                $voucher = MposVoucher::create(array_merge($data, [
                    'nid_outlet' => $outletId,
                ]));
                $this->syncVoucherCustTypes($voucher, $outletId, $custTypeNames);
                $this->syncVoucherCategories($voucher, $outletId, $categoryNames);
                $this->syncVoucherProducts($voucher, $outletId, $productNames);
                $this->syncVoucherCombos($voucher, $outletId, $comboNames);
            }
        });

        $createdCount = count($targetOutlets);
        $message = $createdCount > 1
            ? "Voucher berhasil ditambahkan untuk {$createdCount} outlet."
            : 'Voucher berhasil ditambahkan.';

        return redirect()->route('vouchers.index')
            ->with('success', $message);
    }

    public function update(Request $request, string $id)
    {
        $voucher = MposVoucher::findOrFail($id);
        [$data, $targetOutlets, $custTypeNames, $categoryNames, $productNames, $comboNames] = $this->validateVoucher($request, $voucher);

        DB::transaction(function () use ($voucher, $data, $targetOutlets, $custTypeNames, $categoryNames, $productNames, $comboNames): void {
            $primaryOutletId = $targetOutlets[0];
            $voucher->update(array_merge($data, [
                'nid_outlet' => $primaryOutletId,
            ]));
            $this->syncVoucherCustTypes($voucher, $primaryOutletId, $custTypeNames);
            $this->syncVoucherCategories($voucher, $primaryOutletId, $categoryNames);
            $this->syncVoucherProducts($voucher, $primaryOutletId, $productNames);
            $this->syncVoucherCombos($voucher, $primaryOutletId, $comboNames);

            // If user checked additional outlets during edit, create new rows for those outlets
            foreach (array_slice($targetOutlets, 1) as $extraOutletId) {
                $alreadyExists = MposVoucher::where('ckode', $data['ckode'])
                    ->where('nid_outlet', $extraOutletId)
                    ->exists();

                if (! $alreadyExists) {
                    $extraVoucher = MposVoucher::create(array_merge($data, [
                        'nid_outlet' => $extraOutletId,
                        'nredeem' => 0,
                    ]));
                    $this->syncVoucherCustTypes($extraVoucher, $extraOutletId, $custTypeNames);
                    $this->syncVoucherCategories($extraVoucher, $extraOutletId, $categoryNames);
                    $this->syncVoucherProducts($extraVoucher, $extraOutletId, $productNames);
                    $this->syncVoucherCombos($extraVoucher, $extraOutletId, $comboNames);
                }
            }
        });

        return redirect()->route('vouchers.show', $voucher->nid)
            ->with('success', 'Voucher berhasil diperbarui.');
    }

    public function destroy(string $id)
    {
        $voucher = MposVoucher::findOrFail($id);
        $voucher->custTypes()->detach();
        $voucher->grpProducts()->detach();
        $voucher->products()->detach();
        $voucher->comboProducts()->detach();
        $voucher->delete();

        return redirect()->route('vouchers.index')
            ->with('success', 'Voucher berhasil dihapus.');
    }

    /**
     * Load distinct customer type names, category names, regular product names, and combo product names for voucher forms.
     *
     * @param array<int, int> $allowedOutletIds
     * @return array{0: \Illuminate\Support\Collection<int, string>, 1: \Illuminate\Support\Collection<int, string>, 2: \Illuminate\Support\Collection<int, string>, 3: \Illuminate\Support\Collection<int, string>}
     */
    private function getFormOptions(?int $outletId, bool $isSuperAdmin, array $allowedOutletIds): array
    {
        $custTypeQuery = MposCustType::query()
            ->whereNotNull('cname')
            ->where('cname', '!=', '');
        if ($outletId !== null) {
            $custTypeQuery->where('nid_outlet', $outletId);
        } elseif (! $isSuperAdmin && ! empty($allowedOutletIds)) {
            $custTypeQuery->whereIn('nid_outlet', $allowedOutletIds);
        }
        $custTypes = $custTypeQuery
            ->select('cname')
            ->distinct()
            ->orderBy('cname', 'asc')
            ->pluck('cname');

        $categoryQuery = MposGrpProduct::query()
            ->whereNotNull('cname')
            ->where('cname', '!=', '');
        if ($outletId !== null) {
            $categoryQuery->where('nid_outlet', $outletId);
        } elseif (! $isSuperAdmin && ! empty($allowedOutletIds)) {
            $categoryQuery->whereIn('nid_outlet', $allowedOutletIds);
        }
        $categories = $categoryQuery
            ->select('cname')
            ->distinct()
            ->orderBy('cname', 'asc')
            ->pluck('cname');

        $productQuery = MposProduct::query()
            ->whereNotNull('cname')
            ->where('cname', '!=', '')
            ->where(function ($q): void {
                $q->where('fcombo', 0)
                    ->orWhereNull('fcombo');
            });
        if ($outletId !== null) {
            $productQuery->where('nid_outlet', $outletId);
        } elseif (! $isSuperAdmin && ! empty($allowedOutletIds)) {
            $productQuery->whereIn('nid_outlet', $allowedOutletIds);
        }
        $products = $productQuery
            ->select('cname')
            ->distinct()
            ->orderBy('cname', 'asc')
            ->pluck('cname');

        $comboQuery = MposProduct::query()
            ->whereNotNull('cname')
            ->where('cname', '!=', '')
            ->where('fcombo', 1);
        if ($outletId !== null) {
            $comboQuery->where('nid_outlet', $outletId);
        } elseif (! $isSuperAdmin && ! empty($allowedOutletIds)) {
            $comboQuery->whereIn('nid_outlet', $allowedOutletIds);
        }
        $comboProducts = $comboQuery
            ->select('cname')
            ->distinct()
            ->orderBy('cname', 'asc')
            ->pluck('cname');

        return [$custTypes, $categories, $products, $comboProducts];
    }

    /**
     * Validate and normalize voucher payload, supporting unlimited end date/qty, multi-outlet, customer types, product groups, products, and combos.
     *
     * @return array{0: array<string, mixed>, 1: array<int, int|null>, 2: array<int, string>, 3: array<int, string>, 4: array<int, string>, 5: array<int, string>}
     */
    private function validateVoucher(Request $request, ?MposVoucher $existingVoucher = null): array
    {
        $isUnlimitedEndDate = $request->boolean('unlimited_dend');
        $isUnlimitedQty = $request->boolean('unlimited_nqty');
        $allOutlets = $request->boolean('all_outlets');
        $allCustTypes = $request->boolean('all_cust_types');
        $allCategories = $request->boolean('all_categories');
        $allProducts = $request->boolean('all_products');
        $allCombos = $request->boolean('all_combos');

        $validated = $request->validate([
            'all_outlets' => 'nullable|boolean',
            'outlet_ids' => 'nullable|array',
            'outlet_ids.*' => 'integer|exists:mpos_outlet,nid',
            'all_cust_types' => 'nullable|boolean',
            'cust_type_names' => 'nullable|array',
            'cust_type_names.*' => 'string|max:255',
            'all_categories' => 'nullable|boolean',
            'category_names' => 'nullable|array',
            'category_names.*' => 'string|max:255',
            'all_products' => 'nullable|boolean',
            'product_names' => 'nullable|array',
            'product_names.*' => 'string|max:255',
            'all_combos' => 'nullable|boolean',
            'combo_names' => 'nullable|array',
            'combo_names.*' => 'string|max:255',
            'ckode' => 'required|string|max:50',
            'cdesc' => 'nullable|string',
            'dstart' => 'required|date',
            'dend' => $isUnlimitedEndDate ? 'nullable|date' : 'required|date|after_or_equal:dstart',
            'nqty' => $isUnlimitedQty ? 'nullable|integer|min:1' : 'required|integer|min:1',
            'nredeem' => $isUnlimitedQty ? 'nullable|integer|min:0' : 'nullable|integer|min:0|lte:nqty',
            'nmin_spend' => 'nullable|numeric|min:0',
            'cstatus' => 'required|string',
            'ndisc_percent' => 'nullable|numeric|min:0|max:100',
            'ndisc_amount' => 'nullable|numeric|min:0',
        ], [
            'dend.required' => 'Tanggal berakhir wajib diisi jika tidak memilih tanpa kadaluarsa.',
            'dend.after_or_equal' => 'Tanggal berakhir tidak boleh lebih kecil dari tanggal mulai.',
            'nqty.required' => 'Total kuota wajib diisi jika tidak memilih unlimited.',
            'nredeem.lte' => 'Jumlah redeem tidak boleh lebih besar dari total kuota (nqty).',
        ]);

        $outletIds = array_values(array_unique(array_map('intval', $validated['outlet_ids'] ?? [])));

        if (! $allOutlets && empty($outletIds)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'outlet_ids' => 'Pilih minimal 1 outlet atau centang Semua Outlet.',
            ]);
        }

        if (! $this->isSuperAdminUser()) {
            $allowedOutletIds = $this->getUserAllowedOutletIds();
            if ($allOutlets && count($allowedOutletIds) <= 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'outlet_ids' => 'Anda tidak memiliki akses ke Semua Outlet.',
                ]);
            }

            foreach ($outletIds as $oid) {
                if (! in_array($oid, $allowedOutletIds, true)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'outlet_ids' => 'Anda tidak memiliki akses ke salah satu outlet yang dipilih.',
                    ]);
                }
            }
        }

        $targetOutlets = $allOutlets ? [null] : $outletIds;

        foreach ($targetOutlets as $targetOutletId) {
            $duplicateQuery = MposVoucher::whereRaw('LOWER(ckode) = ?', [strtolower($validated['ckode'])]);
            if ($targetOutletId === null) {
                $duplicateQuery->whereNull('nid_outlet');
            } else {
                $duplicateQuery->where('nid_outlet', $targetOutletId);
            }

            if ($existingVoucher) {
                $duplicateQuery->where('nid', '!=', $existingVoucher->nid);
            }

            if ($duplicateQuery->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ckode' => 'Kode voucher sudah digunakan pada outlet yang dipilih.',
                ]);
            }
        }

        // Custom validation for discount rules
        $hasPercent = !empty($request->ndisc_percent) && $request->ndisc_percent > 0;
        $hasAmount = !empty($request->ndisc_amount) && $request->ndisc_amount > 0;

        if ($hasPercent && $hasAmount) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ndisc_percent' => 'Voucher hanya boleh menggunakan salah satu jenis diskon (Persen ATAU Nominal).',
                'ndisc_amount' => 'Voucher hanya boleh menggunakan salah satu jenis diskon (Persen ATAU Nominal).',
            ]);
        }

        if (!$hasPercent && (!$hasAmount)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ndisc_percent' => 'Minimal salah satu diskon (Persen atau Nominal) harus diisi.',
            ]);
        }

        $payload = [
            'ckode' => $validated['ckode'],
            'cdesc' => $validated['cdesc'] ?? null,
            'dstart' => $validated['dstart'],
            'dend' => $isUnlimitedEndDate ? null : $validated['dend'],
            'nqty' => $isUnlimitedQty ? null : (int) $validated['nqty'],
            'nredeem' => isset($validated['nredeem']) && $validated['nredeem'] !== ''
                ? (int) $validated['nredeem']
                : ($existingVoucher?->nredeem ?? 0),
            'nmin_spend' => $validated['nmin_spend'] ?? 0,
            'ndisc_percent' => $validated['ndisc_percent'] ?? 0,
            'ndisc_amount' => $validated['ndisc_amount'] ?? 0,
            'cstatus' => $validated['cstatus'],
        ];

        $custTypeNames = $allCustTypes
            ? []
            : array_values(array_unique(array_filter(array_map(
                fn ($name): string => trim((string) $name),
                $validated['cust_type_names'] ?? []
            ))));

        $categoryNames = $allCategories
            ? []
            : array_values(array_unique(array_filter(array_map(
                fn ($name): string => trim((string) $name),
                $validated['category_names'] ?? []
            ))));

        $productNames = $allProducts
            ? []
            : array_values(array_unique(array_filter(array_map(
                fn ($name): string => trim((string) $name),
                $validated['product_names'] ?? []
            ))));

        $comboNames = $allCombos
            ? []
            : array_values(array_unique(array_filter(array_map(
                fn ($name): string => trim((string) $name),
                $validated['combo_names'] ?? []
            ))));

        return [$payload, $targetOutlets, $custTypeNames, $categoryNames, $productNames, $comboNames];
    }

    /**
     * Sync selected customer type names to mpos_voucher_cust_type for the given voucher & outlet.
     *
     * @param array<int, string> $custTypeNames
     */
    private function syncVoucherCustTypes(MposVoucher $voucher, ?int $outletId, array $custTypeNames): void
    {
        if (empty($custTypeNames)) {
            $voucher->custTypes()->sync([]);

            return;
        }

        $upperNames = array_values(array_unique(array_map(
            fn (string $name): string => mb_strtoupper(trim($name)),
            $custTypeNames
        )));

        $custTypeQuery = MposCustType::query()
            ->whereIn(DB::raw('UPPER(TRIM(cname))'), $upperNames);

        if ($outletId !== null) {
            $custTypeQuery->where('nid_outlet', $outletId);
        }

        $custTypeIds = $custTypeQuery->pluck('nid')->map(fn ($id): int => (int) $id)->all();
        $voucher->custTypes()->sync($custTypeIds);
    }

    /**
     * Sync selected product group names to mpos_voucher_grp_product for the given voucher & outlet.
     *
     * @param array<int, string> $categoryNames
     */
    private function syncVoucherCategories(MposVoucher $voucher, ?int $outletId, array $categoryNames): void
    {
        if (empty($categoryNames)) {
            $voucher->grpProducts()->sync([]);

            return;
        }

        $upperNames = array_values(array_unique(array_map(
            fn (string $name): string => mb_strtoupper(trim($name)),
            $categoryNames
        )));

        $grpQuery = MposGrpProduct::query()
            ->whereIn(DB::raw('UPPER(TRIM(cname))'), $upperNames);

        if ($outletId !== null) {
            $grpQuery->where('nid_outlet', $outletId);
        }

        $grpIds = $grpQuery->pluck('nid')->map(fn ($id): int => (int) $id)->all();
        $voucher->grpProducts()->sync($grpIds);
    }

    /**
     * Sync selected regular product names to mpos_voucher_product for the given voucher & outlet.
     *
     * @param array<int, string> $productNames
     */
    private function syncVoucherProducts(MposVoucher $voucher, ?int $outletId, array $productNames): void
    {
        if (empty($productNames)) {
            $voucher->products()->sync([]);

            return;
        }

        $upperNames = array_values(array_unique(array_map(
            fn (string $name): string => mb_strtoupper(trim($name)),
            $productNames
        )));

        $productQuery = MposProduct::query()
            ->whereIn(DB::raw('UPPER(TRIM(cname))'), $upperNames)
            ->where(function ($q): void {
                $q->where('fcombo', 0)
                    ->orWhereNull('fcombo');
            });

        if ($outletId !== null) {
            $productQuery->where('nid_outlet', $outletId);
        }

        $productIds = $productQuery->pluck('nid')->map(fn ($id): int => (int) $id)->all();
        $voucher->products()->sync($productIds);
    }

    /**
     * Sync selected combo product names to mpos_voucher_combo for the given voucher & outlet.
     *
     * @param array<int, string> $comboNames
     */
    private function syncVoucherCombos(MposVoucher $voucher, ?int $outletId, array $comboNames): void
    {
        if (empty($comboNames)) {
            $voucher->comboProducts()->sync([]);

            return;
        }

        $upperNames = array_values(array_unique(array_map(
            fn (string $name): string => mb_strtoupper(trim($name)),
            $comboNames
        )));

        $comboQuery = MposProduct::query()
            ->whereIn(DB::raw('UPPER(TRIM(cname))'), $upperNames)
            ->where('fcombo', 1);

        if ($outletId !== null) {
            $comboQuery->where('nid_outlet', $outletId);
        }

        $comboIds = $comboQuery->pluck('nid')->map(fn ($id): int => (int) $id)->all();
        $voucher->comboProducts()->sync($comboIds);
    }
}
