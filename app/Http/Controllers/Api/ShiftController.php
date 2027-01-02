<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MposCashMovement;
use App\Models\MposSalesH;
use App\Models\MposSalesoffH;
use App\Models\MposShift;
use App\Models\MposUser;
use App\Models\Muser;
use App\Services\DualPaymentSplit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ShiftController extends Controller
{
    /**
     * Helper untuk mendapatkan MposUser dari request/auth.
     */
    protected function getMposUser(Request $request)
    {
        // 1. Check if 'nid_user' or 'user_id' is explicitly passed in request
        $nidUser = $request->input('nid_user') ?? $request->input('user_id');
        if ($nidUser) {
            $mposUser = MposUser::where('nid_user', $nidUser)->first()
                ?? MposUser::where('nid', $nidUser)->first()
                ?? MposUser::where('id', $nidUser)->first();
            if ($mposUser) {
                return $mposUser;
            }
        }

        // 2. Fallback to authenticated Bearer token user
        $authUser = $this->getAuthUser($request);

        if ($authUser) {
            $mposUser = MposUser::where('nid_user', $authUser->nid ?? $authUser->id)->first();
            if ($mposUser) {
                return $mposUser;
            }
        }

        // Tanpa identitas yang dikenali, jangan pernah memakai user lain.
        return null;
    }

    /**
     * Akun yang sedang login, walau belum punya data user POS (mis. SPV).
     */
    protected function getAuthUser(Request $request)
    {
        $authUser = null;

        try {
            $authUser = $request->user() ?? Auth::user();
        } catch (\Throwable $e) {
            $authUser = null;
        }

        if (! $authUser) {
            $bearer = $request->bearerToken();
            if ($bearer) {
                if (str_starts_with($bearer, 'logged_in_')) {
                    $userId = (int) substr($bearer, strlen('logged_in_'));
                    $authUser = Muser::find($userId);
                } elseif (is_numeric($bearer)) {
                    $authUser = Muser::find((int) $bearer);
                }
            }
        }

        return $authUser;
    }

    public function current(Request $request)
    {
        $mposUser = $this->getMposUser($request);

        if (! $mposUser) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak terautentikasi atau data user POS tidak valid.',
            ], 401);
        }

        $outletId = $request->input('nid_outlet');
        if (! $outletId) {
            return response()->json([
                'success' => false,
                'message' => 'Outlet tidak disertakan.',
            ], 422);
        }

        $shift = MposShift::with(['outlet', 'user.user'])
            ->where('nid_user', $mposUser->nid)
            ->where('nid_outlet', $outletId)
            ->where('cstatus', 'OPEN')
            ->first();

        if (! $shift) {
            return response()->json([
                'success' => true,
                'data' => null,
            ], 200);
        }

        $category = \App\Models\MposOutlet::resolveTransactionTypeForOutlet((int) $shift->nid_outlet)
            ?? ($request->input('ctransaction_category') ?? $request->input('category'));

        // Hitung real-time total gross sales & cash_sales
        $totalSales = $this->calculateShiftTotalSales($shift->nid, $category);
        $cashSales = $this->calculateShiftCashSales($shift->nid, $category);
        $cashRefund = $this->calculateShiftCashRefund($shift->nid, $category);
        $cashCancellation = $this->calculateShiftCashCancellation($shift->nid, $category);

        $expectedCash = $shift->nopening_cash + $cashSales - $cashRefund - $cashCancellation + $shift->ncash_in - $shift->ncash_out;

        $data = $shift->toArray();
        $data['nsales_cash'] = (float) $totalSales;
        $data['cash_sales'] = (float) $cashSales;
        $data['nexpected_cash'] = (float) $expectedCash;
        $data['ncancellation_cash'] = (float) $cashCancellation;
        $data['nrefund_cash'] = (float) $cashRefund;
        $data = $this->attachShiftMetrics($data, $shift->nid, $category);

        return response()->json([
            'success' => true,
            'data' => $data,
        ], 200);
    }

    public function open(Request $request)
    {
        $validated = $request->validate([
            'nid_outlet' => 'required|integer',
            'nopening_cash' => 'required|numeric|min:0',
        ]);

        $mposUser = $this->getMposUser($request);

        if (! $mposUser) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak terautentikasi atau data user POS tidak valid.',
            ], 401);
        }

        $outletId = $validated['nid_outlet'];

        // Cek shift OPEN
        $openShift = MposShift::where('nid_user', $mposUser->nid)
            ->where('nid_outlet', $outletId)
            ->where('cstatus', 'OPEN')
            ->first();

        if ($openShift) {
            return response()->json([
                'success' => false,
                'message' => 'Kasir masih memiliki shift aktif di outlet ini. Tutup shift sebelumnya terlebih dahulu.',
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Generate cshift_no unik: SH-{YYMMDD}-{sequence}
            $prefix = 'SH-' . now()->format('Ymd') . '-';
            $latest = MposShift::where('cshift_no', 'like', $prefix . '%')
                ->orderBy('cshift_no', 'desc')
                ->first();

            $sequence = 1;
            if ($latest) {
                $lastSequence = (int) substr($latest->cshift_no, -4);
                $sequence = $lastSequence + 1;
            }

            do {
                $cshiftNo = $prefix . str_pad($sequence, 4, '0', STR_PAD_LEFT);
                $exists = MposShift::where('cshift_no', $cshiftNo)->exists();
                if ($exists) {
                    $sequence++;
                }
            } while ($exists);

            $shift = MposShift::create([
                'nid_outlet' => $outletId,
                'nid_user' => $mposUser->nid,
                'cshift_no' => $cshiftNo,
                'dopened_at' => now(),
                'dclosed_at' => null,
                'nopening_cash' => $validated['nopening_cash'],
                'nsales_cash' => 0,
                'nrefund_cash' => 0,
                'ncancellation_cash' => 0,
                'ncash_in' => 0,
                'ncash_out' => 0,
                'nexpected_cash' => null,
                'nactual_cash' => null,
                'ndifference' => null,
                'nid_closed_by' => null,
                'cstatus' => 'OPEN',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Shift berhasil dibuka.',
                'data' => $shift,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Gagal membuka shift: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat membuka shift.',
            ], 500);
        }
    }

    /**
     * Outlet wajib dikirim untuk aksi yang mengubah shift: tanpa itu, shift outlet lain bisa ikut terkena.
     */
    protected function validateShiftAction(Request $request, array $rules): array
    {
        return $request->validate(
            $rules + ['nid_outlet' => 'required|integer'],
            ['nid_outlet.required' => 'Outlet tidak disertakan. Perbarui aplikasi kasir ke versi terbaru.']
        );
    }

    public function cashIn(Request $request)
    {
        $validated = $this->validateShiftAction($request, [
            'amount' => 'required|numeric|min:0.01',
        ]);

        return $this->handleCashMovement($request, 'CASH_IN', $validated['amount']);
    }

    public function cashOut(Request $request)
    {
        $validated = $this->validateShiftAction($request, [
            'amount' => 'required|numeric|min:0.01',
        ]);

        return $this->handleCashMovement($request, 'CASH_OUT', $validated['amount']);
    }

    protected function handleCashMovement(Request $request, $type, $amount)
    {
        $mposUser = $this->getMposUser($request);

        if (! $mposUser) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak terautentikasi.',
            ], 401);
        }

        $shift = MposShift::where('nid_user', $mposUser->nid)
            ->where('cstatus', 'OPEN')
            ->where('nid_outlet', $request->input('nid_outlet'))
            ->first();

        if (! $shift) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki shift yang sedang OPEN.',
            ], 422);
        }

        if ($type === 'CASH_IN') {
            $shift->ncash_in += $amount;
        } else {
            $shift->ncash_out += $amount;
        }

        $shift->save();

        return response()->json([
            'success' => true,
            'message' => $type === 'CASH_IN' ? 'Kas masuk berhasil dicatat.' : 'Kas keluar berhasil dicatat.',
            'data' => $shift,
        ], 200);
    }

    public function close(Request $request)
    {
        $validated = $this->validateShiftAction($request, [
            'nactual_cash' => 'required|numeric|min:0',
        ]);

        $mposUser = $this->getMposUser($request);

        if (! $mposUser) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak terautentikasi.',
            ], 401);
        }

        DB::beginTransaction();
        try {
            $shift = MposShift::where('nid_user', $mposUser->nid)
                ->where('cstatus', 'OPEN')
                ->where('nid_outlet', $request->input('nid_outlet'))
                ->lockForUpdate()
                ->first();

            if (! $shift) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Shift tidak ditemukan atau sudah ditutup sebelumnya.',
                ], 422);
            }

            $category = $this->finalizeShift(
                $shift,
                (float) $validated['nactual_cash'],
                $mposUser->nid,
                $request->input('ctransaction_category') ?? $request->input('category')
            );

            DB::commit();

            $data = $this->attachShiftMetrics($shift->toArray(), $shift->nid, $category);

            return response()->json([
                'success' => true,
                'message' => 'Shift berhasil ditutup.',
                'data' => $data,
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Gagal menutup shift: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menutup shift.',
            ], 500);
        }
    }

    /**
     * Tutup paksa semua shift OPEN (dipakai penjadwal harian). Kas fisik, selisih, dan
     * penutup dibiarkan kosong karena tidak ada yang menghitung uang.
     *
     * @return int jumlah shift yang ditutup
     */
    public function closeAllOpenShifts(): int
    {
        $closed = 0;

        foreach (MposShift::where('cstatus', 'OPEN')->pluck('nid') as $shiftId) {
            try {
                DB::transaction(function () use ($shiftId, &$closed) {
                    // Dikunci ulang: kasir bisa saja menutupnya tepat saat ini.
                    $shift = MposShift::where('nid', $shiftId)->where('cstatus', 'OPEN')->lockForUpdate()->first();
                    if ($shift) {
                        $this->finalizeShift($shift, null, null);
                        $closed++;
                    }
                });
            } catch (\Throwable $e) {
                Log::error("Gagal menutup otomatis shift {$shiftId}: " . $e->getMessage(), ['exception' => $e]);
            }
        }

        return $closed;
    }

    /**
     * Hitung rekap lalu tandai shift CLOSED. Mengembalikan kategori transaksi yang dipakai.
     */
    protected function finalizeShift(MposShift $shift, ?float $actualCash, ?int $closedBy, ?string $fallbackCategory = null): ?string
    {
        $category = \App\Models\MposOutlet::resolveTransactionTypeForOutlet((int) $shift->nid_outlet)
            ?? $fallbackCategory;

        $totalSales = $this->calculateShiftTotalSales($shift->nid, $category);
        $cashSales = $this->calculateShiftCashSales($shift->nid, $category);
        $cashRefund = $this->calculateShiftCashRefund($shift->nid, $category);
        $cashCancellation = $this->calculateShiftCashCancellation($shift->nid, $category);

        $expectedCash = $shift->nopening_cash + $cashSales - $cashRefund - $cashCancellation + $shift->ncash_in - $shift->ncash_out;

        $shift->update([
            'nsales_cash' => $totalSales,
            'nrefund_cash' => $cashRefund,
            'ncancellation_cash' => $cashCancellation,
            'nexpected_cash' => $expectedCash,
            'nactual_cash' => $actualCash,
            'ndifference' => $actualCash === null ? null : $actualCash - $expectedCash,
            'nid_closed_by' => $closedBy,
            'dclosed_at' => now(),
            'cstatus' => 'CLOSED',
        ]);

        return $category;
    }

    public function history(Request $request)
    {
        $mposUser = $this->getMposUser($request);

        $filterByUser = $request->filled('nid_user') || $request->filled('user_id');

        if (! $mposUser && ($filterByUser || ! $this->getAuthUser($request))) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak terautentikasi.',
            ], 401);
        }

        $query = MposShift::with(['outlet', 'user.user']);

        if ($request->boolean('closed_only', false)) {
            $query->where('cstatus', 'CLOSED');
        }

        if ($filterByUser) {
            $query->where('nid_user', $mposUser->nid);
        }

        $outletFilter = $request->input('nid_outlet') ?? $request->input('outlet_id');
        if ($outletFilter) {
            $query->where('nid_outlet', $outletFilter);
        }

        if ($request->filled('date')) {
            $dateStr = $request->input('date');
            $query->where(function ($q) use ($dateStr) {
                $q->whereDate('dopened_at', $dateStr)
                  ->orWhereDate('dclosed_at', $dateStr);
            });
        }

        $query->orderBy('dopened_at', 'desc');

        $perPage = (int) $request->input('per_page', 15);
        $shifts = $query->paginate($perPage);

        $categoryParam = $request->input('ctransaction_category') ?? $request->input('category');

        $shiftItems = collect($shifts->items())->map(function ($item) use ($categoryParam) {
            $category = $categoryParam
                ?? \App\Models\MposOutlet::resolveTransactionTypeForOutlet((int) $item->nid_outlet);

            $data = $this->attachShiftMetrics($item->toArray(), $item->nid, $category);
            if (strtoupper((string) ($item->cstatus ?? '')) === 'OPEN') {
                $totalSales = $this->calculateShiftTotalSales($item->nid, $category);
                $cashSales = $this->calculateShiftCashSales($item->nid, $category);
                $cashRefund = $this->calculateShiftCashRefund($item->nid, $category);
                $cashCancellation = $this->calculateShiftCashCancellation($item->nid, $category);

                $data['nsales_cash'] = (float) $totalSales;
                $data['cash_sales'] = (float) $cashSales;
                $data['ncancellation_cash'] = $cashCancellation;
                $data['nrefund_cash'] = $cashRefund;
                $data['nexpected_cash'] = (float) ($item->nopening_cash + $cashSales - $cashRefund - $cashCancellation + $item->ncash_in - $item->ncash_out);
            }

            return $data;
        });

        return response()->json([
            'success' => true,
            'message' => 'Riwayat shift berhasil diambil.',
            'data' => $shiftItems,
            'pagination' => [
                'current_page' => $shifts->currentPage(),
                'last_page' => $shifts->lastPage(),
                'per_page' => $shifts->perPage(),
                'total' => $shifts->total(),
            ],
        ], 200);
    }

    public function show(Request $request, $id)
    {
        $mposUser = $this->getMposUser($request);

        if (! $mposUser) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak terautentikasi.',
            ], 401);
        }

        $shift = MposShift::with(['outlet', 'user.user'])
            ->where('nid', $id)
            ->first();

        if (! $shift) {
            return response()->json([
                'success' => false,
                'message' => 'Shift tidak ditemukan.',
            ], 404);
        }

        if ($shift->nid_user !== $mposUser->nid) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses ke shift ini.',
            ], 403);
        }

        $category = \App\Models\MposOutlet::resolveTransactionTypeForOutlet((int) $shift->nid_outlet)
            ?? ($request->input('ctransaction_category') ?? $request->input('category'));

        $totalSales = $this->calculateShiftTotalSales($shift->nid, $category);
        $cashSales = $this->calculateShiftCashSales($shift->nid, $category);

        $data = $shift->toArray();
        $data['nsales_cash'] = $shift->cstatus === 'OPEN' ? (float) $totalSales : (float) $shift->nsales_cash;
        $data['cash_sales'] = (float) $cashSales;

        if ($shift->cstatus === 'OPEN') {
            $cashRefund = $this->calculateShiftCashRefund($shift->nid, $category);
            $cashCancellation = $this->calculateShiftCashCancellation($shift->nid, $category);

            $data['ncancellation_cash'] = $cashCancellation;
            $data['nrefund_cash'] = $cashRefund;
            $data['nexpected_cash'] = $shift->nopening_cash + $cashSales - $cashRefund - $cashCancellation + $shift->ncash_in - $shift->ncash_out;
        }

        $data = $this->attachShiftMetrics($data, $shift->nid, $category);

        return response()->json([
            'success' => true,
            'message' => 'Detail shift berhasil diambil.',
            'data' => $data,
        ], 200);
    }

    protected function attachShiftMetrics(array $data, int $shiftId, ?string $category = null): array
    {
        $validStatuses = [
            MposSalesH::STATUS_PAID,
            MposSalesH::STATUS_COMPLETED,
            MposSalesH::STATUS_VOID,
            MposSalesH::STATUS_CANCELLED,
            MposSalesH::STATUS_REFUND,
        ];

        if (empty($category) && !empty($data['nid_outlet'])) {
            $category = \App\Models\MposOutlet::resolveTransactionTypeForOutlet((int) $data['nid_outlet']);
        }

        $cat = strtoupper(trim((string) $category));

        $totalReceipts = (int) $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId, $validStatuses): float {
            return (float) $modelClass::where('nid_shift', $shiftId)
                ->whereIn('cstatus', $validStatuses)
                ->whereNull('nid_parent_transaction')
                ->count();
        }, $category);

        $totalPax = (int) $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId, $validStatuses): float {
            return (float) $modelClass::where('nid_shift', $shiftId)
                ->whereIn('cstatus', $validStatuses)
                ->whereNull('nid_parent_transaction')
                ->sum('nvisitor');
        }, $category);

        $subtotal = $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId, $validStatuses): float {
            return (float) $modelClass::where('nid_shift', $shiftId)
                ->whereIn('cstatus', $validStatuses)
                ->whereNull('nid_parent_transaction')
                ->sum('nsubtotal');
        }, $category);

        $discount = $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId, $validStatuses): float {
            return (float) $modelClass::where('nid_shift', $shiftId)
                ->whereIn('cstatus', $validStatuses)
                ->whereNull('nid_parent_transaction')
                ->sum('ndiscount');
        }, $category);

        $cashSales = $this->calculateShiftCashSales($shiftId, $category);
        $cashRefund = $this->calculateShiftCashRefund($shiftId, $category);
        $cashCancellation = $this->calculateShiftCashCancellation($shiftId, $category);

        $totalCancellation = $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId): float {
            return abs((float) $modelClass::where('nid_shift', $shiftId)
                ->whereIn('cstatus', [MposSalesH::STATUS_VOID, MposSalesH::STATUS_CANCELLED])
                ->sum('ngrandtotal'));
        }, $category);

        // Ongkos kirim dikirim apa adanya sebagai informasi (total_shipping). Ongkir sudah termasuk dalam ngrandtotal
        // dan ikut penjualan nett, jadi klien tidak perlu mengurangkannya lagi.
        // Hanya transaksi PAID/COMPLETED; ongkir transaksi VOID/CANCELLED sudah ikut terhapus lewat total_cancellation.
        $totalShipping = $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId): float {
            return (float) $modelClass::where('nid_shift', $shiftId)
                ->whereIn('cstatus', [MposSalesH::STATUS_PAID, MposSalesH::STATUS_COMPLETED])
                ->whereNull('nid_parent_transaction')
                ->sum('nshipping_cost');
        }, $category);

        $onlineQuery = $this->buildPaymentBreakdownRowsQuery('mpos_sales_h', 'sh', $shiftId, $validStatuses);
        $offlineQuery = $this->buildPaymentBreakdownRowsQuery('mpos_sls_h', 'soh', $shiftId, $validStatuses);

        if ($cat === 'OFFLINE') {
            $unioned = $offlineQuery;
        } elseif ($cat === 'ONLINE') {
            $unioned = $onlineQuery;
        } else {
            $unioned = $onlineQuery->unionAll($offlineQuery);
        }

        $paymentBreakdown = DB::query()
            ->fromSub($unioned, 'combined_sales')
            ->select(
                'payment_name',
                DB::raw('SUM(sales_amt) as sales'),
                DB::raw('SUM(refund_amt) as refund'),
                DB::raw('SUM(void_amt) as void')
            )
            ->groupBy('payment_name')
            ->get()
            ->map(function ($row) {
                $sales = (float) $row->sales;
                $refund = (float) $row->refund;
                $void = (float) $row->void;

                return [
                    'name' => $row->payment_name,
                    'sales' => $sales,
                    'refund' => $refund,
                    'void' => $void,
                    'net' => max(0, $sales - $refund - $void),
                ];
            });

        $offlineSalesTotal = (float) MposSalesoffH::where('nid_shift', $shiftId)
            ->whereIn('cstatus', $validStatuses)
            ->whereNull('nid_parent_transaction')
            ->sum('ngrandtotal');

        $offlineTaxTotal = (float) MposSalesoffH::where('nid_shift', $shiftId)
            ->whereIn('cstatus', $validStatuses)
            ->whereNull('nid_parent_transaction')
            ->sum('ntax');

        $onlineSalesTotal = (float) MposSalesH::where('nid_shift', $shiftId)
            ->whereIn('cstatus', $validStatuses)
            ->whereNull('nid_parent_transaction')
            ->sum('ngrandtotal');

        $data['total_receipts'] = $totalReceipts;
        $data['total_pax'] = $totalPax > 0 ? $totalPax : $totalReceipts;
        $data['subtotal'] = $subtotal;
        $data['discount_amount'] = $discount;
        $data['cash_sales'] = $cashSales;
        $data['cash_refund'] = $cashRefund;
        $data['cash_cancellation'] = $cashCancellation;
        $data['total_cancellation'] = $totalCancellation;
        $data['total_shipping'] = $totalShipping;
        $data['offline_sales_total'] = $offlineSalesTotal;
        $data['offline_tax_total'] = $offlineTaxTotal;
        $data['online_sales_total'] = $onlineSalesTotal;
        $data['payment_breakdown'] = $paymentBreakdown;

        return $data;
    }

    /**
     * @return array<int, class-string<MposSalesH|MposSalesoffH>>
     */
    protected function salesModels(?string $category = null): array
    {
        $cat = strtoupper(trim((string) $category));
        if ($cat === 'OFFLINE') {
            return [MposSalesoffH::class];
        }
        if ($cat === 'ONLINE') {
            return [MposSalesH::class];
        }
        return [MposSalesH::class, MposSalesoffH::class];
    }

    /**
     * Baris VOID/REFUND (reversal) tidak menyimpan data dual payment, jadi porsinya mengikuti transaksi induk.
     * Query pemakainya harus sudah melewati joinParentTransaction().
     */
    protected function paymentShareSql(string $alias, bool $second = false): string
    {
        $method = $second ? 'secondShareSql' : 'firstShareSql';

        return "(CASE WHEN {$alias}.nid_parent_transaction IS NULL THEN ".DualPaymentSplit::$method($alias)
            .' ELSE '.DualPaymentSplit::$method('parent').' END)';
    }

    protected function splitPaymentSql(string $alias): string
    {
        return "(({$alias}.nid_parent_transaction IS NULL AND ".DualPaymentSplit::splitConditionSql($alias).')'
            ." OR ({$alias}.nid_parent_transaction IS NOT NULL AND ".DualPaymentSplit::splitConditionSql('parent').'))';
    }

    protected function joinParentTransaction(string $table, string $alias): \Illuminate\Database\Query\Builder
    {
        return DB::table("{$table} as {$alias}")
            ->leftJoin("{$table} as parent", "{$alias}.nid_parent_transaction", '=', 'parent.nid');
    }

    /**
     * Baris rekap per metode bayar untuk satu tabel header.
     * Transaksi dual payment dipecah: metode 1 = ndp_amount, metode 2 = sisanya (porsi proporsional).
     *
     * @param  array<int, string>  $validStatuses
     */
    protected function buildPaymentBreakdownRowsQuery(string $table, string $alias, int $shiftId, array $validStatuses): \Illuminate\Database\Query\Builder
    {

        $amountColumns = function (string $share) use ($alias): array {
            return [
                DB::raw("(CASE WHEN {$alias}.nid_parent_transaction IS NULL AND {$alias}.cstatus IN ('PAID', 'COMPLETED', 'VOID', 'REFUND', 'CANCELLED') THEN {$alias}.ngrandtotal ELSE 0 END) * ({$share}) as sales_amt"),
                DB::raw("(CASE WHEN {$alias}.cstatus = 'REFUND' THEN ABS({$alias}.ngrandtotal) ELSE 0 END) * ({$share}) as refund_amt"),
                DB::raw("(CASE WHEN {$alias}.cstatus IN ('VOID', 'CANCELLED') THEN ABS({$alias}.ngrandtotal) ELSE 0 END) * ({$share}) as void_amt"),
            ];
        };

        $firstMethod = $this->joinParentTransaction($table, $alias)
            ->leftJoin('mpos_payment as p', "{$alias}.nid_payment", '=', 'p.nid')
            ->where("{$alias}.nid_shift", $shiftId)
            ->whereIn("{$alias}.cstatus", $validStatuses)
            ->select(array_merge(
                [DB::raw("COALESCE(p.cname, 'Lainnya') as payment_name")],
                $amountColumns($this->paymentShareSql($alias))
            ));

        $secondMethod = $this->joinParentTransaction($table, $alias)
            ->join('mpos_payment as p', DB::raw("COALESCE(parent.nid_payment_dual, {$alias}.nid_payment_dual)"), '=', 'p.nid')
            ->where("{$alias}.nid_shift", $shiftId)
            ->whereIn("{$alias}.cstatus", $validStatuses)
            ->whereRaw($this->splitPaymentSql($alias))
            ->select(array_merge(
                [DB::raw('p.cname as payment_name')],
                $amountColumns($this->paymentShareSql($alias, true))
            ));

        return $firstMethod->unionAll($secondMethod);
    }

    protected function sumAcrossSalesTables(int $shiftId, callable $callback, ?string $category = null): float
    {
        $total = 0.0;
        foreach ($this->salesModels($category) as $modelClass) {
            $total += (float) $callback($modelClass, $shiftId);
        }

        return $total;
    }

    protected function calculateShiftTotalSales(int $shiftId, ?string $category = null): float
    {
        return $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId): float {
            return (float) $modelClass::where('nid_shift', $shiftId)
                ->whereIn('cstatus', [
                    MposSalesH::STATUS_PAID,
                    MposSalesH::STATUS_COMPLETED,
                    MposSalesH::STATUS_VOID,
                    MposSalesH::STATUS_REFUND,
                    MposSalesH::STATUS_CANCELLED,
                ])
                ->whereNull('nid_parent_transaction')
                ->sum('ngrandtotal');
        }, $category);
    }

    /**
     * Menghitung total cash sales untuk shift dari mpos_sales_h dan mpos_sls_h.
     */
    /**
     * Jumlah ngrandtotal yang berupa uang tunai (CASH) pada satu tabel header.
     * Transaksi dual payment hanya dihitung porsi metode yang bernama CASH, apa pun urutannya.
     *
     * @param  class-string<MposSalesH|MposSalesoffH>  $modelClass
     * @param  array<int, string>  $statuses
     */
    protected function sumCashPortion(string $modelClass, int $shiftId, array $statuses, bool $onlyRootTransactions = false): float
    {
        $table = (new $modelClass)->getTable();
        $isCash1 = "LOWER(COALESCE(p1.cname, '')) LIKE '%cash%'";
        $isCash2 = "LOWER(COALESCE(p2.cname, '')) LIKE '%cash%'";
        $split = $this->splitPaymentSql('h');
        $first = $this->paymentShareSql('h');
        $second = $this->paymentShareSql('h', true);

        $cashShare = "CASE WHEN {$split} THEN (CASE WHEN {$isCash1} THEN {$first} ELSE 0 END + CASE WHEN {$isCash2} THEN {$second} ELSE 0 END) ELSE (CASE WHEN {$isCash1} THEN 1 ELSE 0 END) END";

        $query = $this->joinParentTransaction($table, 'h')
            ->leftJoin('mpos_payment as p1', 'h.nid_payment', '=', 'p1.nid')
            ->leftJoin('mpos_payment as p2', DB::raw('COALESCE(parent.nid_payment_dual, h.nid_payment_dual)'), '=', 'p2.nid')
            ->where('h.nid_shift', $shiftId)
            ->whereIn('h.cstatus', $statuses);

        if ($onlyRootTransactions) {
            $query->whereNull('h.nid_parent_transaction');
        }

        return (float) $query->sum(DB::raw("h.ngrandtotal * ({$cashShare})"));
    }

    protected function calculateShiftCashSales(int $shiftId, ?string $category = null): float
    {
        return $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId): float {
            return $this->sumCashPortion($modelClass, $shiftId, [
                MposSalesH::STATUS_PAID,
                MposSalesH::STATUS_COMPLETED,
                MposSalesH::STATUS_VOID,
                MposSalesH::STATUS_REFUND,
                MposSalesH::STATUS_CANCELLED,
            ], true);
        }, $category);
    }

    protected function calculateShiftCashRefund(int $shiftId, ?string $category = null): float
    {
        return $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId): float {
            return abs($this->sumCashPortion($modelClass, $shiftId, [MposSalesH::STATUS_REFUND]));
        }, $category);
    }

    protected function calculateShiftCashCancellation(int $shiftId, ?string $category = null): float
    {
        return $this->sumAcrossSalesTables($shiftId, function ($modelClass) use ($shiftId): float {
            return abs($this->sumCashPortion($modelClass, $shiftId, [MposSalesH::STATUS_VOID, MposSalesH::STATUS_CANCELLED]));
        }, $category);
    }
}
