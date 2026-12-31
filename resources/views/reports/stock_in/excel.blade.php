<table>
    <thead>
        <tr>
            <th colspan="10" style="font-size: 14pt; font-weight: bold; text-align: center;">LAPORAN STOK MASUK</th>
        </tr>
        <tr>
            <th colspan="10" style="text-align: center;">Periode: {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }} | Outlet: {{ $outletName }}</th>
        </tr>
        <tr>
            <th>No. Transaksi</th>
            <th>Tanggal Transaksi</th>
            <th>Waktu Transaksi</th>
            <th>Produk</th>
            <th>Supplier</th>
            <th>Harga Beli</th>
            <th>Rata-rata Harga Beli</th>
            <th>Harga Jual</th>
            <th>Subtotal</th>
            <th>Qty</th>
        </tr>
    </thead>
    <tbody>
        @foreach($items as $row)
            @php
                // Tanggal dari form bisa tanpa jam (00:00), jamnya diambil dari waktu input.
                $transactionAt = \Carbon\Carbon::parse($row->dmutation);
                if ($transactionAt->isStartOfDay() && $row->dcreated) {
                    $transactionAt->setTimeFrom(\Carbon\Carbon::parse($row->dcreated));
                }
            @endphp
            <tr>
                <td>{{ $row->cno_ref }}</td>
                <td>{{ $transactionAt->format('d/m/Y') }}</td>
                <td>{{ $transactionAt->format('d/m/Y H:i') }}</td>
                <td>{{ $row->product_name }}</td>
                <td>{{ $row->supplier_name }}</td>
                <td>{{ round((float) $row->ncost) }}</td>
                <td>{{ round((float) $row->average_cost) }}</td>
                <td>{{ round((float) $row->nprice) }}</td>
                <td>{{ round((float) $row->nsubtotal) }}</td>
                <td>{{ (float) $row->nqty }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="8" style="font-weight: bold; text-align: right;">GRAND TOTAL</td>
            <td style="font-weight: bold;">{{ round((float) ($summary->total_subtotal ?? 0)) }}</td>
            <td style="font-weight: bold;">{{ (float) ($summary->total_qty ?? 0) }}</td>
        </tr>
    </tfoot>
</table>
