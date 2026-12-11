<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MposOutlet;
use App\Services\SalesRecapService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PosSalesRecapController extends Controller
{
    /**
     * Rekap penjualan harian satu outlet beserta teks siap bagikan (WhatsApp).
     */
    public function daily(Request $request, SalesRecapService $recapService): JsonResponse
    {
        $validated = $request->validate([
            'nid_outlet' => 'required|integer|exists:mpos_outlet,nid',
            'date' => 'nullable|date_format:Y-m-d',
        ]);

        try {
            $outlet = MposOutlet::findOrFail((int) $validated['nid_outlet']);
            $date = isset($validated['date']) ? Carbon::parse($validated['date']) : now();

            return response()->json([
                'success' => true,
                'message' => 'Rekap penjualan harian berhasil diambil',
                'data' => $recapService->build($outlet, $date),
            ]);
        } catch (\Throwable $e) {
            Log::error('Gagal menyusun rekap penjualan harian: '.$e->getMessage(), ['exception' => $e]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menyusun rekap penjualan harian.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
