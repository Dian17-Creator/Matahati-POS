<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MposOutlet;
use App\Models\MposTaxSetting;
use App\Services\KitchenOrderService;
use App\Traits\ResolvesAuthenticatedMposUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * API layar dapur (Pesanan Real-Time) untuk aplikasi POS.
 */
class KitchenOrderController extends Controller
{
    use ResolvesAuthenticatedMposUser;

    private const DEFAULT_COMPLETED_LIMIT = 50;

    public function __construct(private KitchenOrderService $kitchenOrderService) {}

    /**
     * GET /api/pos/kitchen-orders?nid_outlet=1[&date=Y-m-d][&completed_limit=50]
     */
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nid_outlet' => 'required_without:outlet_id|nullable|integer|min:1',
            'outlet_id' => 'required_without:nid_outlet|nullable|integer|min:1',
            'date' => 'nullable|date_format:Y-m-d',
            'completed_limit' => 'nullable|integer|min:1|max:200',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (! KitchenOrderService::kitchenColumnsAvailable()) {
            return $this->kitchenColumnsMissingResponse();
        }

        try {
            $outletId = (int) ($request->input('nid_outlet') ?? $request->input('outlet_id'));
            $category = MposOutlet::resolveTransactionTypeForOutlet($outletId) ?? MposTaxSetting::CATEGORY_ONLINE;
            $date = $request->filled('date')
                ? Carbon::createFromFormat('Y-m-d', $request->input('date'))
                : Carbon::today();
            $completedLimit = (int) $request->input('completed_limit', self::DEFAULT_COMPLETED_LIMIT);

            $orders = $this->kitchenOrderService->listOrders($category, $outletId, $date, $completedLimit);

            return response()->json([
                'success' => true,
                'message' => 'Pesanan dapur berhasil diambil',
                'data' => [
                    'server_time' => now()->format('Y-m-d H:i:s'),
                    'ctransaction_category' => $category,
                    'active' => $orders['active'],
                    'completed' => $orders['completed'],
                ],
            ], 200);
        } catch (\Throwable $e) {
            Log::error('Gagal mengambil pesanan dapur: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengambil pesanan dapur.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * POST /api/pos/kitchen-orders/{id}/items/{detailId}/check
     * Body: { "fserved": true|false, "nqty_served": int (opsional), "ctransaction_category": "ONLINE"|"OFFLINE" }
     *
     * nqty_served mengatur jumlah tersaji secara bertahap (0..qty terkirim); tanpa itu, fserved
     * menyajikan / membatalkan seluruh qty terkirim item.
     */
    public function toggleItemServed(Request $request, string $id, string $detailId): JsonResponse
    {
        $validator = Validator::make(
            array_merge($request->all(), ['id' => $id, 'detail_id' => $detailId]),
            [
                'id' => 'required|integer|min:1',
                'detail_id' => 'required|integer|min:1',
                'fserved' => 'required|boolean',
                'nqty_served' => 'nullable|integer|min:0',
                'ctransaction_category' => 'required|string',
            ]
        );

        $category = strtoupper(trim((string) $request->input('ctransaction_category')));
        $validator->after(function ($validator) use ($category): void {
            if (! in_array($category, MposTaxSetting::CATEGORIES, true)) {
                $validator->errors()->add('ctransaction_category', 'Kategori transaksi harus ONLINE atau OFFLINE.');
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (! KitchenOrderService::kitchenColumnsAvailable()) {
            return $this->kitchenColumnsMissingResponse();
        }

        try {
            $servedById = $this->resolveAuthenticatedMposUser($request)['mposUser']?->nid;

            $result = $this->kitchenOrderService->toggleItemServed(
                $category,
                (int) $id,
                (int) $detailId,
                $request->boolean('fserved'),
                $servedById !== null ? (int) $servedById : null,
                $request->filled('nqty_served') ? (int) $request->input('nqty_served') : null
            );

            return response()->json([
                'success' => true,
                'message' => $result['completed'] ? 'Semua item tersaji, pesanan selesai.' : 'Status item berhasil diperbarui.',
                'data' => [
                    'fcompleted' => $result['completed'],
                    'order' => $result['order'],
                    'active_order' => $result['active_order'],
                    'history_order' => $result['history_order'],
                ],
            ], 200);
        } catch (HttpExceptionInterface $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        } catch (\Throwable $e) {
            Log::error('Gagal memperbarui status item dapur: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memperbarui status item.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * POST /api/pos/kitchen-orders/{id}/send
     * Body: { "ctransaction_category": "ONLINE"|"OFFLINE" }
     *
     * Menandai semua item pesanan sebagai terkirim ke dapur. Dipakai untuk "Kirim ke Dapur" setelah pesanan
     * dibayar (detail sudah tidak bisa diubah lewat /pos/transactions). Untuk draft, jumlah terkirim dikirim
     * bersama penyimpanan draft (nqty_sent di details).
     */
    public function sendToKitchen(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make(
            array_merge($request->all(), ['id' => $id]),
            [
                'id' => 'required|integer|min:1',
                'ctransaction_category' => 'required|string',
            ]
        );

        $category = strtoupper(trim((string) $request->input('ctransaction_category')));
        $validator->after(function ($validator) use ($category): void {
            if (! in_array($category, MposTaxSetting::CATEGORIES, true)) {
                $validator->errors()->add('ctransaction_category', 'Kategori transaksi harus ONLINE atau OFFLINE.');
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (! KitchenOrderService::kitchenColumnsAvailable()) {
            return $this->kitchenColumnsMissingResponse();
        }

        try {
            $result = $this->kitchenOrderService->sendAllToKitchen($category, (int) $id);

            return response()->json([
                'success' => true,
                'message' => 'Pesanan berhasil dikirim ke dapur.',
                'data' => [
                    'order' => $result['order'],
                ],
            ], 200);
        } catch (HttpExceptionInterface $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim pesanan ke dapur: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengirim pesanan ke dapur.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    private function kitchenColumnsMissingResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Fitur dapur belum aktif: kolom dserved_at / dcompleted_at / nqty_sent / nqty_served belum ditambahkan ke database.',
        ], 503);
    }
}
