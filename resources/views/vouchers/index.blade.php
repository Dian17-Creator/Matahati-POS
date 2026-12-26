@extends('layouts.app')

@section('title', 'Voucher')

@section('content')
@if(session('voucher_import_results'))
@php $result = session('voucher_import_results'); @endphp
<div class="alert alert-info alert-dismissible fade show shadow-sm" role="alert">
    <h6 class="alert-heading">Hasil Import Voucher</h6>
    <div>Berhasil: <strong>{{ $result['imported'] }}</strong> &bull; Kode sudah ada (dilewati): <strong>{{ $result['existing'] }}</strong> &bull; Kadaluarsa (dilewati): <strong>{{ $result['expired'] }}</strong> &bull; Gagal: <strong>{{ $result['failed'] }}</strong></div>
    @if(count($result['errors']) > 0)
    <ul class="small text-danger mt-2 mb-0" style="max-height: 200px; overflow-y: auto;">
        @foreach($result['errors'] as $error)
        <li>{{ $error }}</li>
        @endforeach
    </ul>
    @endif
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

<div class="card olsera-panel-card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <h5 class="mb-0">Daftar Voucher</h5>
        @if($canModifyData)
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#importVoucherModal">
                <i class="bi bi-file-earmark-excel"></i> Import Data
            </button>
            <a href="{{ route('vouchers.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg"></i> Tambah Baru
            </a>
        </div>
        @endif
    </div>
    <div class="card-body p-3">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0">
                <thead class="table-light text-secondary">
                    <tr>
                        <th class="text-center py-3 ps-4">Kode</th>
                        <th class="text-center py-3 ps-4">Outlet</th>
                        <th class="text-center py-3 ps-4">Deskripsi</th>
                        <th class="text-center py-3 ps-4">Periode</th>
                        <th class="text-center py-3 ps-4">Kuota / Terpakai</th>
                        <th class="text-center py-3 ps-4">Diskon</th>
                        <th class="text-center py-3 ps-4">Status</th>
                        <th width="14%" class="text-center py-3 pe-4">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($vouchers as $voucher)
                    @php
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
                    @endphp
                    <tr>
                        <td class="ps-4">
                            <a href="{{ route('vouchers.show', $voucher->nid) }}" class="d-flex align-items-center py-1 text-decoration-none">
                                <div class="bg-primary bg-opacity-10 text-primary rounded-circle p-2 me-2 d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;">
                                    <i class="bi bi-ticket-perforated fs-5"></i>
                                </div>
                                <span class="fw-bold text-primary">{{ $voucher->ckode }}</span>
                            </a>
                        </td>
                        <td class="text-center">
                            @if($voucher->nid_outlet && $voucher->outlet)
                            <span class="badge bg-info bg-opacity-10 text-info border border-info-subtle">{{ $voucher->outlet->cname }}</span>
                            @else
                            <span class="badge bg-light text-secondary border">Semua Outlet</span>
                            @endif
                        </td>
                        <td>{{ \Illuminate\Support\Str::limit($voucher->cdesc, 30) }}</td>
                        <td>
                            <small class="d-block">{{ \Carbon\Carbon::parse($voucher->dstart)->format('d M Y') }}</small>
                            <small class="d-block text-muted">
                                s/d {{ $voucher->dend ? \Carbon\Carbon::parse($voucher->dend)->format('d M Y') : 'Tidak ada kadaluarsa' }}
                            </small>
                        </td>
                        <td>
                            @if(is_null($voucher->nqty))
                            <div class="progress" style="height: 6px; width: 80px;" title="{{ $voucher->nredeem ?? 0 }} / - Terpakai">
                                <div class="progress-bar bg-success" role="progressbar" style="width: 0%;"></div>
                            </div>
                            <small class="text-muted">{{ $voucher->nredeem ?? 0 }} / -</small>
                            @else
                            <div class="progress" style="height: 6px; width: 80px;" title="{{ $voucher->nredeem ?? 0 }} / {{ $voucher->nqty }} Terpakai">
                                @php $pct = $voucher->nqty > 0 ? min(100, (($voucher->nredeem ?? 0) / $voucher->nqty) * 100) : 0; @endphp
                                <div class="progress-bar {{ $pct >= 100 ? 'bg-danger' : 'bg-success' }}" role="progressbar" @style(['width: ' . $pct . ' %'])></div>
                            </div>
                            <small class="text-muted">{{ $voucher->nredeem ?? 0 }} / {{ $voucher->nqty }}</small>
                            @endif
                        </td>
                        <td>
                            @if($voucher->ndisc_percent > 0)
                            <span class="badge bg-warning text-dark">{{ floatval($voucher->ndisc_percent) }}% OFF</span>
                            @elseif($voucher->ndisc_amount > 0)
                            <span class="badge bg-warning text-dark">Rp {{ number_format($voucher->ndisc_amount, 0, ',', '.') }} OFF</span>
                            @else
                            -
                            @endif
                        </td>
                        <td>
                            @if($voucher->cstatus == 'Active' || $voucher->cstatus == '1' || strtolower($voucher->cstatus) == 'aktif')
                            <span class="badge bg-success">{{ $voucher->cstatus }}</span>
                            @else
                            <span class="badge bg-secondary">{{ $voucher->cstatus }}</span>
                            @endif
                        </td>
                        <td class="text-center pe-4">
                            <div class="d-flex justify-content-center gap-2">
                                <a href="{{ route('vouchers.show', $voucher->nid) }}" class="btn btn-sm text-secondary rounded-circle shadow-sm border d-flex align-items-center justify-content-center" style="width: 32px; height: 32px; background: #fff;" title="Detail">
                                    <i class="bi bi-eye"></i>
                                </a>
                                @if($canModifyData)
                                <a href="{{ route('vouchers.edit', $voucher->nid) }}" class="btn btn-sm text-primary rounded-circle shadow-sm border d-flex align-items-center justify-content-center" style="width: 32px; height: 32px; background: #fff;" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <button type="button" class="btn btn-sm text-danger rounded-circle shadow-sm border" style="width: 32px; height: 32px; background: #fff;" data-bs-toggle="modal" data-bs-target="#deleteModal{{ $voucher->nid }}" title="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
                                @endif
                            </div>
                        </td>
                    </tr>

                    @if($canModifyData)
                    <!-- Delete Modal -->
                    <div class="modal fade" id="deleteModal{{ $voucher->nid }}" tabindex="-1" aria-labelledby="deleteModalLabel{{ $voucher->nid }}" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content border-0 shadow">
                                <div class="modal-header bg-danger text-white">
                                    <h5 class="modal-title" id="deleteModalLabel{{ $voucher->nid }}">Konfirmasi Hapus</h5>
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
                    @empty
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">Tidak ada data voucher.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($vouchers->hasPages())
        <div class="d-flex justify-content-end mt-3">
            {{ $vouchers->links('pagination::bootstrap-5') }}
        </div>
        @endif
    </div>
</div>

@if($canModifyData)
<div class="modal fade" id="importVoucherModal" tabindex="-1" aria-labelledby="importVoucherModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="importVoucherModalLabel">Import Voucher</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('vouchers.import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <div class="form-label">Outlet tujuan</div>
                        @foreach($outlets as $outlet)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="outlet_ids[]" value="{{ $outlet->nid }}" id="importOutlet{{ $outlet->nid }}" @checked($selectedOutletId == $outlet->nid)>
                            <label class="form-check-label" for="importOutlet{{ $outlet->nid }}">{{ $outlet->cname }}</label>
                        </div>
                        @endforeach
                    </div>
                    <div class="mb-3">
                        <label for="importVoucherFile" class="form-label">File ekspor voucher Olsera (CSV atau Excel)</label>
                        <input type="file" class="form-control" name="file" id="importVoucherFile" accept=".csv,.xlsx,.xls" required>
                        <div class="form-text">Voucher dilewati bila kodenya sudah ada, atau ada produk yang tidak ditemukan di outlet tujuan.</div>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="include_expired" value="1" id="importIncludeExpired">
                        <label class="form-check-label" for="importIncludeExpired">Ikutkan voucher kadaluarsa</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success">Import</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection