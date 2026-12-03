import { http, apiErrors, apiMessage } from './services/http';
import { comparisonBadge } from './admin-return-comparison';
import {
    templateTableLayout,
    templateTableResponsive,
    templateTableControl,
    templateTableLanguage,
    normalizeTemplateTable,
    escapeTableText as escape,
} from './admin-datatables';

export async function initializeAttendance() {
    const root = document.getElementById('admin-attendance');
    const form = document.getElementById('attendance-filters');
    const from = document.getElementById('attendance-from');
    const to = document.getElementById('attendance-to');
    const driver = document.getElementById('attendance-driver');
    const status = document.getElementById('attendance-status');
    const earlyStatus = document.getElementById('attendance-early-status');
    const defaults = { from: from.value, to: to.value };
    const readFilters = () => ({
        date_from: from.value,
        date_to: to.value,
        driver_id: driver.value,
        status: status.value,
        early_status: earlyStatus.value,
    });
    let filters = readFilters();
    let request = null,
        table,
        firstLoad,
        hasLoaded = false,
        hasOpenRows = false;
    const loaded = new Promise((resolve) => {
        firstLoad = resolve;
    });
    function visible(element, show) {
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }
    function message(id, text) {
        const element = document.getElementById(id);
        element.textContent = text;
        visible(element, !!text);
    }
    function state(value) {
        root.querySelectorAll('[data-attendance-state]').forEach((element) => {
            visible(
                element,
                element.dataset.attendanceState === value && (value !== 'loading' || !hasLoaded),
            );
        });
        root.querySelector('.card-datatable').classList.toggle('d-none', value === 'error');
        root.querySelector('tbody').style.visibility = value === 'loading' ? 'hidden' : '';
    }
    $(driver).select2({
        placeholder: 'Semua Driver',
        allowClear: true,
        width: '100%',
        maximumInputLength: 100,
        ajax: {
            delay: 250,
            data: (params) => ({ q: params.term ?? '', page: params.page ?? 1 }),
            transport: (params, success, failure) => {
                const controller = new AbortController();
                http.get(root.dataset.driversUrl, {
                    params: params.data,
                    signal: controller.signal,
                })
                    .then(({ data }) => {
                        message('attendance-options-error', '');
                        success(data);
                    })
                    .catch((error) => {
                        if (controller.signal.aborted) return;
                        message('attendance-options-error', apiMessage(error));
                        failure(error);
                    });
                return { abort: () => controller.abort() };
            },
            processResults: (response) => ({
                results: response.data,
                pagination: { more: response.meta.has_more },
            }),
        },
        language: {
            searching: () => 'Mencari…',
            loadingMore: () => 'Memuat…',
            noResults: () => 'Driver tidak ditemukan.',
            errorLoading: () => 'Driver belum dapat dimuat.',
            inputTooLong: () => 'Pencarian maksimal 100 karakter.',
        },
    });
    const localDate = (value) =>
        new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' }).format(new Date(value));
    const date = (value) =>
        new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            timeZone: 'Asia/Jakarta',
        }).format(new Date(value + 'T00:00:00+07:00'));
    const time = (value, serviceDate) => {
        if (!value) return '—';
        const formatted = new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .format(new Date(value))
            .replace('.', ':');
        return escape(
            formatted + (localDate(value) === serviceDate ? '' : ' · ' + date(localDate(value))),
        );
    };
    function attendanceTime(row, phase) {
        const effective = phase === 'in' ? row.start_at : row.end_at;
        const actual = phase === 'in' ? row.clock_in_at : row.clock_out_at;
        const officialLocation = phase === 'in' ? row.clock_in_location : row.clock_out_location;
        const locationStatus =
            phase === 'in' ? row.clock_in_location_status : row.clock_out_location_status;
        const location =
            officialLocation ??
            {
                outside: 'Di luar radius',
                uncertain: 'GPS belum akurat',
            }[locationStatus];
        const recognizedTime = time(effective, row.service_date);
        const actualTime = time(actual, row.service_date);
        return `<div class="d-flex flex-column"><span class="text-heading fw-medium">${recognizedTime}</span>${location ? `<small>${escape(location)}</small>` : ''}${actual && actualTime !== recognizedTime ? `<small class="text-body-secondary">Tercatat ${actualTime}</small>` : ''}</div>`;
    }
    table = new DataTable(root.querySelector('table'), {
        serverSide: true,
        processing: true,
        searchDelay: 300,
        pageLength: 10,
        order: [[1, 'desc']],
        stateSave: true,
        stateDuration: -1,
        stateSaveParams: (_settings, state) => {
            state.attendance = {
                scope: root.dataset.stateScope,
                filters,
                driverLabel: driver.selectedOptions[0]?.textContent,
            };
        },
        stateLoadParams: (_settings, state) => {
            const saved = state.attendance;
            if (saved?.scope !== root.dataset.stateScope || !saved.filters) return false;
            from.value = saved.filters.date_from;
            to.value = saved.filters.date_to;
            to.min = from.value;
            if (!form.checkValidity()) {
                from.value = defaults.from;
                to.value = defaults.to;
                to.min = defaults.from;
                return false;
            }
            status.value = saved.filters.status;
            earlyStatus.value = saved.filters.early_status;
            if (saved.filters.driver_id && saved.driverLabel) {
                driver.add(new Option(saved.driverLabel, saved.filters.driver_id, false, true));
                $(driver).trigger('change.select2');
            }
            filters = readFilters();
        },
        ajax: async (query, callback) => {
            request?.abort();
            const current = new AbortController();
            request = current;
            root.setAttribute('aria-busy', 'true');
            state('loading');
            try {
                const { data } = await http.get(root.dataset.url, {
                    signal: current.signal,
                    params: {
                        ...filters,
                        q: query.search.value,
                        page: Math.floor(query.start / query.length) + 1,
                        per_page: query.length,
                        sort:
                            [
                                'service_date',
                                'service_date',
                                'driver',
                                'start_at',
                                'end_at',
                                'duration_minutes',
                                'service_date',
                                'status',
                            ][query.order[0]?.column] ?? 'service_date',
                        direction: query.order[0]?.dir ?? 'desc',
                    },
                });
                if (current.signal.aborted) return;
                hasLoaded = true;
                hasOpenRows = data.data.some((row) => row.status === 'open');
                state('ready');
                callback({
                    draw: query.draw,
                    data: data.data,
                    recordsTotal: data.meta.unfiltered_total,
                    recordsFiltered: data.meta.total,
                });
            } catch (error) {
                if (current.signal.aborted) return;
                hasOpenRows = false;
                message(
                    'attendance-list-error',
                    Object.values(apiErrors(error)).flat()[0] ?? apiMessage(error),
                );
                callback({ draw: query.draw, data: [], recordsTotal: 0, recordsFiltered: 0 });
                state('error');
            } finally {
                if (current === request) {
                    root.setAttribute('aria-busy', 'false');
                    firstLoad();
                }
            }
        },
        columnDefs: [{ targets: '_all', className: 'px-2' }],
        columns: [
            templateTableControl,
            {
                data: 'service_date',
                className: 'all',
                render: (value, type) =>
                    type === 'display'
                        ? `<span class="text-heading text-nowrap">${escape(date(value))}</span>`
                        : value,
            },
            {
                data: 'driver',
                className: 'all',
                render: (value, type) =>
                    type === 'display'
                        ? `<div class="d-flex flex-column"><span class="text-heading fw-medium">${escape(value.name)}</span><small>${escape(value.nik)}</small></div>`
                        : value.name,
            },
            {
                data: 'start_at',
                render: (value, type, row) =>
                    type === 'display' ? attendanceTime(row, 'in') : value,
            },
            {
                data: 'end_at',
                render: (value, type, row) =>
                    type === 'display' ? attendanceTime(row, 'out') : value,
            },
            {
                data: 'duration_minutes',
                className: 'all',
                render: (value, type) =>
                    type === 'display'
                        ? value === null
                            ? '—'
                            : `<span class="text-nowrap">${Math.floor(value / 60)} jam ${value % 60} menit</span>`
                        : value,
            },
            {
                data: 'return_comparison',
                orderable: false,
                responsivePriority: 2,
                render: (value, type) =>
                    type === 'display' ? comparisonBadge(value) : value.status,
            },
            {
                data: 'status',
                responsivePriority: 2,
                render: (value, type, row) => {
                    const labels = {
                        open: ['warning', 'Berjalan'],
                        completed: ['success', 'Selesai'],
                        cancelled: ['secondary', 'Dibatalkan'],
                    };
                    const [tone, label] = labels[value] ?? ['secondary', value];
                    return type === 'display'
                        ? `<span class="badge bg-label-${tone}">${escape(label)}</span>${row.early_status === 'pending' ? '<small class="d-block text-warning mt-1">Absen awal · Menunggu</small>' : ''}`
                        : label;
                },
            },
            {
                data: 'id',
                className: 'all',
                orderable: false,
                searchable: false,
                render: (value, type) =>
                    type === 'display'
                        ? `<a class="btn btn-sm btn-label-primary" href="${escape(root.dataset.detailUrl.replace('__id__', encodeURIComponent(value)))}">Detail</a>`
                        : value,
            },
        ],
        responsive: templateTableResponsive((row) => row.driver.name),
        layout: templateTableLayout('Cari Driver / NIK', [
            {
                text: '<i class="icon-base ti tabler-refresh icon-xs me-2"></i>Perbarui',
                className: 'btn btn-label-secondary',
                action: () => table.ajax.reload(null, false),
            },
        ]),
        language: {
            ...templateTableLanguage,
            infoFiltered: '',
            emptyTable: 'Belum ada absensi pada periode ini',
            zeroRecords: 'Absensi tidak ditemukan',
        },
        drawCallback: () => normalizeTemplateTable(root),
        initComplete: () => normalizeTemplateTable(root),
    });
    function apply() {
        to.min = from.value;
        if (!form.reportValidity()) return;
        filters = readFilters();
        table.ajax.reload();
    }
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        apply();
    });
    [from, to, status, earlyStatus].forEach((element) => element.addEventListener('change', apply));
    $(driver).on('change', apply);
    document.getElementById('attendance-reset').addEventListener('click', () => {
        from.value = defaults.from;
        to.value = defaults.to;
        status.value = '';
        earlyStatus.value = '';
        $(driver).val(null).trigger('change.select2');
        table.search('');
        apply();
    });
    document
        .getElementById('attendance-retry')
        .addEventListener('click', () => table.ajax.reload(null, false));
    window.setInterval(() => {
        if (
            hasOpenRows &&
            !document.hidden &&
            root.getAttribute('aria-busy') === 'false' &&
            !document.querySelector('.modal.show, .dtr-modal')
        )
            table.ajax.reload(null, false);
    }, 30000);
    await loaded;
}
