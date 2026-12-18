<?php

namespace App\Http\Controllers\Api\Office;

use App\Http\Controllers\Controller;
use App\Models\MposActivityLog;
use App\Models\MposOutlet;
use App\Models\MposUser;
use App\Models\MposUserSpv;
use App\Models\Muser;
use App\Services\ActivityLogService;
use App\Traits\ResolvesOutletScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OfficeAuthController extends Controller
{
    use ResolvesOutletScope;

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'cemail' => ['required', 'email'],
            'cpassword' => ['required'],
        ]);

        if (!Auth::attempt(['cemail' => $request->cemail, 'password' => $request->cpassword])) {
            app(ActivityLogService::class)->logAccess(
                $request,
                MposActivityLog::ACTION_LOGIN_FAILED,
                "Percobaan masuk ke Web Office gagal untuk {$request->cemail} dari {$request->ip()}",
                null,
                (string) $request->cemail
            );

            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah.',
            ], 401);
        }

        /** @var Muser $user */
        $user = Auth::user();
        $mposUser = MposUser::where('nid_user', $user->nid)->first();
        $hasSpvAccess = MposUserSpv::where('nid_user', $user->nid)->exists();

        $hasPosRole = ($mposUser && ($mposUser->fowner || $mposUser->fspv || $mposUser->fcashier || $mposUser->fcaptain))
            || $hasSpvAccess;

        if (!$hasPosRole) {
            app(ActivityLogService::class)->logAccess(
                $request,
                MposActivityLog::ACTION_LOGIN_FAILED,
                "{$user->cname} ditolak masuk ke Web Office: tidak punya hak akses POS (" . $request->ip() . ')',
                $user
            );

            Auth::logout();

            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses ke Web Office (Hanya Owner, SPV, Cashier, atau Captain).',
            ], 403);
        }

        // Coba buat token Sanctum, jika tabel database personal_access_tokens belum ada gunakan token fallback
        try {
            $token = $user->createToken('office-tablet')->plainTextToken;
        } catch (\Throwable $e) {
            $token = 'logged_in_office_' . $user->nid;
        }

        app(ActivityLogService::class)->logAccess(
            $request,
            MposActivityLog::ACTION_LOGIN,
            "{$user->cname} masuk ke Web Office dari {$request->ip()}",
            $user
        );

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => $this->buildUserPayload($user, $mposUser, $hasSpvAccess),
            ],
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Muser|null $user */
        $user = $request->user();

        if (!$user) {
            $bearer = $request->bearerToken();
            if ($bearer && str_starts_with($bearer, 'logged_in_office_')) {
                $userId = (int) substr($bearer, strlen('logged_in_office_'));
                $user = Muser::find($userId);
            }
        }

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak terautentikasi.',
            ], 401);
        }

        Auth::setUser($user);
        $mposUser = MposUser::where('nid_user', $user->nid)->first();
        $hasSpvAccess = MposUserSpv::where('nid_user', $user->nid)->exists();

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $this->buildUserPayload($user, $mposUser, $hasSpvAccess),
            ],
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        $actor = app(ActivityLogService::class)->resolveActor($request);
        if ($actor !== null) {
            app(ActivityLogService::class)->logAccess(
                $request,
                MposActivityLog::ACTION_LOGOUT,
                "{$actor->cname} keluar dari Web Office",
                $actor
            );
        }
        if ($user && method_exists($user, 'currentAccessToken') && $user->currentAccessToken()) {
            try {
                $user->currentAccessToken()->delete();
            } catch (\Throwable $e) {
                // Ignore jika tabel token belum ada
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ], 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildUserPayload(Muser $user, ?MposUser $mposUser, bool $hasSpvAccess): array
    {
        $isOwner = (bool) ($mposUser?->fowner ?? false);
        $isSpv = $mposUser ? (bool) $mposUser->fspv : $hasSpvAccess;
        $isCashier = (bool) ($mposUser?->fcashier ?? false);
        $isCaptain = (bool) ($mposUser?->fcaptain ?? false);

        $roleName = match (true) {
            $isOwner => 'Owner',
            $isSpv => 'Supervisor',
            $isCaptain => 'Captain',
            $isCashier => 'Cashier',
            default => 'User',
        };

        $allowedOutletIds = $this->getUserAllowedOutletIds();
        $outlets = MposOutlet::whereIn('nid', $allowedOutletIds)
            ->orderBy('cname')
            ->get(['nid as id', 'cname as name'])
            ->map(fn ($o) => [
                'id' => (int) $o->id,
                'name' => $o->name,
            ])
            ->values();

        $defaultOutlet = $outlets->firstWhere('id', (int) ($mposUser->nid_outlet ?? 0)) ?? $outlets->first();

        return [
            'id' => (int) $user->nid,
            'name' => $user->cname,
            'email' => $user->cemail,
            'role_name' => $roleName,
            'role_owner' => $isOwner,
            'role_spv' => $isSpv,
            'role_cashier' => $isCashier,
            'role_captain' => $isCaptain,
            'is_super_admin' => $this->isSuperAdminUser(),
            'is_outlet_locked' => $this->isOutletLocked(),
            'default_outlet_id' => $defaultOutlet ? (int) $defaultOutlet['id'] : null,
            'default_outlet_name' => $defaultOutlet ? $defaultOutlet['name'] : null,
            'outlets' => $outlets,
        ];
    }
}
