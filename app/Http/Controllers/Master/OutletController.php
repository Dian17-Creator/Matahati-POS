<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\MposBusiness;
use App\Models\MposOutlet;
use App\Models\Mdepartment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OutletController extends Controller
{
    public function index()
    {
        $outlets = MposOutlet::with(['department', 'business'])->orderBy('cname', 'asc')->paginate(10);
        $departments = Mdepartment::orderBy('cname', 'asc')->get();
        $businesses = MposBusiness::orderBy('cbusinessname', 'asc')->get();

        return view('outlets.index', compact('outlets', 'departments', 'businesses'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'cname' => 'required|string|max:255',
            'nid_dept' => 'nullable|exists:mdepartment,nid',
            'nid_business' => 'nullable|exists:mpos_business,nid',
            'ctransaction_type' => 'required|string|in:ONLINE,OFFLINE',
        ]);

        $transactionType = strtoupper($validated['ctransaction_type']);

        try {
            DB::transaction(function () use ($validated, $transactionType) {
                MposOutlet::create([
                    'cname' => $validated['cname'],
                    'nid_dept' => $validated['nid_dept'] ?? null,
                    'nid_business' => $validated['nid_business'] ?? null,
                    'ctransaction_type' => $transactionType,
                    'ccode_trx' => MposOutlet::generateUniqueTransactionCode($transactionType),
                ]);
            });
        } catch (\RuntimeException $e) {
            return redirect()->route('outlets.index')->with('error', $e->getMessage());
        }

        return redirect()->route('outlets.index')
            ->with('success', 'Outlet berhasil ditambahkan.');
    }

    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'cname' => 'required|string|max:255',
            'nid_dept' => 'nullable|exists:mdepartment,nid',
            'nid_business' => 'nullable|exists:mpos_business,nid',
            'ctransaction_type' => 'required|string|in:ONLINE,OFFLINE',
        ]);

        $outlet = MposOutlet::findOrFail($id);
        $outlet->update([
            'cname' => $validated['cname'],
            'nid_dept' => $validated['nid_dept'] ?? null,
            'nid_business' => $validated['nid_business'] ?? null,
            'ctransaction_type' => strtoupper($validated['ctransaction_type']),
        ]);

        return redirect()->route('outlets.index')
            ->with('success', 'Outlet berhasil diperbarui.');
    }

    public function destroy(string $id)
    {
        $outlet = MposOutlet::findOrFail($id);
        $outlet->delete();

        return redirect()->route('outlets.index')
            ->with('success', 'Outlet berhasil dihapus.');
    }
}
