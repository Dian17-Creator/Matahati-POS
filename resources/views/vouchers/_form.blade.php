@php
    $isEdit = isset($voucher);
    $isUnlimitedEnd = old('_token')
        ? (bool) old('unlimited_dend')
        : ($isEdit ? is_null($voucher->dend) : false);
    $isUnlimitedQty = old('_token')
        ? (bool) old('unlimited_nqty')
        : ($isEdit ? is_null($voucher->nqty) : false);

    $formAllOutlets = old('_token')
        ? (bool) old('all_outlets')
        : ($isEdit
            ? is_null($voucher->nid_outlet)
            : (empty($selectedOutletId) && ($isSuperAdmin || $outlets->count() > 1)));

    $formOutletIds = old('_token')
        ? array_map('intval', (array) old('outlet_ids', []))
        : ($isEdit
            ? ($voucher->nid_outlet ? [(int) $voucher->nid_outlet] : [])
            : (!empty($selectedOutletId)
                ? [(int) $selectedOutletId]
                : ($outlets->count() === 1 ? [(int) $outlets->first()->nid] : [])));

    $formCategoryNames = old('_token')
        ? array_map(fn ($n) => mb_strtoupper(trim((string) $n)), (array) old('category_names', []))
        : ($isEdit
            ? $voucher->grpProducts
                ->pluck('cname')
                ->filter()
                ->map(fn ($n) => mb_strtoupper(trim((string) $n)))
                ->unique()
                ->values()
                ->all()
            : []);
    $formAllCategories = old('_token')
        ? ((bool) old('all_categories') || empty($formCategoryNames))
        : empty($formCategoryNames);

    $formProductNames = old('_token')
        ? array_map(fn ($n) => mb_strtoupper(trim((string) $n)), (array) old('product_names', []))
        : ($isEdit
            ? $voucher->products
                ->pluck('cname')
                ->filter()
                ->map(fn ($n) => mb_strtoupper(trim((string) $n)))
                ->unique()
                ->values()
                ->all()
            : []);
    $formAllProducts = old('_token')
        ? ((bool) old('all_products') || empty($formProductNames))
        : empty($formProductNames);

    $formCustTypeNames = old('_token')
        ? array_map(fn ($n) => mb_strtoupper(trim((string) $n)), (array) old('cust_type_names', []))
        : ($isEdit
            ? $voucher->custTypes
                ->pluck('cname')
                ->filter()
                ->map(fn ($n) => mb_strtoupper(trim((string) $n)))
                ->unique()
                ->values()
                ->all()
            : []);
    $formAllCustTypes = old('_token')
        ? ((bool) old('all_cust_types') || empty($formCustTypeNames))
        : empty($formCustTypeNames);

    $formComboNames = old('_token')
        ? array_map(fn ($n) => mb_strtoupper(trim((string) $n)), (array) old('combo_names', []))
        : ($isEdit
            ? $voucher->comboProducts
                ->pluck('cname')
                ->filter()
                ->map(fn ($n) => mb_strtoupper(trim((string) $n)))
                ->unique()
                ->values()
                ->all()
            : []);
    $formAllCombos = old('_token')
        ? ((bool) old('all_combos') || empty($formComboNames))
        : empty($formComboNames);
@endphp

<div class="px-lg-4 px-2">
<div class="row g-3">
    <!-- Left Column: Rincian Diskon -->
    <div class="col-lg-8">
        <div class="card olsera-panel-card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <h5 class="mb-0 fw-semibold">{{ $isEdit ? 'Ubah Voucher: ' . $voucher->ckode : 'Tambah Voucher Baru' }}</h5>
                @if(!empty($inlineCancel))
                <button type="button" class="btn btn-light border btn-sm px-3 js-cancel-inline-edit">
                    Kembali
                </button>
                @else
                <a href="{{ $isEdit ? route('vouchers.show', $voucher->nid) : route('vouchers.index') }}" class="btn btn-light border btn-sm px-3">
                    Kembali
                </a>
                @endif
            </div>
            <div class="card-body p-4">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="ckode" class="form-label">Kode Voucher <span class="text-danger">*</span></label>
                        <input type="text" class="form-control @error('ckode') is-invalid @enderror" id="ckode" name="ckode" value="{{ old('ckode', $isEdit ? $voucher->ckode : '') }}" required>
                        @error('ckode') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="cstatus" class="form-label">Status <span class="text-danger">*</span></label>
                        <select class="form-select @error('cstatus') is-invalid @enderror" id="cstatus" name="cstatus" required>
                            @php $statusUpper = strtoupper((string) old('cstatus', $isEdit ? $voucher->cstatus : 'Active')); @endphp
                            <option value="Active" {{ $statusUpper === 'ACTIVE' || $statusUpper === '1' || $statusUpper === 'AKTIF' ? 'selected' : '' }}>Aktif</option>
                            <option value="Inactive" {{ $statusUpper === 'INACTIVE' || $statusUpper === '0' || $statusUpper === 'NON-AKTIF' ? 'selected' : '' }}>Non-Aktif</option>
                        </select>
                        @error('cstatus') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-12 mb-3">
                        <label for="cdesc" class="form-label">Deskripsi</label>
                        <textarea class="form-control @error('cdesc') is-invalid @enderror" id="cdesc" name="cdesc" rows="2">{{ old('cdesc', $isEdit ? $voucher->cdesc : '') }}</textarea>
                        @error('cdesc') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-12 mb-3">
                        <label class="form-label">Pilih Outlet (Multi Outlet) <span class="text-danger">*</span></label>
                        <div class="dropdown voucher-outlet-dropdown @error('outlet_ids') is-invalid @enderror">
                            <button class="btn btn-outline-secondary w-100 text-start dropdown-toggle d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                                <span><i class="bi bi-shop me-2"></i> <span class="selected-text">Pilih Outlet...</span></span>
                            </button>
                            <ul class="dropdown-menu w-100 p-2 shadow" style="max-height: 250px; overflow-y: auto;">
                                @if($isSuperAdmin || $outlets->count() > 1)
                                <li>
                                    <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                        <input class="form-check-input me-2 all-outlets-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="all_outlets" value="1" id="form_all_outlets" {{ $formAllOutlets ? 'checked' : '' }}>
                                        <label class="form-check-label w-100 ms-2 fw-semibold" for="form_all_outlets" style="cursor:pointer;">
                                            Semua Outlet
                                        </label>
                                    </div>
                                </li>
                                <li><hr class="dropdown-divider my-1"></li>
                                @endif
                                @foreach($outlets as $outlet)
                                <li>
                                    <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                        <input class="form-check-input me-2 outlet-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="outlet_ids[]" value="{{ $outlet->nid }}" id="form_outlet_{{ $outlet->nid }}" data-name="{{ $outlet->cname }}" {{ in_array((int) $outlet->nid, $formOutletIds, true) ? 'checked' : '' }}>
                                        <label class="form-check-label w-100 ms-2" for="form_outlet_{{ $outlet->nid }}" style="cursor:pointer;">
                                            {{ $outlet->cname }}
                                        </label>
                                    </div>
                                </li>
                                @endforeach
                            </ul>
                        </div>
                        @error('outlet_ids') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        <div class="form-text small text-muted">
                            {{ $isEdit ? 'Centang outlet tujuan. Jika memilih lebih dari 1 outlet, voucher baru akan dibuat untuk outlet tambahan.' : 'Centang satu atau beberapa outlet (otomatis dibuatkan baris per outlet), atau pilih Semua Outlet.' }}
                        </div>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="dstart" class="form-label">Tanggal Mulai <span class="text-danger">*</span></label>
                        <input type="date" class="form-control @error('dstart') is-invalid @enderror" id="dstart" name="dstart" value="{{ old('dstart', $isEdit && $voucher->dstart ? \Carbon\Carbon::parse($voucher->dstart)->format('Y-m-d') : '') }}" required>
                        @error('dstart') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="dend" class="form-label">Tanggal Berakhir</label>
                        <input type="date" class="form-control @error('dend') is-invalid @enderror" id="dend" name="dend" value="{{ $isUnlimitedEnd ? '' : old('dend', $isEdit && $voucher->dend ? \Carbon\Carbon::parse($voucher->dend)->format('Y-m-d') : '') }}" {{ $isUnlimitedEnd ? 'disabled' : 'required' }}>
                        <div class="form-check form-switch mt-1">
                            <input class="form-check-input js-unlimited-toggle" type="checkbox" role="switch" id="unlimited_dend" name="unlimited_dend" value="1" data-target="#dend" {{ $isUnlimitedEnd ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="unlimited_dend">Tidak ada kadaluarsa (Unlimited)</label>
                        </div>
                        @error('dend') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="nqty" class="form-label">Total Kuota (Qty)</label>
                        <input type="number" min="1" class="form-control @error('nqty') is-invalid @enderror" id="nqty" name="nqty" value="{{ $isUnlimitedQty ? '' : old('nqty', $isEdit ? $voucher->nqty : '') }}" {{ $isUnlimitedQty ? 'disabled' : 'required' }}>
                        <div class="form-check form-switch mt-1">
                            <input class="form-check-input js-unlimited-toggle" type="checkbox" role="switch" id="unlimited_nqty" name="unlimited_nqty" value="1" data-target="#nqty" {{ $isUnlimitedQty ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="unlimited_nqty">Kuota tidak terbatas (-)</label>
                        </div>
                        @error('nqty') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    </div>

                    @if($isEdit)
                    <div class="col-md-6 mb-3">
                        <label for="nredeem" class="form-label">Total Terpakai (Redeem)</label>
                        <input type="number" min="0" class="form-control @error('nredeem') is-invalid @enderror" id="nredeem" name="nredeem" value="{{ old('nredeem', $voucher->nredeem) }}">
                        @error('nredeem') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    @endif

                    <div class="col-md-6 mb-3">
                        <label for="nmin_spend" class="form-label">Minimal Belanja (Rp)</label>
                        <input type="number" step="any" min="0" class="form-control @error('nmin_spend') is-invalid @enderror" id="nmin_spend" name="nmin_spend" value="{{ old('nmin_spend', $isEdit ? $voucher->nmin_spend : '') }}" placeholder="0">
                        @error('nmin_spend') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="ndisc_percent" class="form-label">Diskon Persen (%)</label>
                        <input type="number" step="any" min="0" max="100" class="form-control @error('ndisc_percent') is-invalid @enderror" id="ndisc_percent" name="ndisc_percent" value="{{ old('ndisc_percent', $isEdit ? floatval($voucher->ndisc_percent) : '') }}" placeholder="Contoh: 10">
                        @error('ndisc_percent') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="ndisc_amount" class="form-label">Diskon Nominal (Rp)</label>
                        <input type="number" step="any" min="0" class="form-control @error('ndisc_amount') is-invalid @enderror" id="ndisc_amount" name="ndisc_amount" value="{{ old('ndisc_amount', $isEdit ? $voucher->ndisc_amount : '') }}" placeholder="Contoh: 5000">
                        @error('ndisc_amount') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        <small class="text-muted d-block mt-1">Isi salah satu: Persen ATAU Nominal.</small>
                    </div>
                </div>
            </div>
            <div class="card-footer bg-white d-flex justify-content-end gap-2 py-3 px-4">
                @if(!empty($inlineCancel))
                <button type="button" class="btn btn-secondary js-cancel-inline-edit">Batal</button>
                @else
                <a href="{{ $isEdit ? route('vouchers.show', $voucher->nid) : route('vouchers.index') }}" class="btn btn-secondary">Batal</a>
                @endif
                <button type="submit" class="btn btn-primary px-4">
                    <i class="bi bi-check-lg me-1"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Voucher' }}
                </button>
            </div>
        </div>
    </div>

    <!-- Right Column: Aturan Diskon -->
    <div class="col-lg-4">
        <div class="card olsera-panel-card">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-semibold">Aturan Diskon</h5>
            </div>
            <div class="card-body p-4">
                <!-- Tipe Pelanggan -->
                <div class="mb-4">
                    <label class="form-label fw-semibold">Berlaku untuk Tipe Pelanggan</label>
                    <div class="dropdown voucher-cust-type-dropdown @error('cust_type_names') is-invalid @enderror">
                        <button class="btn btn-outline-secondary w-100 text-start dropdown-toggle d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <span><i class="bi bi-people me-2"></i> <span class="selected-text">Semua Tipe Pelanggan</span></span>
                        </button>
                        <ul class="dropdown-menu w-100 p-2 shadow" style="max-height: 240px; overflow-y: auto;">
                            <li>
                                <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                    <input class="form-check-input me-2 all-cust-types-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="all_cust_types" value="1" id="form_all_cust_types" {{ $formAllCustTypes ? 'checked' : '' }}>
                                    <label class="form-check-label w-100 ms-2 fw-semibold" for="form_all_cust_types" style="cursor:pointer;">
                                        Semua Tipe Pelanggan
                                    </label>
                                </div>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            @forelse($custTypes as $custTypeName)
                            <li>
                                <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                    <input class="form-check-input me-2 cust-type-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="cust_type_names[]" value="{{ $custTypeName }}" id="form_cust_type_{{ md5($custTypeName) }}" data-name="{{ $custTypeName }}" {{ !$formAllCustTypes && in_array(mb_strtoupper(trim($custTypeName)), $formCustTypeNames, true) ? 'checked' : '' }}>
                                    <label class="form-check-label w-100 ms-2" for="form_cust_type_{{ md5($custTypeName) }}" style="cursor:pointer;">
                                        {{ $custTypeName }}
                                    </label>
                                </div>
                            </li>
                            @empty
                            <li class="text-muted small px-3 py-1">Belum ada tipe pelanggan.</li>
                            @endforelse
                        </ul>
                    </div>
                    @error('cust_type_names') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    <div class="form-text small text-muted">Kosongkan / pilih Semua Tipe Pelanggan agar berlaku untuk semua pelanggan.</div>
                </div>

                <!-- Grup Produk -->
                <div class="mb-4">
                    <label class="form-label fw-semibold">Berlaku untuk Grup Produk</label>
                    <div class="dropdown voucher-category-dropdown @error('category_names') is-invalid @enderror">
                        <button class="btn btn-outline-secondary w-100 text-start dropdown-toggle d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <span><i class="bi bi-tags me-2"></i> <span class="selected-text">Semua Grup Produk</span></span>
                        </button>
                        <ul class="dropdown-menu w-100 p-2 shadow" style="max-height: 260px; overflow-y: auto;">
                            <li>
                                <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                    <input class="form-check-input me-2 all-categories-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="all_categories" value="1" id="form_all_categories" {{ $formAllCategories ? 'checked' : '' }}>
                                    <label class="form-check-label w-100 ms-2 fw-semibold" for="form_all_categories" style="cursor:pointer;">
                                        Semua Grup Produk
                                    </label>
                                </div>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            @forelse($categories as $categoryName)
                            <li>
                                <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                    <input class="form-check-input me-2 category-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="category_names[]" value="{{ $categoryName }}" id="form_cat_{{ md5($categoryName) }}" data-name="{{ $categoryName }}" {{ !$formAllCategories && in_array(mb_strtoupper(trim($categoryName)), $formCategoryNames, true) ? 'checked' : '' }}>
                                    <label class="form-check-label w-100 ms-2" for="form_cat_{{ md5($categoryName) }}" style="cursor:pointer;">
                                        {{ $categoryName }}
                                    </label>
                                </div>
                            </li>
                            @empty
                            <li class="text-muted small px-3 py-1">Belum ada grup produk.</li>
                            @endforelse
                        </ul>
                    </div>
                    @error('category_names') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    <div class="form-text small text-muted">Kosongkan / pilih Semua Grup Produk agar berlaku untuk semua kategori.</div>
                </div>

                <!-- Produk -->
                <div class="mb-4">
                    <label class="form-label fw-semibold">Berlaku untuk Produk</label>
                    <div class="dropdown voucher-product-dropdown @error('product_names') is-invalid @enderror">
                        <button class="btn btn-outline-secondary w-100 text-start dropdown-toggle d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <span><i class="bi bi-box-seam me-2"></i> <span class="selected-text">Semua Produk</span></span>
                        </button>
                        <div class="dropdown-menu w-100 p-2 shadow">
                            <div class="px-1 pb-2">
                                <input type="text" class="form-control form-control-sm product-search-input" placeholder="Cari nama produk...">
                            </div>
                            <ul class="list-unstyled mb-0" style="max-height: 240px; overflow-y: auto;">
                                <li>
                                    <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                        <input class="form-check-input me-2 all-products-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="all_products" value="1" id="form_all_products" {{ $formAllProducts ? 'checked' : '' }}>
                                        <label class="form-check-label w-100 ms-2 fw-semibold" for="form_all_products" style="cursor:pointer;">
                                            Semua Produk
                                        </label>
                                    </div>
                                </li>
                                <li><hr class="dropdown-divider my-1"></li>
                                @forelse($products as $productName)
                                <li class="product-option-item" data-search="{{ mb_strtolower($productName) }}">
                                    <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                        <input class="form-check-input me-2 product-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="product_names[]" value="{{ $productName }}" id="form_prod_{{ md5($productName) }}" data-name="{{ $productName }}" {{ !$formAllProducts && in_array(mb_strtoupper(trim($productName)), $formProductNames, true) ? 'checked' : '' }}>
                                        <label class="form-check-label w-100 ms-2" for="form_prod_{{ md5($productName) }}" style="cursor:pointer;">
                                            {{ $productName }}
                                        </label>
                                    </div>
                                </li>
                                @empty
                                <li class="text-muted small px-3 py-1">Belum ada produk.</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                    @error('product_names') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    <div class="form-text small text-muted">Kosongkan / pilih Semua Produk agar berlaku untuk semua produk reguler.</div>
                </div>

                <!-- Paket Produk -->
                <div class="mb-0">
                    <label class="form-label fw-semibold">Berlaku untuk Paket Produk</label>
                    <div class="dropdown voucher-combo-dropdown @error('combo_names') is-invalid @enderror">
                        <button class="btn btn-outline-secondary w-100 text-start dropdown-toggle d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <span><i class="bi bi-boxes me-2"></i> <span class="selected-text">Semua Paket Produk</span></span>
                        </button>
                        <div class="dropdown-menu w-100 p-2 shadow">
                            <div class="px-1 pb-2">
                                <input type="text" class="form-control form-control-sm combo-search-input" placeholder="Cari nama paket produk...">
                            </div>
                            <ul class="list-unstyled mb-0" style="max-height: 240px; overflow-y: auto;">
                                <li>
                                    <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                        <input class="form-check-input me-2 all-combos-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="all_combos" value="1" id="form_all_combos" {{ $formAllCombos ? 'checked' : '' }}>
                                        <label class="form-check-label w-100 ms-2 fw-semibold" for="form_all_combos" style="cursor:pointer;">
                                            Semua Paket Produk
                                        </label>
                                    </div>
                                </li>
                                <li><hr class="dropdown-divider my-1"></li>
                                @forelse($comboProducts as $comboName)
                                <li class="combo-option-item" data-search="{{ mb_strtolower($comboName) }}">
                                    <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                        <input class="form-check-input me-2 combo-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="combo_names[]" value="{{ $comboName }}" id="form_combo_{{ md5($comboName) }}" data-name="{{ $comboName }}" {{ !$formAllCombos && in_array(mb_strtoupper(trim($comboName)), $formComboNames, true) ? 'checked' : '' }}>
                                        <label class="form-check-label w-100 ms-2" for="form_combo_{{ md5($comboName) }}" style="cursor:pointer;">
                                            {{ $comboName }}
                                        </label>
                                    </div>
                                </li>
                                @empty
                                <li class="text-muted small px-3 py-1">Belum ada paket produk.</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                    @error('combo_names') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    <div class="form-text small text-muted">Kosongkan / pilih Semua Paket Produk agar berlaku untuk semua paket produk.</div>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

@push('scripts')
<script>
    document.addEventListener("DOMContentLoaded", function() {
        function syncUnlimitedToggle(toggleEl) {
            var targetSelector = toggleEl.getAttribute('data-target');
            var targetInput = targetSelector ? document.querySelector(targetSelector) : null;
            if (!targetInput) {
                return;
            }

            if (toggleEl.checked) {
                targetInput.value = '';
                targetInput.disabled = true;
                targetInput.required = false;
            } else {
                targetInput.disabled = false;
                targetInput.required = true;
            }
        }

        document.querySelectorAll('.js-unlimited-toggle').forEach(function(toggleEl) {
            syncUnlimitedToggle(toggleEl);
            toggleEl.addEventListener('change', function() {
                syncUnlimitedToggle(toggleEl);
            });
        });

        function updateOutletDropdownText(dropdown) {
            var selectedText = dropdown.querySelector('.selected-text');
            if (!selectedText) {
                return;
            }

            var allCheckbox = dropdown.querySelector('.all-outlets-checkbox');
            var checkedOutlets = dropdown.querySelectorAll('.outlet-checkbox:checked');

            if (allCheckbox && allCheckbox.checked) {
                selectedText.textContent = 'Semua Outlet';
            } else if (checkedOutlets.length === 0) {
                selectedText.textContent = 'Pilih Outlet...';
            } else if (checkedOutlets.length === 1) {
                selectedText.textContent = checkedOutlets[0].getAttribute('data-name');
            } else {
                selectedText.textContent = checkedOutlets.length + ' Outlet Terpilih';
            }
        }

        document.querySelectorAll('.voucher-outlet-dropdown').forEach(function(dropdown) {
            var allCheckbox = dropdown.querySelector('.all-outlets-checkbox');
            var outletCheckboxes = dropdown.querySelectorAll('.outlet-checkbox');

            if (allCheckbox) {
                allCheckbox.addEventListener('change', function() {
                    if (allCheckbox.checked) {
                        outletCheckboxes.forEach(function(cb) {
                            cb.checked = false;
                        });
                    }
                    updateOutletDropdownText(dropdown);
                });
            }

            outletCheckboxes.forEach(function(cb) {
                cb.addEventListener('change', function() {
                    if (cb.checked && allCheckbox) {
                        allCheckbox.checked = false;
                    }
                    updateOutletDropdownText(dropdown);
                });
            });

            updateOutletDropdownText(dropdown);
        });

        function setupOptionalMultiDropdown(wrapperSelector, allSelector, itemSelector, allLabel, pluralSuffix) {
            document.querySelectorAll(wrapperSelector).forEach(function(dropdown) {
                var selectedText = dropdown.querySelector('.selected-text');
                var allCheckbox = dropdown.querySelector(allSelector);
                var itemCheckboxes = dropdown.querySelectorAll(itemSelector);

                function updateText() {
                    if (!selectedText) {
                        return;
                    }
                    var checkedItems = dropdown.querySelectorAll(itemSelector + ':checked');
                    if ((allCheckbox && allCheckbox.checked) || checkedItems.length === 0) {
                        selectedText.textContent = allLabel;
                    } else if (checkedItems.length === 1) {
                        selectedText.textContent = checkedItems[0].getAttribute('data-name');
                    } else {
                        selectedText.textContent = checkedItems.length + ' ' + pluralSuffix;
                    }
                }

                if (allCheckbox) {
                    allCheckbox.addEventListener('change', function() {
                        if (allCheckbox.checked) {
                            itemCheckboxes.forEach(function(cb) {
                                cb.checked = false;
                            });
                        }
                        updateText();
                    });
                }

                itemCheckboxes.forEach(function(cb) {
                    cb.addEventListener('change', function() {
                        if (cb.checked && allCheckbox) {
                            allCheckbox.checked = false;
                        } else if (!cb.checked && allCheckbox) {
                            var anyChecked = dropdown.querySelectorAll(itemSelector + ':checked').length > 0;
                            if (!anyChecked) {
                                allCheckbox.checked = true;
                            }
                        }
                        updateText();
                    });
                });

                updateText();
            });
        }

        setupOptionalMultiDropdown('.voucher-cust-type-dropdown', '.all-cust-types-checkbox', '.cust-type-checkbox', 'Semua Tipe Pelanggan', 'Tipe Pelanggan Terpilih');
        setupOptionalMultiDropdown('.voucher-category-dropdown', '.all-categories-checkbox', '.category-checkbox', 'Semua Grup Produk', 'Grup Produk Terpilih');
        setupOptionalMultiDropdown('.voucher-product-dropdown', '.all-products-checkbox', '.product-checkbox', 'Semua Produk', 'Produk Terpilih');
        setupOptionalMultiDropdown('.voucher-combo-dropdown', '.all-combos-checkbox', '.combo-checkbox', 'Semua Paket Produk', 'Paket Terpilih');

        document.querySelectorAll('.voucher-product-dropdown .product-search-input').forEach(function(searchInput) {
            searchInput.addEventListener('input', function() {
                var keyword = searchInput.value.trim().toLowerCase();
                var dropdown = searchInput.closest('.voucher-product-dropdown');
                dropdown.querySelectorAll('.product-option-item').forEach(function(item) {
                    var text = item.getAttribute('data-search') || '';
                    item.style.display = text.indexOf(keyword) !== -1 ? '' : 'none';
                });
            });
        });

        document.querySelectorAll('.voucher-combo-dropdown .combo-search-input').forEach(function(searchInput) {
            searchInput.addEventListener('input', function() {
                var keyword = searchInput.value.trim().toLowerCase();
                var dropdown = searchInput.closest('.voucher-combo-dropdown');
                dropdown.querySelectorAll('.combo-option-item').forEach(function(item) {
                    var text = item.getAttribute('data-search') || '';
                    item.style.display = text.indexOf(keyword) !== -1 ? '' : 'none';
                });
            });
        });
    });
</script>
@endpush
