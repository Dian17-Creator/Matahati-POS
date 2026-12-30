<style>
    /* Mobile: halaman detail dokumen Inventori */
    @media (max-width: 767.98px) {
        .doc-banner {
            flex-direction: column;
            flex-wrap: nowrap !important;
            align-items: stretch !important;
        }

        .doc-info {
            flex-direction: column;
            align-items: flex-start !important;
            gap: 10px !important;
        }

        .doc-info,
        .doc-info>div {
            min-width: 0;
            max-width: 100%;
        }

        .doc-info h4,
        .doc-info h5 {
            font-size: 1.1rem;
            overflow-wrap: anywhere;
        }

        .doc-actions {
            display: grid !important;
            grid-template-columns: 1fr 1fr;
            width: 100%;
        }

        .doc-actions>.btn,
        .doc-actions>form>.btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
        }

        .doc-actions>:last-child:nth-child(odd) {
            grid-column: 1 / -1;
        }

        .doc-table-header {
            flex-wrap: wrap;
            gap: 8px;
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .doc-table-header>div {
            flex-wrap: wrap;
        }

        /* Tabel digeser ke samping, kolom tidak digencet */
        #stockInDetailsTable,
        #stockOutDetailsTable {
            min-width: 720px;
        }
    }
</style>
