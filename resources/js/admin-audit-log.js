import { apiErrors, apiMessage, http } from './services/http';
import {
    escapeTableText,
    normalizeTemplateTable,
    templateTableAction,
    templateTableControl,
    templateTableLanguage,
    templateTableLayout,
    templateTableResponsive,
} from './admin-datatables';

const timestamp = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    dateStyle: 'medium',
    timeStyle: 'medium',
});

const roleLabels = { it: 'IT', ga: 'GA', driver: 'Driver', user: 'User', security: 'Security' };
const valueLabels = {
    role: roleLabels,
    frequency: { daily: 'Harian', monthly: 'Bulanan' },
    period_mode: { previous: 'Bulan sebelumnya', custom: 'Rentang khusus' },
};

function show(element, visible) {
    element.hidden = !visible;
    element.classList.toggle('d-none', !visible);
}

function actorInfo(row) {
    return [roleLabels[row.actor_role], row.actor_nik].filter(Boolean).join(' · ');
}

function valueText(field, value) {
    if (value == null || value === '') return '—';
    if (typeof value === 'boolean') return value ? 'Ya' : 'Tidak';
    if (Array.isArray(value)) return value.length ? value.join(', ') : '—';
    if (['recognized.start_at', 'recognized.end_at', 'selected_at'].includes(field)) {
        const date = new Date(value);
        if (!Number.isNaN(date.getTime())) return timestamp.format(date) + ' WIB';
    }
    return valueLabels[field]?.[value] ?? String(value);
}

export function initializeAuditLog() {
    const root = document.getElementById('admin-audit-log');
    const filters = root.querySelector('[data-audit-filters]');
    const endDate = filters.elements.date_to;
    const loading = root.querySelector('[data-audit-loading]');
    const errorState = root.querySelector('[data-audit-error]');
    const tableWrap = root.querySelector('[data-audit-table]');
    let listRequest;

    const text = DataTable.render.text();
    const table = new DataTable('#audit-log-table', {
        serverSide: true,
        processing: true,
        searchDelay: 350,
        ordering: false,
        layout: templateTableLayout('Cari nama, NIK, atau tindakan'),
        language: {
            ...templateTableLanguage,
            emptyTable: 'Belum ada aktivitas audit',
            zeroRecords: 'Aktivitas tidak ditemukan',
        },
        responsive: templateTableResponsive((row) => row.action),
        columns: [
            templateTableControl,
            { data: 'occurred_at', render: (value) => timestamp.format(new Date(value)), className: 'text-nowrap' },
            {
                data: 'actor_name',
                render: (name, type, row) => type === 'display'
                    ? `<span class="d-block fw-medium">${escapeTableText(name)}</span><small class="text-body-secondary">${escapeTableText(actorInfo(row))}</small>`
                    : name,
            },
            { data: 'action', className: 'all', render: text },
            { data: 'target', render: text },
            {
                data: 'id',
                className: 'all',
                searchable: false,
                render: (id, type) => type === 'display' ? templateTableAction(id, 'Lihat detail audit', 'eye', 'audit-detail') : '',
            },
        ],
        drawCallback: () => normalizeTemplateTable(root),
        ajax: async (query, callback) => {
            listRequest?.abort();
            const request = new AbortController();
            listRequest = request;
            show(errorState, false);
            root.setAttribute('aria-busy', 'true');
            try {
                const { data } = await http.get(root.dataset.url, {
                    signal: request.signal,
                    params: {
                        ...Object.fromEntries(new FormData(filters)),
                        q: query.search.value,
                        page: Math.floor(query.start / query.length) + 1,
                        per_page: query.length,
                    },
                });
                if (request.signal.aborted) return;
                show(tableWrap, true);
                callback({ draw: query.draw, data: data.data, recordsTotal: data.meta.unfiltered_total, recordsFiltered: data.meta.total });
            } catch (error) {
                if (request.signal.aborted) return;
                errorState.querySelector('[data-audit-message]').textContent =
                    Object.values(apiErrors(error)).flat()[0] ?? apiMessage(error);
                callback({ draw: query.draw, data: [], recordsTotal: 0, recordsFiltered: 0 });
                show(errorState, true);
            } finally {
                if (listRequest === request) {
                    root.setAttribute('aria-busy', 'false');
                    show(loading, false);
                }
            }
        },
    });

    filters.addEventListener('submit', (event) => event.preventDefault());
    filters.addEventListener('change', () => {
        endDate.min = filters.elements.date_from.value;
        if (filters.reportValidity()) table.ajax.reload();
    });
    filters.addEventListener('reset', () => queueMicrotask(() => {
        endDate.min = '';
        table.search('').ajax.reload();
    }));
    root.querySelector('[data-audit-retry]').addEventListener('click', () => table.ajax.reload(null, false));

    const dialog = root.querySelector('#audit-log-detail');
    const modal = bootstrap.Modal.getOrCreateInstance(dialog);
    const detailLoading = dialog.querySelector('[data-audit-detail-loading]');
    const detailError = dialog.querySelector('[data-audit-detail-error]');
    const detailContent = dialog.querySelector('[data-audit-detail-content]');
    const changesTable = dialog.querySelector('[data-audit-changes]');
    const detailEmpty = dialog.querySelector('[data-audit-detail-empty]');
    let detailRequest;
    let detailButton;

    async function loadDetail(id) {
        detailRequest?.abort();
        const request = new AbortController();
        detailRequest = request;
        show(detailLoading, true);
        show(detailError, false);
        show(detailContent, false);
        try {
            const url = root.dataset.detailUrl.replace('__id__', encodeURIComponent(id));
            const { data: { data } } = await http.get(url, { signal: request.signal });
            if (request.signal.aborted) return;
            const values = {
                action: data.action,
                actor: [data.actor_name, actorInfo(data)].filter(Boolean).join(' · '),
                occurred_at: timestamp.format(new Date(data.occurred_at)) + ' WIB',
                target: data.target,
            };
            for (const element of detailContent.querySelectorAll('[data-detail-field]')) {
                element.textContent = values[element.dataset.detailField];
            }
            const rows = data.changes.map(({ field, label, before, after }) => {
                const row = document.createElement('tr');
                const heading = document.createElement('th');
                heading.scope = 'row';
                heading.textContent = label;
                row.append(heading);
                for (const value of [before, after]) {
                    const cell = row.insertCell();
                    cell.className = 'text-break';
                    cell.textContent = valueText(field, value);
                }
                return row;
            });
            changesTable.querySelector('tbody').replaceChildren(...rows);
            show(changesTable, rows.length > 0);
            show(detailEmpty, rows.length === 0);
            show(detailContent, true);
        } catch (error) {
            if (request.signal.aborted) return;
            detailError.querySelector('[data-audit-detail-message]').textContent = apiMessage(error);
            show(detailError, true);
        } finally {
            if (detailRequest === request) show(detailLoading, false);
        }
    }

    tableWrap.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action="audit-detail"]');
        if (!button) return;
        detailButton = button;
        modal.show(button);
        void loadDetail(button.dataset.id);
    });
    dialog.querySelector('[data-audit-detail-retry]').addEventListener('click', () => {
        if (detailButton) void loadDetail(detailButton.dataset.id);
    });
    dialog.addEventListener('hidden.bs.modal', () => {
        detailRequest?.abort();
        if (detailButton?.isConnected) detailButton.focus();
        detailButton = undefined;
    });
}
