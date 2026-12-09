@php
    $rp = fn ($value): string => 'Rp '.number_format((float) $value, 0, ',', '.');
    $qty = fn ($value): string => number_format((float) $value, 0, ',', '.');
    $maroon = '#7f1d2d';
    $rowBorder = 'border-bottom: 1px solid #ececec;';
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ringkasan Penjualan Harian</title>
</head>

<body style="margin: 0; padding: 0; background-color: #f1f1f1; font-family: Arial, Helvetica, sans-serif; color: #222222;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f1f1f1;">
        <tr>
            <td align="center" style="padding: 0;">
                <table role="presentation" width="640" cellpadding="0" cellspacing="0" style="width: 100%; max-width: 640px;">
                    {{-- Header --}}
                    <tr>
                        <td align="center" style="background-color: {{ $maroon }}; padding: 36px 24px 72px 24px; color: #ffffff;">
                            <div style="font-size: 26px; font-weight: bold; letter-spacing: 1px;">Matahati POS</div>
                            <div style="font-size: 13px; opacity: 0.85; margin-top: 6px;">Laporan Penjualan Harian</div>
                        </td>
                    </tr>

                    {{-- Kartu --}}
                    <tr>
                        <td style="padding: 0 16px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #ffffff; border: 1px solid #e5e5e5; border-radius: 8px; margin-top: -48px;">
                                <tr>
                                    <td style="padding: 28px 28px 8px 28px;">
                                        <div style="font-size: 22px; font-weight: bold; color: #111111;">Ringkasan Penjualan Harian</div>
                                        <p style="font-size: 14px; line-height: 1.5; color: #444444; margin: 12px 0 0 0;">
                                            Berikut ringkasan penjualan harian {{ $summary['dateLabel'] }} untuk <strong>{{ $summary['outletName'] }}</strong>.
                                            Rincian lengkap tersedia pada dua file Excel terlampir: <strong>Rincian Penjualan</strong> dan <strong>Item Penjualan</strong>.
                                        </p>
                                    </td>
                                </tr>

                                {{-- Info outlet dan tanggal --}}
                                <tr>
                                    <td style="padding: 16px 28px;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f5f5f5; border-radius: 6px;">
                                            <tr>
                                                <td width="50%" style="padding: 14px 16px; font-size: 13px; color: #777777;">
                                                    Nama Outlet
                                                    <div style="font-size: 15px; font-weight: bold; color: #111111; margin-top: 4px;">{{ $summary['outletName'] }}</div>
                                                </td>
                                                <td width="50%" style="padding: 14px 16px; font-size: 13px; color: #777777;">
                                                    Tanggal Laporan
                                                    <div style="font-size: 15px; font-weight: bold; color: #111111; margin-top: 4px;">{{ $summary['dateLabel'] }}</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                {{-- Metode pembayaran --}}
                                <tr>
                                    <td style="padding: 8px 28px 0 28px;">
                                        <div style="font-size: 16px; font-weight: bold; color: {{ $maroon }}; margin-bottom: 4px;">Penjualan</div>
                                        <div style="font-size: 14px; color: #333333; margin-top: 10px;">Berdasarkan Metode Pembayaran</div>
                                        <div style="font-size: 12px; color: #888888; margin-bottom: 8px;">Nilai sudah dikurangi void / refund</div>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e5e5e5; border-radius: 6px; font-size: 14px;">
                                            @forelse ($summary['payments'] as $payment)
                                                <tr>
                                                    <td style="padding: 10px 12px; {{ $rowBorder }}">{{ strtoupper($payment['name']) }}</td>
                                                    <td align="right" style="padding: 10px 12px; font-weight: bold; {{ $rowBorder }}">{{ $rp($payment['amount']) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="2" style="padding: 12px; color: #888888;">Tidak ada transaksi.</td>
                                                </tr>
                                            @endforelse
                                        </table>
                                    </td>
                                </tr>

                                {{-- Ringkasan penjualan --}}
                                <tr>
                                    <td style="padding: 20px 28px 0 28px;">
                                        <div style="font-size: 14px; color: #333333; margin-bottom: 8px;">Ringkasan Penjualan</div>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e5e5e5; border-radius: 6px; font-size: 14px;">
                                            <tr>
                                                <td style="padding: 10px 12px; {{ $rowBorder }}">Jumlah Transaksi</td>
                                                <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $qty($summary['totalTransaksi']) }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 10px 12px; {{ $rowBorder }}">Total Penjualan</td>
                                                <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $rp($summary['totalPenjualan']) }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 10px 12px; {{ $rowBorder }}">Void / Refund</td>
                                                <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $rp($summary['voidRefund']) }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 10px 12px; {{ $rowBorder }}">Diskon</td>
                                                <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $rp($summary['diskon']) }}</td>
                                            </tr>
                                            <tr style="background-color: #f8e9ec;">
                                                <td style="padding: 12px; font-weight: bold;">Penjualan Nett</td>
                                                <td align="right" style="padding: 12px; font-weight: bold;">{{ $rp($summary['penjualanNett']) }}</td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                {{-- Grup produk teratas --}}
                                <tr>
                                    <td style="padding: 20px 28px 0 28px;">
                                        <div style="font-size: 14px; color: #333333; margin-bottom: 8px;">Grup Produk Terlaris</div>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e5e5e5; border-radius: 6px; font-size: 14px;">
                                            @forelse ($summary['topGroups'] as $group)
                                                <tr>
                                                    <td style="padding: 10px 12px; font-weight: bold; {{ $rowBorder }}">{{ $group['name'] }}</td>
                                                    <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $rp($group['amount']) }}</td>
                                                    <td align="right" width="60" style="padding: 10px 12px; {{ $rowBorder }}">{{ $qty($group['qty']) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td style="padding: 12px; color: #888888;">Tidak ada data.</td>
                                                </tr>
                                            @endforelse
                                        </table>
                                    </td>
                                </tr>

                                {{-- Produk teratas --}}
                                <tr>
                                    <td style="padding: 20px 28px 0 28px;">
                                        <div style="font-size: 14px; color: #333333; margin-bottom: 8px;">Produk Terlaris</div>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e5e5e5; border-radius: 6px; font-size: 14px;">
                                            @forelse ($summary['topProducts'] as $product)
                                                <tr>
                                                    <td style="padding: 10px 12px; font-weight: bold; {{ $rowBorder }}">{{ $product['name'] }}</td>
                                                    <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $rp($product['amount']) }}</td>
                                                    <td align="right" width="60" style="padding: 10px 12px; {{ $rowBorder }}">{{ $qty($product['qty']) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td style="padding: 12px; color: #888888;">Tidak ada data.</td>
                                                </tr>
                                            @endforelse
                                        </table>
                                    </td>
                                </tr>

                                {{-- Kas masuk / keluar --}}
                                <tr>
                                    <td style="padding: 20px 28px 28px 28px;">
                                        <div style="font-size: 14px; color: #333333; margin-bottom: 8px;">Kas Masuk / Keluar</div>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e5e5e5; border-radius: 6px; font-size: 14px;">
                                            @forelse ($summary['cashMovements'] as $cash)
                                                <tr>
                                                    <td width="50" style="padding: 10px 12px; color: #888888; {{ $rowBorder }}">{{ $cash['time'] }}</td>
                                                    <td style="padding: 10px 12px; {{ $rowBorder }}">
                                                        <span style="font-weight: bold; color: {{ $cash['type'] === 'CASH_IN' ? '#15803d' : '#b91c1c' }};">{{ $cash['type'] === 'CASH_IN' ? 'Kas Masuk' : 'Kas Keluar' }}</span>
                                                        <span style="color: #666666;"> - {{ $cash['description'] }}</span>
                                                    </td>
                                                    <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $rp($cash['amount']) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td style="padding: 12px; color: #888888;">Tidak ada kas masuk / keluar.</td>
                                                </tr>
                                            @endforelse
                                            @if (count($summary['cashMovements']) > 0)
                                                <tr style="background-color: #f5f5f5;">
                                                    <td colspan="2" style="padding: 10px 12px; font-weight: bold;">Total Kas Masuk</td>
                                                    <td align="right" style="padding: 10px 12px; font-weight: bold;">{{ $rp($summary['totalCashIn']) }}</td>
                                                </tr>
                                                <tr style="background-color: #f5f5f5;">
                                                    <td colspan="2" style="padding: 10px 12px; font-weight: bold;">Total Kas Keluar</td>
                                                    <td align="right" style="padding: 10px 12px; font-weight: bold;">{{ $rp($summary['totalCashOut']) }}</td>
                                                </tr>
                                            @endif
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td align="center" style="padding: 20px 24px 32px 24px; font-size: 12px; color: #888888;">
                            Email dikirim otomatis oleh Matahati POS. Mohon tidak membalas email ini.<br>
                            &copy; {{ now()->year }} Matahati
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
