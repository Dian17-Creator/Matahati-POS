@php
    $isGroup = $summary['isGroup'] ?? false;
    $outletList = collect($summary['outlets'] ?? [])->pluck('outletName')->implode(', ');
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
                                            Berikut ringkasan penjualan harian {{ $summary['dateLabel'] }} untuk <strong>{{ $summary['outletName'] }}</strong>@if ($isGroup) (gabungan outlet: {{ $outletList }})@endif.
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
                                                    {{ $isGroup ? 'Departemen' : 'Nama Outlet' }}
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

                                {{-- Ringkasan (gabungan jika departemen) --}}
                                @include('emails.partials.sales_summary_blocks', ['data' => $summary])

                                {{-- Rincian per outlet (mode departemen) --}}
                                @foreach ($summary['outlets'] ?? [] as $outletSummary)
                                    <tr>
                                        <td style="padding: 8px 28px 0 28px;">
                                            <div style="background-color: {{ $maroon }}; color: #ffffff; font-size: 15px; font-weight: bold; padding: 10px 14px; border-radius: 6px;">
                                                Rincian Outlet: {{ $outletSummary['outletName'] }}
                                            </div>
                                        </td>
                                    </tr>
                                    @include('emails.partials.sales_summary_blocks', ['data' => $outletSummary])
                                @endforeach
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
