@extends('layouts.app')

@section('title', 'Loyalty Point')

@section('content')
<div class="card olsera-panel-card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <h5 class="mb-0">Penukaran Poin</h5>
        @if($canModifyData)
        <button type="button" class="btn btn-primary btn-sm js-reward-add">
            <i class="bi bi-plus-lg"></i> Tambah Reward
        </button>
        @endif
    </div>
    <div class="card-body p-3">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0">
                <thead class="table-light text-secondary">
                    <tr>
                        <th class="py-3 ps-4">Reward</th>
                        <th class="text-center py-3">Poin</th>
                        <th class="text-center py-3">Outlet</th>
                        <th class="text-center py-3">Status</th>
                        <th width="12%" class="text-center py-3 pe-4">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rewards as $reward)
                    <tr>
                        <td class="ps-4">
                            <div class="d-flex align-items-center py-1">
                                @if($reward->ctype === \App\Models\MposLoyaltyReward::TYPE_DISCOUNT)
                                <div class="bg-danger bg-opacity-10 text-danger rounded-circle p-2 me-2 d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;">
                                    <i class="bi bi-tag-fill fs-6"></i>
                                </div>
                                @else
                                <div class="bg-success bg-opacity-10 text-success rounded-circle p-2 me-2 d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;">
                                    <i class="bi bi-gift-fill fs-6"></i>
                                </div>
                                @endif
                                <div>
                                    <div class="fw-semibold">{{ $reward->cname }}</div>
                                    <small class="text-muted">
                                        @if($reward->ctype === \App\Models\MposLoyaltyReward::TYPE_DISCOUNT)
                                            Diskon
                                            {{ $reward->cdiscount_type === \App\Models\MposLoyaltyReward::DISCOUNT_PERCENT
                                                ? floatval($reward->ndiscount_value) . '%'
                                                : 'Rp ' . number_format($reward->ndiscount_value, 0, ',', '.') }}
                                        @else
                                            Gratis {{ floatval($reward->nproduct_qty) }} x {{ $productNames[$reward->nid_product] ?? '-' }}
                                        @endif
                                    </small>
                                </div>
                            </div>
                        </td>
                        <td class="text-center">{{ number_format($reward->npoint_required, 0, ',', '.') }} Poin</td>
                        <td class="text-center">
                            @if($reward->outlet)
                            <span class="badge bg-info bg-opacity-10 text-info border border-info-subtle">{{ $reward->outlet->cname }}</span>
                            @else
                            <span class="badge bg-light text-secondary border">Semua Outlet</span>
                            @endif
                        </td>
                        <td class="text-center">
                            <span class="badge {{ $reward->bactive ? 'bg-success' : 'bg-secondary' }}">{{ $reward->bactive ? 'Aktif' : 'Non-Aktif' }}</span>
                        </td>
                        <td class="text-center pe-4">
                            @if($canModifyData)
                            <div class="d-flex justify-content-center gap-2">
                                @php
                                    $rewardData = [
                                        'nid' => $reward->nid,
                                        'cname' => $reward->cname,
                                        'ctype' => $reward->ctype,
                                        'npoint_required' => (float) $reward->npoint_required,
                                        'nid_outlet' => $reward->nid_outlet !== null ? (string) $reward->nid_outlet : '',
                                        'cdiscount_type' => $reward->cdiscount_type ?? 'AMOUNT',
                                        'ndiscount_value' => $reward->ndiscount_value !== null ? (float) $reward->ndiscount_value : '',
                                        'nid_product' => $reward->nid_product !== null ? (string) $reward->nid_product : '',
                                        'nproduct_qty' => $reward->nproduct_qty !== null ? (float) $reward->nproduct_qty : 1,
                                        'bactive' => (bool) $reward->bactive,
                                    ];
                                @endphp
                                <button type="button" class="btn btn-sm text-primary rounded-circle shadow-sm border d-flex align-items-center justify-content-center js-reward-edit" style="width: 32px; height: 32px; background: #fff;" title="Edit" data-reward="{{ json_encode($rewardData) }}">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button type="button" class="btn btn-sm text-danger rounded-circle shadow-sm border" style="width: 32px; height: 32px; background: #fff;" data-bs-toggle="modal" data-bs-target="#deleteModal{{ $reward->nid }}" title="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                            @endif
                        </td>
                    </tr>

                    @if($canModifyData)
                    <div class="modal fade" id="deleteModal{{ $reward->nid }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content border-0 shadow">
                                <div class="modal-header bg-danger text-white">
                                    <h5 class="modal-title">Konfirmasi Hapus</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body text-center py-4">
                                    <i class="bi bi-exclamation-circle text-danger mb-3" style="font-size: 3rem;"></i>
                                    <h5 class="mb-3">Apakah anda ingin menghapus reward <strong>{{ $reward->cname }}</strong>?</h5>
                                    <p class="text-muted mb-0">Riwayat penukaran yang sudah terjadi tidak terpengaruh.</p>
                                </div>
                                <div class="modal-footer bg-light justify-content-center">
                                    <form action="{{ route('loyalty-rewards.destroy', $reward->nid) }}" method="POST">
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
                        <td colspan="5" class="text-center text-muted py-4">Belum ada reward penukaran poin.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rewards->hasPages())
        <div class="d-flex justify-content-end mt-3">
            {{ $rewards->links('pagination::bootstrap-5') }}
        </div>
        @endif
    </div>
</div>

@if($canModifyData)
    @include('loyalty-rewards._modal')
@endif
@endsection
