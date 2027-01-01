<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\MposOutlet;
use App\Models\MposReportEmailSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PosReportEmailController extends Controller
{
    public function index(Request $request): View
    {
        $selectedOutletId = TaxSettingWebController::resolveSelectedOutletId();
        $selectedOutlet = $selectedOutletId > 0 ? MposOutlet::with('department')->find($selectedOutletId) : null;
        $departmentId = (int) ($selectedOutlet?->nid_dept ?? 0);

        $type = strtoupper((string) old('ctype', $request->query('tab', ''))) === MposReportEmailSetting::TYPE_MEMBER
            ? MposReportEmailSetting::TYPE_MEMBER
            : MposReportEmailSetting::TYPE_SALES;

        $departmentSetting = $departmentId > 0 ? MposReportEmailSetting::getForDepartment($departmentId, $type) : null;
        $outletSetting = $selectedOutletId > 0 ? MposReportEmailSetting::getForOutlet($selectedOutletId, $type) : null;

        // Pengaturan per outlet dan per departemen berdiri sendiri; scope menentukan mana yang sedang diedit.
        $requestedScope = strtoupper((string) old('cscope', $request->query('scope', '')));
        $scope = ($requestedScope === MposReportEmailSetting::SCOPE_DEPARTMENT && $departmentId > 0)
            ? MposReportEmailSetting::SCOPE_DEPARTMENT
            : MposReportEmailSetting::SCOPE_OUTLET;

        $setting = $scope === MposReportEmailSetting::SCOPE_DEPARTMENT ? $departmentSetting : $outletSetting;

        $departmentOutlets = $departmentId > 0
            ? MposOutlet::where('nid_dept', $departmentId)->orderBy('cname')->get()
            : collect();

        // Setelah validasi gagal, daftar chip yang dikirim (termasuk yang sudah dikosongkan) harus dipertahankan.
        $recipients = old('emails_submitted')
            ? (array) old('emails', [])
            : ($setting?->recipientList() ?? []);

        return view('settings.pos_report_email', compact(
            'selectedOutletId',
            'selectedOutlet',
            'setting',
            'type',
            'scope',
            'departmentOutlets',
            'recipients'
        ));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nid_outlet' => 'required|integer|exists:mpos_outlet,nid',
            'ctype' => ['required', Rule::in([MposReportEmailSetting::TYPE_SALES, MposReportEmailSetting::TYPE_MEMBER])],
            'cscope' => ['required', Rule::in([MposReportEmailSetting::SCOPE_OUTLET, MposReportEmailSetting::SCOPE_DEPARTMENT])],
            'emails_submitted' => 'nullable',
            'emails' => 'nullable|array',
            'emails.*' => 'string',
            'new_emails' => 'nullable|string|max:2000',
            'bactive' => 'nullable|boolean',
        ]);

        $outlet = MposOutlet::findOrFail((int) $validated['nid_outlet']);
        $scope = $validated['cscope'];
        $type = $validated['ctype'];

        if ($scope === MposReportEmailSetting::SCOPE_DEPARTMENT && empty($outlet->nid_dept)) {
            return back()
                ->withInput()
                ->withErrors(['cscope' => 'Outlet ini belum memiliki departemen, gunakan mode Per Outlet.']);
        }

        $emails = MposReportEmailSetting::parseEmails(
            implode(',', $validated['emails'] ?? []).','.($validated['new_emails'] ?? '')
        );

        $invalid = array_values(array_filter($emails, function (string $email): bool {
            return Validator::make(['email' => $email], ['email' => 'email:rfc|max:191'])->fails();
        }));

        if ($invalid !== []) {
            return back()
                ->withInput()
                ->withErrors(['new_emails' => 'Format email tidak valid: '.implode(', ', $invalid)]);
        }

        $isActive = $request->boolean('bactive');

        if ($isActive && $emails === []) {
            return back()
                ->withInput()
                ->withErrors(['new_emails' => 'Isi minimal 1 email penerima, atau matikan pengiriman laporan.']);
        }

        $values = [
            'cemails' => implode(',', $emails),
            'bactive' => $isActive,
        ];

        DB::transaction(function () use ($type, $scope, $outlet, $values): void {
            if ($scope === MposReportEmailSetting::SCOPE_DEPARTMENT) {
                MposReportEmailSetting::updateOrCreate(
                    ['ctype' => $type, 'cscope' => MposReportEmailSetting::SCOPE_DEPARTMENT, 'nid_dept' => (int) $outlet->nid_dept],
                    $values + ['nid_outlet' => null]
                );

                return;
            }

            MposReportEmailSetting::updateOrCreate(
                ['ctype' => $type, 'cscope' => MposReportEmailSetting::SCOPE_OUTLET, 'nid_outlet' => (int) $outlet->nid],
                $values + ['nid_dept' => null]
            );
        });

        return redirect()
            ->route('settings.pos.report-email', ['tab' => strtolower($type), 'scope' => strtolower($scope)])
            ->with('success', $type === MposReportEmailSetting::TYPE_MEMBER
                ? 'Pengaturan Email Data Member berhasil disimpan.'
                : 'Pengaturan Email Laporan berhasil disimpan.');
    }
}
