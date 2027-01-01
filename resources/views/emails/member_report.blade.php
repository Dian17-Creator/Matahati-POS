<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaksi Member</title>
</head>

<body style="margin: 0; padding: 24px 16px; background-color: #f1f1f1; font-family: Arial, Helvetica, sans-serif; color: #222222;">
    <table role="presentation" width="640" align="center" cellpadding="0" cellspacing="0" style="width: 100%; max-width: 640px; background-color: #ffffff; border: 1px solid #e5e5e5; border-radius: 8px;">
        <tr>
            <td align="center" style="background-color: #7f1d2d; padding: 28px 24px; color: #ffffff; border-radius: 8px 8px 0 0;">
                <div style="font-size: 26px; font-weight: bold; letter-spacing: 1px;">Matahati POS</div>
                <div style="font-size: 13px; opacity: 0.85; margin-top: 6px;">Rekap Transaksi Member</div>
            </td>
        </tr>
        <tr>
            <td style="padding: 24px 28px;">
                <p style="font-size: 14px; line-height: 1.5; margin: 0 0 16px 0;">
                    Berikut rekap transaksi member <strong>{{ $title }}</strong> periode {{ $periodLabel }}.
                    Rekap per member dan rincian tiap transaksi tersedia pada file Excel terlampir.
                </p>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size: 14px;">
                    @foreach ([
                        'Member Bertransaksi' => number_format($totals['members'], 0, ',', '.'),
                        'Jumlah Transaksi' => number_format($totals['transactions'], 0, ',', '.'),
                        'Total Penjualan' => 'Rp '.number_format($totals['total'], 0, ',', '.'),
                        'Total Point' => number_format($totals['point'], 0, ',', '.'),
                    ] as $label => $value)
                        <tr>
                            <td style="padding: 8px 0; border-bottom: 1px solid #ececec;">{{ $label }}</td>
                            <td align="right" style="padding: 8px 0; border-bottom: 1px solid #ececec; font-weight: bold;">{{ $value }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
