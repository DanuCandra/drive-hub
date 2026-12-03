import { http, apiMessage } from './services/http';
import {
    templateTableLayout,
    templateTableLanguage,
    templateTableControl,
    templateTableResponsive,
    normalizeTemplateTable,
    escapeTableText as escape,
} from './admin-datatables';
export async function initializeLocations() {
    const root = document.getElementById('admin-locations');
    const canEdit = root.dataset.canEdit === 'true',
        canDelete = root.dataset.canDelete === 'true';
    const modalElement = document.getElementById('location-delete');
    const modal = bootstrap.Modal.getOrCreateInstance(modalElement, {
        backdrop: 'static',
        keyboard: false,
    });
    const rows = new Map();
    let request,
        table,
        selected,
        busy = false,
        firstLoad;
    const loaded = new Promise((resolve) => (firstLoad = resolve));
    const url = (template, id) => template.replace('__id__', encodeURIComponent(id));
    function visible(el, show) {
        el.hidden = !show;
        el.classList.toggle('d-none', !show);
    }
    function message(el, text) {
        el.textContent = text;
        visible(el, !!text);
    }
    function state(value) {
        root.querySelectorAll('[data-locations-state]').forEach((el) =>
            visible(el, el.dataset.locationsState === value),
        );
    }
    const buttons =
        root.dataset.canCreate === 'true'
            ? [
                  {
                      text: '<i class="icon-base ti tabler-plus icon-xs me-2"></i>Tambah lokasi',
                      className: 'btn btn-primary',
                      action: () => window.location.assign(root.dataset.createUrl),
                  },
              ]
            : [];
    table = new DataTable(root.querySelector('table'), {
        serverSide: true,
        processing: true,
        searchDelay: 300,
        pageLength: 10,
        order: [[1, 'asc']],
        ajax: async (query, callback) => {
            request?.abort();
            const current = new AbortController();
            request = current;
            root.setAttribute('aria-busy', 'true');
            state('loading');
            try {
                const params = {
                    q: query.search.value,
                    page: Math.floor(query.start / query.length) + 1,
                    per_page: query.length,
                    sort:
                        ['name', 'name', 'type', 'radius_meters', 'clock_in_time'][
                            query.order[0]?.column
                        ] ?? 'name',
                    direction: query.order[0]?.dir ?? 'asc',
                };
                const type = document.getElementById('location-type-filter').value;
                if (type) params.type = type;
                const { data } = await http.get(root.dataset.url, {
                    params,
                    signal: current.signal,
                });
                if (current.signal.aborted) return;
                rows.clear();
                data.data.forEach((row) => rows.set(row.id, row));
                state('ready');
                callback({
                    draw: query.draw,
                    data: data.data,
                    recordsTotal: data.meta.unfiltered_total,
                    recordsFiltered: data.meta.total,
                });
            } catch (error) {
                if (current.signal.aborted) return;
                message(document.getElementById('location-list-error'), apiMessage(error));
                state('error');
                callback({ draw: query.draw, data: [], recordsTotal: 0, recordsFiltered: 0 });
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
                data: 'name',
                className: 'all',
                render: (value, type, row) =>
                    type === 'display'
                        ? `<div class="d-flex flex-column"><span class="text-heading fw-medium">${escape(value)}</span><small>${escape(row.code)}</small></div>`
                        : value,
            },
            {
                data: 'type',
                render: (value, type) =>
                    type === 'display'
                        ? `<span class="badge bg-label-${value === 'AST' ? 'primary' : 'info'}">${escape(value)}</span>`
                        : value,
            },
            {
                data: 'radius_meters',
                render: (value, type) => (type === 'display' ? escape(value) + ' m' : value),
            },
            {
                data: 'clock_in_time',
                render: (value, type, row) =>
                    type === 'display'
                        ? `<span>${escape(value)} WIB</span><small class="d-block text-body-secondary">${escape(row.clock_in_window_minutes)} menit sebelum</small>`
                        : value,
            },
            {
                data: 'return_late_tolerance_minutes',
                orderable: false,
                render: (value, type) =>
                    type === 'display' ? (value == null ? '—' : `${escape(value)} menit`) : value,
            },
            {
                data: null,
                className: 'all',
                orderable: false,
                searchable: false,
                render: (value, type, row) =>
                    type === 'display'
                        ? `<div class="d-flex align-items-center"><a class="btn btn-text-secondary rounded-pill btn-icon" href="${escape(url(canEdit ? root.dataset.editUrl : root.dataset.showUrl, row.id))}" aria-label="${canEdit ? 'Edit' : 'Detail'} ${escape(row.name)}"><i class="icon-base ti tabler-${canEdit ? 'edit' : 'eye'} icon-22px" aria-hidden="true"></i></a>${canDelete ? `<button class="btn btn-text-secondary rounded-pill btn-icon" type="button" data-delete="${escape(row.id)}" aria-label="Hapus ${escape(row.name)}"><i class="icon-base ti tabler-trash icon-22px" aria-hidden="true"></i></button>` : ''}</div>`
                        : '',
            },
        ],
        responsive: templateTableResponsive((row) => row.name),
        layout: templateTableLayout('Cari lokasi', buttons),
        language: {
            ...templateTableLanguage,
            emptyTable: 'Belum ada lokasi',
            zeroRecords: 'Lokasi tidak ditemukan',
        },
        drawCallback: () => normalizeTemplateTable(root),
        initComplete: () => normalizeTemplateTable(root),
    });
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-delete]');
        if (!button || !canDelete || busy) return;
        selected = rows.get(button.dataset.delete);
        if (!selected) return;
        message(document.getElementById('location-delete-error'), '');
        document.getElementById('location-delete-text').textContent =
            'Hapus lokasi ' + selected.name + '?';
        modal.show();
    });
    document.getElementById('location-delete-confirm').addEventListener('click', async () => {
        if (!canDelete || !selected || busy) return;
        busy = true;
        modalElement.querySelectorAll('button').forEach((el) => (el.disabled = true));
        const button = document.getElementById('location-delete-confirm');
        button.textContent = 'Menghapus...';
        try {
            await http.get('/auth/csrf-cookie');
            await http.delete(root.dataset.url + '/' + selected.id, {
                data: { revision: selected.revision },
            });
            modal.hide();
            message(document.getElementById('location-feedback'), 'Lokasi dihapus.');
            const info = table.page.info();
            if (rows.size === 1 && info.page > 0) table.page(info.page - 1);
            table.ajax.reload(null, false);
        } catch (error) {
            message(document.getElementById('location-delete-error'), apiMessage(error));
        } finally {
            busy = false;
            modalElement.querySelectorAll('button').forEach((el) => (el.disabled = false));
            button.textContent = 'Hapus';
        }
    });
    document
        .getElementById('location-type-filter')
        .addEventListener('change', () => table.ajax.reload());
    document.getElementById('location-retry').addEventListener('click', () => table.ajax.reload());
    await loaded;
    normalizeTemplateTable(root);
}
