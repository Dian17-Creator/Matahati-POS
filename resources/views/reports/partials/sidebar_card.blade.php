@php
    $activeReport = $activeReport ?? 'sales_detail';
    $activeReportLabel = 'Rincian Penjualan';
    if ($activeReport === 'sales_overview') {
        $activeReportLabel = 'Laporan Keseluruhan Penjualan';
    } elseif ($activeReport === 'sales_item') {
        $activeReportLabel = 'Item Penjualan';
    } elseif ($activeReport === 'purchase_item') {
        $activeReportLabel = 'Item Pembelian berdasarkan Tanggal';
    } elseif ($activeReport === 'stock_in') {
        $activeReportLabel = 'Stok Masuk';
    } elseif ($activeReport === 'product_qty') {
        $activeReportLabel = 'Qty Produk Terjual';
    } elseif ($activeReport === 'customer_product') {
        $activeReportLabel = 'Laporan Pelanggan';
    }
@endphp

<div class="card border-0 shadow-sm report-sidebar-card mb-3" style="border-radius: 12px; background: #fff; border: 1px solid #e2e8f0 !important;">
    <div class="card-body p-3">
        <!-- Header Daftar Laporan -->
        <h6 class="fw-bold text-dark mb-3" style="font-size: 0.95rem; letter-spacing: 0.2px;">Daftar Laporan</h6>

        <!-- Searchable Dropdown Selector -->
        <div class="report-search-box position-relative mb-3" id="reportSearchContainer">
            <div class="input-group report-input-group">
                <input type="text" 
                       class="form-control report-search-input" 
                       id="reportSearchInput" 
                       placeholder="{{ $activeReportLabel }}" 
                       data-default="{{ $activeReportLabel }}"
                       autocomplete="off">
                <span class="input-group-text bg-white report-chevron-btn" id="reportChevronBtn">
                    <i class="bi bi-chevron-down text-muted" id="reportChevronIcon" style="font-size: 0.78rem;"></i>
                </span>
            </div>

            <!-- Dropdown Options Menu -->
            <div class="report-search-menu shadow border d-none" id="reportSearchMenu">
                <a class="report-search-option {{ $activeReport === 'sales_overview' ? 'active' : '' }}"
                   href="{{ route('reports.sales-overview') }}"
                   data-keyword="laporan keseluruhan penjualan">
                    Laporan Keseluruhan Penjualan
                </a>
                <a class="report-search-option {{ $activeReport === 'sales_detail' ? 'active' : '' }}"
                   href="{{ route('reports.sales-detail') }}" 
                   data-keyword="rincian penjualan">
                    Rincian Penjualan
                </a>
                <a class="report-search-option {{ $activeReport === 'sales_item' ? 'active' : '' }}" 
                   href="{{ route('reports.sales-item') }}" 
                   data-keyword="item penjualan">
                    Item Penjualan
                </a>
                <a class="report-search-option {{ $activeReport === 'product_qty' ? 'active' : '' }}"
                   href="{{ route('reports.product-qty') }}"
                   data-keyword="qty produk terjual">
                    Qty Produk Terjual
                </a>
                <a class="report-search-option {{ $activeReport === 'stock_in' ? 'active' : '' }}"
                   href="{{ route('reports.stock-in') }}"
                   data-keyword="stok masuk">
                    Stok Masuk
                </a>
                <a class="report-search-option {{ $activeReport === 'purchase_item' ? 'active' : '' }}"
                   href="{{ route('reports.purchase-item') }}"
                   data-keyword="item pembelian berdasarkan tanggal">
                    Item Pembelian berdasarkan Tanggal
                </a>
                <a class="report-search-option {{ $activeReport === 'customer_product' ? 'active' : '' }}"
                   href="{{ route('reports.customer-product') }}" 
                   data-keyword="laporan pelanggan">
                    Laporan Pelanggan
                </a>
                <div class="report-search-empty d-none text-muted small text-center py-3" id="reportSearchEmpty">
                    Laporan tidak ditemukan
                </div>
            </div>
        </div>

        <!-- Vertical Report List (3 Laporan) -->
        <div class="report-nav-list d-flex flex-column gap-1" id="reportNavList">
            <!-- Laporan Keseluruhan Penjualan -->
            <a href="{{ route('reports.sales-overview') }}"
               class="report-nav-item {{ $activeReport === 'sales_overview' ? 'active' : '' }}"
               data-keyword="laporan keseluruhan penjualan">
                <div class="d-flex align-items-center">
                    <i class="bi bi-clipboard-data me-2 report-nav-icon"></i>
                    <span>Laporan Keseluruhan Penjualan</span>
                </div>
            </a>

            <!-- 1. Rincian Penjualan -->
            <a href="{{ route('reports.sales-detail') }}" 
               class="report-nav-item {{ $activeReport === 'sales_detail' ? 'active' : '' }}"
               data-keyword="rincian penjualan">
                <div class="d-flex align-items-center">
                    <i class="bi bi-file-earmark-text me-2 report-nav-icon"></i>
                    <span>Rincian Penjualan</span>
                </div>
            </a>

            <!-- 2. Item Penjualan -->
            <a href="{{ route('reports.sales-item') }}" 
               class="report-nav-item {{ $activeReport === 'sales_item' ? 'active' : '' }}"
               data-keyword="item penjualan">
                <div class="d-flex align-items-center">
                    <i class="bi bi-box me-2 report-nav-icon"></i>
                    <span>Item Penjualan</span>
                </div>
            </a>

            <!-- Qty Produk Terjual -->
            <a href="{{ route('reports.product-qty') }}"
               class="report-nav-item {{ $activeReport === 'product_qty' ? 'active' : '' }}"
               data-keyword="qty produk terjual">
                <div class="d-flex align-items-center">
                    <i class="bi bi-bar-chart-line me-2 report-nav-icon"></i>
                    <span>Qty Produk Terjual</span>
                </div>
            </a>

            <!-- Stok Masuk -->
            <a href="{{ route('reports.stock-in') }}"
               class="report-nav-item {{ $activeReport === 'stock_in' ? 'active' : '' }}"
               data-keyword="stok masuk">
                <div class="d-flex align-items-center">
                    <i class="bi bi-box-arrow-in-down me-2 report-nav-icon"></i>
                    <span>Stok Masuk</span>
                </div>
            </a>

            <!-- Item Pembelian berdasarkan Tanggal -->
            <a href="{{ route('reports.purchase-item') }}"
               class="report-nav-item {{ $activeReport === 'purchase_item' ? 'active' : '' }}"
               data-keyword="item pembelian berdasarkan tanggal">
                <div class="d-flex align-items-center">
                    <i class="bi bi-cart-check me-2 report-nav-icon"></i>
                    <span>Item Pembelian berdasarkan Tanggal</span>
                </div>
            </a>

            <!-- 3. Laporan Pelanggan -->
            <a href="{{ route('reports.customer-product') }}" 
               class="report-nav-item {{ $activeReport === 'customer_product' ? 'active' : '' }}"
               data-keyword="laporan pelanggan">
                <div class="d-flex align-items-center">
                    <i class="bi bi-person-lines-fill me-2 report-nav-icon"></i>
                    <span>Laporan Pelanggan</span>
                </div>
            </a>
        </div>
    </div>
</div>

<style>
    /* Searchable Dropdown Styling */
    .report-input-group {
        border-radius: 8px;
        overflow: hidden;
        border: 1px solid #cbd5e1;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .report-search-box.open .report-input-group,
    .report-input-group:focus-within {
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15) !important;
    }
    .report-search-input {
        border: none !important;
        box-shadow: none !important;
        font-size: 0.88rem;
        padding: 8px 12px;
        color: #334155;
    }
    .report-search-input::placeholder {
        color: #475569;
        font-weight: 500;
    }
    .report-search-box.open .report-search-input::placeholder {
        color: #94a3b8;
        font-weight: normal;
    }
    .report-chevron-btn {
        border: none !important;
        cursor: pointer;
        padding-right: 12px;
    }

    /* Dropdown Menu */
    .report-search-menu {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: #fff;
        border-color: #e2e8f0 !important;
        border-radius: 8px;
        margin-top: 4px;
        z-index: 1060;
        max-height: 240px;
        overflow-y: auto;
        padding: 6px 0;
    }
    .report-search-option {
        display: block;
        padding: 9px 16px;
        font-size: 0.88rem;
        color: #334155;
        text-decoration: none;
        transition: background-color 0.15s ease, color 0.15s ease;
    }
    .report-search-option:hover {
        background-color: #f1f5f9;
        color: #0284c7;
    }
    .report-search-option.active {
        background-color: #f0f9ff;
        color: #0284c7;
        font-weight: 600;
    }

    /* List Navigation */
    .report-nav-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 14px;
        color: #475569;
        text-decoration: none;
        font-size: 0.86rem;
        font-weight: 500;
        border-radius: 8px;
        transition: all 0.15s ease-in-out;
    }
    .report-nav-item:hover {
        background-color: #f1f5f9;
        color: #0ea5e9;
    }
    .report-nav-item.active {
        background-color: #e0f2fe;
        color: #0284c7;
        font-weight: 600;
    }
    .report-nav-item.active .report-nav-icon {
        color: #0284c7;
    }
    .report-nav-icon {
        color: #94a3b8;
        font-size: 1rem;
    }

    /* Bintang favorit laporan */
    .report-star {
        background: none;
        border: 0;
        padding: 2px 4px;
        margin-left: 8px;
        line-height: 1;
        color: #cbd5e1;
        font-size: 0.95rem;
        cursor: pointer;
        transition: color 0.15s ease, transform 0.15s ease;
    }
    .report-star:hover {
        color: #f59e0b;
        transform: scale(1.15);
    }
    .report-star.is-favorite {
        color: #f59e0b;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const container = document.getElementById('reportSearchContainer');
    const input = document.getElementById('reportSearchInput');
    const menu = document.getElementById('reportSearchMenu');
    const chevronIcon = document.getElementById('reportChevronIcon');
    const chevronBtn = document.getElementById('reportChevronBtn');
    const emptyMsg = document.getElementById('reportSearchEmpty');
    const options = menu ? menu.querySelectorAll('.report-search-option') : [];
    const listItems = document.querySelectorAll('#reportNavList .report-nav-item');

    if (!container || !input || !menu) return;

    function openDropdown() {
        container.classList.add('open');
        menu.classList.remove('d-none');
        if (chevronIcon) {
            chevronIcon.classList.remove('bi-chevron-down');
            chevronIcon.classList.add('bi-chevron-up');
        }
        input.placeholder = 'Ketikan keyword';
    }

    function closeDropdown() {
        container.classList.remove('open');
        menu.classList.add('d-none');
        if (chevronIcon) {
            chevronIcon.classList.remove('bi-chevron-up');
            chevronIcon.classList.add('bi-chevron-down');
        }
        input.value = '';
        input.placeholder = input.dataset.default || 'Pilih Laporan';
        filterOptions('');
    }

    function filterOptions(query) {
        const q = query.trim().toLowerCase();
        let matchCount = 0;

        options.forEach(function(opt) {
            const keyword = (opt.dataset.keyword || opt.textContent).toLowerCase();
            if (!q || keyword.includes(q)) {
                opt.classList.remove('d-none');
                matchCount++;
            } else {
                opt.classList.add('d-none');
            }
        });

        if (emptyMsg) {
            if (matchCount === 0) {
                emptyMsg.classList.remove('d-none');
            } else {
                emptyMsg.classList.add('d-none');
            }
        }

        // Also filter vertical list items below in real time
        listItems.forEach(function(item) {
            const itemKw = (item.dataset.keyword || item.textContent).toLowerCase();
            if (!q || itemKw.includes(q)) {
                item.style.display = 'flex';
            } else {
                item.style.display = 'none';
            }
        });
    }

    // Input focus / click to open
    input.addEventListener('focus', function() {
        openDropdown();
    });

    input.addEventListener('click', function() {
        openDropdown();
    });

    // Toggle on chevron click
    if (chevronBtn) {
        chevronBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            if (container.classList.contains('open')) {
                closeDropdown();
                input.blur();
            } else {
                openDropdown();
                input.focus();
            }
        });
    }

    // Input search typing
    input.addEventListener('input', function() {
        if (!container.classList.contains('open')) {
            openDropdown();
        }
        filterOptions(this.value);
    });

    // Close when clicking outside
    document.addEventListener('click', function(e) {
        if (!container.contains(e.target)) {
            closeDropdown();
        }
    });

    // Close on Escape key
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeDropdown();
            input.blur();
        }
    });
});
</script>

<script>
/**
 * Laporan favorit: klik bintang untuk menandai, laporan favorit tampil paling atas.
 * Disimpan di localStorage browser.
 */
document.addEventListener('DOMContentLoaded', function() {
    const storageKey = 'matahati.report.favorites';
    const navList = document.getElementById('reportNavList');
    const menu = document.getElementById('reportSearchMenu');
    if (!navList) return;

    function readFavorites() {
        try {
            const parsed = JSON.parse(localStorage.getItem(storageKey) || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function writeFavorites(favorites) {
        try {
            localStorage.setItem(storageKey, JSON.stringify(favorites));
        } catch (e) {}
    }

    const navItems = Array.from(navList.querySelectorAll('.report-nav-item'));
    const menuOptions = menu ? Array.from(menu.querySelectorAll('.report-search-option')) : [];
    const originalOrder = navItems.map(item => item.dataset.keyword);
    const menuEmpty = document.getElementById('reportSearchEmpty');

    function sortByFavorite(container, items, favorites) {
        items
            .slice()
            .sort(function(a, b) {
                const aFav = favorites.indexOf(a.dataset.keyword) !== -1 ? 0 : 1;
                const bFav = favorites.indexOf(b.dataset.keyword) !== -1 ? 0 : 1;
                if (aFav !== bFav) return aFav - bFav;
                return originalOrder.indexOf(a.dataset.keyword) - originalOrder.indexOf(b.dataset.keyword);
            })
            .forEach(function(item) {
                if (menuEmpty && container === menu) {
                    container.insertBefore(item, menuEmpty);
                } else {
                    container.appendChild(item);
                }
            });
    }

    /**
     * Simpan URL laporan favorit teratas; dipakai menu "Laporan" di sidebar utama.
     */
    function saveFirstFavoriteUrl() {
        const firstFavorite = navList.querySelector('.report-star.is-favorite');
        const link = firstFavorite ? firstFavorite.closest('.report-nav-item') : null;
        try {
            if (link) {
                localStorage.setItem('matahati.report.first_url', link.getAttribute('href'));
            } else {
                localStorage.removeItem('matahati.report.first_url');
            }
        } catch (e) {}
    }

    function render() {
        const favorites = readFavorites();
        navItems.forEach(function(item) {
            const star = item.querySelector('.report-star');
            const isFavorite = favorites.indexOf(item.dataset.keyword) !== -1;
            star.classList.toggle('is-favorite', isFavorite);
            star.querySelector('i').className = isFavorite ? 'bi bi-star-fill' : 'bi bi-star';
            star.title = isFavorite ? 'Hapus dari favorit' : 'Jadikan favorit';
        });
        sortByFavorite(navList, navItems, favorites);
        if (menu) sortByFavorite(menu, menuOptions, favorites);
        saveFirstFavoriteUrl();
    }

    navItems.forEach(function(item) {
        const star = document.createElement('button');
        star.type = 'button';
        star.className = 'report-star';
        star.innerHTML = '<i class="bi bi-star"></i>';
        star.addEventListener('click', function(event) {
            event.preventDefault();
            event.stopPropagation();
            const key = item.dataset.keyword;
            const favorites = readFavorites();
            const index = favorites.indexOf(key);
            if (index === -1) {
                favorites.push(key);
            } else {
                favorites.splice(index, 1);
            }
            writeFavorites(favorites);
            render();
        });
        item.appendChild(star);
    });

    render();
});
</script>
