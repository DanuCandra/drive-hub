import axios from 'axios';
import { http, apiErrors, apiMessage } from './services/http';

export function initializeReturnPolicy() {
    const root = document.getElementById('admin-return-policy');
    const form = document.getElementById('return-policy-form');
    const save = document.getElementById('return-policy-save');
    const late = document.getElementById('return-policy-late');
    const modal = bootstrap.Modal.getOrCreateInstance(root);
    let data = null,
        busy = false,
        loading = false;
    function visible(element, show) {
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }
    function message(id, text) {
        const element = document.getElementById(id);
        element.textContent = text;
        visible(element, !!text);
    }
    function state(value) {
        root.querySelectorAll('[data-policy-state]').forEach((element) =>
            visible(element, element.dataset.policyState === value),
        );
    }
    function controls() {
        late.disabled = busy || !data?.can_edit;
        save.disabled = busy || loading;
        visible(save, !!data?.can_edit && !loading);
        save.textContent = busy ? 'Menyimpan…' : 'Simpan';
    }
    async function load() {
        if (busy || loading) return;
        loading = true;
        state('loading');
        controls();
        message('return-policy-save-error', '');
        visible(document.getElementById('return-policy-reload'), false);
        try {
            const response = await http.get(root.dataset.url);
            data = response.data.data;
            late.value = data.return_late_tolerance_minutes ?? '';
            state('ready');
        } catch (error) {
            data = null;
            message('return-policy-load-error', apiMessage(error));
            state('error');
        } finally {
            loading = false;
            controls();
        }
    }
    root.addEventListener('show.bs.modal', load);
    root.addEventListener('hide.bs.modal', (event) => {
        if (busy) event.preventDefault();
    });
    document.getElementById('return-policy-retry').addEventListener('click', load);
    document.getElementById('return-policy-reload').addEventListener('click', load);
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || loading || !data?.can_edit || !form.reportValidity()) return;
        busy = true;
        controls();
        message('return-policy-save-error', '');
        try {
            await http.get('/auth/csrf-cookie');
            const response = await http.put(root.dataset.url, {
                return_late_tolerance_minutes: late.value === '' ? null : Number(late.value),
                revision: data.revision,
            });
            data = response.data.data;
            busy = false;
            controls();
            modal.hide();
            window.dispatchEvent(new CustomEvent('drivehub:return-policy-updated'));
        } catch (error) {
            message(
                'return-policy-save-error',
                Object.values(apiErrors(error)).flat()[0] ?? apiMessage(error),
            );
            visible(
                document.getElementById('return-policy-reload'),
                axios.isAxiosError(error) && error.response?.status === 409,
            );
        } finally {
            busy = false;
            controls();
        }
    });
}
