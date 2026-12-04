import { http, apiErrors, apiMessage } from './services/http';
import { notify } from './admin-notifications';

export async function initializePassengerStandards() {
    const root = document.getElementById('admin-user-standards');
    const reload = document.getElementById('standard-reload');
    const form = document.getElementById('standard-form');
    const inputs = [...form.querySelectorAll('[data-standard-field]')];
    const save = document.getElementById('standard-save');
    const reset = document.getElementById('standard-reset');
    let data;
    let dirty = false;
    let busy = false;
    let loading = false;

    function visible(element, show) {
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }
    function state(value) {
        root.querySelectorAll('[data-standard-state]').forEach((element) =>
            visible(element, element.dataset.standardState === value),
        );
    }
    function changed() {
        return inputs.filter((element) => element.value !== element.dataset.original);
    }
    function sync() {
        dirty = changed().length > 0;
        visible(document.getElementById('standard-dirty'), dirty);
        save.disabled = busy || !dirty;
        reset.disabled = busy || !dirty;
    }
    function render() {
        document.getElementById('standard-user').textContent = data.user.name;
        document.getElementById('standard-user-info').textContent = [
            data.user.nik,
            data.user.origin,
            data.user.mess,
        ]
            .filter(Boolean)
            .join(' - ');
        const ast = data.user.origin === 'AST';
        const mutable = ast && Object.values(data.permissions).some(Boolean);
        visible(save, mutable);
        visible(reset, mutable);
        visible(document.getElementById('standard-ast'), ast);
        visible(document.getElementById('standard-mess'), !ast);
        inputs.forEach((element) => {
            const minutes = data[element.dataset.standardField];
            element.value = minutes === null ? '' : String(minutes);
            element.dataset.original = element.value;
        });
        setBusy(false);
    }
    function setBusy(value) {
        busy = value;
        form.setAttribute('aria-busy', String(value));
        inputs.forEach((element) => {
            element.disabled =
                value ||
                data.user.origin !== 'AST' ||
                (element.dataset.original === ''
                    ? !data.permissions.create
                    : !data.permissions.edit && !data.permissions.delete);
        });
        sync();
    }
    async function load() {
        if (busy || loading) return;
        loading = true;
        root.setAttribute('aria-busy', 'true');
        state('loading');
        try {
            data = (await http.get(root.dataset.url)).data.data;
            render();
            visible(reload, false);
            state('ready');
        } catch (error) {
            document.getElementById('standard-load-error').textContent = apiMessage(error);
            state('error');
        } finally {
            loading = false;
            root.setAttribute('aria-busy', 'false');
        }
    }
    inputs.forEach((element) => element.addEventListener('input', sync));
    reset.addEventListener('click', () => {
        render();
        visible(reload, false);
    });
    document.getElementById('standard-retry').addEventListener('click', () => void load());
    reload.addEventListener('click', () => void load());
    window.addEventListener('beforeunload', (event) => {
        if (dirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!data || busy || !dirty || data.user.origin !== 'AST') return;
        visible(reload, false);
        const changes = changed();
        const invalid = changes.find(
            (element) =>
                element.value !== '' &&
                (!element.validity.valid || !Number.isInteger(Number(element.value))),
        );
        const forbidden = changes.find((element) => {
            const action =
                element.dataset.original === ''
                    ? 'create'
                    : element.value === ''
                      ? 'delete'
                      : 'edit';
            return !data.permissions[action];
        });
        if (invalid || forbidden) {
            notify(
                'error',
                invalid
                    ? 'Isi durasi dengan menit bulat, minimal 0.'
                    : 'Izin untuk perubahan standar ini tidak tersedia.',
            );
            (invalid ?? forbidden).focus();
            return;
        }
        const payload = { revision: data.revision };
        inputs.forEach((element) => {
            payload[element.dataset.standardField] =
                element.value === '' ? null : Number(element.value);
        });
        setBusy(true);
        save.textContent = 'Menyimpan...';
        try {
            await http.get('/auth/csrf-cookie');
            data = (await http.put(root.dataset.url, payload)).data.data;
            render();
            notify('success', 'Standar waktu disimpan.');
        } catch (error) {
            notify('error', Object.values(apiErrors(error)).flat()[0] ?? apiMessage(error));
            visible(reload, error.response?.status === 409);
        } finally {
            setBusy(false);
            save.textContent = 'Simpan';
        }
    });
    await load();
}
