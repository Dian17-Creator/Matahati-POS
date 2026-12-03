@extends('layouts.app')

@section('title', 'Point Of Sales / Resto Mode')
@section('custom_alerts', true)

@section('sub_header')
@include('settings.partials.pos_tabs', ['activeTab' => 'resto'])
@endsection

@section('content')
<div class="container-fluid py-2">
    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    @if($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    @if($selectedOutletId <= 0)
    <div class="alert alert-warning py-2 small mb-3">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>
        Saat ini Anda berada pada mode <strong>Semua Outlet</strong>. Silakan pilih salah satu outlet pada dropdown di pojok kanan atas untuk mengatur Denah Restoran outlet tersebut.
    </div>
    @else
    <div class="row g-3">
        <!-- Menu Kiri -->
        <div class="col-lg-3 col-xl-2">
            @include('settings.partials.pos_resto_menu')
        </div>

        <!-- Panel Kanan -->
        <div class="col-lg-9 col-xl-10">
            <div class="card olsera-panel-card">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-4">
                        <h5 class="fw-bold mb-0 text-dark">Denah Restoran</h5>
                        <button type="button" class="btn btn-success px-3" data-bs-toggle="modal" data-bs-target="#addAreaModal">
                            <i class="bi bi-plus-lg me-1"></i> Tambah
                        </button>
                    </div>

                    @if($groupedAreas->isEmpty())
                        <div class="border rounded-2 p-4 text-center text-muted bg-light">
                            <i class="bi bi-exclamation-circle me-1"></i>
                            Belum ada data tempat & meja untuk outlet ini. Klik <strong>+ Tambah</strong> untuk membuat tempat dan meja baru.
                        </div>
                    @else
                        <div class="d-flex flex-column gap-2">
                            @foreach($groupedAreas as $areaName => $tables)
                                @php
                                    $tablePayload = $tables->map(fn ($t) => [
                                        'nid' => $t->nid,
                                        'name' => $t->ctable_name,
                                    ])->values();
                                @endphp
                                <div class="resto-area-card border rounded-2 px-3 py-3 bg-white d-flex align-items-center justify-content-between gap-3">
                                    <div class="d-flex align-items-start gap-3">
                                        <div class="text-secondary mt-1">
                                            <i class="bi bi-arrows-move fs-5"></i>
                                        </div>
                                        <div>
                                            <div class="fw-bold text-dark">{{ $areaName }}</div>
                                            <div class="text-muted small mt-1 d-flex flex-wrap gap-1 align-items-center">
                                                <span class="me-1">{{ $tables->count() }} Meja:</span>
                                                @foreach($tables as $tbl)
                                                    <span class="badge bg-light text-dark border fw-normal">{{ $tbl->ctable_name }}</span>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary border-0 btn-edit-area"
                                                title="Edit Tempat & Meja"
                                                data-area="{{ $areaName }}"
                                                data-tables='@json($tablePayload)'>
                                            <i class="bi bi-pencil-square fs-5"></i>
                                        </button>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger border-0 btn-delete-area"
                                                title="Hapus Tempat"
                                                data-area="{{ $areaName }}">
                                            <i class="bi bi-trash fs-5"></i>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Tempat & Meja -->
    <div class="modal fade" id="addAreaModal" tabindex="-1" aria-labelledby="addAreaModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="addAreaModalLabel">Tambah Tempat & Meja</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="{{ route('settings.pos.resto.layout.store') }}">
                    @csrf
                    <input type="hidden" name="nid_outlet" value="{{ $selectedOutletId }}">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nama Tempat / Area <span class="text-danger">*</span></label>
                            <input type="text"
                                   name="carea"
                                   class="form-control"
                                   placeholder="Contoh: DEPAN BAR, VIP DEPAN, LESEHAN"
                                   required>
                        </div>

                        <div class="mb-2 d-flex align-items-center justify-content-between">
                            <label class="form-label fw-semibold mb-0">Daftar Nama Meja <span class="text-danger">*</span></label>
                            <button type="button" class="btn btn-sm btn-outline-success" id="btnAddTableRow">
                                <i class="bi bi-plus-lg me-1"></i> Tambah Baris Meja
                            </button>
                        </div>

                        <div id="addTableRowsContainer" class="d-flex flex-column gap-2">
                            <div class="input-group">
                                <input type="text" name="table_names[]" class="form-control" placeholder="Contoh: Meja 1" required>
                                <button type="button" class="btn btn-outline-danger btn-remove-row" disabled title="Hapus">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success px-4">
                            <i class="bi bi-save me-1"></i> Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Edit Tempat & Meja -->
    <div class="modal fade" id="editAreaModal" tabindex="-1" aria-labelledby="editAreaModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="editAreaModalLabel">Edit Tempat & Meja</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="{{ route('settings.pos.resto.layout.update-area') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="nid_outlet" value="{{ $selectedOutletId }}">
                    <input type="hidden" name="old_carea" id="editOldAreaInput">
                    <div id="editDeleteIdsContainer"></div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nama Tempat / Area <span class="text-danger">*</span></label>
                            <input type="text" name="carea" id="editAreaNameInput" class="form-control" required>
                        </div>

                        <div class="mb-2 d-flex align-items-center justify-content-between">
                            <label class="form-label fw-semibold mb-0">Daftar Meja</label>
                            <button type="button" class="btn btn-sm btn-outline-success" id="btnEditAddTableRow">
                                <i class="bi bi-plus-lg me-1"></i> Tambah Meja
                            </button>
                        </div>

                        <div id="editTableRowsContainer" class="d-flex flex-column gap-2"></div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary px-4">
                            <i class="bi bi-save me-1"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Hapus Tempat -->
    <div class="modal fade" id="deleteAreaModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">Konfirmasi Hapus</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="{{ route('settings.pos.resto.layout.destroy-area') }}">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="nid_outlet" value="{{ $selectedOutletId }}">
                    <input type="hidden" name="carea" id="deleteAreaNameInput">
                    <div class="modal-body text-center py-4">
                        <i class="bi bi-exclamation-circle text-danger mb-3" style="font-size: 3rem;"></i>
                        <h5 class="mb-2">Hapus tempat <span id="deleteAreaNameText" class="fw-bold"></span>?</h5>
                        <p class="text-muted mb-0">Seluruh daftar meja di tempat ini akan ikut terhapus.</p>
                    </div>
                    <div class="modal-footer bg-light justify-content-center">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger px-4">Ya, Hapus</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>

<style>
    .resto-area-card {
        transition: box-shadow 0.15s ease, border-color 0.15s ease;
    }
    .resto-area-card:hover {
        border-color: #cbd5e1 !important;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
    }
</style>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Add Modal: dynamic table rows
    const addContainer = document.getElementById('addTableRowsContainer');
    const btnAddRow = document.getElementById('btnAddTableRow');

    function syncRemoveButtons(container) {
        const rows = container.querySelectorAll('.input-group');
        rows.forEach((row) => {
            const btn = row.querySelector('.btn-remove-row');
            if (btn) {
                btn.disabled = rows.length <= 1;
            }
        });
    }

    if (btnAddRow && addContainer) {
        btnAddRow.addEventListener('click', function () {
            const nextNumber = addContainer.querySelectorAll('.input-group').length + 1;
            const wrapper = document.createElement('div');
            wrapper.className = 'input-group';
            wrapper.innerHTML = `
                <input type="text" name="table_names[]" class="form-control" placeholder="Contoh: Meja ${nextNumber}" required>
                <button type="button" class="btn btn-outline-danger btn-remove-row" title="Hapus">
                    <i class="bi bi-x-lg"></i>
                </button>
            `;
            addContainer.appendChild(wrapper);
            syncRemoveButtons(addContainer);
        });

        addContainer.addEventListener('click', function (e) {
            const removeBtn = e.target.closest('.btn-remove-row');
            if (removeBtn && !removeBtn.disabled) {
                removeBtn.closest('.input-group').remove();
                syncRemoveButtons(addContainer);
            }
        });
    }

    // 2. Edit Modal: populate area & tables
    const editModalEl = document.getElementById('editAreaModal');
    const editContainer = document.getElementById('editTableRowsContainer');
    const editDeleteContainer = document.getElementById('editDeleteIdsContainer');
    const editOldAreaInput = document.getElementById('editOldAreaInput');
    const editAreaNameInput = document.getElementById('editAreaNameInput');
    const btnEditAddRow = document.getElementById('btnEditAddTableRow');

    if (editModalEl) {
        const editModal = new bootstrap.Modal(editModalEl);

        document.querySelectorAll('.btn-edit-area').forEach((btn) => {
            btn.addEventListener('click', function () {
                const area = this.dataset.area || '';
                const tables = JSON.parse(this.dataset.tables || '[]');

                editOldAreaInput.value = area;
                editAreaNameInput.value = area;
                editContainer.innerHTML = '';
                editDeleteContainer.innerHTML = '';

                tables.forEach((tbl) => {
                    const wrapper = document.createElement('div');
                    wrapper.className = 'input-group';
                    wrapper.innerHTML = `
                        <input type="text" name="existing_tables[${tbl.nid}]" class="form-control" value="${String(tbl.name).replace(/"/g, '&quot;')}" required>
                        <button type="button" class="btn btn-outline-danger btn-remove-existing" data-id="${tbl.nid}" title="Hapus Meja">
                            <i class="bi bi-trash"></i>
                        </button>
                    `;
                    editContainer.appendChild(wrapper);
                });

                editModal.show();
            });
        });

        btnEditAddRow.addEventListener('click', function () {
            const wrapper = document.createElement('div');
            wrapper.className = 'input-group';
            wrapper.innerHTML = `
                <input type="text" name="new_tables[]" class="form-control" placeholder="Nama meja baru" required>
                <button type="button" class="btn btn-outline-danger btn-remove-new" title="Hapus">
                    <i class="bi bi-x-lg"></i>
                </button>
            `;
            editContainer.appendChild(wrapper);
        });

        editContainer.addEventListener('click', function (e) {
            const removeExisting = e.target.closest('.btn-remove-existing');
            if (removeExisting) {
                const id = removeExisting.dataset.id;
                if (id) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'delete_table_ids[]';
                    hidden.value = id;
                    editDeleteContainer.appendChild(hidden);
                }
                removeExisting.closest('.input-group').remove();
                return;
            }

            const removeNew = e.target.closest('.btn-remove-new');
            if (removeNew) {
                removeNew.closest('.input-group').remove();
            }
        });
    }

    // 3. Delete Modal
    const deleteModalEl = document.getElementById('deleteAreaModal');
    if (deleteModalEl) {
        const deleteModal = new bootstrap.Modal(deleteModalEl);
        const deleteInput = document.getElementById('deleteAreaNameInput');
        const deleteText = document.getElementById('deleteAreaNameText');

        document.querySelectorAll('.btn-delete-area').forEach((btn) => {
            btn.addEventListener('click', function () {
                const area = this.dataset.area || '';
                deleteInput.value = area;
                deleteText.textContent = area;
                deleteModal.show();
            });
        });
    }
});
</script>
@endpush
@endsection
