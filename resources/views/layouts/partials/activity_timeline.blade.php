{{-- Panel Activity Timeline (log aktivitas). Dibuka dari ikon di header; data dimuat dari ActivityTimelineController. --}}
<style>
    .activity-timeline-btn {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        border: 1px solid rgba(255, 255, 255, 0.55);
        background: rgba(255, 255, 255, 0.16);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.05rem;
        transition: background-color 0.2s ease;
    }

    .activity-timeline-btn:hover,
    .activity-timeline-btn:focus {
        background: rgba(255, 255, 255, 0.3);
        color: #ffffff;
    }

    #activityTimelinePanel {
        --bs-offcanvas-width: 400px;
        --bs-offcanvas-transition: transform 0.45s cubic-bezier(0.22, 0.61, 0.36, 1);
        box-shadow: -12px 0 32px rgba(15, 23, 42, 0.12);
    }

    /* Entri meluncur masuk bertahap saat daftar dimuat */
    @keyframes activity-item-in {
        from {
            opacity: 0;
            transform: translateX(24px);
        }

        to {
            opacity: 1;
            transform: translateX(0);
        }
    }

    @keyframes activity-detail-in {
        from {
            opacity: 0;
            transform: translateY(-6px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .activity-item {
        opacity: 0;
        animation: activity-item-in 0.45s cubic-bezier(0.22, 0.61, 0.36, 1) forwards;
    }

    .activity-detail-box {
        animation: activity-detail-in 0.25s ease-out;
    }

    @media (prefers-reduced-motion: reduce) {
        #activityTimelinePanel {
            --bs-offcanvas-transition: none;
        }

        .activity-item,
        .activity-detail-box {
            animation: none;
            opacity: 1;
        }
    }

    #activityTimelinePanel .offcanvas-title {
        font-weight: 700;
        color: #1e293b;
    }

    .activity-item {
        display: flex;
        gap: 12px;
        padding: 14px 4px;
        border-bottom: 1px solid #eef2f6;
    }

    .activity-item-icon {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
        font-size: 0.9rem;
    }

    .activity-tone-success { background: #22a559; }
    .activity-tone-danger { background: #dc3545; }
    .activity-tone-warning { background: #f59e0b; }
    .activity-tone-info { background: #0ea5e9; }

    .activity-item-title {
        font-weight: 600;
        color: #1e293b;
        font-size: 0.92rem;
        line-height: 1.3;
    }

    .activity-item-desc {
        color: #64748b;
        font-size: 0.8rem;
        margin-top: 2px;
        word-break: break-word;
    }

    .activity-item-time {
        color: #94a3b8;
        font-size: 0.74rem;
        margin-top: 4px;
        text-align: right;
    }

    .activity-detail-toggle {
        background: none;
        border: 0;
        padding: 0;
        color: #b63352;
        font-size: 0.78rem;
        font-weight: 600;
    }

    .activity-detail-box {
        margin-top: 8px;
        padding: 8px 10px;
        background: #f8fafc;
        border-radius: 8px;
        font-size: 0.78rem;
        color: #334155;
    }

    .activity-detail-box table {
        width: 100%;
    }

    .activity-detail-box th {
        font-weight: 600;
        color: #64748b;
        padding: 2px 6px 2px 0;
    }

    .activity-detail-box td {
        padding: 2px 6px 2px 0;
        vertical-align: top;
        word-break: break-word;
    }

    .activity-detail-item-name {
        font-weight: 700;
        margin-top: 6px;
    }
</style>

<div class="offcanvas offcanvas-end" tabindex="-1" id="activityTimelinePanel" aria-labelledby="activityTimelineLabel"
    data-list-url="{{ route('activity-timeline.index') }}">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="activityTimelineLabel">Activity Timeline</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup"></button>
    </div>
    <div class="offcanvas-body pt-0">
        <div data-timeline-list></div>
        <div class="text-center text-muted small py-4" data-timeline-status>Memuat aktivitas...</div>
        <div class="text-center py-2">
            <button type="button" class="btn btn-sm btn-outline-secondary d-none" data-timeline-more>Muat lebih banyak</button>
        </div>
    </div>
</div>

<script>
    (function () {
        const panel = document.getElementById('activityTimelinePanel');
        if (!panel) {
            return;
        }

        const listUrl = panel.dataset.listUrl;
        const list = panel.querySelector('[data-timeline-list]');
        const statusEl = panel.querySelector('[data-timeline-status]');
        const moreBtn = panel.querySelector('[data-timeline-more]');
        let nextBefore = null;
        let loading = false;

        function make(tag, className, text) {
            const node = document.createElement(tag);
            if (className) {
                node.className = className;
            }
            if (text !== undefined && text !== null) {
                node.textContent = text;
            }
            return node;
        }

        function display(value) {
            return value === null || value === undefined || value === '' ? '-' : String(value);
        }

        async function getJson(url) {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.json();
        }

        function renderDetails(box, data) {
            box.replaceChildren();

            if (data.fields.length) {
                const table = make('table');
                const head = make('tr');
                ['Field', 'Sebelum', 'Sesudah'].forEach(function (title) {
                    head.appendChild(make('th', '', title));
                });
                table.appendChild(head);
                data.fields.forEach(function (field) {
                    const row = make('tr');
                    row.appendChild(make('td', '', field.label));
                    row.appendChild(make('td', '', display(field.old)));
                    row.appendChild(make('td', '', display(field.new)));
                    table.appendChild(row);
                });
                box.appendChild(table);
            }

            data.items.forEach(function (item) {
                box.appendChild(make('div', 'activity-detail-item-name', item.name));
                const table = make('table');
                item.fields.forEach(function (field) {
                    const row = make('tr');
                    row.appendChild(make('td', '', field.label));
                    const changed = field.old !== field.new;
                    row.appendChild(make('td', '', changed ? display(field.old) + ' → ' + display(field.new) : display(field.new)));
                    table.appendChild(row);
                });
                box.appendChild(table);
            });

            if (!data.fields.length && !data.items.length) {
                box.appendChild(make('div', 'text-muted', 'Tidak ada rincian.'));
            }
        }

        function renderItem(item) {
            const row = make('div', 'activity-item');
            const icon = make('span', 'activity-item-icon activity-tone-' + item.tone);
            icon.appendChild(make('i', 'bi ' + item.icon));
            row.appendChild(icon);

            const body = make('div', 'flex-grow-1');
            body.appendChild(make('div', 'activity-item-title', item.title));
            body.appendChild(make('div', 'activity-item-desc', item.description));

            if (item.has_details) {
                const toggle = make('button', 'activity-detail-toggle mt-1', 'Lihat rincian');
                toggle.type = 'button';
                let box = null;
                toggle.addEventListener('click', async function () {
                    if (box) {
                        box.classList.toggle('d-none');
                        toggle.textContent = box.classList.contains('d-none') ? 'Lihat rincian' : 'Sembunyikan rincian';
                        return;
                    }
                    box = make('div', 'activity-detail-box', 'Memuat rincian...');
                    body.appendChild(box);
                    toggle.textContent = 'Sembunyikan rincian';
                    try {
                        const result = await getJson(listUrl + '/' + item.id);
                        renderDetails(box, result.data);
                    } catch (error) {
                        box.textContent = 'Gagal memuat rincian.';
                    }
                });
                body.appendChild(toggle);
            }

            const time = make('div', 'activity-item-time', item.time_human);
            time.title = item.time;
            body.appendChild(time);

            row.appendChild(body);
            return row;
        }

        async function load(reset) {
            if (loading) {
                return;
            }
            loading = true;

            if (reset) {
                list.replaceChildren();
                nextBefore = null;
            }
            statusEl.textContent = 'Memuat aktivitas...';
            statusEl.classList.remove('d-none');
            moreBtn.classList.add('d-none');

            try {
                const url = nextBefore ? listUrl + '?before=' + encodeURIComponent(nextBefore) : listUrl;
                const result = await getJson(url);
                result.data.items.forEach(function (item, index) {
                    const row = renderItem(item);
                    row.style.animationDelay = (Math.min(index, 12) * 45) + 'ms';
                    list.appendChild(row);
                });

                nextBefore = result.data.next_before;
                moreBtn.classList.toggle('d-none', !result.data.has_more);
                if (list.children.length === 0) {
                    statusEl.textContent = 'Belum ada aktivitas.';
                } else {
                    statusEl.classList.add('d-none');
                }
            } catch (error) {
                statusEl.textContent = 'Gagal memuat aktivitas.';
            } finally {
                loading = false;
            }
        }

        panel.addEventListener('show.bs.offcanvas', function () {
            load(true);
        });
        moreBtn.addEventListener('click', function () {
            load(false);
        });
    })();
</script>
