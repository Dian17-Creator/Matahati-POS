<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\MposOutlet;
use App\Models\MposReportEmailSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class PosReportEmailController extends Controller
{
    public function index(): View
    {
        $selectedOutletId = TaxSettingWebController::resolveSelectedOutletId();
        $selectedOutlet = $selectedOutletId > 0 ? MposOutlet::find($selectedOutletId) : null;
        $setting = $selectedOutletId > 0 ? MposReportEmailSetting::getForOutlet($selectedOutletId) : null;

        $recipients = old('emails', $setting?->recipientList() ?? []);

        return view('settings.pos_report_email', compact(
            'selectedOutletId',
            'selectedOutlet',
            'setting',
            'recipients'
        ));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nid_outlet' => 'required|integer|exists:mpos_outlet,nid',
            'emails' => 'nullable|array',
            'emails.*' => 'string',
            'new_emails' => 'nullable|string|max:2000',
            'bactive' => 'nullable|boolean',
        ]);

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

        MposReportEmailSetting::updateOrCreate(
            ['nid_outlet' => (int) $validated['nid_outlet']],
            [
                'cemails' => implode(',', $emails),
                'bactive' => $isActive,
            ]
        );

        return redirect()
            ->route('settings.pos.report-email')
            ->with('success', 'Pengaturan Email Laporan berhasil disimpan.');
    }
}
