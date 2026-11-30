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
    const defaults = { from: from.value, to: to.value };
    let request = null,
        table,
        firstLoad,
        hasLoaded = false;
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
        const location = phase === 'in' ? row.clock_in_location : row.clock_out_location;
        const changed = effective && actual && Date.parse(effective) !== Date.parse(actual);
        return `<div class="d-flex flex-column"><span class="text-heading fw-medium">${time(effective, row.service_date)}</span>${location ? `<small>${escape(location)}</small>` : ''}${changed ? `<small class="text-body-secondary">Aktual ${time(actual, row.service_date)}</small>` : ''}</div>`;
    }
    table = new DataTable(root.querySelector('table'), {
        serverSide: true,
        processing: true,
        searchDelay: 300,
        pageLength: 10,
        order: [[1, 'desc']],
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
                        date_from: from.value,
                        date_to: to.value,
                        driver_id: driver.value || undefined,
                        status: status.value || undefined,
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
                state('ready');
                callback({
                    draw: query.draw,
                    data: data.data,
                    recordsTotal: data.meta.unfiltered_total,
                    recordsFiltered: data.meta.total,
                });
            } catch (error) {
                if (current.signal.aborted) return;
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
                render: (value, type) =>
                    type === 'display' ? comparisonBadge(value) : value.status,
            },
            {
                data: 'status',
                render: (value, type) => {
                    const labels = {
                        open: ['warning', 'Berjalan'],
                        completed: ['success', 'Selesai'],
                        cancelled: ['secondary', 'Dibatalkan'],
                    };
                    const [tone, label] = labels[value] ?? ['secondary', value];
                    return type === 'display'
                        ? `<span class="badge bg-label-${tone}">${escape(label)}</span>`
                        : label;
                },
            },
            {
                data: 'id',
                className: 'all',
                orderable: false,
                searchable: false,
                render: (value, type, row) =>
                    type === 'display'
                        ? `<a class="btn btn-text-secondary rounded-pill waves-effect btn-icon" href="${escape(root.dataset.detailUrl.replace('__id__', encodeURIComponent(value)))}" aria-label="Detail absensi ${escape(row.driver.nik)} ${escape(row.service_date)}"><i class="icon-base ti tabler-eye icon-22px" aria-hidden="true"></i></a>`
                        : value,
            },
        ],
        createdRow: (row, data) =>
            row.classList.toggle('table-warning', data.return_comparison?.needs_attention === true),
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
            emptyTable: 'Belum ada absensi pada periode ini',
            zeroRecords: 'Absensi tidak ditemukan',
        },
        drawCallback: () => normalizeTemplateTable(root),
        initComplete: () => normalizeTemplateTable(root),
    });
    function apply() {
        to.min = from.value;
        if (form.reportValidity()) table.ajax.reload();
    }
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        apply();
    });
    [from, to, status].forEach((element) => element.addEventListener('change', apply));
    $(driver).on('change', apply);
    document.getElementById('attendance-reset').addEventListener('click', () => {
        from.value = defaults.from;
        to.value = defaults.to;
        status.value = '';
        $(driver).val(null).trigger('change.select2');
        table.search('');
        apply();
    });
    document
        .getElementById('attendance-retry')
        .addEventListener('click', () => table.ajax.reload(null, false));
    window.addEventListener('drivehub:return-policy-updated', () => table.ajax.reload(null, false));
    await loaded;
}
