<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\MposOutlet;
use App\Models\MposPassKeySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosPassKeyController extends Controller
{
    public function apiIndex(Request $request): JsonResponse
    {
        $outletId = (int) ($request->query('nid_outlet') ?? 0);
        if ($outletId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter nid_outlet wajib diisi.',
            ], 422);
        }

        $setting = MposPassKeySetting::getForOutlet($outletId);

        return response()->json([
            'success' => true,
            'data' => [
                'nid_outlet' => $outletId,
                'bpasskey_unpaid_active' => (bool) ($setting?->bpasskey_unpaid_active ?? false),
                'bpasskey_paid_active' => (bool) ($setting?->bpasskey_paid_active ?? false),
                'bpasskey_discount_active' => (bool) ($setting?->bpasskey_discount_active ?? false),
                'bpasskey_customer_active' => (bool) ($setting?->bpasskey_customer_active ?? false),
            ],
        ]);
    }

    public function index(): View
    {
        $selectedOutletId = TaxSettingWebController::resolveSelectedOutletId();
        $selectedOutlet = $selectedOutletId > 0 ? MposOutlet::find($selectedOutletId) : null;
        $setting = $selectedOutletId > 0 ? MposPassKeySetting::getForOutlet($selectedOutletId) : null;

        return view('settings.pos_pass_key', compact(
            'selectedOutletId',
            'selectedOutlet',
            'setting'
        ));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nid_outlet' => 'required|integer|exists:mpos_outlet,nid',
            'bpasskey_unpaid_active' => 'nullable|boolean',
            'cpasskey_unpaid' => [
                'nullable',
                'string',
                'max:255',
                'required_if:bpasskey_unpaid_active,1',
                'regex:/^\d{6,}$/',
            ],
            'bpasskey_paid_active' => 'nullable|boolean',
            'cpasskey_paid' => [
                'nullable',
                'string',
                'max:255',
                'required_if:bpasskey_paid_active,1',
                'regex:/^\d{6,}$/',
            ],
            'bpasskey_discount_active' => 'nullable|boolean',
            'cpasskey_discount' => [
                'nullable',
                'string',
                'max:255',
                'required_if:bpasskey_discount_active,1',
                'regex:/^\d{6,}$/',
            ],
            'bpasskey_customer_active' => 'nullable|boolean',
            'cpasskey_customer' => [
                'nullable',
                'string',
                'max:255',
                'required_if:bpasskey_customer_active,1',
                'regex:/^\d{6,}$/',
            ],
        ], [
            'cpasskey_unpaid.required_if' => 'Pass Key kelola pesanan belum dibayar wajib diisi saat diaktifkan.',
            'cpasskey_unpaid.regex' => 'Pass Key kelola pesanan belum dibayar harus berupa angka minimal 6 digit.',
            'cpasskey_paid.required_if' => 'Pass Key kelola pesanan sudah dibayar wajib diisi saat diaktifkan.',
            'cpasskey_paid.regex' => 'Pass Key kelola pesanan sudah dibayar harus berupa angka minimal 6 digit.',
            'cpasskey_discount.required_if' => 'Pass Key pemberian diskon wajib diisi saat diaktifkan.',
            'cpasskey_discount.regex' => 'Pass Key pemberian diskon harus berupa angka minimal 6 digit.',
            'cpasskey_customer.required_if' => 'Pass Key kelola pelanggan wajib diisi saat diaktifkan.',
            'cpasskey_customer.regex' => 'Pass Key kelola pelanggan harus berupa angka minimal 6 digit.',
        ]);

        $outletId = (int) $validated['nid_outlet'];

        $setting = MposPassKeySetting::firstOrNew([
            'nid_outlet' => $outletId,
        ]);

        $setting->fill([
            'bpasskey_unpaid_active' => $request->boolean('bpasskey_unpaid_active'),
            'cpasskey_unpaid' => $validated['cpasskey_unpaid'] ?? '000000',
            'bpasskey_paid_active' => $request->boolean('bpasskey_paid_active'),
            'cpasskey_paid' => $validated['cpasskey_paid'] ?? '000000',
            'bpasskey_discount_active' => $request->boolean('bpasskey_discount_active'),
            'cpasskey_discount' => $validated['cpasskey_discount'] ?? '000000',
            'bpasskey_customer_active' => $request->boolean('bpasskey_customer_active'),
            'cpasskey_customer' => $validated['cpasskey_customer'] ?? '000000',
        ]);
        $setting->save();

        return redirect()
            ->route('settings.pos.pass-key')
            ->with('success', 'Pengaturan POS Pass Key berhasil disimpan.');
    }
}
