                                {{-- Metode pembayaran --}}
                                <tr>
                                    <td style="padding: 8px 28px 0 28px;">
                                        <div style="font-size: 16px; font-weight: bold; color: {{ $maroon }}; margin-bottom: 4px;">Penjualan</div>
                                        <div style="font-size: 14px; color: #333333; margin-top: 10px;">Berdasarkan Metode Pembayaran</div>
                                        <div style="font-size: 12px; color: #888888; margin-bottom: 8px;">Nilai sudah dikurangi void / refund</div>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e5e5e5; border-radius: 6px; font-size: 14px;">
                                            @forelse ($data['payments'] as $payment)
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
                                                <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $qty($data['totalTransaksi']) }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 10px 12px; {{ $rowBorder }}">Total Penjualan</td>
                                                <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $rp($data['totalPenjualan']) }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 10px 12px; {{ $rowBorder }}">Void / Refund</td>
                                                <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $rp($data['voidRefund']) }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 10px 12px; {{ $rowBorder }}">Diskon</td>
                                                <td align="right" style="padding: 10px 12px; {{ $rowBorder }}">{{ $rp($data['diskon']) }}</td>
                                            </tr>
                                            <tr style="background-color: #f8e9ec;">
                                                <td style="padding: 12px; font-weight: bold;">Penjualan Nett</td>
                                                <td align="right" style="padding: 12px; font-weight: bold;">{{ $rp($data['penjualanNett']) }}</td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                {{-- Grup produk teratas --}}
                                <tr>
                                    <td style="padding: 20px 28px 0 28px;">
                                        <div style="font-size: 14px; color: #333333; margin-bottom: 8px;">Grup Produk Terlaris</div>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e5e5e5; border-radius: 6px; font-size: 14px;">
                                            @forelse ($data['topGroups'] as $group)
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
                                            @forelse ($data['topProducts'] as $product)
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
                                            @forelse ($data['cashMovements'] as $cash)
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
                                            @if (count($data['cashMovements']) > 0)
                                                <tr style="background-color: #f5f5f5;">
                                                    <td colspan="2" style="padding: 10px 12px; font-weight: bold;">Total Kas Masuk</td>
                                                    <td align="right" style="padding: 10px 12px; font-weight: bold;">{{ $rp($data['totalCashIn']) }}</td>
                                                </tr>
                                                <tr style="background-color: #f5f5f5;">
                                                    <td colspan="2" style="padding: 10px 12px; font-weight: bold;">Total Kas Keluar</td>
                                                    <td align="right" style="padding: 10px 12px; font-weight: bold;">{{ $rp($data['totalCashOut']) }}</td>
                                                </tr>
                                            @endif
                                        </table>
                                    </td>
                                </tr>
