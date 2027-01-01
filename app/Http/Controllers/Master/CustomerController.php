<?php

namespace App\Http\Controllers\Master;

use App\Exports\CustomersExport;
use App\Http\Controllers\Controller;
use App\Models\MposCust;
use App\Models\MposCustType;
use App\Models\MposOutlet;
use App\Models\MposSalesH;
use App\Services\LoyaltyPointService;
use App\Traits\ResolvesOutletScope;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\CustomersImport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerController extends Controller
{
    use ResolvesOutletScope;

    // ==========================================
    // API METHODS
    // ==========================================

    public function apiIndex(Request $request)
    {
        $query = MposCust::with('type');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('cname', 'like', "%{$search}%")
                    ->orWhere('cphone', 'like', "%{$search}%")
                    ->orWhere('cmembership_no', 'like', "%{$search}%");
            });
        }
        
        if ($request->has('nid_outlet') && $request->nid_outlet != '') {
            $query->visibleInOutlets([(int) $request->nid_outlet]);
        }

        $customers = $query->orderBy('cname', 'asc')->get();

        return response()->json([
            'success' => true,
            'data' => $customers
        ], 200);
    }

    public function apiShow(string $id)
    {
        $customer = MposCust::with('type')->find($id);

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Customer tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $customer
        ], 200);
    }

    public function apiStore(Request $request)
    {
        $this->sanitizeApiCustomerInput($request);

        $validator = Validator::make($request->all(), [
            'nid_type' => 'nullable|exists:mpos_cust_type,nid',
            'factive' => 'nullable|boolean',
            'cname' => 'required|string|max:255',
            'cgender' => 'nullable|in:MALE,FEMALE',
            'cmembership_no' => 'nullable|string|max:100',
            'cphone' => 'nullable|string|max:20',
            'dbirth' => 'nullable|date',
            'cnotes' => 'nullable|string|max:500',
            'cemail' => 'nullable|email|max:255',
            'caddress' => 'nullable|string|max:500',
            'cpostal_code' => 'nullable|string|max:10',
            'ccountry' => 'nullable|string|max:100',
            'cprovince' => 'nullable|string|max:100',
            'ccity' => 'nullable|string|max:100',
            'cdistrict' => 'nullable|string|max:100',
            'nid_outlet' => 'nullable|exists:mpos_outlet,nid',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();

        if (empty($data['nid_type'])) {
            $guestType = MposCustType::where('cname', 'Guest')->first();
            if ($guestType) {
                $data['nid_type'] = $guestType->nid;
            }
        }

        $outletId = !empty($data['nid_outlet']) ? (int) $data['nid_outlet'] : null;

        // Nomor HP yang sudah terdaftar di bisnis outlet ini dipakai ulang agar tidak terbentuk duplikat.
        // Respons tetap sukses karena app kasir menganggap error sebagai kegagalan membuat pelanggan.
        $existingCustomer = $outletId !== null
            ? MposCust::findByPhoneInOutlets($data['cphone'] ?? null, [$outletId])
            : null;

        if ($existingCustomer) {
            return response()->json([
                'success' => true,
                'message' => 'Nomor HP sudah terdaftar, data pelanggan yang ada dipakai',
                'data' => $existingCustomer->load('type')
            ], 200);
        }

        $customer = MposCust::create($data);

        if ($outletId !== null) {
            $customer->businesses()->syncWithoutDetaching($this->resolveBusinessIds([$outletId]));
        }

        return response()->json([
            'success' => true,
            'message' => 'Customer berhasil ditambahkan',
            // refresh() mengambil nilai bawaan database, termasuk dcreated.
            'data' => $customer->refresh()->load('type')
        ], 201);
    }

    public function apiUpdate(Request $request, string $id)
    {
        $customer = MposCust::find($id);

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Customer tidak ditemukan'
            ], 404);
        }

        $this->sanitizeApiCustomerInput($request);

        $validator = Validator::make($request->all(), [
            'nid_type' => 'nullable|exists:mpos_cust_type,nid',
            'cname' => 'required|string|max:255',
            'cgender' => 'nullable|in:MALE,FEMALE',
            'cmembership_no' => 'nullable|string|max:100',
            'cphone' => 'nullable|string|max:20',
            'dbirth' => 'nullable|date',
            'cnotes' => 'nullable|string|max:500',
            'cemail' => 'nullable|email|max:255',
            'caddress' => 'nullable|string|max:500',
            'cpostal_code' => 'nullable|string|max:10',
            'ccountry' => 'nullable|string|max:100',
            'cprovince' => 'nullable|string|max:100',
            'ccity' => 'nullable|string|max:100',
            'cdistrict' => 'nullable|string|max:100',
            'nid_outlet' => 'nullable|exists:mpos_outlet,nid',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();

        if (empty($data['nid_type'])) {
            $guestType = MposCustType::where('cname', 'Guest')->first();
            if ($guestType) {
                $data['nid_type'] = $guestType->nid;
            }
        }

        $customer->update($data);

        if (!empty($data['nid_outlet'])) {
            $customer->businesses()->syncWithoutDetaching($this->resolveBusinessIds([(int) $data['nid_outlet']]));
        }

        return response()->json([
            'success' => true,
            'message' => 'Customer berhasil diperbarui',
            'data' => $customer->load('type')
        ], 200);
    }

    public function apiDestroy(string $id)
    {
        $customer = MposCust::find($id);

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Customer tidak ditemukan'
            ], 404);
        }

        if ($customer->sales()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Customer tidak dapat dihapus karena sudah memiliki riwayat transaksi.'
            ], 422);
        }

        $customer->delete();

        return response()->json([
            'success' => true,
            'message' => 'Customer berhasil dihapus'
        ], 200);
    }

    public function apiTypes(Request $request)
    {
        $query = MposCustType::orderBy('nid', 'asc');

        if ($request->has('nid_outlet') && $request->nid_outlet != '') {
            $query->where('nid_outlet', $request->nid_outlet);
        }

        $types = $query->get();

        return response()->json([
            'success' => true,
            'data' => $types
        ], 200);
    }

    // ==========================================
    // WEB METHODS (Existing)
    // ==========================================

    public function index(Request $request)
    {
        $selectedOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet');
        $isCashierOnly = $this->isCashierOnlyUser();
        $isSuperAdmin = $this->isSuperAdminUser();
        $isOutletLocked = $this->isOutletLocked();
        $outlets = $this->getAvailableOutlets();
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        $customerTypes = MposCustType::whereIn('nid', function($q) {
            $q->select(DB::raw('MIN(nid)'))
              ->from('mpos_cust_type')
              ->groupBy('cname');
        })->orderBy('cname')->get();
        
        $uniqueCustomerIds = $this->resolveUniqueCustomerIds($request, $selectedOutletId, $allowedOutletIds);

        $customers = MposCust::with(['type', 'outlet'])
                             ->withMax('sales', 'dtransaction')
                             ->withCount(['sales' => function ($q) {
                                 $q->whereNotIn('cstatus', ['CANCELLED', 'DRAFT', 'VOID', 'REFUND']);
                             }])
                             ->whereIn('nid', $uniqueCustomerIds)
                             ->orderBy('cname')
                             ->paginate(10)
                             ->withQueryString();

        $loyaltyBalances = app(LoyaltyPointService::class)->balancesForCustomers(collect($customers->items()));

        return view('customers.index', compact('customers', 'loyaltyBalances', 'customerTypes', 'outlets', 'selectedOutletId', 'isCashierOnly', 'isSuperAdmin', 'isOutletLocked', 'allowedOutletIds'));
    }

    /**
     * Display customer detail with transaction summary, profile info, and order history.
     */
    public function show(Request $request, string $id)
    {
        $selectedOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet');
        $isSuperAdmin = $this->isSuperAdminUser();
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        $customer = MposCust::with(['type', 'outlet'])->findOrFail($id);

        if (
            !$isSuperAdmin
            && !empty($allowedOutletIds)
            && $customer->nid_outlet
            && !MposCust::whereKey($customer->nid)->visibleInOutlets($allowedOutletIds)->exists()
        ) {
            abort(403, 'Anda tidak memiliki akses ke data pelanggan ini.');
        }

        $relatedCustomersQuery = MposCust::with('outlet')
            ->where('cname', $customer->cname)
            ->where(function ($q) use ($customer) {
                if ($customer->cphone === null || $customer->cphone === '') {
                    $q->whereNull('cphone')->orWhere('cphone', '');
                } else {
                    $q->where('cphone', $customer->cphone);
                }
            });

        if (!empty($selectedOutletId)) {
            $relatedCustomersQuery->visibleInOutlets([(int) $selectedOutletId]);
        } elseif (!$isSuperAdmin && !empty($allowedOutletIds)) {
            $relatedCustomersQuery->visibleInOutlets($allowedOutletIds);
        }

        $relatedCustomers = $relatedCustomersQuery->get();

        $customerOutletsQuery = MposOutlet::whereIn('nid', $customer->sharedOutletIds());
        if (!$isSuperAdmin && !empty($allowedOutletIds)) {
            $customerOutletsQuery->whereIn('nid', $allowedOutletIds);
        }
        $customerOutlets = $customerOutletsQuery->orderBy('cname')->get();
        $customerIds = $relatedCustomers->pluck('nid')->push($customer->nid)->unique()->values();

        $selectedColumns = [
            'nid',
            'cnotransaction',
            'dtransaction',
            'nid_customer',
            'nid_outlet',
            'ngrandtotal',
            'npaid',
            'nremaining_amount',
            'cstatus',
        ];

        $onlineSalesQuery = DB::table('mpos_sales_h')
            ->select($selectedColumns)
            ->whereIn('nid_customer', $customerIds);

        $offlineSalesQuery = DB::table('mpos_sls_h')
            ->select($selectedColumns)
            ->whereIn('nid_customer', $customerIds);

        if (!empty($selectedOutletId)) {
            $onlineSalesQuery->where('nid_outlet', $selectedOutletId);
            $offlineSalesQuery->where('nid_outlet', $selectedOutletId);
        } elseif (!$isSuperAdmin && !empty($allowedOutletIds)) {
            $onlineSalesQuery->whereIn('nid_outlet', $allowedOutletIds);
            $offlineSalesQuery->whereIn('nid_outlet', $allowedOutletIds);
        }

        $combinedSalesQuery = $onlineSalesQuery->unionAll($offlineSalesQuery);

        $validSalesBaseQuery = DB::query()
            ->fromSub($combinedSalesQuery, 'combined_sales')
            ->whereNotIn('cstatus', [
                MposSalesH::STATUS_CANCELLED,
                MposSalesH::STATUS_DRAFT,
                MposSalesH::STATUS_VOID,
                MposSalesH::STATUS_REFUND,
            ]);

        $summaryRow = (clone $validSalesBaseQuery)
            ->selectRaw('COUNT(*) as total_transactions')
            ->selectRaw('COALESCE(SUM(ngrandtotal), 0) as total_nominal')
            ->selectRaw("COALESCE(SUM(CASE WHEN nremaining_amount > 0 THEN nremaining_amount ELSE 0 END), 0) as total_debt")
            ->first();

        $totalTransactions = (int) ($summaryRow->total_transactions ?? 0);
        $totalNominal = (float) ($summaryRow->total_nominal ?? 0);
        $totalDebt = (float) ($summaryRow->total_debt ?? 0);
        $totalPaid = max(0.0, $totalNominal - $totalDebt);

        $ordersQuery = DB::query()
            ->fromSub($combinedSalesQuery, 'combined_sales');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $ordersQuery->where('cnotransaction', 'like', "%{$search}%");
        }

        if ($request->filled('start_date')) {
            $ordersQuery->whereDate('dtransaction', '>=', $request->input('start_date'));
        }

        if ($request->filled('end_date')) {
            $ordersQuery->whereDate('dtransaction', '<=', $request->input('end_date'));
        }

        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [5, 10, 25, 50], true)) {
            $perPage = 10;
        }

        $orders = $ordersQuery
            ->orderByDesc('dtransaction')
            ->orderByDesc('nid')
            ->paginate($perPage)
            ->withQueryString();

        $loyaltyService = app(LoyaltyPointService::class);
        $loyaltyPhone = MposCust::normalizePhone($customer->cphone);
        $loyaltyOutlet = $customer->outlet;
        $loyaltyBalance = $loyaltyService->balanceFor($loyaltyPhone, $loyaltyOutlet);
        $loyaltyHistory = $loyaltyService->historyFor($loyaltyPhone, $loyaltyOutlet, 50);

        return view('customers.show', compact(
            'customer',
            'loyaltyBalance',
            'loyaltyHistory',
            'loyaltyPhone',
            'relatedCustomers',
            'customerOutlets',
            'totalTransactions',
            'totalNominal',
            'totalPaid',
            'totalDebt',
            'orders',
            'selectedOutletId',
            'perPage'
        ));
    }

    public function export(Request $request): BinaryFileResponse
    {
        $selectedOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet');
        $allowedOutletIds = $this->getUserAllowedOutletIds();
        $uniqueCustomerIds = $this->resolveUniqueCustomerIds($request, $selectedOutletId, $allowedOutletIds);

        $customers = MposCust::with(['type', 'outlet'])
            ->withMax('sales', 'dtransaction')
            ->withCount(['sales' => function ($q) {
                $q->whereNotIn('cstatus', ['CANCELLED', 'DRAFT', 'VOID', 'REFUND']);
            }])
            ->whereIn('nid', $uniqueCustomerIds)
            ->orderBy('cname')
            ->get();

        $filename = 'daftar_pelanggan_' . date('Y-m-d_His') . '.xlsx';

        return Excel::download(new CustomersExport($customers), $filename);
    }

    /**
     * @param array<int, int> $allowedOutletIds
     * @return Collection<int, int>
     */
    private function resolveUniqueCustomerIds(Request $request, mixed $selectedOutletId, array $allowedOutletIds): Collection
    {
        $query = MposCust::query();

        if (!empty($selectedOutletId)) {
            $query->visibleInOutlets([(int) $selectedOutletId]);
        } elseif (!$this->isSuperAdminUser()) {
            $query->visibleInOutlets($allowedOutletIds);
        }

        if ($request->has('nid_type') && $request->nid_type != '') {
            $type = MposCustType::find($request->nid_type);
            if ($type) {
                $query->whereHas('type', function ($q) use ($type) {
                    $q->where('cname', $type->cname);
                });
            }
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('cname', 'like', "%{$search}%")
                  ->orWhere('cphone', 'like', "%{$search}%")
                  ->orWhere('cmembership_no', 'like', "%{$search}%")
                  ->orWhere('cemail', 'like', "%{$search}%");
            });
        }

        return $query->select(DB::raw('MIN(nid) as nid'))
            ->groupBy('cname', 'cphone')
            ->pluck('nid');
    }

    /**
     * Rapikan input dari aplikasi kasir sebelum divalidasi:
     * - tanggal lahir diubah ke Y-m-d agar diterima MySQL; "01 Jan 1900" (nilai bawaan aplikasi) dianggap kosong;
     * - ID tipe pelanggan yang tidak dikenal diabaikan agar pelanggan tetap tersimpan.
     */
    private function sanitizeApiCustomerInput(Request $request): void
    {
        if ($request->filled('dbirth') && is_string($request->input('dbirth'))) {
            try {
                $birthDate = Carbon::parse($request->input('dbirth'))->format('Y-m-d');
                $request->merge(['dbirth' => $birthDate === '1900-01-01' ? null : $birthDate]);
            } catch (InvalidFormatException) {
                // Biarkan apa adanya supaya ditolak oleh rule "date".
            }
        }

        if ($request->filled('nid_type') && ! MposCustType::whereKey($request->input('nid_type'))->exists()) {
            $request->offsetUnset('nid_type');
        }
    }

    /**
     * ID bisnis dari outlet-outlet yang dipilih (outlet tanpa bisnis diabaikan).
     *
     * @param array<int, int> $outletIds
     * @return array<int, int>
     */
    private function resolveBusinessIds(array $outletIds): array
    {
        return MposOutlet::whereIn('nid', $outletIds)
            ->whereNotNull('nid_business')
            ->pluck('nid_business')
            ->map(fn ($businessId): int => (int) $businessId)
            ->unique()
            ->values()
            ->all();
    }

    public function import(Request $request)
    {
        $request->validate([
            'outlet_id' => 'required|exists:mpos_outlet,nid',
            'file' => 'required|file|mimes:xlsx,csv,xls',
        ]);

        try {
            $import = new CustomersImport($request->outlet_id);
            Excel::import($import, $request->file('file'));

            $response = back()->with('import_rejected', $import->rejectedRows);

            if ($import->importedCount === 0) {
                return $response->with('error', $import->rejectedRows === []
                    ? 'Tidak ada data yang diimport. Pastikan judul kolom file memakai "name" dan "phone".'
                    : 'Tidak ada data yang diimport, semua baris ditolak.');
            }

            return $response->with('success', "{$import->importedCount} data pelanggan berhasil diimport, "
                .count($import->rejectedRows).' baris ditolak.');
        } catch (\Exception $e) {
            return back()->with('error', 'Terjadi kesalahan saat import: ' . $e->getMessage());
        }
    }

    public function store(Request $request)
    {
        $request->validate([
            'nid_type' => 'nullable|exists:mpos_cust_type,nid',
            'factive' => 'nullable|boolean',
            'cname' => 'required|string|max:255',
            'cgender' => 'nullable|in:MALE,FEMALE',
            'cmembership_no' => 'nullable|string|max:100',
            'cphone' => 'nullable|string|max:20',
            'dbirth' => 'nullable|date',
            'cnotes' => 'nullable|string|max:500',
            'cemail' => 'nullable|email|max:255',
            'caddress' => 'nullable|string|max:500',
            'cpostal_code' => 'nullable|string|max:10',
            'ccountry' => 'nullable|string|max:100',
            'cprovince' => 'nullable|string|max:100',
            'ccity' => 'nullable|string|max:100',
            'cdistrict' => 'nullable|string|max:100',
            'outlet_ids' => 'required|array|min:1',
            'outlet_ids.*' => 'exists:mpos_outlet,nid',
        ]);

        $data = $request->except(['outlet_ids', 'modal_id']);
        if (empty($data['nid_type'])) {
            $guestType = MposCustType::where('cname', 'Guest')->first();
            if ($guestType) {
                $data['nid_type'] = $guestType->nid;
            }
        }

        $outletIds = array_map('intval', $request->outlet_ids);
        $businessIds = $this->resolveBusinessIds($outletIds);

        $phoneOwner = MposCust::findByPhoneInOutlets($request->cphone, MposOutlet::idsSharingBusiness($outletIds));

        if ($phoneOwner) {
            return back()
                ->withErrors(['cphone' => "Nomor HP sudah terdaftar atas nama {$phoneOwner->cname}."])
                ->withInput();
        }

        DB::beginTransaction();
        try {
            $customer = MposCust::where('cphone', MposCust::formatPhoneForStorage($request->cphone))
                ->where('cname', $request->cname)
                ->visibleInOutlets($outletIds)
                ->first();

            if (!$customer) {
                $data['nid_outlet'] = $outletIds[0];
                $customer = MposCust::create($data);
            }

            $customer->businesses()->syncWithoutDetaching($businessIds);

            DB::commit();
            return redirect()->route('customers.index')
                ->with('success', 'Pelanggan berhasil ditambahkan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage())->withInput();
        }
    }

    public function update(Request $request, string $id)
    {
        $request->validate([
            'nid_type' => 'nullable|exists:mpos_cust_type,nid',
            'factive' => 'nullable|boolean',
            'cname' => 'required|string|max:255',
            'cgender' => 'nullable|in:MALE,FEMALE',
            'cmembership_no' => 'nullable|string|max:100',
            'cphone' => 'nullable|string|max:20',
            'dbirth' => 'nullable|date',
            'cnotes' => 'nullable|string|max:500',
            'cemail' => 'nullable|email|max:255',
            'caddress' => 'nullable|string|max:500',
            'cpostal_code' => 'nullable|string|max:10',
            'ccountry' => 'nullable|string|max:100',
            'cprovince' => 'nullable|string|max:100',
            'ccity' => 'nullable|string|max:100',
            'cdistrict' => 'nullable|string|max:100',
            'outlet_ids' => 'required|array|min:1',
            'outlet_ids.*' => 'exists:mpos_outlet,nid',
        ]);

        $customer = MposCust::findOrFail($id);
        $originalCname = $customer->cname;
        $originalCphone = $customer->cphone;

        $data = $request->except(['outlet_ids', 'modal_id']);
        if (empty($data['nid_type'])) {
            $guestType = MposCustType::where('cname', 'Guest')->first();
            if ($guestType) {
                $data['nid_type'] = $guestType->nid;
            }
        }

        $outletIds = array_map('intval', $request->outlet_ids);

        DB::beginTransaction();
        try {
            if (!in_array((int) $customer->nid_outlet, $outletIds, true)) {
                $data['nid_outlet'] = $outletIds[0];
            }

            $customer->update($data);
            $customer->businesses()->sync($this->resolveBusinessIds($outletIds));

            // Baris duplikat lama (nama + HP sama) tetap disamakan datanya sampai digabung.
            MposCust::where('cname', $originalCname)
                ->where('cphone', $originalCphone)
                ->where('nid', '!=', $customer->nid)
                ->get()
                ->each(fn (MposCust $duplicate) => $duplicate->update($data));

            DB::commit();
            return redirect()->route('customers.index')
                ->with('success', 'Pelanggan berhasil diperbarui.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage())->withInput();
        }
    }

    public function destroy(string $id)
    {
        $customer = MposCust::findOrFail($id);
        $cname = $customer->cname;
        $cphone = $customer->cphone;
        
        DB::beginTransaction();
        try {
            MposCust::where('cname', $cname)->where('cphone', $cphone)->delete();
            DB::commit();
            return redirect()->route('customers.index')
                ->with('success', 'Pelanggan berhasil dihapus dari semua outlet.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menghapus pelanggan.');
        }
    }
}
