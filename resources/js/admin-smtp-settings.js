import { apiErrors, apiMessage, http } from './services/http';
import { notify } from './admin-notifications';

function visible(element, show) {
    element.hidden = !show;
    element.classList.toggle('d-none', !show);
}

export async function initializeSmtpSettings() {
    const root = document.getElementById('admin-smtp-settings');
    const form = root.querySelector('[data-smtp-form]');
    const fields = form.querySelector('[data-smtp-fields]');
    const loading = root.querySelector('[data-smtp-loading]');
    const loadError = root.querySelector('[data-smtp-load-error]');
    const empty = root.querySelector('[data-smtp-empty]');
    const reload = form.querySelector('[data-smtp-reload]');
    const test = form.querySelector('[data-smtp-test]');
    const save = form.querySelector('[data-smtp-save]');
    const credentials = form.querySelector('[data-smtp-credentials]');
    const passwordToggle = form.querySelector('[data-smtp-password-toggle]');
    const input = (name) => form.elements.namedItem(name);
    const connectionKeys = ['host', 'port', 'encryption', 'username'];
    const standardPorts = { starttls: '587', tls: '465', none: '25' };
    let settings;
    let encryption;
    let busy = false;

    function resetPasswordVisibility() {
        input('password').type = 'password';
        if (!passwordToggle) return;
        passwordToggle.setAttribute('aria-pressed', 'false');
        passwordToggle.setAttribute('aria-label', 'Tampilkan kata sandi SMTP');
        const icon = passwordToggle.querySelector('i');
        icon.classList.add('tabler-eye-off');
        icon.classList.remove('tabler-eye');
    }

    function clearMessages() {
        visible(reload, false);
        form.querySelectorAll('.is-invalid').forEach((field) => {
            field.classList.remove('is-invalid');
            field.removeAttribute('aria-invalid');
        });
        form.querySelectorAll('[data-smtp-field-error]').forEach((error) => {
            error.textContent = '';
            error.classList.remove('d-block');
        });
    }

    function updateCredentials() {
        const useTls = input('encryption').value !== 'none';
        visible(credentials, useTls);
        input('username').disabled = !useTls;
        input('password').disabled = !useTls;
        if (passwordToggle) passwordToggle.disabled = !useTls;
        const savedForServer =
            settings.has_password &&
            connectionKeys.every((key) => {
                const stored = String(settings[key] ?? '');
                const current = input(key).value.trim();
                return key === 'host'
                    ? stored.toLowerCase() === current.toLowerCase()
                    : stored === current;
            });
        form.querySelector('[data-smtp-password-hint]').textContent = savedForServer
            ? 'Kosongkan untuk memakai kata sandi tersimpan.'
            : 'Isi jika server memerlukan autentikasi.';
    }

    function render(data) {
        settings = data;
        for (const name of [...connectionKeys, 'from_name', 'from_address'])
            input(name).value = data[name] ?? '';
        input('password').value = '';
        resetPasswordVisibility();
        encryption = data.encryption;
        updateCredentials();
        visible(empty, !data.host);
    }

    async function load() {
        if (busy) return;
        busy = true;
        clearMessages();
        visible(loading, true);
        visible(form, false);
        visible(loadError, false);
        root.setAttribute('aria-busy', 'true');
        try {
            const { data } = await http.get(root.dataset.url);
            render(data.data);
            visible(form, true);
        } catch (error) {
            loadError.querySelector('[data-smtp-load-message]').textContent = apiMessage(error);
            visible(loadError, true);
        } finally {
            busy = false;
            root.setAttribute('aria-busy', 'false');
            visible(loading, false);
        }
    }

    async function submit(testing) {
        if (busy) return;
        clearMessages();
        const values = { ...Object.fromEntries(new FormData(form)), revision: settings.revision };
        const label = (testing ? test : save).querySelector('span');
        busy = true;
        fields.disabled = true;
        label.textContent = testing ? 'Menguji…' : 'Menyimpan…';
        fields.setAttribute('aria-busy', 'true');
        let invalid;
        try {
            await http.get('/auth/csrf-cookie');
            if (testing) {
                const { data } = await http.post(root.dataset.testUrl, values, { timeout: 45000 });
                notify('success', data.data.message);
            } else {
                const { data } = await http.put(root.dataset.url, values);
                render(data.data);
                notify('success', 'Pengaturan SMTP tersimpan.');
            }
        } catch (error) {
            for (const [name, messages] of Object.entries(apiErrors(error))) {
                const feedback = form.querySelector(`[data-smtp-field-error="${name}"]`);
                if (!feedback || !input(name)) continue;
                feedback.textContent = messages[0];
                feedback.classList.add('d-block');
                input(name).classList.add('is-invalid');
                input(name).setAttribute('aria-invalid', 'true');
                invalid ??= input(name);
            }
            if (!invalid) {
                notify('error', apiMessage(error));
                visible(reload, error.response?.status === 409);
            }
        } finally {
            busy = false;
            fields.disabled = false;
            fields.setAttribute('aria-busy', 'false');
            label.textContent = testing ? 'Tes koneksi' : 'Simpan';
            invalid?.focus();
        }
    }

    form.addEventListener('input', (event) => {
        clearMessages();
        if (event.target === input('encryption')) {
            const next = input('encryption').value;
            if (input('port').value === standardPorts[encryption])
                input('port').value = standardPorts[next];
            encryption = next;
        }
        updateCredentials();
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        void submit(false);
    });
    passwordToggle?.addEventListener('click', () => {
        const field = input('password');
        const show = field.type === 'password';
        field.type = show ? 'text' : 'password';
        passwordToggle.setAttribute('aria-pressed', String(show));
        passwordToggle.setAttribute(
            'aria-label',
            show ? 'Sembunyikan kata sandi SMTP' : 'Tampilkan kata sandi SMTP',
        );
        const icon = passwordToggle.querySelector('i');
        icon.classList.toggle('tabler-eye-off', !show);
        icon.classList.toggle('tabler-eye', show);
    });
    test.addEventListener('click', () => void submit(true));
    root.querySelector('[data-smtp-retry]').addEventListener('click', () => void load());
    reload.addEventListener('click', () => void load());
    await load();
}
