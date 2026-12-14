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

const dateTimeFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    dateStyle: 'medium',
    timeStyle: 'medium',
});

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    dateStyle: 'medium',
});

const numberFormat = new Intl.NumberFormat('id-ID');

const roleLabels = {
    it: 'IT',
    ga: 'GA',
    system: 'Sistem',
};

function show(element, visible) {
    element.hidden = !visible;
    element.classList.toggle('d-none', !visible);
}

function formatWib(iso) {
    if (!iso) return '—';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '—';
    return `${dateTimeFormat.format(date).replaceAll('.', ':')} WIB`;
}

function formatPeriod(row) {
    const start = dateFormat.format(new Date(`${row.period_start}T00:00:00+07:00`));
    const end = dateFormat.format(new Date(`${row.period_end}T00:00:00+07:00`));
    return row.period_start === row.period_end ? start : `${start} – ${end}`;
}

function statusMeta(row) {
    const states = {
        sent: ['Terkirim', 'success'],
        failed: ['Gagal', 'danger'],
        sending: ['Mengirim', 'info'],
        pending: [row.attempts > 0 ? 'Menunggu ulang' : 'Dalam antrean', 'secondary'],
    };
    return states[row.status] ?? [row.status_label || row.status, 'secondary'];
}

export function initializeAuditEmails() {
    const root = document.getElementById('admin-audit-emails');
    const filters = root.querySelector('[data-email-filters]');
    const endDate = filters.elements.date_to;
    const refreshButton = root.querySelector('[data-email-refresh]');
    const loading = root.querySelector('[data-email-loading]');
    const errorState = root.querySelector('[data-email-error]');
    const tableWrap = root.querySelector('[data-email-table]');
    const rowCache = new Map();
    let listRequest;

    function updateMetrics(meta) {
        const metrics = {
            total: meta?.total ?? 0,
            sent: meta?.sent_count ?? 0,
            failed: meta?.failed_count ?? 0,
            pending: meta?.pending_count ?? 0,
        };
        for (const [key, value] of Object.entries(metrics)) {
            const element = root.querySelector(`[data-email-metric="${key}"]`);
            if (element) element.textContent = numberFormat.format(Number(value));
        }
    }

    const table = new DataTable('#audit-emails-table', {
        serverSide: true,
        processing: true,
        searchDelay: 350,
        ordering: false,
        layout: templateTableLayout('Cari email / penerima'),
        language: {
            ...templateTableLanguage,
            emptyTable: 'Belum ada riwayat pengiriman email',
            zeroRecords: 'Riwayat email tidak ditemukan',
        },
        responsive: templateTableResponsive((row) => `${row.frequency_label} · ${row.email}`),
        columns: [
            templateTableControl,
            {
                data: 'recorded_at',
                className: 'text-nowrap',
                render: (value, type) => {
                    const formatted = dateTimeFormat.format(new Date(value)).replaceAll('.', ':');
                    return type === 'display'
                        ? `<time datetime="${escapeTableText(value)}">${escapeTableText(formatted)}</time>`
                        : formatted;
                },
            },
            {
                data: 'frequency_label',
                className: 'all',
                render: (label, type, row) => {
                    const period = formatPeriod(row);
                    const schedule = row.scheduled_time ? ` · ${row.scheduled_time} WIB` : '';
                    if (type !== 'display') return `${label} ${row.source_label} ${period}`;
                    const sourceBadge = row.source === 'test'
                        ? '<span class="badge bg-label-info ms-2">Tes</span>'
                        : '<span class="badge bg-label-primary ms-2">Otomatis</span>';
                    return `<span class="d-block fw-medium">${escapeTableText(label)}${sourceBadge}</span><small class="text-body-secondary">${escapeTableText(`${period}${schedule}`)}</small>`;
                },
            },
            {
                data: 'email',
                render: (email, type, row) => {
                    if (type !== 'display') return [email, row.recipient_name].filter(Boolean).join(' ');
                    const name = row.recipient_name
                        ? `<small class="d-block text-body-secondary">${escapeTableText(row.recipient_name)}</small>`
                        : '';
                    return `<span class="d-block text-break fw-medium">${escapeTableText(email)}</span>${name}`;
                },
            },
            {
                data: 'triggered_by_name',
                render: (name, type, row) => {
                    const meta = [roleLabels[row.triggered_by_role] ?? row.triggered_by_role, row.triggered_by_nik]
                        .filter(Boolean)
                        .join(' · ');
                    if (type !== 'display') return [name, meta].filter(Boolean).join(' · ');
                    return `<span class="d-block fw-medium">${escapeTableText(name)}</span><small class="text-body-secondary">${escapeTableText(meta || row.source_label)}</small>`;
                },
            },
            {
                data: 'status',
                className: 'all',
                render: (_value, type, row) => {
                    const [label, color] = statusMeta(row);
                    if (type !== 'display') return `${label} (${row.attempts}x)`;
                    const attempts = `<small class="d-block text-body-secondary mt-1">Percobaan: ${Number(row.attempts ?? 0)}×</small>`;
                    const errorHint = row.error_message
                        ? `<small class="d-block text-danger text-truncate" style="max-width: 14rem" title="${escapeTableText(row.error_message)}">${escapeTableText(row.error_message)}</small>`
                        : '';
                    return `<span class="badge bg-label-${color}">${escapeTableText(label)}</span>${attempts}${errorHint}`;
                },
            },
            {
                data: 'id',
                className: 'all',
                searchable: false,
                render: (id, type) => (type === 'display' ? templateTableAction(id, 'Lihat detail pengiriman email', 'eye', 'email-detail') : ''),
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
                rowCache.clear();
                for (const item of data.data) {
                    rowCache.set(String(item.id), item);
                }
                updateMetrics(data.meta);
                show(tableWrap, true);
                callback({
                    draw: query.draw,
                    data: data.data,
                    recordsTotal: data.meta.unfiltered_total,
                    recordsFiltered: data.meta.total,
                });
            } catch (error) {
                if (request.signal.aborted) return;
                errorState.querySelector('[data-email-message]').textContent =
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
    root.querySelector('[data-email-retry]').addEventListener('click', () => table.ajax.reload(null, false));

    const dialog = root.querySelector('#audit-email-detail');
    const modal = bootstrap.Modal.getOrCreateInstance(dialog);
    const errorBox = dialog.querySelector('[data-email-detail-error]');
    const errorText = dialog.querySelector('[data-email-detail-error-text]');
    let detailButton;

    function openDetail(row, trigger) {
        detailButton = trigger;
        const [statusLabel, statusColor] = statusMeta(row);
        const statusCell = dialog.querySelector('[data-email-detail-field="status"]');
        statusCell.replaceChildren();
        const badge = document.createElement('span');
        badge.className = `badge bg-label-${statusColor}`;
        badge.textContent = statusLabel;
        statusCell.append(badge);

        const scheduleInfo = row.scheduled_time ? ` (jadwal ${row.scheduled_time} WIB)` : '';
        const sourceMeta = [row.source_label, row.triggered_by_name, row.triggered_by_nik].filter(Boolean).join(' · ');
        const values = {
            report: `${row.frequency_label} · ${formatPeriod(row)}${scheduleInfo}`,
            recipient: row.recipient_name ? `${row.email} (${row.recipient_name})` : row.email,
            source: sourceMeta,
            filename: `${row.filename} (${numberFormat.format(row.row_count)} baris data)`,
            attempts: `${Number(row.attempts ?? 0)}×`,
            queued_at: formatWib(row.queued_at),
            finished_at: formatWib(row.sent_at ?? row.failed_at),
        };
        for (const [key, text] of Object.entries(values)) {
            const element = dialog.querySelector(`[data-email-detail-field="${key}"]`);
            if (element) element.textContent = text;
        }

        if (row.error_message) {
            errorText.textContent = row.error_message;
            show(errorBox, true);
        } else {
            errorText.textContent = '';
            show(errorBox, false);
        }

        modal.show(trigger);
    }

    tableWrap.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action="email-detail"]');
        if (!button) return;
        const row = rowCache.get(String(button.dataset.id));
        if (!row) return;
        openDetail(row, button);
    });

    dialog.addEventListener('hidden.bs.modal', () => {
        if (detailButton?.isConnected) detailButton.focus();
        detailButton = undefined;
    });
}
