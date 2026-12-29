@php
$currentCategory = $currentCategory ?? 'penjualan';
@endphp


<style>
    .report-headbar-tabs {
        background-color: #fff;
        overflow: hidden;
    }

    .report-horizontal-nav {
        padding: 0;
        margin: 0;
        overflow-x: auto;
        overflow-y: hidden;
        scrollbar-width: none;
        /* Firefox */
        -ms-overflow-style: none;
        /* IE / Edge */
    }

    .report-horizontal-nav::-webkit-scrollbar {
        display: none;
        /* Chrome, Safari, Opera */
    }

    .report-category-tab {
        padding: 12px 18px;
        font-size: 0.88rem;
        font-weight: 500;
        color: #475569;
        text-decoration: none;
        white-space: nowrap;
        border-bottom: 3px solid transparent;
        display: inline-flex;
        align-items: center;
        transition: all 0.2s ease;
    }

    .report-category-tab:hover:not(.opacity-60) {
        color: #0284c7;
        background-color: #f8fafc;
    }

    .report-category-tab.active {
        color: #0284c7;
        font-weight: 700;
        background-color: transparent;
        border-bottom: 3px solid #0284c7;
    }
    /* Mobile: filter turun baris, Grand Total jadi 2 kolom */
    @media screen and (max-width: 767.98px) {
        .report-filter-bar {
            flex-wrap: wrap !important;
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .report-filter-bar .filter-chip {
            max-width: 100%;
        }

        .filter-dropdown-menu {
            min-width: 0 !important;
            width: max-content;
            max-width: calc(100vw - 48px);
        }

        .olsera-panel-card > .card-header.d-flex {
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .print-grand-total {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .print-grand-total > .row {
            --bs-gutter-x: 0;
            --bs-gutter-y: 0;
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .print-grand-total > .row > div {
            min-width: 0;
            overflow-wrap: anywhere;
        }
    }
</style>