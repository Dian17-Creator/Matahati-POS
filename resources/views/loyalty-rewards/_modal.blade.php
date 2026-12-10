@php
    $oldRewardId = old('_reward_id');
    $reopenWithOld = old('_token') !== null && $errors->any();
    $oldData = $reopenWithOld ? [
        'ctype' => old('ctype', 'DISCOUNT'),
        'npoint_required' => old('npoint_required'),
        'nid_outlet' => old('nid_outlet'),
        'cdiscount_type' => old('cdiscount_type', 'AMOUNT'),
        'ndiscount_value' => old('ndiscount_value'),
        'nid_product' => old('nid_product'),
        'nproduct_qty' => old('nproduct_qty', 1),
        'bactive' => (bool) old('bactive'),
    ] : null;
    $productOptions = $products->map(fn ($product): array => [
        'value' => (string) $product->nid,
        'text' => $product->cname,
        'outlet' => (string) $product->nid_outlet,
    ])->values();
@endphp

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
<style>
    #rewardModal .reward-banner {
        height: 150px;
        border-radius: 6px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 3.5rem;
    }

    #rewardModal .reward-banner.is-discount {
        background: #fde8e6;
        color: #f44336;
    }

    #rewardModal .reward-banner.is-product {
        background: #f1fbe8;
        color: #6cbf3c;
    }

    #rewardModal .form-label {
        font-size: 0.8rem;
        margin-bottom: 4px;
        color: #374151;
    }

    #rewardModal .form-control,
    #rewardModal .form-select {
        font-weight: 600;
    }

    #rewardModal .reward-unit-toggle .btn {
        min-width: 56px;
        font-weight: 700;
        border-color: #ced4da;
        background: #f1f3f5;
        color: #212529;
    }

    #rewardModal .reward-unit-toggle .btn.is-active {
        background: #3b9eff;
        border-color: #3b9eff;
        color: #fff;
    }

    #rewardModal .ts-control {
        border-radius: 6px !important;
        min-height: 38px !important;
        padding: 6px 12px !important;
        border: 1px solid #ced4da !important;
        background-color: #fff !important;
    }

    #rewardModal .ts-control.focus {
        border-color: #86b7fe !important;
        box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25) !important;
    }

    .ts-dropdown {
        z-index: 1060 !important;
        border-radius: 8px !important;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15) !important;
        border: 1px solid #e2e8f0 !important;
    }

    .ts-dropdown .active {
        background-color: #f0f9ff !important;
        color: #0284c7 !important;
    }
</style>
@endpush

<div class="modal fade" id="rewardModal" tabindex="-1" aria-labelledby="rewardModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <form id="rewardForm" action="{{ route('loyalty-rewards.store') }}" method="POST">
                @csrf
                <input type="hidden" name="_method" id="rewardMethod" value="PUT" disabled>
                <input type="hidden" name="_reward_id" id="rewardId" value="">
                <input type="hidden" name="ctype" id="ctype" value="DISCOUNT">
                <input type="hidden" name="cdiscount_type" id="cdiscount_type" value="AMOUNT">

                {{-- Langkah 1: pilih jenis reward --}}
                <div id="stepChoose">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Tukar dengan poin...</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="list-group">
                            <button type="button" class="list-group-item list-group-item-action d-flex align-items-center py-3 js-reward-type" data-type="DISCOUNT">
                                <span class="text-danger fs-4 me-3"><i class="bi bi-tag-fill"></i></span>
                                <span class="fw-semibold flex-grow-1">Diskon</span>
                                <i class="bi bi-chevron-right text-muted"></i>
                            </button>
                            <button type="button" class="list-group-item list-group-item-action d-flex align-items-center py-3 js-reward-type" data-type="PRODUCT">
                                <span class="fs-4 me-3" style="color: #6cbf3c;"><i class="bi bi-gift-fill"></i></span>
                                <span class="fw-semibold flex-grow-1">Gratis produk</span>
                                <i class="bi bi-chevron-right text-muted"></i>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Langkah 2: form sesuai jenis --}}
                <div id="stepForm" class="d-none">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="rewardModalTitle">Diskon</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>

                    <div class="modal-body p-4">
                        <div id="rewardBanner" class="reward-banner is-discount mb-2">
                            <i class="bi bi-tag-fill" id="rewardBannerIcon"></i>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <button type="button" class="btn btn-link btn-sm text-decoration-none px-0" id="rewardBackToChoose">
                                <i class="bi bi-arrow-left"></i> Ganti jenis reward
                            </button>
                            <small class="text-muted">Nama reward: <strong id="rewardNamePreview">-</strong></small>
                        </div>

                        <div class="mb-3">
                            <label for="npoint_required" class="form-label">Besar Poin <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="text" inputmode="decimal" autocomplete="off" class="form-control js-decimal-input @error('npoint_required') is-invalid @enderror" id="npoint_required" name="npoint_required" placeholder="0" required>
                                <span class="input-group-text text-muted">Poin</span>
                                @error('npoint_required') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        {{-- Jenis: Diskon --}}
                        <div id="discountFields" class="d-none">
                            <div class="mb-3">
                                <label for="ndiscount_value" class="form-label">Diskon yang Diperoleh <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="text" inputmode="decimal" autocomplete="off" class="form-control js-decimal-input @error('ndiscount_value') is-invalid @enderror" id="ndiscount_value" name="ndiscount_value" placeholder="0">
                                    <div class="btn-group reward-unit-toggle" role="group" aria-label="Jenis potongan">
                                        <button type="button" class="btn js-discount-type" data-value="AMOUNT">IDR</button>
                                        <button type="button" class="btn js-discount-type" data-value="PERCENT">%</button>
                                    </div>
                                    @error('ndiscount_value') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                @error('cdiscount_type') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        {{-- Jenis: Gratis Produk --}}
                        <div id="productFields" class="d-none">
                            <div class="mb-3">
                                <label for="nid_product" class="form-label">Produk yang Diperoleh <span class="text-danger">*</span></label>
                                <select id="nid_product" name="nid_product" class="@error('nid_product') is-invalid @enderror"></select>
                                <div class="form-text">Cari atau pilih produk. Daftar mengikuti outlet yang dipilih.</div>
                                @error('nid_product') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>
                            <div class="mb-3">
                                <label for="nproduct_qty" class="form-label">Qty Produk</label>
                                <input type="text" inputmode="decimal" autocomplete="off" class="form-control js-decimal-input @error('nproduct_qty') is-invalid @enderror" id="nproduct_qty" name="nproduct_qty" value="1">
                                @error('nproduct_qty') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="nid_outlet" class="form-label">Outlet @unless($canChooseAllOutlets)<span class="text-danger">*</span>@endunless</label>
                            <select class="form-select @error('nid_outlet') is-invalid @enderror" id="nid_outlet" name="nid_outlet" @unless($canChooseAllOutlets) required @endunless>
                                @if($canChooseAllOutlets)
                                <option value="" data-dept="Semua departemen">Semua Outlet</option>
                                @endif
                                @foreach($outlets as $outlet)
                                <option value="{{ $outlet->nid }}" data-dept="{{ $outlet->department?->cname ?? '-' }}">{{ $outlet->cname }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Departemen: <strong id="rewardDeptName">-</strong></div>
                            @error('nid_outlet') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        </div>

                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="bactive" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="bactive" name="bactive" value="1" checked>
                            <label class="form-check-label" for="bactive">Reward aktif</label>
                        </div>
                    </div>

                    <div class="modal-footer bg-light d-flex gap-2">
                        <button type="button" class="btn btn-secondary flex-fill" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary flex-fill">Simpan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
<script>
    (function () {
        const modalEl = document.getElementById('rewardModal');
        const modal = new bootstrap.Modal(modalEl);
        const form = document.getElementById('rewardForm');
        const methodInput = document.getElementById('rewardMethod');
        const rewardIdInput = document.getElementById('rewardId');
        const titleEl = document.getElementById('rewardModalTitle');
        const storeUrl = @json(route('loyalty-rewards.store'));
        const updateUrlTemplate = @json(route('loyalty-rewards.update', '__ID__'));
        const allProducts = @json($productOptions);

        const stepChoose = document.getElementById('stepChoose');
        const stepForm = document.getElementById('stepForm');
        const backButton = document.getElementById('rewardBackToChoose');
        const typeInput = document.getElementById('ctype');
        const discountTypeInput = document.getElementById('cdiscount_type');
        const discountValueInput = document.getElementById('ndiscount_value');
        const qtyInput = document.getElementById('nproduct_qty');
        const outletSelect = document.getElementById('nid_outlet');
        const discountFields = document.getElementById('discountFields');
        const productFields = document.getElementById('productFields');
        const deptName = document.getElementById('rewardDeptName');
        const namePreview = document.getElementById('rewardNamePreview');
        const banner = document.getElementById('rewardBanner');
        const bannerIcon = document.getElementById('rewardBannerIcon');

        const typeLabels = { DISCOUNT: 'Diskon', PRODUCT: 'Gratis Produk' };
        const defaultOutletId = @json($activeOutletId !== null ? (string) $activeOutletId : ($outlets->count() === 1 ? (string) $outlets->first()->nid : ''));

        const productSelect = new TomSelect('#nid_product', {
            create: false,
            maxItems: 1,
            valueField: 'value',
            labelField: 'text',
            searchField: ['text'],
            placeholder: 'Cari atau pilih produk',
            sortField: { field: 'text', direction: 'asc' },
            onChange: updateNamePreview,
        });

        let isEditMode = false;

        function formatNumber(value) {
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(value);
        }

        function updateNamePreview() {
            let name = '-';

            if (typeInput.value === 'DISCOUNT') {
                const value = parseFloat(discountValueInput.value);
                if (value > 0) {
                    name = discountTypeInput.value === 'PERCENT'
                        ? 'Diskon ' + formatNumber(value) + '%'
                        : 'Diskon Rp ' + formatNumber(Math.round(value));
                }
            } else {
                const selected = productSelect.options[productSelect.getValue()];
                if (selected) {
                    const quantity = parseFloat(qtyInput.value);
                    const quantityLabel = quantity > 0 && quantity !== 1 ? formatNumber(quantity) + ' ' : '';
                    name = 'Gratis ' + quantityLabel + selected.text;
                }
            }

            namePreview.textContent = name;
        }

        function defaults(type) {
            return {
                ctype: type,
                npoint_required: '',
                nid_outlet: defaultOutletId,
                cdiscount_type: 'AMOUNT',
                ndiscount_value: '',
                nid_product: '',
                nproduct_qty: 1,
                bactive: true,
            };
        }

        function syncDept() {
            const selected = outletSelect.options[outletSelect.selectedIndex];
            deptName.textContent = selected ? (selected.dataset.dept || '-') : '-';
        }

        function syncProductOptions() {
            const outletId = outletSelect.value;
            productSelect.clear(true);
            productSelect.clearOptions();
            if (outletId !== '') {
                productSelect.addOptions(allProducts.filter(function (product) {
                    return product.outlet === outletId;
                }));
            }
            productSelect.refreshOptions(false);
        }

        function syncDiscountType() {
            document.querySelectorAll('.js-discount-type').forEach(function (button) {
                button.classList.toggle('is-active', button.dataset.value === discountTypeInput.value);
            });
        }

        function syncType() {
            const isDiscount = typeInput.value === 'DISCOUNT';
            discountFields.classList.toggle('d-none', !isDiscount);
            productFields.classList.toggle('d-none', isDiscount);
            banner.classList.toggle('is-discount', isDiscount);
            banner.classList.toggle('is-product', !isDiscount);
            bannerIcon.className = 'bi ' + (isDiscount ? 'bi-tag-fill' : 'bi-gift-fill');
            titleEl.textContent = (isEditMode ? 'Ubah ' : '') + (typeLabels[typeInput.value] || 'Reward');
        }

        function fill(data) {
            typeInput.value = data.ctype;
            discountTypeInput.value = data.cdiscount_type || 'AMOUNT';
            ['npoint_required', 'nid_outlet', 'ndiscount_value', 'nproduct_qty'].forEach(function (field) {
                document.getElementById(field).value = data[field] ?? '';
            });
            document.getElementById('bactive').checked = !!data.bactive;
            syncDept();
            syncProductOptions();
            productSelect.setValue(data.nid_product || '', true);
            syncDiscountType();
            syncType();
            updateNamePreview();
        }

        function showStep(step) {
            stepChoose.classList.toggle('d-none', step !== 'choose');
            stepForm.classList.toggle('d-none', step !== 'form');
        }

        function openModal(data, rewardId) {
            isEditMode = rewardId !== null && rewardId !== undefined && rewardId !== '';
            form.action = isEditMode ? updateUrlTemplate.replace('__ID__', rewardId) : storeUrl;
            methodInput.disabled = !isEditMode;
            rewardIdInput.value = isEditMode ? rewardId : '';
            backButton.classList.toggle('d-none', isEditMode);

            if (data === null) {
                showStep('choose');
            } else {
                fill(data);
                showStep('form');
            }

            modal.show();
        }

        document.querySelectorAll('.js-decimal-input').forEach(function (input) {
            input.addEventListener('input', function () {
                const cleaned = input.value.replace(',', '.').replace(/[^0-9.]/g, '');
                const firstDot = cleaned.indexOf('.');
                input.value = firstDot === -1
                    ? cleaned
                    : cleaned.slice(0, firstDot + 1) + cleaned.slice(firstDot + 1).replace(/\./g, '');
            });
        });

        outletSelect.addEventListener('change', function () {
            syncDept();
            syncProductOptions();
            updateNamePreview();
        });
        discountValueInput.addEventListener('input', updateNamePreview);
        qtyInput.addEventListener('input', updateNamePreview);
        backButton.addEventListener('click', function () {
            showStep('choose');
        });

        document.querySelectorAll('.js-discount-type').forEach(function (button) {
            button.addEventListener('click', function () {
                discountTypeInput.value = button.dataset.value;
                syncDiscountType();
                updateNamePreview();
            });
        });

        document.querySelectorAll('.js-reward-type').forEach(function (button) {
            button.addEventListener('click', function () {
                fill(defaults(button.dataset.type));
                showStep('form');
            });
        });

        document.querySelectorAll('.js-reward-add').forEach(function (button) {
            button.addEventListener('click', function () {
                openModal(null, null);
            });
        });

        document.querySelectorAll('.js-reward-edit').forEach(function (button) {
            button.addEventListener('click', function () {
                const data = JSON.parse(button.dataset.reward);
                openModal(data, data.nid);
            });
        });

        @if($oldData !== null)
        openModal(@json($oldData), @json($oldRewardId));
        @endif
    })();
</script>
@endpush
