<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictReportUser
{
    /**
     * Route names outside the report menu that a Report user may still use.
     *
     * @var array<int, string>
     */
    private const ALLOWED_ROUTES = [
        'logout',
        'switch-outlet',
        'profile',
        'profile.update',
        'profile.password',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if (! $user || ! method_exists($user, 'isReportLevel') || ! $user->isReportLevel()) {
            return $next($request);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');

        if (in_array($routeName, self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        $isReadMethod = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        $isReportRoute = str_starts_with($routeName, 'reports.') && ! str_ends_with($routeName, '.import');

        if ($isReadMethod && $isReportRoute) {
            return $next($request);
        }

        $message = 'Akses ditolak. Level Laporan hanya dapat mengakses menu Laporan.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 403);
        }

        if ($isReadMethod) {
            return redirect()->route('reports.sales-detail');
        }

        abort(403, $message);
    }
}
