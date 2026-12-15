@extends('layouts.app')

@section('title', 'Bisnis')

@section('sub_header')
@include('outlets.partials.outlet_tabs', ['activeTab' => 'businesses'])
@endsection

@section('content')
<div class="card olsera-panel-card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <h5 class="mb-0">Daftar Bisnis</h5>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createModal">
            <i class="bi bi-plus-lg"></i> Tambah Baru
        </button>
    </div>
    <div class="card-body p-3">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0">
                <thead class="table-light text-secondary">
                    <tr>
                        <th class="py-3 ps-4">Nama Bisnis</th>
                        <th class="py-3">Outlet</th>
                        <th class="py-3 text-center">Pelanggan</th>
                        <th class="py-3 text-center">Status</th>
                        <th width="15%" class="text-center py-3 pe-4">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($businesses as $business)
                    <tr>
                        <td>
                            <div class="ps-4 d-flex align-items-center py-1">
                                <div class="bg-primary bg-opacity-10 text-primary rounded-circle p-2 me-3 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                    <i class="bi bi-briefcase fs-5"></i>
                                </div>
                                <span class="fw-bold text-dark">{{ $business->cbusinessname }}</span>
                            </div>
                        </td>
                        <td>
                            <div class="d-flex flex-column align-items-start gap-1">
                                @forelse($business->outlets as $outlet)
                                <span class="badge bg-light text-dark border">{{ $outlet->cname }}</span>
                                @empty
                                <span class="text-muted">-</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="text-center">{{ number_format($business->customers_count, 0, ',', '.') }}</td>
                        <td class="text-center">
                            @if($business->factive)
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1">Aktif</span>
                            @else
                            <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2 py-1">Nonaktif</span>
                            @endif
                        </td>
                        <td class="text-center pe-4">
                            <div class="d-flex justify-content-center gap-2">
                                <button type="button" class="btn btn-sm text-primary rounded-circle shadow-sm border" style="width: 32px; height: 32px; background: #fff;" data-bs-toggle="modal" data-bs-target="#editModal{{ $business->nid }}" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button type="button" class="btn btn-sm text-danger rounded-circle shadow-sm border" style="width: 32px; height: 32px; background: #fff;" data-bs-toggle="modal" data-bs-target="#deleteModal{{ $business->nid }}" title="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">Tidak ada data bisnis.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @foreach ($businesses as $business)
        <!-- Edit Modal -->
        <div class="modal fade" id="editModal{{ $business->nid }}" tabindex="-1" aria-labelledby="editModalLabel{{ $business->nid }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editModalLabel{{ $business->nid }}">Edit Bisnis</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form action="{{ route('businesses.update', $business->nid) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="modal_id" value="{{ $business->nid }}">
                        <div class="modal-body text-start">
                            <div class="mb-3">
                                <label for="cbusinessname_{{ $business->nid }}" class="form-label">Nama Bisnis</label>
                                <input type="text" class="form-control @if(old('modal_id') == $business->nid) @error('cbusinessname') is-invalid @enderror @endif" id="cbusinessname_{{ $business->nid }}" name="cbusinessname" value="{{ old('modal_id') == $business->nid ? old('cbusinessname') : $business->cbusinessname }}" maxlength="100" required>
                                @if(old('modal_id') == $business->nid) @error('cbusinessname') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                            </div>
                            @php
                                $selectedOutletIds = old('modal_id') == $business->nid
                                    ? array_map('intval', (array) old('outlet_ids', []))
                                    : $business->outlets->pluck('nid')->map(fn ($id): int => (int) $id)->all();
                            @endphp
                            @include('businesses.partials.outlet_dropdown', [
                                'dropdownId' => 'edit_' . $business->nid,
                                'currentBusinessId' => $business->nid,
                                'selectedOutletIds' => $selectedOutletIds,
                            ])
                            <div class="form-check form-switch">
                                <input type="hidden" name="factive" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="factive_{{ $business->nid }}" name="factive" value="1" {{ (old('modal_id') == $business->nid ? old('factive') : $business->factive) ? 'checked' : '' }}>
                                <label class="form-check-label" for="factive_{{ $business->nid }}">Aktif</label>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Delete Modal -->
        <div class="modal fade" id="deleteModal{{ $business->nid }}" tabindex="-1" aria-labelledby="deleteModalLabel{{ $business->nid }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title" id="deleteModalLabel{{ $business->nid }}">Konfirmasi Hapus</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-center py-4">
                        <i class="bi bi-exclamation-circle text-danger mb-3" style="font-size: 3rem;"></i>
                        <h5 class="mb-3">Apakah anda ingin menghapus bisnis <strong>{{ $business->cbusinessname }}</strong>?</h5>
                        @if($business->outlets_count > 0 || $business->customers_count > 0)
                        <p class="text-danger mb-0">Bisnis ini masih memiliki {{ $business->outlets_count }} outlet dan {{ number_format($business->customers_count, 0, ',', '.') }} pelanggan, sehingga tidak dapat dihapus.</p>
                        @else
                        <p class="text-muted mb-0">Tindakan ini tidak dapat dibatalkan.</p>
                        @endif
                    </div>
                    <div class="modal-footer bg-light justify-content-center">
                        <form action="{{ route('businesses.destroy', $business->nid) }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-danger px-4">Ya, Hapus</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        @endforeach

        @if($businesses->hasPages())
        <div class="d-flex justify-content-end mt-3">
            {{ $businesses->links('pagination::bootstrap-5') }}
        </div>
        @endif
    </div>
</div>

<!-- Create Modal -->
<div class="modal fade" id="createModal" tabindex="-1" aria-labelledby="createModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="createModalLabel">Tambah Bisnis Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('businesses.store') }}" method="POST">
                @csrf
                <input type="hidden" name="modal_id" value="create">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="cbusinessname" class="form-label">Nama Bisnis</label>
                        <input type="text" class="form-control @if(old('modal_id') == 'create') @error('cbusinessname') is-invalid @enderror @endif" id="cbusinessname" name="cbusinessname" value="{{ old('modal_id') == 'create' ? old('cbusinessname') : '' }}" maxlength="100" required>
                        @if(old('modal_id') == 'create') @error('cbusinessname') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    @include('businesses.partials.outlet_dropdown', [
                        'dropdownId' => 'create',
                        'currentBusinessId' => null,
                        'selectedOutletIds' => old('modal_id') == 'create' ? array_map('intval', (array) old('outlet_ids', [])) : [],
                    ])
                    <div class="form-check form-switch">
                        <input type="hidden" name="factive" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="factive" name="factive" value="1" {{ (old('modal_id') == 'create' ? old('factive') : true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="factive">Aktif</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener("DOMContentLoaded", function() {
        function updateOutletDropdownText() {
            document.querySelectorAll('.business-outlet-dropdown').forEach(function(dropdown) {
                var selectedText = dropdown.querySelector('.selected-text');
                var all = dropdown.querySelectorAll('.business-outlet-checkbox');
                var checked = dropdown.querySelectorAll('.business-outlet-checkbox:checked');

                if (checked.length === 0) {
                    selectedText.textContent = 'Pilih Outlet...';
                } else if (checked.length === 1) {
                    selectedText.textContent = checked[0].getAttribute('data-name');
                } else if (checked.length === all.length) {
                    selectedText.textContent = 'Semua Outlet';
                } else {
                    selectedText.textContent = checked.length + ' Outlet Terpilih';
                }
            });
        }

        document.querySelectorAll('.business-outlet-checkbox').forEach(function(checkbox) {
            checkbox.addEventListener('change', updateOutletDropdownText);
        });
        updateOutletDropdownText();

        var hasErrors = "{{ $errors->any() ? 'true' : 'false' }}" === "true";
        var modalId = "{{ old('modal_id') }}";

        if (hasErrors && modalId) {
            var target = modalId === 'create' ? 'createModal' : 'editModal' + modalId;
            new bootstrap.Modal(document.getElementById(target)).show();
        }
    });
</script>
@endpush
