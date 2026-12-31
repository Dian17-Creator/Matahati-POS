<table>
    <thead>
        <tr>
            <th colspan="10" style="font-size: 14pt; font-weight: bold; text-align: center;">LAPORAN ITEM PEMBELIAN BERDASARKAN TANGGAL</th>
        </tr>
        <tr>
            <th colspan="10" style="text-align: center;">Periode: {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }} | Outlet: {{ $outletName }}</th>
        </tr>
        <tr>
            <th>No. Pembelian</th>
            <th>Tanggal Transaksi</th>
            <th>Waktu Transaksi</th>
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
            @php
                // Tanggal dari form bisa tanpa jam (00:00), jamnya diambil dari waktu input.
                $transactionAt = \Carbon\Carbon::parse($row->dpurchase);
                if ($transactionAt->isStartOfDay() && $row->dcreated) {
                    $transactionAt->setTimeFrom(\Carbon\Carbon::parse($row->dcreated));
                }
            @endphp
            <tr>
                <td>{{ $row->cno_purchase }}</td>
                <td>{{ $transactionAt->format('d/m/Y') }}</td>
                <td>{{ $transactionAt->format('d/m/Y H:i') }}</td>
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
            <td colspan="9" style="font-weight: bold; text-align: right;">TOTAL</td>
            <td style="font-weight: bold;">{{ round((float) ($summary->total_amount ?? 0)) }}</td>
        </tr>
    </tfoot>
</table>
