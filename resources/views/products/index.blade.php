@extends('layouts.app')

@section('title', 'Katalog Produk / Daftar Produk')

@section('sub_header')
@include('products.partials.catalog_tabs', ['activeTab' => 'products'])
@endsection

@section('content')
@if(session('import_results'))
    @php $res = session('import_results'); @endphp
    <div class="alert alert-info alert-dismissible fade show shadow-sm" role="alert">
        <h5 class="alert-heading"><i class="bi bi-info-circle-fill me-2"></i>Hasil Import</h5>
        <hr>
        <div class="row text-center mb-3">
            <div class="col"><div class="fw-bold fs-4">{{ $res['total'] }}</div><small>Total Baris</small></div>
            <div class="col"><div class="fw-bold fs-4 text-success">{{ $res['success'] }}</div><small>Berhasil (Baru)</small></div>
            <div class="col"><div class="fw-bold fs-4 text-info">{{ $res['updated'] ?? 0 }}</div><small>Diperbarui</small></div>
            <div class="col"><div class="fw-bold fs-4 text-danger">{{ $res['failed'] }}</div><small>Gagal</small></div>
            <div class="col"><div class="fw-bold fs-4 text-warning">{{ $res['duplicate'] }}</div><small>Duplikat</small></div>
        </div>
        @if(count($res['errors']) > 0)
            <div class="alert alert-danger bg-white p-3 border-danger mb-0" style="max-height: 200px; overflow-y: auto;">
                <p class="fw-bold mb-1">Daftar Error / Duplikat:</p>
                <ul class="mb-0 small text-danger">
                    @foreach($res['errors'] as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

<div class="card olsera-panel-card">
    <div class="card-header bg-white py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="mb-0 text-nowrap">Daftar Produk</h5>
            <div class="d-flex flex-wrap gap-2 text-nowrap">
                <a href="{{ route('products.export', request()->only(['nid_category', 'search', 'nid_outlet', 'hide_empty'])) }}" id="exportExcelBtn" class="btn btn-outline-success btn-sm">
                    <i class="bi bi-file-earmark-arrow-down"></i> Export Excel
                </a>
                @if($canModifyData)
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#importModal">
                    <i class="bi bi-file-earmark-excel"></i> Import Data
                </button>
                @if($outlets->count() > 1)
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#copyProductModal">
                    <i class="bi bi-copy me-1"></i> Salin Produk
                </button>
                @endif
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createModal">
                    <i class="bi bi-plus-lg"></i> Tambah Baru
                </button>
                @endif
            </div>
        </div>
        <form action="{{ route('products.index') }}" method="GET" class="d-flex flex-wrap align-items-center gap-2 mt-3" id="filterForm">
            <select name="nid_category" class="form-select form-select-sm" style="width: 160px;" id="categoryFilter">
                <option value="">Semua Kategori</option>
                @foreach($categories as $category)
                    <option value="{{ $category->nid }}" {{ request('nid_category') == $category->nid ? 'selected' : '' }}>
                        {{ $category->cname }}
                    </option>
                @endforeach
            </select>
            <div class="input-group input-group-sm" style="width: 300px;">
                <input type="text" name="search" id="searchInput" class="form-control" placeholder="Cari produk..." value="{{ request('search') }}">
                <button class="btn btn-outline-secondary" type="submit">
                    <i class="bi bi-search"></i>
                </button>
            </div>
            <div class="form-check form-switch d-flex align-items-center mb-0 ms-md-2">
                <input class="form-check-input me-2" type="checkbox" role="switch" id="hideEmptyFilter" name="hide_empty" value="1" {{ request('hide_empty') == '1' ? 'checked' : '' }} style="cursor: pointer;">
                <label class="form-check-label small text-secondary text-nowrap" for="hideEmptyFilter" style="cursor: pointer;">Sembunyikan Stok Kosong</label>
            </div>
        </form>
    </div>
    <div class="card-body p-3" id="table-container">
        <div class="table-responsive">
            @php
                $hasAnyCombo = false;
                foreach($products as $p) {
                    if ($p->fcombo) $hasAnyCombo = true;
                }
            @endphp
            <table class="table table-bordered table-hover align-middle mb-0" style="white-space: nowrap;">
                <thead class="table-light">
                    <tr>
                        <th width="8%">Foto</th>
                        <th>Nama Produk</th>
                        <th>Deskripsi</th>
                        <th>Kategori</th>
                        <th>Outlet</th>
                        <th>Harga</th>
                        <th class="text-center">Stok / Qty</th>
                        <th>Status</th>
                        @if($hasAnyCombo)
                        <th>Kombo</th>
                        @endif
                        <th width="15%" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                    <tr>
                        <td>
                            @if($product->cphotos)
                                <img src="{{ asset($product->cphotos) }}" alt="Foto" class="img-thumbnail" style="width: 50px; height: 50px; object-fit: cover;">
                            @else
                                <div class="bg-light text-muted d-flex align-items-center justify-content-center img-thumbnail" style="width: 50px; height: 50px;">
                                    <i class="bi bi-image"></i>
                                </div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold text-dark">{{ $product->cname }}</div>
                            @if(isset($product->ftrack_stock) && !$product->ftrack_stock)
                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.65rem;">Non-Lacak Stok</span>
                            @endif
                        </td>
                        <td>
                            <span class="small text-muted" title="{{ $product->cdescription }}">{{ \Illuminate\Support\Str::limit($product->cdescription, 60) ?: '-' }}</span>
                        </td>
                        <td>{{ $product->category->cname ?? '-' }}</td>
                        <td>
                            @if($product->outlet)
                                <div class="d-flex flex-column align-items-start gap-1">
                                    <span class="badge bg-light text-dark border">{{ $product->outlet->cname }}</span>
                                    @foreach($duplicateOutlets[$product->nid] ?? [] as $twinOutletName)
                                        <span class="badge bg-light text-dark border">{{ $twinOutletName }}</span>
                                    @endforeach
                                </div>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>
                            <div class="fw-bold text-dark" title="Harga POS">Rp {{ number_format($product->nprice, 0, ',', '.') }}</div>
                            <div class="small text-muted" title="Harga Online">Online: Rp {{ number_format($product->nprice_online, 0, ',', '.') }}</div>
                            <div class="small text-secondary" title="Harga Beli">Beli: Rp {{ number_format($product->nprice_buy ?? 0, 0, ',', '.') }}</div>
                        </td>
                        <td class="text-center">
                            @if(isset($product->ftrack_stock) && !$product->ftrack_stock)
                                <span class="badge bg-light text-secondary border fw-semibold">Tidak Terbatas</span>
                            @else
                                <span class="fw-semibold">{{ $product->nqty }}</span>
                                <span class="small text-muted d-block" style="font-size: 0.72rem;">{{ $product->csatuan ?: 'PCS' }}</span>
                                @if(!empty($sharedStockOutlets[$product->nid]))
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle mt-1" style="font-size: 0.65rem;" title="Stok digabung dengan: {{ implode(', ', $sharedStockOutlets[$product->nid]) }}">
                                        <i class="bi bi-link-45deg"></i> Stok Gabungan
                                    </span>
                                @elseif(\App\Models\MposProduct::hasShareStockColumn() && !$product->fshare_stock)
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle mt-1" style="font-size: 0.65rem;" title="Stok produk ini tidak digabung dengan outlet lain">
                                        <i class="bi bi-slash-circle"></i> Stok Terpisah
                                    </span>
                                @endif
                                @if(!empty($product->csatuan_konversi) && (float) ($product->nkonversi_qty ?? 0) > 0)
                                    <span class="badge bg-light text-secondary border mt-1" style="font-size: 0.65rem;">
                                        1 {{ $product->csatuan_konversi }} = {{ rtrim(rtrim(number_format((float) $product->nkonversi_qty, 2, '.', ''), '0'), '.') }} {{ $product->csatuan ?: 'PCS' }}
                                    </span>
                                @endif
                            @endif
                        </td>
                        <td>
                            @if(strtolower($product->cstatus) == 'active' || strtolower($product->cstatus) == 'aktif' || $product->cstatus == '1')
                                <span class="badge bg-success">{{ $product->cstatus }}</span>
                            @else
                                <span class="badge bg-secondary">{{ $product->cstatus }}</span>
                            @endif
                        </td>
                        @if($hasAnyCombo)
                        <td>
                            @if($product->fcombo)
                                <span class="badge bg-info text-white">Ya</span>
                            @else
                                <span class="badge bg-light text-dark border">Tidak</span>
                            @endif
                        </td>
                        @endif
                        <td class="text-center">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('products.show', $product->nid) }}" class="btn btn-outline-info" title="Detail Produk">
                                    <i class="bi bi-eye"></i>
                                </a>
                                @if($canModifyData)
                                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal{{ $product->nid }}" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteModal{{ $product->nid }}" title="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ 8 + ($hasAnyCombo ? 1 : 0) }}" class="text-center text-muted py-4">Tidak ada data produk.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($canModifyData)
        @foreach ($products as $product)
            <!-- Edit Modal -->
            <div class="modal fade" id="editModal{{ $product->nid }}" tabindex="-1" aria-labelledby="editModalLabel{{ $product->nid }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header">
                            <h5 class="modal-title" id="editModalLabel{{ $product->nid }}">Edit Produk</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <form action="{{ route('products.update', $product->nid) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="modal_id" value="{{ $product->nid }}">
                            <div class="modal-body text-start row">
                                @if ($errors->any() && old('modal_id') == $product->nid)
                                    <div class="col-12">
                                        <div class="alert alert-danger">
                                            <ul class="mb-0">
                                                @foreach ($errors->all() as $error)
                                                    <li>{{ $error }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    </div>
                                @endif
                                <div class="col-md-6 mb-3">
                                    <label for="cname_{{ $product->nid }}" class="form-label">Nama Produk <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control @if(old('modal_id') == $product->nid) @error('cname') is-invalid @enderror @endif" id="cname_{{ $product->nid }}" name="cname" value="{{ old('modal_id') == $product->nid ? old('cname') : $product->cname }}" required>
                                    @if(old('modal_id') == $product->nid) @error('cname') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="nid_category_{{ $product->nid }}" class="form-label">Kategori <span class="text-danger">*</span></label>
                                    <select class="form-select @if(old('modal_id') == $product->nid) @error('nid_category') is-invalid @enderror @endif" id="nid_category_{{ $product->nid }}" name="nid_category" required>
                                        <option value="">Pilih Kategori</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->nid }}" {{ (old('modal_id') == $product->nid ? old('nid_category') == $category->nid : (optional($product->category)->cname == $category->cname)) ? 'selected' : '' }}>
                                                {{ $category->cname }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @if(old('modal_id') == $product->nid) @error('nid_category') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>

                                <div class="col-md-12 mb-3">
                                    <label for="cdescription_{{ $product->nid }}" class="form-label">Deskripsi</label>
                                    <textarea class="form-control @if(old('modal_id') == $product->nid) @error('cdescription') is-invalid @enderror @endif" id="cdescription_{{ $product->nid }}" name="cdescription" rows="3" maxlength="1000">{{ old('modal_id') == $product->nid ? old('cdescription') : $product->cdescription }}</textarea>
                                    @if(old('modal_id') == $product->nid) @error('cdescription') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>

                                <div class="col-md-12 mb-3">
                                    <label class="form-label fw-bold text-muted small text-uppercase">Pilih Outlet <span class="text-danger">*</span></label>
                                    <div class="dropdown @if(old('modal_id') == $product->nid) @error('outlet_ids') is-invalid @enderror @endif">
                                        <button class="btn btn-outline-secondary w-100 text-start dropdown-toggle d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" id="dropdownBtn_{{ $product->nid }}">
                                            <span><i class="bi bi-shop me-2"></i> <span class="selected-text">Pilih Outlet...</span></span>
                                        </button>
                                        <ul class="dropdown-menu w-100 p-2 shadow" style="max-height: 250px; overflow-y: auto;">
                                            @php
                                                $productOutletIds = $product->sellingOutletIds();
                                            @endphp
                                            @foreach($outlets as $outlet)
                                                @php
                                                    $isChecked = false;
                                                    if (old('modal_id') == $product->nid) {
                                                        $isChecked = is_array(old('outlet_ids')) ? in_array($outlet->nid, old('outlet_ids')) : false;
                                                    } else {
                                                        $isChecked = in_array($outlet->nid, $productOutletIds);
                                                    }
                                                @endphp
                                                <li>
                                                    <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                                        <input class="form-check-input me-2 outlet-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="outlet_ids[]" value="{{ $outlet->nid }}" id="edit_outlet_{{ $product->nid }}_{{ $outlet->nid }}" data-name="{{ $outlet->cname }}" {{ $isChecked ? 'checked' : '' }}>
                                                        <label class="form-check-label w-100 ms-2" for="edit_outlet_{{ $product->nid }}_{{ $outlet->nid }}" style="cursor:pointer;">
                                                            {{ $outlet->cname }}
                                                            @if($product->nid_outlet == $outlet->nid)
                                                                <span class="badge bg-light text-primary border border-primary ms-1" style="font-size: 0.65rem;">Asal</span>
                                                            @endif
                                                        </label>
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    @if(old('modal_id') == $product->nid) @error('outlet_ids') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="nprice_buy_{{ $product->nid }}" class="form-label">Harga Beli</label>
                                    <input type="number" step="any" min="0" class="form-control @if(old('modal_id') == $product->nid) @error('nprice_buy') is-invalid @enderror @endif" id="nprice_buy_{{ $product->nid }}" name="nprice_buy" value="{{ old('modal_id') == $product->nid ? old('nprice_buy') : ($product->nprice_buy ?? 0) }}" placeholder="0">
                                    @if(old('modal_id') == $product->nid) @error('nprice_buy') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="nloyalty_point_{{ $product->nid }}" class="form-label">Loyalty Point</label>
                                    <input type="number" step="any" min="0" class="form-control @if(old('modal_id') == $product->nid) @error('nloyalty_point') is-invalid @enderror @endif" id="nloyalty_point_{{ $product->nid }}" name="nloyalty_point" value="{{ old('modal_id') == $product->nid ? old('nloyalty_point') : ($product->nloyalty_point ?? 0) + 0 }}" placeholder="0">
                                    <div class="form-text">Poin per 1 qty yang dibeli</div>
                                    @if(old('modal_id') == $product->nid) @error('nloyalty_point') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="nprice_{{ $product->nid }}" class="form-label">Harga POS</label>
                                    <input type="number" step="any" min="0" class="form-control @if(old('modal_id') == $product->nid) @error('nprice') is-invalid @enderror @endif" id="nprice_{{ $product->nid }}" name="nprice" value="{{ old('modal_id') == $product->nid ? old('nprice') : $product->nprice }}" required>
                                    @if(old('modal_id') == $product->nid) @error('nprice') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="nprice_online_{{ $product->nid }}" class="form-label">Harga Online</label>
                                    <input type="number" step="any" min="0" class="form-control @if(old('modal_id') == $product->nid) @error('nprice_online') is-invalid @enderror @endif" id="nprice_online_{{ $product->nid }}" name="nprice_online" value="{{ old('modal_id') == $product->nid ? old('nprice_online') : $product->nprice_online }}">
                                    @if(old('modal_id') == $product->nid) @error('nprice_online') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="csatuan_{{ $product->nid }}" class="form-label">Satuan</label>
                                    @php
                                        $currSat = old('modal_id') == $product->nid ? old('csatuan') : ($product->csatuan ?? 'PCS');
                                    @endphp
                                    <select class="form-select @if(old('modal_id') == $product->nid) @error('csatuan') is-invalid @enderror @endif" id="csatuan_{{ $product->nid }}" name="csatuan">
                                        @foreach($satuans ?? \App\Models\MposProduct::SATUAN_LIST as $sat)
                                            <option value="{{ $sat }}" {{ strtoupper($currSat ?: 'PCS') === strtoupper($sat) ? 'selected' : '' }}>{{ $sat }}</option>
                                        @endforeach
                                    </select>
                                    @if(old('modal_id') == $product->nid) @error('csatuan') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="cstatus_{{ $product->nid }}" class="form-label">Status</label>
                                    <select class="form-select @if(old('modal_id') == $product->nid) @error('cstatus') is-invalid @enderror @endif" id="cstatus_{{ $product->nid }}" name="cstatus" required>
                                        <option value="Active" {{ (old('modal_id') == $product->nid ? strtolower(old('cstatus')) : strtolower($product->cstatus)) == 'active' ? 'selected' : '' }}>Aktif</option>
                                        <option value="Inactive" {{ (old('modal_id') == $product->nid ? strtolower(old('cstatus')) : strtolower($product->cstatus)) == 'inactive' ? 'selected' : '' }}>Non-Aktif</option>
                                    </select>
                                    @if(old('modal_id') == $product->nid) @error('cstatus') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="csatuan_konversi_{{ $product->nid }}" class="form-label">Konversi Satuan</label>
                                    @php
                                        $currKonvSat = old('modal_id') == $product->nid ? old('csatuan_konversi') : ($product->csatuan_konversi ?? '');
                                    @endphp
                                    <select class="form-select @if(old('modal_id') == $product->nid) @error('csatuan_konversi') is-invalid @enderror @endif" id="csatuan_konversi_{{ $product->nid }}" name="csatuan_konversi">
                                        <option value="">-- Tidak Ada --</option>
                                        @foreach($satuans ?? \App\Models\MposProduct::SATUAN_LIST as $sat)
                                            <option value="{{ $sat }}" {{ strtoupper((string) $currKonvSat) === strtoupper($sat) ? 'selected' : '' }}>{{ $sat }}</option>
                                        @endforeach
                                    </select>
                                    @if(old('modal_id') == $product->nid) @error('csatuan_konversi') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="nkonversi_qty_{{ $product->nid }}" class="form-label">Kuantitas Konversi</label>
                                    <input type="number" step="any" min="0.01" class="form-control @if(old('modal_id') == $product->nid) @error('nkonversi_qty') is-invalid @enderror @endif" id="nkonversi_qty_{{ $product->nid }}" name="nkonversi_qty" placeholder="Contoh: 24" value="{{ old('modal_id') == $product->nid ? old('nkonversi_qty') : ($product->nkonversi_qty ? rtrim(rtrim(number_format((float) $product->nkonversi_qty, 2, '.', ''), '0'), '.') : '') }}">
                                    @if(old('modal_id') == $product->nid) @error('nkonversi_qty') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                    <div class="form-text small">1 Konversi Satuan = berapa Satuan dasar.</div>
                                </div>
                                <div class="col-md-12 mb-3">
                                    <label for="photo_{{ $product->nid }}" class="form-label">Foto Produk (Kosongkan jika tidak ingin mengubah)</label>
                                    <input type="file" class="form-control @if(old('modal_id') == $product->nid) @error('photo') is-invalid @enderror @endif" id="photo_{{ $product->nid }}" name="photo" accept="image/*">
                                    @if(old('modal_id') == $product->nid) @error('photo') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                    @if($product->cphotos)
                                        <div class="mt-2">
                                            <img src="{{ asset($product->cphotos) }}" class="img-thumbnail" style="height: 100px;">
                                        </div>
                                    @endif
                                </div>

                                <!-- Switches -->
                                <div class="col-md-12 mb-3 d-flex flex-wrap gap-4">
                                    <div class="form-check form-switch mt-2">
                                        <input class="form-check-input" type="checkbox" role="switch" id="ftrack_stock_{{ $product->nid }}" name="ftrack_stock" value="1" {{ (old('modal_id') == $product->nid ? old('ftrack_stock') : ($product->ftrack_stock ?? true)) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="ftrack_stock_{{ $product->nid }}">Lacak Inventori?</label>
                                    </div>
                                    @if(\App\Models\MposProduct::hasShareStockColumn())
                                        <div class="form-check form-switch mt-2" title="Jika aktif, stok produk ini digabung dengan produk bernama sama di outlet lain dalam 1 departemen (1 gudang).">
                                            <input type="hidden" name="fshare_stock" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="fshare_stock_{{ $product->nid }}" name="fshare_stock" value="1" {{ (old('modal_id') == $product->nid ? old('fshare_stock', 1) : ($product->fshare_stock ?? true)) ? 'checked' : '' }}>
                                            <label class="form-check-label" for="fshare_stock_{{ $product->nid }}">Gabung Stok Antar Outlet?</label>
                                        </div>
                                    @endif
                                    <div class="form-check form-switch mt-2">
                                        <input class="form-check-input" type="checkbox" role="switch" id="fcombo_{{ $product->nid }}" name="fcombo" value="1" {{ (old('modal_id') == $product->nid ? old('fcombo') : $product->fcombo) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="fcombo_{{ $product->nid }}">Produk Kombo?</label>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer mt-3">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Delete Modal -->
            <div class="modal fade" id="deleteModal{{ $product->nid }}" tabindex="-1" aria-labelledby="deleteModalLabel{{ $product->nid }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title" id="deleteModalLabel{{ $product->nid }}">Konfirmasi Hapus</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body text-center py-4">
                            <i class="bi bi-exclamation-circle text-danger mb-3" style="font-size: 3rem;"></i>
                            <h5 class="mb-3">Apakah anda ingin menghapus produk <strong>{{ $product->cname }}</strong>?</h5>
                            <p class="text-muted mb-0">Tindakan ini tidak dapat dibatalkan dan akan menghapus foto serta resep terkait.</p>
                        </div>
                        <div class="modal-footer bg-light justify-content-center">
                            <form action="{{ route('products.destroy', $product->nid) }}" method="POST">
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
        @endif
        @if($products->hasPages())
        <div class="d-flex justify-content-end mt-3">
            {{ $products->links('pagination::bootstrap-5') }}
        </div>
        @endif
    </div>
</div>

@if($canModifyData)
<!-- Create Modal -->
<div class="modal fade" id="createModal" tabindex="-1" aria-labelledby="createModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="createModalLabel">Tambah Produk Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('products.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="modal_id" value="create">
                <div class="modal-body row">
                    @if ($errors->any() && old('modal_id') == 'create')
                        <div class="col-12">
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif
                    <div class="col-md-6 mb-3">
                        <label for="cname" class="form-label">Nama Produk <span class="text-danger">*</span></label>
                        <input type="text" class="form-control @if(old('modal_id') == 'create') @error('cname') is-invalid @enderror @endif" id="cname" name="cname" value="{{ old('modal_id') == 'create' ? old('cname') : '' }}" required>
                        @if(old('modal_id') == 'create') @error('cname') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="nid_category" class="form-label">Kategori <span class="text-danger">*</span></label>
                        <select class="form-select @if(old('modal_id') == 'create') @error('nid_category') is-invalid @enderror @endif" id="nid_category" name="nid_category" required>
                            <option value="">Pilih Kategori</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->nid }}" {{ (old('modal_id') == 'create' ? old('nid_category') : '') == $category->nid ? 'selected' : '' }}>
                                    {{ $category->cname }}
                                </option>
                            @endforeach
                        </select>
                        @if(old('modal_id') == 'create') @error('nid_category') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>

                    <div class="col-md-12 mb-3">
                        <label for="cdescription" class="form-label">Deskripsi</label>
                        <textarea class="form-control @if(old('modal_id') == 'create') @error('cdescription') is-invalid @enderror @endif" id="cdescription" name="cdescription" rows="3" maxlength="1000">{{ old('modal_id') == 'create' ? old('cdescription') : '' }}</textarea>
                        @if(old('modal_id') == 'create') @error('cdescription') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>

                    <div class="col-md-12 mb-3">
                        <label class="form-label fw-bold text-muted small text-uppercase">Pilih Outlet <span class="text-danger">*</span></label>
                        <div class="dropdown @if(old('modal_id') == 'create') @error('outlet_ids') is-invalid @enderror @endif">
                            <button class="btn btn-outline-secondary w-100 text-start dropdown-toggle d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" id="dropdownBtn_create">
                                <span><i class="bi bi-shop me-2"></i> <span class="selected-text">Pilih Outlet...</span></span>
                            </button>
                            <ul class="dropdown-menu w-100 p-2 shadow" style="max-height: 250px; overflow-y: auto;">
                                @foreach($outlets as $outlet)
                                    <li>
                                        <div class="form-check dropdown-item rounded py-1 px-3 mb-1 d-flex align-items-center">
                                            <input class="form-check-input me-2 outlet-checkbox" style="margin-left: 0; margin-top: 0;" type="checkbox" name="outlet_ids[]" value="{{ $outlet->nid }}" id="create_outlet_{{ $outlet->nid }}" data-name="{{ $outlet->cname }}" {{ (old('modal_id') == 'create' ? (is_array(old('outlet_ids')) && in_array($outlet->nid, old('outlet_ids'))) : (!empty($selectedOutletId) && (string)$selectedOutletId === (string)$outlet->nid)) ? 'checked' : '' }}>
                                            <label class="form-check-label w-100 ms-2" for="create_outlet_{{ $outlet->nid }}" style="cursor:pointer;">
                                                {{ $outlet->cname }}
                                            </label>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        @if(old('modal_id') == 'create') @error('outlet_ids') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="nprice_buy" class="form-label">Harga Beli</label>
                        <input type="number" step="any" min="0" class="form-control @if(old('modal_id') == 'create') @error('nprice_buy') is-invalid @enderror @endif" id="nprice_buy" name="nprice_buy" value="{{ old('modal_id') == 'create' ? old('nprice_buy') : '' }}" placeholder="0">
                        @if(old('modal_id') == 'create') @error('nprice_buy') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="nloyalty_point" class="form-label">Loyalty Point</label>
                        <input type="number" step="any" min="0" class="form-control @if(old('modal_id') == 'create') @error('nloyalty_point') is-invalid @enderror @endif" id="nloyalty_point" name="nloyalty_point" value="{{ old('modal_id') == 'create' ? old('nloyalty_point') : '' }}" placeholder="0">
                        <div class="form-text">Poin per 1 qty yang dibeli</div>
                        @if(old('modal_id') == 'create') @error('nloyalty_point') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="nprice" class="form-label">Harga POS</label>
                        <input type="number" step="any" min="0" class="form-control @if(old('modal_id') == 'create') @error('nprice') is-invalid @enderror @endif" id="nprice" name="nprice" value="{{ old('modal_id') == 'create' ? old('nprice') : '' }}" required>
                        @if(old('modal_id') == 'create') @error('nprice') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="nprice_online" class="form-label">Harga Online</label>
                        <input type="number" step="any" min="0" class="form-control @if(old('modal_id') == 'create') @error('nprice_online') is-invalid @enderror @endif" id="nprice_online" name="nprice_online" value="{{ old('modal_id') == 'create' ? old('nprice_online') : '' }}">
                        @if(old('modal_id') == 'create') @error('nprice_online') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="stock_qty" class="form-label">Stok / Qty Awal</label>
                        <input type="number" step="any" min="0" class="form-control @if(old('modal_id') == 'create') @error('stock_qty') is-invalid @enderror @endif" id="stock_qty" name="stock_qty" value="{{ old('modal_id') == 'create' ? old('stock_qty') : '0' }}">
                        @if(old('modal_id') == 'create') @error('stock_qty') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="csatuan" class="form-label">Satuan</label>
                        <select class="form-select @if(old('modal_id') == 'create') @error('csatuan') is-invalid @enderror @endif" id="csatuan" name="csatuan">
                            @foreach($satuans ?? \App\Models\MposProduct::SATUAN_LIST as $sat)
                                <option value="{{ $sat }}" {{ (old('modal_id') == 'create' ? old('csatuan') : 'PCS') == $sat ? 'selected' : '' }}>{{ $sat }}</option>
                            @endforeach
                        </select>
                        @if(old('modal_id') == 'create') @error('csatuan') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="cstatus" class="form-label">Status</label>
                        <select class="form-select @if(old('modal_id') == 'create') @error('cstatus') is-invalid @enderror @endif" id="cstatus" name="cstatus" required>
                            <option value="Active" {{ (old('modal_id') == 'create' ? old('cstatus') : '') == 'Active' ? 'selected' : '' }}>Aktif</option>
                            <option value="Inactive" {{ (old('modal_id') == 'create' ? old('cstatus') : '') == 'Inactive' ? 'selected' : '' }}>Non-Aktif</option>
                        </select>
                        @if(old('modal_id') == 'create') @error('cstatus') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="csatuan_konversi" class="form-label">Konversi Satuan</label>
                        <select class="form-select @if(old('modal_id') == 'create') @error('csatuan_konversi') is-invalid @enderror @endif" id="csatuan_konversi" name="csatuan_konversi">
                            <option value="">-- Tidak Ada --</option>
                            @foreach($satuans ?? \App\Models\MposProduct::SATUAN_LIST as $sat)
                                <option value="{{ $sat }}" {{ (old('modal_id') == 'create' ? strtoupper((string) old('csatuan_konversi')) : '') == strtoupper($sat) ? 'selected' : '' }}>{{ $sat }}</option>
                            @endforeach
                        </select>
                        @if(old('modal_id') == 'create') @error('csatuan_konversi') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="nkonversi_qty" class="form-label">Kuantitas Konversi</label>
                        <input type="number" step="any" min="0.01" class="form-control @if(old('modal_id') == 'create') @error('nkonversi_qty') is-invalid @enderror @endif" id="nkonversi_qty" name="nkonversi_qty" placeholder="Contoh: 24" value="{{ old('modal_id') == 'create' ? old('nkonversi_qty') : '' }}">
                        @if(old('modal_id') == 'create') @error('nkonversi_qty') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                        <div class="form-text small">1 Konversi Satuan = berapa Satuan dasar.</div>
                    </div>
                    <div class="col-md-12 mb-3">
                        <label for="photo" class="form-label">Foto Produk</label>
                        <input type="file" class="form-control @if(old('modal_id') == 'create') @error('photo') is-invalid @enderror @endif" id="photo" name="photo" accept="image/*">
                        @if(old('modal_id') == 'create') @error('photo') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                    </div>
                    
                    <!-- Switches -->
                    <div class="col-md-12 mb-3 d-flex flex-wrap gap-4">
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="ftrack_stock" name="ftrack_stock" value="1" {{ (old('modal_id') == 'create' ? old('ftrack_stock') : true) ? 'checked' : '' }}>
                            <label class="form-check-label" for="ftrack_stock">Lacak Inventori?</label>
                        </div>
                        @if(\App\Models\MposProduct::hasShareStockColumn())
                            <div class="form-check form-switch mt-2" title="Jika aktif, stok produk ini digabung dengan produk bernama sama di outlet lain dalam 1 departemen (1 gudang).">
                                <input type="hidden" name="fshare_stock" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="fshare_stock" name="fshare_stock" value="1" {{ (old('modal_id') == 'create' ? old('fshare_stock', 1) : true) ? 'checked' : '' }}>
                                <label class="form-check-label" for="fshare_stock">Gabung Stok Antar Outlet?</label>
                            </div>
                        @endif
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="fcombo" name="fcombo" value="1" {{ old('modal_id') == 'create' && old('fcombo') ? 'checked' : '' }}>
                            <label class="form-check-label" for="fcombo">Produk Kombo?</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer mt-3">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="importModalLabel">Import Produk</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('products.import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="import_outlet_id" class="form-label">Pilih Outlet</label>
                        <select class="form-select @error('outlet_id') is-invalid @enderror" id="import_outlet_id" name="outlet_id" required>
                            @if(!($isCashierOnly ?? false))
                            <option value="">-- Pilih Outlet --</option>
                            @endif
                            @foreach($outlets as $outlet)
                                <option value="{{ $outlet->nid }}" {{ ((string)($selectedOutletId ?? '') === (string)$outlet->nid || count($outlets) == 1) ? 'selected' : '' }}>{{ $outlet->cname }}</option>
                            @endforeach
                        </select>
                        @error('outlet_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-3">
                        <label for="file" class="form-label">File Excel (.xlsx)</label>
                        <input class="form-control @error('file') is-invalid @enderror" type="file" id="file" name="file" accept=".xlsx,.xls,.csv" required>
                        @error('file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="create_missing" value="1" id="importCreateMissing">
                        <label class="form-check-label" for="importCreateMissing">Buat produk yang belum ada</label>
                        <div class="form-text">Stok produk baru 0, dan kategorinya harus sudah ada di outlet ini. Format kolom sama dengan hasil Export Excel.</div>
                    </div>
                    <div class="form-text mt-2">Opsional: isi kolom <code>photo_1</code> dengan link gambar untuk mengunduh dan memasang foto produk. Kolom kosong tidak mengubah foto lama.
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

@if($canModifyData && $outlets->count() > 1)
@include('products.partials.copy_modal')
@endif
@endsection

@push('scripts')
<script>
    function initModalsJS() {
        // Handle Dropdown Outlet Text Update
        function updateDropdownText() {
            document.querySelectorAll('.dropdown').forEach(dropdown => {
                const button = dropdown.querySelector('.dropdown-toggle');
                if(!button) return;
                const checkboxes = dropdown.querySelectorAll('.outlet-checkbox:checked');
                const selectedText = button.querySelector('.selected-text');
                if(!selectedText) return;

                if (checkboxes.length === 0) {
                    selectedText.textContent = 'Pilih Outlet...';
                } else if (checkboxes.length === 1) {
                    selectedText.textContent = checkboxes[0].getAttribute('data-name');
                } else {
                    selectedText.textContent = checkboxes.length + ' Outlet Terpilih';
                }
            });
        }

        document.querySelectorAll('.outlet-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', updateDropdownText);
        });
        
        // Initial update
        updateDropdownText();
    }

    document.addEventListener("DOMContentLoaded", function() {
        var hasErrors = "{{ $errors->any() ? 'true' : 'false' }}" === "true";
        var modalId = "{{ old('modal_id') }}";
        
        if (hasErrors && modalId) {
            if (modalId === 'create') {
                var createModalEl = document.getElementById('createModal');
                if (createModalEl) {
                    var myModal = new bootstrap.Modal(createModalEl);
                    myModal.show();
                }
            } else {
                var editModal = document.getElementById('editModal' + modalId);
                if(editModal) {
                    var myModal = new bootstrap.Modal(editModal);
                    myModal.show();
                }
            }
        }

        initModalsJS();

        // AJAX Search & Filter
        const searchInput = document.getElementById('searchInput');
        const outletFilter = document.getElementById('outletFilter');
        const categoryFilter = document.getElementById('categoryFilter');
        const hideEmptyFilter = document.getElementById('hideEmptyFilter');
        const filterForm = document.getElementById('filterForm');
        const tableContainer = document.getElementById('table-container');
        let searchTimeout;

        function fetchResults() {
            const url = new URL(filterForm.action);
            const params = new URLSearchParams(new FormData(filterForm));
            url.search = params.toString();

            const exportBtn = document.getElementById('exportExcelBtn');
            if (exportBtn) {
                const exportUrl = new URL(exportBtn.href);
                const currentOutlet = new URLSearchParams(window.location.search).get('nid_outlet');
                const exportParams = new URLSearchParams(new FormData(filterForm));
                if (currentOutlet) {
                    exportParams.set('nid_outlet', currentOutlet);
                }
                exportUrl.search = exportParams.toString();
                exportBtn.href = exportUrl.toString();
            }

            fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(res => res.text())
            .then(html => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const newContent = doc.getElementById('table-container');
                if (newContent) {
                    tableContainer.innerHTML = newContent.innerHTML;
                    window.history.pushState({}, '', url);
                    
                    // Re-initialize modal Javascript bindings after AJAX DOM replacement
                    initModalsJS();
                }
            })
            .catch(err => console.error("Error fetching data:", err));
        }

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                // Trigger fetch 500ms after user stops typing
                searchTimeout = setTimeout(fetchResults, 500);
            });
        }

        if (outletFilter) {
            outletFilter.addEventListener('change', fetchResults);
        }
        
        if (categoryFilter) {
            categoryFilter.addEventListener('change', fetchResults);
        }

        if (hideEmptyFilter) {
            hideEmptyFilter.addEventListener('change', fetchResults);
        }
        
        if (filterForm) {
            filterForm.addEventListener('submit', function(e) {
                e.preventDefault();
                fetchResults();
            });
        }
    });
</script>
@endpush
