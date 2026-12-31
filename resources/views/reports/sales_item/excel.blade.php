<table>
    <thead>
        <tr>
            <th colspan="{{ ($showOutlet ?? false) ? 18 : 17 }}" style="font-size: 14pt; font-weight: bold; text-align: center;">LAPORAN ITEM PENJUALAN</th>
        </tr>
        <tr>
            <th colspan="{{ ($showOutlet ?? false) ? 18 : 17 }}" style="text-align: center;">Periode: {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} - {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }} | Outlet: {{ $outletName }}</th>
        </tr>
        <tr>
            <th>No. Pesanan</th>
            <th>Tanggal Transaksi</th>
            <th>Waktu Transaksi</th>
            <th>Tipe Penjualan</th>
            <th>Payment Type</th>
            <th>Penjualan Oleh</th>
            <th>Item</th>
            <th>Pelanggan</th>
            <th>Qty</th>
            <th>Basic Price</th>
            <th>Price</th>
            <th>Diskon</th>
            <th>Total Penjualan</th>
            <th>Modal Produk</th>
            <th>Laba</th>
            <th>Komisi</th>
            <th>Catatan</th>
            @if($showOutlet ?? false)
                <th>Outlet</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach($items as $row)
            @php
                $netQty = (float) ($row->net_qty ?? ($row->nqty - $row->nqty_void - $row->nqty_refund));
                $totalPenjualan = (float) ($row->total_penjualan ?? 0);
                $totalModal = (float) ($row->total_modal ?? 0);
                $laba = (float) ($row->laba ?? ($totalPenjualan - $totalModal));
                $itemDiscount = (float) ($row->item_discount ?? 0);
                $orderType = str_replace('_', ' ', (string) ($row->cordertype ?? '')) ?: '-';
                $paymentType = implode(' + ', array_filter([$row->payment_name ?? null, $row->payment_dual_name ?? null])) ?: '-';
            @endphp
            <tr>
                <td>{{ $row->cnotransaction }}</td>
                <td>{{ \Carbon\Carbon::parse($row->dtransaction)->format('d/m/Y') }}</td>
                <td>{{ \Carbon\Carbon::parse($row->dtransaction)->format('d/m/Y H:i') }}</td>
                <td>{{ $orderType }}</td>
                <td>{{ $paymentType }}</td>
                <td>{{ $row->cashier_name ?? '-' }}</td>
                <td>{{ $row->item_name }}</td>
                <td>{{ $row->customer_name }}</td>
                <td>{{ $netQty }}</td>
                <td>{{ isset($row->basic_price) ? (float) $row->basic_price : '' }}</td>
                <td>{{ (float) $row->nprice }}</td>
                <td>{{ $itemDiscount }}</td>
                <td>{{ $totalPenjualan }}</td>
                <td>{{ $totalModal }}</td>
                <td>{{ $laba }}</td>
                <td>0</td>
                <td>{{ $row->cnote ?? '' }}</td>
                @if($showOutlet ?? false)
                    <td>{{ $row->outlet_name ?? '-' }}</td>
                @endif
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="8" style="font-weight: bold; text-align: right;">GRAND TOTAL</td>
            <td style="font-weight: bold;">{{ (float) ($summary->total_qty ?? 0) }}</td>
            <td></td>
            <td></td>
            <td style="font-weight: bold;">{{ (float) ($summary->total_discount ?? 0) }}</td>
            <td style="font-weight: bold;">{{ (float) ($summary->total_penjualan ?? 0) }}</td>
            <td style="font-weight: bold;">{{ (float) ($summary->total_modal ?? 0) }}</td>
            <td style="font-weight: bold;">{{ (float) ($summary->total_laba ?? 0) }}</td>
            <td style="font-weight: bold;">0</td>
            <td></td>
            @if($showOutlet ?? false)
                <td></td>
            @endif
        </tr>
    </tfoot>
</table>
