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

    @if($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    @if($selectedOutletId <= 0)
    <div class="alert alert-warning py-2 small mb-3">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>
        Saat ini Anda berada pada mode <strong>Semua Outlet</strong>. Silakan pilih salah satu outlet pada dropdown di pojok kanan atas untuk mengatur POS Pass Key outlet tersebut.
    </div>
    @else
    <div class="row g-3">
        <!-- Menu Kiri -->
        <div class="col-lg-3 col-xl-2">
            @include('settings.partials.pos_menu')
        </div>

        <!-- Panel Kanan -->
        <div class="col-lg-9 col-xl-10">
            <div class="card olsera-panel-card">
                <div class="card-body p-4">
                    <div class="mb-4">
                        <h5 class="fw-bold mb-1 text-dark">POS Pass Key</h5>
                        <p class="text-muted small mb-0">
                            Pass Key berupa kombinasi angka, minimal 6 digit, untuk memberikan otoritas aksi di POS
                        </p>
                    </div>

                    @php
                        $passKeyItems = [
                            [
                                'toggle_name' => 'bpasskey_unpaid_active',
                                'input_name' => 'cpasskey_unpaid',
                                'icon' => 'bi-bag-dash',
                                'title' => 'Pass Key kelola pesanan yg belum dibayar',
                                'desc' => 'Seperti mengubah qty item, menghapus item / biaya, atau batalkan pesanan',
                                'active' => (bool) old('bpasskey_unpaid_active', $setting?->bpasskey_unpaid_active ?? false),
                                'value' => old('cpasskey_unpaid', $setting?->cpasskey_unpaid ?? '000000'),
                            ],
                            [
                                'toggle_name' => 'bpasskey_paid_active',
                                'input_name' => 'cpasskey_paid',
                                'icon' => 'bi-bag-check',
                                'title' => 'Pass Key kelola pesanan yg sudah dibayar',
                                'desc' => 'Seperti mengubah qty item, menghapus item / biaya, atau batalkan pesanan, edit / tambah printer, edit mode pelayan, buka laci kas',
                                'active' => (bool) old('bpasskey_paid_active', $setting?->bpasskey_paid_active ?? false),
                                'value' => old('cpasskey_paid', $setting?->cpasskey_paid ?? '000000'),
                            ],
                            [
                                'toggle_name' => 'bpasskey_discount_active',
                                'input_name' => 'cpasskey_discount',
                                'icon' => 'bi-tag',
                                'title' => 'Pass Key pemberian diskon',
                                'desc' => 'Berlaku untuk diskon item atau pesanan',
                                'active' => (bool) old('bpasskey_discount_active', $setting?->bpasskey_discount_active ?? false),
                                'value' => old('cpasskey_discount', $setting?->cpasskey_discount ?? '000000'),
                            ],
                            [
                                'toggle_name' => 'bpasskey_customer_active',
                                'input_name' => 'cpasskey_customer',
                                'icon' => 'bi-people',
                                'title' => 'Pass Key kelola pelanggan',
                                'desc' => 'Seperti menambah, ubah, dan hapus data pelanggan',
                                'active' => (bool) old('bpasskey_customer_active', $setting?->bpasskey_customer_active ?? false),
                                'value' => old('cpasskey_customer', $setting?->cpasskey_customer ?? '000000'),
                            ],
                        ];
                    @endphp

                    <form method="POST" action="{{ route('settings.pos.pass-key.update') }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="nid_outlet" value="{{ $selectedOutletId }}">

                        <div class="d-flex flex-column gap-4">
                            @foreach($passKeyItems as $item)
                            <div class="passkey-row">
                                <div class="d-flex align-items-start justify-content-between gap-3 mb-2">
                                    <div class="d-flex align-items-start gap-3">
                                        <div class="passkey-icon text-secondary mt-1">
                                            <i class="bi {{ $item['icon'] }} fs-5"></i>
                                        </div>
                                        <div>
                                            <div class="fw-semibold text-dark">{{ $item['title'] }}</div>
                                            <div class="text-muted small">{{ $item['desc'] }}</div>
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                        <span class="small fw-semibold passkey-status-label {{ $item['active'] ? 'text-dark' : 'text-muted' }}"
                                              id="label-{{ $item['toggle_name'] }}">
                                            {{ $item['active'] ? 'Aktif' : 'Non-aktif' }}
                                        </span>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input passkey-toggle"
                                                   type="checkbox"
                                                   role="switch"
                                                   id="{{ $item['toggle_name'] }}"
                                                   name="{{ $item['toggle_name'] }}"
                                                   value="1"
                                                   data-label-id="label-{{ $item['toggle_name'] }}"
                                                   {{ $item['active'] ? 'checked' : '' }}
                                                   style="width: 2.6em; height: 1.35em; cursor: pointer;">
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-2">
                                    <div class="input-group">
                                        <input type="password"
                                               name="{{ $item['input_name'] }}"
                                               value="{{ $item['value'] }}"
                                               autocomplete="new-password"
                                               inputmode="numeric"
                                               pattern="[0-9]*"
                                               minlength="6"
                                               maxlength="20"
                                               placeholder="Masukkan minimal 6 digit angka"
                                               class="form-control passkey-numeric-input @error($item['input_name']) is-invalid @enderror">
                                        <button type="button"
                                                class="btn btn-outline-secondary passkey-eye"
                                                title="Tampilkan / sembunyikan Pass Key"
                                                aria-label="Tampilkan atau sembunyikan Pass Key">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                        @error($item['input_name'])
                                        <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            @endforeach
                        </div>

                        <div class="mt-4 pt-3 border-top d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="bi bi-save me-1"></i> Simpan POS Pass Key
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
    .passkey-icon {
        width: 28px;
        text-align: center;
    }
    .passkey-toggle:checked {
        background-color: #2563eb;
        border-color: #2563eb;
    }
</style>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.passkey-toggle').forEach(function (toggle) {
        toggle.addEventListener('change', function () {
            const labelEl = document.getElementById(this.dataset.labelId);
            if (!labelEl) return;
            if (this.checked) {
                labelEl.textContent = 'Aktif';
                labelEl.classList.remove('text-muted');
                labelEl.classList.add('text-dark');
            } else {
                labelEl.textContent = 'Non-aktif';
                labelEl.classList.remove('text-dark');
                labelEl.classList.add('text-muted');
            }
        });
    });

    document.querySelectorAll('.passkey-numeric-input').forEach(function (input) {
        input.addEventListener('input', function () {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    });

    document.querySelectorAll('.passkey-eye').forEach(function (button) {
        const input = button.closest('.input-group').querySelector('input');
        const icon = button.querySelector('i');

        button.addEventListener('click', function () {
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    });
});
</script>
@endpush
@endsection
