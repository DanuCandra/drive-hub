import { http, apiErrors, apiMessage } from './services/http';
import { notify } from './admin-notifications';
import {
    templateTableLayout,
    templateTableAction,
    templateTableResponsive,
    templateTableControl,
    templateTableLanguage,
    normalizeTemplateTable,
    escapeTableText as escape,
} from './admin-datatables';
export async function initializeDrivers() {
    const root = document.getElementById('admin-drivers');
    const canCreate = root.dataset.canCreate === 'true',
        canEdit = root.dataset.canEdit === 'true',
        canDelete = root.dataset.canDelete === 'true';
    const form = document.getElementById('driver-editor-form'),
        editorElement = document.getElementById('driver-editor'),
        deleteElement = document.getElementById('driver-delete');
    const account = document.getElementById('driver-account'),
        vehicle = document.getElementById('driver-vehicle'),
        vehicleOrigin = document.getElementById('driver-vehicle-origin');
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
    function visible(el, show) {
        el.hidden = !show;
        el.classList.toggle('d-none', !show);
    }
    function message(el, text) {
        el.textContent = text;
        visible(el, !!text);
    }
    function state(value) {
        root.querySelectorAll('[data-drivers-state]').forEach((el) =>
            visible(el, el.dataset.driversState === value),
        );
    }
    function setupSelect(element, url, placeholder) {
        $(element).select2({
            dropdownParent: $(editorElement),
            placeholder,
            allowClear: true,
            width: '100%',
            maximumInputLength: 100,
            ajax: {
                delay: 250,
                data: (params) => ({ q: params.term ?? '', page: params.page ?? 1 }),
                transport: (params, success, failure) => {
                    const controller = new AbortController();
                    http.get(url, { params: params.data, signal: controller.signal })
                        .then((response) => {
                            message(document.getElementById('driver-options-error'), '');
                            success(response.data);
                        })
                        .catch((error) => {
                            if (controller.signal.aborted) return;
                            message(
                                document.getElementById('driver-options-error'),
                                apiMessage(error),
                            );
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
                noResults: () =>
                    element === account
                        ? 'Tidak ada akun Driver yang tersedia.'
                        : 'Kendaraan tidak ditemukan.',
                errorLoading: () => 'Pilihan belum dapat dimuat.',
                inputTooLong: () => 'Pencarian maksimal 100 karakter.',
            },
        });
    }
    setupSelect(account, root.dataset.optionsUrl, 'Pilih akun Driver');
    setupSelect(vehicle, root.dataset.vehiclesUrl, 'Pilih kendaraan');
    function setSelection(element, id, text) {
        element.replaceChildren(new Option('', ''));
        if (id) element.append(new Option(text, id, true, true));
        $(element).trigger('change.select2');
    }
    function clearErrors() {
        form.querySelectorAll('[data-field-error]').forEach((el) => {
            el.textContent = '';
            const input = form.elements.namedItem(el.dataset.fieldError);
            input.classList.remove('is-invalid');
            input.removeAttribute('aria-invalid');
        });
        message(document.getElementById('driver-options-error'), '');
    }
    function badges(users) {
        return users.length
            ? users
                  .map(
                      (user) =>
                          `<span class="badge bg-label-secondary me-1 mb-1">${escape(user.name)}</span>`,
                  )
                  .join('')
            : '<span class="text-body-secondary">Belum ada User</span>';
    }
    function clockOutRecipient(origin, users) {
        if (origin === 'AST') return '<span class="badge bg-label-secondary">Security</span>';
        if (origin === 'MESS') return badges(users);
        return '<span class="text-body-secondary">Belum diatur</span>';
    }
    function updateClockOutRecipient() {
        visible(document.getElementById('driver-users-group'), !!vehicleOrigin.value);
        document.getElementById('driver-users').innerHTML = clockOutRecipient(
            vehicleOrigin.value,
            selected?.default_users ?? [],
        );
    }
    vehicleOrigin.addEventListener('change', updateClockOutRecipient);
    function open(driver = null) {
        if (busy || (!driver && !canCreate)) return;
        selected = driver;
        clearErrors();
        const readonly = !!driver && !canEdit;
        document.getElementById('driver-editor-title').textContent = driver
            ? readonly
                ? 'Detail Driver'
                : 'Edit Driver'
            : 'Tambah Driver';
        account.disabled = !!driver;
        vehicle.disabled = readonly;
        vehicleOrigin.disabled = readonly;
        vehicleOrigin.value = driver?.default_vehicle_origin ?? '';
        setSelection(account, driver?.user_id, driver ? driver.name + ' · ' + driver.nik : '');
        const car = driver?.default_vehicle;
        setSelection(
            vehicle,
            car?.id,
            car ? car.plate_number + ' · ' + car.brand + ' ' + car.model : '',
        );
        updateClockOutRecipient();
        visible(document.getElementById('driver-save'), !readonly);
        document.getElementById('driver-cancel').textContent = readonly ? 'Tutup' : 'Batal';
        const accountsLink = document.getElementById('driver-accounts-link');
        if (accountsLink) visible(accountsLink, !driver);
        editor.show();
    }
    const buttons = canCreate
        ? [
              {
                  text: '<i class="icon-base ti tabler-plus icon-xs me-0 me-sm-2"></i><span class="d-none d-sm-inline-block">Tambah Driver</span>',
                  className: 'add-new btn btn-primary',
                  attr: { id: 'driver-add', 'aria-label': 'Tambah Driver' },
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
                    sort: ['name', 'name', 'plate_number'][query.order[0]?.column] ?? 'name',
                    direction: query.order[0]?.dir ?? 'asc',
                };
                const { data } = await http.get(root.dataset.url, {
                    params,
                    signal: current.signal,
                });
                if (current.signal.aborted) return;
                rows.clear();
                data.data.forEach((driver) => rows.set(driver.id, driver));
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
                message(document.getElementById('driver-list-error'), apiMessage(error));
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
                render: (value, type, driver) => {
                    if (type !== 'display') return value;
                    const initials = value
                        .trim()
                        .split(/\s+/)
                        .slice(0, 2)
                        .map((word) => Array.from(word)[0] ?? '')
                        .join('')
                        .toUpperCase();
                    return `<div class="d-flex justify-content-start align-items-center user-name"><div class="avatar-wrapper"><div class="avatar avatar-sm me-4"><span class="avatar-initial rounded-circle bg-label-primary">${escape(initials)}</span></div></div><div class="d-flex flex-column"><span class="text-heading fw-medium">${escape(value)}</span><small>${escape(driver.nik)}</small></div></div>`;
                },
            },
            {
                data: 'default_vehicle',
                render: (car, type) =>
                    type === 'display'
                        ? car
                            ? `<div class="d-flex flex-column"><span class="text-heading fw-medium text-nowrap">${escape(car.plate_number)}</span><small>${escape(car.brand)} ${escape(car.model)}</small></div>`
                            : '<span class="text-body-secondary">Belum diatur</span>'
                        : (car?.plate_number ?? ''),
            },
            {
                data: 'default_vehicle_origin',
                orderable: false,
                defaultContent: '',
                render: (value, type) =>
                    type === 'display'
                        ? value
                            ? escape(value)
                            : '<span class="text-body-secondary">Belum diatur</span>'
                        : (value ?? ''),
            },
            {
                data: 'default_users',
                orderable: false,
                searchable: false,
                render: (users, type, driver) =>
                    type === 'display'
                        ? clockOutRecipient(driver.default_vehicle_origin, users)
                        : '',
            },
            {
                data: null,
                className: 'all',
                orderable: false,
                searchable: false,
                render: (value, type, driver) => {
                    if (type !== 'display') return '';
                    const actions = document.createElement('div');
                    actions.className = 'd-flex align-items-center';
                    actions.append(
                        templateTableAction(
                            driver.id,
                            `${canEdit ? 'Edit' : 'Detail'} ${driver.nik}`,
                            canEdit ? 'edit' : 'eye',
                            'edit',
                        ),
                    );
                    if (canDelete)
                        actions.append(
                            templateTableAction(
                                driver.id,
                                `Hapus ${driver.nik}`,
                                'trash',
                                'delete',
                            ),
                        );
                    return actions;
                },
            },
        ],
        responsive: templateTableResponsive((row) => row.name),
        layout: templateTableLayout('Cari Driver atau kendaraan', buttons),
        language: {
            ...templateTableLanguage,
            emptyTable: 'Belum ada Driver',
            zeroRecords: 'Driver tidak ditemukan',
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
        container.querySelectorAll('input,select,button').forEach((el) => (el.disabled = value));
        if (!value && container === editorElement) {
            account.disabled = !!selected;
            vehicle.disabled = !!selected && !canEdit;
            vehicleOrigin.disabled = !!selected && !canEdit;
        }
    }
    editorElement.addEventListener('shown.bs.modal', () => {
        const field = account.disabled ? vehicle : account;
        if (field.disabled) editorElement.querySelector('.btn-close').focus();
        else $(field).next('.select2').find('.select2-selection').trigger('focus');
    });
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action]');
        if (!button || busy) return;
        const driver = rows.get(button.dataset.id);
        if (!driver) return;
        if (button.dataset.action === 'edit') open(driver);
        else if (canDelete) {
            selected = driver;
            document.getElementById('driver-delete-text').textContent =
                `Hapus pengaturan Driver ${driver.name}?`;
            deletion.show();
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || (selected ? !canEdit : !canCreate)) return;
        clearErrors();
        const values = {
            default_vehicle_id: vehicle.value || null,
            default_vehicle_origin: vehicleOrigin.value || null,
        };
        if (selected) values.revision = selected.revision;
        else values.user_id = account.value;
        setBusy(true, editorElement);
        document.getElementById('driver-save').textContent = 'Menyimpan…';
        let invalid;
        try {
            await http.get('/auth/csrf-cookie');
            if (selected) await http.put(root.dataset.url + '/' + selected.id, values);
            else await http.post(root.dataset.url, values);
            editor.hide();
            notify('success', 'Driver disimpan.');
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
            if (!invalid) notify('error', apiMessage(error));
        } finally {
            setBusy(false, editorElement);
            document.getElementById('driver-save').textContent = 'Simpan';
            if (invalid && !invalid.disabled) {
                if (invalid.classList.contains('select2-hidden-accessible'))
                    $(invalid).select2('open');
                else invalid.focus();
            }
        }
    });
    document.getElementById('driver-delete-confirm').addEventListener('click', async () => {
        if (busy || !selected || !canDelete) return;
        setBusy(true, deleteElement);
        const button = document.getElementById('driver-delete-confirm');
        button.textContent = 'Menghapus…';
        try {
            await http.get('/auth/csrf-cookie');
            await http.delete(root.dataset.url + '/' + selected.id, {
                data: { revision: selected.revision },
            });
            deletion.hide();
            notify('success', 'Pengaturan Driver dihapus.');
            if (rows.size === 1 && page > 1) page--;
            await reload();
        } catch (error) {
            notify('error', apiMessage(error));
        } finally {
            setBusy(false, deleteElement);
            button.textContent = 'Hapus';
        }
    });
    document.getElementById('driver-retry').addEventListener('click', () => table.ajax.reload());
    await loaded;
    normalizeTemplateTable(root);
}
