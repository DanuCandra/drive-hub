import { apiErrors, apiMessage, http } from './services/http';
import {
    escapeTableText as escape,
    normalizeTemplateTable,
    templateTableControl,
    templateTableLanguage,
    templateTableLayout,
    templateTableResponsive,
} from './admin-datatables';
import { portalTime } from './lib/mobile-portal';

const displayDay = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});
const businessDay = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' });

export function initializeSecurityHistory() {
    const root = document.getElementById('security-history');
    const form = root.querySelector('[data-history-filters]');
    const start = form.elements.namedItem('start');
    const end = form.elements.namedItem('end');
    const loading = root.querySelector('[data-history-loading]');
    const errorState = root.querySelector('[data-history-error]');
    const tableWrap = root.querySelector('.card-datatable');
    const readDates = () => ({ start: start.value, end: end.value });
    let dateRange = readDates();
    let currentRequest;

    function setVisible(element, visible) {
        element.hidden = !visible;
        element.classList.toggle('d-none', !visible);
    }

    function showClockOut(value, _type, row) {
        const timestamp = new Date(value);
        const time = portalTime(value);
        return businessDay.format(timestamp) === row.day
            ? time
            : `${time} · ${escape(displayDay.format(timestamp))}`;
    }

    const table = new DataTable(root.querySelector('table'), {
        serverSide: true,
        processing: true,
        ordering: false,
        searchDelay: 300,
        pageLength: 10,
        ajax: async (query, callback) => {
            currentRequest?.abort();
            const request = new AbortController();
            currentRequest = request;
            root.setAttribute('aria-busy', 'true');
            setVisible(errorState, false);
            setVisible(tableWrap, true);
            try {
                const { data } = await http.get(root.dataset.url, {
                    signal: request.signal,
                    params: {
                        ...dateRange,
                        q: query.search.value,
                        page: Math.floor(query.start / query.length) + 1,
                        per_page: query.length,
                    },
                });
                if (request.signal.aborted) return;
                callback({
                    draw: query.draw,
                    data: data.data,
                    recordsTotal: data.meta.unfiltered_total,
                    recordsFiltered: data.meta.total,
                });
            } catch (reason) {
                if (request.signal.aborted) return;
                callback({ draw: query.draw, data: [], recordsTotal: 0, recordsFiltered: 0 });
                errorState.querySelector('[data-history-error-message]').textContent =
                    Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason);
                setVisible(errorState, true);
                setVisible(tableWrap, false);
            } finally {
                if (currentRequest === request) {
                    root.setAttribute('aria-busy', 'false');
                    setVisible(loading, false);
                }
            }
        },
        columns: [
            templateTableControl,
            {
                data: 'day',
                render: (value) => displayDay.format(new Date(value + 'T00:00:00+07:00')),
            },
            {
                data: 'driver_name',
                className: 'all',
                render: (value, _type, row) =>
                    `<span class="d-block fw-medium">${escape(value)}</span><small>${escape(row.driver_nik)}</small>`,
            },
            {
                data: 'vehicle',
                render: (vehicle) =>
                    vehicle
                        ? `<span class="d-block">${escape(vehicle.model)}</span><small>${escape(vehicle.plate_number)}</small>`
                        : '—',
            },
            { data: 'clock_out_at', render: showClockOut },
            { data: 'clock_out_location', render: (value) => (value ? escape(value) : '—') },
        ],
        responsive: templateTableResponsive((row) => row.driver_name),
        layout: templateTableLayout('Cari Driver atau lokasi'),
        language: { ...templateTableLanguage, emptyTable: 'Belum ada Clock Out pada rentang ini' },
        initComplete: () => normalizeTemplateTable(root),
        drawCallback: () => normalizeTemplateTable(root),
    });

    start.addEventListener('input', () => {
        end.min = start.value;
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        dateRange = readDates();
        table.ajax.reload();
    });
    root.querySelector('[data-history-retry]').addEventListener('click', () => table.ajax.reload());
}
