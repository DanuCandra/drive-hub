import { http, apiErrors, apiMessage } from './services/http';

export async function initializePermissions() {
    const root = document.getElementById('admin-permissions');
    const canEdit = root.dataset.canEdit === 'true';
    const form = document.getElementById('permissions-form');
    const options = document.getElementById('permissions-options');
    const search = document.getElementById('permissions-search');
    const save = document.getElementById('permissions-save');
    const reset = document.getElementById('permissions-reset');
    const error = document.getElementById('permissions-form-error');
    const reload = document.getElementById('permissions-reload');
    const success = document.getElementById('permissions-success');
    const dirtyBadge = document.getElementById('permissions-dirty');
    const icons = {
        Utama: 'smart-home',
        Operasional: 'route',
        'Master Data': 'database',
        Laporan: 'chart-bar',
        Sistem: 'settings',
    };
    const menuIcons = {
        dashboard: 'smart-home',
        services: 'route',
        attendance: 'clock',
        'master.accounts': 'id-badge-2',
        'master.drivers': 'steering-wheel',
        'master.passengers': 'users',
        'master.standards': 'clock-hour-4',
        'master.vehicles': 'car',
        'master.locations': 'map-pin',
        reports: 'chart-bar',
        access: 'shield-check',
        audit: 'list-details',
        settings: 'settings',
    };
    let data = null,
        busy = false,
        loading = false,
        dirty = false;

    function visible(element, show) {
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }
    function state(value) {
        root.querySelectorAll('[data-permissions-state]').forEach((element) =>
            visible(element, element.dataset.permissionsState === value),
        );
    }
    function checks(container = options) {
        return [...container.querySelectorAll('[data-permission]')];
    }
    function selectedValues() {
        return checks()
            .filter((input) => input.checked)
            .map((input) => input.value)
            .sort();
    }
    function visibleChecks(category) {
        return [...category.querySelectorAll('[data-menu]')]
            .filter((menu) => !menu.hidden)
            .flatMap((menu) => checks(menu));
    }
    function updateControls() {
        if (!data) return;
        dirty = JSON.stringify(selectedValues()) !== JSON.stringify([...data.permissions].sort());
        visible(dirtyBadge, dirty);
        if (save) save.disabled = busy || loading || !dirty;
        if (reset) reset.disabled = busy || loading || !dirty;
        options
            .querySelectorAll('[data-permission]')
            .forEach((input) => (input.disabled = !canEdit || busy || loading));
        options.querySelectorAll('[data-category]').forEach((category) => {
            const select = category.querySelector('[data-select-category]');
            if (!select) return;
            const items = visibleChecks(category);
            const count = items.filter((input) => input.checked).length;
            select.checked = items.length > 0 && count === items.length;
            select.indeterminate = count > 0 && count < items.length;
            select.disabled = !canEdit || busy || loading || !items.length;
            category.querySelector('[data-select-label]').textContent = search.value.trim()
                ? 'Pilih hasil'
                : 'Pilih semua';
            select.setAttribute(
                'aria-label',
                (search.value.trim() ? 'Pilih hasil ' : 'Pilih semua ') + category.dataset.category,
            );
        });
        options.querySelectorAll('[data-menu]').forEach((menu) => {
            menu.querySelector('[data-menu-panel]').classList.toggle(
                'border-primary',
                !!menu.querySelector('[data-action="view"]:checked'),
            );
        });
    }
    function filter() {
        const query = search.value.trim().toLocaleLowerCase('id');
        let count = 0;
        options.querySelectorAll('[data-category]').forEach((category) => {
            let matches = 0;
            category.querySelectorAll('[data-menu]').forEach((menu) => {
                const show = menu.dataset.search.includes(query);
                visible(menu, show);
                if (show) matches++;
            });
            visible(category, matches > 0);
            count += matches;
        });
        visible(document.getElementById('permissions-empty'), count === 0);
        updateControls();
    }
    function render() {
        options.replaceChildren();
        const granted = new Set(data.permissions);
        const categories = new Map();
        for (const [key, definition] of Object.entries(data.groups)) {
            if (!categories.has(definition.category)) {
                const category = document.createElement('section');
                category.dataset.category = definition.category;
                const id = 'permission-category-' + categories.size;
                category.setAttribute('aria-labelledby', id);
                const header = document.createElement('div');
                header.className =
                    'd-flex align-items-center justify-content-between flex-wrap gap-3 mb-4';
                const heading = document.createElement('h6');
                heading.className = 'mb-0 d-flex align-items-center gap-2';
                heading.id = id;
                heading.innerHTML =
                    '<i class="icon-base ti tabler-' +
                    (icons[definition.category] ?? 'folder') +
                    ' icon-20px text-primary" aria-hidden="true"></i>';
                heading.append(document.createTextNode(definition.category));
                header.append(heading);
                if (canEdit) {
                    const control = document.createElement('div');
                    control.className = 'form-check mb-0';
                    const input = document.createElement('input');
                    input.className = 'form-check-input';
                    input.type = 'checkbox';
                    input.id = id + '-all';
                    input.dataset.selectCategory = 'true';
                    input.setAttribute('aria-label', 'Pilih semua ' + definition.category);
                    const label = document.createElement('label');
                    label.className = 'form-check-label';
                    label.htmlFor = input.id;
                    label.dataset.selectLabel = 'true';
                    label.textContent = 'Pilih semua';
                    control.append(input, label);
                    header.append(control);
                }
                const grid = document.createElement('div');
                grid.className = 'row g-4';
                grid.dataset.menuGrid = 'true';
                category.append(header, grid);
                options.append(category);
                categories.set(definition.category, grid);
            }
            const menu = document.createElement('div');
            menu.className = 'col-md-6';
            menu.dataset.menu = key;
            menu.dataset.search = [
                definition.category,
                definition.label,
                ...Object.values(definition.actions),
            ]
                .join(' ')
                .toLocaleLowerCase('id');
            const panel = document.createElement('fieldset');
            panel.className = 'border rounded p-4 h-100';
            panel.dataset.menuPanel = 'true';
            const labelId = 'permission-menu-' + key.replaceAll('.', '-');
            panel.setAttribute('aria-labelledby', labelId);
            const title = document.createElement('h6');
            title.className = 'mb-4 d-flex align-items-center gap-2';
            title.id = labelId;
            title.innerHTML =
                '<i class="icon-base ti tabler-' +
                (menuIcons[key] ?? 'folder') +
                ' icon-20px text-body-secondary" aria-hidden="true"></i>';
            title.append(document.createTextNode(definition.label));
            const actions = document.createElement('div');
            actions.className = 'd-flex flex-wrap gap-4';
            for (const [action, text] of Object.entries(definition.actions)) {
                const control = document.createElement('div');
                control.className = 'form-check mb-0';
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.className = 'form-check-input';
                input.id = labelId + '-' + action;
                input.name = 'permissions[]';
                input.value = key + '.' + action;
                input.dataset.permission = 'true';
                input.dataset.action = action;
                input.checked = granted.has(input.value);
                input.disabled = !canEdit;
                input.setAttribute('aria-label', text + ' ' + definition.label);
                const label = document.createElement('label');
                label.className = 'form-check-label';
                label.htmlFor = input.id;
                label.textContent = text;
                control.append(input, label);
                actions.append(control);
            }
            panel.append(title, actions);
            menu.append(panel);
            categories.get(definition.category).append(menu);
        }
        filter();
    }
    async function load() {
        if (loading || busy) return;
        loading = true;
        root.setAttribute('aria-busy', 'true');
        state('loading');
        try {
            const response = await http.get(root.dataset.url);
            data = response.data.data;
            render();
            visible(error, false);
            visible(success, false);
            state('ready');
        } catch (reason) {
            root.querySelector('[data-permissions-error]').textContent = apiMessage(reason);
            state('error');
        } finally {
            loading = false;
            root.setAttribute('aria-busy', 'false');
            updateControls();
        }
    }
    search.addEventListener('input', filter);
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') event.preventDefault();
    });
    options.addEventListener('change', (event) => {
        if (!canEdit || busy || loading) return;
        const input = event.target;
        if (input.matches('[data-select-category]')) {
            visibleChecks(input.closest('[data-category]')).forEach(
                (check) => (check.checked = input.checked),
            );
        } else if (input.matches('[data-permission]')) {
            const menu = input.closest('[data-menu]');
            if (input.dataset.action === 'view' && !input.checked)
                checks(menu).forEach((check) => (check.checked = false));
            else if (input.checked) menu.querySelector('[data-action="view"]').checked = true;
        } else return;
        visible(success, false);
        updateControls();
    });
    reset?.addEventListener('click', () => {
        render();
        visible(error, false);
        visible(success, false);
    });
    document.getElementById('permissions-retry').addEventListener('click', () => void load());
    reload.addEventListener('click', () => void load());
    window.addEventListener('beforeunload', (event) => {
        if (!canEdit || !dirty) return;
        event.preventDefault();
        event.returnValue = '';
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!canEdit || !data || busy || loading || !dirty) return;
        const values = { permissions: selectedValues(), revision: data.revision };
        busy = true;
        form.setAttribute('aria-busy', 'true');
        visible(error, false);
        visible(success, false);
        updateControls();
        save.querySelector('span').textContent = 'Menyimpan...';
        try {
            await http.get('/auth/csrf-cookie');
            const response = await http.put(root.dataset.url, values);
            data = response.data.data;
            render();
            visible(success, true);
        } catch (reason) {
            document.getElementById('permissions-error-message').textContent =
                Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason);
            visible(reload, reason.response?.status === 409);
            visible(error, true);
        } finally {
            busy = false;
            form.setAttribute('aria-busy', 'false');
            save.querySelector('span').textContent = 'Simpan';
            updateControls();
        }
    });
    await load();
}
