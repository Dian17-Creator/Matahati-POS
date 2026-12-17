<table>
    <thead>
        <tr>
            <th colspan="3" style="font-size: 14pt; font-weight: bold; text-align: center;">LAPORAN QTY PRODUK TERJUAL</th>
        </tr>
        <tr>
            <th colspan="3" style="text-align: center;">Periode: {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }} | Outlet: {{ $outletName }}</th>
        </tr>
        <tr>
            <th>Produk</th>
            <th>Kategori</th>
            <th>Qty Terjual</th>
        </tr>
    </thead>
    <tbody>
        @foreach($items as $row)
            <tr>
                <td>{{ $row->item_name }}</td>
                <td>{{ $row->category_name }}</td>
                <td>{{ (float) $row->total_qty }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="2" style="font-weight: bold; text-align: right;">GRAND TOTAL</td>
            <td style="font-weight: bold;">{{ (float) ($summary->total_qty ?? 0) }}</td>
        </tr>
    </tfoot>
</table>
