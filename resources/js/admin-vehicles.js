import { http, apiErrors, apiMessage } from './services/http';
import {
    templateTableLayout,
    templateTableResponsive,
    templateTableControl,
    templateTableLanguage,
    normalizeTemplateTable,
    escapeTableText as escape,
} from './admin-datatables';
export async function initializeVehicles() {
    const root = document.getElementById('admin-vehicles');
    const canCreate = root.dataset.canCreate === 'true',
        canEdit = root.dataset.canEdit === 'true',
        canDelete = root.dataset.canDelete === 'true';
    const form = document.getElementById('vehicle-editor-form'),
        editorElement = document.getElementById('vehicle-editor'),
        deleteElement = document.getElementById('vehicle-delete');
    const editor = bootstrap.Modal.getOrCreateInstance(editorElement, {
            backdrop: 'static',
            keyboard: false,
        }),
        deletion = bootstrap.Modal.getOrCreateInstance(deleteElement, {
            backdrop: 'static',
            keyboard: false,
        });
    const rows = new Map();
    let selected = null,
        busy = false,
        page = 1,
        request = null,
        table,
        firstLoad;
    const loaded = new Promise((resolve) => (firstLoad = resolve));
    function visible(el, value) {
        el.hidden = !value;
        el.classList.toggle('d-none', !value);
    }
    function message(el, text) {
        el.textContent = text;
        visible(el, !!text);
    }
    function state(value) {
        root.querySelectorAll('[data-vehicles-state]').forEach((el) =>
            visible(el, el.dataset.vehiclesState === value),
        );
    }
    function action(vehicle, label, icon, key) {
        return `<button type="button" class="btn btn-text-secondary rounded-pill waves-effect btn-icon" data-action="${key}" data-id="${escape(vehicle.id)}" aria-label="${label} ${escape(vehicle.plate_number)}"><i class="icon-base ti tabler-${icon} icon-22px" aria-hidden="true"></i></button>`;
    }
    function clearErrors() {
        form.querySelectorAll('[data-field-error]').forEach((el) => {
            el.textContent = '';
            const input = form.elements.namedItem(el.dataset.fieldError);
            input.classList.remove('is-invalid');
            input.removeAttribute('aria-invalid');
        });
        message(document.getElementById('vehicle-form-error'), '');
    }
    function open(vehicle = null) {
        if (busy) return;
        selected = vehicle;
        form.reset();
        clearErrors();
        const readonly = !!vehicle && !canEdit;
        document.getElementById('vehicle-editor-title').textContent = vehicle
            ? readonly
                ? 'Detail kendaraan'
                : 'Edit kendaraan'
            : 'Tambah kendaraan';
        for (const key of ['plate_number', 'brand', 'model']) {
            const input = form.elements.namedItem(key);
            input.value = vehicle?.[key] ?? '';
            input.disabled = readonly;
        }
        visible(document.getElementById('vehicle-save'), !readonly);
        document.getElementById('vehicle-cancel').textContent = readonly ? 'Tutup' : 'Batal';
        editor.show();
    }
    const buttons = canCreate
        ? [
              {
                  text: '<i class="icon-base ti tabler-plus icon-xs me-0 me-sm-2"></i><span class="d-none d-sm-inline-block">Tambah kendaraan</span>',
                  className: 'add-new btn btn-primary',
                  attr: { id: 'vehicle-add', 'aria-label': 'Tambah kendaraan' },
                  action: () => open(),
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
                        ['plate_number', 'plate_number', 'brand', 'model'][
                            query.order[0]?.column
                        ] ?? 'plate_number',
                    direction: query.order[0]?.dir ?? 'asc',
                };
                const { data } = await http.get(root.dataset.url, {
                    params,
                    signal: current.signal,
                });
                if (current.signal.aborted) return;
                rows.clear();
                data.data.forEach((vehicle) => rows.set(vehicle.id, vehicle));
                page = data.meta.current_page;
                state('ready');
                callback({
                    draw: query.draw,
                    data: data.data,
                    recordsTotal: data.meta.unfiltered_total,
                    recordsFiltered: data.meta.total,
                });
            } catch (error) {
                if (current.signal.aborted) return;
                message(document.getElementById('vehicle-list-error'), apiMessage(error));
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
                data: 'plate_number',
                className: 'all',
                render: (value, type) =>
                    type === 'display'
                        ? `<span class="text-heading text-nowrap fw-medium">${escape(value)}</span>`
                        : value,
            },
            { data: 'brand', render: DataTable.render.text() },
            { data: 'model', render: DataTable.render.text() },
            {
                data: null,
                className: 'all',
                orderable: false,
                searchable: false,
                render: (value, type, vehicle) =>
                    type === 'display'
                        ? `<div class="d-flex align-items-center">${action(vehicle, canEdit ? 'Edit' : 'Detail', canEdit ? 'edit' : 'eye', 'edit')}${canDelete ? action(vehicle, 'Hapus', 'trash', 'delete') : ''}</div>`
                        : '',
            },
        ],
        responsive: templateTableResponsive((row) => row.plate_number),
        layout: templateTableLayout('Cari kendaraan', buttons),
        language: {
            ...templateTableLanguage,
            emptyTable: 'Belum ada kendaraan',
            zeroRecords: 'Kendaraan tidak ditemukan',
        },
        drawCallback: () => normalizeTemplateTable(root),
        initComplete: () => normalizeTemplateTable(root),
    });
    async function reload() {
        table.page(Math.max(0, page - 1));
        await new Promise((resolve) => table.ajax.reload(resolve, false));
    }
    function setBusy(value, container) {
        busy = value;
        container.setAttribute('aria-busy', String(value));
        container.querySelectorAll('input,button').forEach((el) => (el.disabled = value));
    }
    editorElement.addEventListener('shown.bs.modal', () => {
        if (!form.elements.namedItem('plate_number').disabled)
            form.elements.namedItem('plate_number').focus();
    });
    editorElement.addEventListener('hidden.bs.modal', () => form.reset());
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action]');
        if (!button || busy) return;
        const vehicle = rows.get(button.dataset.id);
        if (!vehicle) return;
        if (button.dataset.action === 'edit') open(vehicle);
        else if (canDelete) {
            selected = vehicle;
            message(document.getElementById('vehicle-delete-error'), '');
            document.getElementById('vehicle-delete-text').textContent =
                `Hapus kendaraan ${vehicle.plate_number}?`;
            deletion.show();
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || (selected ? !canEdit : !canCreate)) return;
        clearErrors();
        const values = Object.fromEntries(new FormData(form));
        if (selected) values.revision = selected.revision;
        setBusy(true, editorElement);
        document.getElementById('vehicle-save').textContent = 'Menyimpan…';
        let invalid;
        try {
            await http.get('/auth/csrf-cookie');
            if (selected) await http.put(root.dataset.url + '/' + selected.id, values);
            else await http.post(root.dataset.url, values);
            editor.hide();
            message(document.getElementById('vehicle-feedback'), 'Kendaraan disimpan.');
            await reload();
        } catch (error) {
            for (const [key, messages] of Object.entries(apiErrors(error))) {
                const input = form.elements.namedItem(key),
                    output = form.querySelector('[data-field-error="' + key + '"]');
                if (!input || !output) continue;
                input.classList.add('is-invalid');
                input.setAttribute('aria-invalid', 'true');
                output.textContent = messages[0];
                invalid ??= input;
            }
            if (!invalid) message(document.getElementById('vehicle-form-error'), apiMessage(error));
        } finally {
            setBusy(false, editorElement);
            document.getElementById('vehicle-save').textContent = 'Simpan';
            invalid?.focus();
        }
    });
    document.getElementById('vehicle-delete-confirm').addEventListener('click', async () => {
        if (busy || !selected || !canDelete) return;
        setBusy(true, deleteElement);
        const button = document.getElementById('vehicle-delete-confirm');
        button.textContent = 'Menghapus…';
        try {
            await http.get('/auth/csrf-cookie');
            await http.delete(root.dataset.url + '/' + selected.id, {
                data: { revision: selected.revision },
            });
            deletion.hide();
            message(document.getElementById('vehicle-feedback'), 'Kendaraan dihapus.');
            if (rows.size === 1 && page > 1) page--;
            await reload();
        } catch (error) {
            message(document.getElementById('vehicle-delete-error'), apiMessage(error));
        } finally {
            setBusy(false, deleteElement);
            button.textContent = 'Hapus';
        }
    });
    document.getElementById('vehicle-retry').addEventListener('click', () => table.ajax.reload());
    await loaded;
    normalizeTemplateTable(root);
}
