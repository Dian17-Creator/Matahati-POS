<table>
    <thead>
        <tr>
            <th colspan="7" style="font-size: 14pt; font-weight: bold; text-align: center;">LAPORAN QTY PRODUK TERJUAL</th>
        </tr>
        <tr>
            <th colspan="7" style="text-align: center;">Periode: {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }} | Outlet: {{ $outletName }}</th>
        </tr>
        <tr>
            <th>Produk</th>
            <th>Kategori</th>
            <th>Qty Terjual</th>
            <th>Harga Beli</th>
            <th>Subtotal</th>
            <th>Harga Jual Online</th>
            <th>Harga Jual di Toko</th>
        </tr>
    </thead>
    <tbody>
        @foreach($items as $row)
            <tr>
                <td>{{ $row->item_name }}</td>
                <td>{{ $row->category_name }}</td>
                <td>{{ (float) $row->total_qty }}</td>
                <td>{{ round((float) $row->harga_beli) }}</td>
                <td>{{ round((float) $row->total_modal) }}</td>
                <td>{{ round((float) $row->total_online) }}</td>
                <td>{{ round((float) $row->total_toko) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="2" style="font-weight: bold; text-align: right;">GRAND TOTAL</td>
            <td style="font-weight: bold;">{{ (float) ($summary->total_qty ?? 0) }}</td>
            <td></td>
            <td style="font-weight: bold;">{{ round((float) ($summary->total_modal ?? 0)) }}</td>
            <td style="font-weight: bold;">{{ round((float) ($summary->total_online ?? 0)) }}</td>
            <td style="font-weight: bold;">{{ round((float) ($summary->total_toko ?? 0)) }}</td>
        </tr>
    </tfoot>
</table>
