<table>
    <thead>
        <tr>
            <th colspan="9" style="font-size: 14pt; font-weight: bold; text-align: center;">LAPORAN ITEM PEMBELIAN BERDASARKAN TANGGAL</th>
        </tr>
        <tr>
            <th colspan="9" style="text-align: center;">Periode: {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }} | Outlet: {{ $outletName }}</th>
        </tr>
        <tr>
            <th>No. Pembelian</th>
            <th>Tgl. Beli</th>
            <th>Pembelian Oleh</th>
            <th>Supplier</th>
            <th>Status</th>
            <th>Item</th>
            <th>Qty</th>
            <th>Harga</th>
            <th>Jumlah</th>
        </tr>
    </thead>
    <tbody>
        @foreach($items as $row)
            <tr>
                <td>{{ $row->cno_purchase }}</td>
                <td>{{ \Carbon\Carbon::parse($row->dpurchase)->format('d-M-Y') }}</td>
                <td>{{ $row->creator_name }}</td>
                <td>{{ $row->supplier_name }}</td>
                <td>{{ $row->cstatus }}</td>
                <td>{{ $row->item_name }}</td>
                <td>{{ (float) $row->nqty }}{{ $row->csatuan ? ' ' . $row->csatuan : '' }}</td>
                <td>{{ round((float) $row->ncost) }}</td>
                <td>{{ round((float) $row->nsubtotal) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="8" style="font-weight: bold; text-align: right;">TOTAL</td>
            <td style="font-weight: bold;">{{ round((float) ($summary->total_amount ?? 0)) }}</td>
        </tr>
    </tfoot>
</table>
