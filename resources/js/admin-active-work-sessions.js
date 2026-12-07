import { apiMessage, http } from './services/http';
import { portalTime } from './lib/mobile-portal';
import {
    escapeTableText as escape,
    normalizeTemplateTable,
    templateTableControl,
    templateTableLanguage,
    templateTableLayout,
    templateTableResponsive,
} from './admin-datatables';

const displayDay = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

function stackedLabel(label, caption, type) {
    if (type !== 'display') return [label, caption].filter(Boolean).join(' ');
    const subtitle = caption ? `<small class="text-body-secondary">${escape(caption)}</small>` : '';
    return `<span class="d-block">${escape(label || '—')}</span>${subtitle}`;
}

export function initializeActiveWorkSessions() {
    const root = document.getElementById('active-work-sessions');
    const filter = root.querySelector('[data-session-filter]');
    const loadingState = root.querySelector('[data-session-loading]');
    const errorState = root.querySelector('[data-session-error]');
    const tableWrap = root.querySelector('[data-session-table]');
    const refreshButtons = root.querySelectorAll('[data-session-refresh]');
    const detailUrl = root.dataset.detailUrl;
    let rows = [];
    let loading = false;
    let table;

    function show(element, visible) {
        element.hidden = !visible;
        element.classList.toggle('d-none', !visible);
    }

    const columns = [
        templateTableControl,
        {
            data: 'driver_name',
            className: 'all fw-medium',
            render: (name, type, row) => stackedLabel(name, row.driver_nik, type),
        },
        {
            data: 'service_date',
            render: (value, type, row) => {
                const day = displayDay.format(new Date(value + 'T00:00:00+07:00'));
                if (!row.needs_review) return day;
                return type === 'display'
                    ? `${day}<span class="badge bg-label-danger d-table mt-1">Hari sebelumnya</span>`
                    : `${day} Hari sebelumnya`;
            },
        },
        {
            data: 'clock_in_at',
            render: (value, type, row) =>
                stackedLabel(portalTime(value), row.clock_in_location, type),
        },
        {
            data: 'vehicle_model',
            defaultContent: '',
            render: (value, type, row) => stackedLabel(value, row.plate_number, type),
        },
        {
            data: 'clock_out_by',
            defaultContent: '',
            render: (value, type, row) => stackedLabel(value, row.destination, type),
        },
        {
            data: 'status',
            responsivePriority: 1,
            render: (value, type) => {
                const waiting = value === 'waiting';
                const label = waiting ? 'Menunggu Clock Out' : 'Sedang bekerja';
                return type === 'display'
                    ? `<span class="badge bg-label-${waiting ? 'warning' : 'success'}">${label}</span>`
                    : label;
            },
        },
    ];

    if (detailUrl) {
        columns.push({
            data: 'id',
            className: 'all',
            searchable: false,
            render: (id, type) => {
                if (type !== 'display') return '';
                const link = document.createElement('a');
                link.className = 'btn btn-sm btn-label-primary';
                link.href = detailUrl.replace('__id__', encodeURIComponent(id));
                link.textContent = 'Detail';
                return link;
            },
        });
    }

    function render() {
        if (table) {
            table.clear().rows.add(rows).draw(false);
            const { page, pages } = table.page.info();
            if (pages && page >= pages) table.page('last').draw('page');
            return;
        }
        table = new DataTable(tableWrap.querySelector('table'), {
            data: rows,
            columns,
            ordering: false,
            layout: templateTableLayout('Cari Driver, lokasi, atau pelat'),
            language: {
                ...templateTableLanguage,
                emptyTable: 'Belum ada sesi aktif',
                zeroRecords: 'Sesi tidak ditemukan',
            },
            responsive: templateTableResponsive((row) => row.driver_name),
            initComplete: () => normalizeTemplateTable(root),
            drawCallback: () => normalizeTemplateTable(root),
        });
        table.search.fixed('sessionStatus', (_query, row) =>
            filter.value === 'review'
                ? row.needs_review
                : !filter.value || row.status === filter.value,
        );
        if (filter.value) table.draw();
    }

    async function load() {
        if (loading) return;
        loading = true;
        root.setAttribute('aria-busy', 'true');
        refreshButtons.forEach((button) => (button.disabled = true));
        if (!table) show(loadingState, true);
        try {
            const { data } = await http.get(root.dataset.url);
            const changed = JSON.stringify(rows) !== JSON.stringify(data.data);
            rows = data.data;
            const counts = { working: 0, waiting: 0, review: 0 };
            for (const row of rows) {
                counts[row.status]++;
                if (row.needs_review) counts.review++;
            }
            for (const [status, count] of Object.entries(counts)) {
                root.querySelector(`[data-session-count="${status}"]`).textContent = String(count);
            }
            show(errorState, false);
            show(tableWrap, true);
            if (!table || changed) render();
            root.querySelector('[data-session-updated]').textContent =
                `Diperbarui ${portalTime(new Date().toISOString())} WIB`;
        } catch (error) {
            errorState.querySelector('[data-session-error-message]').textContent =
                apiMessage(error);
            show(errorState, true);
        } finally {
            loading = false;
            root.setAttribute('aria-busy', 'false');
            show(loadingState, false);
            refreshButtons.forEach((button) => (button.disabled = false));
        }
    }

    function refreshWhenVisible() {
        if (!document.hidden && navigator.onLine) void load();
    }

    refreshButtons.forEach((button) => button.addEventListener('click', load));
    filter.addEventListener('change', () => {
        if (table) table.draw();
    });
    window.setInterval(refreshWhenVisible, 30000);
    document.addEventListener('visibilitychange', refreshWhenVisible);
    window.addEventListener('online', refreshWhenVisible);
    void load();
}
