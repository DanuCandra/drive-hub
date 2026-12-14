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

const roleLabels = {
    it: 'IT',
    ga: 'GA',
    driver: 'Driver',
    user: 'User',
    security: 'Security',
    system: 'Sistem',
    guest: 'Tamu',
};

const roleColors = {
    it: 'primary',
    ga: 'info',
    driver: 'success',
    user: 'warning',
    security: 'dark',
    system: 'secondary',
    guest: 'danger',
};

const alertActions = new Set([
    'auth.login_failed',
    'attendance.clock_in_rejected',
    'attendance.clock_out_rejected',
]);

const valueLabels = {
    role: roleLabels,
    frequency: { daily: 'Harian', monthly: 'Bulanan' },
    period_mode: { previous: 'Bulan sebelumnya', custom: 'Rentang khusus' },
    destination_type: { AST: 'AST (Security)', MESS: 'MESS (User)' },
    encryption: { starttls: 'STARTTLS', tls: 'SSL/TLS', none: 'Tanpa enkripsi' },
};

function show(element, visible) {
    element.hidden = !visible;
    element.classList.toggle('d-none', !visible);
}

function actorRoleKey(row) {
    return row.actor_role || 'system';
}

function actorInfo(row) {
    return [roleLabels[actorRoleKey(row)], row.actor_nik].filter(Boolean).join(' · ');
}

function formatDuration(minutes) {
    const total = Number(minutes);
    if (!Number.isFinite(total)) return String(minutes);
    const hours = Math.floor(total / 60);
    const mins = total % 60;
    return `${total} menit (${hours} jam ${mins} menit)`;
}

function valueText(field, value) {
    if (value == null || value === '') return '—';
    if (typeof value === 'boolean') return value ? 'Ya' : 'Tidak';
    if (Array.isArray(value)) return value.length ? value.join(', ') : '—';
    if (['recognized.start_at', 'recognized.end_at', 'selected_at'].includes(field)) {
        const date = new Date(value);
        if (!Number.isNaN(date.getTime())) return `${timestamp.format(date).replaceAll('.', ':')} WIB`;
    }
    if (['distance_meters', 'accuracy_meters', 'radius_meters'].includes(field)) {
        return `${value} m`;
    }
    if (['duration_minutes', 'recognized.duration_minutes'].includes(field)) {
        return formatDuration(value);
    }
    return valueLabels[field]?.[value] ?? String(value);
}

export function initializeAuditLog() {
    const root = document.getElementById('admin-audit-log');
    const filters = root.querySelector('[data-audit-filters]');
    const endDate = filters.elements.date_to;
    const refreshButton = root.querySelector('[data-audit-refresh]');
    const loading = root.querySelector('[data-audit-loading]');
    const errorState = root.querySelector('[data-audit-error]');
    const tableWrap = root.querySelector('[data-audit-table]');
    const presetGroup = root.dataset.group || '';
    let listRequest;

    const table = new DataTable('#audit-log-table', {
        serverSide: true,
        processing: true,
        searchDelay: 350,
        ordering: false,
        layout: templateTableLayout('Cari pelaku, IP, aksi'),
        language: {
            ...templateTableLanguage,
            emptyTable: 'Belum ada aktivitas audit',
            zeroRecords: 'Aktivitas tidak ditemukan',
        },
        responsive: templateTableResponsive((row) => row.action),
        columns: [
            templateTableControl,
            {
                data: 'occurred_at',
                className: 'text-nowrap',
                render: (value, type) => {
                    const formatted = timestamp.format(new Date(value)).replaceAll('.', ':');
                    return type === 'display'
                        ? `<time datetime="${escapeTableText(value)}">${escapeTableText(formatted)}</time>`
                        : formatted;
                },
            },
            {
                data: 'actor_name',
                render: (name, type, row) => {
                    if (type !== 'display') return `${name} ${actorInfo(row)}`.trim();
                    const roleKey = actorRoleKey(row);
                    const roleLabel = roleLabels[roleKey] ?? roleKey;
                    const roleColor = roleColors[roleKey] ?? 'secondary';
                    const nik = row.actor_nik
                        ? `<small class="text-body-secondary">${escapeTableText(row.actor_nik)}</small>`
                        : '';
                    return `<span class="d-block fw-medium">${escapeTableText(name)}</span><div class="d-flex flex-wrap align-items-center gap-1 mt-1"><span class="badge bg-label-${roleColor}">${escapeTableText(roleLabel)}</span>${nik}</div>`;
                },
            },
            {
                data: 'action',
                className: 'all',
                render: (label, type, row) => {
                    if (type !== 'display') return label;
                    const isAlert = alertActions.has(row.action_key);
                    const titleClass = isAlert ? 'fw-medium text-danger' : 'fw-medium';
                    const subtitle = presetGroup ? row.category : row.group;
                    return `<span class="d-block ${titleClass}">${escapeTableText(label)}</span><small class="text-body-secondary">${escapeTableText(subtitle)}</small>`;
                },
            },
            {
                data: 'summary',
                render: (summary, type, row) => {
                    const primary = summary || row.target || '—';
                    if (type !== 'display') return [summary, row.target].filter(Boolean).join(' · ');
                    const secondary = summary && row.target && row.target !== '—'
                        ? `<small class="d-block text-body-secondary">${escapeTableText(row.target)}</small>`
                        : '';
                    return `<span class="d-block text-break">${escapeTableText(primary)}</span>${secondary}`;
                },
            },
            {
                data: 'ip_address',
                render: (ip, type, row) => {
                    if (type !== 'display') return [ip, row.device].filter(Boolean).join(' · ');
                    const ipText = ip
                        ? `<span class="d-block text-nowrap font-monospace small">${escapeTableText(ip)}</span>`
                        : '<span class="d-block text-body-secondary">—</span>';
                    const deviceText = row.device
                        ? `<small class="d-block text-body-secondary text-break">${escapeTableText(row.device)}</small>`
                        : '';
                    return `${ipText}${deviceText}`;
                },
            },
            {
                data: 'id',
                className: 'all',
                searchable: false,
                render: (id, type) => (type === 'display' ? templateTableAction(id, 'Lihat detail audit', 'eye', 'audit-detail') : ''),
            },
        ],
        drawCallback: () => normalizeTemplateTable(root),
        ajax: async (query, callback) => {
            listRequest?.abort();
            const request = new AbortController();
            listRequest = request;
            if (refreshButton) refreshButton.disabled = true;
            show(errorState, false);
            root.setAttribute('aria-busy', 'true');
            try {
                const params = {
                    ...Object.fromEntries(new FormData(filters)),
                    ...(presetGroup ? { group: presetGroup } : {}),
                    q: query.search.value,
                    page: Math.floor(query.start / query.length) + 1,
                    per_page: query.length,
                };
                Object.keys(params).forEach((key) => {
                    if (params[key] === '' || params[key] == null) delete params[key];
                });
                const { data } = await http.get(root.dataset.url, {
                    signal: request.signal,
                    params,
                });
                if (request.signal.aborted) return;
                show(tableWrap, true);
                callback({
                    draw: query.draw,
                    data: data.data,
                    recordsTotal: data.meta.unfiltered_total,
                    recordsFiltered: data.meta.total,
                });
            } catch (error) {
                if (request.signal.aborted) return;
                errorState.querySelector('[data-audit-message]').textContent =
                    Object.values(apiErrors(error)).flat()[0] ?? apiMessage(error);
                callback({ draw: query.draw, data: [], recordsTotal: 0, recordsFiltered: 0 });
                show(errorState, true);
            } finally {
                if (listRequest === request) {
                    root.setAttribute('aria-busy', 'false');
                    if (refreshButton) refreshButton.disabled = false;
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
    refreshButton?.addEventListener('click', () => table.ajax.reload(null, false));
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
                category: [data.group, data.category].filter(Boolean).join(' · '),
                actor: [data.actor_name, actorInfo(data)].filter(Boolean).join(' · '),
                occurred_at: `${timestamp.format(new Date(data.occurred_at)).replaceAll('.', ':')} WIB`,
                target: data.target || '—',
                summary: data.summary || '—',
                ip_address: data.ip_address || '—',
                device: data.device || '—',
            };
            for (const element of detailContent.querySelectorAll('[data-detail-field]')) {
                element.textContent = values[element.dataset.detailField] ?? '—';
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
