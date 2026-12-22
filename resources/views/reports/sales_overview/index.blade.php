@extends('layouts.app')

@section('title', 'Daftar Laporan / Laporan Keseluruhan Penjualan')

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
        white-space: nowrap;
        flex-shrink: 0;
        cursor: pointer;
        user-select: none;
        transition: all 0.2s ease;
    }
    .filter-chip i { margin-right: 6px; }
    .filter-chip-active { background-color: #0ea5e9; color: #fff; border: 1px solid #0ea5e9; }
    .filter-chip-inactive { background-color: #fff; color: #0ea5e9; border: 1px solid #0ea5e9; }
    .filter-chip-date { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
    .filter-chip-date i { color: #b63352; }
    .filter-chip.dropdown-toggle::after { display: none !important; }
    .filter-dropdown-menu {
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        font-size: 0.85rem;
        z-index: 1060 !important;
    }
    .filter-dropdown-menu .dropdown-item { padding: 7px 14px; font-weight: 500; color: #334155; display: flex; align-items: center; }
    .filter-dropdown-menu .dropdown-item:hover { background-color: #f1f5f9; color: #0ea5e9; }
    .filter-dropdown-menu .dropdown-item.active { background-color: #e0f2fe; color: #0284c7; font-weight: 600; }
    .table-light th {
        background-color: #f8fafc;
        color: #475569;
        font-weight: 600;
        font-size: 0.82rem;
        border-bottom: 2px solid #e2e8f0;
    }
    .table td { padding: 0.7rem 0.75rem !important; }
    .overview-toggle {
        width: 100%;
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: none;
        border: 0;
        padding: 14px 4px;
        margin-bottom: 4px;
        font-size: 0.9rem;
        font-weight: 500;
        color: #334155;
    }
    .sync-date-btn {
        color: #94a3b8 !important;
        transition: color 0.2s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .sync-date-btn:hover { color: #0ea5e9 !important; }
    .overview-box { border-radius: 0 !important; }
    .overview-box .table-bordered > :not(caption) > * > * { border-width: 0 0 1px 0; border-color: #eef1f5; }
    .overview-box .table-bordered > :not(caption) > * > * + * { border-width: 0 0 1px 1px; }
    .overview-box .table-bordered > thead > tr > * { border-color: #e6eaf0; }
    .overview-toggle i { transition: transform 0.2s ease; }
    .overview-toggle[aria-expanded="true"] i { transform: rotate(180deg); }
    @media print {
        .sidebar, nav.navbar, .btn, .filter-chip, .card-header, .d-print-none { display: none !important; }
        .overview-toggle i { display: none; }
        .card { border: none !important; box-shadow: none !important; }
        table { width: 100% !important; font-size: 0.7rem !important; border-collapse: collapse !important; }
        table th, table td { border: 1px solid #e5e7eb !important; color: #000 !important; background: transparent !important; }
        .d-print-block { display: block !important; }
        @page { size: landscape; }
    }
</style>
@endpush

@section('content')
@php
    $formatDate = fn (string $date): string => \Carbon\Carbon::parse($date)->format('d M Y');
    $periodLabel = $startDate === $endDate ? $formatDate($startDate) : $formatDate($startDate) . ' - ' . $formatDate($endDate);
    $rupiah = fn ($value): string => number_format((float) $value, 0, ',', '.');
    $queryWithout = fn (array $keys): array => request()->except(array_merge($keys, ['page']));
@endphp

<!-- Header cetak (hanya tampil saat print) -->
<div class="d-none d-print-block mb-4">
    <h6 class="mb-1 fw-semibold">Laporan Keseluruhan Penjualan</h6>
    <div style="font-size: 0.7rem;">
        <div>Periode {{ \Carbon\Carbon::parse($startDate)->format('d F Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d F Y') }}</div>
        <div>Outlet: {{ $outletScope['label'] }}</div>
        <div>Dibuat pada {{ \Carbon\Carbon::now()->format('d F Y H:i') }}</div>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-3 col-xl-3 d-print-none">
        @include('reports.partials.sidebar_card', ['activeReport' => 'sales_overview'])
    </div>

    <div class="col-12 col-lg-9 col-xl-9">
        <div class="card shadow-sm" style="border-radius: 12px; border: 1px solid #e2e8f0 !important;">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <h5 class="mb-0 fw-bold text-dark" style="font-size: 1.1rem;">Laporan Keseluruhan Penjualan</h5>
                <div class="d-flex gap-2">
                    <a href="{{ route('reports.sales-overview.export', request()->query()) }}" class="btn btn-outline-success btn-sm">
                        <i class="bi bi-file-earmark-excel"></i> Excel
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['print' => 1]) }}" target="_blank" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-file-earmark-pdf"></i> Cetak / PDF
                    </a>
                </div>
            </div>

            <div class="card-body p-0">
                <!-- Filter -->
                <div class="px-4 py-3 bg-light d-print-none d-flex align-items-center flex-wrap" style="border-bottom: 2px solid #f1f5f9; gap: 8px; position: relative; z-index: 30;">
                    <span class="fw-bold me-1 text-secondary" style="font-size: 0.85rem;">FILTER :</span>

                    <!-- Cakupan outlet: gabungan department / per outlet -->
                    @include('reports.partials.outlet_scope_filter', ['routeName' => 'reports.sales-overview'])

                    <!-- Periode -->
                    <div class="dropdown d-inline-block">
                        <button type="button" class="filter-chip filter-chip-date dropdown-toggle border-0" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Ubah Periode Tanggal">
                            <i class="bi bi-calendar"></i> {{ $periodLabel }}
                            <i class="bi bi-chevron-down ms-1" style="font-size: 0.65rem; opacity: 0.75;"></i>
                        </button>
                        <div class="dropdown-menu filter-dropdown-menu shadow border-0 p-2" style="min-width: 350px;">
                            @php
                                $quickRanges = [
                                    'Hari Ini' => [today(), today()],
                                    'Kemarin' => [today()->subDay(), today()->subDay()],
                                    '7 Hari Lalu' => [today()->subDays(6), today()],
                                    'Bulan Ini' => [now()->startOfMonth(), now()->endOfMonth()],
                                    'Bulan Lalu' => [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()],
                                ];
                            @endphp
                            <div class="px-2 py-1 text-muted text-center small fw-bold">Pilih Cepat</div>
                            @foreach($quickRanges as $label => [$from, $to])
                            <a class="dropdown-item rounded py-1 px-2" href="{{ route('reports.sales-overview', array_merge($queryWithout(['start_date', 'end_date']), ['start_date' => $from->format('Y-m-d'), 'end_date' => $to->format('Y-m-d')])) }}">{{ $label }}</a>
                            @endforeach

                            <hr class="dropdown-divider my-2">
                            <div class="px-2 py-1 text-muted small fw-semibold">Custom Tanggal</div>
                            <form action="{{ route('reports.sales-overview') }}" method="GET" class="px-1">
                                @foreach($queryWithout(['start_date', 'end_date']) as $key => $value)
                                    @if(is_scalar($value) && $value !== '')
                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                    @endif
                                @endforeach
                                <div class="d-flex align-items-center gap-2 flex-nowrap mb-2">
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <label class="form-label small text-muted mb-1 fw-semibold" style="font-size: 0.75rem;">Dari</label>
                                        <input type="date" name="start_date" class="form-control form-control-sm px-2 text-center" style="font-size: 0.82rem;" value="{{ $startDate }}" required>
                                    </div>
                                    <div class="d-flex align-items-center flex-shrink-0" style="padding-top: 25px;">
                                        <button type="button" class="btn btn-link p-1 border-0 sync-date-btn dropdown-sync-date-btn" title="Samakan Tanggal">
                                            <i class="bi bi-arrow-left-right fs-6"></i>
                                        </button>
                                    </div>
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <label class="form-label small text-muted mb-1 fw-semibold" style="font-size: 0.75rem;">Sampai</label>
                                        <input type="date" name="end_date" class="form-control form-control-sm px-2 text-center" style="font-size: 0.82rem;" value="{{ $endDate }}" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-sm w-100 py-1 mt-1 mb-2 text-white fw-semibold" style="background-color: #0ea5e9; border-color: #0ea5e9;">Terapkan Tanggal</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div id="reportResults" class="p-3">
                    <!-- Ringkasan Diskon -->
                    <button class="overview-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#secDiscount" aria-expanded="false">
                        <span>Ringkasan Diskon</span><i class="bi bi-chevron-down"></i>
                    </button>
                    <div class="collapse" id="secDiscount">
                        <div class="border overflow-hidden overview-box mb-4">
                            <div class="px-3 py-2 bg-light small text-secondary fw-semibold">Ringkasan</div>
                            <div class="px-3 py-2 small">
                                <div>Qty Pesanan: <strong>{{ $rupiah($discount['total_qty']) }}</strong></div>
                                <div>Jumlah Diskon (IDR): <strong>IDR {{ $rupiah($discount['total_discount']) }}</strong></div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered align-middle mb-0 text-nowrap">
                                    <thead class="table-light text-secondary">
                                        <tr>
                                            <th class="py-2">Sumber Penjualan</th>
                                            <th class="py-2">Kode Diskon</th>
                                            <th class="py-2">Nama Diskon</th>
                                            <th class="py-2 text-end">Jumlah Diskon</th>
                                            <th class="py-2 text-end">Qty Pesanan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="small">
                                        @forelse($discount['rows'] as $row)
                                        <tr>
                                            <td>{{ $row->source_label }}</td>
                                            <td>{{ $row->discount_code }}</td>
                                            <td>{{ $row->discount_name ?: '-' }}</td>
                                            <td class="text-end">IDR {{ $rupiah($row->total_discount) }}</td>
                                            <td class="text-end">{{ $rupiah($row->total_qty) }}</td>
                                        </tr>
                                        @empty
                                        <tr><td colspan="5" class="text-center text-muted py-3">No Data</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Pesanan Dibatalkan -->
                    <button class="overview-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#secCancelled" aria-expanded="false">
                        <span>Pesanan Dibatalkan</span><i class="bi bi-chevron-down"></i>
                    </button>
                    <div class="collapse" id="secCancelled">
                        <div class="border overflow-hidden overview-box mb-4">
                            <div class="px-3 py-2 bg-light small text-secondary fw-semibold">Ringkasan</div>
                            <div class="table-responsive">
                                <table class="table table-bordered align-middle mb-0 text-nowrap">
                                    <thead class="table-light text-secondary">
                                        <tr>
                                            <th class="py-2">Sumber Penjualan</th>
                                            <th class="py-2 text-center">Total Pesanan</th>
                                            <th class="py-2 text-end">Qty Pesanan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="small">
                                        @forelse($cancelled['rows'] as $row)
                                        <tr>
                                            <td>{{ $row->source_label }}</td>
                                            <td class="text-center">IDR {{ $rupiah($row->total_amount) }}</td>
                                            <td class="text-end">{{ $rupiah($row->total_qty) }}</td>
                                        </tr>
                                        @empty
                                        <tr><td colspan="3" class="text-center text-muted py-3">No Data</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Ringkasan Metode Pembayaran -->
                    <button class="overview-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#secPayment" aria-expanded="false">
                        <span>Ringkasan Metode Pembayaran</span><i class="bi bi-chevron-down"></i>
                    </button>
                    <div class="collapse" id="secPayment">
                        <div class="border overflow-hidden overview-box mb-2">
                            <div class="px-3 py-2 bg-light small text-secondary fw-semibold">Ringkasan</div>
                            <div class="px-3 py-2 small">
                                <div>Jumlah (IDR): <strong>IDR {{ $rupiah($payment['total_amount']) }}</strong></div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered align-middle mb-0 text-nowrap">
                                    <thead class="table-light text-secondary">
                                        <tr>
                                            <th class="py-2">Cara Pembayaran</th>
                                            <th class="py-2 text-end">Total Penjualan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="small">
                                        @forelse($payment['rows'] as $row)
                                        <tr>
                                            <td>{{ $row->payment_label }}</td>
                                            <td class="text-end">IDR {{ $rupiah($row->total_amount) }}</td>
                                        </tr>
                                        @empty
                                        <tr><td colspan="2" class="text-center text-muted py-3">No Data</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.dropdown-sync-date-btn').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const form = this.closest('form');
                const startInput = form.querySelector('input[name="start_date"]');
                const endInput = form.querySelector('input[name="end_date"]');
                if (startInput.value) {
                    endInput.value = startInput.value;
                } else if (endInput.value) {
                    startInput.value = endInput.value;
                }
            });
        });

        if (new URLSearchParams(window.location.search).has('print')) {
            document.querySelectorAll('#reportResults .collapse').forEach(function (el) { el.classList.add('show'); });
            window.print();
        }
    });
</script>
@endpush
