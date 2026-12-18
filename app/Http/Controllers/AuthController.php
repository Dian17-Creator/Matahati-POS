<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\MposActivityLog;
use App\Models\MposUser;
use App\Services\ActivityLogService;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'cemail' => ['required', 'email'],
            'cpassword' => ['required'],
        ]);

        if (Auth::attempt(['cemail' => $request->cemail, 'password' => $request->cpassword])) {
            $user = Auth::user();
            
            // Check mpos_user or mpos_user_spv
            $mposUser = MposUser::where('nid_user', $user->nid)->first();
            $hasSpvAccess = \App\Models\MposUserSpv::where('nid_user', $user->nid)->exists();

            if (($mposUser && ($mposUser->fowner || $mposUser->fspv || $mposUser->fcashier || $mposUser->fcaptain)) || $hasSpvAccess) {
                $request->session()->regenerate();
                app(ActivityLogService::class)->logAccess(
                    $request,
                    MposActivityLog::ACTION_LOGIN,
                    "{$user->name} masuk ke Web Backoffice dari {$request->ip()}",
                    $user
                );

                return redirect()->intended('dashboard');
            }

            // If not authorized
            app(ActivityLogService::class)->logAccess(
                $request,
                MposActivityLog::ACTION_LOGIN_FAILED,
                "{$user->name} ditolak masuk ke Web Backoffice: tidak punya hak akses POS (" . $request->ip() . ')',
                $user
            );

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'cemail' => 'Anda tidak memiliki hak akses ke POS (Hanya Owner, SPV, Cashier, atau Captain).',
            ]);
        }

        app(ActivityLogService::class)->logAccess(
            $request,
            MposActivityLog::ACTION_LOGIN_FAILED,
            "Percobaan masuk ke Web Backoffice gagal untuk {$request->cemail} dari {$request->ip()}",
            null,
            (string) $request->cemail
        );

        return back()->withErrors([
            'cemail' => 'Email atau password salah.',
        ]);
    }

    public function logout(Request $request)
    {
        $user = Auth::user();
        if ($user !== null) {
            app(ActivityLogService::class)->logAccess(
                $request,
                MposActivityLog::ACTION_LOGOUT,
                "{$user->name} keluar dari Web Backoffice",
                $user
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
