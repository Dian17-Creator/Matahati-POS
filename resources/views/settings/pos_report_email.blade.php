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

    @if($selectedOutletId <= 0)
    <div class="alert alert-warning py-2 small mb-3">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>
        Saat ini Anda berada pada mode <strong>Semua Outlet</strong>. Silakan pilih salah satu outlet pada dropdown di pojok kanan atas untuk mengatur Email Laporan outlet tersebut.
    </div>
    @else
    <div class="row g-3">
        <div class="col-lg-3 col-xl-2">
            @include('settings.partials.pos_menu')
        </div>

        <div class="col-lg-9 col-xl-10">
            <div class="card olsera-panel-card">
                <div class="card-body p-4">
                    <div class="mb-4">
                        <h5 class="fw-bold mb-1 text-dark">Email Laporan</h5>
                        <p class="text-muted small mb-0">
                            Outlet: <strong>{{ $selectedOutlet?->cname }}</strong>.
                            Laporan Rincian Penjualan (Excel) dikirim otomatis setiap pukul 07:00 untuk transaksi hari sebelumnya.
                        </p>
                    </div>

                    <form method="POST" action="{{ route('settings.pos.report-email.update') }}" id="report-email-form">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="nid_outlet" value="{{ $selectedOutletId }}">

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
                        </div>

                        <div class="mb-3">
                            <label for="new_emails" class="form-label fw-semibold small">Tambah Email Penerima</label>
                            <textarea name="new_emails" id="new_emails" rows="2"
                                class="form-control @error('new_emails') is-invalid @enderror"
                                placeholder="nama@gmail.com, nama2@gmail.com">{{ old('new_emails') }}</textarea>
                            @error('new_emails')
                            <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text">Tuliskan email penerima "Laporan Rincian Penjualan". Multi akun pisahkan dengan koma.</div>
                        </div>

                        <div class="d-flex align-items-center justify-content-between gap-3 py-3 border-top mt-4">
                            <div class="text-dark">Setiap pagi sistem akan otomatis mengirimkan laporan rincian penjualan</div>
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                <span class="small fw-semibold" id="label-bactive">
                                    {{ old('bactive', $setting?->bactive ?? false) ? 'Ya' : 'Tidak' }}
                                </span>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="bactive" name="bactive" value="1"
                                        {{ old('bactive', $setting?->bactive ?? false) ? 'checked' : '' }}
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
    #bactive:checked {
        background-color: #2563eb;
        border-color: #2563eb;
    }
</style>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const chips = document.getElementById('recipient-chips');
    const emptyHint = document.getElementById('recipient-empty');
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
    });

    toggle.addEventListener('change', function () {
        label.textContent = this.checked ? 'Ya' : 'Tidak';
    });
});
</script>
@endpush
@endsection
