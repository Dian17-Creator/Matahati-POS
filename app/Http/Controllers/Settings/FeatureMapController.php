<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

class FeatureMapController extends Controller
{
    /**
     * Peta Fitur: daftar fitur yang tampil sesuai level akses user yang login.
     */
    public function index(): View
    {
        $user = auth()->user();
        $isOwnerLevel = (bool) $user?->isOwnerLevel();
        $isCashierLevel = (bool) $user?->isCashierLevel();

        $enabledPlatforms = config('feature_map.enabled_platforms', []);
        $platforms = array_intersect_key(config('feature_map.platforms', []), array_flip($enabledPlatforms));
        $modules = [];

        foreach (config('feature_map.modules', []) as $module) {
            $features = [];

            foreach ($module['features'] as $feature) {
                $feature['platforms'] = array_values(array_intersect($feature['platforms'], $enabledPlatforms));

                if ($feature['platforms'] === []) {
                    continue;
                }

                if (($feature['access'] ?? 'all') === 'owner' && ! $isOwnerLevel) {
                    continue;
                }

                $routeName = $feature['route'] ?? null;
                $feature['url'] = $routeName !== null && Route::has($routeName)
                    ? route($routeName, $feature['route_params'] ?? [])
                    : null;

                $features[] = $feature;
            }

            if ($features === []) {
                continue;
            }

            $module['features'] = $features;
            $modules[] = $module;
        }

        $totalFeatures = array_sum(array_map(fn (array $module): int => count($module['features']), $modules));

        return view('settings.feature-map', compact('modules', 'platforms', 'isOwnerLevel', 'isCashierLevel', 'totalFeatures'));
    }
}
