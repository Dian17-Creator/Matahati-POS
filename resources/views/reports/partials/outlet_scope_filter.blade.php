{{-- Filter cakupan outlet laporan: gabungan department (default) atau per outlet. Butuh $outletScope dan $routeName. --}}
@php
    $scopeMode = $outletScope['mode'];
    $scopeOptions = $outletScope['options'];
    $baseQuery = request()->except(['outlet_id', 'page']);
    $departmentLabel = $outletScope['departmentName'] ?? 'Department';
    $isCombinedMode = $scopeMode === 'department';
@endphp

@if($scopeMode === 'all' || $scopeOptions->count() > 1)
<div class="dropdown d-inline-block">
    <button type="button" class="filter-chip {{ $scopeMode === 'outlet' ? 'filter-chip-active' : 'filter-chip-inactive' }} dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Pilih cakupan outlet">
        <i class="bi {{ $scopeMode === 'outlet' ? 'bi-shop' : 'bi-diagram-3' }}"></i> {{ $outletScope['label'] }}
        @if($isCombinedMode)
            <span class="ms-1 opacity-75" style="font-size: 0.75rem;">({{ $scopeOptions->count() }} outlet)</span>
        @endif
        <i class="bi bi-chevron-down ms-1" style="font-size: 0.65rem; opacity: 0.75;"></i>
    </button>
    <div class="dropdown-menu filter-dropdown-menu shadow border-0 p-0" style="min-width: 260px;">
        <div class="py-1" style="max-height: 280px; overflow-y: auto;">
            @if($scopeMode === 'all')
                <a class="dropdown-item active" href="{{ route($routeName, $baseQuery) }}">Semua Outlet</a>
            @else
                <a class="dropdown-item {{ $isCombinedMode ? 'active' : '' }}" href="{{ route($routeName, $baseQuery) }}">
                    <span>Gabungan {{ $departmentLabel }}</span>
                    @if($isCombinedMode)<i class="bi bi-check-lg ms-auto"></i>@endif
                </a>
                <div class="dropdown-divider my-1"></div>
                <div class="px-3 py-1 text-muted small fw-semibold">Per Outlet</div>
            @endif
            @foreach($scopeOptions as $outlet)
                <a class="dropdown-item {{ (int) $outletScope['selectedOutletId'] === (int) $outlet->nid ? 'active' : '' }}" href="{{ route($routeName, array_merge($baseQuery, ['outlet_id' => $outlet->nid])) }}">
                    <span>{{ $outlet->cname }}</span>
                    @if((int) $outletScope['selectedOutletId'] === (int) $outlet->nid)<i class="bi bi-check-lg ms-auto"></i>@endif
                </a>
            @endforeach
        </div>
    </div>
</div>
@endif
