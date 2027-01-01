@extends('layouts.app')

@section('title', 'Point Of Sales / Settings')
@section('custom_alerts', true)

@section('sub_header')
@include('settings.partials.pos_tabs', ['activeTab' => 'settings'])
@endsection

@section('content')
<div class="container-fluid py-2">
    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    @if($errors->has('cscope'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ $errors->first('cscope') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    @if($selectedOutletId <= 0)
    <div class="alert alert-warning py-2 small mb-3">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>
        Saat ini Anda berada pada mode <strong>Semua Outlet</strong>. Silakan pilih salah satu outlet pada dropdown di pojok kanan atas untuk mengatur Email Laporan outlet tersebut.
    </div>
    @else
    @php
        $departmentName = $selectedOutlet?->department?->cname;
        $hasDepartment = !empty($selectedOutlet?->nid_dept);
        $isDepartmentScope = $scope === \App\Models\MposReportEmailSetting::SCOPE_DEPARTMENT;
        $isActive = (bool) old('bactive', $setting?->bactive ?? false);
        $isMember = $type === \App\Models\MposReportEmailSetting::TYPE_MEMBER;
    @endphp
    <div class="row g-3">
        <div class="col-lg-3 col-xl-2">
            @include('settings.partials.pos_menu')
        </div>

        <div class="col-lg-9 col-xl-10">
            <div class="card olsera-panel-card">
                <div class="card-body p-4">
                    <ul class="nav nav-tabs report-email-tabs mb-4">
                        @foreach([
                            \App\Models\MposReportEmailSetting::TYPE_SALES => ['Email Laporan', 'bi-file-earmark-bar-graph'],
                            \App\Models\MposReportEmailSetting::TYPE_MEMBER => ['Email Data Member', 'bi-people'],
                        ] as $tabType => [$tabLabel, $tabIcon])
                        <li class="nav-item">
                            <a class="nav-link {{ $type === $tabType ? 'active' : '' }}" data-report-tab
                                @if($type === $tabType) aria-current="page" @endif
                                href="{{ route('settings.pos.report-email', ['tab' => strtolower($tabType)]) }}">
                                <i class="bi {{ $tabIcon }} me-1"></i>{{ $tabLabel }}
                            </a>
                        </li>
                        @endforeach
                    </ul>

                    <div class="mb-4">
                        <h5 class="fw-bold mb-1 text-dark">{{ $isMember ? 'Email Data Member' : 'Email Laporan' }}</h5>
                        <p class="text-muted small mb-0">
                            @if($isMember)
                                Rekap transaksi dan point member (pelanggan berkategori, tanpa pelanggan Umum) selama
                                satu bulan sebelumnya dikirim otomatis setiap tanggal 1 pukul 07:30.
                            @else
                                Laporan Penjualan Harian (ringkasan di badan email, serta Excel Rincian Penjualan dan Item Penjualan)
                                dikirim otomatis setiap pukul 07:00 untuk transaksi hari sebelumnya.
                            @endif
                        </p>
                    </div>

                    <form method="POST" action="{{ route('settings.pos.report-email.update') }}" id="report-email-form">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="nid_outlet" value="{{ $selectedOutletId }}">
                        <input type="hidden" name="emails_submitted" value="1">
                        <input type="hidden" name="ctype" value="{{ $type }}">

                        {{-- Mode pengiriman --}}
                        <div class="mb-4">
                            <label class="form-label fw-semibold small">Mode Pengiriman</label>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <input type="radio" class="btn-check" name="cscope" id="scope-outlet"
                                        value="{{ \App\Models\MposReportEmailSetting::SCOPE_OUTLET }}" {{ !$isDepartmentScope ? 'checked' : '' }}>
                                    <label for="scope-outlet" class="scope-card w-100 h-100">
                                        <span class="d-flex align-items-center gap-2 fw-semibold text-dark">
                                            <i class="bi bi-shop"></i> Per Outlet
                                        </span>
                                        <span class="d-block small text-muted mt-1">
                                            Satu email khusus untuk outlet <strong>{{ $selectedOutlet?->cname }}</strong>.
                                            Setiap outlet punya penerima sendiri.
                                        </span>
                                    </label>
                                </div>
                                <div class="col-md-6">
                                    <input type="radio" class="btn-check" name="cscope" id="scope-department"
                                        value="{{ \App\Models\MposReportEmailSetting::SCOPE_DEPARTMENT }}"
                                        {{ $isDepartmentScope ? 'checked' : '' }} {{ !$hasDepartment ? 'disabled' : '' }}>
                                    <label for="scope-department" class="scope-card w-100 h-100 {{ !$hasDepartment ? 'scope-card-disabled' : '' }}">
                                        <span class="d-flex align-items-center gap-2 fw-semibold text-dark">
                                            <i class="bi bi-diagram-3"></i> Per Departemen (Gabungan)
                                        </span>
                                        <span class="d-block small text-muted mt-1">
                                            @if($hasDepartment)
                                                Satu email gabungan untuk departemen <strong>{{ $departmentName }}</strong>
                                                ({{ $departmentOutlets->pluck('cname')->implode(', ') }}).
                                            @else
                                                Outlet ini belum memiliki departemen.
                                            @endif
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div id="scope-note-department" class="alert alert-info py-2 small mt-3 mb-0 {{ $isDepartmentScope ? '' : 'd-none' }}">
                                <i class="bi bi-info-circle me-1"></i>
                                Pengaturan penerima dan status di bawah ini berlaku untuk email gabungan <strong>seluruh outlet</strong>
                                di departemen {{ $departmentName }}. Penerima ini terpisah dari penerima Per Outlet:
                                masing-masing diatur dan dikirim sendiri-sendiri.
                            </div>
                            <div id="scope-note-outlet" class="text-muted small mt-3 {{ $isDepartmentScope ? 'd-none' : '' }}">
                                Pengaturan di bawah ini hanya berlaku untuk outlet <strong>{{ $selectedOutlet?->cname }}</strong>
                                dan terpisah dari email gabungan departemen.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Email Penerima</label>
                            <div id="recipient-chips" class="d-flex flex-wrap gap-2">
                                @foreach($recipients as $email)
                                <span class="badge bg-primary-subtle text-primary border recipient-chip d-inline-flex align-items-center gap-2 py-2 px-2">
                                    {{ $email }}
                                    <input type="hidden" name="emails[]" value="{{ $email }}">
                                    <button type="button" class="btn-close btn-close-sm recipient-remove" style="font-size: .6rem;" aria-label="Hapus"></button>
                                </span>
                                @endforeach
                            </div>
                            <div id="recipient-empty" class="text-muted small {{ count($recipients) ? 'd-none' : '' }}">Belum ada penerima.</div>
                            <div id="unsaved-hint" class="small text-warning-emphasis mt-2 d-none">
                                <i class="bi bi-exclamation-circle me-1"></i>Perubahan belum disimpan. Klik <strong>Simpan</strong> untuk menerapkannya.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="new_emails" class="form-label fw-semibold small">Tambah Email Penerima</label>
                            <textarea name="new_emails" id="new_emails" rows="2"
                                class="form-control @error('new_emails') is-invalid @enderror"
                                placeholder="nama@gmail.com, nama2@gmail.com">{{ old('new_emails') }}</textarea>
                            @error('new_emails')
                            <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text">Tuliskan email penerima "{{ $isMember ? 'Data Member' : 'Laporan Penjualan Harian' }}". Multi akun pisahkan dengan koma.</div>
                        </div>

                        <div class="d-flex align-items-center justify-content-between gap-3 py-3 border-top mt-4">
                            <div class="text-dark">{{ $isMember ? 'Setiap awal bulan sistem akan otomatis mengirimkan rekap transaksi member' : 'Setiap pagi sistem akan otomatis mengirimkan laporan penjualan harian' }}</div>
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                <span class="small fw-semibold" id="label-bactive">{{ $isActive ? 'Ya' : 'Tidak' }}</span>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="bactive" name="bactive" value="1"
                                        {{ $isActive ? 'checked' : '' }}
                                        style="width: 2.6em; height: 1.35em; cursor: pointer;">
                                </div>
                            </div>
                        </div>

                        <div class="mt-3 d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="bi bi-save me-1"></i> Simpan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

<style>
    .report-email-tabs .nav-link {
        color: #64748b;
        font-weight: 600;
    }

    .report-email-tabs .nav-link.active {
        color: #b63352;
        border-bottom: 2px solid #b63352;
    }

    #bactive:checked {
        background-color: #2563eb;
        border-color: #2563eb;
    }

    .scope-card {
        display: block;
        padding: 14px 16px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #fff;
        cursor: pointer;
        transition: border-color .15s, background-color .15s;
    }

    .scope-card:hover {
        border-color: #b63352;
    }

    .btn-check:checked + .scope-card {
        border-color: #b63352;
        background-color: #fff1f2;
        box-shadow: 0 0 0 1px #b63352 inset;
    }

    .scope-card-disabled {
        opacity: .6;
        cursor: not-allowed;
    }
</style>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const chips = document.getElementById('recipient-chips');
    const emptyHint = document.getElementById('recipient-empty');
    const unsavedHint = document.getElementById('unsaved-hint');
    const toggle = document.getElementById('bactive');
    const label = document.getElementById('label-bactive');

    function refreshEmptyHint() {
        emptyHint.classList.toggle('d-none', chips.querySelectorAll('.recipient-chip').length > 0);
    }

    chips.addEventListener('click', function (event) {
        const button = event.target.closest('.recipient-remove');
        if (!button) return;
        button.closest('.recipient-chip').remove();
        refreshEmptyHint();
        unsavedHint.classList.remove('d-none');
    });

    toggle.addEventListener('change', function () {
        label.textContent = this.checked ? 'Ya' : 'Tidak';
    });

    function hasUnsavedChanges() {
        return !unsavedHint.classList.contains('d-none')
            || document.getElementById('new_emails').value.trim() !== '';
    }

    document.querySelectorAll('[data-report-tab]:not(.active)').forEach(function (tab) {
        tab.addEventListener('click', function (event) {
            if (hasUnsavedChanges() && !confirm('Perubahan yang belum disimpan akan hilang. Lanjutkan berpindah tab?')) {
                event.preventDefault();
            }
        });
    });

    // Penerima Per Outlet dan Per Departemen disimpan terpisah, jadi berpindah mode memuat data mode tujuan.
    const currentScope = '{{ $scope }}';
    const reportEmailUrl = '{{ route('settings.pos.report-email') }}';
    document.querySelectorAll('input[name="cscope"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            if (hasUnsavedChanges() && !confirm('Perubahan yang belum disimpan akan hilang. Lanjutkan berpindah mode?')) {
                document.querySelector('input[name="cscope"][value="' + currentScope + '"]').checked = true;
                return;
            }

            window.location.href = reportEmailUrl + '?tab={{ strtolower($type) }}&scope=' + encodeURIComponent(this.value.toLowerCase());
        });
    });
});
</script>
@endpush
@endsection
