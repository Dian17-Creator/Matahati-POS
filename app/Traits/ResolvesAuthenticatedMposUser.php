<?php

namespace App\Traits;

use App\Models\MposUser;
use App\Models\MposUserSpv;
use App\Models\Muser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait ResolvesAuthenticatedMposUser
{
    /**
     * Resolve user POS dan status akses SPV dari request API.
     *
     * @return array{mposUser: ?MposUser, hasSpvAccess: bool}
     */
    protected function resolveAuthenticatedMposUser(Request $request): array
    {
        $authUser = $request->user() ?? Auth::user();

        if (! $authUser) {
            $bearer = $request->bearerToken();
            if ($bearer && str_starts_with($bearer, 'logged_in_')) {
                $userId = (int) substr($bearer, strlen('logged_in_'));
                $authUser = Muser::find($userId);
            }
        }

        if (! $authUser) {
            return ['mposUser' => null, 'hasSpvAccess' => false];
        }

        $userId = $authUser->nid ?? $authUser->id;

        return [
            'mposUser' => MposUser::where('nid_user', $userId)->first(),
            'hasSpvAccess' => MposUserSpv::where('nid_user', $userId)->exists(),
        ];
    }
}
