@php
    $selectedOutletIds = $selectedOutletIds ?? [];
    $currentBusinessId = $currentBusinessId ?? null;
@endphp

<div class="mb-3">
    <label class="form-label">Outlet</label>
    <div class="dropdown business-outlet-dropdown">
        <button class="btn btn-outline-secondary w-100 text-start dropdown-toggle d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
            <span><i class="bi bi-shop me-2"></i><span class="selected-text">Pilih Outlet...</span></span>
        </button>
        <ul class="dropdown-menu w-100 p-2 shadow" style="max-height: 250px; overflow-y: auto;">
            @foreach($outlets as $outlet)
            @php
                $belongsToOtherBusiness = $outlet->nid_business && (int) $outlet->nid_business !== (int) $currentBusinessId;
            @endphp
            <li>
                <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                    <input class="form-check-input me-2 business-outlet-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="outlet_ids[]" value="{{ $outlet->nid }}" id="{{ $dropdownId }}_outlet_{{ $outlet->nid }}" data-name="{{ $outlet->cname }}" {{ in_array((int) $outlet->nid, $selectedOutletIds, true) ? 'checked' : '' }}>
                    <label class="form-check-label w-100 ms-2" for="{{ $dropdownId }}_outlet_{{ $outlet->nid }}" style="cursor:pointer;">
                        {{ $outlet->cname }}
                        @if($belongsToOtherBusiness && $outlet->business)
                        <span class="text-muted small">({{ $outlet->business->cbusinessname }})</span>
                        @endif
                    </label>
                </div>
            </li>
            @endforeach
        </ul>
    </div>
    <div class="form-text">Outlet yang dipilih akan dipindahkan dari bisnis sebelumnya.</div>
</div>
