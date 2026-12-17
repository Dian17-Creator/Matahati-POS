@extends('layouts.app')

@section('title', 'Daftar Laporan / Qty Produk Terjual')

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
        text-transform: uppercase;
        font-size: 0.8rem;
        letter-spacing: 0.5px;
        border-bottom: 2px solid #e2e8f0;
    }
    .table td { padding: 0.8rem 0.75rem !important; }
    .summary-label { font-size: 0.78rem; color: #64748b; font-weight: 600; }
    .summary-value { font-size: 1.05rem; font-weight: 700; color: #0f172a; }
    @media print {
        .sidebar, nav.navbar, .btn, .filter-chip, .card-header, .pagination, .page-item, .d-print-none { display: none !important; }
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

    $sortUrl = function (string $col, string $defaultDir) use ($sortCol, $sortDir): string {
        $nextDir = $sortCol === $col ? ($sortDir === 'asc' ? 'desc' : 'asc') : $defaultDir;
        return request()->fullUrlWithQuery(['sort_col' => $col, 'sort_dir' => $nextDir, 'page' => 1]);
    };
    $sortIcon = function (string $col) use ($sortCol, $sortDir): string {
        if ($sortCol !== $col) {
            return '<i class="bi bi-arrow-down-up ms-1 text-muted opacity-25" style="font-size: 0.7rem;"></i>';
        }
        return $sortDir === 'asc' ? '<i class="bi bi-caret-up-fill ms-1"></i>' : '<i class="bi bi-caret-down-fill ms-1"></i>';
    };
    $queryWithout = fn (array $keys): array => request()->except(array_merge($keys, ['page']));
@endphp

<!-- Header cetak (hanya tampil saat print) -->
<div class="d-none d-print-block mb-4">
    <h6 class="mb-1 fw-semibold">Laporan Qty Produk Terjual</h6>
    <div style="font-size: 0.7rem;">
        <div>Periode {{ \Carbon\Carbon::parse($startDate)->format('d F Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d F Y') }}</div>
        <div>Dibuat pada {{ \Carbon\Carbon::now()->format('d F Y H:i') }}</div>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-3 col-xl-3 d-print-none">
        @include('reports.partials.sidebar_card', ['activeReport' => 'product_qty'])
    </div>

    <div class="col-12 col-lg-9 col-xl-9">
        <div class="card shadow-sm" style="border-radius: 12px; border: 1px solid #e2e8f0 !important;">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <h5 class="mb-0 fw-bold text-dark" style="font-size: 1.1rem;">Qty Produk Terjual</h5>
                <div class="d-flex gap-2">
                    <a href="{{ route('reports.product-qty.export', request()->query()) }}" class="btn btn-outline-success btn-sm">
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

                    <!-- Periode -->
                    <div class="dropdown d-inline-block">
                        <button type="button" class="filter-chip filter-chip-date dropdown-toggle border-0" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <i class="bi bi-calendar"></i> {{ $periodLabel }}
                            <i class="bi bi-chevron-down ms-1" style="font-size: 0.65rem; opacity: 0.75;"></i>
                        </button>
                        <div class="dropdown-menu filter-dropdown-menu shadow border-0 p-2" style="min-width: 320px;">
                            @php
                                $quickRanges = [
                                    'Hari Ini' => [today(), today()],
                                    'Kemarin' => [today()->subDay(), today()->subDay()],
                                    '7 Hari Terakhir' => [today()->subDays(6), today()],
                                    'Bulan Ini' => [now()->startOfMonth(), now()->endOfMonth()],
                                    'Bulan Lalu' => [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()],
                                ];
                            @endphp
                            <div class="px-2 py-1 text-muted text-center small fw-bold">Pilih Cepat</div>
                            @foreach($quickRanges as $label => [$from, $to])
                            <a class="dropdown-item rounded py-1 px-2" href="{{ route('reports.product-qty', array_merge($queryWithout(['start_date', 'end_date']), ['start_date' => $from->format('Y-m-d'), 'end_date' => $to->format('Y-m-d')])) }}">{{ $label }}</a>
                            @endforeach

                            <hr class="dropdown-divider my-2">
                            <form action="{{ route('reports.product-qty') }}" method="GET" class="px-1">
                                @foreach($queryWithout(['start_date', 'end_date']) as $key => $value)
                                    @if(is_scalar($value) && $value !== '')
                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                    @endif
                                @endforeach
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <div class="flex-grow-1">
                                        <label class="form-label small text-muted mb-1 fw-semibold">Dari</label>
                                        <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $startDate }}" required>
                                    </div>
                                    <div class="flex-grow-1">
                                        <label class="form-label small text-muted mb-1 fw-semibold">Sampai</label>
                                        <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $endDate }}" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-sm w-100 text-white fw-semibold" style="background-color: #0ea5e9; border-color: #0ea5e9;">Terapkan Tanggal</button>
                            </form>
                        </div>
                    </div>

                    <!-- Pencarian produk -->
                    <div class="ms-auto position-relative" style="min-width: 260px;">
                        <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted" style="left: 10px; font-size: 0.8rem;"></i>
                        <input type="search" id="productSearchInput" value="{{ $search }}" class="form-control form-control-sm ps-4" placeholder="Cari produk..." autocomplete="off">
                    </div>
                </div>

                <div id="reportResults">
                <!-- Ringkasan -->
                <div class="p-3">
                    <div class="border rounded-3 overflow-hidden">
                        <div class="px-3 py-2 bg-light small text-secondary fw-semibold">Ringkasan</div>
                        <div class="row g-0 text-nowrap">
                            <div class="col-6 col-md-3 p-3 border-end">
                                <div class="summary-label">Qty Terjual</div>
                                <div class="summary-value">{{ $rupiah($summary->total_qty ?? 0) }}</div>
                            </div>
                            <div class="col-6 col-md-3 p-3 border-end">
                                <div class="summary-label">Total Harga Beli</div>
                                <div class="summary-value">{{ $rupiah($summary->total_modal ?? 0) }}</div>
                            </div>
                            <div class="col-6 col-md-3 p-3 border-end">
                                <div class="summary-label">Total Harga Jual Online</div>
                                <div class="summary-value">{{ $rupiah($summary->total_online ?? 0) }}</div>
                            </div>
                            <div class="col-6 col-md-3 p-3">
                                <div class="summary-label">Total Harga Jual di Toko</div>
                                <div class="summary-value">{{ $rupiah($summary->total_toko ?? 0) }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabel -->
                <div class="table-responsive px-3 pb-3">
                    <table class="table table-bordered table-hover align-middle mb-0 text-nowrap">
                        <thead class="table-light text-secondary">
                            <tr>
                                <th class="py-3"><a href="{{ $sortUrl('item_name', 'asc') }}" class="text-decoration-none text-secondary">PRODUK {!! $sortIcon('item_name') !!}</a></th>
                                <th class="py-3"><a href="{{ $sortUrl('category_name', 'asc') }}" class="text-decoration-none text-secondary">KATEGORI {!! $sortIcon('category_name') !!}</a></th>
                                <th class="py-3 text-center"><a href="{{ $sortUrl('total_qty', 'desc') }}" class="text-decoration-none text-secondary">QTY TERJUAL {!! $sortIcon('total_qty') !!}</a></th>
                                <th class="py-3 text-end">HARGA BELI</th>
                                <th class="py-3 text-end"><a href="{{ $sortUrl('total_modal', 'desc') }}" class="text-decoration-none text-secondary">SUBTOTAL {!! $sortIcon('total_modal') !!}</a></th>
                                <th class="py-3 text-end"><a href="{{ $sortUrl('total_online', 'desc') }}" class="text-decoration-none text-secondary">HARGA JUAL ONLINE {!! $sortIcon('total_online') !!}</a></th>
                                <th class="py-3 text-end"><a href="{{ $sortUrl('total_toko', 'desc') }}" class="text-decoration-none text-secondary">HARGA JUAL DI TOKO {!! $sortIcon('total_toko') !!}</a></th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            @forelse($items as $row)
                            <tr>
                                <td class="fw-semibold text-dark">
                                    {{ $row->item_name }}
                                    @php
                                        $comboChildren = $comboItemsByProduct->get($row->nid_product, collect());
                                    @endphp
                                    @if($comboChildren->isNotEmpty())
                                        <span class="badge bg-info text-dark ms-1" style="font-size: 10px;">PAKET</span>
                                        <div class="mt-1 ps-2 border-start border-2 fw-normal">
                                            @foreach($comboChildren as $comboChild)
                                                <div class="text-muted" style="font-size: 0.78rem; line-height: 1.35;">
                                                    {{ $rupiah((float) $comboChild->nqty * (float) $row->total_qty) }} x {{ $comboChild->product?->cname ?? 'Produk' }}
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td>{{ $row->category_name }}</td>
                                <td class="text-center fw-bold">{{ $rupiah($row->total_qty) }}</td>
                                <td class="text-end">{{ $rupiah($row->harga_beli) }}</td>
                                <td class="text-end">{{ $rupiah($row->total_modal) }}</td>
                                <td class="text-end">{{ $rupiah($row->total_online) }}</td>
                                <td class="text-end fw-bold text-primary">{{ $rupiah($row->total_toko) }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">Tidak ada produk terjual pada periode dan filter yang dipilih.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if(!request()->has('print') && $items->hasPages())
                <div class="d-flex justify-content-center pb-3 d-print-none">
                    {{ $items->links('pagination::bootstrap-5') }}
                </div>
                @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (new URLSearchParams(window.location.search).has('print')) {
            window.print();
        }

        const searchInput = document.getElementById('productSearchInput');
        const results = document.getElementById('reportResults');
        let debounceTimer = null;
        let activeRequest = null;

        function buildUrl(baseUrl) {
            const url = new URL(baseUrl, window.location.origin);
            const keyword = searchInput.value.trim();
            if (keyword) {
                url.searchParams.set('search', keyword);
            } else {
                url.searchParams.delete('search');
            }
            return url;
        }

        function loadResults() {
            const url = buildUrl(window.location.href);
            url.searchParams.delete('page');

            if (activeRequest) {
                activeRequest.abort();
            }
            activeRequest = new AbortController();
            results.style.opacity = '0.5';

            fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: activeRequest.signal,
            })
                .then(response => response.text())
                .then(html => {
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const fresh = doc.getElementById('reportResults');
                    if (fresh) {
                        results.innerHTML = fresh.innerHTML;
                        window.history.replaceState(null, '', url);
                    }
                    results.style.opacity = '';
                })
                .catch(error => {
                    if (error.name !== 'AbortError') {
                        results.style.opacity = '';
                    }
                });
        }

        searchInput.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(loadResults, 300);
        });

        searchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
        });

        // Link, tombol Excel/PDF, dan form tanggal membawa kata kunci pencarian terbaru.
        document.querySelectorAll('.card-header a[href*="product-qty"], .dropdown-menu a[href*="product-qty"]').forEach(function (link) {
            link.addEventListener('click', function () {
                this.href = buildUrl(this.href).toString();
            });
        });

        document.querySelectorAll('form[action*="product-qty"]').forEach(function (form) {
            form.addEventListener('submit', function () {
                let hidden = form.querySelector('input[name="search"]');
                if (!hidden) {
                    hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'search';
                    form.appendChild(hidden);
                }
                hidden.value = searchInput.value.trim();
            });
        });
    });
</script>
@endpush
