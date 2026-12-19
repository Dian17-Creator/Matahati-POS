<?php

namespace App\Http\Controllers\Master;

use App\Exports\ProductsExport;
use App\Http\Controllers\Controller;
use App\Models\MposProduct;
use App\Models\MposGrpProduct;
use App\Models\MposRecipe;
use App\Models\MposIngredients;
use App\Models\MposOutlet;
use App\Models\MposCustType;
use App\Services\ProductCostService;
use App\Traits\ResolvesOutletScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends Controller
{
    use ResolvesOutletScope;
    public function export(Request $request): BinaryFileResponse
    {
        $selectedOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet');
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        $query = MposProduct::with(['category', 'outlet', 'productPrices.customerType']);

        if (!empty($selectedOutletId)) {
            $query->where('nid_outlet', $selectedOutletId);
        } elseif (!$this->isSuperAdminUser()) {
            $query->whereIn('nid_outlet', $allowedOutletIds);
        }

        $this->applyProductFilters($query, $request);

        $products = $query->orderBy('cname')->orderBy('nid_outlet')->get();
        $filename = 'daftar_produk_' . date('Y-m-d_His') . '.xlsx';

        return Excel::download(new ProductsExport($products), $filename);
    }

    /**
     * Terapkan filter kategori, pencarian, dan sembunyikan stok kosong.
     */
    private function applyProductFilters(\Illuminate\Database\Eloquent\Builder $query, Request $request): void
    {
        $matchedCategoryIds = $this->resolveMatchedCategoryIds($request);
        if (!empty($matchedCategoryIds)) {
            $query->whereIn('nid_category', $matchedCategoryIds);
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where('cname', 'like', "%{$search}%");
        }

        if ($request->boolean('hide_empty')) {
            $query->where('nqty', '>', 0);
        }
    }

    /**
     * @return array<int, int>
     */
    private function resolveMatchedCategoryIds(Request $request): array
    {
        if (!$request->filled('nid_category')) {
            return [];
        }

        $selectedCategory = MposGrpProduct::find($request->nid_category);
        if ($selectedCategory) {
            return MposGrpProduct::whereRaw('LOWER(cname) = ?', [strtolower(trim((string) $selectedCategory->cname))])
                ->pluck('nid')
                ->all();
        }

        return [(int) $request->nid_category];
    }

    public function import(Request $request)
    {
        $request->validate([
            'outlet_id' => 'required|exists:mpos_outlet,nid',
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $importer = new \App\Imports\ProductsImport($request->outlet_id);
            \Maatwebsite\Excel\Facades\Excel::import($importer, $request->file('file'));

            return redirect()->back()->with('import_results', $importer->results);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Terjadi kesalahan saat import: ' . $e->getMessage());
        }
    }
    public function apiIndex(Request $request)
    {
        $query = MposProduct::with(['category', 'comboItems.product'])
            ->where('cstatus', 'ACTIVE')
            ->where(function ($q) {
                $q->whereNull('dpublish_date')
                  ->orWhere('dpublish_date', '<=', now()->toDateString());
            });

        if (\App\Models\MposGrpProduct::hasShowPosColumn()) {
            $query->where(function ($q) {
                $q->whereDoesntHave('category')
                  ->orWhereHas('category', function ($cq) {
                      $cq->where('fshow_pos', 1);
                  });
            });
        }

        if ($request->filled('nid_outlet')) {
            $query->where('nid_outlet', $request->input('nid_outlet'));
        } elseif ($request->filled('outlet_id')) {
            $query->where('nid_outlet', $request->input('outlet_id'));
        }

        $customerId = $request->input('nid_customer') ?? $request->input('customer_id');
        $isReseller = false;
        $resellerTypeIds = [];

        if (!empty($customerId)) {
            $customer = \App\Models\MposCust::with('type')->find($customerId);
            if ($customer && $customer->type) {
                $typeName = strtoupper(trim((string) $customer->type->cname));
                if ($typeName === 'RESELLER') {
                    $isReseller = true;
                    $resellerTypeIds = MposCustType::whereRaw('UPPER(TRIM(cname)) = ?', ['RESELLER'])
                        ->pluck('nid')
                        ->toArray();
                    if ($customer->type->nid && !in_array($customer->type->nid, $resellerTypeIds)) {
                        $resellerTypeIds[] = $customer->type->nid;
                    }
                }
            }
        }

        if ($isReseller && !empty($resellerTypeIds)) {
            // Filter: Hanya sertakan produk yang memiliki harga reseller untuk tipe RESELLER ini
            $query->whereHas('productPrices', function ($q) use ($resellerTypeIds) {
                $q->whereIn('nid_cust_type', $resellerTypeIds)
                  ->where(function ($sq) {
                      $sq->where('nqty_start', '<=', 1)
                        ->orWhereNull('nqty_start');
                  });
            });

            $query->with(['productPrices' => function ($q) use ($resellerTypeIds) {
                $q->whereIn('nid_cust_type', $resellerTypeIds)
                  ->orderBy('nqty_start', 'asc');
            }]);
        }

        $products = $query->get();

        if ($isReseller && !empty($resellerTypeIds)) {
            // Override nprice dengan harga reseller dari mpos_product_price
            foreach ($products as $product) {
                $resellerPriceObj = $product->productPrices->first();
                if ($resellerPriceObj && $resellerPriceObj->nprice !== null) {
                    $product->nprice = (string) $resellerPriceObj->nprice;
                }
            }
        }

        $productIds = $products->pluck('nid')->all();
        $deliveryPricesByProduct = [];
        if (! empty($productIds)) {
            $deliveryRows = \App\Models\MposDeliveryD::query()
                ->join('mpos_delivery_s', 'mpos_delivery_s.nid', '=', 'mpos_delivery_d.nid_delivery_s')
                ->whereIn('mpos_delivery_d.nid_product', $productIds)
                ->where('mpos_delivery_d.bis_active', true)
                ->where('mpos_delivery_s.bis_active', true)
                ->get([
                    'mpos_delivery_d.nid_product',
                    'mpos_delivery_d.nprice',
                    'mpos_delivery_s.cplatform',
                ]);

            foreach ($deliveryRows as $row) {
                $pid = (int) $row->nid_product;
                $platform = strtoupper((string) $row->cplatform);
                $deliveryPricesByProduct[$pid][$platform] = (float) $row->nprice;
            }
        }

        foreach ($products as $product) {
            $map = $deliveryPricesByProduct[(int) $product->nid] ?? [];
            $product->setAttribute('delivery_prices', (object) $map);

            $comboItemsPayload = [];
            if ((bool) $product->fcombo) {
                foreach ($product->comboItems as $comboItem) {
                    $comboItemsPayload[] = [
                        'nid_product' => (int) $comboItem->nid_product,
                        'cname' => $comboItem->product?->cname ?? 'Produk',
                        'nqty' => (float) $comboItem->nqty,
                    ];
                }
            }
            $product->unsetRelation('comboItems');
            $product->setAttribute('combo_items', $comboItemsPayload);
        }

        return response()->json([
            'success' => true,
            'data' => $products
        ]);
    }

    public function index(Request $request)
    {
        $selectedOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet');
        $isCashierOnly = $this->isCashierOnlyUser();
        $isSuperAdmin = $this->isSuperAdminUser();
        $isOutletLocked = $this->isOutletLocked();
        $outlets = $this->getAvailableOutlets();
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        $query = MposProduct::with(['category', 'recipes.ingredient', 'outlet'])
            ->where('fcombo', 0);

        if (!empty($selectedOutletId)) {
            $query->where('nid_outlet', $selectedOutletId);
        } elseif (!$this->isSuperAdminUser()) {
            $query->whereIn('nid_outlet', $allowedOutletIds);
        }

        $this->applyProductFilters($query, $request);

        // Produk gabungan yang kembar antar outlet ditampilkan satu baris (outlet pasangan tampil sebagai badge).
        $this->hideDuplicateSharedProducts($query, $selectedOutletId, $allowedOutletIds);

        $products = $query->orderBy('cname')->orderBy('nid_outlet')->paginate(10)->withQueryString();

        $categoriesQuery = MposGrpProduct::whereIn('nid', function($q) use ($selectedOutletId, $allowedOutletIds) {
            $q->select(DB::raw('MIN(nid)'))
              ->from('mpos_grp_product')
              ->groupBy('cname');

            if (!empty($selectedOutletId)) {
                $q->where('nid_outlet', $selectedOutletId);
            } elseif (!$this->isSuperAdminUser()) {
                $q->whereIn('nid_outlet', $allowedOutletIds);
            }
        });

        if (!empty($selectedOutletId)) {
            $categoriesQuery->where('nid_outlet', $selectedOutletId);
        } elseif (!$this->isSuperAdminUser()) {
            $categoriesQuery->whereIn('nid_outlet', $allowedOutletIds);
        }

        $categories = $categoriesQuery->orderBy('cname')->get();

        $ingredientsQuery = MposIngredients::query();
        if (!$this->isSuperAdminUser()) {
            $ingredientsQuery->where(function ($iq) use ($allowedOutletIds) {
                $iq->whereIn('nid_outlet', $allowedOutletIds)
                   ->orWhereNull('nid_outlet');
            });
        }
        $ingredients = $ingredientsQuery->orderBy('cname')
            ->get(['nid', 'cname', 'nid_outlet', 'csatuan', 'nstock'])
            ->groupBy(fn ($item) => strtoupper(trim((string) $item->cname)))
            ->map(function ($group) use ($selectedOutletId) {
                if (!empty($selectedOutletId)) {
                    $matched = $group->firstWhere('nid_outlet', (int) $selectedOutletId);
                    if ($matched) {
                        return $matched;
                    }
                }
                return $group->sortByDesc('nstock')->first();
            })
            ->sortBy('cname', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $satuans = MposProduct::SATUAN_LIST;
        $sharedStockOutlets = $this->resolveSharedStockOutlets($products->getCollection());
        $duplicateOutlets = empty($selectedOutletId)
            ? $this->resolveDuplicateOutletNames($products->getCollection(), $allowedOutletIds)
            : [];

        return view('products.index', compact('products', 'categories', 'ingredients', 'outlets', 'selectedOutletId', 'isCashierOnly', 'isSuperAdmin', 'isOutletLocked', 'allowedOutletIds', 'satuans', 'sharedStockOutlets', 'duplicateOutlets'));
    }

    /**
     * Sembunyikan produk yang punya kembaran dengan nid lebih kecil di outlet lain
     * pada departemen yang sama (nama dan satuan sama), supaya tampil satu baris saja.
     * Tidak berlaku saat satu outlet dipilih karena kembarannya memang di luar cakupan.
     *
     * @param \Illuminate\Database\Eloquent\Builder<MposProduct> $query
     * @param array<int, int> $allowedOutletIds
     */
    private function hideDuplicateSharedProducts($query, mixed $selectedOutletId, array $allowedOutletIds): void
    {
        if (! empty($selectedOutletId)) {
            return;
        }

        $unitSql = MposProduct::hasSatuanColumn()
            ? "UPPER(COALESCE(NULLIF(TRIM(%s.csatuan), ''), 'PCS'))"
            : "'PCS'";
        $ownUnit = sprintf($unitSql, 'mpos_product');
        $twinUnit = sprintf($unitSql, 'twin');

        $scopeIds = $this->isSuperAdminUser() ? null : array_map('intval', $allowedOutletIds);

        $query->whereNotExists(function ($sub) use ($ownUnit, $twinUnit, $scopeIds) {
            $sub->select(DB::raw(1))
                ->from('mpos_product as twin')
                ->join('mpos_outlet as twin_outlet', 'twin_outlet.nid', '=', 'twin.nid_outlet')
                ->where('twin.fcombo', 0)
                ->whereRaw('twin_outlet.nid_dept = (SELECT own_outlet.nid_dept FROM mpos_outlet AS own_outlet WHERE own_outlet.nid = mpos_product.nid_outlet)')
                ->whereColumn('twin.nid_outlet', '!=', 'mpos_product.nid_outlet')
                ->whereColumn('twin.nid', '<', 'mpos_product.nid')
                ->whereRaw('UPPER(TRIM(twin.cname)) = UPPER(TRIM(mpos_product.cname))')
                ->whereRaw("{$twinUnit} = {$ownUnit}");

            if ($scopeIds !== null) {
                $sub->whereIn('twin.nid_outlet', $scopeIds);
            }
        });
    }
    /**
     * Nama outlet lain (departemen sama) yang punya produk kembar (nama dan satuan sama) untuk tiap produk di halaman.
     *
     * @param \Illuminate\Support\Collection<int, MposProduct> $products
     * @param array<int, int> $allowedOutletIds
     * @return array<int, array<int, string>> Map product nid => nama outlet kembaran
     */
    private function resolveDuplicateOutletNames($products, array $allowedOutletIds): array
    {
        if ($products->isEmpty()) {
            return [];
        }

        $deptByOutlet = MposOutlet::query()->whereNotNull('nid_dept')->pluck('nid_dept', 'nid');
        $pageDeptIds = $products->map(fn ($p) => $deptByOutlet[$p->nid_outlet] ?? null)->filter()->unique();
        if ($pageDeptIds->isEmpty()) {
            return [];
        }

        $deptOutletIds = $deptByOutlet->filter(fn ($deptId) => $pageDeptIds->contains($deptId))->keys();
        if (! $this->isSuperAdminUser()) {
            $deptOutletIds = $deptOutletIds->intersect($allowedOutletIds)->values();
        }

        $upperNames = $products->map(fn ($p) => mb_strtoupper(trim((string) $p->cname)))->unique()->values();
        $candidates = MposProduct::query()
            ->where('fcombo', 0)
            ->whereIn('nid_outlet', $deptOutletIds)
            ->whereRaw('UPPER(TRIM(cname)) IN (' . $upperNames->map(fn () => '?')->implode(',') . ')', $upperNames->all())
            ->get(MposProduct::hasSatuanColumn() ? ['nid', 'cname', 'csatuan', 'nid_outlet'] : ['nid', 'cname', 'nid_outlet']);

        $outletNames = MposOutlet::query()->whereIn('nid', $deptOutletIds)->pluck('cname', 'nid');
        $normalizeUnit = fn ($unit): string => mb_strtoupper(trim((string) ($unit ?: 'PCS')));

        $result = [];
        foreach ($products as $product) {
            $deptId = $deptByOutlet[$product->nid_outlet] ?? null;
            if (! $deptId) {
                continue;
            }

            $upperName = mb_strtoupper(trim((string) $product->cname));
            $twins = $candidates->filter(fn ($candidate) => (int) $candidate->nid_outlet !== (int) $product->nid_outlet
                && ($deptByOutlet[$candidate->nid_outlet] ?? null) === $deptId
                && mb_strtoupper(trim((string) $candidate->cname)) === $upperName
                && $normalizeUnit($candidate->csatuan ?? null) === $normalizeUnit($product->csatuan ?? null));

            if ($twins->isNotEmpty()) {
                $result[$product->nid] = $twins->pluck('nid_outlet')->unique()
                    ->map(fn ($id) => (string) ($outletNames[$id] ?? $id))->sort()->values()->all();
            }
        }

        return $result;
    }
    /**
     * Find, per product, the names of sibling outlets (same nid_dept) whose stock is merged with it.
     *
     * @param \Illuminate\Support\Collection<int, MposProduct> $products
     * @return array<int, array<int, string>> Map of product nid => sibling outlet names
     */
    private function resolveSharedStockOutlets($products): array
    {
        if ($products->isEmpty()) {
            return [];
        }

        $deptByOutlet = MposOutlet::query()
            ->whereNotNull('nid_dept')
            ->pluck('nid_dept', 'nid');

        $pageDeptIds = $products
            ->map(fn ($product) => $deptByOutlet[$product->nid_outlet] ?? null)
            ->filter()
            ->unique();

        if ($pageDeptIds->isEmpty()) {
            return [];
        }

        $deptOutletIds = $deptByOutlet->filter(fn ($deptId) => $pageDeptIds->contains($deptId))->keys();
        $upperNames = $products->map(fn ($product) => mb_strtoupper(trim((string) $product->cname)))->unique()->values();

        $candidates = MposProduct::query()
            ->sharingStock()
            ->whereIn('nid_outlet', $deptOutletIds)
            ->whereRaw('UPPER(TRIM(cname)) IN (' . $upperNames->map(fn () => '?')->implode(',') . ')', $upperNames->all())
            ->get(MposProduct::hasSatuanColumn() ? ['nid', 'cname', 'csatuan', 'nid_outlet'] : ['nid', 'cname', 'nid_outlet']);

        $outletNames = MposOutlet::query()->whereIn('nid', $deptOutletIds)->pluck('cname', 'nid');
        $normalizeUnit = fn ($unit): string => mb_strtoupper(trim((string) ($unit ?: 'PCS')));

        $result = [];
        foreach ($products as $product) {
            $deptId = $deptByOutlet[$product->nid_outlet] ?? null;
            if (! $deptId || ! $product->isSharingStock()) {
                continue;
            }

            $upperName = mb_strtoupper(trim((string) $product->cname));
            $siblings = $candidates->filter(fn ($candidate) => (int) $candidate->nid_outlet !== (int) $product->nid_outlet
                && ($deptByOutlet[$candidate->nid_outlet] ?? null) === $deptId
                && mb_strtoupper(trim((string) $candidate->cname)) === $upperName
                && $normalizeUnit($candidate->csatuan ?? null) === $normalizeUnit($product->csatuan ?? null));

            if ($siblings->isNotEmpty()) {
                $result[$product->nid] = $siblings->pluck('nid_outlet')->unique()->map(fn ($id) => (string) ($outletNames[$id] ?? $id))->values()->all();
            }
        }

        return $result;
    }

    public function show(Request $request, string $id)
    {
        $product = MposProduct::with(['category', 'outlet', 'productPrices.customerType', 'recipes.ingredient', 'recipes.legacyIngredient', 'updatedBy'])->findOrFail($id);
        $customerTypes = MposCustType::where('nid_outlet', $product->nid_outlet)->orderBy('cname')->get();

        $categories = \App\Models\MposGrpProduct::whereIn('nid', function($q) {
            $q->select(\Illuminate\Support\Facades\DB::raw('MIN(nid)'))
              ->from('mpos_grp_product')
              ->groupBy('cname');
        })->orderBy('cname')->get();

        $activeOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet') ?: $product->nid_outlet;
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        // Ambil bahan baku dari master mpos_product (kecuali produk yang sedang dibuka)
        $materialsQuery = MposProduct::where('cstatus', 'ACTIVE')
            ->where('nid', '!=', $product->nid);

        if (!empty($activeOutletId)) {
            $materialsQuery->where(function ($mq) use ($activeOutletId) {
                $mq->where('nid_outlet', $activeOutletId)
                   ->orWhereNull('nid_outlet');
            });
        } elseif (!$this->isSuperAdminUser()) {
            $materialsQuery->where(function ($mq) use ($allowedOutletIds) {
                $mq->whereIn('nid_outlet', $allowedOutletIds)
                   ->orWhereNull('nid_outlet');
            });
        }

        // Tampilkan produk yang merupakan Bahan Baku atau Setengah Jadi (jika ada kolomnya), atau semua produk jika belum diklasifikasi
        if (MposProduct::hasProductTypeColumn()) {
            $materialsQuery->where(function ($mq) {
                $mq->whereIn('cproduct_type', ['BAHAN_BAKU', 'SETENGAH_JADI'])
                   ->orWhereNull('cproduct_type');
            });
        }

        $rawMaterials = $materialsQuery
            ->orderBy('cname')
            ->get();

        // Kelompokkan berdasarkan nama bahan baku & utamakan stok dari outlet produk / outlet aktif
        $availableMaterials = $rawMaterials
            ->groupBy(fn ($item) => strtoupper(trim((string) $item->cname)))
            ->map(function ($group) use ($activeOutletId, $product) {
                return $group->firstWhere('nid_outlet', (int) $product->nid_outlet)
                    ?? $group->firstWhere('nid_outlet', (int) $activeOutletId)
                    ?? $group->sortByDesc('nqty')->first();
            })
            ->sortBy('cname', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $ingredients = $availableMaterials;
        $outlets = \App\Models\MposOutlet::orderBy('cname')->get();

        $existingRecipeData = $product->recipes->map(function ($r) {
            $ing = $r->ingredient ?: $r->legacyIngredient;
            return [
                'id' => (string) $r->nid,
                'nid' => $r->nid,
                'productId' => $r->nid_ingredient,
                'name' => strtoupper((string) ($ing?->cname ?? 'BAHAN BAKU')),
                'qty' => (float) ($r->nqty ?? 1),
                'unit' => $ing?->csatuan ?: 'PCS',
                'conversion' => 1,
            ];
        })->values()->all();

        $materialsJson = collect($availableMaterials ?? [])->map(function ($m) {
            return [
                'nid' => $m->nid,
                'cname' => $m->cname,
                'nstock' => (float) ($m->nqty ?? 0),
                'csatuan' => $m->csatuan ?: 'PCS',
            ];
        })->values()->all();

        $satuans = MposProduct::SATUAN_LIST;

        $movementStartDate = $this->sanitizeMovementDate($request->query('movement_start'), Carbon::now()->subDays(29)->toDateString());
        $movementEndDate = $this->sanitizeMovementDate($request->query('movement_end'), Carbon::now()->toDateString());
        if ($movementStartDate > $movementEndDate) {
            [$movementStartDate, $movementEndDate] = [$movementEndDate, $movementStartDate];
        }
        $stockMovements = $this->buildStockMovements($product, $movementStartDate, $movementEndDate);

        return view('products.show', compact('product', 'customerTypes', 'categories', 'ingredients', 'availableMaterials', 'outlets', 'existingRecipeData', 'materialsJson', 'satuans', 'stockMovements', 'movementStartDate', 'movementEndDate'));
    }

    private function sanitizeMovementDate(?string $value, string $fallback): string
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', $value)->toDateString() : $fallback;
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Daftar pergerakan stok produk (tanggal, tipe, qty bertanda).
     * Mutasi stok per dokumen; penjualan dan retur dijumlahkan per hari.
     * Jika stok digabung antar outlet, produk yang sama di departemen yang sama ikut dihitung.
     *
     * @return \Illuminate\Support\Collection<int, array{date: string, type: string, qty: float}>
     */
    private function buildStockMovements(MposProduct $product, string $startDate, string $endDate): \Illuminate\Support\Collection
    {
        $productIds = [(int) $product->nid];
        $deptId = MposOutlet::where('nid', $product->nid_outlet)->value('nid_dept');
        if ($deptId && $product->isSharingStock()) {
            $outletIds = MposOutlet::where('nid_dept', $deptId)->pluck('nid');
            $productIds = MposProduct::whereIn('nid_outlet', $outletIds)
                ->whereRaw('UPPER(TRIM(cname)) = ?', [mb_strtoupper(trim((string) $product->cname))])
                ->pluck('nid')
                ->map(fn ($id): int => (int) $id)
                ->all();
        }

        $startDateTime = $startDate . ' 00:00:00';
        $endDateTime = $endDate . ' 23:59:59';
        $rows = collect();

        $mutations = DB::table('mpos_stock_mutations')
            ->whereIn('nid_product', $productIds)
            ->where('cstatus', \App\Models\MposStockMutation::STATUS_POSTED)
            ->whereBetween('dmutation', [$startDateTime, $endDateTime])
            ->selectRaw('DATE(dmutation) as day, cno_ref, ctype, creason, SUM(nqty) as total_qty')
            ->groupBy('day', 'cno_ref', 'ctype', 'creason')
            ->get();
        foreach ($mutations as $row) {
            $label = $row->ctype === 'IN' ? 'Stok Masuk' : 'Stok Keluar';
            $reason = trim((string) $row->creason);
            $rows->push([
                'date' => $row->day,
                'type' => $label . ($reason !== '' ? ' - ' . $reason : '') . ' #' . trim((string) $row->cno_ref),
                'qty' => ($row->ctype === 'IN' ? 1 : -1) * (float) $row->total_qty,
            ]);
        }

        $trackSelf = $product->category && isset($product->category->ftrack_stock)
            ? (bool) $product->category->ftrack_stock
            : true;
        $outletScope = MposProduct::whereIn('nid', $productIds)->pluck('nid_outlet')->unique()->values()->all();

        $fetchSales = function (array $ids) use ($outletScope, $startDateTime, $endDateTime): \Illuminate\Support\Collection {
            $result = collect();
            foreach ([['mpos_sales_h', 'mpos_sales_d'], ['mpos_sls_h', 'mpos_sls_d']] as [$header, $detail]) {
                $result = $result->concat(
                    DB::table($detail)
                        ->join($header, "{$detail}.nid_transaction", '=', "{$header}.nid")
                        ->whereIn("{$detail}.nid_product", $ids)
                        ->whereIn("{$header}.nid_outlet", $outletScope)
                        ->whereBetween("{$header}.dtransaction", [$startDateTime, $endDateTime])
                        ->where(function ($q) use ($header) {
                            $q->whereIn("{$header}.cstatus", [\App\Models\MposSalesH::STATUS_PAID, \App\Models\MposSalesH::STATUS_COMPLETED])
                                ->orWhere(function ($sub) use ($header) {
                                    $sub->whereNotIn("{$header}.cstatus", [
                                        \App\Models\MposSalesH::STATUS_CANCELLED,
                                        \App\Models\MposSalesH::STATUS_DRAFT,
                                        \App\Models\MposSalesH::STATUS_VOID,
                                        \App\Models\MposSalesH::STATUS_REFUND,
                                    ])->whereNotNull("{$header}.nid_payment");
                                });
                        })
                        ->selectRaw("DATE({$header}.dtransaction) as day, {$detail}.nid_product,
                            SUM(GREATEST(0, {$detail}.nqty - {$detail}.nqty_void - {$detail}.nqty_refund)) as total_sales,
                            SUM(GREATEST(0, {$detail}.nqty_refund)) as total_refund")
                        ->groupBy('day', "{$detail}.nid_product")
                        ->get()
                );
            }

            return $result;
        };

        if ($trackSelf) {
            foreach ($fetchSales($productIds)->groupBy('day') as $day => $dayRows) {
                $sold = (float) $dayRows->sum('total_sales');
                $refunded = (float) $dayRows->sum('total_refund');
                if ($sold > 0) {
                    $rows->push(['date' => $day, 'type' => 'Penjualan', 'qty' => -$sold]);
                }
                if ($refunded > 0) {
                    $rows->push(['date' => $day, 'type' => 'Retur Penjualan', 'qty' => $refunded]);
                }
            }
        }

        // Produk menu yang tidak melacak stok mengurangi stok bahan lewat resep.
        $sameNameIds = MposProduct::whereRaw('UPPER(TRIM(cname)) = ?', [mb_strtoupper(trim((string) $product->cname))])->pluck('nid');
        $recipes = MposRecipe::with('product.category')
            ->whereIn('nid_ingredient', $sameNameIds)
            ->get()
            ->filter(function ($recipe): bool {
                $parent = $recipe->product;
                if (!$parent) {
                    return false;
                }
                $parentTracks = $parent->category && isset($parent->category->ftrack_stock)
                    ? (bool) $parent->category->ftrack_stock
                    : true;

                return !$parentTracks;
            })
            ->groupBy('nid_product');

        if ($recipes->isNotEmpty()) {
            $recipeQtyByParent = $recipes->map(fn ($group): float => (float) $group->sum('nqty'));
            $parentNames = $recipes->map(fn ($group): string => (string) $group->first()->product->cname);

            $usedByDayAndName = [];
            $returnedByDayAndName = [];
            foreach ($fetchSales($recipes->keys()->map(fn ($id): int => (int) $id)->all()) as $row) {
                $perUnit = $recipeQtyByParent->get($row->nid_product, 0.0);
                $name = mb_strtoupper(trim($parentNames->get($row->nid_product, 'Resep')));
                $key = $row->day . '|' . $name;
                $usedByDayAndName[$key] = ($usedByDayAndName[$key] ?? 0.0) + (float) $row->total_sales * $perUnit;
                $returnedByDayAndName[$key] = ($returnedByDayAndName[$key] ?? 0.0) + (float) $row->total_refund * $perUnit;
            }
            foreach ($usedByDayAndName as $key => $used) {
                [$day, $name] = explode('|', $key, 2);
                if ($used > 0) {
                    $rows->push(['date' => $day, 'type' => 'Pemakaian Resep - ' . $name, 'qty' => -$used]);
                }
                if (($returnedByDayAndName[$key] ?? 0.0) > 0) {
                    $rows->push(['date' => $day, 'type' => 'Retur Resep - ' . $name, 'qty' => $returnedByDayAndName[$key]]);
                }
            }
        }

        return $rows->sortByDesc('date')->values();
    }

    public function store(Request $request)
    {
        $messages = [
            'nid_ingredient.required_with' => 'Anda mengaktifkan fitur Resep, mohon tambahkan minimal 1 Bahan Baku.',
            'nqty.required_with' => 'Kuantitas bahan baku harus diisi.',
            'nid_ingredient.*.exists' => 'Bahan baku yang dipilih tidak valid.',
            'nqty.*.numeric' => 'Kuantitas harus berupa angka.',
        ];

        if (!$request->has('has_recipe')) {
            $request->request->remove('nid_ingredient');
            $request->request->remove('nqty');
        }

        $request->validate([
            'cname' => 'required|string|max:255',
            'cproduct_type' => 'nullable|string|in:PRODUK,SETENGAH_JADI,BAHAN_BAKU',
            'csatuan' => 'nullable|string|max:50',
            'csatuan_konversi' => 'nullable|string|max:50',
            'nkonversi_qty' => 'nullable|numeric|min:0.01',
            'ftrack_stock' => 'nullable|boolean',
            'fshare_stock' => 'nullable|boolean',
            'nid_category' => 'required|exists:mpos_grp_product,nid',
            'nprice' => 'required|numeric|min:0',
            'nprice_online' => 'nullable|numeric|min:0',
            'nprice_buy' => 'nullable|numeric|min:0',
            'nloyalty_point' => 'nullable|numeric|min:0|max:999999',
            'cstatus' => 'required|string',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'outlet_ids' => 'required|array|min:1',
            'outlet_ids.*' => 'exists:mpos_outlet,nid',
            'stock_qty' => 'nullable|integer|min:0',
            'has_recipe' => 'nullable',
            'nid_ingredient' => 'required_with:has_recipe|array',
            'nid_ingredient.*' => 'required_with:has_recipe|exists:mpos_ingredients,nid',
            'nqty' => 'required_with:has_recipe|array',
            'nqty.*' => 'required_with:has_recipe|numeric|min:0.01',
        ], $messages);

        $data = $request->except(['photo', 'has_recipe', 'nid_ingredient', 'nqty', 'modal_id', 'outlet_ids', 'stock_qty', 'fshow_pos', 'csatuan', 'csatuan_konversi', 'nkonversi_qty', 'ftrack_stock', 'fshare_stock', 'sync_recipe']);
        if (MposProduct::hasProductTypeColumn()) {
            $data['cproduct_type'] = $request->input('cproduct_type', 'PRODUK');
        } else {
            unset($data['cproduct_type']);
        }
        if (MposProduct::hasSatuanColumn()) {
            $data['csatuan'] = $request->input('csatuan', 'PCS') ?: 'PCS';
        } else {
            unset($data['csatuan']);
        }
        $konvSatuan = trim((string) $request->input('csatuan_konversi', ''));
        $konvQty = $request->input('nkonversi_qty');
        if ($konvSatuan !== '' && is_numeric($konvQty) && (float) $konvQty > 0) {
            $data['csatuan_konversi'] = strtoupper($konvSatuan);
            $data['nkonversi_qty'] = (float) $konvQty;
        } else {
            $data['csatuan_konversi'] = null;
            $data['nkonversi_qty'] = null;
        }
        $data['ftrack_stock'] = $request->has('ftrack_stock') ? 1 : 0;
        if (MposProduct::hasShareStockColumn()) {
            $data['fshare_stock'] = $request->has('fshare_stock') ? (int) $request->boolean('fshare_stock') : 1;
        }
        $data['fcombo'] = $request->has('fcombo') ? 1 : 0;
        $data['nprice_online'] = $request->input('nprice_online') ?: 0.00;
        $data['nprice_buy'] = $request->input('nprice_buy') ?: 0.00;
        $data['nloyalty_point'] = $request->input('nloyalty_point') ?: 0;
        $data['nqty'] = $request->input('stock_qty') ?: 0;
        $data['dcreated'] = Carbon::now();
        $data['updated_by'] = Auth::id() ?? 1;
        $data['updated_at'] = Carbon::now();

        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $filename = time() . '_' . $file->getClientOriginalName();
            $file->move(public_path('uploads/product'), $filename);
            $data['cphotos'] = 'uploads/product/' . $filename;
        }

        DB::beginTransaction();
        try {
            $ingredients = $request->nid_ingredient ?? [];
            $qtys = $request->nqty ?? [];

            if ($request->has('has_recipe') && count($ingredients) !== count(array_unique($ingredients))) {
                DB::rollBack();
                return back()->with('error', 'Terdapat bahan baku yang duplikat untuk resep ini.')->withInput();
            }

            foreach ($request->outlet_ids as $outletId) {
                // Cek duplicate (izinkan nama sama jika satuannya berbeda)
                $existsQuery = MposProduct::where('cname', $data['cname'])
                    ->where('nid_outlet', $outletId);
                if (MposProduct::hasSatuanColumn() && isset($data['csatuan'])) {
                    $existsQuery->whereRaw("UPPER(COALESCE(csatuan, 'PCS')) = ?", [strtoupper((string) $data['csatuan'])]);
                }
                $exists = $existsQuery->exists();

                if (!$exists) {
                    $productData = $data;
                    $productData['nid_outlet'] = $outletId;
                    $product = MposProduct::create($productData);

                    if ($request->has('has_recipe')) {
                        foreach ($ingredients as $index => $ingredientId) {
                            $srcIng = MposIngredients::find($ingredientId);
                            $targetIngId = $ingredientId;
                            if ($srcIng) {
                                $matchedIng = MposIngredients::where('nid_outlet', $outletId)
                                    ->whereRaw('LOWER(cname) = ?', [strtolower(trim((string) $srcIng->cname))])
                                    ->first();
                                if (!$matchedIng) {
                                    $ingPayload = [
                                        'cname' => $srcIng->cname,
                                        'nid_outlet' => $outletId,
                                        'csatuan' => $srcIng->csatuan ?: 'PCS',
                                        'nstock' => 0,
                                    ];
                                    if (MposIngredients::hasPriceColumn()) {
                                        $ingPayload['nprice'] = (float) ($srcIng->nprice ?? 0);
                                    }
                                    $matchedIng = MposIngredients::create($ingPayload);
                                }
                                $targetIngId = $matchedIng->nid;
                            }

                            MposRecipe::create([
                                'nid_product' => $product->nid,
                                'nid_ingredient' => $targetIngId,
                                'nqty' => $qtys[$index],
                            ]);
                        }
                    }
                }
            }

            DB::commit();
            return redirect()->back()
                ->with('success', 'Produk berhasil ditambahkan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage())->withInput();
        }
    }

    public function update(Request $request, string $id)
    {
        $messages = [
            'nid_ingredient.required_with' => 'Anda mengaktifkan fitur Resep, mohon tambahkan minimal 1 Bahan Baku.',
            'nqty.required_with' => 'Kuantitas bahan baku harus diisi.',
            'nid_ingredient.*.exists' => 'Bahan baku yang dipilih tidak valid.',
            'nqty.*.numeric' => 'Kuantitas harus berupa angka.',
        ];

        if (!$request->has('has_recipe')) {
            $request->request->remove('nid_ingredient');
            $request->request->remove('nqty');
        }

        $request->validate([
            'cname' => 'required|string|max:255',
            'cproduct_type' => 'nullable|string|in:PRODUK,SETENGAH_JADI,BAHAN_BAKU',
            'csatuan' => 'nullable|string|max:50',
            'csatuan_konversi' => 'nullable|string|max:50',
            'nkonversi_qty' => 'nullable|numeric|min:0.01',
            'ftrack_stock' => 'nullable|boolean',
            'fshare_stock' => 'nullable|boolean',
            'nid_category' => 'required|exists:mpos_grp_product,nid',
            'nprice' => 'required|numeric|min:0',
            'nprice_online' => 'nullable|numeric|min:0',
            'nprice_buy' => 'nullable|numeric|min:0',
            'nloyalty_point' => 'nullable|numeric|min:0|max:999999',
            'cstatus' => 'required|string',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'outlet_ids' => 'required|array|min:1',
            'outlet_ids.*' => 'exists:mpos_outlet,nid',
            'stock_qty' => 'nullable|integer|min:0',
            'has_recipe' => 'nullable',
            'nid_ingredient' => 'required_with:has_recipe|array',
            'nid_ingredient.*' => 'required_with:has_recipe|exists:mpos_ingredients,nid',
            'nqty' => 'required_with:has_recipe|array',
            'nqty.*' => 'required_with:has_recipe|numeric|min:0.01',
        ], $messages);

        $product = MposProduct::with('recipes')->findOrFail($id);
        $shouldSyncRecipe = $request->boolean('sync_recipe');
        $data = $request->except(['photo', 'has_recipe', 'nid_ingredient', 'nqty', 'modal_id', 'outlet_ids', 'stock_qty', 'fshow_pos', 'csatuan', 'csatuan_konversi', 'nkonversi_qty', 'ftrack_stock', 'fshare_stock', 'sync_recipe']);
        if (MposProduct::hasProductTypeColumn()) {
            if ($request->has('cproduct_type')) {
                $data['cproduct_type'] = $request->input('cproduct_type', 'PRODUK');
            }
        } else {
            unset($data['cproduct_type']);
        }
        if (MposProduct::hasSatuanColumn()) {
            if ($request->has('csatuan')) {
                $data['csatuan'] = $request->input('csatuan', 'PCS') ?: 'PCS';
            }
        } else {
            unset($data['csatuan']);
        }
        if ($request->has('csatuan_konversi') || $request->has('nkonversi_qty')) {
            $konvSatuan = trim((string) $request->input('csatuan_konversi', ''));
            $konvQty = $request->input('nkonversi_qty');
            if ($konvSatuan !== '' && is_numeric($konvQty) && (float) $konvQty > 0) {
                $data['csatuan_konversi'] = strtoupper($konvSatuan);
                $data['nkonversi_qty'] = (float) $konvQty;
            } else {
                $data['csatuan_konversi'] = null;
                $data['nkonversi_qty'] = null;
            }
        }
        $data['ftrack_stock'] = $request->has('ftrack_stock') ? 1 : 0;
        if (MposProduct::hasShareStockColumn() && $request->has('fshare_stock')) {
            $data['fshare_stock'] = (int) $request->boolean('fshare_stock');
        }
        $data['fcombo'] = $request->has('fcombo') ? 1 : 0;
        $data['nprice_online'] = $request->input('nprice_online') ?: 0.00;
        if ($request->has('nloyalty_point')) {
            $data['nloyalty_point'] = $request->input('nloyalty_point') ?: 0;
        }
        if ($request->has('nprice_buy')) {
            $data['nprice_buy'] = $request->input('nprice_buy') ?: 0.00;
        }
        if ($request->has('stock_qty')) {
            $data['nqty'] = $request->input('stock_qty') ?: 0;
        }
        $data['updated_by'] = Auth::id() ?? 1;
        $data['updated_at'] = Carbon::now();

        if ($request->hasFile('photo')) {
            // Check if other products use this photo before unlink
            if ($product->cphotos && file_exists(public_path($product->cphotos))) {
                $usageCount = MposProduct::where('cphotos', $product->cphotos)->where('nid', '!=', $product->nid)->count();
                if ($usageCount === 0) {
                    unlink(public_path($product->cphotos));
                }
            }
            $file = $request->file('photo');
            $filename = time() . '_' . $file->getClientOriginalName();
            $file->move(public_path('uploads/product'), $filename);
            $data['cphotos'] = 'uploads/product/' . $filename;
        } else {
            $data['cphotos'] = $product->cphotos; // Keep for duplication
        }

        $originalCname = $product->cname;

        DB::beginTransaction();
        try {
            // Update current product
            $oldBuyPrice = (float) ($product->nprice_buy ?: 0);
            $product->update($data);
            ProductCostService::logPriceChange('product_update', (int) $product->nid, $oldBuyPrice, (float) ($product->nprice_buy ?: 0), [
                'nid_outlet' => (int) $product->nid_outlet,
            ]);

            $ingredients = $request->nid_ingredient ?? [];
            $qtys = $request->nqty ?? [];

            if ($shouldSyncRecipe) {
                if ($request->has('has_recipe') && count($ingredients) !== count(array_unique($ingredients))) {
                    DB::rollBack();
                    return back()->with('error', 'Terdapat bahan baku yang duplikat untuk resep ini.')->withInput();
                }

                // Hapus resep lama untuk product current jika disinkronkan dari modal Edit Produk
                MposRecipe::where('nid_product', $id)->delete();

                if ($request->has('has_recipe')) {
                    foreach ($ingredients as $index => $ingredientId) {
                        MposRecipe::create([
                            'nid_product' => $product->nid,
                            'nid_ingredient' => $ingredientId,
                            'nqty' => $qtys[$index],
                        ]);
                    }
                }
            }

            $currentRecipes = MposRecipe::with('ingredient')->where('nid_product', $product->nid)->get();

            // Loop untuk memproses produk di outlet tambahan / outlet yang dicentang
            foreach ($request->outlet_ids as $outletId) {
                // Skip outlet dari produk yang sedang diedit agar tidak ter-update ulang / duplikat
                if ($product->nid_outlet == $outletId) {
                    continue;
                }

                // Cek apakah produk ini (berdasarkan nama asli) sudah ada di target outlet
                $existingProduct = MposProduct::where('cname', $originalCname)
                            ->where('nid_outlet', $outletId)
                            ->first();

                if ($existingProduct) {
                    // Jika sudah ada, UPDATE data produk tersebut dengan data yang baru
                    // Harga beli (rata-rata tertimbang) bersifat per outlet, jangan ditimpa dari outlet lain.
                    $existingProduct->update(\Illuminate\Support\Arr::except($data, ['nprice_buy']));

                    if ($shouldSyncRecipe) {
                        MposRecipe::where('nid_product', $existingProduct->nid)->delete();

                        if ($request->has('has_recipe')) {
                            foreach ($ingredients as $index => $ingredientId) {
                                $srcIng = MposIngredients::find($ingredientId);
                                $targetIngId = $ingredientId;
                                if ($srcIng) {
                                    $matchedIng = MposIngredients::where('nid_outlet', $outletId)
                                        ->whereRaw('LOWER(cname) = ?', [strtolower(trim((string) $srcIng->cname))])
                                        ->first();
                                    if (!$matchedIng) {
                                        $matchedIng = MposIngredients::create([
                                            'cname' => $srcIng->cname,
                                            'nid_outlet' => $outletId,
                                            'csatuan' => $srcIng->csatuan ?: 'PCS',
                                            'nstock' => 0,
                                        ]);
                                    }
                                    $targetIngId = $matchedIng->nid;
                                }

                                MposRecipe::create([
                                    'nid_product' => $existingProduct->nid,
                                    'nid_ingredient' => $targetIngId,
                                    'nqty' => $qtys[$index],
                                ]);
                            }
                        }
                    }
                } else {
                    // Jika belum ada, berarti user benar-benar menambahkan outlet baru untuk produk ini
                    // Cek duplicate nama baru di target outlet
                    $exists = MposProduct::where('cname', $data['cname'])
                                ->where('nid_outlet', $outletId)
                                ->exists();

                    if (!$exists) {
                        $newProductData = $data;
                        $newProductData['nid_outlet'] = $outletId;
                        $newProductData['dcreated'] = Carbon::now();

                        $newProduct = MposProduct::create($newProductData);

                        // Duplicate resep untuk produk baru dengan bahan baku di outlet tujuan
                        foreach ($currentRecipes as $rec) {
                            $targetIngId = $rec->nid_ingredient;
                            if ($rec->ingredient) {
                                $matchedIng = MposIngredients::where('nid_outlet', $outletId)
                                    ->whereRaw('LOWER(cname) = ?', [strtolower(trim((string) $rec->ingredient->cname))])
                                    ->first();
                                if (!$matchedIng) {
                                    $ingPayload = [
                                        'cname' => $rec->ingredient->cname,
                                        'nid_outlet' => $outletId,
                                        'csatuan' => $rec->ingredient->csatuan ?: 'PCS',
                                        'nstock' => 0,
                                    ];
                                    if (MposIngredients::hasPriceColumn()) {
                                        $ingPayload['nprice'] = (float) ($rec->ingredient->nprice ?? 0);
                                    }
                                    $matchedIng = MposIngredients::create($ingPayload);
                                }
                                $targetIngId = $matchedIng->nid;
                            }

                            MposRecipe::create([
                                'nid_product' => $newProduct->nid,
                                'nid_ingredient' => $targetIngId,
                                'nqty' => $rec->nqty,
                            ]);
                        }
                    }
                }
            }

            // Hapus produk di outlet yang tidak dicentang (unchecked)
            $unselectedOutlets = MposProduct::where('cname', $originalCname)
                ->whereNotIn('nid_outlet', $request->outlet_ids)
                ->get();

            foreach ($unselectedOutlets as $unselected) {
                // Hapus resep
                MposRecipe::where('nid_product', $unselected->nid)->delete();
                // Hapus produk
                $unselected->delete();
            }

            DB::commit();
            return redirect()->back()
                ->with('success', 'Produk berhasil diperbarui.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage())->withInput();
        }
    }

    public function destroy(string $id)
    {
        DB::beginTransaction();
        try {
            $product = MposProduct::findOrFail($id);

            if ($product->cphotos && file_exists(public_path($product->cphotos))) {
                // Check if other products use this photo before unlink
                $usageCount = MposProduct::where('cphotos', $product->cphotos)->where('nid', '!=', $product->nid)->count();
                if ($usageCount === 0) {
                    unlink(public_path($product->cphotos));
                }
            }

            MposRecipe::where('nid_product', $id)->delete();
            $product->delete();

            DB::commit();
            return redirect()->back()
                ->with('success', 'Produk berhasil dihapus.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }
}
