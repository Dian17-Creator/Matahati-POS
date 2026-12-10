@extends('layouts.app')

@section('title', 'Pengaturan / Peta Fitur')

@push('styles')
<style>
    .fm-hero { background: linear-gradient(110deg, #b63352 40%, #e04a70 100%); color: #fff; border-radius: 1rem; padding: 1.5rem 2rem; box-shadow: 0 .5rem 1.25rem rgba(182, 51, 82, .25); }
    .fm-module { border: 1px solid #f3e3e7; border-radius: .9rem; background: #fff; box-shadow: 0 .15rem .6rem rgba(0, 0, 0, .04); margin-bottom: 1.25rem; }
    .fm-module-head { padding: .9rem 1.25rem; border-bottom: 1px solid #f7ecee; display: flex; align-items: center; gap: .6rem; }
    .fm-module-head i { color: #b63352; font-size: 1.2rem; }
    .fm-feature { padding: .85rem 1.25rem; border-bottom: 1px solid #f9f1f3; display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; }
    .fm-feature:last-child { border-bottom: 0; }
    .fm-name { font-weight: 600; color: #3b1c25; }
    .fm-desc { color: #6b6b6b; font-size: .875rem; }
    .fm-note { color: #9a6400; font-size: .8rem; }
    .fm-howto-toggle { display: inline-block; margin-top: .3rem; font-size: .8rem; font-weight: 600; color: #b63352; text-decoration: none; }
    .fm-howto-toggle:hover { text-decoration: underline; }
    .fm-howto { margin-top: .5rem; padding: .75rem 1rem .75rem 2rem; background: #fdf4f6; border-radius: .6rem; font-size: .85rem; color: #4a2a33; }
    .fm-howto li { margin-bottom: .25rem; }
    .fm-badge { display: inline-block; font-size: .72rem; font-weight: 600; padding: .2rem .6rem; border-radius: 999px; margin-right: .25rem; }
    .fm-badge.back_office { background: #e4eefc; color: #1d5bb5; }
    .fm-badge.pos_android { background: #e3f6ec; color: #17794a; }
    .fm-badge.office_app { background: #f1e8fb; color: #6b32a8; }
    .fm-badge.owner { background: #fde4e9; color: #a3213e; }
    .fm-filter-btn.active { background: #b63352; color: #fff; border-color: #b63352; }
</style>
@endpush

@section('content')
<div class="container-fluid py-2">
    <div class="fm-hero d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h3 class="mb-0 fw-bold">Peta Fitur</h3>
            <div class="opacity-75">Semua fitur Back Office yang tersedia untuk level akses Anda.</div>
        </div>
        <div class="text-end">
            <span class="badge bg-light text-dark fs-6" id="fmCount">{{ $totalFeatures }} fitur</span>
            @if($isCashierLevel)
                <div class="small opacity-75 mt-2">Level Kasir: halaman web hanya dapat dilihat (read-only).</div>
            @endif
        </div>
    </div>

    @php $showPlatforms = count($platforms) > 1; @endphp
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <input type="search" id="fmSearch" class="form-control flex-grow-1" style="min-width: 220px;" placeholder="Cari fitur...">
        @if($showPlatforms)
            <button type="button" class="btn btn-outline-secondary btn-sm fm-filter-btn active" data-platform="">Semua</button>
            @foreach($platforms as $platformKey => $platformLabel)
                <button type="button" class="btn btn-outline-secondary btn-sm fm-filter-btn" data-platform="{{ $platformKey }}">{{ $platformLabel }}</button>
            @endforeach
        @endif
    </div>

    @foreach($modules as $module)
    <div class="fm-module" data-module>
        <div class="fm-module-head">
            <i class="bi {{ $module['icon'] }}"></i>
            <h5 class="mb-0 fw-semibold">{{ $module['title'] }}</h5>
        </div>
        @foreach($module['features'] as $feature)
        <div class="fm-feature"
             data-feature
             data-platforms="{{ implode(' ', $feature['platforms']) }}"
             data-text="{{ \Illuminate\Support\Str::lower($feature['name'].' '.$feature['description'].' '.implode(' ', $feature['howto'] ?? [])) }}">
            <div class="flex-grow-1">
                <div class="fm-name">{{ $feature['name'] }}</div>
                <div class="fm-desc">{{ $feature['description'] }}</div>
                @if(!empty($feature['note']))
                    <div class="fm-note"><i class="bi bi-info-circle"></i> {{ $feature['note'] }}</div>
                @endif
                @if(!empty($feature['howto']))
                    <a class="fm-howto-toggle" data-bs-toggle="collapse" href="#howto-{{ $loop->parent->index }}-{{ $loop->index }}" role="button" aria-expanded="false">
                        <i class="bi bi-lightbulb"></i> Cara cepat
                    </a>
                    <div class="collapse fm-howto" id="howto-{{ $loop->parent->index }}-{{ $loop->index }}">
                        <ol class="mb-0">
                            @foreach($feature['howto'] as $step)
                                <li>{{ $step }}</li>
                            @endforeach
                        </ol>
                    </div>
                @endif
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div>
                    @if($showPlatforms)
                        @foreach($feature['platforms'] as $platformKey)
                            <span class="fm-badge {{ $platformKey }}">{{ $platforms[$platformKey] ?? $platformKey }}</span>
                        @endforeach
                    @endif
                    @if(($feature['access'] ?? 'all') === 'owner')
                        <span class="fm-badge owner">Owner</span>
                    @endif
                </div>
                @if($feature['url'])
                    <a href="{{ $feature['url'] }}" class="btn btn-sm btn-outline-danger">Buka</a>
                @else
                    <span class="small text-muted">Di aplikasi</span>
                @endif
            </div>
        </div>
        @endforeach
    </div>
    @endforeach

    <div class="text-center text-muted py-5 d-none" id="fmEmpty">Tidak ada fitur yang cocok.</div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const search = document.getElementById('fmSearch');
        const buttons = document.querySelectorAll('.fm-filter-btn');
        const features = document.querySelectorAll('[data-feature]');
        const modules = document.querySelectorAll('[data-module]');
        const counter = document.getElementById('fmCount');
        const empty = document.getElementById('fmEmpty');
        let platform = '';

        function apply() {
            const keyword = search.value.trim().toLowerCase();
            let visible = 0;

            features.forEach(function (el) {
                const matchPlatform = platform === '' || el.dataset.platforms.split(' ').includes(platform);
                const matchText = keyword === '' || el.dataset.text.includes(keyword);
                const show = matchPlatform && matchText;
                el.classList.toggle('d-none', !show);
                if (show) { visible++; }
            });

            modules.forEach(function (module) {
                module.classList.toggle('d-none', module.querySelectorAll('[data-feature]:not(.d-none)').length === 0);
            });

            counter.textContent = visible + ' fitur';
            empty.classList.toggle('d-none', visible !== 0);
        }

        search.addEventListener('input', apply);
        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                buttons.forEach(function (b) { b.classList.remove('active'); });
                button.classList.add('active');
                platform = button.dataset.platform;
                apply();
            });
        });
    })();
</script>
@endpush
