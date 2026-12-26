<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Models\MposActivityLog;
use App\Models\MposIngredients;
use App\Models\MposOutlet;
use App\Models\MposProduct;
use App\Models\MposPurchaseD;
use App\Models\MposPurchaseH;
use App\Models\MposStockMutation;
use App\Models\MposSupplier;
use App\Services\ActivityLogService;
use App\Services\ProductCostService;
use App\Traits\ResolvesOutletScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PurchaseController extends Controller
{
    use ResolvesOutletScope;

    public function index(Request $request)
    {
        $rawTab = strtolower((string) $request->input('tab', $request->input('status', 'pending')));
        if ($rawTab === 'retur') {
            $rawTab = 'return';
        }
        $statusTab = in_array($rawTab, ['pending', 'received', 'return', 'cancelled'], true)
            ? $rawTab
            : 'pending';

        $statusFilter = strtoupper((string) $request->input('status_filter', ''));
        $allowedStatusFilters = $statusTab === 'return'
            ? ['', 'PENDING', 'POSTED', 'CANCELLED']
            : ['', 'PENDING', 'RECEIVED'];
        if (!in_array($statusFilter, $allowedStatusFilters, true)) {
            $statusFilter = '';
        }

        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $supplierId = $request->input('supplier_id');
        $outletId = $this->resolveOutletIdFromRequest($request, 'outlet_id');
        $paymentStatus = strtoupper((string) $request->input('payment_status', ''));
        if (!in_array($paymentStatus, ['', 'UNPAID', 'PAID'], true)) {
            $paymentStatus = '';
        }
        $search = $request->input('search');

        $outlets = $this->getAvailableOutlets();
        $isOutletLocked = $this->isOutletLocked();
        $allowedOutletIds = $this->getUserAllowedOutletIds();
        $supplierQuery = MposSupplier::where('factive', 1)->with('outlet');
        if (!empty($outletId)) {
            $supplierQuery->where(function ($q) use ($outletId) {
                $q->where('nid_outlet', $outletId)
                  ->orWhereNull('nid_outlet');
            });
        } elseif (!$this->isSuperAdminUser()) {
            $supplierQuery->where(function ($q) use ($allowedOutletIds) {
                $q->whereIn('nid_outlet', $allowedOutletIds)
                  ->orWhereNull('nid_outlet');
            });
        }
        $suppliers = $supplierQuery->orderBy('cname')->get();

        // Base query for counts (exclude RETURN documents)
        $baseQuery = MposPurchaseH::onlyPurchases();
        if (!empty($outletId)) {
            $baseQuery->where('nid_outlet', $outletId);
        } elseif (!$this->isSuperAdminUser()) {
            $baseQuery->whereIn('nid_outlet', $allowedOutletIds);
        }

        $countPending = (clone $baseQuery)
            ->where('cstatus', '!=', MposPurchaseH::STATUS_CANCELLED)
            ->where(function ($q) {
                $q->where('cstatus', MposPurchaseH::STATUS_PENDING)
                  ->orWhere('cpayment_status', '!=', MposPurchaseH::PAYMENT_PAID)
                  ->orWhereNull('cpayment_status');
            })
            ->count();
        $countReceived = (clone $baseQuery)
            ->where('cstatus', MposPurchaseH::STATUS_RECEIVED)
            ->where('cpayment_status', MposPurchaseH::PAYMENT_PAID)
            ->count();
        $countCancelled = (clone $baseQuery)->where('cstatus', MposPurchaseH::STATUS_CANCELLED)->count();
        $countAll = (clone $baseQuery)->count();

        // Filtered query for listing
        $query = MposPurchaseH::with(['supplier', 'outlet', 'user', 'purchaseRef'])
            ->withCount('details');

        if (!empty($outletId)) {
            $query->where('nid_outlet', $outletId);
        } elseif (!$this->isSuperAdminUser()) {
            $query->whereIn('nid_outlet', $allowedOutletIds);
        }

        // Apply Tab / Status Filter (Olsera flow: Butuh Diproses, Telah Diproses, Retur, Dibatalkan)
        if ($statusTab === 'return') {
            $query->onlyReturns();
            if ($statusFilter !== '') {
                $query->where('cstatus', $statusFilter);
            }
        } else {
            $query->onlyPurchases();
            if ($statusTab === 'pending') {
                $query->where('cstatus', '!=', MposPurchaseH::STATUS_CANCELLED)
                    ->where(function ($q) {
                        $q->where('cstatus', MposPurchaseH::STATUS_PENDING)
                          ->orWhere('cpayment_status', '!=', MposPurchaseH::PAYMENT_PAID)
                          ->orWhereNull('cpayment_status');
                    });
                if ($statusFilter !== '') {
                    $query->where('cstatus', $statusFilter);
                }
            } elseif ($statusTab === 'received') {
                $query->where('cstatus', MposPurchaseH::STATUS_RECEIVED)
                    ->where('cpayment_status', MposPurchaseH::PAYMENT_PAID);
            } elseif ($statusTab === 'cancelled') {
                $query->where('cstatus', MposPurchaseH::STATUS_CANCELLED);
            }
        }

        if (!empty($startDate)) {
            $query->where('dpurchase', '>=', Carbon::parse($startDate)->startOfDay());
        }
        if (!empty($endDate)) {
            $query->where('dpurchase', '<=', Carbon::parse($endDate)->endOfDay());
        }

        if (!empty($supplierId)) {
            $query->where('nid_supplier', $supplierId);
        }

        if (!empty($paymentStatus)) {
            $query->where('cpayment_status', $paymentStatus);
        }

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('cno_purchase', 'like', "%{$search}%")
                  ->orWhere('cno_purchase_ref', 'like', "%{$search}%")
                  ->orWhere('cno_reference', 'like', "%{$search}%")
                  ->orWhereHas('supplier', function ($sq) use ($search) {
                      $sq->where('cname', 'like', "%{$search}%");
                  });
            });
        }

        $purchases = $query->orderBy('dpurchase', 'desc')
            ->orderBy('nid', 'desc')
            ->paginate(10)
            ->withQueryString();

        // Return AJAX JSON response for real-time fetching without page reload
        if ($request->ajax() || $request->wantsJson() || $request->has('ajax')) {
            $tablePartial = $statusTab === 'return'
                ? 'purchases.partials.return_table'
                : 'purchases.partials.table';

            return response()->json([
                'success' => true,
                'html' => view($tablePartial, compact('purchases', 'statusTab'))->render(),
                'counts' => [
                    'pending' => $countPending,
                    'received' => $countReceived,
                    'cancelled' => $countCancelled,
                    'all' => $countAll,
                ],
            ]);
        }

        $productsQuery = MposProduct::where('cstatus', 'ACTIVE');
        if (!$this->isSuperAdminUser()) {
            $productsQuery->whereIn('nid_outlet', $allowedOutletIds);
        }
        $productColumns = ['nid', 'cname', 'nid_outlet', 'nprice', 'nprice_buy', 'nqty'];
        if (MposProduct::hasProductTypeColumn()) {
            $productColumns[] = 'cproduct_type';
        }
        if (MposProduct::hasSatuanColumn()) {
            $productColumns[] = 'csatuan';
        }
        $products = $productsQuery->orderBy('cname')->get($productColumns);

        $ingredientsQuery = MposIngredients::query();
        if (!$this->isSuperAdminUser()) {
            $ingredientsQuery->where(function ($iq) use ($allowedOutletIds) {
                $iq->whereIn('nid_outlet', $allowedOutletIds)
                   ->orWhereNull('nid_outlet');
            });
        }
        $ingredients = $ingredientsQuery->orderBy('cname')->get();

        return view('purchases.index', compact(
            'purchases',
            'statusTab',
            'statusFilter',
            'countPending',
            'countReceived',
            'countCancelled',
            'countAll',
            'suppliers',
            'outlets',
            'outletId',
            'supplierId',
            'startDate',
            'endDate',
            'paymentStatus',
            'search',
            'isOutletLocked',
            'products',
            'ingredients'
        ));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nid_supplier' => 'required|exists:mpos_supplier,nid',
            'dpurchase' => 'required|date',
            'nid_outlet' => 'required|exists:mpos_outlet,nid',
            'ddue_date' => 'nullable|date',
            'cno_reference' => 'nullable|string|max:100',
            'cnote' => 'nullable|string',
            'nshipping_cost' => 'nullable|numeric|min:0|max:999999999999',
            'items' => 'nullable|array',
            'items.*.citem_type' => 'nullable|string|in:PRODUCT,INGREDIENT,PRODUK,SETENGAH_JADI,BAHAN_BAKU',
            'items.*.item_id' => 'nullable|integer',
            'items.*.nid_product' => 'nullable|integer',
            'items.*.nid_ingredient' => 'nullable|integer',
            'items.*.nqty' => 'nullable|integer|min:1',
            'items.*.ncost' => 'nullable|numeric|min:0',
            'items.*.nsubtotal' => 'nullable|numeric|min:0',
        ], [
            'nid_supplier.required' => 'Pilih supplier terlebih dahulu.',
            'dpurchase.required' => 'Tanggal beli wajib diisi.',
            'nid_outlet.required' => 'Pilih outlet tujuan barang masuk.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error_modal', 'create_po');
        }

        DB::beginTransaction();
        try {
            $dpurchase = Carbon::parse($request->input('dpurchase'));
            $poNumber = MposPurchaseH::generatePurchaseNumber($dpurchase);

            $purchase = MposPurchaseH::create([
                'cno_purchase' => $poNumber,
                'dpurchase' => $dpurchase,
                'nid_supplier' => $request->input('nid_supplier'),
                'nid_outlet' => $request->input('nid_outlet'),
                'nid_user' => Auth::id() ?? 1,
                'cstatus' => MposPurchaseH::STATUS_PENDING,
                'cpayment_status' => MposPurchaseH::PAYMENT_UNPAID,
                'ddue_date' => $request->input('ddue_date') ? Carbon::parse($request->input('ddue_date')) : null,
                'cno_reference' => $request->input('cno_reference'),
                'ntotal_amount' => 0,
                'cnote' => $request->input('cnote'),
                'dcreated' => now(),
            ]);

            $totalAmount = 0;
            $itemsCount = 0;

            if ($request->has('items') && is_array($request->input('items'))) {
                foreach ($request->input('items') as $itemData) {
                    $rawType = strtoupper(trim((string) ($itemData['citem_type'] ?? MposPurchaseD::TYPE_PRODUK)));
                    if (in_array($rawType, [MposPurchaseD::TYPE_BAHAN_BAKU, MposPurchaseD::TYPE_INGREDIENT], true)) {
                        $itemType = MposPurchaseD::TYPE_BAHAN_BAKU;
                    } elseif ($rawType === MposPurchaseD::TYPE_SETENGAH_JADI) {
                        $itemType = MposPurchaseD::TYPE_SETENGAH_JADI;
                    } else {
                        $itemType = MposPurchaseD::TYPE_PRODUK;
                    }

                    $selectedId = $itemData['item_id']
                        ?? ($itemData['nid_product'] ?? ($itemData['nid_ingredient'] ?? null));

                    $qty = (int) ($itemData['nqty'] ?? 0);
                    $cost = (float) ($itemData['ncost'] ?? 0);

                    if (!empty($selectedId) && $qty > 0) {
                        if (isset($itemData['nsubtotal'])) {
                            $subtotal = round((float) $itemData['nsubtotal'], 2);
                            $cost = round($subtotal / $qty, 2);
                        } else {
                            $subtotal = $qty * $cost;
                        }

                        $selectedProduct = MposProduct::find($selectedId);
                        if ($selectedProduct) {
                            if (empty($itemData['citem_type'])) {
                                $prodType = strtoupper(trim((string) ($selectedProduct->cproduct_type ?? MposPurchaseD::TYPE_PRODUK)));
                                if (in_array($prodType, [MposPurchaseD::TYPE_BAHAN_BAKU, MposPurchaseD::TYPE_INGREDIENT], true)) {
                                    $itemType = MposPurchaseD::TYPE_BAHAN_BAKU;
                                } elseif ($prodType === MposPurchaseD::TYPE_SETENGAH_JADI) {
                                    $itemType = MposPurchaseD::TYPE_SETENGAH_JADI;
                                } else {
                                    $itemType = MposPurchaseD::TYPE_PRODUK;
                                }
                            }

                            MposPurchaseD::create([
                                'nid_purchase' => $purchase->nid,
                                'citem_type' => $itemType,
                                'nid_product' => (int) $selectedId,
                                'nid_ingredient' => null,
                                'nqty' => $qty,
                                'ncost' => $cost,
                                'nsubtotal' => $subtotal,
                            ]);
                        } elseif (MposIngredients::where('nid', $selectedId)->exists()) {
                            // Fallback jika masih ada data legacy dari mpos_ingredients
                            MposPurchaseD::create([
                                'nid_purchase' => $purchase->nid,
                                'citem_type' => MposPurchaseD::TYPE_BAHAN_BAKU,
                                'nid_product' => null,
                                'nid_ingredient' => (int) $selectedId,
                                'nqty' => $qty,
                                'ncost' => $cost,
                                'nsubtotal' => $subtotal,
                            ]);
                        } else {
                            DB::rollBack();
                            return redirect()->back()
                                ->with('error', 'Item yang dipilih tidak ditemukan.')
                                ->withInput()
                                ->with('error_modal', 'create_po');
                        }

                        $totalAmount += $subtotal;
                        $itemsCount++;
                    }
                }
            }

            $purchase->nshipping_cost = (float) $request->input('nshipping_cost', 0);
            $purchase->ntotal_amount = $totalAmount + (float) $purchase->nshipping_cost;
            $purchase->save();

            $this->logPurchaseActivity($purchase, MposActivityLog::ACTION_CREATE, 'dibuat sebagai pesanan');

            DB::commit();

            $msg = $itemsCount > 0
                ? "Pesanan Pembelian {$purchase->cno_purchase} berhasil dibuat dengan {$itemsCount} item."
                : "Pesanan Pembelian {$purchase->cno_purchase} berhasil dibuat.";

            return redirect()->route('purchases.show', $purchase->nid)->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Gagal membuat pesanan pembelian: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function importPdf(Request $request)
    {
        $request->validate([
            'nid_supplier' => 'required|exists:mpos_supplier,nid',
            'nid_outlet' => 'required|exists:mpos_outlet,nid',
            'pdf_file' => 'required|file|mimes:pdf|max:10240',
        ], [
            'nid_supplier.required' => 'Supplier wajib dipilih.',
            'nid_outlet.required' => 'Outlet tujuan wajib dipilih.',
            'pdf_file.required' => 'File PDF wajib diunggah.',
            'pdf_file.mimes' => 'Format file harus berupa PDF (.pdf).',
            'pdf_file.max' => 'Ukuran file PDF maksimal 10MB.',
        ]);

        try {
            $file = $request->file('pdf_file');
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($file->getPathname());
            $fullText = $pdf->getText();

            if (empty(trim($fullText))) {
                return redirect()->back()
                    ->with('error', 'Dokumen PDF tidak terbaca atau tidak memiliki teks yang dapat diekstrak.')
                    ->withInput();
            }

            // 1. Ekstrak No Pembelian Supplier / No Referensi
            $supplierPoRef = null;
            if (preg_match('#\b(PO\d{8,}[A-Za-z0-9_-]*)\b#i', $fullText, $mPo)) {
                $supplierPoRef = trim($mPo[1]);
            } elseif (preg_match('#(?:\bNo\.?\s*Pembelian|Purchase\s*Order\s*No\.?)\s*[:\s]+([A-Za-z0-9_-]+)#i', $fullText, $m)) {
                $cand = trim($m[1]);
                if (!in_array(strtolower($cand), ['penerima', 'tgl', 'tanggal', 'kepada', 'kode'])) {
                    $supplierPoRef = $cand;
                }
            }

            // 2. Ekstrak Tanggal Beli
            $dpurchase = now();
            if (preg_match('#(?:\bTgl\.?\s*Beli|Purchase\s*Date)\s*[:\s]+([0-9]{1,2}\s*[-/ ]\s*[A-Za-z0-9]{2,9}\s*[-/ ]\s*[0-9]{4})#i', $fullText, $m)) {
                $dpurchase = $this->parsePdfDate($m[1]);
            }

            // 3. Ekstrak Jatuh Tempo
            $dueDate = null;
            if (preg_match('#(?:\bJatuh\s*Tempo(?:\s*Pembayaran)?|Due\s*Date)\s*[:\s]*([0-9]{1,2}\s*[-/ ]\s*[A-Za-z0-9]{2,9}\s*[-/ ]\s*[0-9]{4})#i', $fullText, $m)) {
                $dueDate = $this->parsePdfDate($m[1]);
            }

            // 4. Ekstrak Item-item Pembelian
            $lines = preg_split('/\r\n|\r|\n/', $fullText);
            $parsedItems = [];

            // Pre-processing: sambung baris angka yang terpotong/wrapped ke baris baru (khususnya nominal di Olsera APK)
            $processedLines = [];
            for ($idx = 0; $idx < count($lines); $idx++) {
                $cur = trim(preg_replace('/\t+/', ' ', $lines[$idx]));
                if (empty($cur)) {
                    continue;
                }

                // Jika baris saat ini adalah angka murni desimal/ribuan dan baris sebelumnya menggantung setelah IDR/Rp
                if (preg_match('#^[0-9.,]+$#', $cur) && count($processedLines) > 0) {
                    $lastIdx = count($processedLines) - 1;
                    if (preg_match('#(?:IDR|Rp|\s)$#i', $processedLines[$lastIdx])) {
                        $processedLines[$lastIdx] .= ' ' . $cur;
                        continue;
                    }
                }

                $processedLines[] = $cur;
            }

            // Pola 1: Baris tabel lengkap dalam 1 baris
            // Format: [Nama Produk] [Qty][Unit] [IDR/Rp] [Harga] [Diskon opsional] [IDR/Rp] [Total]
            // Catatan: Menggunakan \s* antara nama, qty, dan unit agar fleksibel saat APK Olsera merapatkan karakter, misal ')20pack' atau '30Pack'
            $tableRowPattern = '#^(.+?)\s*(\d+(?:[.,]\d+)?)\s*([A-Za-z]+)\s+(?:IDR|Rp)?\s*([0-9.,]+)(?:\s+(?:[0-9.,]+%?|-))?\s+(?:IDR|Rp)?\s*([0-9.,]+)$#i';

            // Pola 2: Multi-line lookahead (nama produk di baris sebelumnya, angka di baris ini)
            $numbersOnlyPattern = '#^(\d+(?:[.,]\d+)?)\s*([A-Za-z]+)\s+(?:IDR|Rp)?\s*([0-9.,]+)(?:\s+(?:[0-9.,]+%?|-))?\s+(?:IDR|Rp)?\s*([0-9.,]+)$#i';

            // Pola 3: Fallback tanpa unit pengukuran
            $fallbackPattern = '#^(.+?)\s*(\d+(?:[.,]\d+)?)\s+(?:IDR|Rp)?\s*([0-9.,]+)\s+(?:IDR|Rp)?\s*([0-9.,]+)$#i';

            $ignoreKeywords = [
                'foto', 'nama', 'unit pengukuran', 'pengukuran', 'no. pembelian', 'kepada :',
                'iqos matahati', 'jl. ir soekarno', 'penerima :', 'total pembelian',
                'subtotal', 'jumlah terbayar', 'pembayaran yang belum lunas',
                'tanggal pembayaran', 'jatuh tempo pembayaran', 'kode supplier',
                'telpon:', 'telepon:', 'email:', 'diskon', 'total harga', 'pembelian'
            ];

            $cleanLines = [];
            foreach ($processedLines as $line) {
                $lowerLine = strtolower($line);
                $shouldSkip = false;
                foreach ($ignoreKeywords as $kw) {
                    if (str_starts_with($lowerLine, $kw) || $lowerLine === $kw) {
                        $shouldSkip = true;
                        break;
                    }
                }
                if ($shouldSkip) {
                    continue;
                }

                $cleanLines[] = $line;
            }

            for ($i = 0; $i < count($cleanLines); $i++) {
                $currentLine = $cleanLines[$i];

                $rawItemName = null;
                $qty = 0;
                $unit = 'PCS';
                $cost = 0.0;
                $subtotal = 0.0;

                if (preg_match($tableRowPattern, $currentLine, $matches)) {
                    $rawItemName = trim($matches[1]);
                    $qty = (int) $this->parseIndonesianNumber($matches[2]);
                    $unit = trim($matches[3]);
                    $cost = $this->parseIndonesianNumber($matches[4]);
                    $subtotal = isset($matches[5]) ? $this->parseIndonesianNumber($matches[5]) : ($qty * $cost);
                } elseif ($i > 0 && preg_match($numbersOnlyPattern, $currentLine, $matches)) {
                    $prevLine = $cleanLines[$i - 1];
                    if (!preg_match($numbersOnlyPattern, $prevLine) && !preg_match($tableRowPattern, $prevLine)) {
                        $rawItemName = trim($prevLine);
                        $qty = (int) $this->parseIndonesianNumber($matches[1]);
                        $unit = trim($matches[2]);
                        $cost = $this->parseIndonesianNumber($matches[3]);
                        $subtotal = isset($matches[4]) ? $this->parseIndonesianNumber($matches[4]) : ($qty * $cost);
                    }
                } elseif (preg_match($fallbackPattern, $currentLine, $matches)) {
                    $rawItemName = trim($matches[1]);
                    $qty = (int) $this->parseIndonesianNumber($matches[2]);
                    $cost = $this->parseIndonesianNumber($matches[3]);
                    $subtotal = isset($matches[4]) ? $this->parseIndonesianNumber($matches[4]) : ($qty * $cost);
                }

                if ($rawItemName && $qty > 0) {
                    $cleanName = trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $rawItemName));
                    $parsedItems[] = [
                        'raw_name' => $rawItemName,
                        'clean_name' => $cleanName,
                        'qty' => $qty,
                        'unit' => strtoupper($unit ?: 'PCS'),
                        'cost' => $cost,
                        'subtotal' => $subtotal > 0 ? $subtotal : ($qty * $cost),
                    ];
                }
            }

            if (empty($parsedItems)) {
                return redirect()->back()
                    ->with('error', 'Tidak ditemukan item produk pada dokumen PDF tersebut. Pastikan format tabel sesuai.')
                    ->withInput();
            }

            $outletId = $request->input('nid_outlet');

            DB::beginTransaction();

            $poNumber = MposPurchaseH::generatePurchaseNumber($dpurchase);
            $note = 'Hasil import otomatis dari dokumen PDF';
            if ($supplierPoRef) {
                $note .= " (No. Ref Supplier: {$supplierPoRef})";
            }

            $purchase = MposPurchaseH::create([
                'cno_purchase' => $poNumber,
                'dpurchase' => $dpurchase,
                'nid_supplier' => $request->input('nid_supplier'),
                'nid_outlet' => $outletId,
                'nid_user' => Auth::id() ?? 1,
                'cstatus' => MposPurchaseH::STATUS_PENDING,
                'cpayment_status' => MposPurchaseH::PAYMENT_UNPAID,
                'ddue_date' => $dueDate,
                'cno_reference' => $supplierPoRef,
                'ntotal_amount' => 0,
                'cnote' => $note,
                'dcreated' => now(),
            ]);

            $totalAmount = 0;
            $itemsCount = 0;

            foreach ($parsedItems as $item) {
                $cname = $item['clean_name'];
                $itemCost = (float) $item['cost'];
                $itemQty = (int) $item['qty'];
                $itemSubtotal = (float) $item['subtotal'];

                // 1. Prioritaskan EXACT MATCH di outlet tujuan
                $product = MposProduct::where('nid_outlet', $outletId)
                    ->where(function ($q) use ($item, $cname) {
                        $q->whereRaw('LOWER(TRIM(cname)) = ?', [strtolower(trim($cname))])
                          ->orWhereRaw('LOWER(TRIM(cname)) = ?', [strtolower(trim($item['raw_name']))]);
                    })
                    ->first();

                // 2. Jika tidak ada exact match, gunakan pencarian partial dengan memfilter agar tidak tertukar ke prefix KDR
                if (!$product) {
                    $partialQuery = MposProduct::where('nid_outlet', $outletId)
                        ->where(function ($q) use ($item, $cname) {
                            $q->whereRaw('LOWER(cname) LIKE ?', ['%' . strtolower($cname) . '%'])
                              ->orWhereRaw('LOWER(?) LIKE CONCAT("%", LOWER(cname), "%")', [strtolower($cname)]);
                        });

                    if (!str_contains(strtolower($cname), 'kdr')) {
                        $partialQuery->whereRaw('LOWER(cname) NOT LIKE ?', ['kdr%']);
                    }

                    $product = $partialQuery->first();
                }

                // 3. Jika tidak ditemukan di outlet ini, cari exact match di outlet lain untuk disalin
                if (!$product) {
                    $otherProductQuery = MposProduct::where(function ($q) use ($item, $cname) {
                        $q->whereRaw('LOWER(TRIM(cname)) = ?', [strtolower(trim($cname))])
                          ->orWhereRaw('LOWER(TRIM(cname)) = ?', [strtolower(trim($item['raw_name']))]);
                    });

                    if (!str_contains(strtolower($cname), 'kdr')) {
                        $otherProductQuery->whereRaw('LOWER(cname) NOT LIKE ?', ['kdr%']);
                    }

                    $otherProduct = $otherProductQuery->first();

                    if ($otherProduct) {
                        $productPayload = [
                            'cname' => $otherProduct->cname,
                            'nid_category' => $otherProduct->nid_category,
                            'nid_outlet' => $outletId,
                            'nprice' => $otherProduct->nprice,
                            'nprice_online' => $otherProduct->nprice_online,
                            'nprice_buy' => $itemCost,
                            'nqty' => 0,
                            'cphotos' => $otherProduct->cphotos,
                            'cstatus' => 'ACTIVE',
                            'fcombo' => 0,
                        ];
                        if (MposProduct::hasSatuanColumn()) {
                            $productPayload['csatuan'] = $otherProduct->csatuan ?: ($item['unit'] ?? 'PCS');
                        }
                        if (MposProduct::hasProductTypeColumn()) {
                            $productPayload['cproduct_type'] = $otherProduct->cproduct_type ?? MposPurchaseD::TYPE_PRODUK;
                        }
                        $product = MposProduct::create($productPayload);
                    }
                }

                // 4. Jika benar-benar belum ada di database, buat produk baru
                if (!$product) {
                    $firstCat = \App\Models\MposGrpProduct::where('nid_outlet', $outletId)->first()
                        ?? \App\Models\MposGrpProduct::first();

                    $productPayload = [
                        'cname' => $cname,
                        'nid_category' => $firstCat ? $firstCat->nid : 1,
                        'nid_outlet' => $outletId,
                        'nprice' => $itemCost,
                        'nprice_online' => $itemCost,
                        'nprice_buy' => $itemCost,
                        'nqty' => 0,
                        'cstatus' => 'ACTIVE',
                        'fcombo' => 0,
                    ];
                    if (MposProduct::hasSatuanColumn()) {
                        $productPayload['csatuan'] = $item['unit'] ?? 'PCS';
                    }
                    if (MposProduct::hasProductTypeColumn()) {
                        $productPayload['cproduct_type'] = MposPurchaseD::TYPE_PRODUK;
                    }
                    $product = MposProduct::create($productPayload);
                } else {
                }

                MposPurchaseD::create([
                    'nid_purchase' => $purchase->nid,
                    'citem_type' => $product->cproduct_type ?? MposPurchaseD::TYPE_PRODUK,
                    'nid_product' => $product->nid,
                    'nid_ingredient' => null,
                    'nqty' => $itemQty,
                    'ncost' => $itemCost,
                    'nsubtotal' => $itemSubtotal,
                ]);

                $totalAmount += $itemSubtotal;
                $itemsCount++;
            }

            $purchase->ntotal_amount = $totalAmount;
            $purchase->save();

            $this->logPurchaseActivity($purchase, MposActivityLog::ACTION_CREATE, 'dibuat dari import PDF');

            DB::commit();

            return redirect()->route('purchases.show', $purchase->nid)->with(
                'success',
                "Pesanan Pembelian {$purchase->cno_purchase} berhasil di-import dari PDF dengan {$itemsCount} item produk. Silakan verifikasi penerimaan barang dan status pembayaran."
            );
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Gagal meng-import PDF: ' . $e->getMessage())
                ->withInput();
        }
    }

    protected function parsePdfDate(?string $rawDate): Carbon
    {
        if (empty($rawDate)) {
            return now();
        }
        $rawDate = trim(preg_replace('/\s+/', ' ', $rawDate));
        try {
            return Carbon::parse($rawDate);
        } catch (\Exception $e) {
            $idMonths = [
                'Jan' => 'Jan', 'Feb' => 'Feb', 'Mar' => 'Mar', 'Apr' => 'Apr',
                'Mei' => 'May', 'Jun' => 'Jun', 'Jul' => 'Jul', 'Agu' => 'Aug',
                'Agt' => 'Aug', 'Sep' => 'Sep', 'Okt' => 'Oct', 'Nov' => 'Nov',
                'Des' => 'Dec'
            ];
            $engDate = str_ireplace(array_keys($idMonths), array_values($idMonths), $rawDate);
            try {
                return Carbon::parse($engDate);
            } catch (\Exception $e2) {
                return now();
            }
        }
    }

    protected function parseIndonesianNumber(string $str): float
    {
        $clean = trim($str);
        $clean = preg_replace('/^(?:IDR|Rp)\s*/i', '', $clean);
        $clean = trim($clean);

        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (str_contains($clean, '.')) {
            if (preg_match('/\.\d{3}(?:\.|$)/', $clean)) {
                $clean = str_replace('.', '', $clean);
            }
        } elseif (str_contains($clean, ',')) {
            if (preg_match('/,\d{3}(?:,|$)/', $clean)) {
                $clean = str_replace(',', '', $clean);
            } else {
                $clean = str_replace(',', '.', $clean);
            }
        }
        return (float) preg_replace('/[^0-9.]/', '', $clean);
    }

    public function show(string $id)
    {
        $purchase = MposPurchaseH::with([
            'supplier',
            'outlet',
            'user',
            'details.product.category',
            'details.ingredient',
        ])->findOrFail($id);

        if ($purchase->isReturn()) {
            return redirect()->route('purchases.returns.show', $purchase->nid);
        }

        // Kelompokkan produk per nama, utamakan record di outlet PO
        $productsQuery = MposProduct::where('cstatus', 'ACTIVE')->orderBy('cname');
        $productColumns = ['nid', 'cname', 'nid_outlet', 'nprice', 'nprice_buy', 'nqty'];
        if (MposProduct::hasProductTypeColumn()) {
            $productColumns[] = 'cproduct_type';
        }
        if (MposProduct::hasSatuanColumn()) {
            $productColumns[] = 'csatuan';
        }
        $products = $productsQuery->get($productColumns)
            ->groupBy(fn ($item) => strtoupper(trim((string) $item->cname)))
            ->map(function ($group) use ($purchase) {
                $matched = $group->firstWhere('nid_outlet', (int) $purchase->nid_outlet);
                if ($matched) {
                    return $matched;
                }
                $tmpl = clone $group->first();
                $tmpl->nqty = 0;
                return $tmpl;
            })
            ->sortBy('cname', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        // Kelompokkan bahan baku per nama, utamakan record di outlet PO
        $ingredients = MposIngredients::orderBy('cname')
            ->get()
            ->groupBy(fn ($item) => strtoupper(trim((string) $item->cname)))
            ->map(function ($group) use ($purchase) {
                $matched = $group->firstWhere('nid_outlet', (int) $purchase->nid_outlet);
                if ($matched) {
                    return $matched;
                }
                $tmpl = clone $group->first();
                $tmpl->nstock = 0;
                return $tmpl;
            })
            ->sortBy('cname', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $outletProducts = MposProduct::where('cstatus', 'ACTIVE')
            ->where('nid_outlet', (int) $purchase->nid_outlet)
            ->orderBy('cname')
            ->get($productColumns);

        $outletIngredients = MposIngredients::where('nid_outlet', (int) $purchase->nid_outlet)
            ->orderBy('cname')
            ->get();

        $suppliers = MposSupplier::where('factive', 1)
            ->where(function ($q) use ($purchase) {
                $q->where('nid_outlet', $purchase->nid_outlet)
                  ->orWhereNull('nid_outlet');
            })
            ->orderBy('cname')
            ->get();

        $editEligibility = $this->resolveReceivedEditEligibility($purchase);

        return view('purchases.show', compact('purchase', 'products', 'ingredients', 'outletProducts', 'outletIngredients', 'suppliers', 'editEligibility'));
    }

    /**
     * Tambah satu atau beberapa item ke PO. Hanya produk / bahan baku milik outlet PO yang diterima.
     */
    public function addItem(Request $request, string $id)
    {
        $purchase = MposPurchaseH::findOrFail($id);

        if ($purchase->isReturn()) {
            return redirect()->back()->with('error', 'Gunakan halaman rincian retur untuk menambah item retur.');
        }

        if ($purchase->cstatus !== MposPurchaseH::STATUS_PENDING) {
            return redirect()->back()->with('error', 'Item tidak dapat ditambah karena pesanan sudah diproses atau dibatalkan.');
        }

        $validator = Validator::make($request->all(), [
            'items' => 'required|array|min:1',
            'items.*.item_id' => ['required', 'string', 'regex:/^(product|ingredient):\d+$/'],
            'items.*.nqty' => 'required|integer|min:1',
            'items.*.ncost' => 'required|numeric|min:0',
        ], [
            'items.required' => 'Tambahkan minimal satu item.',
            'items.*.item_id.required' => 'Pilih item pada setiap baris.',
            'items.*.item_id.regex' => 'Item yang dipilih tidak valid.',
            'items.*.nqty.required' => 'Kuantitas wajib diisi.',
            'items.*.nqty.min' => 'Jumlah kuantitas minimal 1.',
            'items.*.ncost.required' => 'Harga beli wajib diisi.',
            'items.*.ncost.min' => 'Harga beli tidak boleh negatif.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $outletId = (int) $purchase->nid_outlet;
        $resolvedItems = [];

        foreach ($request->input('items') as $row) {
            [$kind, $itemId] = explode(':', (string) $row['item_id']);
            $itemId = (int) $itemId;

            if ($kind === 'product') {
                $product = MposProduct::where('nid', $itemId)
                    ->where('nid_outlet', $outletId)
                    ->where('cstatus', 'ACTIVE')
                    ->first();

                if (! $product) {
                    return redirect()->back()
                        ->with('error', 'Item yang dipilih tidak ditemukan di outlet pesanan ini.')
                        ->withInput();
                }

                $productType = strtoupper(trim((string) ($product->cproduct_type ?? '')));
                $itemType = match ($productType) {
                    MposPurchaseD::TYPE_SETENGAH_JADI => MposPurchaseD::TYPE_SETENGAH_JADI,
                    MposPurchaseD::TYPE_BAHAN_BAKU, MposPurchaseD::TYPE_INGREDIENT => MposPurchaseD::TYPE_BAHAN_BAKU,
                    default => MposPurchaseD::TYPE_PRODUK,
                };

                $resolvedItems[] = [
                    'citem_type' => $itemType,
                    'nid_product' => $itemId,
                    'nid_ingredient' => null,
                    'nqty' => (int) $row['nqty'],
                    'ncost' => (float) $row['ncost'],
                ];
            } else {
                $ingredientExists = MposIngredients::where('nid', $itemId)
                    ->where('nid_outlet', $outletId)
                    ->exists();

                if (! $ingredientExists) {
                    return redirect()->back()
                        ->with('error', 'Item yang dipilih tidak ditemukan di outlet pesanan ini.')
                        ->withInput();
                }

                $resolvedItems[] = [
                    'citem_type' => MposPurchaseD::TYPE_BAHAN_BAKU,
                    'nid_product' => null,
                    'nid_ingredient' => $itemId,
                    'nqty' => (int) $row['nqty'],
                    'ncost' => (float) $row['ncost'],
                ];
            }
        }

        DB::transaction(function () use ($purchase, $resolvedItems): void {
            foreach ($resolvedItems as $item) {
                $existingItem = MposPurchaseD::where('nid_purchase', $purchase->nid)
                    ->when(
                        $item['nid_product'] !== null,
                        fn ($query) => $query->where('nid_product', $item['nid_product']),
                        fn ($query) => $query->where('nid_ingredient', $item['nid_ingredient'])
                    )
                    ->first();

                if ($existingItem) {
                    $existingItem->nqty += $item['nqty'];
                    $existingItem->ncost = $item['ncost'];
                    $existingItem->nsubtotal = $existingItem->nqty * $item['ncost'];
                    $existingItem->save();

                    continue;
                }

                MposPurchaseD::create([
                    'nid_purchase' => $purchase->nid,
                    'citem_type' => $item['citem_type'],
                    'nid_product' => $item['nid_product'],
                    'nid_ingredient' => $item['nid_ingredient'],
                    'nqty' => $item['nqty'],
                    'ncost' => $item['ncost'],
                    'nsubtotal' => $item['nqty'] * $item['ncost'],
                ]);
            }

            $purchase->recalculateTotalAmount();
            $purchase->save();
        });

        $count = count($resolvedItems);

        return redirect()->back()->with('success', $count > 1 ? "{$count} item berhasil ditambahkan ke pesanan." : 'Item berhasil ditambahkan ke pesanan.');
    }

    public function removeItem(string $id, string $detailId)
    {
        $purchase = MposPurchaseH::findOrFail($id);

        if ($purchase->isReturn()) {
            return redirect()->back()->with('error', 'Operasi ini hanya berlaku untuk Pembelian (PO).');
        }

        if ($purchase->cstatus !== MposPurchaseH::STATUS_PENDING) {
            return redirect()->back()->with('error', 'Item tidak dapat dihapus karena pesanan sudah diproses.');
        }

        $item = MposPurchaseD::where('nid_purchase', $purchase->nid)
            ->where('nid', $detailId)
            ->firstOrFail();

        $item->delete();

        $purchase->recalculateTotalAmount();
        $purchase->save();

        return redirect()->back()->with('success', 'Item berhasil dihapus dari pesanan.');
    }

    /**
     * Ubah biaya pengiriman PO yang masih PENDING. Ongkir hanya menambah tagihan, tidak masuk harga pokok.
     * Setelah diterima, perubahan dilakukan lewat updateReceived().
     */
    public function updateShipping(Request $request, string $id)
    {
        $purchase = MposPurchaseH::findOrFail($id);

        if ($purchase->isReturn()) {
            return redirect()->back()->with('error', 'Operasi ini hanya berlaku untuk Pembelian (PO).');
        }

        if ($purchase->cstatus !== MposPurchaseH::STATUS_PENDING) {
            return redirect()->back()->with('error', 'Biaya pengiriman tidak dapat diubah karena pesanan sudah diproses atau dibatalkan.');
        }

        $validator = Validator::make($request->all(), [
            'nshipping_cost' => 'required|numeric|min:0|max:999999999999',
        ], [
            'nshipping_cost.required' => 'Biaya pengiriman wajib diisi.',
            'nshipping_cost.min' => 'Biaya pengiriman tidak boleh negatif.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput()->with('error', $validator->errors()->first());
        }

        $purchase->nshipping_cost = (float) $request->input('nshipping_cost');
        $purchase->recalculateTotalAmount();
        $purchase->save();

        $this->logPurchaseActivity($purchase, MposActivityLog::ACTION_UPDATE, 'diubah biaya pengirimannya');

        return redirect()->back()->with('success', 'Biaya pengiriman berhasil diperbarui.');
    }

    /**
     * Konfirmasi Barang Diterima (Goods Receipt):
     * Otomatis menambah stok ke mpos_product (jika Produk) atau mpos_ingredients (jika Bahan Baku)
     */
    public function receive(Request $request, string $id)
    {
        $purchase = MposPurchaseH::with(['details.product', 'details.ingredient'])->findOrFail($id);

        if ($purchase->isReturn()) {
            return redirect()->back()->with('error', 'Dokumen retur tidak dapat diproses sebagai penerimaan barang.');
        }

        if ($purchase->cstatus !== MposPurchaseH::STATUS_PENDING) {
            return redirect()->back()->with('error', 'Status pesanan saat ini tidak dapat dikonfirmasi diterima.');
        }

        if ($purchase->details->isEmpty()) {
            return redirect()->back()->with('error', 'Pesanan belum memiliki item barang. Tambahkan item terlebih dahulu.');
        }

        $validator = Validator::make($request->all(), [
            'dreceived' => 'required|date',
            'cno_reference' => 'nullable|string|max:100',
            'creceived_by' => 'nullable|string|max:255',
        ], [
            'dreceived.required' => 'Tanggal terima barang wajib diisi.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            $receivedDate = Carbon::parse($request->input('dreceived'));
            $receivedBy = $request->input('creceived_by') ?: (Auth::user()?->email ?: (Auth::user()?->cname ?: 'Admin'));

            // 1. Generate nomor dan dokumen Stok Masuk (IN...) otomatis
            $stockInNumber = MposStockMutation::generateNumber('IN', $receivedDate);
            $totalQty = (float) $purchase->details->sum('nqty');

            // 2. Update status PO menjadi RECEIVED
            $purchase->cstatus = MposPurchaseH::STATUS_RECEIVED;
            $purchase->dreceived = $receivedDate;
            $purchase->cno_reference = $request->input('cno_reference') ?: $stockInNumber;
            $purchase->creceived_by = $receivedBy;
            $purchase->save();

            $netUnitCosts = $this->resolveNetUnitCosts($purchase);

            // 3. Tambah stok sesuai tipe item di mpos_product & catat mutasi stok
            foreach ($purchase->details as $item) {
                $netUnitCost = $netUnitCosts[$item->getKey()] ?? (float) $item->ncost;
                if ($item->isIngredient()) {
                    $ingredient = $item->ingredient;
                    if ($ingredient) {
                        if ((int) $ingredient->nid_outlet === (int) $purchase->nid_outlet) {
                            $ingredient->nstock = (float) $ingredient->nstock + (float) $item->nqty;
                            $ingredient->save();
                        } elseif (empty($ingredient->nid_outlet)) {
                            $ingredient->nid_outlet = $purchase->nid_outlet;
                            $ingredient->nstock = (float) $ingredient->nstock + (float) $item->nqty;
                            $ingredient->save();
                        } else {
                            $outletIngredient = MposIngredients::where('nid_outlet', $purchase->nid_outlet)
                                ->whereRaw('LOWER(cname) = ?', [strtolower(trim((string) $ingredient->cname))])
                                ->first();

                            if ($outletIngredient) {
                                $outletIngredient->nstock = (float) $outletIngredient->nstock + (float) $item->nqty;
                                $outletIngredient->save();
                                $item->nid_ingredient = $outletIngredient->nid;
                                $item->save();
                            } else {
                                $newIngPayload = [
                                    'cname' => $ingredient->cname,
                                    'nid_outlet' => $purchase->nid_outlet,
                                    'csatuan' => $ingredient->csatuan ?: 'PCS',
                                    'nstock' => (float) $item->nqty,
                                ];
                                if (MposIngredients::hasPriceColumn()) {
                                    $newIngPayload['nprice'] = (float) ($ingredient->nprice ?: $item->ncost ?: 0);
                                }
                                $newIngredient = MposIngredients::create($newIngPayload);
                                $item->nid_ingredient = $newIngredient->nid;
                                $item->save();
                            }
                        }
                    }
                } else {
                    $product = $item->product;
                    if ($product) {
                        if ((int) $product->nid_outlet === (int) $purchase->nid_outlet) {
                            $this->applyWeightedAverageCost($product, (float) $item->nqty, $netUnitCost, $purchase);
                            $product->nqty = (float) $product->nqty + (float) $item->nqty;
                            $product->save();
                        } else {
                            // Cari apakah produk dengan nama yang sama sudah ada di outlet tujuan
                            $outletProduct = MposProduct::where('nid_outlet', $purchase->nid_outlet)
                                ->where('cname', $product->cname)
                                ->first();

                            if ($outletProduct) {
                                $this->applyWeightedAverageCost($outletProduct, (float) $item->nqty, $netUnitCost, $purchase);
                                $outletProduct->nqty = (float) $outletProduct->nqty + (float) $item->nqty;
                                $outletProduct->save();
                                $item->nid_product = $outletProduct->nid;
                                $item->save();
                            } else {
                                // Duplikasi produk ke outlet tujuan dengan kuantitas barang masuk
                                $newProduct = $product->replicate();
                                $newProduct->nid_outlet = $purchase->nid_outlet;
                                $newProduct->nqty = (float) $item->nqty;
                                if ($netUnitCost > 0) {
                                    $newProduct->nprice_buy = $netUnitCost;
                                }
                                $newProduct->save();
                                $item->nid_product = $newProduct->nid;
                                $item->save();
                            }
                        }
                    }
                }

                MposStockMutation::create([
                    'cno_ref' => $stockInNumber,
                    'dmutation' => $receivedDate,
                    'ctype' => MposStockMutation::TYPE_IN,
                    'nid_outlet' => $purchase->nid_outlet,
                    'nid_user' => Auth::id() ?? 1,
                    'citem_type' => MposStockMutation::normalizeItemType($item->citem_type),
                    'nid_product' => $item->nid_product,
                    'nid_ingredient' => $item->nid_ingredient,
                    'nqty' => (float) $item->nqty,
                    'ncost' => (float) $item->ncost,
                    'nsubtotal' => (float) $item->nsubtotal,
                    'creason' => 'Pembelian',
                    'cstatus' => MposStockMutation::STATUS_POSTED,
                    'cnote' => 'PO: ' . $purchase->cno_purchase,
                    'dcreated' => Carbon::now(),
                ]);
            }

            $this->logPurchaseActivity($purchase, MposActivityLog::ACTION_POST, 'diterima, stok bertambah');

            DB::commit();

            return redirect()->back()->with('success', 'Konfirmasi berhasil! Barang telah diterima dan stok Produk / Bahan Baku telah otomatis bertambah.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal memproses penerimaan barang: ' . $e->getMessage());
        }
    }

    /**
     * Harga pokok bersih per unit tiap baris PO (bonus dialokasikan sesuai config pos.bonus_cost_method).
     *
     * @return array<int|string, float>
     */
    protected function resolveNetUnitCosts(MposPurchaseH $purchase): array
    {
        $lines = [];
        foreach ($purchase->details as $item) {
            if ($item->isIngredient()) {
                continue;
            }

            $lines[$item->getKey()] = [
                'qty' => (float) $item->nqty,
                'cost' => (float) $item->ncost,
                'reference_cost' => (float) ($item->product?->nprice_buy ?: 0),
            ];
        }

        return ProductCostService::allocateUnitCosts($lines, (string) config('pos.bonus_cost_method', 'allocate'));
    }

    /**
     * Perbarui nprice_buy produk menjadi rata-rata tertimbang (dipanggil sebelum nqty ditambah).
     */
    protected function applyWeightedAverageCost(MposProduct $product, float $incomingQty, float $unitCost, MposPurchaseH $purchase): void
    {
        $oldCost = (float) ($product->nprice_buy ?: 0);
        $newCost = ProductCostService::weightedAverage((float) $product->nqty, $oldCost, $incomingQty, $unitCost);
        $product->nprice_buy = $newCost;

        ProductCostService::logPriceChange('po_receive', (int) $product->nid, $oldCost, $newCost, [
            'nid_outlet' => (int) $product->nid_outlet,
            'cno_purchase' => $purchase->cno_purchase,
            'old_stock' => (float) $product->nqty,
            'incoming_qty' => $incomingQty,
            'incoming_unit_cost' => $unitCost,
        ]);
    }

    /**
     * Catat siklus dokumen pembelian ke log aktivitas sebagai satu ringkasan (tanpa menyalin item).
     * Panggil sebelum DB::commit() agar ikut dibatalkan bila transaksi di-rollback.
     */
    protected function logPurchaseActivity(MposPurchaseH $purchase, string $action, string $statement, ?string $reason = null): void
    {
        $purchase->loadMissing('supplier');
        $itemCount = $purchase->details()->count();
        $total = (float) $purchase->ntotal_amount;
        $supplierName = $purchase->supplier?->cname;

        app(ActivityLogService::class)->logDocument(
            request(),
            'Pembelian',
            $action,
            'MposPurchaseH',
            (string) $purchase->cno_purchase,
            $purchase->nid_outlet !== null ? (int) $purchase->nid_outlet : null,
            "Pembelian {$purchase->cno_purchase} {$statement}: {$itemCount} item, total Rp " . number_format($total, 0, ',', '.'),
            [
                'Status' => $purchase->cstatus,
                'Supplier' => $supplierName,
                'Jumlah item' => $itemCount,
                'Biaya pengiriman' => (float) $purchase->nshipping_cost,
                'Total nilai' => $total,
                'Status pembayaran' => $purchase->cpayment_status,
                'Alasan revisi' => $reason,
                'Catatan' => $purchase->cnote,
            ],
            (int) $purchase->nid
        );
    }
    public function cancel(Request $request, string $id)
    {
        $purchase = MposPurchaseH::findOrFail($id);

        if ($purchase->isReturn()) {
            return redirect()->back()->with('error', 'Operasi ini hanya berlaku untuk Pembelian (PO).');
        }

        if ($purchase->cstatus !== MposPurchaseH::STATUS_PENDING) {
            return redirect()->back()->with('error', 'Pesanan yang sudah diproses atau dibatalkan tidak dapat diubah.');
        }

        $purchase->cstatus = MposPurchaseH::STATUS_CANCELLED;
        $purchase->save();

        $this->logPurchaseActivity($purchase, MposActivityLog::ACTION_CANCEL, 'dibatalkan');

        return redirect()->back()->with('success', "Pesanan {$purchase->cno_purchase} berhasil dibatalkan.");
    }

    public function updatePayment(Request $request, string $id)
    {
        $purchase = MposPurchaseH::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'cpayment_status' => 'required|in:UNPAID,PAID',
            'dpayment' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $purchase->cpayment_status = $request->input('cpayment_status');
        $purchase->dpayment = $request->input('cpayment_status') === 'PAID'
            ? ($request->input('dpayment') ? Carbon::parse($request->input('dpayment')) : now())
            : null;
        $purchase->save();

        return redirect()->back()->with('success', 'Status pembayaran berhasil diperbarui.');
    }

    public function print(string $id)
    {
        $purchase = MposPurchaseH::with([
            'supplier',
            'outlet',
            'user',
            'details.product',
            'details.ingredient',
        ])->findOrFail($id);

        if ($purchase->isReturn()) {
            return redirect()->route('purchases.returns.print', $purchase->nid);
        }

        return view('purchases.print', compact('purchase'));
    }

    /**
     * Evaluate whether the current user may edit a RECEIVED purchase.
     *
     * @return array{canEdit: bool, showButton: bool, reason: ?string}
     */
    protected function resolveReceivedEditEligibility(MposPurchaseH $purchase): array
    {
        if ($purchase->isReturn() || $purchase->cstatus !== MposPurchaseH::STATUS_RECEIVED) {
            return ['canEdit' => false, 'showButton' => false, 'reason' => null];
        }

        $isSuperAdmin = $this->isSuperAdminUser();
        $isSpv = $this->isSpvUser();

        if (!$isSuperAdmin && !$isSpv) {
            return ['canEdit' => false, 'showButton' => false, 'reason' => null];
        }

        if (!$isSuperAdmin && !in_array((int) $purchase->nid_outlet, $this->getUserAllowedOutletIds(), true)) {
            return ['canEdit' => false, 'showButton' => false, 'reason' => 'Anda tidak memiliki akses ke outlet transaksi ini.'];
        }

        return ['canEdit' => true, 'showButton' => true, 'reason' => null];
    }

    /**
     * Resolve or replicate a product/ingredient record to the purchase's target outlet.
     *
     * @return array{key: string, citem_type: string, nid_product: ?int, nid_ingredient: ?int, name: string}
     */
    protected function resolveOutletItemForPurchase(int $outletId, string $itemType, ?int $productId, ?int $ingredientId): array
    {
        if ($itemType === MposPurchaseD::TYPE_BAHAN_BAKU && !empty($ingredientId)) {
            $ingredient = MposIngredients::find($ingredientId);
            if (!$ingredient) {
                throw new \RuntimeException('Bahan baku yang dipilih tidak ditemukan.');
            }

            if ((int) $ingredient->nid_outlet !== $outletId) {
                if (empty($ingredient->nid_outlet)) {
                    $ingredient->nid_outlet = $outletId;
                    $ingredient->save();
                } else {
                    $outletIngredient = MposIngredients::where('nid_outlet', $outletId)
                        ->whereRaw('LOWER(cname) = ?', [strtolower(trim((string) $ingredient->cname))])
                        ->first();

                    if ($outletIngredient) {
                        $ingredient = $outletIngredient;
                    } else {
                        $newIngPayload = [
                            'cname' => $ingredient->cname,
                            'nid_outlet' => $outletId,
                            'csatuan' => $ingredient->csatuan ?: 'PCS',
                            'nstock' => 0,
                        ];
                        if (MposIngredients::hasPriceColumn()) {
                            $newIngPayload['nprice'] = (float) ($ingredient->nprice ?: 0);
                        }
                        $ingredient = MposIngredients::create($newIngPayload);
                    }
                }
            }

            return [
                'key' => 'ingredient:' . $ingredient->nid,
                'citem_type' => MposPurchaseD::TYPE_BAHAN_BAKU,
                'nid_product' => null,
                'nid_ingredient' => (int) $ingredient->nid,
                'name' => (string) $ingredient->cname,
            ];
        }

        if (!empty($productId)) {
            $product = MposProduct::find($productId);
            if (!$product) {
                throw new \RuntimeException('Produk yang dipilih tidak ditemukan.');
            }

            if ((int) $product->nid_outlet !== $outletId) {
                $outletProduct = MposProduct::where('nid_outlet', $outletId)
                    ->where('cname', $product->cname)
                    ->first();

                if ($outletProduct) {
                    $product = $outletProduct;
                } else {
                    $newProduct = $product->replicate();
                    $newProduct->nid_outlet = $outletId;
                    $newProduct->nqty = 0;
                    $newProduct->save();
                    $product = $newProduct;
                }
            }

            return [
                'key' => 'product:' . $product->nid,
                'citem_type' => $itemType,
                'nid_product' => (int) $product->nid,
                'nid_ingredient' => null,
                'name' => (string) $product->cname,
            ];
        }

        throw new \RuntimeException('Item pembelian tidak valid.');
    }

    /**
     * Edit a RECEIVED purchase (SPV / Superadmin) with stock guard, opname cutoff, and audit tracking.
     */
    public function updateReceived(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'cedit_reason' => 'required|string|min:5|max:500',
            'nid_supplier' => 'required|integer|exists:mpos_supplier,nid',
            'dpurchase' => 'required|date',
            'dreceived' => 'required|date',
            'ddue_date' => 'nullable|date',
            'cno_reference' => 'nullable|string|max:100',
            'cnote' => 'nullable|string|max:1000',
            'nshipping_cost' => 'nullable|numeric|min:0|max:999999999999',
            'items' => 'required|array|min:1',
            'items.*.citem_type' => 'required|string|in:PRODUCT,INGREDIENT,PRODUK,SETENGAH_JADI,BAHAN_BAKU',
            'items.*.nid_product' => 'nullable|integer',
            'items.*.nid_ingredient' => 'nullable|integer',
            'items.*.nqty' => 'required|integer|min:1',
            'items.*.ncost' => 'required|numeric|min:0',
        ], [
            'cedit_reason.required' => 'Alasan edit wajib diisi.',
            'cedit_reason.min' => 'Alasan edit minimal 5 karakter.',
            'items.required' => 'Minimal harus ada 1 item dalam pembelian.',
            'items.min' => 'Minimal harus ada 1 item dalam pembelian.',
            'items.*.nqty.min' => 'Kuantitas item minimal 1.',
            'items.*.ncost.min' => 'Harga beli tidak boleh negatif.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error_modal', 'edit_received');
        }

        DB::beginTransaction();
        try {
            $purchase = MposPurchaseH::with(['details.product', 'details.ingredient'])
                ->where('nid', $id)
                ->lockForUpdate()
                ->firstOrFail();

            $eligibility = $this->resolveReceivedEditEligibility($purchase);
            if (!$eligibility['canEdit']) {
                throw new \RuntimeException($eligibility['reason'] ?: 'Anda tidak memiliki izin untuk mengedit pembelian ini.');
            }

            $oldCnoReference = $purchase->cno_reference;
            $newReceivedDate = Carbon::parse($request->input('dreceived'));

            // 1. Aggregate old quantities by item key
            $oldMap = [];
            foreach ($purchase->details as $oldDetail) {
                $key = $oldDetail->isIngredient()
                    ? 'ingredient:' . (int) $oldDetail->nid_ingredient
                    : 'product:' . (int) $oldDetail->nid_product;

                if (!isset($oldMap[$key])) {
                    $oldMap[$key] = [
                        'qty' => 0.0,
                        'name' => $oldDetail->product?->cname ?? $oldDetail->ingredient?->cname ?? 'Item',
                        'nid_product' => $oldDetail->nid_product ? (int) $oldDetail->nid_product : null,
                        'nid_ingredient' => $oldDetail->nid_ingredient ? (int) $oldDetail->nid_ingredient : null,
                    ];
                }
                $oldMap[$key]['qty'] += (float) $oldDetail->nqty;
            }

            // 2. Resolve and merge submitted items
            $mergedNewItems = [];
            foreach ($request->input('items', []) as $rawItem) {
                $rawType = strtoupper(trim((string) ($rawItem['citem_type'] ?? MposPurchaseD::TYPE_PRODUK)));
                if (in_array($rawType, [MposPurchaseD::TYPE_BAHAN_BAKU, MposPurchaseD::TYPE_INGREDIENT], true)) {
                    $normType = MposPurchaseD::TYPE_BAHAN_BAKU;
                } elseif ($rawType === MposPurchaseD::TYPE_SETENGAH_JADI) {
                    $normType = MposPurchaseD::TYPE_SETENGAH_JADI;
                } else {
                    $normType = MposPurchaseD::TYPE_PRODUK;
                }

                $resolved = $this->resolveOutletItemForPurchase(
                    (int) $purchase->nid_outlet,
                    $normType,
                    !empty($rawItem['nid_product']) ? (int) $rawItem['nid_product'] : null,
                    !empty($rawItem['nid_ingredient']) ? (int) $rawItem['nid_ingredient'] : null
                );

                $qty = (int) $rawItem['nqty'];
                $cost = (float) $rawItem['ncost'];
                $key = $resolved['key'];

                if (isset($mergedNewItems[$key])) {
                    $mergedNewItems[$key]['nqty'] += $qty;
                    $mergedNewItems[$key]['ncost'] = $cost;
                    $mergedNewItems[$key]['nsubtotal'] = $mergedNewItems[$key]['nqty'] * $cost;
                } else {
                    $mergedNewItems[$key] = [
                        'citem_type' => $resolved['citem_type'],
                        'nid_product' => $resolved['nid_product'],
                        'nid_ingredient' => $resolved['nid_ingredient'],
                        'name' => $resolved['name'],
                        'nqty' => $qty,
                        'ncost' => $cost,
                        'nsubtotal' => $qty * $cost,
                    ];
                }
            }

            // 3. Validate stock availability for any reduced/removed items & compute net deltas
            $allKeys = array_unique(array_merge(array_keys($oldMap), array_keys($mergedNewItems)));
            $stockUpdates = [];

            foreach ($allKeys as $key) {
                $oldQty = (float) ($oldMap[$key]['qty'] ?? 0);
                $newQty = (float) ($mergedNewItems[$key]['nqty'] ?? 0);
                $delta = $newQty - $oldQty;

                if (abs($delta) < 0.0001) {
                    continue;
                }

                [$kind, $targetId] = explode(':', $key, 2);
                $targetId = (int) $targetId;
                $itemName = $mergedNewItems[$key]['name'] ?? $oldMap[$key]['name'] ?? 'Item';

                if ($kind === 'ingredient') {
                    $model = MposIngredients::where('nid', $targetId)->lockForUpdate()->first();
                    if (!$model) {
                        throw new \RuntimeException("Bahan baku '{$itemName}' tidak ditemukan.");
                    }
                    $currentStock = (float) ($model->nstock ?? 0);
                    if ($delta < 0 && $currentStock < abs($delta)) {
                        $reduction = abs($delta);
                        throw new \RuntimeException(
                            "Item '{$itemName}' tidak dapat dikurangi sebanyak {$reduction} karena stok saat ini hanya {$currentStock} (sudah terjual/terpakai)."
                        );
                    }
                    $stockUpdates[] = ['kind' => 'ingredient', 'model' => $model, 'delta' => $delta];
                } else {
                    $model = MposProduct::where('nid', $targetId)->lockForUpdate()->first();
                    if (!$model) {
                        throw new \RuntimeException("Produk '{$itemName}' tidak ditemukan.");
                    }
                    $currentStock = (float) ($model->nqty ?? 0);
                    if ($delta < 0 && $currentStock < abs($delta)) {
                        $reduction = abs($delta);
                        throw new \RuntimeException(
                            "Item '{$itemName}' tidak dapat dikurangi sebanyak {$reduction} karena stok saat ini hanya {$currentStock} (sudah terjual/terpakai)."
                        );
                    }
                    $stockUpdates[] = ['kind' => 'product', 'model' => $model, 'delta' => $delta];
                }
            }

            // 4. Apply net stock deltas
            foreach ($stockUpdates as $update) {
                if ($update['kind'] === 'ingredient') {
                    $update['model']->nstock = (float) $update['model']->nstock + $update['delta'];
                    $update['model']->save();
                } else {
                    $update['model']->nqty = (float) $update['model']->nqty + $update['delta'];
                    $update['model']->save();
                }
            }

            // 5. Replace old stock mutations for this PO with updated mutations
            $existingMutationQuery = MposStockMutation::where('nid_outlet', $purchase->nid_outlet)
                ->where('ctype', MposStockMutation::TYPE_IN)
                ->where('cstatus', MposStockMutation::STATUS_POSTED)
                ->where(function ($q) use ($purchase, $oldCnoReference) {
                    $q->where('cnote', 'PO: ' . $purchase->cno_purchase);
                    if (!empty($oldCnoReference)) {
                        $q->orWhere('cno_ref', $oldCnoReference);
                    }
                });

            $existingStockRef = (clone $existingMutationQuery)->value('cno_ref');
            $existingMutationQuery->delete();

            $stockInRef = $existingStockRef ?: ($request->input('cno_reference') ?: MposStockMutation::generateNumber('IN', $newReceivedDate));

            // 6. Replace purchase details & recreate stock mutations
            MposPurchaseD::where('nid_purchase', $purchase->nid)->delete();

            $totalAmount = 0.0;
            foreach ($mergedNewItems as $newItem) {
                $totalAmount += (float) $newItem['nsubtotal'];

                MposPurchaseD::create([
                    'nid_purchase' => $purchase->nid,
                    'citem_type' => $newItem['citem_type'],
                    'nid_product' => $newItem['nid_product'],
                    'nid_ingredient' => $newItem['nid_ingredient'],
                    'nqty' => $newItem['nqty'],
                    'ncost' => $newItem['ncost'],
                    'nsubtotal' => $newItem['nsubtotal'],
                ]);

                MposStockMutation::create([
                    'cno_ref' => $stockInRef,
                    'dmutation' => $newReceivedDate,
                    'ctype' => MposStockMutation::TYPE_IN,
                    'nid_outlet' => $purchase->nid_outlet,
                    'nid_user' => Auth::id() ?? 1,
                    'citem_type' => MposStockMutation::normalizeItemType($newItem['citem_type']),
                    'nid_product' => $newItem['nid_product'],
                    'nid_ingredient' => $newItem['nid_ingredient'],
                    'nqty' => (float) $newItem['nqty'],
                    'ncost' => (float) $newItem['ncost'],
                    'nsubtotal' => (float) $newItem['nsubtotal'],
                    'creason' => 'Pembelian (Revisi SPV)',
                    'cstatus' => MposStockMutation::STATUS_POSTED,
                    'cnote' => 'PO: ' . $purchase->cno_purchase,
                    'dcreated' => Carbon::now(),
                ]);
            }

            // 7. Update purchase header + audit fields
            $purchase->nid_supplier = (int) $request->input('nid_supplier');
            $purchase->dpurchase = Carbon::parse($request->input('dpurchase'));
            $purchase->dreceived = $newReceivedDate;
            $purchase->ddue_date = $request->input('ddue_date') ? Carbon::parse($request->input('ddue_date')) : null;
            $purchase->cno_reference = $request->input('cno_reference') ?: $stockInRef;
            $purchase->cnote = $request->input('cnote');
            if ($request->has('nshipping_cost')) {
                $purchase->nshipping_cost = (float) $request->input('nshipping_cost', 0);
            }
            $purchase->ntotal_amount = $totalAmount + (float) $purchase->nshipping_cost;
            $purchase->dedited_at = Carbon::now();
            $purchase->nid_edited_by = Auth::id();
            $purchase->cedited_by = Auth::user()?->cname ?: (Auth::user()?->email ?: 'SPV');
            $purchase->cedit_reason = trim((string) $request->input('cedit_reason'));
            $purchase->save();

            $this->logPurchaseActivity($purchase, MposActivityLog::ACTION_UPDATE, 'direvisi setelah diterima', $purchase->cedit_reason);

            DB::commit();

            return redirect()->back()->with('success', "Pembelian {$purchase->cno_purchase} berhasil direvisi dan stok telah disinkronkan ulang.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal merevisi pembelian: ' . $e->getMessage());
        }
    }
}
