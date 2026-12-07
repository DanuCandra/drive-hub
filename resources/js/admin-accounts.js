import { http, apiErrors, apiMessage } from './services/http';
import { notify } from './admin-notifications';
import {
    templateTableLayout,
    templateTableResponsive,
    templateTableControl,
    templateTableLanguage,
    normalizeTemplateTable,
    escapeTableText as escape,
} from './admin-datatables';
export async function initializeAccounts() {
    const root = document.getElementById('admin-accounts');
    const canCreate = root.dataset.canCreate === 'true';
    const canEdit = root.dataset.canEdit === 'true';
    const canDelete = root.dataset.canDelete === 'true';
    const form = document.getElementById('account-editor-form');
    const editorElement = document.getElementById('account-editor');
    const editor = bootstrap.Modal.getOrCreateInstance(editorElement, {
        backdrop: 'static',
        keyboard: false,
    });
    const deleteElement = document.getElementById('account-delete');
    const deletion = bootstrap.Modal.getOrCreateInstance(deleteElement, {
        backdrop: 'static',
        keyboard: false,
    });
    const rows = new Map();
    const disabledForRequest = new Set();
    let selected = null,
        page = 1,
        busy = false,
        request = null,
        table;
    function visible(el, value) {
        el.hidden = !value;
        el.classList.toggle('d-none', !value);
        el.classList.toggle('d-block', value);
    }
    function message(el, text) {
        el.textContent = text;
        visible(el, !!text);
    }
    function state(value) {
        root.querySelectorAll('[data-accounts-state]').forEach((el) =>
            visible(el, el.dataset.accountsState === value),
        );
    }
    function action(account, label, icon, action) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-text-secondary rounded-pill waves-effect btn-icon';
        button.dataset.id = account.id;
        button.dataset.action = action;
        button.setAttribute('aria-label', `${label} ${account.nik}`);
        const symbol = document.createElement('i');
        symbol.className = `icon-base ti tabler-${icon} icon-22px`;
        symbol.setAttribute('aria-hidden', 'true');
        button.append(symbol);
        return button;
    }
    const buttons =
        canCreate
            ? [
                  {
                      text: '<i class="icon-base ti tabler-plus icon-xs me-0 me-sm-2"></i><span class="d-none d-sm-inline-block">Tambah akun</span>',
                      className: 'add-new btn btn-primary',
                      attr: { id: 'account-add', 'aria-label': 'Tambah akun' },
                      action: () => open(),
                  },
              ]
            : [];
    let firstLoad;
    const loaded = new Promise((resolve) => (firstLoad = resolve));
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
                    page: Math.floor(query.start / query.length) + 1,
                    per_page: query.length,
                    q: query.search.value,
                    sort:
                        ['nik', 'nik', 'name', 'role', 'is_active'][query.order[0]?.column] ??
                        'nik',
                    direction: query.order[0]?.dir ?? 'asc',
                };
                const role = document.getElementById('account-role-filter').value,
                    active = document.getElementById('account-status-filter').value;
                if (role) params.role = role;
                if (active !== '') params.active = active;
                const { data } = await http.get(root.dataset.url, {
                    params,
                    signal: current.signal,
                });
                if (current.signal.aborted) return;
                rows.clear();
                data.data.forEach((account) => rows.set(account.id, account));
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
                root.querySelector('[data-list-error]').textContent = apiMessage(error);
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
            { data: 'nik', className: 'all', render: DataTable.render.text() },
            {
                data: 'name',
                render: (value, type) => {
                    if (type !== 'display') return value;
                    const initials = value
                        .trim()
                        .split(/\s+/)
                        .slice(0, 2)
                        .map((word) => Array.from(word)[0] ?? '')
                        .join('')
                        .toUpperCase();
                    return `<div class="d-flex justify-content-start align-items-center user-name"><div class="avatar-wrapper"><div class="avatar avatar-sm me-4"><span class="avatar-initial rounded-circle bg-label-primary" aria-hidden="true">${escape(initials)}</span></div></div><span class="text-heading text-truncate fw-medium">${escape(value)}</span></div>`;
                },
            },
            {
                data: 'role',
                render: (value, type) =>
                    type === 'display'
                        ? `<span class="text-truncate d-flex align-items-center text-heading"><i class="icon-base ti tabler-${{ it: 'device-desktop', ga: 'shield-check', driver: 'steering-wheel', user: 'user', security: 'shield' }[value] ?? 'user'} icon-md text-primary me-2" aria-hidden="true"></i>${escape({ it: 'IT', ga: 'GA', driver: 'Driver', user: 'User', security: 'Security' }[value] ?? 'Belum diatur')}</span>`
                        : value,
            },
            {
                data: 'is_active',
                render: (value, type) =>
                    type === 'display'
                        ? `<span class="badge ${value ? 'bg-label-success' : 'bg-label-secondary'}">${value ? 'Aktif' : 'Nonaktif'}</span>`
                        : value,
            },
            {
                data: null,
                className: 'all',
                orderable: false,
                searchable: false,
                render: (value, type, account) => {
                    if (type !== 'display') return '';
                    const actions = document.createElement('div');
                    actions.className = 'd-flex align-items-center';
                    actions.append(action(account, canEdit ? 'Edit' : 'Detail', canEdit ? 'edit' : 'eye', 'edit'));
                    if (canDelete && !account.is_current_account) {
                        actions.append(action(account, 'Hapus', 'trash', 'delete'));
                    }
                    return actions;
                },
            },
        ],
        responsive: templateTableResponsive((row) => row.name),
        layout: templateTableLayout('Cari NIK atau nama', buttons),
        language: templateTableLanguage,
        drawCallback: function () {
            normalizeTemplateTable(root);
        },
        initComplete: function () {
            normalizeTemplateTable(root);
        },
    });
    async function load() {
        table.page(Math.max(0, page - 1));
        await new Promise((resolve) => table.ajax.reload(resolve, false));
    }
    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach((el) => {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
        });
        form.querySelectorAll('[data-error]').forEach((el) => message(el, ''));
    }
    function open(account = null) {
        if (busy || (!account && !canCreate)) return;
        const readonly = !!account && !canEdit;
        selected = account;
        form.reset();
        clearErrors();
        document.getElementById('account-editor-title').textContent = account
            ? readonly
                ? 'Detail akun'
                : 'Edit akun'
            : 'Tambah akun';
        form.querySelectorAll('input,select').forEach((input) => (input.disabled = readonly));
        if (account?.is_current_account) {
            form.elements.namedItem('role').disabled = true;
            form.elements.namedItem('is_active').disabled = true;
        }
        visible(form.querySelector('[data-save]'), !readonly);
        visible(document.getElementById('account-password-field'), !readonly);
        document.getElementById('account-password-help').textContent = account
            ? 'Kosongkan jika tidak diganti. Minimal 8 karakter.'
            : 'Minimal 8 karakter.';
        const password = form.elements.namedItem('password');
        password.type = 'password';
        password.required = !account;
        document.getElementById('account-password-toggle').setAttribute('aria-pressed', 'false');
        document
            .getElementById('account-password-toggle')
            .setAttribute('aria-label', 'Tampilkan kata sandi');
        document.querySelector('#account-password-toggle i').className =
            'icon-base ti tabler-eye-off';
        if (account)
            for (const key of ['nik', 'name', 'role', 'is_active'])
                form.elements.namedItem(key).value =
                    key === 'is_active' ? String(Number(account[key])) : (account[key] ?? '');
        editor.show();
    }
    function setBusy(value, container) {
        busy = value;
        container.setAttribute('aria-busy', String(value));
        if (value) {
            container.querySelectorAll('button:enabled,input:enabled,select:enabled').forEach((el) => {
                disabledForRequest.add(el);
                el.disabled = true;
            });
        } else {
            disabledForRequest.forEach((el) => (el.disabled = false));
            disabledForRequest.clear();
        }
    }
    editorElement.addEventListener('shown.bs.modal', () => {
        const nik = form.elements.namedItem('nik');
        (nik.disabled ? editorElement.querySelector('.btn-close') : nik).focus();
    });
    editorElement.addEventListener('hidden.bs.modal', () => {
        form.reset();
        selected = null;
    });

    document.getElementById('account-password-toggle').addEventListener('click', (event) => {
        const input = form.elements.namedItem('password');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        const btn = event.currentTarget;
        btn.setAttribute('aria-pressed', String(show));
        btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        btn.querySelector('i').className = 'icon-base ti tabler-' + (show ? 'eye' : 'eye-off');
    });
    root.querySelector('tbody').addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-action]');
        if (!btn || busy) return;
        const account = rows.get(btn.dataset.id);
        if (!account) return;
        if (btn.dataset.action === 'edit') open(account);
        else if (canDelete && !account.is_current_account) {
            selected = account;
            document.getElementById('account-delete-text').textContent =
                `Hapus akun ${account.name} (${account.nik})?`;
            deletion.show();
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        if (selected ? !canEdit : !canCreate) return;
        clearErrors();
        const values = Object.fromEntries(new FormData(form));
        values.is_active = values.is_active === '1';
        if (selected) {
            values.revision = selected.revision;
            if (selected.is_current_account) {
                values.role = selected.role;
                values.is_active = selected.is_active;
            }
            if (!values.password) delete values.password;
        }
        setBusy(true, editorElement);
        form.querySelector('[data-save]').textContent = 'Menyimpan…';
        let invalid;
        try {
            await http.get('/auth/csrf-cookie');
            if (selected) await http.put(root.dataset.url + '/' + selected.id, values);
            else await http.post(root.dataset.url, values);
            editor.hide();
            notify('success', 'Akun disimpan.');
            await load();
        } catch (error) {
            const errors = apiErrors(error);
            for (const [key, items] of Object.entries(errors)) {
                const input = form.elements.namedItem(key);
                const output = form.querySelector('[data-error="' + key + '"]');
                if (!input || !output) continue;
                input.classList.add('is-invalid');
                input.setAttribute('aria-invalid', 'true');
                message(output, items[0]);
                invalid ??= input;
            }
            if (!invalid) notify('error', apiMessage(error));
        } finally {
            setBusy(false, editorElement);
            form.querySelector('[data-save]').textContent = 'Simpan';
            invalid?.focus();
        }
    });
    document.getElementById('account-delete-confirm').addEventListener('click', async () => {
        if (busy || !selected || !canDelete || selected.is_current_account) return;
        setBusy(true, deleteElement);
        const btn = document.getElementById('account-delete-confirm');
        btn.textContent = 'Menghapus…';
        try {
            await http.get('/auth/csrf-cookie');
            await http.delete(root.dataset.url + '/' + selected.id, {
                data: { revision: selected.revision },
            });
            deletion.hide();
            notify('success', 'Akun dihapus.');
            if (rows.size === 1 && page > 1) page--;
            await load();
        } catch (error) {
            notify('error', apiMessage(error));
        } finally {
            setBusy(false, deleteElement);
            btn.textContent = 'Hapus';
        }
    });

    document
        .getElementById('account-role-filter')
        .addEventListener('change', () => table.ajax.reload());
    document
        .getElementById('account-status-filter')
        .addEventListener('change', () => table.ajax.reload());
    document.getElementById('account-retry').addEventListener('click', () => table.ajax.reload());
    await loaded;
    normalizeTemplateTable(root);
}
