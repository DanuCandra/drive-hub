import { http, apiErrors, apiMessage } from './services/http';

export function initializeAccount() {
    const form = document.getElementById('admin-password-form');
    const success = document.getElementById('admin-password-success');
    const failure = document.getElementById('admin-password-error');
    let busy = false;
    function visible(element, show) {
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }
    form.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const label = button.getAttribute('aria-label');
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.passwordToggle);
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(show));
            button.setAttribute(
                'aria-label',
                show ? label.replace('Tampilkan', 'Sembunyikan') : label,
            );
            button.querySelector('i').classList.toggle('tabler-eye-off', !show);
            button.querySelector('i').classList.toggle('tabler-eye', show);
        });
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        visible(success, false);
        visible(failure, false);
        form.querySelectorAll('[data-field-error]').forEach((element) => {
            visible(element, false);
            form.elements.namedItem(element.dataset.fieldError).classList.remove('is-invalid');
            form.elements.namedItem(element.dataset.fieldError).removeAttribute('aria-invalid');
        });
        const values = Object.fromEntries(new FormData(form));
        const missing = Object.keys(values).filter((key) => !values[key]);
        function fieldErrors(errors) {
            let first;
            for (const [key, messages] of Object.entries(errors)) {
                const element = form.querySelector('[data-field-error="' + key + '"]');
                const input = form.elements.namedItem(key);
                if (!element || !input) continue;
                element.textContent = messages[0];
                visible(element, true);
                input.classList.add('is-invalid');
                input.setAttribute('aria-invalid', 'true');
                first ??= input;
            }
            return first;
        }
        if (missing.length) {
            fieldErrors(
                Object.fromEntries(missing.map((key) => [key, ['Isi kata sandi.']])),
            )?.focus();
            return;
        }
        busy = true;
        form.setAttribute('aria-busy', 'true');
        const controls = form.querySelectorAll('input, button');
        controls.forEach((control) => (control.disabled = true));
        visible(form.querySelector('.spinner-border'), true);
        form.querySelector('[data-submit-label]').textContent = 'Menyimpan…';
        let invalid;
        try {
            await http.get('/auth/csrf-cookie');
            await http.patch(form.dataset.url, values);
            form.reset();
            form.querySelectorAll('[data-password-toggle][aria-pressed="true"]').forEach(
                (button) => {
                    document.getElementById(button.dataset.passwordToggle).type = 'password';
                    button.setAttribute('aria-pressed', 'false');
                    button.setAttribute(
                        'aria-label',
                        button.getAttribute('aria-label').replace('Sembunyikan', 'Tampilkan'),
                    );
                    button.querySelector('i').classList.replace('tabler-eye', 'tabler-eye-off');
                },
            );
            visible(success, true);
        } catch (error) {
            const errors = apiErrors(error);
            invalid = fieldErrors(errors);
            if (!Object.keys(errors).length) {
                failure.textContent = apiMessage(error);
                visible(failure, true);
            }
        } finally {
            busy = false;
            form.setAttribute('aria-busy', 'false');
            controls.forEach((control) => (control.disabled = false));
            visible(form.querySelector('.spinner-border'), false);
            form.querySelector('[data-submit-label]').textContent = 'Simpan kata sandi';
            invalid?.focus();
        }
    });
}
