@extends('layouts.app')

@section('title', 'Detail Voucher - ' . $voucher->ckode)

@section('content')
@php
    $isActive = in_array(strtolower((string) $voucher->cstatus), ['active', '1', 'aktif'], true);
    $startInEditMode = $canModifyData && $errors->any();
    $voucherCustTypeNames = $voucher->custTypes
        ->pluck('cname')
        ->filter()
        ->unique(fn ($name) => mb_strtoupper(trim((string) $name)))
        ->values();
    $voucherCategoryNames = $voucher->grpProducts
        ->pluck('cname')
        ->filter()
        ->unique(fn ($name) => mb_strtoupper(trim((string) $name)))
        ->values();
    $voucherProductNames = $voucher->products
        ->pluck('cname')
        ->filter()
        ->unique(fn ($name) => mb_strtoupper(trim((string) $name)))
        ->values();
    $voucherComboNames = $voucher->comboProducts
        ->pluck('cname')
        ->filter()
        ->unique(fn ($name) => mb_strtoupper(trim((string) $name)))
        ->values();
@endphp

<div id="voucherViewMode" class="px-lg-4 px-2 {{ $startInEditMode ? 'd-none' : '' }}">
<div class="row g-3">
    <!-- Left Column: Rincian Diskon -->
    <div class="col-lg-8">
        <div class="card olsera-panel-card h-100 d-flex flex-column justify-content-between">
            <div>
                <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                    <h5 class="mb-0 fw-semibold">Rincian Diskon</h5>
                    <div class="d-flex gap-2">
                        <a href="{{ route('vouchers.index') }}" class="btn btn-light border btn-sm px-3">
                            Kembali
                        </a>
                        @if($canModifyData)
                        <button type="button" class="btn btn-primary btn-sm px-3" id="btnEnterInlineEdit">
                            <i class="bi bi-pencil me-1"></i> Ubah
                        </button>
                        @endif
                    </div>
                </div>

                <div class="card-body p-4">
                    <div class="row g-4 align-items-start">
                        <!-- Info Kolom 1 -->
                        <div class="col-md-4">
                            <div class="mb-3">
                                <div class="text-muted small">Kode</div>
                                <div class="fw-semibold">{{ $voucher->ckode }}</div>
                            </div>
                            <div class="mb-3">
                                <div class="text-muted small">Outlet</div>
                                <div class="fw-semibold">
                                    {{ $voucher->nid_outlet && $voucher->outlet ? $voucher->outlet->cname : 'Semua Outlet' }}
                                </div>
                            </div>
                            <div class="mb-3">
                                <div class="text-muted small">Min. Total Harga Pesanan</div>
                                <div class="fw-semibold">IDR {{ number_format((float) ($voucher->nmin_spend ?? 0), 0, ',', '.') }}</div>
                            </div>
                            <div class="mb-3">
                                <div class="text-muted small">Tanggal Aktif</div>
                                <div class="fw-semibold">{{ $voucher->dstart ? \Carbon\Carbon::parse($voucher->dstart)->format('Y-m-d') : '-' }}</div>
                            </div>
                            <div class="mb-3">
                                <div class="text-muted small">Tanggal Berakhir</div>
                                <div class="fw-semibold">
                                    {{ $voucher->dend ? \Carbon\Carbon::parse($voucher->dend)->format('Y-m-d') : 'Tidak ada kadaluarsa' }}
                                </div>
                            </div>
                            <div class="mb-0">
                                <div class="text-muted small">Deskripsi</div>
                                <div class="fw-semibold">{{ $voucher->cdesc ?: '-' }}</div>
                            </div>
                        </div>

                        <!-- Info Kolom 2 -->
                        <div class="col-md-4">
                            <div class="mb-3">
                                <div class="text-muted small">Status</div>
                                <div>
                                    @if($isActive)
                                    <span class="badge bg-success">Aktif</span>
                                    @else
                                    <span class="badge bg-secondary">{{ $voucher->cstatus }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="mb-3">
                                <div class="text-muted small">Penggunaan Tidak Terbatas?</div>
                                <div class="fw-semibold {{ is_null($voucher->nqty) ? 'text-success' : 'text-warning' }}">
                                    {{ is_null($voucher->nqty) ? 'Ya' : 'Tidak' }}
                                </div>
                            </div>
                            <div class="mb-3">
                                <div class="text-muted small">Kuota / Terpakai</div>
                                <div class="fw-semibold">
                                    {{ $voucher->nredeem ?? 0 }} / {{ is_null($voucher->nqty) ? 'Unlimited' : $voucher->nqty }}
                                </div>
                            </div>
                            <div class="mb-0">
                                <div class="text-muted small">Jenis Diskon</div>
                                <div class="fw-semibold">
                                    @if($voucher->ndisc_percent > 0)
                                    Persentase ({{ floatval($voucher->ndisc_percent) }}%)
                                    @elseif($voucher->ndisc_amount > 0)
                                    Nominal (IDR {{ number_format((float) $voucher->ndisc_amount, 0, ',', '.') }})
                                    @else
                                    -
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- Coupon Badge Kolom 3 -->
                        <div class="col-md-4 d-flex justify-content-md-end">
                            <div class="text-white text-center px-4 py-3 shadow-sm" style="background-color: #e53935; border-radius: 10px; min-width: 170px;">
                                <div class="fw-semibold mb-1" style="font-size: 0.95rem;">{{ $voucher->ckode }}</div>
                                <div class="fw-bold" style="font-size: 1.5rem; line-height: 1.2;">
                                    @if($voucher->ndisc_percent > 0)
                                    {{ floatval($voucher->ndisc_percent) }}% OFF
                                    @elseif($voucher->ndisc_amount > 0)
                                    IDR {{ number_format((float) $voucher->ndisc_amount, 0, ',', '.') }}
                                    @else
                                    -
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @if($canModifyData)
            <div class="card-footer bg-white border-top py-3 px-4">
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteVoucherModal">
                    <i class="bi bi-trash me-1"></i> Hapus
                </button>
            </div>
            @endif
        </div>
    </div>

    <!-- Right Column: Aturan Diskon -->
    <div class="col-lg-4">
        <div class="card olsera-panel-card h-100">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-semibold">Aturan Diskon</h5>
            </div>
            <div class="card-body p-4">
                <!-- Tipe Pelanggan -->
                <div class="mb-4">
                    <div class="d-flex align-items-center text-muted small mb-2">
                        <i class="bi bi-check2 me-2 text-primary"></i>
                        <span>Berlaku untuk tipe pelanggan:</span>
                    </div>
                    @if($voucherCustTypeNames->isEmpty())
                    <div class="d-flex align-items-center px-3 py-2 rounded" style="background-color: #edf7ed; color: #2e7d32; font-size: 0.9rem;">
                        <i class="bi bi-check-circle-fill me-2"></i>
                        <span>Berlaku untuk semua tipe pelanggan</span>
                    </div>
                    @else
                    <div class="list-group list-group-flush border rounded overflow-hidden">
                        @foreach($voucherCustTypeNames as $idx => $typeName)
                        <div class="list-group-item border-0 py-2 px-3 fw-semibold {{ $idx % 2 === 1 ? 'bg-light' : 'bg-white' }}" style="font-size: 0.9rem;">
                            {{ $typeName }}
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>

                <!-- Grup Produk -->
                <div class="mb-4">
                    <div class="d-flex align-items-center text-muted small mb-2">
                        <i class="bi bi-check2 me-2 text-primary"></i>
                        <span>Berlaku untuk grup produk:</span>
                    </div>
                    @if($voucherCategoryNames->isEmpty())
                    <div class="d-flex align-items-center px-3 py-2 rounded" style="background-color: #edf7ed; color: #2e7d32; font-size: 0.9rem;">
                        <i class="bi bi-check-circle-fill me-2"></i>
                        <span>Berlaku untuk semua grup produk</span>
                    </div>
                    @else
                    <div class="list-group list-group-flush border rounded overflow-hidden">
                        @foreach($voucherCategoryNames as $idx => $catName)
                        <div class="list-group-item border-0 py-2 px-3 fw-semibold {{ $idx % 2 === 1 ? 'bg-light' : 'bg-white' }}" style="font-size: 0.9rem;">
                            {{ $catName }}
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>

                <!-- Produk -->
                <div class="mb-4">
                    <div class="d-flex align-items-center text-muted small mb-2">
                        <i class="bi bi-check2 me-2 text-primary"></i>
                        <span>Berlaku untuk produk:</span>
                    </div>
                    @if($voucherProductNames->isEmpty())
                    <div class="d-flex align-items-center px-3 py-2 rounded" style="background-color: #edf7ed; color: #2e7d32; font-size: 0.9rem;">
                        <i class="bi bi-check-circle-fill me-2"></i>
                        <span>Berlaku untuk semua produk</span>
                    </div>
                    @else
                    <div class="list-group list-group-flush border rounded overflow-hidden" style="max-height: 320px; overflow-y: auto;">
                        @foreach($voucherProductNames as $idx => $prodName)
                        <div class="list-group-item border-0 py-2 px-3 fw-semibold {{ $idx % 2 === 1 ? 'bg-light' : 'bg-white' }}" style="font-size: 0.9rem;">
                            {{ $prodName }}
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>

                <!-- Paket Produk -->
                <div class="mb-0">
                    <div class="d-flex align-items-center text-muted small mb-2">
                        <i class="bi bi-check2 me-2 text-primary"></i>
                        <span>Berlaku untuk paket produk:</span>
                    </div>
                    @if($voucherComboNames->isEmpty())
                    <div class="d-flex align-items-center px-3 py-2 rounded" style="background-color: #edf7ed; color: #2e7d32; font-size: 0.9rem;">
                        <i class="bi bi-check-circle-fill me-2"></i>
                        <span>Berlaku untuk semua paket produk</span>
                    </div>
                    @else
                    <div class="list-group list-group-flush border rounded overflow-hidden" style="max-height: 280px; overflow-y: auto;">
                        @foreach($voucherComboNames as $idx => $comboName)
                        <div class="list-group-item border-0 py-2 px-3 fw-semibold {{ $idx % 2 === 1 ? 'bg-light' : 'bg-white' }}" style="font-size: 0.9rem;">
                            {{ $comboName }}
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
</div>

@if($canModifyData)
<div id="voucherEditMode" class="{{ $startInEditMode ? '' : 'd-none' }}">
    <form action="{{ route('vouchers.update', $voucher->nid) }}" method="POST">
        @csrf
        @method('PUT')
        @include('vouchers._form', ['voucher' => $voucher, 'inlineCancel' => true])
    </form>
</div>
@endif

@if($canModifyData)
<!-- Delete Modal -->
<div class="modal fade" id="deleteVoucherModal" tabindex="-1" aria-labelledby="deleteVoucherModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="deleteVoucherModalLabel">Konfirmasi Hapus</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center py-4">
                <i class="bi bi-exclamation-circle text-danger mb-3" style="font-size: 3rem;"></i>
                <h5 class="mb-3">Apakah anda ingin menghapus voucher <strong>{{ $voucher->ckode }}</strong>?</h5>
                <p class="text-muted mb-0">Tindakan ini tidak dapat dibatalkan.</p>
            </div>
            <div class="modal-footer bg-light justify-content-center">
                <form action="{{ route('vouchers.destroy', $voucher->nid) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger px-4">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@if($canModifyData)
@push('scripts')
<script>
    document.addEventListener("DOMContentLoaded", function() {
        var viewMode = document.getElementById('voucherViewMode');
        var editMode = document.getElementById('voucherEditMode');
        var btnEdit = document.getElementById('btnEnterInlineEdit');

        if (btnEdit && viewMode && editMode) {
            btnEdit.addEventListener('click', function() {
                viewMode.classList.add('d-none');
                editMode.classList.remove('d-none');
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        }

        document.querySelectorAll('.js-cancel-inline-edit').forEach(function(btn) {
            btn.addEventListener('click', function() {
                if (viewMode && editMode) {
                    editMode.classList.add('d-none');
                    viewMode.classList.remove('d-none');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            });
        });
    });
</script>
@endpush
@endif
