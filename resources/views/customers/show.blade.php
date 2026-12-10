@extends('layouts.app')

@section('title', 'Pelanggan dan Supplier / Rincian Pelanggan')

@section('sub_header')
@include('customers.partials.tabs', ['activeTab' => 'customers'])
@endsection

@push('styles')
<style>
    .customer-hero-banner {
        background: linear-gradient(135deg, #e0f4ff 0%, #eef9ff 100%);
        border: 1px solid #cce9fa;
        border-radius: 12px;
    }
    .customer-summary-card {
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
    }
    .customer-info-box {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background-color: #ffffff;
    }
    .customer-info-row {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
        padding: 0.45rem 0;
        border-bottom: 1px dashed #f1f5f9;
        font-size: 0.9rem;
    }
    .customer-info-row:last-child {
        border-bottom: 0;
        padding-bottom: 0;
    }
</style>
@endpush

@section('content')
<div class="d-flex flex-column gap-3">
    <!-- Top Bar -->
    <div class="d-flex justify-content-between align-items-center">
        <a href="{{ route('customers.index', !empty($selectedOutletId) ? ['nid_outlet' => $selectedOutletId] : []) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar Pelanggan
        </a>
    </div>

    <!-- Header Banner Pelanggan -->
    <div class="customer-hero-banner p-3 p-md-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px;">
                <i class="bi bi-person-fill fs-3"></i>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h4 class="mb-0 fw-bold text-dark">{{ $customer->cname }}</h4>
                    @if($customer->factive)
                        <span class="badge bg-success-subtle text-success border border-success-subtle">Aktif</span>
                    @else
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Non-Aktif</span>
                    @endif
                </div>
                <div class="text-muted small mt-1 d-flex flex-wrap align-items-center gap-2">
                    <span>No. Member: <strong>{{ $customer->cmembership_no ?: '-' }}</strong></span>
                    <span>&bull;</span>
                    <span>Tipe: <strong>{{ $customer->type->cname ?? '-' }}</strong></span>
                    <span>&bull;</span>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><i class="bi bi-star-fill me-1"></i>{{ number_format($loyaltyBalance, 0, ',', '.') }} Poin</span>
                </div>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            @foreach($relatedCustomers as $rc)
                @if($rc->outlet)
                    <span class="badge bg-white text-dark border px-2 py-1">
                        <i class="bi bi-shop me-1 text-primary"></i>{{ $rc->outlet->cname }}
                    </span>
                @endif
            @endforeach
        </div>
    </div>

    <!-- Card Ringkasan Transaksi -->
    <div class="customer-summary-card p-3 p-md-4">
        <div class="row g-3">
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="text-secondary fs-4">
                        <i class="bi bi-cart3"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Total Transaksi</div>
                        <div class="fs-5 fw-bold text-dark">{{ number_format($totalTransactions, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="text-secondary fs-4">
                        <i class="bi bi-coin"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Nominal Transaksi</div>
                        <div class="fs-5 fw-bold text-dark">Rp {{ number_format($totalNominal, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="text-success fs-4">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Lunas</div>
                        <div class="fs-5 fw-bold text-success">Rp {{ number_format($totalPaid, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="text-danger fs-4">
                        <i class="bi bi-circle"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Hutang</div>
                        <div class="fs-5 fw-bold {{ $totalDebt > 0 ? 'text-danger' : 'text-dark' }}">Rp {{ number_format($totalDebt, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card Info Detail Pelanggan -->
    <div class="card olsera-panel-card">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-semibold">Profil Pelanggan</h5>
        </div>
        <div class="card-body p-3 p-md-4">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="customer-info-box p-3 h-100">
                        <h6 class="fw-bold text-dark mb-3">Profil</h6>
                        <div class="customer-info-row">
                            <span class="text-muted">Nama</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->cname }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Tipe Pelanggan</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->type->cname ?? '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">No Member</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->cmembership_no ?: '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Jenis Kelamin</span>
                            <span class="fw-medium text-dark text-end">
                                @if($customer->cgender === 'MALE')
                                    Laki-laki
                                @elseif($customer->cgender === 'FEMALE')
                                    Perempuan
                                @else
                                    -
                                @endif
                            </span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Nomor HP</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->cphone ?: '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Tanggal Lahir</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->dbirth ? \Carbon\Carbon::parse($customer->dbirth)->format('d M Y') : '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Catatan</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->cnotes ?: '-' }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="customer-info-box p-3 h-100">
                        <h6 class="fw-bold text-dark mb-3">Kontak & Alamat</h6>
                        <div class="customer-info-row">
                            <span class="text-muted">Email</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->cemail ?: '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Alamat</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->caddress ?: '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Negara</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->ccountry ?: '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Provinsi</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->cprovince ?: '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Kota</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->ccity ?: '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Kecamatan</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->cdistrict ?: '-' }}</span>
                        </div>
                        <div class="customer-info-row">
                            <span class="text-muted">Kode Pos</span>
                            <span class="fw-medium text-dark text-end">{{ $customer->cpostal_code ?: '-' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card Loyalty Point -->
    <div class="card olsera-panel-card mb-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-semibold">Loyalty Point</h5>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fs-6"><i class="bi bi-star-fill me-1"></i>{{ number_format($loyaltyBalance, 0, ',', '.') }} Poin</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light text-secondary">
                    <tr>
                        <th class="ps-4">Tanggal</th>
                        <th>No. Transaksi</th>
                        <th>Keterangan</th>
                        <th class="text-end">Poin Didapat</th>
                        <th class="text-end pe-4">Poin Dipakai</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($loyaltyHistory as $point)
                        <tr class="{{ $point->is_reversed ? 'text-muted' : '' }}">
                            <td class="ps-4">{{ $point->dtransaction?->format('d M Y H:i') ?? '-' }}</td>
                            <td>{{ $point->cnotransaction }}</td>
                            <td>
                                {{ $point->keterangan ?: '-' }}
                                @if($point->reversal_number)
                                    <div class="small text-muted">{{ $point->reversal_number }}</div>
                                @endif
                            </td>
                            <td class="text-end text-success">{{ (float) $point->npoint_earned > 0 ? '+' . number_format($point->npoint_earned, 0, ',', '.') : '-' }}</td>
                            <td class="text-end pe-4 {{ $point->npoint_returned > 0 ? 'text-muted' : 'text-danger' }}">
                                @if($point->npoint_returned > 0)
                                    <s>-{{ number_format($point->npoint_returned, 0, ',', '.') }}</s>
                                @else
                                    {{ (float) $point->npoint_redeemed > 0 ? '-' . number_format($point->npoint_redeemed, 0, ',', '.') : '-' }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">{{ $loyaltyPhone ? 'Belum ada riwayat poin.' : 'Nomor HP belum valid, poin tidak dapat dihitung.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Card Riwayat Pesanan -->
    <div class="card olsera-panel-card">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-semibold">Riwayat Pesanan</h5>
            <form action="{{ route('customers.show', $customer->nid) }}" method="GET" class="d-flex flex-wrap align-items-center gap-2">
                @if(!empty($selectedOutletId))
                    <input type="hidden" name="nid_outlet" value="{{ $selectedOutletId }}">
                @endif
                <select name="per_page" class="form-select form-select-sm" style="width: 110px;" onchange="this.form.submit()">
                    @foreach([5, 10, 25, 50] as $opt)
                        <option value="{{ $opt }}" {{ (int) $perPage === $opt ? 'selected' : '' }}>{{ $opt }} Baris</option>
                    @endforeach
                </select>
                <input type="date" name="start_date" class="form-control form-control-sm" style="width: 145px;" value="{{ request('start_date') }}" title="Tanggal Mulai">
                <input type="date" name="end_date" class="form-control form-control-sm" style="width: 145px;" value="{{ request('end_date') }}" title="Tanggal Akhir">
                <div class="input-group input-group-sm" style="width: 220px;">
                    <input type="text" name="search" class="form-control" placeholder="Cari No. Pesanan..." value="{{ request('search') }}">
                    <button class="btn btn-outline-secondary" type="submit">
                        <i class="bi bi-search"></i>
                    </button>
                </div>
                @if(request()->filled('search') || request()->filled('start_date') || request()->filled('end_date'))
                    <a href="{{ route('customers.show', ['customer' => $customer->nid] + (!empty($selectedOutletId) ? ['nid_outlet' => $selectedOutletId] : [])) }}" class="btn btn-outline-secondary btn-sm">
                        Reset
                    </a>
                @endif
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4 py-3">Nomor Pesanan</th>
                            <th class="py-3">Tanggal Beli</th>
                            <th class="py-3 text-end">Total Pesanan</th>
                            <th class="py-3 text-center">Status</th>
                            <th class="py-3 text-center pe-4">Telah Bayar</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($orders as $order)
                            @php
                                $statusUpper = strtoupper((string) $order->cstatus);
                                $grandTotal = (float) ($order->ngrandtotal ?? 0);
                                $paidAmount = (float) ($order->npaid ?? 0);
                                $remainingAmount = (float) ($order->nremaining_amount ?? 0);

                                $statusBadge = match ($statusUpper) {
                                    'PAID', 'COMPLETED' => ['bg-success-subtle text-success border border-success-subtle', 'Selesai'],
                                    'PENDING' => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Pending'],
                                    'DRAFT' => ['bg-secondary-subtle text-secondary border border-secondary-subtle', 'Draft'],
                                    'CANCELLED' => ['bg-danger-subtle text-danger border border-danger-subtle', 'Dibatalkan'],
                                    'VOID' => ['bg-danger-subtle text-danger border border-danger-subtle', 'Void'],
                                    'REFUND' => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'Refund'],
                                    default => ['bg-light text-dark border', $statusUpper ?: '-'],
                                };

                                if (in_array($statusUpper, ['CANCELLED', 'VOID', 'REFUND', 'DRAFT'], true)) {
                                    $paymentBadge = ['bg-light text-muted border', '-'];
                                } elseif ($remainingAmount <= 0 && in_array($statusUpper, ['PAID', 'COMPLETED'], true)) {
                                    $paymentBadge = ['bg-success-subtle text-success border border-success-subtle', 'Lunas'];
                                } elseif ($paidAmount > 0 && $remainingAmount > 0) {
                                    $paymentBadge = ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Sebagian (Rp ' . number_format($paidAmount, 0, ',', '.') . ')'];
                                } else {
                                    $paymentBadge = ['bg-danger-subtle text-danger border border-danger-subtle', 'Belum Lunas'];
                                }
                            @endphp
                            <tr>
                                <td class="ps-4 fw-semibold text-primary">{{ $order->cnotransaction }}</td>
                                <td>{{ $order->dtransaction ? \Carbon\Carbon::parse($order->dtransaction)->format('d-M-Y H:i') : '-' }}</td>
                                <td class="text-end fw-semibold">Rp {{ number_format($grandTotal, 0, ',', '.') }}</td>
                                <td class="text-center">
                                    <span class="badge {{ $statusBadge[0] }} px-2 py-1">{{ $statusBadge[1] }}</span>
                                </td>
                                <td class="text-center pe-4">
                                    <span class="badge {{ $paymentBadge[0] }} px-2 py-1">{{ $paymentBadge[1] }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">
                                    Belum ada riwayat pesanan untuk pelanggan ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($orders->hasPages())
            <div class="card-footer bg-white py-3 d-flex justify-content-end">
                {{ $orders->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
