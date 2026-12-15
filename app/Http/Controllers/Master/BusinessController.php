<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\MposBusiness;
use App\Models\MposOutlet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function index(): View
    {
        $businesses = MposBusiness::with(['outlets' => fn ($query) => $query->orderBy('cname')])
            ->withCount(['outlets', 'customers'])
            ->orderBy('cbusinessname')
            ->paginate(10);

        $outlets = MposOutlet::with('business')->orderBy('cname')->get();

        return view('businesses.index', compact('businesses', 'outlets'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cbusinessname' => ['required', 'string', 'max:100', Rule::unique('mpos_business', 'cbusinessname')],
            'factive' => ['nullable', 'boolean'],
            'outlet_ids' => ['nullable', 'array'],
            'outlet_ids.*' => ['exists:mpos_outlet,nid'],
        ]);

        DB::transaction(function () use ($validated, $request): void {
            $business = MposBusiness::create([
                'cbusinessname' => $validated['cbusinessname'],
                'factive' => $request->boolean('factive'),
            ]);

            $this->syncOutlets($business, $validated['outlet_ids'] ?? []);
        });

        return redirect()->route('businesses.index')
            ->with('success', 'Bisnis berhasil ditambahkan.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $business = MposBusiness::findOrFail($id);

        $validated = $request->validate([
            'cbusinessname' => [
                'required',
                'string',
                'max:100',
                Rule::unique('mpos_business', 'cbusinessname')->ignore($business->nid, 'nid'),
            ],
            'factive' => ['nullable', 'boolean'],
            'outlet_ids' => ['nullable', 'array'],
            'outlet_ids.*' => ['exists:mpos_outlet,nid'],
        ]);

        DB::transaction(function () use ($business, $validated, $request): void {
            $business->update([
                'cbusinessname' => $validated['cbusinessname'],
                'factive' => $request->boolean('factive'),
            ]);

            $this->syncOutlets($business, $validated['outlet_ids'] ?? []);
        });

        return redirect()->route('businesses.index')
            ->with('success', 'Bisnis berhasil diperbarui.');
    }

    /**
     * Jadikan outlet terpilih milik bisnis ini (dipindah bila sebelumnya milik bisnis lain),
     * dan lepaskan outlet bisnis ini yang tidak lagi dipilih.
     *
     * @param array<int, int|string> $outletIds
     */
    private function syncOutlets(MposBusiness $business, array $outletIds): void
    {
        MposOutlet::where('nid_business', $business->nid)
            ->whereNotIn('nid', $outletIds)
            ->update(['nid_business' => null]);

        MposOutlet::whereIn('nid', $outletIds)
            ->update(['nid_business' => $business->nid]);
    }

    public function destroy(string $id): RedirectResponse
    {
        $business = MposBusiness::withCount(['outlets', 'customers'])->findOrFail($id);

        if ($business->outlets_count > 0 || $business->customers_count > 0) {
            return redirect()->route('businesses.index')
                ->with('error', 'Bisnis tidak dapat dihapus karena masih memiliki outlet atau pelanggan.');
        }

        $business->delete();

        return redirect()->route('businesses.index')
            ->with('success', 'Bisnis berhasil dihapus.');
    }
}
