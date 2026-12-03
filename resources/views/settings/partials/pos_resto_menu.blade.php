<div class="card olsera-panel-card">
    <div class="card-header bg-white fw-semibold small text-muted py-2 d-flex align-items-center justify-content-between">
        <span>Menu</span>
    </div>
    <div class="list-group list-group-flush">
        <a href="{{ route('settings.pos.resto.layout') }}"
            class="list-group-item list-group-item-action border-0 py-2 px-3 {{ request()->routeIs('settings.pos.resto.layout*') ? 'fw-semibold' : '' }}"
            @if(request()->routeIs('settings.pos.resto.layout*')) style="background-color: #fff1f2; color: #b63352;" @endif>
            Denah Restoran
        </a>
    </div>
</div>
