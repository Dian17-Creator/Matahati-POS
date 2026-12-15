@extends('layouts.app')

@section('title', 'Daftar Laporan / Laporan Penjualan')

@section('sub_header')
@include('reports.partials.horizontal_tabs', ['currentCategory' => 'penjualan'])
@endsection

@push('styles')
<style>
    .filter-chip {
        display: inline-flex;
        align-items: center;
        padding: 6px 14px;
        border-radius: 30px;
        font-size: 0.84rem;
        font-weight: 500;
        margin: 0;
        white-space: nowrap;
        flex-shrink: 0;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
        transition: all 0.2s ease;
        cursor: pointer;
        user-select: none;
    }

    .filter-chip:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        filter: brightness(0.96);
    }

    .filter-chip i {
        margin-right: 6px;
    }

    .filter-chip-active {
        background-color: #0ea5e9;
        color: white;
        border: 1px solid #0ea5e9;
    }

    .filter-chip-active i {
        color: white;
    }

    .filter-chip-inactive {
        background-color: white;
        color: #0ea5e9;
        border: 1px solid #0ea5e9;
    }

    .filter-chip-inactive i {
        color: #0ea5e9;
    }

    .filter-chip-date {
        background: #f1f5f9;
        color: #334155;
        border: 1px solid #cbd5e1;
    }

    .filter-chip-date:hover {
        background: #e2e8f0;
    }

    .filter-chip-date i {
        color: #b63352;
    }

    .filter-chip.dropdown-toggle::after {
        display: none !important;
    }

    .filter-dropdown-menu {
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.05);
        font-size: 0.85rem;
        z-index: 1060 !important;
    }

    .filter-dropdown-menu .dropdown-item {
        padding: 7px 14px;
        font-weight: 500;
        color: #334155;
        display: flex;
        align-items: center;
        transition: background 0.15s ease;
    }

    .filter-dropdown-menu .dropdown-item:hover,
    .filter-dropdown-menu .dropdown-item:focus {
        background-color: #f1f5f9;
        color: #0ea5e9;
    }

    .filter-dropdown-menu .dropdown-item.active,
    .filter-dropdown-menu .dropdown-item:active {
        background-color: #e0f2fe;
        color: #0284c7;
        font-weight: 600;
    }

    .table-card {
        border-radius: 12px;
        overflow: hidden;
        border: 1px solid rgba(0, 0, 0, 0.05);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.02) !important;
    }

    .table-light th {
        background-color: #f8fafc;
        color: #475569;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.8rem;
        letter-spacing: 0.5px;
        border-bottom: 2px solid #e2e8f0;
    }

    .table td {
        padding: 1rem 0.75rem !important;
    }

    /* Payment Method Badges */
    .badge-payment {
        display: inline-block;
        padding: 4px 10px;
        font-size: 0.75rem;
        font-weight: 700;
        border-radius: 6px;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        line-height: 1.2;
    }

    .badge-payment-cash {
        background-color: #dcfce7 !important;
        color: #15803d !important;
        border: 1px solid #86efac !important;
    }

    .badge-payment-qris {
        background-color: #e0e7ff !important;
        color: #4338ca !important;
        border: 1px solid #a5b4fc !important;
    }

    .badge-payment-transfer {
        background-color: #e0f2fe !important;
        color: #0369a1 !important;
        border: 1px solid #7dd3fc !important;
    }

    .badge-payment-card {
        background-color: #fef3c7 !important;
        color: #b45309 !important;
        border: 1px solid #fcd34d !important;
    }

    .badge-payment-ewallet {
        background-color: #f3e8ff !important;
        color: #7e22ce !important;
        border: 1px solid #d8b4fe !important;
    }

    .badge-payment-default {
        background-color: #f1f5f9 !important;
        color: #475569 !important;
        border: 1px solid #cbd5e1 !important;
    }



    .modern-modal .modal-content {
        border-radius: 16px;
        border: none;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    }

    .modern-modal .modal-header {
        border-bottom: 1px solid #f1f5f9;
        padding: 20px 24px;
    }

    .modern-modal .modal-body {
        padding: 24px;
    }

    .modern-modal .modal-footer {
        border-top: 1px solid #f1f5f9;
        padding: 16px 24px;
        background-color: #f8fafc;
        border-bottom-left-radius: 16px;
        border-bottom-right-radius: 16px;
    }

    .modern-modal .form-control,
    .modern-modal .form-select,
    .ts-control {
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        padding: 10px 14px;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
    }

    .modern-modal .form-control:focus,
    .ts-control.focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 0.25rem rgba(59, 130, 246, 0.15);
    }

    .modern-modal .form-label {
        font-weight: 600;
        color: #334155;
        font-size: 0.9rem;
        margin-bottom: 8px;
    }

    .ts-dropdown {
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        margin-top: 4px;
    }

    .ts-dropdown .option {
        padding: 10px 14px;
        font-size: 0.95rem;
    }

    .ts-dropdown .option.active {
        background-color: #f1f5f9;
        color: #0f172a;
    }

    .btn {
        border-radius: 8px;
        padding: 8px 16px;
        font-weight: 500;
    }

    .btn-primary {
        background-color: #0ea5e9;
        border-color: #0ea5e9;
    }

    .btn-primary:hover,
    .btn-primary:focus {
        background-color: #0284c7;
        border-color: #0284c7;
        box-shadow: 0 0 0 0.25rem rgba(14, 165, 233, 0.25);
    }

    .sync-date-btn {
        color: #94a3b8 !important;
        transition: color 0.2s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .sync-date-btn:hover {
        color: #0ea5e9 !important;
    }
</style>
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
@endpush

@section('content')
<div class="d-none d-print-block mb-4">
    <div class="d-flex justify-content-between align-items-start">
        <div>
            <h6 class="mb-1" style="color: #000; font-weight: 600; font-size: 1rem;">Laporan Rincian Penjualan</h6>
            <div style="font-size: 0.7rem; color: #000;">
                <div>Periode {{ \Carbon\Carbon::parse($startDate)->format('d F Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d F Y') }}</div>
                <div>Dibuat pada {{ \Carbon\Carbon::now()->format('d F Y') }}</div>
            </div>
        </div>
        <div class="text-end">
            @php
            $mposUser = auth()->check() ? \App\Models\MposUser::with('outlet')->where('nid_user', auth()->id())->first() : null;
            $currentOutletName = $mposUser?->outlet?->cname ?? 'Matahati POS';
            @endphp
            <div style="color: #000; font-weight: 700; font-size: 0.8rem;">{{ $currentOutletName }}</div>
        </div>
    </div>
</div>


<div class="row g-3">
    <!-- Card Kiri: Daftar Laporan -->
    <div class="col-12 col-lg-3 col-xl-3">
        @include('reports.partials.sidebar_card', ['activeReport' => 'sales_detail'])
    </div>

    <!-- Card Kanan: Card Laporannya -->
    <div class="col-12 col-lg-9 col-xl-9">
        <div class="card olsera-panel-card shadow-sm" style="border-radius: 12px; border: 1px solid #e2e8f0 !important;">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <div class="d-flex align-items-center">
                    <h5 class="mb-0 me-3 fw-bold text-dark" style="font-size: 1.1rem;">Rincian Penjualan</h5>
                </div>
                <div class="d-flex gap-2">
                    @if($canModifyData)
                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#importOlseraModal">
                        <i class="bi bi-cloud-arrow-up"></i> Import Olsera
                    </button>
                    @endif
                    @php
                    $isAnyFilterActive = !empty($outletId) || !empty($status) || !empty($paymentId);
                    @endphp
                    <a href="{{ route('reports.sales-detail.export', request()->query()) }}" class="btn btn-outline-success btn-sm">
                        <i class="bi bi-file-earmark-excel"></i> Excel
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['print' => 1]) }}" target="_blank" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-file-earmark-pdf"></i> Cetak / PDF
                    </a>
                </div>
            </div>

            <div class="card-body p-0 d-flex flex-column">
                <!-- Active Filters -->
                <div class="px-4 py-3 bg-light d-print-none order-1 d-flex align-items-center flex-nowrap" style="border-bottom: 2px solid #f1f5f9; position: relative; z-index: 30; overflow: visible !important; gap: 8px;">
                    <span class="fw-bold me-1 text-secondary flex-shrink-0" style="font-size: 0.85rem; text-transform: uppercase;">FILTER :</span>

                    <!-- Dropdown Periode Tanggal -->
                    <div class="dropdown d-inline-block flex-shrink-0">
                        <button type="button" class="filter-chip filter-chip-date dropdown-toggle border-0" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Ubah Periode Tanggal">
                            <i class="bi bi-calendar"></i> {{ $startDate === $endDate ? \Carbon\Carbon::parse($startDate)->format('d M Y') : \Carbon\Carbon::parse($startDate)->format('d M Y') . ' - ' . \Carbon\Carbon::parse($endDate)->format('d M Y') }}
                            <i class="bi bi-chevron-down ms-1" style="font-size: 0.65rem; opacity: 0.75;"></i>
                        </button>
                        <div class="dropdown-menu filter-dropdown-menu shadow border-0 p-2" style="min-width: 350px;">
                            <div class="px-2 py-1 text-muted text-center small fw-bold">Pilih Cepat</div>
                            @php
                            $today = \Carbon\Carbon::today()->format('Y-m-d');
                            $yesterday = \Carbon\Carbon::yesterday()->format('Y-m-d');
                            $last7Days = \Carbon\Carbon::today()->subDays(6)->format('Y-m-d');
                            $thisMonthStart = \Carbon\Carbon::now()->startOfMonth()->format('Y-m-d');
                            $thisMonthEnd = \Carbon\Carbon::now()->endOfMonth()->format('Y-m-d');
                            $lastMonthStart = \Carbon\Carbon::now()->subMonth()->startOfMonth()->format('Y-m-d');
                            $lastMonthEnd = \Carbon\Carbon::now()->subMonth()->endOfMonth()->format('Y-m-d');
                            @endphp
                            <a class="dropdown-item rounded py-1 px-2 quick-date-btn" href="{{ route('reports.sales-detail', array_merge(request()->except(['page']), ['start_date' => $today, 'end_date' => $today])) }}">
                                Hari Ini
                            </a>
                            <a class="dropdown-item rounded py-1 px-2 quick-date-btn" href="{{ route('reports.sales-detail', array_merge(request()->except(['page']), ['start_date' => $yesterday, 'end_date' => $yesterday])) }}">
                                Kemarin
                            </a>
                            <a class="dropdown-item rounded py-1 px-2 quick-date-btn" href="{{ route('reports.sales-detail', array_merge(request()->except(['page']), ['start_date' => $last7Days, 'end_date' => $today])) }}">
                                7 Hari Lalu
                            </a>
                            <a class="dropdown-item rounded py-1 px-2 quick-date-btn" href="{{ route('reports.sales-detail', array_merge(request()->except(['page']), ['start_date' => $thisMonthStart, 'end_date' => $thisMonthEnd])) }}">
                                Bulan Ini
                            </a>
                            <a class="dropdown-item rounded py-1 px-2 quick-date-btn" href="{{ route('reports.sales-detail', array_merge(request()->except(['page']), ['start_date' => $lastMonthStart, 'end_date' => $lastMonthEnd])) }}">
                                Bulan Lalu
                            </a>

                            <hr class="dropdown-divider my-2">
                            <div class="px-2 py-1 text-muted small fw-semibold">Custom Tanggal</div>
                            <form action="{{ route('reports.sales-detail') }}" method="GET" class="px-1">
                                @if(!empty($outletId)) <input type="hidden" name="outlet_id" value="{{ $outletId }}"> @endif
                                @if(!empty($status)) <input type="hidden" name="status" value="{{ $status }}"> @endif
                                @if(!empty($paymentId)) <input type="hidden" name="payment_id" value="{{ $paymentId }}"> @endif
                                @if(!empty($category)) <input type="hidden" name="category" value="{{ $category }}"> @endif

                                <div class="d-flex align-items-center gap-2 flex-nowrap mb-2">
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <label class="form-label small text-muted mb-1 fw-semibold" style="font-size: 0.75rem;">Dari</label>
                                        <input type="date" id="dropdownStartDate" name="start_date" class="form-control form-control-sm px-2 text-center" style="font-size: 0.82rem;" value="{{ $startDate }}" required>
                                    </div>
                                    <div class="d-flex align-items-center flex-shrink-0" style="padding-top: 25px;">
                                        <button type="button" class="btn btn-link p-1 border-0 sync-date-btn dropdown-sync-date-btn" title="Samakan Tanggal">
                                            <i class="bi bi-arrow-left-right fs-6"></i>
                                        </button>
                                    </div>
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <label class="form-label small text-muted mb-1 fw-semibold" style="font-size: 0.75rem;">Sampai</label>
                                        <input type="date" id="dropdownEndDate" name="end_date" class="form-control form-control-sm px-2 text-center" style="font-size: 0.82rem;" value="{{ $endDate }}" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-sm w-100 py-1 mt-1 mb-2 text-white fw-semibold" style="background-color: #0ea5e9; border-color: #0ea5e9;">
                                    Terapkan Tanggal
                                </button>
                            </form>
                        </div>
                    </div>


                    <!-- Dropdown Status -->
                    <div class="dropdown d-inline-block flex-shrink-0">
                        <button type="button" class="filter-chip {{ $status ? 'filter-chip-active' : 'filter-chip-inactive' }} dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Pilih Status">
                            <i class="bi bi-check-circle"></i> {{ $status ? $status : 'Semua Status' }}
                            <i class="bi bi-chevron-down ms-1" style="font-size: 0.65rem; opacity: 0.75;"></i>
                        </button>
                        <div class="dropdown-menu filter-dropdown-menu shadow border-0 py-1" style="min-width: 200px;">
                            <a class="dropdown-item {{ empty($status) ? 'active' : '' }}" href="{{ route('reports.sales-detail', request()->except(['status', 'page'])) }}">
                                Semua Status
                                @if(empty($status)) <i class="bi bi-check-lg text-primary ms-auto"></i> @endif
                            </a>
                            @foreach(['PAID', 'COMPLETED', 'VOID', 'REFUND', 'CANCELLED'] as $st)
                            <a class="dropdown-item {{ $status === $st ? 'active' : '' }}" href="{{ route('reports.sales-detail', array_merge(request()->except(['page']), ['status' => $st])) }}">
                                {{ $st }}
                                @if($status === $st) <i class="bi bi-check-lg text-primary ms-auto"></i> @endif
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Dropdown Pembayaran -->
                    <div class="dropdown d-inline-block flex-shrink-0">
                        @php
                        $activePayment = !empty($paymentId) ? collect($payments)->firstWhere('nid', $paymentId) : null;
                        $paymentNameDisplay = $activePayment ? $activePayment->cname : 'Semua Pembayaran';
                        @endphp
                        <button type="button" class="filter-chip {{ !empty($paymentId) ? 'filter-chip-active' : 'filter-chip-inactive' }} dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Pilih Metode Pembayaran">
                            <i class="bi bi-credit-card"></i> {{ $paymentNameDisplay }}
                            <i class="bi bi-chevron-down ms-1" style="font-size: 0.65rem; opacity: 0.75;"></i>
                        </button>
                        <div class="dropdown-menu filter-dropdown-menu shadow border-0 py-1" style="min-width: 200px; max-height: 280px; overflow-y: auto;">
                            <a class="dropdown-item {{ empty($paymentId) ? 'active' : '' }}" href="{{ route('reports.sales-detail', request()->except(['payment_id', 'page'])) }}">
                                Semua Pembayaran
                                @if(empty($paymentId)) <i class="bi bi-check-lg text-primary ms-auto"></i> @endif
                            </a>
                            @foreach($payments as $pm)
                            <a class="dropdown-item {{ (string)($paymentId ?? '') === (string)$pm->nid ? 'active' : '' }}" href="{{ route('reports.sales-detail', array_merge(request()->except(['page']), ['payment_id' => $pm->nid])) }}">
                                {{ $pm->cname }}
                                @if((string)($paymentId ?? '') === (string)$pm->nid) <i class="bi bi-check-lg text-primary ms-auto"></i> @endif
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Dropdown Kategori (Online / Offline) -->
                    <div class="dropdown d-inline-block flex-shrink-0">
                        <button type="button" class="filter-chip {{ !empty($category) ? 'filter-chip-active' : 'filter-chip-inactive' }} dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Pilih Kategori Transaksi">
                            <i class="bi bi-tags"></i> {{ !empty($category) ? $category : 'Semua Kategori' }}
                            <i class="bi bi-chevron-down ms-1" style="font-size: 0.65rem; opacity: 0.75;"></i>
                        </button>
                        <div class="dropdown-menu filter-dropdown-menu shadow border-0 py-1" style="min-width: 180px;">
                            <a class="dropdown-item {{ empty($category) ? 'active' : '' }}" href="{{ route('reports.sales-detail', request()->except(['category', 'page'])) }}">
                                Semua Kategori
                                @if(empty($category)) <i class="bi bi-check-lg text-primary ms-auto"></i> @endif
                            </a>
                            @foreach(['OFFLINE', 'ONLINE'] as $catOption)
                            <a class="dropdown-item {{ ($category ?? '') === $catOption ? 'active' : '' }}" href="{{ route('reports.sales-detail', array_merge(request()->except(['page']), ['category' => $catOption])) }}">
                                {{ $catOption }}
                                @if(($category ?? '') === $catOption) <i class="bi bi-check-lg text-primary ms-auto"></i> @endif
                            </a>
                            @endforeach
                        </div>
                    </div>

                </div>

                <!-- Grand Total Summary Bar -->
                <div class="px-4 py-3 print-grand-total order-2 order-print-3" style="background-color: #1e293b; color: #fff;">
                    <div class="fw-bold mb-2" style="font-size: 0.85rem; text-transform: uppercase; color: #94a3b8;">Grand Total</div>
                    <div class="row w-100 m-0 g-3">
                        <div class="col px-0 d-flex flex-column">
                            <span style="font-size: 0.75rem; color: #cbd5e1;">Total Penjualan</span>
                            <span class="fw-bold print-text-black" style="font-size: 0.95rem; color: #34d399;">Rp {{ number_format(($summary->gross_sales ?? 0) + ($summary->total_shipping ?? 0), 0, ',', '.') }}</span>
                        </div>
                        <div class="col px-0 d-flex flex-column">
                            <span style="font-size: 0.75rem; color: #cbd5e1;">Void / Refund</span>
                            <span class="fw-bold print-text-black" style="font-size: 0.95rem; color: #f87171;">Rp {{ number_format($summary->total_void_refund ?? 0, 0, ',', '.') }}</span>
                        </div>
                        <div class="col px-0 d-flex flex-column">
                            <span style="font-size: 0.75rem; color: #cbd5e1;">Total Diskon</span>
                            <span class="fw-bold print-text-black" style="font-size: 0.95rem; color: #f87171;">Rp {{ number_format($summary->total_discount ?? 0, 0, ',', '.') }}</span>
                        </div>
                        <div class="col px-0 d-flex flex-column">
                            <span style="font-size: 0.75rem; color: #cbd5e1;">Ongkos Kirim</span>
                            <span class="fw-bold print-text-black" style="font-size: 0.95rem; color: #e2e8f0;">Rp {{ number_format($summary->total_shipping ?? 0, 0, ',', '.') }}</span>
                        </div>
                        <div class="col px-0 d-flex flex-column">
                            <span style="font-size: 0.75rem; color: #cbd5e1;">Penjualan Nett</span>
                            <span class="fw-bold print-text-black" style="font-size: 0.95rem; color: #38bdf8;">Rp {{ number_format($summary->net_sales ?? 0, 0, ',', '.') }}</span>
                        </div>
                        <div class="col px-0 d-flex flex-column">
                            <span style="font-size: 0.75rem; color: #cbd5e1;">Modal Produk</span>
                            <span class="fw-bold print-text-black" style="font-size: 0.95rem; color: #fbbf24;">Rp {{ number_format($summary->valid_total_cost ?? 0, 0, ',', '.') }}</span>
                        </div>
                        <div class="col px-0 d-flex flex-column">
                            <span style="font-size: 0.75rem; color: #cbd5e1;">Total Laba</span>
                            <span class="fw-bold print-text-black" style="font-size: 0.95rem; color: #60a5fa;">Rp {{ number_format($summary->valid_total_laba ?? 0, 0, ',', '.') }}</span>
                            @php
                                $profitBase = (float) ($summary->net_sales ?? 0);
                                $profitPercent = $profitBase > 0 ? ((float) ($summary->valid_total_laba ?? 0) / $profitBase) * 100 : 0;
                            @endphp
                            <span class="print-text-black" style="font-size: 0.75rem; color: #93c5fd;">{{ number_format($profitPercent, 1, ',', '.') }}% dari penjualan nett</span>
                        </div>
                        <div class="col px-0 d-flex flex-column">
                            <span style="font-size: 0.75rem; color: #cbd5e1;">Jml Transaksi</span>
                            <span class="fw-bold print-text-black" style="font-size: 0.95rem;">{{ number_format($summary->total_transaksi ?? 0, 0, ',', '.') }}</span>
                        </div>
                        <div class="col px-0 d-flex flex-column">
                            <span style="font-size: 0.75rem; color: #cbd5e1;">Jml Pengunjung</span>
                            <span class="fw-bold print-text-black" style="font-size: 0.95rem;">{{ number_format($summary->total_visitor ?? 0, 0, ',', '.') }}</span>
                        </div>
                    </div>
                </div>

                <div class="table-responsive p-3 order-3 order-print-2">
                    @php
                        $sortUrl = function (string $col, string $defaultDir) use ($sortCol, $sortDir): string {
                            $nextDir = $defaultDir;
                            if ($sortCol === $col) {
                                $nextDir = $sortDir === 'asc' ? 'desc' : 'asc';
                            }
                            return request()->fullUrlWithQuery(['sort_col' => $col, 'sort_dir' => $nextDir]);
                        };
                        $sortIcon = function (string $col) use ($sortCol, $sortDir): string {
                            if ($sortCol === $col) {
                                return $sortDir === 'asc'
                                    ? '<i class="bi bi-sort-alpha-down ms-1 text-dark"></i>'
                                    : '<i class="bi bi-sort-alpha-down-alt ms-1 text-dark"></i>';
                            }
                            return '<i class="bi bi-arrow-down-up ms-1 text-muted opacity-25" style="font-size: 0.7rem;"></i>';
                        };
                        $sortIconNum = function (string $col) use ($sortCol, $sortDir): string {
                            if ($sortCol === $col) {
                                return $sortDir === 'asc'
                                    ? '<i class="bi bi-sort-numeric-down ms-1 text-dark"></i>'
                                    : '<i class="bi bi-sort-numeric-down-alt ms-1 text-dark"></i>';
                            }
                            return '<i class="bi bi-arrow-down-up ms-1 text-muted opacity-25" style="font-size: 0.7rem;"></i>';
                        };
                    @endphp
                    <table class="table table-bordered table-hover align-middle mb-0 text-nowrap" style="min-width: 1500px;">
                        <thead class="table-light text-secondary">
                            <tr>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('dtransaction', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">TANGGAL TRANSAKSI {!! $sortIconNum('dtransaction') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('dtransaction', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">WAKTU TRANSAKSI {!! $sortIconNum('dtransaction') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('cnotransaction', 'asc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">NO. PESANAN {!! $sortIcon('cnotransaction') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('payment_name', 'asc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">PAYMENT METHOD {!! $sortIcon('payment_name') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('display_status', 'asc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">STATUS {!! $sortIcon('display_status') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('cashier_name', 'asc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">KASIR {!! $sortIcon('cashier_name') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('final_customer_name', 'asc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">PELANGGAN {!! $sortIcon('final_customer_name') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('gross_sales', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">TOTAL PENJUALAN {!! $sortIconNum('gross_sales') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('total_void_refund', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">VOID/REFUND {!! $sortIconNum('total_void_refund') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('ndiscount', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">DISKON {!! $sortIconNum('ndiscount') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('ntax', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">PAJAK {!! $sortIconNum('ntax') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('nservice_charge', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">SERVICE {!! $sortIconNum('nservice_charge') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('nrounding', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">PEMBULATAN {!! $sortIconNum('nrounding') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('nshipping_cost', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">PENGIRIMAN {!! $sortIconNum('nshipping_cost') !!}</a>
                                </th>
                                <th class="py-3 text-center fw-bold text-primary">
                                    <a href="{{ $sortUrl('net_sales', 'desc') }}" class="text-decoration-none text-primary d-flex align-items-center justify-content-center">PENJUALAN NETT {!! $sortIconNum('net_sales') !!}</a>
                                </th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('total_cost', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">MODAL {!! $sortIconNum('total_cost') !!}</a>
                                </th>
                                <th class="py-3 text-center fw-bold text-success">
                                    <a href="{{ $sortUrl('laba', 'desc') }}" class="text-decoration-none text-success d-flex align-items-center justify-content-center">LABA {!! $sortIconNum('laba') !!}</a>
                                </th>
                                <th class="py-3 text-center">DEPOSIT</th>
                                <th class="py-3 text-center">
                                    <a href="{{ $sortUrl('nvisitor', 'desc') }}" class="text-decoration-none text-secondary d-flex align-items-center justify-content-center">PENGUNJUNG {!! $sortIconNum('nvisitor') !!}</a>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            @forelse($transactions as $row)
                            @php
                            $effectiveStatus = $row->display_status ?? $row->cstatus;
                            $isVoid = in_array($effectiveStatus, ['VOID', 'CANCELLED', 'REFUND']);

                            if ($row->csource === 'OLSERA') {
                            $grossSalesRow = $row->nsubtotal;
                            $netSalesRow = $row->ngrandtotal;

                            if ($row->ntotal_cost !== null) {
                            $modalLabel = 'Rp ' . number_format($row->ntotal_cost, 0, ',', '.');
                            $isModalMissing = false;
                            } else {
                            $modalLabel = '-';
                            $isModalMissing = true;
                            }

                            if ($row->ntotal_profit !== null) {
                            $labaLabel = 'Rp ' . number_format($row->ntotal_profit, 0, ',', '.');
                            $isLabaMissing = false;
                            } else {
                            $labaLabel = '-';
                            $isLabaMissing = true;
                            }
                            } else {
                            $grossSalesRow = $row->nsubtotal + ($row->nshipping_cost ?? 0);
                            $netSalesRow = $isVoid ? 0 : max(0, $row->ngrandtotal - $row->total_void_refund);

                            if ($isVoid) {
                            $modalLabel = 'Rp 0';
                            $labaLabel = 'Rp 0';
                            $isModalMissing = false;
                            $isLabaMissing = false;
                            } elseif ($row->min_cost < 0) {
                                $modalLabel='-' ;
                                $labaLabel='-' ;
                                $isModalMissing=true;
                                $isLabaMissing=true;
                                } else {
                                $modalLabel='Rp ' . number_format($row->total_cost, 0, ',', '.');
                                $laba = $netSalesRow - $row->total_cost;
                                $labaLabel = 'Rp ' . number_format($laba, 0, ',', '.');
                                $isModalMissing = false;
                                $isLabaMissing = false;
                                }
                                }

                                $pName = strtoupper(trim($row->payment_name ?? ''));
                                if (str_contains($pName, 'CASH') || str_contains($pName, 'TUNAI')) {
                                $badgePaymentClass = 'badge-payment-cash';
                                } elseif (str_contains($pName, 'QRIS')) {
                                $badgePaymentClass = 'badge-payment-qris';
                                } elseif (str_contains($pName, 'TRANSFER') || str_contains($pName, 'BCA') || str_contains($pName, 'MANDIRI') || str_contains($pName, 'BRI') || str_contains($pName, 'BNI') || str_contains($pName, 'BANK')) {
                                $badgePaymentClass = 'badge-payment-transfer';
                                } elseif (str_contains($pName, 'DEBIT') || str_contains($pName, 'CREDIT') || str_contains($pName, 'EDC') || str_contains($pName, 'KARTU')) {
                                $badgePaymentClass = 'badge-payment-card';
                                } elseif (str_contains($pName, 'GOPAY') || str_contains($pName, 'OVO') || str_contains($pName, 'DANA') || str_contains($pName, 'SHOPEE')) {
                                $badgePaymentClass = 'badge-payment-ewallet';
                                } else {
                                $badgePaymentClass = 'badge-payment-default';
                                }
                                @endphp
                                <tr>
                                    <td class="text-center">{{ \Carbon\Carbon::parse($row->dtransaction)->format('d/m/Y') }}</td>
                                    <td class="text-center">{{ \Carbon\Carbon::parse($row->dtransaction)->format('d/m/Y H:i') }}</td>
                                    <td class="text-center">
                                        <a href="{{ route('sales.show', ['id' => $row->nid, 'category' => $row->ctransaction_category, 'back' => request()->fullUrl()]) }}" class="fw-bold text-primary text-decoration-none">
                                            {{ $row->cnotransaction }}
                                        </a>
                                        @if($row->csource === 'OLSERA')
                                        <span class="badge bg-warning text-dark ms-1" style="font-size: 10px;">OLSERA</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="badge-payment {{ $badgePaymentClass }}">{{ $row->payment_name ?? '-' }}@if(!empty($row->payment_dual_name) && (float) $row->payment_dual_amount > 0) Rp {{ number_format($row->payment_amount, 0, ',', '.') }}@endif</span>
                                        @if(!empty($row->payment_dual_name))
                                        <span class="text-muted mx-1" style="font-size: 11px;">+</span>
                                        <span class="badge-payment badge-payment-card">{{ $row->payment_dual_name }}@if((float) $row->payment_dual_amount > 0) Rp {{ number_format($row->payment_dual_amount, 0, ',', '.') }}@endif</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($effectiveStatus === 'PAID')
                                        <span class="badge bg-success">PAID</span>
                                        @elseif($isVoid)
                                        <span class="badge bg-danger">{{ $effectiveStatus }}</span>
                                        @else
                                        <span class="badge bg-secondary">{{ $effectiveStatus }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">{{ $row->cashier_name ?? '-' }}</td>
                                    <td class="text-center">{{ $row->final_customer_name }}</td>

                                    <td class="text-center text-muted">Rp {{ number_format($grossSalesRow, 0, ',', '.') }}</td>
                                    <td class="text-center text-danger">{{ $row->total_void_refund > 0 ? '-Rp '.number_format($row->total_void_refund, 0, ',', '.') : 'Rp 0' }}</td>
                                    <td class="text-center text-warning">Rp {{ number_format($row->ndiscount, 0, ',', '.') }}</td>
                                    <td class="text-center">Rp {{ number_format($row->ntax, 0, ',', '.') }}</td>
                                    <td class="text-center">Rp {{ number_format($row->nservice_charge, 0, ',', '.') }}</td>
                                    <td class="text-center">Rp {{ number_format($row->nrounding, 0, ',', '.') }}</td>
                                    <td class="text-center">Rp {{ number_format($row->nshipping_cost ?? 0, 0, ',', '.') }}</td>

                                    <td class="text-center fw-bold text-primary">Rp {{ number_format($netSalesRow, 0, ',', '.') }}</td>

                                    <td class="text-center {{ $isModalMissing ? 'text-danger' : '' }}" title="{{ $isModalMissing ? 'Modal tidak lengkap / kosong (-)' : '' }}">{{ $modalLabel }}</td>
                                    <td class="text-center fw-bold {{ $isLabaMissing ? 'text-danger' : 'text-success' }}" title="{{ $isLabaMissing ? 'Laba tidak lengkap / kosong (-)' : '' }}">{{ $labaLabel }}</td>
                                    <td class="text-center text-muted">-</td>
                                    <td class="text-center">{{ number_format($row->nvisitor ?? 0, 0, ',', '.') }}</td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="19" class="text-center py-4 text-muted">Tidak ada data transaksi yang ditemukan.</td>
                                </tr>
                                @endforelse
                        </tbody>
                    </table>
                </div>

                @if(!request()->has('print') && method_exists($transactions, 'hasPages') && $transactions->hasPages())
                <div class="d-flex justify-content-center pb-3 order-4">
                    {{ $transactions->appends(request()->query())->links('pagination::bootstrap-5') }}
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Filter Modal -->
<div class="modal fade modern-modal" id="filterModal" tabindex="-1" aria-labelledby="filterModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('reports.sales-detail') }}" method="GET">
                <div class="modal-header">
                    <h5 class="modal-title" id="filterModalLabel">Filter Laporan Penjualan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">

                    <div class="mb-3">
                        <div class="row g-2">
                            <div class="col">
                                <label class="form-label text-muted small mb-1">Dari</label>
                                <input type="date" id="start_date" name="start_date" class="form-control" value="{{ $startDate }}" required>
                            </div>
                            <div class="col-auto d-flex align-items-end" style="padding-bottom: 2px;">
                                <button type="button" class="btn btn-link p-1 border-0 sync-date-btn" id="syncDateBtn" title="Samakan Tanggal">
                                    <i class="bi bi-arrow-left-right fs-5"></i>
                                </button>
                            </div>
                            <div class="col">
                                <label class="form-label text-muted small mb-1">Sampai</label>
                                <input type="date" id="end_date" name="end_date" class="form-control" value="{{ $endDate }}" required>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Outlet</label>
                        <select name="outlet_id" id="outlet_id" class="form-select tom-select-filter" placeholder="Semua Outlet" {{ ($isOutletLocked ?? false) ? 'disabled' : '' }}>
                            <option value="" {{ empty($outletId) ? 'selected' : '' }}>Semua Outlet</option>
                            @foreach($outlets as $outlet)
                            <option value="{{ $outlet->nid }}" {{ (string)($outletId ?? '') === (string)$outlet->nid ? 'selected' : '' }}>{{ $outlet->cname }}</option>
                            @endforeach
                        </select>
                        @if($isOutletLocked ?? false)
                        <input type="hidden" name="outlet_id" value="{{ $outletId }}">
                        @endif
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Status Transaksi</label>
                        <select name="status" id="status" class="form-select tom-select-filter" placeholder="Semua Status">
                            <option value="">Semua Status</option>
                            <option value="PAID" {{ $status == 'PAID' ? 'selected' : '' }}>PAID</option>
                            <option value="COMPLETED" {{ $status == 'COMPLETED' ? 'selected' : '' }}>COMPLETED</option>
                            <option value="VOID" {{ $status == 'VOID' ? 'selected' : '' }}>VOID</option>
                            <option value="REFUND" {{ $status == 'REFUND' ? 'selected' : '' }}>REFUND</option>
                            <option value="CANCELLED" {{ $status == 'CANCELLED' ? 'selected' : '' }}>CANCELLED</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Metode Pembayaran</label>
                        <select name="payment_id" id="payment_id" class="form-select tom-select-filter" placeholder="Semua Pembayaran">
                            <option value="">Semua Pembayaran</option>
                            @foreach($payments as $pm)
                            <option value="{{ $pm->nid }}" {{ (string)($paymentId ?? '') === (string)$pm->nid ? 'selected' : '' }}>{{ $pm->cname }}</option>
                            @endforeach
                        </select>
                    </div>

                </div>
                <div class="modal-footer">
                    <a href="{{ route('reports.sales-detail') }}" class="btn btn-outline-secondary">Reset</a>
                    <button type="submit" class="btn btn-primary">Terapkan</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if($canModifyData)
<!-- Import Modal Olsera -->
<div class="modal fade" id="importOlseraModal" tabindex="-1" aria-labelledby="importOlseraModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="importOlseraModalLabel">Import Transaksi Olsera</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('reports.sales-detail.import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="import_outlet_id" class="form-label">Pilih Outlet <span class="text-danger">*</span></label>
                        <select class="form-select @error('outlet_id') is-invalid @enderror" id="import_outlet_id" name="outlet_id" required {{ ($isOutletLocked ?? false) ? 'disabled' : '' }}>
                            @if(!($isOutletLocked ?? false))
                            <option value="">-- Pilih Outlet --</option>
                            @endif
                            @foreach($outlets as $outlet)
                            <option value="{{ $outlet->nid }}" {{ ($outletId == $outlet->nid || (count($outlets) == 1)) ? 'selected' : '' }}>{{ $outlet->cname }}</option>
                            @endforeach
                        </select>
                        @if($isOutletLocked ?? false)
                        <input type="hidden" name="outlet_id" value="{{ $outletId }}">
                        @endif
                        @error('outlet_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-3">
                        <label for="import_file" class="form-label">File Excel (.xlsx, .xls, .csv) <span class="text-danger">*</span></label>
                        <input class="form-control @error('file') is-invalid @enderror" type="file" id="import_file" name="file" accept=".xlsx,.xls,.csv" required>
                        @error('file')
                        <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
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

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {


        document.querySelectorAll('.tom-select-filter').forEach((el) => {
            if (!el.disabled) {
                new TomSelect(el, {
                    create: false,
                    maxItems: 1,
                    sortField: {
                        field: "text",
                        direction: "asc"
                    },
                    placeholder: el.getAttribute('placeholder'),
                    allowEmptyOption: true
                });
            }
        });

        // Add print styling
        const style = document.createElement('style');
        style.innerHTML = `
            @media print {
                .sidebar, nav.navbar, .btn, .filter-chip, .card-header, .pagination, .page-item {
                    display: none !important;
                }
                .main-content {
                    padding: 0 !important;
                }
                .container-fluid {
                    padding: 0 !important;
                }
                .row {
                    margin: 0 !important;
                }
                .col-md-10 {
                    width: 100% !important;
                    padding: 0 !important;
                }
                .card {
                    border: none !important;
                    box-shadow: none !important;
                }
                .card-body {
                    padding: 0 !important;
                }
                .table-responsive {
                    overflow-x: visible !important;
                }
                table th {
                    color: #000 !important;
                    border-bottom: 1px solid #e5e7eb !important;
                    border: 1px solid #e5e7eb !important;
                    background-color: transparent !important;
                    white-space: nowrap !important;
                }
                table td {
                    color: #000 !important;
                    white-space: normal !important;
                    padding: 4px !important;
                    border: 1px solid #e5e7eb !important;
                }
                table {
                    width: 100% !important;
                    font-size: 0.65rem !important;
                    border-collapse: collapse !important;
                }
                .print-grand-total {
                    border: 1px solid #e5e7eb !important;
                    background-color: transparent !important;
                    color: #000 !important;
                    margin-top: 15px !important;
                }
                .print-grand-total * {
                    color: #000 !important;
                    font-size: 0.65rem !important;
                }
                .print-text-black {
                    color: #000 !important;
                    white-space: nowrap !important;
                    font-size: 0.75rem !important;
                }
                .d-print-block {
                    display: block !important;
                }
                a {
                    text-decoration: none !important;
                    color: #000 !important;
                }
                body {
                    margin-top: 1.5cm;
                    margin-bottom: 1.5cm;
                    margin-left: 1cm;
                    margin-right: 1cm;
                }
            }
            @page {
                size: landscape;
                margin: 0;
            }
        `;
        document.head.appendChild(style);

        // Sync Date Button (Modal)
        const syncBtn = document.getElementById('syncDateBtn');
        if (syncBtn) {
            syncBtn.addEventListener('click', function() {
                const startInput = document.getElementById('start_date');
                const endInput = document.getElementById('end_date');
                if (startInput && endInput && startInput.value) {
                    endInput.value = startInput.value;
                }
            });
        }

        // Sync Date Button (Dropdown)
        document.querySelectorAll('.dropdown-sync-date-btn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const form = this.closest('form');
                if (form) {
                    const startInp = form.querySelector('input[name="start_date"]');
                    const endInp = form.querySelector('input[name="end_date"]');
                    if (startInp && endInp) {
                        if (startInp.value) {
                            endInp.value = startInp.value;
                        } else if (endInp.value) {
                            startInp.value = endInp.value;
                        }
                    }
                }
            });
        });

        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('print')) {
            window.print();
        }
    });
</script>
@endpush