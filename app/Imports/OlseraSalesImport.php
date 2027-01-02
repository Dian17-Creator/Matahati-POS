<?php

namespace App\Imports;

use App\Models\MposCust;
use App\Models\MposCustType;
use App\Models\MposOutlet;
use App\Models\MposPayment;
use App\Models\MposSalesH;
use App\Models\MposSalesoffH;
use App\Models\MposUser;
use App\Services\LoyaltyPointService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class OlseraSalesImport implements ToCollection, WithHeadingRow
{
    protected int $outletId;
    protected ?int $importingUserId;
    protected bool $isDryRun;
    protected bool $replaceExisting;

    /** @var array<int, int> */
    protected array $businessIds = [];

    /** @var array<int, int> Outlet import beserta outlet lain dalam bisnis yang sama. */
    protected array $sharedOutletIds = [];

    public array $results = [
        'total_rows' => 0,
        'valid_rows' => 0,
        'valid_subtotal' => 0.0,
        'valid_net_amount' => 0.0,
        'duplicate_skipped' => 0,
        'duplicate_net_amount' => 0.0,
        'conflict_skipped' => 0,
        'conflict_net_amount' => 0.0,
        'invalid_rows' => 0,
        'invalid_net_amount' => 0.0,
        'saved_count' => 0,
        'updated_count' => 0, // Transaksi lama yang ditimpa data import baru
        'new_customer_count' => 0,
        'linked_order_count' => 0, // Transaksi lama yang baru ditautkan ke member
        'issues' => [], // ['row' => int, 'order_no' => string, 'type' => 'DUPLICATE'|'CONFLICT'|'INVALID', 'message' => string]
        'valid_records' => [], // Records ready for insertion
    ];

    public function __construct(int $outletId, ?int $importingUserId = null, bool $isDryRun = true, bool $replaceExisting = false)
    {
        $this->outletId = $outletId;
        $this->replaceExisting = $replaceExisting;

        // Pastikan importingUserId selalu valid terhadap foreign key fk_mpos_sales_h_user (mpos_user.nid)
        $validMposUser = null;
        if ($importingUserId) {
            $validMposUser = MposUser::where('nid', $importingUserId)->first()
                ?? MposUser::where('nid_user', $importingUserId)->first();
        }

        if (!$validMposUser) {
            $validMposUser = MposUser::where('nid_outlet', $outletId)->first()
                ?? MposUser::first();
        }

        $this->importingUserId = $validMposUser?->nid;
        $this->isDryRun = $isDryRun;

        $this->businessIds = MposOutlet::whereKey($outletId)
            ->whereNotNull('nid_business')
            ->pluck('nid_business')
            ->map(fn ($businessId): int => (int) $businessId)
            ->all();
        $this->sharedOutletIds = MposOutlet::idsSharingBusiness([$outletId]);
    }

    public function collection(Collection $rows): void
    {
        $isOfflineOutlet = MposOutlet::resolveTransactionTypeForOutlet($this->outletId) === MposOutlet::TRANSACTION_TYPE_OFFLINE;
        $headerModel = $isOfflineOutlet ? MposSalesoffH::class : MposSalesH::class;

        // Cache existing orders for this outlet and OLSERA source to avoid N+1 query
        $existingOrders = $headerModel::where('csource', 'OLSERA')
            ->where('nid_outlet', $this->outletId)
            ->get(['nid', 'cnotransaction', 'dtransaction', 'ngrandtotal', 'cstatus', 'nid_customer'])
            ->keyBy(function ($item) {
                return $this->normalizeWhitespace((string) $item->cnotransaction);
            });

        // Cache all payment methods for resolution
        $allPayments = MposPayment::all();

        // Set to track duplicates within the current uploaded file
        $seenInFile = [];

        foreach ($rows as $index => $row) {
            $rowNum = $index + 2; // +1 zero-index, +1 header row

            // Normalisasi key header ke lowercase & replace spasi dengan underscore
            $normalizedRow = [];
            foreach ($row as $k => $v) {
                $cleanKey = strtolower(trim(str_replace([' ', '-', '.'], '_', (string) $k)));
                $normalizedRow[$cleanKey] = $v;
            }

            // Abaikan baris kosong total
            if (empty(array_filter($normalizedRow, fn($v) => !is_null($v) && trim((string)$v) !== ''))) {
                continue;
            }

            $this->results['total_rows']++;

            // 1. Ekstraksi dan Validasi Order No
            $rawOrderNo = $this->extractField($normalizedRow, ['order_no', 'orderno', 'no_pesanan', 'order_number']);
            $orderNo = $this->normalizeWhitespace((string) $rawOrderNo);

            if (empty($orderNo)) {
                $this->results['invalid_rows']++;
                $this->results['issues'][] = [
                    'row' => $rowNum,
                    'order_no' => '-',
                    'type' => 'INVALID',
                    'message' => 'Nomor pesanan (order no) kosong setelah normalisasi.',
                ];
                continue;
            }

            // 2. Ekstraksi dan Validasi Tanggal & Waktu
            $rawDate = $this->extractField($normalizedRow, ['order_date', 'orderdate', 'tanggal']);
            $rawTime = $this->extractField($normalizedRow, ['order_time', 'ordertime', 'jam', 'waktu']);

            $dtransaction = $this->parseDateTime($rawDate, $rawTime);
            if (!$dtransaction) {
                $this->results['invalid_rows']++;
                $this->results['issues'][] = [
                    'row' => $rowNum,
                    'order_no' => $orderNo,
                    'type' => 'INVALID',
                    'message' => "Format tanggal/waktu tidak valid (order_date: '{$rawDate}', order_time: '{$rawTime}'). Komponen waktu wajib tersedia.",
                ];
                continue;
            }

            // 3. Ekstraksi dan Validasi Total Qty (nitem)
            $rawQty = $this->extractField($normalizedRow, ['total_qty', 'totalqty', 'qty', 'item', 'total_item']);
            $nitem = $this->parseStrictPositiveInteger($rawQty);

            if ($nitem === null) {
                $this->results['invalid_rows']++;
                $this->results['issues'][] = [
                    'row' => $rowNum,
                    'order_no' => $orderNo,
                    'type' => 'INVALID',
                    'message' => "Kolom total qty kosong, non-numerik, atau <= 0 (nilai: '{$rawQty}'). Baris dilewati.",
                ];
                continue;
            }

            // 4. Ekstraksi dan Validasi Status Pembayaran (paid)
            $rawPaid = $this->extractField($normalizedRow, ['paid', 'status_pembayaran', 'status']);
            $cleanPaid = is_string($rawPaid) ? trim($rawPaid) : (string)$rawPaid;

            // Berdasarkan sampel 28 baris yang bernilai 1: dipetakan ke PAID
            if ($cleanPaid === '1' || strtolower($cleanPaid) === 'paid') {
                $cstatus = MposSalesH::STATUS_PAID;
            } else {
                // Nilai selain 1 tidak ditebak, dilaporkan sebagai data bermasalah
                $this->results['invalid_rows']++;
                $this->results['issues'][] = [
                    'row' => $rowNum,
                    'order_no' => $orderNo,
                    'type' => 'INVALID',
                    'message' => "Status pembayaran 'paid = {$cleanPaid}' belum dikenali (sampel saat ini hanya mendukung paid = 1 / PAID).",
                ];
                continue;
            }

            // 5. Ekstraksi Nominal Keuangan
            $nsubtotal = $this->parseDecimal($this->extractField($normalizedRow, ['subtotal', 'total_penjualan']), 0.0);
            $ngrandtotal = $this->parseDecimal($this->extractField($normalizedRow, ['net_amount', 'netamount', 'penjualan_nett']), 0.0);
            $ndiscount = $this->parseDecimal($this->extractField($normalizedRow, ['discount', 'diskon']), 0.0);
            $ntax = $this->parseDecimal($this->extractField($normalizedRow, ['tax_included', 'taxincluded', 'tax', 'pajak']), 0.0);
            $nrounding = $this->parseDecimal($this->extractField($normalizedRow, ['rounding', 'pembulatan']), 0.0);

            // Modal & Laba (nullable, jika tidak ada/kosong/strip disimpan null)
            $ntotalCost = $this->parseNullableDecimal($this->extractField($normalizedRow, ['product_cost', 'productcost', 'modal']));
            $ntotalProfit = $this->parseNullableDecimal($this->extractField($normalizedRow, ['nett_profit', 'nettprofit', 'laba']));

            // Kolom total amount sebagai instrumen pembanding audit (Benchmark)
            $rawTotalAmount = $this->extractField($normalizedRow, ['total_amount', 'totalamount']);
            $totalAmountBenchmark = $rawTotalAmount !== null ? $this->parseDecimal($rawTotalAmount, $ngrandtotal) : null;

            // Karena paid = 1 (PAID), npaid = net amount
            $npaid = $ngrandtotal;
            $nchange = 0.0;

            // 6. Metadata Pelanggan dan Kasir
            $customerRow = [
                'id' => trim((string) $this->extractField($normalizedRow, ['customer_id', 'customerid', 'id_customer', 'membership_no', 'cmembership_no'])),
                'name' => trim((string) $this->extractField($normalizedRow, ['customer_name', 'customername', 'pelanggan', 'customer'])),
                'phone' => trim((string) $this->extractField($normalizedRow, ['customer_phone', 'customerphone', 'phone', 'telepon', 'no_hp'])),
                'email' => trim((string) $this->extractField($normalizedRow, ['customer_email', 'customeremail', 'email_pelanggan'])),
                'type' => trim((string) $this->extractField($normalizedRow, ['customer_type', 'customertype', 'tipe_pelanggan'])),
            ];

            $servedBy = trim((string) $this->extractField($normalizedRow, ['served_by', 'servedby', 'kasir', 'sales_name', 'salesname']));
            $salesEmail = trim((string) $this->extractField($normalizedRow, ['sales_email', 'salesemail', 'email_kasir']));
            $rowCashierUserId = $this->resolveCashierNid($servedBy, $salesEmail);

            $rawNotes = $this->extractField($normalizedRow, ['notes', 'catatan', 'keterangan']);
            $cnote = !empty($rawNotes) ? trim((string)$rawNotes) : null;

            $rawPaymentMode = trim((string) $this->extractField($normalizedRow, [
                'payment_mode', 'paymentmode', 'metode_pembayaran', 'cara_bayar', 'payment_method', 'paymentmethod', 'payment_type', 'paymenttype'
            ]));
            $nidPayment = $this->resolvePaymentNid($rawPaymentMode, $allPayments);

            // Dual payment: metode 1 sebesar ndp_amount, metode 2 adalah sisanya
            $nidPaymentDual = null;
            $ndpAmount = 0.0;
            $secondPaymentMode = trim((string) $this->extractField($normalizedRow, ['payment_mode_2', 'payment_mode_#2']));
            $secondAmount = $this->parseDecimal($this->extractField($normalizedRow, ['payment_amount_2', 'payment_amount_#2']));

            if ($secondPaymentMode !== '' && $secondAmount > 0) {
                $firstAmount = $this->parseDecimal($this->extractField($normalizedRow, ['payment_amount']));
                $nidSecondPayment = $this->resolvePaymentNid($secondPaymentMode, $allPayments);
                $paidTotal = $totalAmountBenchmark ?? ($firstAmount + $secondAmount);

                if (! $nidPayment || ! $nidSecondPayment || $firstAmount <= 0 || abs($firstAmount + $secondAmount - $paidTotal) >= 1) {
                    $this->results['invalid_rows']++;
                    $this->results['invalid_net_amount'] += $ngrandtotal;
                    $this->results['issues'][] = [
                        'row' => $rowNum,
                        'order_no' => $orderNo,
                        'type' => 'INVALID',
                        'message' => "Dual payment tidak bisa dipisah ({$rawPaymentMode}: {$firstAmount}, {$secondPaymentMode}: {$secondAmount}, total: {$paidTotal}). Periksa nama metode pembayaran dan nominalnya.",
                    ];
                    continue;
                }

                // Nominal yang benar-benar dibayar ('total amount' sudah dipotong diskon), agar porsi tiap metode tepat
                $ngrandtotal = $paidTotal;
                $npaid = $paidTotal;

                if ($nidSecondPayment !== $nidPayment) {
                    $nidPaymentDual = $nidSecondPayment;
                    $ndpAmount = $firstAmount;
                }
            }

            // 7. Deteksi Duplikasi Internal File (File-Level Duplicate)
            if (isset($seenInFile[$orderNo])) {
                $this->results['duplicate_skipped']++;
                $this->results['duplicate_net_amount'] += $ngrandtotal;
                $this->results['issues'][] = [
                    'row' => $rowNum,
                    'order_no' => $orderNo,
                    'type' => 'DUPLICATE',
                    'message' => "Nomor pesanan duplikat dengan baris sebelumnya pada file yang sama.",
                ];
                continue;
            }
            $seenInFile[$orderNo] = true;

            // 8. Deteksi Duplikasi & Konflik Terhadap Database
            $existing = $existingOrders->get($orderNo);

            // Transaksi yang sudah void/refund/batal di POS tidak boleh ditimpa menjadi PAID lagi
            $isReplacing = $existing !== null && $this->replaceExisting
                && in_array($existing->cstatus, [MposSalesH::STATUS_PAID, MposSalesH::STATUS_COMPLETED], true)
                && ! $headerModel::where('nid_parent_transaction', $existing->nid)->exists();

            if ($existing !== null && ! $isReplacing) {
                $existingDate = $existing->dtransaction ? Carbon::parse($existing->dtransaction)->format('Y-m-d') : null;
                $isSameDate = ($existingDate === $dtransaction->format('Y-m-d'));
                $isSameGrandtotal = (abs((float)$existing->ngrandtotal - (float)$ngrandtotal) < 0.01);
                $isSameStatus = ($existing->cstatus === $cstatus);

                // Transaksi lama yang belum punya member tetap ditautkan, nominalnya tidak diubah
                if ($isSameDate && $isSameStatus && empty($existing->nid_customer)) {
                    $this->linkCustomer($headerModel, (int) $existing->nid, $customerRow, $dtransaction);
                }

                if ($isSameDate && $isSameGrandtotal && $isSameStatus) {
                    // Data Identik: Dilewati secara aman
                    $this->results['duplicate_skipped']++;
                    $this->results['duplicate_net_amount'] += $ngrandtotal;
                    $this->results['issues'][] = [
                        'row' => $rowNum,
                        'order_no' => $orderNo,
                        'type' => 'DUPLICATE',
                        'message' => "Data transaksi identik sudah ada di database (dilewati).",
                    ];
                } else {
                    // Data Konflik: Nomor sama tapi nominal/tanggal/status berbeda
                    $this->results['conflict_skipped']++;
                    $this->results['conflict_net_amount'] += $ngrandtotal;
                    $dbTotalFormatted = number_format((float)$existing->ngrandtotal, 0, ',', '.');
                    $excelTotalFormatted = number_format($ngrandtotal, 0, ',', '.');
                    $this->results['issues'][] = [
                        'row' => $rowNum,
                        'order_no' => $orderNo,
                        'type' => 'CONFLICT',
                        'message' => "Nomor pesanan sudah ada dengan data berbeda (DB: Rp {$dbTotalFormatted} vs Excel: Rp {$excelTotalFormatted}). Data lama tidak diubah.",
                    ];
                }
                continue;
            }

            // 9. Baris Valid Lolos Validasi
            $customer = $this->resolveCustomer($customerRow, $dtransaction);
            $nidCustomer = $customer?->nid;
            $cnameCustomer = $customerRow['name'] !== '' ? $customerRow['name'] : $customer?->cname;

            $this->results['valid_rows']++;
            $this->results['valid_subtotal'] += $nsubtotal;
            $this->results['valid_net_amount'] += $ngrandtotal;

            $recordData = [
                'cnotransaction' => $orderNo,
                'dtransaction' => $dtransaction->format('Y-m-d H:i:s'),
                'nid_outlet' => $this->outletId,
                'nid_user' => $rowCashierUserId,
                'nid_customer' => $nidCustomer,
                'cname_customer' => $cnameCustomer,
                'nid_shift' => null, // Wajib NULL untuk transaksi historis
                'nid_payment' => $nidPayment,
                'nid_payment_dual' => $nidPaymentDual,
                'ndp_amount' => $ndpAmount,
                'nid_voucher' => null,
                'nqueue' => null,
                'cordertype' => MposSalesH::ORDER_TYPE_TAKE_AWAY, // Tipe pesanan import Olsera: TAKE_AWAY
                'nvisitor' => 1,
                'ctable' => null,
                'nsubtotal' => $nsubtotal,
                'ndiscount' => $ndiscount,
                'ntax' => $ntax,
                'nservice_charge' => 0.0,
                'nrounding' => $nrounding,
                'ngrandtotal' => $ngrandtotal,
                'npaid' => $npaid,
                'nchange' => $nchange,
                'nitem' => $nitem,
                'cnote' => $cnote,
                'cstatus' => $cstatus,
                'csource' => 'OLSERA',
                'ntotal_cost' => $ntotalCost,
                'ntotal_profit' => $ntotalProfit,
                'dcreated' => now()->format('Y-m-d H:i:s'),
            ];

            if ($this->isDryRun) {
                // Di mode preview, simpan representasi data untuk konfirmasi
                $this->results['valid_records'][] = $recordData;
            } else {
                // Di mode konfirmasi/eksekusi, lakukan insert ke tabel transaksi sesuai tipe outlet (mpos_sls_h / mpos_sales_h)
                if ($isReplacing) {
                    $header = $this->replaceHeader($headerModel, (int) $existing->nid, $recordData, $servedBy.$salesEmail !== '');
                    $this->results['updated_count']++;
                } else {
                    $header = $headerModel::create($recordData);
                    $this->results['saved_count']++;
                }

                app(LoyaltyPointService::class)->syncTransactionSafely($header);
            }
        }
    }

    /**
     * Timpa header transaksi lama dengan data import. Detail item tetap, dan nilai lama dipertahankan
     * bila file tidak membawa penggantinya (member, kasir, metode bayar, catatan, modal, laba).
     *
     * @param  class-string<MposSalesH|MposSalesoffH>  $headerModel
     * @param  array<string, mixed>  $recordData
     */
    protected function replaceHeader(string $headerModel, int $headerNid, array $recordData, bool $hasCashier): MposSalesH|MposSalesoffH
    {
        unset($recordData['dcreated'], $recordData['cordertype'], $recordData['nid_shift'], $recordData['nid_voucher'], $recordData['nqueue'], $recordData['ctable'], $recordData['nvisitor']);

        if (! $hasCashier) {
            unset($recordData['nid_user']);
        }

        if ($recordData['nid_customer'] === null) {
            unset($recordData['nid_customer'], $recordData['cname_customer']);
        }

        foreach (['nid_payment', 'cnote', 'ntotal_cost', 'ntotal_profit'] as $column) {
            if ($recordData[$column] === null) {
                unset($recordData[$column]);
            }
        }

        $header = $headerModel::findOrFail($headerNid);
        $header->update($recordData);

        return $header;
    }

    /**
     * Tautkan member ke transaksi lama, lalu hitung poinnya bila detail produknya sudah ada.
     *
     * @param  class-string<MposSalesH|MposSalesoffH>  $headerModel
     * @param  array{id: string, name: string, phone: string, email: string, type: string}  $customerRow
     */
    protected function linkCustomer(string $headerModel, int $headerNid, array $customerRow, Carbon $dtransaction): void
    {
        $customer = $this->resolveCustomer($customerRow, $dtransaction);

        if (! $customer || $this->isDryRun) {
            return;
        }

        $header = $headerModel::findOrFail($headerNid);
        $header->nid_customer = $customer->nid;
        $header->cname_customer = $customerRow['name'] !== '' ? $customerRow['name'] : $customer->cname;
        $header->save();
        $this->results['linked_order_count']++;

        app(LoyaltyPointService::class)->syncTransactionSafely($header);
    }

    /**
     * Normalisasi spasi: trim dan reduksi multiple whitespace menjadi satu spasi.
     */
    protected function normalizeWhitespace(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', $value));
    }

    /**
     * Mengambil field berdasarkan daftar alias key case-insensitive.
     */
    protected function extractField(array $row, array $aliases): mixed
    {
        foreach ($aliases as $alias) {
            if (array_key_exists($alias, $row) && $row[$alias] !== null && trim((string)$row[$alias]) !== '') {
                return $row[$alias];
            }
        }
        return null;
    }

    /**
     * Parse tanggal dari order_date dan jam dari order_time.
     * Mengabaikan komponen 00:00:00 bawaan order_date.
     */
    protected function parseDateTime(mixed $rawDate, mixed $rawTime): ?Carbon
    {
        if (empty($rawDate) || empty($rawTime)) {
            return null;
        }

        try {
            // 1. Ekstraksi Tanggal (Y-m-d)
            if (is_numeric($rawDate)) {
                $dateObj = ExcelDate::excelToDateTimeObject($rawDate);
                $datePart = $dateObj->format('Y-m-d');
            } else {
                $parsedDate = Carbon::parse(trim((string)$rawDate));
                $datePart = $parsedDate->format('Y-m-d');
            }

            // 2. Ekstraksi Jam (H:i:s)
            if (is_numeric($rawTime)) {
                $timeObj = ExcelDate::excelToDateTimeObject($rawTime);
                $timePart = $timeObj->format('H:i:s');
            } else {
                $parsedTime = Carbon::parse(trim((string)$rawTime));
                $timePart = $parsedTime->format('H:i:s');
            }

            return Carbon::createFromFormat('Y-m-d H:i:s', "{$datePart} {$timePart}");
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Parse integer strictly positive (> 0).
     */
    protected function parseStrictPositiveInteger(mixed $value): ?int
    {
        if ($value === null || trim((string)$value) === '') {
            return null;
        }

        $clean = preg_replace('/[^0-9]/', '', (string)$value);
        if ($clean === '' || !is_numeric($clean)) {
            return null;
        }

        $int = (int) $clean;
        return $int > 0 ? $int : null;
    }

    /**
     * Parse decimal aman sanitasi simbol mata uang, koma, spasi.
     */
    protected function parseDecimal(mixed $value, float $default = 0.0): float
    {
        if ($value === null || trim((string)$value) === '') {
            return $default;
        }

        $clean = preg_replace('/[^0-9.\-]/', '', (string)$value);
        return is_numeric($clean) ? (float)$clean : $default;
    }

    /**
     * Parse nullable decimal. Mengembalikan null jika kosong atau strip '-'.
     */
    protected function parseNullableDecimal(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $str = trim((string)$value);
        if ($str === '' || $str === '-' || strtolower($str) === 'null') {
            return null;
        }

        $clean = preg_replace('/[^0-9.\-]/', '', $str);
        return is_numeric($clean) ? (float)$clean : null;
    }

    /**
     * Resolusi kasir berdasarkan nama 'served by' atau email 'sales email'.
     * Mencocokkan ke pengguna POS (mpos_user) dan master pengguna (muser).
     */
    protected function resolveCashierNid(?string $servedBy, ?string $salesEmail = null): int
    {
        $cleanServedBy = !empty($servedBy) ? strtolower(trim($servedBy)) : null;
        $cleanEmail = !empty($salesEmail) ? strtolower(trim($salesEmail)) : null;

        if (!$cleanServedBy && !$cleanEmail) {
            return $this->importingUserId;
        }

        // 1. Cek kecocokan di mpos_user (Pengguna POS) untuk outlet ini
        $outletPosUsers = MposUser::with('user')
            ->where('nid_outlet', $this->outletId)
            ->get();

        foreach ($outletPosUsers as $posUser) {
            $u = $posUser->user;
            if (!$u) continue;

            $uName = strtolower(trim($u->cname ?? ''));
            $uFull = strtolower(trim($u->cfullname ?? ''));
            $uEmail = strtolower(trim($u->cemail ?? ''));

            if ($cleanServedBy && ($uName === $cleanServedBy || $uFull === $cleanServedBy)) {
                return $posUser->nid;
            }
            if ($cleanEmail && ($uEmail === $cleanEmail || str_contains($cleanEmail, $uEmail) || str_contains($uEmail, $cleanEmail))) {
                return $posUser->nid;
            }
        }

        // 2. Cek kecocokan di mpos_user lintas outlet
        $allPosUsers = MposUser::with('user')->get();
        foreach ($allPosUsers as $posUser) {
            $u = $posUser->user;
            if (!$u) continue;

            $uName = strtolower(trim($u->cname ?? ''));
            $uFull = strtolower(trim($u->cfullname ?? ''));
            $uEmail = strtolower(trim($u->cemail ?? ''));

            if (($cleanServedBy && ($uName === $cleanServedBy || $uFull === $cleanServedBy)) ||
                ($cleanEmail && $uEmail && ($uEmail === $cleanEmail || str_contains($cleanEmail, $uEmail) || str_contains($uEmail, $cleanEmail)))) {
                
                // Pastikan user ini juga terdaftar di mpos_user untuk outlet yang sedang diimpor
                if (!$this->isDryRun) {
                    $outletUser = MposUser::firstOrCreate([
                        'nid_user' => $posUser->nid_user,
                        'nid_outlet' => $this->outletId,
                    ], [
                        'fcashier' => 1,
                    ]);
                    return $outletUser->nid;
                }
                return $posUser->nid;
            }
        }

        // 3. Cek kecocokan di tabel master muser
        $allMusers = DB::table('muser')->get(['nid', 'cname', 'cfullname', 'cemail']);
        $matchedMuser = null;

        // 3a. Exact match
        foreach ($allMusers as $u) {
            $uName = strtolower(trim($u->cname ?? ''));
            $uFull = strtolower(trim($u->cfullname ?? ''));
            $uEmail = strtolower(trim($u->cemail ?? ''));

            if ($cleanServedBy && ($uName === $cleanServedBy || $uFull === $cleanServedBy)) {
                $matchedMuser = $u;
                break;
            }
            if ($cleanEmail && $uEmail && ($uEmail === $cleanEmail || str_contains($cleanEmail, $uEmail) || str_contains($uEmail, $cleanEmail))) {
                $matchedMuser = $u;
                break;
            }
        }

        // 3b. Substring / contains match
        if (!$matchedMuser && $cleanServedBy) {
            foreach ($allMusers as $u) {
                $uName = strtolower(trim($u->cname ?? ''));
                $uFull = strtolower(trim($u->cfullname ?? ''));

                if ($uName !== '' && (str_contains($cleanServedBy, $uName) || str_contains($uName, $cleanServedBy))) {
                    $matchedMuser = $u;
                    break;
                }
                if ($uFull !== '' && (str_contains($cleanServedBy, $uFull) || str_contains($uFull, $cleanServedBy))) {
                    $matchedMuser = $u;
                    break;
                }
            }
        }

        // 3c. Fuzzy similarity match (>= 75%)
        if (!$matchedMuser && $cleanServedBy) {
            $bestPercent = 0;
            foreach ($allMusers as $u) {
                $uName = strtolower(trim($u->cname ?? ''));
                if ($uName !== '') {
                    similar_text($cleanServedBy, $uName, $percent);
                    if ($percent > $bestPercent && $percent >= 75) {
                        $bestPercent = $percent;
                        $matchedMuser = $u;
                    }
                }
            }
        }

        if ($matchedMuser) {
            if (!$this->isDryRun) {
                $posUser = MposUser::firstOrCreate([
                    'nid_user' => $matchedMuser->nid,
                    'nid_outlet' => $this->outletId,
                ], [
                    'fcashier' => 1,
                ]);
                return $posUser->nid;
            }
            // Di mode dry-run, jika sudah ada di DB ambil nid-nya, jika belum gunakan importingUserId
            $existing = MposUser::where('nid_user', $matchedMuser->nid)->where('nid_outlet', $this->outletId)->first();
            return $existing ? $existing->nid : $this->importingUserId;
        }

        // Fallback: gunakan akun yang mengimpor
        return $this->importingUserId;
    }

    /**
     * Cari member di outlet sebisnis: 'customer id' (cmembership_no), lalu nomor HP.
     * Baris tanpa nomor HP dicocokkan lewat nama. Member yang belum ada dibuat baru.
     *
     * @param  array{id: string, name: string, phone: string, email: string, type: string}  $data
     */
    protected function resolveCustomer(array $data, Carbon $dtransaction): ?MposCust
    {
        $customer = $this->findCustomer($data);

        if ($customer || $data['name'] === '' || $this->isDryRun) {
            return $customer;
        }

        $customer = MposCust::create([
            'cname' => $data['name'],
            'cphone' => $data['phone'] !== '' ? $data['phone'] : null,
            'cemail' => $data['email'] !== '' ? $data['email'] : null,
            'cmembership_no' => $data['id'] !== '' ? $data['id'] : null,
            'nid_type' => $this->resolveCustomerTypeNid($data['type']),
            'nid_outlet' => $this->outletId,
            'factive' => 1,
            'dlast_transaction' => $dtransaction->format('Y-m-d H:i:s'),
        ]);
        $customer->businesses()->syncWithoutDetaching($this->businessIds);
        $this->results['new_customer_count']++;

        return $customer;
    }

    /**
     * @param  array{id: string, name: string, phone: string, email: string, type: string}  $data
     */
    protected function findCustomer(array $data): ?MposCust
    {
        if ($data['id'] !== '') {
            $customer = MposCust::where('cmembership_no', $data['id'])
                ->visibleInOutlets($this->sharedOutletIds)
                ->orderBy('nid')
                ->first();

            if ($customer) {
                return $customer;
            }
        }

        if (MposCust::normalizePhone($data['phone']) !== null) {
            return MposCust::findByPhoneInOutlets($data['phone'], $this->sharedOutletIds);
        }

        if ($data['name'] === '') {
            return null;
        }

        return MposCust::where('cname', $data['name'])
            ->whereNull('cphone')
            ->visibleInOutlets($this->sharedOutletIds)
            ->orderBy('nid')
            ->first();
    }

    /**
     * Tipe pelanggan dari Excel bila sudah ada di outlet, selain itu 'Member'.
     */
    protected function resolveCustomerTypeNid(string $typeName): int
    {
        $types = MposCustType::where('nid_outlet', $this->outletId)->get()
            ->keyBy(fn (MposCustType $type): string => strtolower(trim((string) $type->cname)));

        $matched = $types->get(strtolower($typeName)) ?? $types->get('member');

        return (int) ($matched ?? MposCustType::create([
            'cname' => 'Member',
            'nid_outlet' => $this->outletId,
        ]))->nid;
    }

    /**
     * Resolusi metode pembayaran (mpos_payment.nid) berdasarkan payment mode dari Olsera.
     */
    protected function resolvePaymentNid(?string $paymentMode, Collection $allPayments): ?int
    {
        if (empty($paymentMode)) {
            return null;
        }

        $clean = strtolower(trim($paymentMode));

        // 1. Exact case-insensitive match
        $matched = $allPayments->first(function ($p) use ($clean) {
            return strtolower(trim($p->cname)) === $clean;
        });

        if ($matched) {
            return $matched->nid;
        }

        // 2. Common aliases / normalized mapping:
        // Cash / Tunai
        if (in_array($clean, ['cash', 'tunai', 'uang tunai', 'cash money'])) {
            $matched = $allPayments->first(function ($p) {
                $pName = strtolower(trim($p->cname));
                return $pName === 'cash' || $pName === 'tunai';
            });
            if ($matched) return $matched->nid;
        }

        // QRIS / e-wallet
        if (str_contains($clean, 'qris') || in_array($clean, ['gopay', 'shopeepay', 'ovo', 'dana'])) {
            $matched = $allPayments->first(function ($p) {
                return str_contains(strtolower(trim($p->cname)), 'qris');
            });
            if ($matched) return $matched->nid;
        }

        // Debit / BCA / Transfer / EDC
        if (str_contains($clean, 'debit') || str_contains($clean, 'bca') || str_contains($clean, 'transfer') || str_contains($clean, 'edc') || str_contains($clean, 'mandiri') || str_contains($clean, 'bri')) {
            $matched = $allPayments->first(function ($p) use ($clean) {
                $pName = strtolower(trim($p->cname));
                return str_contains($pName, 'debit') || str_contains($pName, 'bca') || str_contains($pName, 'transfer');
            });
            if ($matched) return $matched->nid;
        }

        // 3. Partial substring matching fallback
        $matched = $allPayments->first(function ($p) use ($clean) {
            $pName = strtolower(trim($p->cname));
            return str_contains($clean, $pName) || str_contains($pName, $clean);
        });

        return $matched?->nid;
    }
}
