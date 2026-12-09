<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class AboutController extends Controller
{
    /**
     * Halaman Tentang Aplikasi: versi saat ini dan catatan perubahan per versi.
     */
    public function index(): View
    {
        $currentVersion = trim((string) @file_get_contents(base_path('VERSION'))) ?: '-';

        /** @var array<int, array{version: string, date: string, changes: array<string, array<int, string>>}> $releases */
        $releases = require resource_path('changelog.php');

        return view('settings.about', compact('currentVersion', 'releases'));
    }
}
