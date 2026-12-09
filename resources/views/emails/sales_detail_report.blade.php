<!DOCTYPE html>
<html>

<body style="font-family: Arial, sans-serif; font-size: 14px; color: #333;">
    <p>Halo,</p>

    <p>Berikut Laporan Rincian Penjualan outlet <strong>{{ $outletName }}</strong> tanggal <strong>{{ $reportDate }}</strong> (file Excel terlampir).</p>

    <table cellpadding="6" cellspacing="0" style="border-collapse: collapse; border: 1px solid #ddd;">
        <thead>
            <tr style="background: #f3f3f3;">
                <th align="left">Kategori</th>
                <th align="right">Jml Transaksi</th>
                <th align="right">Penjualan Nett</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($reports as $report)
                <tr>
                    <td>{{ $report['label'] }}</td>
                    <td align="right">{{ number_format($report['totalTransaksi'], 0, ',', '.') }}</td>
                    <td align="right">Rp {{ number_format($report['netSales'], 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p>Terima kasih.</p>

    <hr style="border: none; border-top: 1px solid #ddd;">

    <p style="font-style: italic; font-size: 12px; color: #777;">
        Email dikirim otomatis. Mohon tidak membalas email ini.
    </p>
</body>

</html>
