@extends('layouts.app')

@section('title')
Penjualan / Detail Pesanan<span class="d-none d-sm-inline"> {{ $sale->cnotransaction }}</span>
@endsection

@section('sub_header')
<div class="catalog-headbar-tabs bg-white border-bottom">
    <div class="d-flex align-items-stretch flex-nowrap catalog-horizontal-nav">
        <a href="{{ route('sales.index', ['tab' => 'butuh_proses']) }}" class="catalog-nav-tab">
            <span>Butuh Proses</span>
        </a>
        <a href="{{ route('sales.index', ['tab' => 'selesai']) }}" class="catalog-nav-tab active">
            <span>Selesai</span>
        </a>
        <a href="{{ route('sales.index', ['tab' => 'pengembalian']) }}" class="catalog-nav-tab">
            <span>Pengembalian</span>
        </a>
        <a href="{{ route('sales.index', ['tab' => 'dibatalkan']) }}" class="catalog-nav-tab">
            <span>Dibatalkan</span>
        </a>
    </div>
</div>

<style>
    .catalog-headbar-tabs {
        background-color: #ffffff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    }

    .catalog-horizontal-nav {
        width: 100%;
        padding: 0;
        margin: 0;
        overflow-x: auto;
        overflow-y: hidden;
        scrollbar-width: none;
        -ms-overflow-style: none;
    }

    .catalog-horizontal-nav::-webkit-scrollbar {
        display: none;
    }

    .catalog-nav-tab {
        flex: 1 1 0;
        min-width: 120px;
        padding: 12px 16px;
        font-size: 0.86rem;
        font-weight: 500;
        color: #334155;
        text-decoration: none;
        white-space: nowrap;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-bottom: 2.5px solid transparent;
        transition: all 0.2s ease;
    }

    .catalog-nav-tab:hover {
        color: #b63352;
        background-color: #fff8f9;
    }

    .catalog-nav-tab.active {
        color: #b63352;
        font-weight: 600;
        background-color: #fff1f2;
        border-bottom-color: #b63352;
    }
</style>
@endsection

@push('styles')
<style>
    .olsera-panel-card {
        background: #ffffff !important;
        border: 1px solid #e2e8f0 !important;
        border-radius: 8px !important;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03) !important;
    }

    .sales-detail-table thead th {
        font-size: 0.8rem;
        font-weight: 600;
        color: #475569;
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }

    .sales-summary-table td {
        padding: 0.6rem 1rem;
        font-size: 0.9rem;
        border-color: #e2e8f0;
    }
</style>
@endpush

@section('content')
@php
    $statusUpper = strtoupper((string) ($sale->cstatus ?? 'PAID'));
    $isVoidOrCancel = in_array($statusUpper, ['VOID', 'CANCELLED', 'REFUND'], true);
    $customerDisplay = trim((string) ($sale->cname_customer ?: ($sale->customer?->cname ?? '')));
    if ($customerDisplay === '' || strtolower($customerDisplay) === 'umum') {
        $customerDisplay = '-';
    }
    $cashierName = $sale->posUser?->user?->cname ?: ($sale->posUser?->user?->cemail ?: '-');

    $subtotal = (float) ($sale->nsubtotal ?? 0);
    $discount = (float) ($sale->ndiscount ?? 0);
    $tax = (float) ($sale->ntax ?? 0);
    $serviceCharge = (float) ($sale->nservice_charge ?? 0);
    $rounding = (float) ($sale->nrounding ?? 0);
    $grandTotal = (float) ($sale->ngrandtotal ?? 0);
    $paidAmount = (float) ($sale->npaid ?? 0);
    $changeAmount = (float) ($sale->nchange ?? max(0, $paidAmount - $grandTotal));
    $discountPct = $subtotal > 0 && $discount > 0 ? round(($discount / $subtotal) * 100, 2) : 0;
    $totalQty = (int) $sale->details->sum('nqty');
    $resolvedBackUrl = $backUrl ?? route('sales.index');
    $trxCategory = $transactionCategory ?? ($sale instanceof \App\Models\MposSalesoffH ? 'OFFLINE' : 'ONLINE');
@endphp

<div class="px-lg-3 px-1">
    <!-- Header Dokumen -->
    <div class="card olsera-panel-card mb-3">
        <div class="card-body px-3 px-sm-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex flex-column flex-sm-row align-items-start align-items-sm-center gap-2 gap-sm-3 mw-100">
                @if($isVoidOrCancel)
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 rounded-pill fw-semibold">
                        <i class="bi bi-x-circle me-1"></i> {{ $statusUpper }}
                    </span>
                @else
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill fw-semibold">
                        <i class="bi bi-check-circle me-1"></i> {{ $statusUpper }}
                    </span>
                @endif
                <div>
                    <div class="text-muted small">No. Pesanan</div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h5 class="fw-bold mb-0 text-dark text-break">{{ $sale->cnotransaction }}</h5>
                        <span class="badge {{ $trxCategory === 'OFFLINE' ? 'bg-secondary-subtle text-secondary' : 'bg-info-subtle text-info' }} border">
                            {{ $trxCategory }}
                        </span>
                        @if(($sale->csource ?? '') === 'OLSERA')
                            <span class="badge bg-warning text-dark">OLSERA</span>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap column-gap-3 row-gap-1 text-muted small mt-1">
                        <span class="text-nowrap"><i class="bi bi-shop me-1"></i>{{ $sale->outlet?->cname ?? '-' }}</span>
                        <span class="text-nowrap"><i class="bi bi-calendar3 me-1"></i>{{ $sale->dtransaction ? \Carbon\Carbon::parse($sale->dtransaction)->format('d-M-Y H:i') : '-' }}</span>
                    </div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 flex-grow-1 flex-sm-grow-0">
                @if(!empty($sale->cpdf_url))
                    <a href="{{ $sale->cpdf_url }}" target="_blank" class="btn btn-outline-danger btn-sm px-3 flex-fill flex-sm-grow-0">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Lihat Invoice PDF
                    </a>
                @endif
                <a href="{{ $resolvedBackUrl }}" class="btn btn-light border btn-sm px-3 flex-fill flex-sm-grow-0">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
            </div>
        </div>
    </div>

    <!-- Card Produk Pesanan -->
    <div class="card olsera-panel-card mb-3 overflow-hidden">
        <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-dark">Produk Pesanan</h6>
            <span class="text-muted small">{{ $sale->details->count() }} baris item</span>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0 sales-detail-table">
                    <thead>
                        <tr>
                            <th class="text-center py-3" style="width: 55px;">No.</th>
                            <th class="py-3 px-3">Deskripsi</th>
                            <th class="text-center py-3" style="width: 110px;">Qty</th>
                            <th class="text-end py-3 px-3" style="width: 150px;">Harga (IDR)</th>
                            <th class="text-end py-3 px-3" style="width: 120px;">Diskon</th>
                            <th class="text-end py-3 px-3" style="width: 160px;">Total Harga (IDR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($sale->details as $index => $detail)
                            @php
                                $product = $detail->product;
                                $satuan = $product?->csatuan ?: 'pcs';
                                $netQty = (int) $detail->nqty - (int) ($detail->nqty_void ?? 0) - (int) ($detail->nqty_refund ?? 0);
                                $lineSubtotal = (float) ($detail->nsubtotal ?: ($netQty * (float) $detail->nprice));
                                $isCombo = (bool) ($product?->fcombo ?? false) && $product?->comboItems?->isNotEmpty();
                                $photoUrl = !empty($product?->cphotos)
                                    ? (str_starts_with((string) $product->cphotos, 'http') ? $product->cphotos : asset($product->cphotos))
                                    : null;
                            @endphp
                            <tr>
                                <td class="text-center text-muted">{{ $index + 1 }}</td>
                                <td class="px-3 py-3">
                                    <div class="d-flex align-items-start gap-3">
                                        @if($photoUrl)
                                            <img src="{{ $photoUrl }}" alt="{{ $detail->cname }}" class="rounded-circle border object-fit-cover" style="width: 38px; height: 38px; flex-shrink: 0;">
                                        @else
                                            <div class="rounded-circle border bg-light d-flex align-items-center justify-content-center text-secondary" style="width: 38px; height: 38px; flex-shrink: 0;">
                                                <i class="bi {{ $isCombo ? 'bi-boxes' : 'bi-cup-straw' }}"></i>
                                            </div>
                                        @endif
                                        <div>
                                            <div class="fw-semibold text-primary">
                                                {{ $detail->cname ?? $product?->cname ?? '-' }}
                                            </div>
                                            @if($product?->category?->cname)
                                                <div class="text-muted" style="font-size: 0.78rem;">{{ $product->category->cname }}</div>
                                            @endif
                                            @if($isCombo)
                                                <div class="mt-1 text-secondary" style="font-size: 0.78rem;">
                                                    <div class="fw-semibold text-dark">Produk di dalamnya</div>
                                                    @foreach($product->comboItems as $comboItem)
                                                        <div>* {{ $comboItem->product?->cname ?? '-' }} ({{ (int) $comboItem->nqty }})</div>
                                                    @endforeach
                                                </div>
                                            @endif
                                            @if(!empty($detail->cnote))
                                                <div class="text-muted fst-italic mt-1" style="font-size: 0.78rem;">
                                                    Catatan: {{ $detail->cnote }}
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <span class="fw-semibold">{{ number_format((int) $detail->nqty, 0, ',', '.') }}</span>
                                    <span class="text-muted small">{{ strtolower($satuan) }}</span>
                                    @if(($detail->nqty_void ?? 0) > 0 || ($detail->nqty_refund ?? 0) > 0)
                                        <div class="text-danger" style="font-size: 0.72rem;">
                                            @if(($detail->nqty_void ?? 0) > 0) Void: {{ $detail->nqty_void }} @endif
                                            @if(($detail->nqty_refund ?? 0) > 0) Refund: {{ $detail->nqty_refund }} @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="text-end px-3">
                                    {{ number_format((float) $detail->nprice, 0, ',', '.') }}
                                </td>
                                <td class="text-end px-3 text-muted">
                                    0
                                </td>
                                <td class="text-end px-3 fw-semibold">
                                    {{ number_format($lineSubtotal, 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">Tidak ada item pada transaksi ini.</td>
                            </tr>
                        @endforelse
                        <tr class="bg-light-subtle">
                            <td colspan="2" class="text-end fw-semibold py-2 px-3">Total Pesanan</td>
                            <td class="text-center fw-bold py-2">{{ number_format($totalQty, 0, ',', '.') }}</td>
                            <td colspan="3"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Ringkasan Subtotal, Diskon, Pajak & Pembayaran -->
            <div class="row g-0 border-top">
                <div class="col-md-6 p-4 border-end d-flex flex-column justify-content-end bg-white">
                    <div class="small mb-2">
                        <span class="text-muted">Cara Pembayaran :</span>
                        <strong class="text-dark">
                            {{ $sale->payment?->cname ?? '-' }}
                            @if($sale->paymentDual)
                                + {{ $sale->paymentDual->cname }}
                            @endif
                        </strong>
                    </div>
                    @if((float) ($sale->ndp_amount ?? 0) > 0)
                        <div class="small mb-2">
                            <span class="text-muted">Uang Muka (DP) :</span>
                            <strong class="text-dark">IDR {{ number_format((float) $sale->ndp_amount, 0, ',', '.') }}</strong>
                        </div>
                    @endif
                    <div class="small mb-2">
                        <span class="text-muted">Voucher Digunakan :</span>
                        <strong class="text-dark">{{ $sale->voucher?->ckode ?? '-' }}</strong>
                    </div>
                    <div class="small mb-0">
                        <span class="text-muted">Tanggal Pembayaran :</span>
                        <span class="text-primary fw-semibold">
                            {{ $sale->dtransaction ? \Carbon\Carbon::parse($sale->dtransaction)->format('d-M-Y H:i') : '-' }}
                        </span>
                    </div>
                </div>

                <div class="col-md-6 p-0 bg-white">
                    <table class="table table-sm mb-0 sales-summary-table">
                        <tbody>
                            <tr>
                                <td class="text-end text-muted w-50">Subtotal</td>
                                <td class="text-end fw-bold">IDR {{ number_format($subtotal, 0, ',', '.') }}</td>
                            </tr>
                            <tr>
                                <td class="text-end text-muted">Diskon</td>
                                <td class="text-end fw-semibold {{ $discount > 0 ? 'text-danger' : '' }}">
                                    {{ $discount > 0 ? '-IDR ' . number_format($discount, 0, ',', '.') : 'IDR 0' }}
                                    <span class="text-muted small">({{ number_format($discountPct, 2) }}%)</span>
                                </td>
                            </tr>
                            @if($serviceCharge > 0)
                            <tr>
                                <td class="text-end text-muted">Biaya Layanan</td>
                                <td class="text-end">IDR {{ number_format($serviceCharge, 0, ',', '.') }}</td>
                            </tr>
                            @endif
                            <tr>
                                <td class="text-end text-muted">
                                    Pajak
                                    @if(!empty($sale->ctax_mode) && strtoupper($sale->ctax_mode) !== 'NONE')
                                        <span class="small">({{ $sale->ctax_mode }})</span>
                                    @endif
                                </td>
                                <td class="text-end">IDR {{ number_format($tax, 0, ',', '.') }}</td>
                            </tr>
                            @if($rounding != 0)
                            <tr>
                                <td class="text-end text-muted">Pembulatan</td>
                                <td class="text-end">IDR {{ number_format($rounding, 0, ',', '.') }}</td>
                            </tr>
                            @endif
                            <tr class="table-light">
                                <td class="text-end fw-bold text-dark">Total Ditagihkan</td>
                                <td class="text-end fw-bold text-dark">IDR {{ number_format($grandTotal, 0, ',', '.') }}</td>
                            </tr>
                            <tr>
                                <td class="text-end fw-semibold text-dark">Pembayaran</td>
                                <td class="text-end fw-bold text-primary">IDR {{ number_format($paidAmount, 0, ',', '.') }}</td>
                            </tr>
                            @if($changeAmount > 0)
                            <tr>
                                <td class="text-end text-muted">Kembalian</td>
                                <td class="text-end fw-semibold text-success">IDR {{ number_format($changeAmount, 0, ',', '.') }}</td>
                            </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Grid Card Informasi Tambahan (Seperti Referensi) -->
    <div class="row g-3">
        <!-- Info Pesanan -->
        <div class="col-md-4">
            <div class="card olsera-panel-card h-100">
                <div class="card-header bg-white py-2 px-3 border-bottom">
                    <h6 class="mb-0 fw-bold small text-dark">Info Pesanan</h6>
                </div>
                <div class="card-body p-3 small">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Tipe Order</span>
                        <span class="fw-semibold">{{ $sale->cordertype ? str_replace('_', ' ', $sale->cordertype) : 'POS' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Meja</span>
                        <span class="fw-semibold">{{ $sale->ctable ?: '-' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">No. Antrean</span>
                        <span class="fw-semibold">{{ $sale->nqueue ?: '-' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-0">
                        <span class="text-muted">Jumlah Pengunjung</span>
                        <span class="fw-semibold">{{ $sale->nvisitor ?: '-' }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Catatan -->
        <div class="col-md-4">
            <div class="card olsera-panel-card h-100">
                <div class="card-header bg-white py-2 px-3 border-bottom">
                    <h6 class="mb-0 fw-bold small text-dark">Catatan</h6>
                </div>
                <div class="card-body p-3 small">
                    <div class="text-dark" style="white-space: pre-line;">{{ $sale->cnote ?: '-' }}</div>
                    @if(!empty($sale->cremark))
                        <hr class="my-2">
                        <div class="fw-semibold text-dark">Remark:</div>
                        <div class="text-dark">{{ $sale->cremark }}</div>
                    @endif
                    @if(!empty($sale->ccancel_note))
                        <hr class="my-2">
                        <div class="text-danger fw-semibold">Catatan Batal / Void:</div>
                        <div class="text-danger">{{ $sale->ccancel_note }}</div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Pelanggan -->
        <div class="col-md-4">
            <div class="card olsera-panel-card h-100">
                <div class="card-header bg-white py-2 px-3 border-bottom">
                    <h6 class="mb-0 fw-bold small text-dark">Pelanggan</h6>
                </div>
                <div class="card-body p-3 small">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Nama</span>
                        <span class="fw-semibold">{{ $customerDisplay }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Tipe Pelanggan</span>
                        <span class="fw-semibold">{{ $sale->customer?->custType?->cname ?? '-' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-0">
                        <span class="text-muted">Kontak</span>
                        <span class="fw-semibold">{{ $sale->customer?->cphone ?: ($sale->customer?->cemail ?: '-') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pelayan POS -->
        <div class="col-md-4">
            <div class="card olsera-panel-card h-100">
                <div class="card-header bg-white py-2 px-3 border-bottom">
                    <h6 class="mb-0 fw-bold small text-dark">Pelayan POS</h6>
                </div>
                <div class="card-body p-3 small">
                    <div class="fw-semibold text-dark">{{ $cashierName }}</div>
                    <div class="text-muted mt-1">{{ $sale->outlet?->cname ?? '-' }}</div>
                </div>
            </div>
        </div>

        <!-- Log -->
        <div class="col-md-4">
            <div class="card olsera-panel-card h-100">
                <div class="card-header bg-white py-2 px-3 border-bottom">
                    <h6 class="mb-0 fw-bold small text-dark">Log</h6>
                </div>
                <div class="card-body p-3 small">
                    <div class="mb-2">
                        <div class="text-muted">Waktu Pembuatan</div>
                        <div class="fw-semibold text-dark">
                            {{ $cashierName }},
                            {{ ($sale->dcreated ?? $sale->dtransaction) ? \Carbon\Carbon::parse($sale->dcreated ?? $sale->dtransaction)->format('Y-m-d H:i:s') : '-' }}
                        </div>
                    </div>
                    @if(!empty($sale->dupdated))
                    <div>
                        <div class="text-muted">Terakhir Diperbarui</div>
                        <div class="fw-semibold text-dark">
                            {{ $cashierName }},
                            {{ \Carbon\Carbon::parse($sale->dupdated)->format('Y-m-d H:i:s') }}
                        </div>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
