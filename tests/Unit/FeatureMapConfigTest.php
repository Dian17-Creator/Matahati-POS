<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FeatureMapConfigTest extends TestCase
{
    public function test_every_feature_route_exists_and_uses_known_values(): void
    {
        $platforms = array_keys(config('feature_map.platforms'));
        $this->assertNotEmpty(config('feature_map.modules'));

        foreach (config('feature_map.modules') as $module) {
            foreach ($module['features'] as $feature) {
                $label = $module['key'].' / '.$feature['name'];

                $this->assertContains($feature['access'], ['all', 'owner'], "Akses tidak dikenal: {$label}");
                $this->assertNotEmpty($feature['platforms'], "Platform kosong: {$label}");
                $this->assertSame([], array_diff($feature['platforms'], $platforms), "Platform tidak dikenal: {$label}");

                if (($feature['route'] ?? null) !== null) {
                    $this->assertTrue(Route::has($feature['route']), "Route tidak ada: {$label} ({$feature['route']})");
                }
            }
        }
    }
}
