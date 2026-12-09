@extends('layouts.app')

@section('title', 'Pengaturan / Tentang Aplikasi')

@push('styles')
<style>
    .about-hero {
        background: linear-gradient(110deg, #b63352 40%, #e04a70 100%);
        color: #fff;
        border-radius: 1rem;
        padding: 1.75rem 2rem;
        box-shadow: 0 .5rem 1.25rem rgba(182, 51, 82, .25);
    }
    .about-hero .about-logo {
        width: 56px; height: 56px; border-radius: 1rem;
        background: rgba(255, 255, 255, .18);
        display: flex; align-items: center; justify-content: center;
        font-size: 1.6rem;
    }
    .about-version-pill {
        background: rgba(255, 255, 255, .2);
        border: 1px solid rgba(255, 255, 255, .45);
        border-radius: 999px;
        padding: .45rem 1.1rem;
        font-weight: 600;
        letter-spacing: .02em;
    }
    .release-timeline { position: relative; padding-left: 2rem; }
    .release-timeline::before {
        content: ''; position: absolute; left: .55rem; top: .6rem; bottom: .6rem;
        width: 2px; background: #f0d3da;
    }
    .release-item { position: relative; margin-bottom: 1.25rem; }
    .release-item::before {
        content: ''; position: absolute; left: -1.78rem; top: 1.2rem;
        width: 14px; height: 14px; border-radius: 50%;
        background: #fff; border: 3px solid #d98ba0;
    }
    .release-item.is-latest::before { border-color: #b63352; background: #b63352; box-shadow: 0 0 0 4px rgba(182, 51, 82, .18); }
    .release-card { border: 1px solid #f3e3e7; border-radius: .9rem; background: #fff; box-shadow: 0 .15rem .6rem rgba(0, 0, 0, .04); }
    .release-item.is-latest .release-card { border-color: #e9b7c3; }
    .release-card .release-head { padding: 1rem 1.25rem; border-bottom: 1px solid #f7ecee; display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; }
    .release-card .release-body { padding: 1rem 1.25rem .4rem; }
    .release-version { font-size: 1.15rem; font-weight: 700; color: #7c1f37; }
    .release-date { color: #8a8a8a; font-size: .875rem; }
    .change-tag { display: inline-block; font-size: .75rem; font-weight: 700; padding: .2rem .65rem; border-radius: 999px; margin-bottom: .45rem; }
    .change-tag.tag-baru { background: #e3f6ec; color: #17794a; }
    .change-tag.tag-ubah { background: #fff1d6; color: #9a6400; }
    .change-tag.tag-perbaiki { background: #e4eefc; color: #1d5bb5; }
    .change-list { margin: 0 0 1rem; padding-left: 1.15rem; }
    .change-list li { margin-bottom: .3rem; color: #3b3b3b; }
</style>
@endpush

@section('content')
<div class="container-fluid py-2">
    <div class="about-hero d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div class="d-flex align-items-center gap-3">
            <div class="about-logo"><i class="bi bi-shop"></i></div>
            <div>
                <h3 class="mb-0 fw-bold">Matahati POS</h3>
                <div class="opacity-75">Sistem kasir dan manajemen outlet</div>
            </div>
        </div>
        <div class="text-end">
            <span class="about-version-pill">Versi {{ $currentVersion }}</span>
            @if(!empty($releases))
            <div class="small opacity-75 mt-2">Rilis terakhir {{ \Carbon\Carbon::parse($releases[0]['date'])->locale('id')->translatedFormat('d F Y') }}</div>
            @endif
        </div>
    </div>

    <div class="d-flex align-items-center gap-2 mb-3">
        <i class="bi bi-clock-history fs-5" style="color:#b63352;"></i>
        <h5 class="fw-semibold mb-0">Catatan Versi</h5>
    </div>

    <div class="release-timeline">
        @foreach($releases as $release)
        <div class="release-item {{ $loop->first ? 'is-latest' : '' }}">
            <div class="release-card">
                <div class="release-head">
                    <div class="d-flex align-items-center gap-2">
                        <span class="release-version">v{{ $release['version'] }}</span>
                        @if($loop->first)
                        <span class="badge rounded-pill" style="background:#b63352;">Terbaru</span>
                        @endif
                    </div>
                    <span class="release-date"><i class="bi bi-calendar3 me-1"></i>{{ \Carbon\Carbon::parse($release['date'])->locale('id')->translatedFormat('d F Y') }}</span>
                </div>
                <div class="release-body">
                    @foreach($release['changes'] as $label => $items)
                        @if(!empty($items))
                        <span class="change-tag tag-{{ \Illuminate\Support\Str::slug($label) }}">{{ $label }}</span>
                        <ul class="change-list">
                            @foreach($items as $item)
                            <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>
        @endforeach
    </div>
</div>
@endsection
