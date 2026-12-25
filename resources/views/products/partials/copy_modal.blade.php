<div class="modal fade" id="copyProductModal" tabindex="-1" aria-labelledby="copyProductModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form action="{{ route('products.copy') }}" method="POST" id="copyProductForm" class="modal-content border-0 shadow" data-source-url="{{ route('products.copy-source') }}">
            @csrf
            <input type="hidden" name="product_ids" id="copyProductIds">
            <div class="modal-header border-bottom-0 pb-2">
                <h5 class="modal-title fw-bold" id="copyProductModalLabel">Salin Produk</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="bg-light border rounded-3 p-3 mb-3">
                    <div class="row g-2">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-secondary mb-1" for="copyProductSource">Outlet Asal</label>
                            <select name="source_outlet_id" id="copyProductSource" class="form-select form-select-sm bg-white" required>
                                @foreach($outlets as $outlet)
                                <option value="{{ $outlet->nid }}" {{ (string) ($selectedOutletId ?? '') === (string) $outlet->nid ? 'selected' : '' }}>{{ $outlet->cname }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold text-secondary mb-1">Outlet Tujuan <span class="text-danger">*</span></label>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach($outlets as $outlet)
                                <label class="btn btn-sm btn-outline-secondary bg-white text-dark d-inline-flex align-items-center gap-2 flex-grow-1 copy-product-target">
                                    <input type="checkbox" class="form-check-input m-0" name="target_outlet_ids[]" value="{{ $outlet->nid }}">
                                    <span>{{ $outlet->cname }}</span>
                                </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <hr class="my-2 opacity-25">
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="overwrite_existing" value="1" id="copyProductOverwrite">
                        <label class="form-check-label small text-muted" for="copyProductOverwrite">Timpa / perbarui produk jika nama produk sudah ada di outlet tujuan</label>
                    </div>
                    <div class="small text-muted">Stok tidak ikut disalin. Kategori dengan nama yang sama harus sudah ada di outlet tujuan.</div>
                </div>

                <input type="text" id="copyProductSearch" class="form-control mb-2" placeholder="Cari produk atau kategori...">
                <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
                    <span class="small fw-semibold text-secondary">Pilih Produk (<span id="copyProductCount">0</span> dipilih)</span>
                    <input type="checkbox" class="form-check-input" id="copyProductSelectAll" title="Pilih Semua">
                </div>
                <div class="list-group list-group-flush" id="copyProductList" style="max-height: 280px; overflow-y: auto;"></div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm px-3" id="copyProductSubmit" disabled>
                    <i class="bi bi-check2 me-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.getElementById('copyProductModal');
        const form = document.getElementById('copyProductForm');
        const source = document.getElementById('copyProductSource');
        const search = document.getElementById('copyProductSearch');
        const selectAll = document.getElementById('copyProductSelectAll');
        const list = document.getElementById('copyProductList');
        const submit = document.getElementById('copyProductSubmit');

        const checkedIds = () => Array.from(list.querySelectorAll('input:checked'), (input) => input.value);

        function refreshCount() {
            const count = checkedIds().length;
            document.getElementById('copyProductCount').textContent = count;
            submit.disabled = count === 0;
        }

        function showMessage(text) {
            const message = document.createElement('div');
            message.className = 'text-center text-muted py-4 small';
            message.textContent = text;
            list.replaceChildren(message);
        }

        function buildItem(product) {
            const item = document.createElement('label');
            item.className = 'list-group-item d-flex align-items-center justify-content-between gap-3 py-2';
            item.dataset.search = (product.cname + ' ' + product.category).toLowerCase();

            const text = document.createElement('div');
            const name = document.createElement('div');
            name.className = 'fw-medium text-dark';
            name.textContent = product.cname;
            const category = document.createElement('div');
            category.className = 'small text-muted';
            category.textContent = product.category;
            text.append(name, category);

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'form-check-input flex-shrink-0';
            checkbox.value = product.nid;

            item.append(text, checkbox);

            return item;
        }

        async function loadProducts() {
            const outletId = source.value;

            form.querySelectorAll('.copy-product-target').forEach(function (label) {
                const checkbox = label.querySelector('input');
                const isSource = checkbox.value === outletId;
                label.classList.toggle('d-none', isSource);
                checkbox.disabled = isSource;
                checkbox.checked = checkbox.checked && !isSource;
            });

            search.value = '';
            selectAll.checked = false;
            showMessage('Memuat produk...');
            refreshCount();

            try {
                const response = await fetch(form.dataset.sourceUrl + '?outlet_id=' + outletId, { headers: { Accept: 'application/json' } });
                if (!response.ok) {
                    throw new Error(response.status);
                }
                const products = await response.json();

                // Abaikan jawaban lama jika outlet asal sudah diganti lagi
                if (source.value !== outletId) {
                    return;
                }

                if (products.length === 0) {
                    showMessage('Tidak ada produk di outlet ini.');
                } else {
                    list.replaceChildren(...products.map(buildItem));
                }
            } catch (error) {
                showMessage('Gagal memuat produk. Coba buka ulang.');
            }
        }

        modal.addEventListener('show.bs.modal', loadProducts);
        source.addEventListener('change', loadProducts);
        list.addEventListener('change', refreshCount);

        search.addEventListener('input', function () {
            const keyword = search.value.trim().toLowerCase();
            list.querySelectorAll('label').forEach(function (item) {
                item.classList.toggle('d-none', !item.dataset.search.includes(keyword));
            });
        });

        selectAll.addEventListener('change', function () {
            list.querySelectorAll('label:not(.d-none) input').forEach(function (input) {
                input.checked = selectAll.checked;
            });
            refreshCount();
        });

        form.addEventListener('submit', function (event) {
            if (!form.querySelector('input[name="target_outlet_ids[]"]:checked')) {
                event.preventDefault();
                alert('Pilih minimal 1 outlet tujuan.');

                return;
            }

            document.getElementById('copyProductIds').value = checkedIds().join(',');
            submit.disabled = true;
        });
    });
</script>
@endpush
