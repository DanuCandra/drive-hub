import { http, apiErrors, apiMessage } from './services/http';
import { notify } from './admin-notifications';
import { comparisonBadge, comparisonSummary } from './admin-return-comparison';
import {
    escapeTableText as escape,
    normalizeTemplateTable,
    templateTableControl,
    templateTableLanguage,
    templateTableLayout,
    templateTableResponsive,
} from './admin-datatables';

const dayFormat = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeZone: 'Asia/Jakarta',
});
const localDay = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' });
const clock = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});
const preciseClock = new Intl.DateTimeFormat('id-ID', {
    ...clock.resolvedOptions(),
    second: '2-digit',
});
const number = new Intl.NumberFormat('id-ID');
const dateLabel = (date) => dayFormat.format(new Date(date + 'T00:00:00+07:00'));
const duration = (minutes) =>
    minutes == null ? '—' : `${number.format(Math.floor(minutes / 60))} jam ${minutes % 60} menit`;

function reportTime(timestamp, serviceDate, precise = false) {
    if (!timestamp) return '—';
    const date = new Date(timestamp);
    const day = localDay.format(date);
    const time = escape((precise ? preciseClock : clock).format(date).replaceAll('.', ':'));
    return day === serviceDate
        ? time
        : `${time}<small class="d-block text-body-secondary">${escape(dateLabel(day))}</small>`;
}

const driverColumn = {
    data: 'driver',
    className: 'all',
    render: (driver, type) =>
        type === 'display'
            ? `<div class="d-flex flex-column"><span class="text-heading fw-medium">${escape(driver.name)}</span><small>${escape(driver.nik)}</small></div>`
            : driver.name,
};

const durationColumn = {
    data: 'duration_minutes',
    render: (value, type) =>
        type === 'display' ? `<span class="text-nowrap">${duration(value)}</span>` : value,
};

function visible(element, show) {
    element.hidden = !show;
    element.classList.toggle('d-none', !show);
}

function setupReportDownload(pane) {
    const button = pane.querySelector('[data-report-export]');
    if (!button) return () => {};

    const label = button.querySelector('span');
    let filters;
    let downloading = false;

    button.addEventListener('click', async () => {
        if (!filters || downloading) return;
        downloading = true;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        label.textContent = 'Menyiapkan Excel…';
        try {
            const { data, headers } = await http.get(button.dataset.reportExport, {
                params: filters,
                responseType: 'blob',
                timeout: 120000,
            });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(data);
            link.download =
                headers['content-disposition']?.match(/filename="?([^";]+)/)?.[1] ??
                'AST-DriveHub.xlsx';
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        } catch (error) {
            let message = apiMessage(error);
            if (error.response?.data instanceof Blob) {
                const payload = await error.response.data
                    .text()
                    .then(JSON.parse)
                    .catch(() => null);
                if (typeof payload?.message === 'string') message = payload.message;
            }
            notify('error', message);
        } finally {
            downloading = false;
            button.disabled = !filters;
            button.setAttribute('aria-busy', 'false');
            label.textContent = 'Unduh Excel';
        }
    });

    return (params) => {
        filters = params;
        button.disabled = downloading || !params;
    };
}

function setupReportTable(
    pane,
    url,
    columns,
    sortFields,
    readFilters,
    defaultOrder,
    onResult,
    searching = true,
) {
    const form = pane.querySelector('[data-report-filter]');
    const loading = pane.querySelector('[data-report-loading]');
    const errorPanel = pane.querySelector('[data-report-error]');
    const message = pane.querySelector('[data-report-message]');
    const wrapper = pane.querySelector('[data-report-table]');
    const total = pane.querySelector('[data-report-total]');
    const setDownloadFilters = setupReportDownload(pane);
    let filters = readFilters();
    let request;
    let loaded = false;
    visible(wrapper, true);

    const table = new window.DataTable(wrapper.querySelector('table'), {
        serverSide: true,
        processing: true,
        searching,
        searchDelay: 300,
        order: [defaultOrder],
        columns: [templateTableControl, ...columns],
        responsive: templateTableResponsive((row) => row.driver.name),
        layout: templateTableLayout('Cari Driver / NIK'),
        language: {
            ...templateTableLanguage,
            emptyTable: 'Tidak ada rekap yang sesuai.',
            zeroRecords: 'Tidak ada rekap yang sesuai.',
            aria: {
                ...templateTableLanguage.aria,
                orderable: 'Urutkan kolom',
                orderableReverse: 'Balik urutan kolom',
                orderableRemove: 'Hapus urutan kolom',
            },
        },
        drawCallback: () => normalizeTemplateTable(pane),
        async ajax(query, callback) {
            request?.abort();
            const current = new AbortController();
            request = current;
            pane.setAttribute('aria-busy', 'true');
            visible(loading, !loaded);
            visible(errorPanel, false);
            visible(wrapper, true);
            const order = query.order[0];
            const applied = {
                ...filters,
                q: query.search?.value.trim(),
                sort: sortFields[order?.column],
                direction: order?.dir,
            };
            setDownloadFilters(null);
            try {
                const { data } = await http.get(url, {
                    params: {
                        ...applied,
                        page: Math.floor(query.start / query.length) + 1,
                        per_page: query.length,
                    },
                    signal: current.signal,
                });
                if (current.signal.aborted) return;
                onResult?.(data.meta);
                setDownloadFilters(applied);
                total.textContent = duration(data.meta.duration_minutes);
                callback({
                    draw: query.draw,
                    data: data.data,
                    recordsTotal: data.meta.total,
                    recordsFiltered: data.meta.total,
                });
                loaded = true;
            } catch (reason) {
                if (current.signal.aborted) return;
                onResult?.(null);
                total.textContent = '—';
                message.textContent =
                    Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason);
                callback({ draw: query.draw, data: [], recordsTotal: 0, recordsFiltered: 0 });
                visible(wrapper, false);
                visible(errorPanel, true);
            } finally {
                if (request === current) {
                    visible(loading, false);
                    pane.setAttribute('aria-busy', 'false');
                }
            }
        },
    });
    function update() {
        filters = readFilters();
        table.ajax.reload();
    }
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        update();
    });
    pane.querySelector('[data-report-retry]').addEventListener('click', () => table.ajax.reload());
    return table;
}

const dailySortFields = [
    null,
    'service_date',
    'driver',
    'start_at',
    'end_at',
    'duration_minutes',
    'status',
];

function dailyColumns(detailUrl, showDriver = true) {
    const detailColumn = {
        data: 'id',
        orderable: false,
        searchable: false,
        className: 'all',
        render: (id, type) =>
            type === 'display'
                ? `<a class="btn btn-sm btn-label-primary" href="${escape(detailUrl.replace('__id__', encodeURIComponent(id)))}">Detail</a>`
                : id,
    };

    return [
        {
            data: 'service_date',
            render: (value, type) => (type === 'display' ? escape(dateLabel(value)) : value),
        },
        ...(showDriver ? [driverColumn] : []),
        ...['start_at', 'end_at'].map((key) => ({
            data: key,
            render: (value, type, row) =>
                type === 'display' ? reportTime(value, row.service_date) : value,
        })),
        durationColumn,
        {
            data: 'status',
            render: (value, type) => {
                const [tone, label] =
                    value === 'completed' ? ['success', 'Selesai'] : ['warning', 'Berjalan'];
                return type === 'display'
                    ? `<span class="badge bg-label-${tone}">${label}</span>`
                    : label;
            },
        },
        detailColumn,
    ];
}

function dateFilters(pane, initial = new URLSearchParams()) {
    const from = pane.querySelector('input[name="date_from"]');
    const to = pane.querySelector('input[name="date_to"]');
    from.value = initial.get('date_from') ?? from.defaultValue;
    to.value = initial.get('date_to') ?? to.defaultValue;
    if (!from.value || !to.value || to.value < from.value) {
        from.value = from.defaultValue;
        to.value = to.defaultValue;
    }
    to.min = from.value;
    from.addEventListener('change', () => {
        to.min = from.value;
        if (to.value && to.value < from.value) to.value = from.value;
    });
    return () => ({ date_from: from.value, date_to: to.value });
}

function setReportRange(url, { date_from, date_to }) {
    url.searchParams.set('date_from', date_from);
    url.searchParams.set('date_to', date_to);
}

export function initializeAttendanceReport() {
    const root = document.getElementById('admin-attendance-report');
    const dailyTab = document.getElementById('report-daily-tab');
    const dailyPane = document.getElementById('report-daily');
    const monthlyTab = document.getElementById('report-monthly-tab');
    const monthlyPane = document.getElementById('report-monthly');
    const initial = new URLSearchParams(window.location.search);
    const monthlyFilters = dateFilters(monthlyPane, initial);
    let monthly;
    let monthlyMeta;

    const daily = setupReportTable(
        dailyPane,
        root.dataset.dailyUrl,
        dailyColumns(root.dataset.detailUrl),
        dailySortFields,
        dateFilters(dailyPane),
        [1, 'desc'],
    );

    monthlyTab.addEventListener('shown.bs.tab', () => {
        if (monthly) {
            monthly.columns.adjust().responsive.recalc();
            return;
        }
        monthly = setupReportTable(
            monthlyPane,
            root.dataset.monthlyUrl,
            [
                driverColumn,
                {
                    data: 'work_days',
                    render: (value, type) =>
                        type === 'display' ? `${number.format(value)} hari` : value,
                },
                durationColumn,
                {
                    data: 'driver.id',
                    orderable: false,
                    searchable: false,
                    className: 'all',
                    render: (id, type) => {
                        if (type !== 'display') return id;
                        const url = new URL(
                            root.dataset.monthlyDetailUrl.replace('__id__', encodeURIComponent(id)),
                        );
                        setReportRange(url, monthlyMeta);
                        return `<a class="btn btn-sm btn-label-primary" href="${escape(url.href)}">Detail</a>`;
                    },
                },
            ],
            [null, 'driver', 'work_days', 'duration_minutes'],
            monthlyFilters,
            [1, 'asc'],
            (meta) => {
                monthlyMeta = meta;
                if (!meta) return;
                const url = new URL(window.location.href);
                url.searchParams.set('period', 'monthly');
                setReportRange(url, meta);
                window.history.replaceState(window.history.state, '', url);
            },
        );
    });
    dailyTab.addEventListener('shown.bs.tab', () => {
        daily.columns.adjust().responsive.recalc();
        const url = new URL(window.location.href);
        url.searchParams.delete('period');
        window.history.replaceState(window.history.state, '', url);
    });
    if (initial.get('period') === 'monthly')
        window.bootstrap.Tab.getOrCreateInstance(monthlyTab).show();
}

export function initializeMonthlyReportDetail() {
    const root = document.getElementById('admin-attendance-report-monthly-detail');
    const back = root.querySelector('[data-report-back]');
    const range = root.querySelector('[data-report-range]');
    const workDays = root.querySelector('[data-report-work-days]');
    const openDays = root.querySelector('[data-report-open-days]');
    const initial = new URLSearchParams(window.location.search);

    setupReportTable(
        root,
        root.dataset.url,
        dailyColumns(root.dataset.detailUrl, false),
        dailySortFields.filter((key) => key !== 'driver'),
        dateFilters(root, initial),
        [1, 'desc'],
        (meta) => {
            workDays.textContent = meta ? number.format(meta.work_days) : '—';
            openDays.textContent = meta ? number.format(meta.open_days) : '—';
            range.textContent = meta
                ? `${dateLabel(meta.date_from)} – ${dateLabel(meta.date_to)}`
                : '';
            if (!meta) return;
            const url = new URL(window.location.href);
            const backUrl = new URL(back.href);
            setReportRange(url, meta);
            setReportRange(backUrl, meta);
            window.history.replaceState(window.history.state, '', url);
            back.href = backUrl.href;
        },
        false,
    );
}

const phaseLabel = (phase) => (phase === 'return' ? 'Pulang' : 'Berangkat');
const noteText = (note) => escape(note).replace(/\r?\n/g, '<br>');
const emptyDetail = (message) => `<p class="text-body-secondary mb-0">${message}</p>`;

function reportRows(rows) {
    return `<dl class="d-grid gap-2 mb-0">${rows
        .filter(([, value]) => value !== null && value !== '')
        .map(
            ([label, value]) =>
                `<div class="d-flex flex-wrap justify-content-between column-gap-4"><dt class="fw-normal text-body-secondary">${label}</dt><dd class="mb-0 text-heading fw-medium text-break">${value}</dd></div>`,
        )
        .join('')}</dl>`;
}

function workTimeRows(sources, day, columns = ['actual', 'calculated', 'recognized']) {
    return [
        ['Jam masuk (WIB)', 'start_at'],
        ['Jam pulang (WIB)', 'end_at'],
        ['Durasi kerja', 'duration_minutes'],
    ]
        .map(
            ([label, key]) =>
                `<tr><th scope="row">${label}</th>${columns
                    .map((column) => {
                        const value = sources[column][key];
                        const formatted =
                            key === 'duration_minutes' ? duration(value) : reportTime(value, day);
                        return `<td${column === 'recognized' || column === 'after' ? ' class="fw-semibold text-heading"' : ''}>${formatted}</td>`;
                    })
                    .join('')}</tr>`,
        )
        .join('');
}

function eventTitle(event) {
    const names = {
        clock_in: 'Absen Masuk',
        clock_out: 'Absen Pulang',
        user_boarded: 'User naik',
        user_dropped_off: 'User turun',
    };
    return event.type === 'drive_in' ? `Drive In ${phaseLabel(event.phase)}` : names[event.type];
}

function gpsCoordinates(point) {
    return `${point.latitude.toFixed(7)}, ${point.longitude.toFixed(7)}`;
}

function reportTimeline(events, day) {
    if (!events.length) return emptyDetail('Belum ada kegiatan tercatat.');
    return `<ol class="timeline mb-0">${events
        .map((event, index) => {
            const title = eventTitle(event);
            const context = [event.actor.name, event.location_name]
                .filter(Boolean)
                .map(escape)
                .join(' · ');
            const point = event.gps;
            const id = `report-position-${index}`;
            return `<li class="timeline-item timeline-item-transparent pb-4"><span class="timeline-point timeline-point-${event.type === 'drive_in' ? 'info' : 'primary'}"></span>
            <div class="timeline-event"><div class="timeline-header d-flex justify-content-between flex-wrap gap-2 mb-1">
                <h6 class="mb-0">${title}</h6><span class="text-heading">${reportTime(event.recorded_at, day, true)}</span>
            </div>
            ${context ? `<p class="small text-body-secondary mb-0">${context}</p>` : ''}
            ${event.recorded_offline ? `<p class="small text-body-secondary mb-0">Tersinkron · Diterima ${reportTime(event.received_at, day, true)}</p>` : ''}
            ${point ? `<button class="btn btn-sm btn-text-secondary px-0 mt-1" data-bs-toggle="collapse" data-bs-target="#${id}" aria-controls="${id}" aria-expanded="false" aria-label="GPS ${title}" type="button"><i class="icon-base ti tabler-map-pin icon-16px me-1" aria-hidden="true"></i>GPS</button><div id="${id}" class="collapse text-body-secondary small"><p class="mb-1">${gpsCoordinates(point)}${point.accuracy_meters == null ? '' : ` · ±${escape(point.accuracy_meters)} m`}</p><button class="btn btn-sm btn-label-primary d-none" data-report-map-event="${escape(event.id)}" type="button" hidden>Tampilkan di peta</button></div>` : ''}
            </div></li>`;
        })
        .join('')}</ol>`;
}

function initializeReportMap(root, events, day, loadLibrary) {
    if (!events.some((event) => Object.hasOwn(event, 'gps'))) return;

    const panel = root.querySelector('[data-report-map-panel]');
    const container = panel.querySelector('[data-report-map]');
    const zoomHint = panel.querySelector('[data-report-map-zoom-hint]');
    const loading = panel.querySelector('[data-report-map-loading]');
    const error = panel.querySelector('[data-report-map-error]');
    const groups = new Map();
    for (const event of events) {
        if (!event.gps) continue;
        const { latitude, longitude } = event.gps;
        const key = `${latitude},${longitude}`;
        if (!groups.has(key)) groups.set(key, { position: [latitude, longitude], events: [] });
        groups.get(key).events.push(event);
    }

    visible(panel, true);
    if (!groups.size) {
        visible(panel.querySelector('[data-report-map-empty]'), true);
        return;
    }

    let map;
    let tiles;
    container.addEventListener(
        'wheel',
        (event) => {
            if (event.ctrlKey || event.metaKey) map?.scrollWheelZoom.enable();
            else map?.scrollWheelZoom.disable();
        },
        { capture: true, passive: true },
    );
    async function load() {
        visible(error, false);
        if (map) {
            tiles.redraw();
            return;
        }

        panel.setAttribute('aria-busy', 'true');
        visible(loading, true);
        try {
            await loadLibrary();
            const L = window.L;
            visible(container, true);
            map = L.map(container, { scrollWheelZoom: false });
            map.fitBounds(
                [...groups.values()].map((group) => group.position),
                {
                    padding: [38, 38],
                    maxZoom: 17,
                },
            );
            tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution:
                    '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            });
            tiles.on('tileerror', () => visible(error, true)).addTo(map);

            const markerByEvent = new Map();
            let markerNumber = 0;
            for (const group of groups.values()) {
                markerNumber += 1;
                const label = group.events.map(eventTitle).join(', ');
                const details = group.events
                    .map((event, index) => {
                        const context = [event.location_name, event.actor.name]
                            .filter(Boolean)
                            .map(escape)
                            .join(' · ');
                        const accuracy = event.gps.accuracy_meters;
                        return `<div class="${index ? 'border-top pt-2 mt-2' : ''}">
                            <div class="d-flex flex-wrap justify-content-between align-items-baseline column-gap-2 fw-semibold">
                                <span>${eventTitle(event)}</span><span class="text-nowrap">${reportTime(event.recorded_at, day, true)} WIB</span>
                            </div>
                            ${context ? `<div class="mt-1">${context}</div>` : ''}
                            ${accuracy == null ? '' : `<div class="small">Akurasi GPS ±${escape(accuracy)} m</div>`}
                        </div>`;
                    })
                    .join('');
                const content = `<div class="report-map-point-details">${details}<div class="small border-top pt-2 mt-2">${gpsCoordinates(group.events[0].gps)}</div></div>`;
                const icon = L.divIcon({
                    className: '',
                    html: `<span class="badge rounded-pill bg-primary border border-white shadow-sm d-flex align-items-center justify-content-center w-100 h-100">${markerNumber}</span>`,
                    iconSize: [28, 28],
                    iconAnchor: [14, 14],
                    popupAnchor: [0, -14],
                    tooltipAnchor: [0, -14],
                });
                const marker = L.marker(group.position, { icon, alt: label }).addTo(map);
                marker.getElement().setAttribute('aria-label', label);
                const preview = L.tooltip({ direction: 'auto', opacity: 1 }).setContent(content);
                marker.bindPopup(content, { maxWidth: 320, maxHeight: 300 });
                marker.on('mouseover', () => {
                    if (!marker.isPopupOpen()) preview.setLatLng(marker.getLatLng()).addTo(map);
                });
                marker.on('mouseout popupopen', () => preview.remove());
                group.events.forEach((event) => markerByEvent.set(event.id, marker));
            }

            root.querySelectorAll('[data-report-map-event]').forEach((button) => {
                const marker = markerByEvent.get(button.dataset.reportMapEvent);
                if (!marker) return;
                visible(button, true);
                button.addEventListener('click', () => {
                    container.scrollIntoView({ block: 'center' });
                    map.panTo(marker.getLatLng());
                    marker.openPopup();
                    marker.getElement().focus({ preventScroll: true });
                });
            });
            visible(zoomHint, true);
        } catch {
            map?.remove();
            map = undefined;
            visible(container, false);
            visible(error, true);
        } finally {
            visible(loading, false);
            panel.setAttribute('aria-busy', 'false');
        }
    }

    panel.querySelector('[data-report-map-retry]').addEventListener('click', () => void load());
    void load();
}

function reportServices(services, day) {
    if (!services.length) return emptyDetail('Belum ada pengantaran.');
    return services
        .map((service, index) => {
            const vehicle = [service.vehicle.brand, service.vehicle.model]
                .filter(Boolean)
                .join(' ');
            const approval = service.boarding_exception;
            return `<div${index ? ' class="border-top mt-4 pt-4"' : ''}>
            <h6 class="text-heading mb-3">${phaseLabel(service.phase)}</h6>
            ${reportRows([
                ['User', escape(service.user.name)],
                [
                    'Kendaraan',
                    [vehicle, service.vehicle.plate_number].filter(Boolean).map(escape).join(' · '),
                ],
                ['Kelompok layanan', escape(service.mess_name || service.origin_type)],
                [
                    'Rencana berangkat',
                    service.planned_departure_at
                        ? reportTime(service.planned_departure_at, day)
                        : null,
                ],
                ['Jadwal jemput', service.pickup_at ? reportTime(service.pickup_at, day) : null],
                ['Drive In', service.drive_in_at ? null : 'Belum tercatat'],
                ...(service.phase === 'return'
                    ? [['Konfirmasi turun', service.dropped_off_at ? null : 'Belum tercatat']]
                    : [['Konfirmasi naik', service.boarded_at ? null : 'Belum tercatat']]),
            ])}
            ${approval ? `<div class="mt-3"><span class="badge bg-label-info">Pengecualian disahkan</span><p class="small text-body-secondary mb-1 mt-2">${escape(approval.approved_by)} · ${reportTime(approval.approved_at, day)}</p>${approval.reason ? `<p class="mb-0 text-break">${noteText(approval.reason)}</p>` : ''}</div>` : ''}
        </div>`;
        })
        .join('');
}

function reportReturn(comparison, service, day) {
    const minutes = (value) => (value == null ? null : `${number.format(value)} menit`);
    const pending = comparison.status === 'pending' || comparison.status === 'pending_late';
    const mismatch = !pending && comparison.reason === 'missing_standard' && service?.mess_name;
    const summary = comparisonSummary(comparison);
    return (
        reportRows([
            ['MESS layanan', mismatch ? escape(service.mess_name) : null],
            [
                pending ? 'Perkiraan lokasi absen' : 'Lokasi Absen Pulang',
                escape(comparison.destination_name),
            ],
            [
                'Target tiba di AST',
                comparison.target_arrival_at ? reportTime(comparison.target_arrival_at, day) : null,
            ],
            [
                'Standar perjalanan',
                comparison.basis === 'AST' ? minutes(comparison.standard_minutes) : null,
            ],
            ['Jeda sejak User turun', minutes(comparison.actual_minutes)],
            [
                'Selisih dari target',
                comparison.basis === 'AST' && comparison.deviation_minutes !== null
                    ? `${comparison.deviation_minutes > 0 ? '+' : ''}${number.format(comparison.deviation_minutes)} menit`
                    : null,
            ],
            ['Keterlambatan berjalan', pending && summary ? escape(summary) : null],
        ]) +
        (mismatch
            ? '<p class="text-body-secondary small mt-3 mb-0">Lokasi Absen Pulang berbeda dari MESS layanan.</p>'
            : '')
    );
}

function reportEarly(request, day) {
    const status =
        {
            pending: 'Menunggu verifikasi',
            approved: 'Disetujui',
            rejected: 'Ditolak',
            cancelled: 'Dibatalkan',
        }[request.status] ?? 'Menunggu verifikasi';
    return (
        reportRows([
            ['Status', status],
            ['Jam yang diajukan', reportTime(request.requested_start_at, day)],
            ['Diajukan pada', reportTime(request.requested_at, day, true)],
            [
                'Jam yang disetujui',
                request.approved_start_at ? reportTime(request.approved_start_at, day) : null,
            ],
            ['Pemeriksa', escape(request.reviewed_by)],
            ['Diperiksa pada', request.reviewed_at ? reportTime(request.reviewed_at, day) : null],
        ]) +
        (request.driver_note
            ? `<p class="mt-3 mb-0 text-break">${noteText(request.driver_note)}</p>`
            : '') +
        (request.review_notes
            ? `<p class="mt-2 mb-0 text-break"><span class="text-body-secondary">Catatan pemeriksa</span> ${noteText(request.review_notes)}</p>`
            : '')
    );
}

function reportComments(entries, day) {
    return entries
        .map(
            (entry, index) => `<div${index ? ' class="border-top mt-3 pt-3"' : ''}>
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-1"><span class="fw-medium">${entry.phase ? phaseLabel(entry.phase) : entry.action === 'accepted_as_reasonable' ? 'Ditandai wajar' : 'Dibuka kembali'}</span><small class="text-body-secondary">${reportTime(entry.created_at ?? entry.reviewed_at, day)}</small></div>
        ${entry.author ? `<p class="text-body-secondary small mb-1">${escape(entry.author)}</p>` : ''}
        ${entry.body || entry.notes ? `<p class="mb-0 text-break">${noteText(entry.body || entry.notes)}</p>` : ''}
    </div>`,
        )
        .join('');
}

function reportRevisions(revisions, day) {
    return revisions
        .map(
            (revision, index) => `<div${index ? ' class="border-top mt-4 pt-4"' : ''}>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><span class="fw-medium">${escape(revision.author || 'Koreksi jam')}</span><small class="text-body-secondary">${reportTime(revision.revised_at, day)}</small></div>
        <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th scope="col">Keterangan</th><th scope="col">Sebelum</th><th scope="col">Sesudah</th></tr></thead><tbody>${workTimeRows(revision, day, ['before', 'after'])}</tbody></table></div>
        ${revision.notes ? `<p class="mb-0 mt-3 text-break">${noteText(revision.notes)}</p>` : ''}
    </div>`,
        )
        .join('');
}

export async function initializeAttendanceReportDetail(loadMapLibrary) {
    const root = document.getElementById('admin-attendance-report-detail');
    const field = (key) => root.querySelector(`[data-report-detail-value="${key}"]`);
    const back = root.querySelector('[data-report-back]');
    const returnPath = new URL(back.href);
    if (document.referrer && window.history.length > 1) {
        const previous = new URL(document.referrer);
        const monthlyPath = `${returnPath.pathname}/monthly/`;
        const fromMonthly =
            previous.pathname.startsWith(monthlyPath) &&
            /^\d+$/.test(previous.pathname.slice(monthlyPath.length));
        if (
            previous.origin === returnPath.origin &&
            (previous.pathname === returnPath.pathname || fromMonthly)
        ) {
            if (fromMonthly) {
                back.href = previous.href;
                back.querySelector('span').textContent = 'Kembali ke Rekap Bulanan';
            }
            back.addEventListener('click', (event) => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                window.history.back();
            });
        }
    }

    function state(value) {
        root.querySelectorAll('[data-report-detail-state]').forEach((element) => {
            visible(element, element.dataset.reportDetailState === value);
        });
    }

    function renderSection(key, content) {
        visible(root.querySelector(`[data-report-section="${key}"]`), Boolean(content));
        field(key).innerHTML = content;
    }

    async function load() {
        root.setAttribute('aria-busy', 'true');
        state('loading');
        try {
            const { data: response } = await http.get(root.dataset.url);
            const report = response.data;
            const day = report.service_date;
            const start = reportTime(report.start_at, day);
            const end = reportTime(report.end_at, day);
            field('driver').textContent = report.driver.name;
            field('nik').textContent = report.driver.nik;
            field('date').dateTime = day;
            field('date').textContent = dateLabel(day);
            const completed = report.status === 'completed';
            field('status').className = `badge bg-label-${completed ? 'success' : 'warning'}`;
            field('status').textContent = completed ? 'Selesai' : 'Berjalan';
            field('start').innerHTML = start;
            field('end').innerHTML = end;
            field('duration').textContent = duration(report.duration_minutes);
            field('times').innerHTML = workTimeRows(report.times, day);
            field('timeline').innerHTML = reportTimeline(report.timeline, day);
            field('services').innerHTML = reportServices(report.services, day);
            const comparison = report.return_comparison;
            field('return-status').innerHTML = comparisonBadge(comparison, { showSummary: false });
            renderSection(
                'return',
                comparison.dropoff_at || comparison.clock_out_at
                    ? reportReturn(
                          comparison,
                          report.services.find((service) => service.phase === 'return'),
                          day,
                      )
                    : '',
            );
            renderSection(
                'early',
                report.early_request ? reportEarly(report.early_request, day) : '',
            );
            renderSection('notes', reportComments(report.notes, day));
            renderSection('reviews', reportComments(report.reviews, day));
            renderSection('revisions', reportRevisions(report.revisions, day));
            state('ready');
            initializeReportMap(root, report.timeline, day, loadMapLibrary);
        } catch (reason) {
            root.querySelector('[data-report-detail-error]').textContent = apiMessage(reason);
            state('error');
        } finally {
            root.setAttribute('aria-busy', 'false');
        }
    }

    root.querySelector('[data-report-detail-retry]').addEventListener('click', () => void load());
    await load();
}
