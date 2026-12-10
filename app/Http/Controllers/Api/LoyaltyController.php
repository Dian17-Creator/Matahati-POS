<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MposCust;
use App\Models\MposOutlet;
use App\Services\LoyaltyPointService;
use App\Services\LoyaltyRedemptionService;
use App\Traits\ResolvesAuthenticatedMposUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoyaltyController extends Controller
{
    use ResolvesAuthenticatedMposUser;

    /**
     * Saldo poin pelanggan dan reward yang berlaku di outlet, dengan penanda bisa-tidaknya ditukar.
     */
    public function rewards(
        Request $request,
        LoyaltyPointService $points,
        LoyaltyRedemptionService $redemptions
    ): JsonResponse {
        $validated = $request->validate([
            'nid_outlet' => 'required|integer',
            'nid_customer' => 'required|integer',
        ]);

        if ($this->resolveAuthenticatedMposUser($request)['mposUser'] === null) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak terautentikasi atau data user POS (mpos_user) tidak valid.',
            ], 401);
        }

        $outlet = MposOutlet::find((int) $validated['nid_outlet']);
        if ($outlet === null) {
            return response()->json([
                'success' => false,
                'message' => 'Outlet tidak ditemukan.',
            ], 404);
        }

        $customer = MposCust::find((int) $validated['nid_customer']);
        if ($customer === null) {
            return response()->json([
                'success' => false,
                'message' => 'Pelanggan tidak ditemukan.',
            ], 404);
        }

        $phone = MposCust::normalizePhone($customer->cphone);
        $balance = $phone !== null ? $points->balanceFor($phone, $outlet) : 0.0;

        return response()->json([
            'success' => true,
            'data' => [
                'customer' => [
                    'nid' => (int) $customer->nid,
                    'cphone_norm' => $phone,
                    'has_phone' => $phone !== null,
                ],
                'redemption_enabled' => LoyaltyRedemptionService::isRedemptionSupported(),
                'balance' => $balance,
                'rewards' => $phone !== null ? $redemptions->describeRewards($outlet, $balance) : [],
            ],
        ]);
    }
}
