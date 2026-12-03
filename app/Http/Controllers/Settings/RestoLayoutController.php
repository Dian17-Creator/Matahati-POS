<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\MposOutlet;
use App\Models\MposRestoTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RestoLayoutController extends Controller
{
    public function index(): View
    {
        $selectedOutletId = TaxSettingWebController::resolveSelectedOutletId();
        $selectedOutlet = $selectedOutletId > 0 ? MposOutlet::find($selectedOutletId) : null;

        $groupedAreas = collect();
        if ($selectedOutletId > 0) {
            $groupedAreas = MposRestoTable::where('nid_outlet', $selectedOutletId)
                ->orderBy('carea', 'asc')
                ->orderBy('nid', 'asc')
                ->get()
                ->groupBy('carea');
        }

        return view('settings.pos_resto_layout', compact(
            'selectedOutletId',
            'selectedOutlet',
            'groupedAreas'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nid_outlet' => 'required|integer|exists:mpos_outlet,nid',
            'carea' => 'required|string|max:100',
            'table_names' => 'required|array|min:1',
            'table_names.*' => 'required|string|max:100',
        ], [
            'carea.required' => 'Nama tempat / area wajib diisi.',
            'table_names.required' => 'Minimal 1 nama meja wajib diisi.',
            'table_names.*.required' => 'Nama meja tidak boleh kosong.',
        ]);

        $outletId = (int) $validated['nid_outlet'];
        $areaName = trim($validated['carea']);

        $tableNames = collect($validated['table_names'])
            ->map(fn ($name) => trim((string) $name))
            ->filter(fn ($name) => $name !== '')
            ->unique(fn ($name) => mb_strtolower($name))
            ->values();

        if ($tableNames->isEmpty()) {
            return redirect()->back()
                ->withErrors(['table_names' => 'Minimal 1 nama meja wajib diisi.'])
                ->withInput();
        }

        $insertedCount = 0;
        DB::transaction(function () use ($outletId, $areaName, $tableNames, &$insertedCount): void {
            foreach ($tableNames as $tableName) {
                $exists = MposRestoTable::where('nid_outlet', $outletId)
                    ->whereRaw('LOWER(carea) = ?', [mb_strtolower($areaName)])
                    ->whereRaw('LOWER(ctable_name) = ?', [mb_strtolower($tableName)])
                    ->exists();

                if (! $exists) {
                    MposRestoTable::create([
                        'nid_outlet' => $outletId,
                        'carea' => $areaName,
                        'ctable_name' => $tableName,
                        'factive' => true,
                    ]);
                    $insertedCount++;
                }
            }
        });

        return redirect()
            ->route('settings.pos.resto.layout')
            ->with('success', "Berhasil menambahkan {$insertedCount} meja pada tempat \"{$areaName}\".");
    }

    public function updateArea(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nid_outlet' => 'required|integer|exists:mpos_outlet,nid',
            'old_carea' => 'required|string|max:100',
            'carea' => 'required|string|max:100',
            'existing_tables' => 'nullable|array',
            'existing_tables.*' => 'nullable|string|max:100',
            'new_tables' => 'nullable|array',
            'new_tables.*' => 'nullable|string|max:100',
            'delete_table_ids' => 'nullable|array',
            'delete_table_ids.*' => 'integer',
        ], [
            'carea.required' => 'Nama tempat / area wajib diisi.',
        ]);

        $outletId = (int) $validated['nid_outlet'];
        $oldArea = trim($validated['old_carea']);
        $newArea = trim($validated['carea']);

        DB::transaction(function () use ($validated, $outletId, $oldArea, $newArea): void {
            // 1. Delete removed tables
            $deleteIds = collect($validated['delete_table_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->values()
                ->toArray();

            if (! empty($deleteIds)) {
                MposRestoTable::where('nid_outlet', $outletId)
                    ->where('carea', $oldArea)
                    ->whereIn('nid', $deleteIds)
                    ->delete();
            }

            // 2. Update existing tables & area name
            foreach ($validated['existing_tables'] ?? [] as $tableId => $tableName) {
                $cleanName = trim((string) $tableName);
                if ($cleanName === '') {
                    continue;
                }

                MposRestoTable::where('nid', (int) $tableId)
                    ->where('nid_outlet', $outletId)
                    ->update([
                        'carea' => $newArea,
                        'ctable_name' => $cleanName,
                    ]);
            }

            // Ensure any remaining rows under oldArea also get renamed to newArea
            if ($oldArea !== $newArea) {
                MposRestoTable::where('nid_outlet', $outletId)
                    ->where('carea', $oldArea)
                    ->update(['carea' => $newArea]);
            }

            // 3. Insert newly added tables in this area
            $newTables = collect($validated['new_tables'] ?? [])
                ->map(fn ($name) => trim((string) $name))
                ->filter(fn ($name) => $name !== '')
                ->unique(fn ($name) => mb_strtolower($name));

            foreach ($newTables as $tableName) {
                $exists = MposRestoTable::where('nid_outlet', $outletId)
                    ->whereRaw('LOWER(carea) = ?', [mb_strtolower($newArea)])
                    ->whereRaw('LOWER(ctable_name) = ?', [mb_strtolower($tableName)])
                    ->exists();

                if (! $exists) {
                    MposRestoTable::create([
                        'nid_outlet' => $outletId,
                        'carea' => $newArea,
                        'ctable_name' => $tableName,
                        'factive' => true,
                    ]);
                }
            }
        });

        return redirect()
            ->route('settings.pos.resto.layout')
            ->with('success', "Denah tempat \"{$newArea}\" berhasil diperbarui.");
    }

    public function destroyArea(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nid_outlet' => 'required|integer|exists:mpos_outlet,nid',
            'carea' => 'required|string|max:100',
        ]);

        MposRestoTable::where('nid_outlet', (int) $validated['nid_outlet'])
            ->where('carea', trim($validated['carea']))
            ->delete();

        return redirect()
            ->route('settings.pos.resto.layout')
            ->with('success', 'Tempat dan daftar mejanya berhasil dihapus.');
    }

    public function apiIndex(Request $request): JsonResponse
    {
        $outletId = (int) ($request->query('nid_outlet') ?? $request->query('outlet_id') ?? 0);
        if ($outletId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter nid_outlet wajib diisi.',
            ], 422);
        }

        $grouped = MposRestoTable::where('nid_outlet', $outletId)
            ->where('factive', 1)
            ->orderBy('carea', 'asc')
            ->orderBy('nid', 'asc')
            ->get()
            ->groupBy('carea')
            ->map(function ($tables, $areaName) {
                return [
                    'area' => $areaName,
                    'tables' => $tables->map(fn (MposRestoTable $t) => [
                        'id' => $t->nid,
                        'name' => $t->ctable_name,
                    ])->values(),
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'data' => $grouped,
        ]);
    }
}
