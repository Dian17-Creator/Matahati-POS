<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\MposUser;
use App\Models\MposUserSpv;
use App\Models\MposOutlet;
use App\Models\Muser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PosUserController extends Controller
{
    public function index(): \Illuminate\Contracts\View\View
    {
        $posUsers = MposUser::with(['user', 'outlet', 'spvOutlets.outlet'])
            ->orderBy('nid')
            ->get();
        $outlets = MposOutlet::orderBy('cname', 'asc')->get();
        $users = Muser::where('factive', 1)->get();

        $mergeRoleItems = function (string $roleKey) use ($posUsers) {
            return $posUsers
                ->filter(fn(MposUser $pu): bool => (bool) $pu->{$roleKey})
                ->groupBy('nid_user')
                ->map(function ($userRows) {
                    /** @var MposUser $primary */
                    $primary = $userRows->first();

                    $spvOutlets = $userRows
                        ->flatMap(fn(MposUser $row) => $row->spvOutlets)
                        ->unique('nid_outlet')
                        ->values();

                    if ($spvOutlets->isNotEmpty()) {
                        $mergedOutlets = $spvOutlets->map(fn($so) => $so->outlet)->filter();
                    } else {
                        $mergedOutlets = $userRows->map(fn(MposUser $row) => $row->outlet)->filter();
                    }

                    $primary->merged_outlet_names = $mergedOutlets->pluck('cname')->filter()->unique()->values();
                    $primary->merged_outlet_ids = $mergedOutlets->pluck('nid')->filter()->unique()->values()->toArray();
                    $primary->fowner = $userRows->contains(fn(MposUser $r) => (bool) $r->fowner) ? 1 : 0;
                    $primary->fspv = $userRows->contains(fn(MposUser $r) => (bool) $r->fspv) ? 1 : 0;
                    $primary->fcaptain = $userRows->contains(fn(MposUser $r) => (bool) $r->fcaptain) ? 1 : 0;
                    $primary->fcashier = $userRows->contains(fn(MposUser $r) => (bool) $r->fcashier) ? 1 : 0;
                    $primary->freport = $userRows->contains(fn(MposUser $r) => (bool) $r->freport) ? 1 : 0;

                    return $primary;
                })
                ->values();
        };

        $roleGroups = [
            [
                'key' => 'fowner',
                'title' => 'OWNER',
                'description' => 'Pemilik dapat mengakses dan mengelola seluruh data, outlet, laporan, serta pengaturan sistem POS.',
                'items' => $mergeRoleItems('fowner'),
            ],
            [
                'key' => 'fspv',
                'title' => 'SUPERVISOR',
                'description' => 'Dapat mengakses dan mengelola seluruh data operasional, laporan, serta persetujuan POS pada outlet yang ditugaskan.',
                'items' => $mergeRoleItems('fspv'),
            ],
            [
                'key' => 'fcaptain',
                'title' => 'CAPTAIN',
                'description' => 'Mengelola operasional outlet yang ditugaskan, transaksi POS, shift, dan pengawasan kasir.',
                'items' => $mergeRoleItems('fcaptain'),
            ],
            [
                'key' => 'fcashier',
                'title' => 'CASHIER',
                'description' => 'Dapat mengakses aplikasi POS untuk transaksi penjualan, buka/tutup shift, dan melihat riwayat transaksi.',
                'items' => $mergeRoleItems('fcashier'),
            ],
            [
                'key' => 'freport',
                'title' => 'LAPORAN',
                'description' => 'Staff laporan hanya dapat mengakses menu laporan (penjualan, produk, maupun laporan sisa stok produk) pada outlet yang ditugaskan. Biasanya untuk Pemegang Saham/Investor.',
                'items' => $mergeRoleItems('freport'),
            ],
        ];

        return view('pos-users.index', compact('posUsers', 'outlets', 'users', 'roleGroups'));
    }

    public function apiIndex(Request $request)
    {
        $outletId = $request->input('outlet_id') ?? $request->input('nid_outlet');
        $query = MposUser::with('user');

        if ($outletId) {
            $query->where(function ($q) use ($outletId) {
                $q->where('nid_outlet', $outletId)
                    ->orWhereHas('spvOutlets', function ($spvQ) use ($outletId) {
                        $spvQ->where('nid_outlet', $outletId);
                    });
            });
        }

        $posUsers = $query->get()->map(function ($posUser) {
            return [
                'id' => $posUser->nid,
                'nid_user' => $posUser->nid_user,
                'nid_outlet' => $posUser->nid_outlet,
                'name' => $posUser->user->cname ?? $posUser->user->name ?? 'Unknown',
                'username' => $posUser->user->cusername ?? $posUser->user->username ?? '',
                'email' => $posUser->user->cemail ?? $posUser->user->email ?? '',
                'role_owner' => (bool) $posUser->fowner,
                'role_spv' => (bool) $posUser->fspv,
                'role_cashier' => (bool) $posUser->fcashier,
                'role_captain' => (bool) $posUser->fcaptain,
                'role_report' => (bool) $posUser->freport,
                'role' => $posUser->fowner ? 'Owner' : ($posUser->fspv ? 'Supervisor' : ($posUser->fcaptain ? 'Captain' : ($posUser->fcashier ? 'Cashier' : ($posUser->freport ? 'Report' : 'Cashier')))),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $posUsers,
        ], 200);
    }

    public function store(Request $request)
    {
        $isSpv = $request->has('fspv');
        $isCashier = $request->has('fcashier');
        $isCaptain = $request->has('fcaptain');
        $isReport = $request->has('freport');
        $isMultiOutlet = $isSpv || $isCashier || $isCaptain || $isReport;

        if ($isReport && ($request->has('fowner') || $isSpv || $isCashier || $isCaptain)) {
            return redirect()->back()
                ->withErrors(['nid_user' => 'Level Laporan tidak dapat digabung dengan level lain (Owner/SPV/Captain/Kasir).'])
                ->withInput();
        }

        if ($isMultiOutlet) {
            $request->validate([
                'nid_user' => 'required|exists:muser,nid',
                'outlet_ids' => 'required|array|min:1',
                'outlet_ids.*' => 'exists:mpos_outlet,nid',
            ], [
                'outlet_ids.required' => 'Pilih minimal satu outlet.',
                'outlet_ids.min' => 'Pilih minimal satu outlet.',
            ]);

            $existingMultiUser = MposUser::where('nid_user', $request->nid_user)
                ->where(function ($q) use ($isSpv, $isCashier, $isCaptain, $isReport) {
                    if ($isReport) {
                        $q->orWhere('freport', 1);
                    }
                    if ($isSpv) {
                        $q->orWhere('fspv', 1);
                    }
                    if ($isCashier) {
                        $q->orWhere('fcashier', 1);
                    }
                    if ($isCaptain) {
                        $q->orWhere('fcaptain', 1);
                    }
                })
                ->first();
            if ($existingMultiUser) {
                return redirect()->back()
                    ->withErrors(['nid_user' => 'Pengguna ini sudah terdaftar sebagai SPV/Captain/Kasir. Silakan edit data tersebut.'])
                    ->withInput();
            }

            $primaryOutletId = $request->outlet_ids[0];
        } else {
            $request->validate([
                'nid_user' => 'required|exists:muser,nid',
                'nid_outlet' => 'required|exists:mpos_outlet,nid',
            ]);

            $primaryOutletId = $request->nid_outlet;
        }

        $exists = MposUser::where('nid_user', $request->nid_user)
            ->where('nid_outlet', $primaryOutletId)
            ->exists();

        if ($exists) {
            return redirect()->back()
                ->withErrors(['nid_user' => 'Pengguna ini sudah terdaftar di outlet tersebut.'])
                ->withInput();
        }

        DB::transaction(function () use ($request, $isSpv, $isCashier, $isReport, $isMultiOutlet, $primaryOutletId) {
            $data = [
                'nid_user' => $request->nid_user,
                'nid_outlet' => $primaryOutletId,
                'fowner' => $request->has('fowner') ? 1 : 0,
                'fspv' => $isSpv ? 1 : 0,
                'fcashier' => $isCashier ? 1 : 0,
                'fcaptain' => $request->has('fcaptain') ? 1 : 0,
                'freport' => $isReport ? 1 : 0,
            ];

            $posUser = MposUser::create($data);

            if ($isMultiOutlet && is_array($request->outlet_ids)) {
                foreach ($request->outlet_ids as $outletId) {
                    MposUserSpv::firstOrCreate([
                        'nid_user' => $posUser->nid_user,
                        'nid_outlet' => $outletId,
                    ]);
                }
            }
        });

        return redirect()->route('pos-users.index')
            ->with('success', 'Pengguna POS berhasil ditambahkan.');
    }

    public function update(Request $request, string $id)
    {
        $posUser = MposUser::findOrFail($id);
        $isSpv = $request->has('fspv');
        $isCashier = $request->has('fcashier');
        $isCaptain = $request->has('fcaptain');
        $isReport = $request->has('freport');
        $isMultiOutlet = $isSpv || $isCashier || $isCaptain || $isReport;

        if ($isReport && ($request->has('fowner') || $isSpv || $isCashier || $isCaptain)) {
            return redirect()->back()
                ->withErrors(['nid_user' => 'Level Laporan tidak dapat digabung dengan level lain (Owner/SPV/Captain/Kasir).'])
                ->withInput();
        }

        if ($isMultiOutlet) {
            $request->validate([
                'nid_user' => 'required|exists:muser,nid',
                'outlet_ids' => 'required|array|min:1',
                'outlet_ids.*' => 'exists:mpos_outlet,nid',
            ], [
                'outlet_ids.required' => 'Pilih minimal satu outlet.',
                'outlet_ids.min' => 'Pilih minimal satu outlet.',
            ]);

            $primaryOutletId = $request->outlet_ids[0];
        } else {
            $request->validate([
                'nid_user' => 'required|exists:muser,nid',
                'nid_outlet' => 'required|exists:mpos_outlet,nid',
            ]);

            $primaryOutletId = $request->nid_outlet;
        }

        if (!$isMultiOutlet) {
            $duplicate = MposUser::where('nid_user', $request->nid_user)
                ->where('nid_outlet', $primaryOutletId)
                ->where('nid', '!=', $posUser->nid)
                ->exists();

            if ($duplicate) {
                return redirect()->back()
                    ->withErrors(['nid_user' => 'Pengguna ini sudah terdaftar di outlet tersebut.'])
                    ->withInput();
            }
        }

        DB::transaction(function () use ($request, $posUser, $isSpv, $isCashier, $isReport, $isMultiOutlet, $primaryOutletId) {
            $oldNidUser = $posUser->nid_user;

            $data = [
                'nid_user' => $request->nid_user,
                'nid_outlet' => $primaryOutletId,
                'fowner' => $request->has('fowner') ? 1 : 0,
                'fspv' => $isSpv ? 1 : 0,
                'fcashier' => $isCashier ? 1 : 0,
                'fcaptain' => $request->has('fcaptain') ? 1 : 0,
                'freport' => $isReport ? 1 : 0,
            ];

            $posUser->update($data);

            // Clean previous multi-outlet assignments for this user
            MposUserSpv::where('nid_user', $oldNidUser)->delete();
            if ($oldNidUser != $posUser->nid_user) {
                MposUserSpv::where('nid_user', $posUser->nid_user)->delete();
            }

            if ($isMultiOutlet && is_array($request->outlet_ids)) {
                foreach ($request->outlet_ids as $outletId) {
                    MposUserSpv::firstOrCreate([
                        'nid_user' => $posUser->nid_user,
                        'nid_outlet' => $outletId,
                    ]);
                }
            }
        });

        return redirect()->route('pos-users.index')
            ->with('success', 'Pengguna POS berhasil diperbarui.');
    }

    public function destroy(string $id)
    {
        $posUser = MposUser::findOrFail($id);

        try {
            DB::transaction(function () use ($posUser) {
                MposUserSpv::where('nid_user', $posUser->nid_user)->delete();
                $posUser->delete();
            });
        } catch (\Illuminate\Database\QueryException $e) {
            $sqlState = $e->errorInfo[0] ?? '';
            $driverCode = (int) ($e->errorInfo[1] ?? 0);

            if ($sqlState === '23000' || $driverCode === 1451) {
                return redirect()->route('pos-users.index')
                    ->withErrors(['delete' => 'Pengguna POS ini tidak dapat dihapus karena sudah memiliki riwayat transaksi atau shift.']);
            }

            throw $e;
        }

        return redirect()->route('pos-users.index')
            ->with('success', 'Pengguna POS berhasil dihapus.');
    }
}
