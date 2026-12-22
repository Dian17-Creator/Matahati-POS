<table>
    <thead>
        <tr>
            <th colspan="5" style="font-size: 14pt; font-weight: bold; text-align: center;">LAPORAN KESELURUHAN PENJUALAN</th>
        </tr>
        <tr>
            <th colspan="5" style="text-align: center;">Periode: {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }} | Outlet: {{ $outletName }}</th>
        </tr>
    </thead>
    <tbody>
        <tr><td colspan="5"></td></tr>
        <tr><td colspan="5" style="font-weight: bold;">RINGKASAN DISKON</td></tr>
        <tr><td colspan="2">Qty Pesanan</td><td colspan="3">{{ (int) $discount['total_qty'] }}</td></tr>
        <tr><td colspan="2">Jumlah Diskon (IDR)</td><td colspan="3">{{ (float) $discount['total_discount'] }}</td></tr>
        <tr>
            <th style="font-weight: bold;">Sumber Penjualan</th>
            <th style="font-weight: bold;">Kode Diskon</th>
            <th style="font-weight: bold;">Nama Diskon</th>
            <th style="font-weight: bold;">Jumlah Diskon</th>
            <th style="font-weight: bold;">Qty Pesanan</th>
        </tr>
        @foreach($discount['rows'] as $row)
        <tr>
            <td>{{ $row->source_label }}</td>
            <td>{{ $row->discount_code }}</td>
            <td>{{ $row->discount_name ?: '-' }}</td>
            <td>{{ (float) $row->total_discount }}</td>
            <td>{{ (int) $row->total_qty }}</td>
        </tr>
        @endforeach

        <tr><td colspan="5"></td></tr>
        <tr><td colspan="5" style="font-weight: bold;">PESANAN DIBATALKAN</td></tr>
        <tr>
            <th style="font-weight: bold;">Sumber Penjualan</th>
            <th style="font-weight: bold;">Total Pesanan</th>
            <th style="font-weight: bold;">Qty Pesanan</th>
            <th colspan="2"></th>
        </tr>
        @foreach($cancelled['rows'] as $row)
        <tr>
            <td>{{ $row->source_label }}</td>
            <td>{{ (float) $row->total_amount }}</td>
            <td>{{ (int) $row->total_qty }}</td>
            <td colspan="2"></td>
        </tr>
        @endforeach
        <tr>
            <td style="font-weight: bold;">TOTAL</td>
            <td style="font-weight: bold;">{{ (float) $cancelled['total_amount'] }}</td>
            <td style="font-weight: bold;">{{ (int) $cancelled['total_qty'] }}</td>
            <td colspan="2"></td>
        </tr>

        <tr><td colspan="5"></td></tr>
        <tr><td colspan="5" style="font-weight: bold;">RINGKASAN METODE PEMBAYARAN</td></tr>
        <tr>
            <th style="font-weight: bold;">Cara Pembayaran</th>
            <th style="font-weight: bold;">Total Penjualan</th>
            <th colspan="3"></th>
        </tr>
        @foreach($payment['rows'] as $row)
        <tr>
            <td>{{ $row->payment_label }}</td>
            <td>{{ (float) $row->total_amount }}</td>
            <td colspan="3"></td>
        </tr>
        @endforeach
        <tr>
            <td style="font-weight: bold;">TOTAL</td>
            <td style="font-weight: bold;">{{ (float) $payment['total_amount'] }}</td>
            <td colspan="3"></td>
        </tr>
    </tbody>
</table>
