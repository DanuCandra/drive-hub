import { http, apiErrors, apiMessage } from './services/http';
import { notify } from './admin-notifications';
import {
    correctionLocalTime,
    correctionUtcTime,
    correctionDuration,
} from './lib/attendance-correction';

export function initializeAttendanceCorrection(root, { reload, isBusy, onBusy }) {
    const modalRoot = document.getElementById('admin-attendance-correction');
    const trigger = document.getElementById('attendance-correct');
    const footer = root.querySelector('[data-attendance-correct-footer]');
    if (!modalRoot) return { render() {}, isSaving: () => false };
    const modal = bootstrap.Modal.getOrCreateInstance(modalRoot);
    const form = document.getElementById('attendance-correction-form');
    const start = document.getElementById('attendance-correction-start');
    const end = document.getElementById('attendance-correction-end');
    const reason = document.getElementById('attendance-correction-reason');
    const save = document.getElementById('attendance-correction-save');
    const refresh = document.getElementById('attendance-correction-reload');
    const duration = document.getElementById('attendance-correction-duration');
    let data = null,
        original = null,
        revision = null,
        saving = false;
    function visible(element, show) {
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }
    function values() {
        return {
            start_at: correctionUtcTime(start.value, original?.start_at),
            end_at: correctionUtcTime(end.value, original?.end_at),
        };
    }
    function preview() {
        const value = values();
        const minutes = correctionDuration(value.start_at, value.end_at);
        duration.textContent =
            minutes === null ? '—' : `${Math.floor(minutes / 60)} jam ${minutes % 60} menit`;
        end.min = start.value;
    }
    trigger.addEventListener('click', () => {
        if (
            !data?.correction_actions.can_edit ||
            saving ||
            isBusy() ||
            root.getAttribute('aria-busy') === 'true'
        )
            return;
        const times = data.times.recognized;
        original = {
            start_at: times.start_at,
            end_at: times.end_at,
        };
        revision = data.correction_actions.revision;
        start.value = correctionLocalTime(original.start_at);
        end.value = correctionLocalTime(original.end_at);
        end.required = Boolean(original.end_at);
        visible(document.getElementById('attendance-correction-end-hint'), !original.end_at);
        reason.value = '';
        save.disabled = false;
        visible(refresh, false);
        preview();
        modal.show();
    });
    [start, end].forEach((field) => field.addEventListener('input', preview));
    modalRoot.addEventListener('hide.bs.modal', (event) => {
        if (saving) event.preventDefault();
    });
    refresh.addEventListener('click', () => {
        modal.hide();
        reload();
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || isBusy() || !revision || !form.reportValidity()) return;
        const input = values();
        if (!input.start_at || (end.value && !input.end_at)) return;
        saving = true;
        onBusy(true);
        save.disabled = true;
        save.textContent = 'Menyimpan…';
        [start, end, reason].forEach((field) => (field.disabled = true));
        try {
            await http.get('/auth/csrf-cookie');
            const response = await http.post(root.dataset.correctionUrl, {
                ...input,
                revision,
                reason: reason.value.trim(),
            });
            saving = false;
            modal.hide();
            await reload();
            notify(
                'success',
                response.data.data.changed
                    ? 'Koreksi absensi tersimpan.'
                    : 'Tidak ada perubahan waktu.',
            );
        } catch (failure) {
            notify('error', Object.values(apiErrors(failure)).flat()[0] ?? apiMessage(failure));
            const stale = failure.response?.status === 409;
            visible(refresh, stale);
            save.disabled = stale;
        } finally {
            saving = false;
            onBusy(false);
            save.textContent = 'Simpan koreksi';
            [start, end, reason].forEach((field) => (field.disabled = false));
            if (refresh.hidden) save.disabled = false;
        }
    });
    return {
        render(next) {
            data = next;
            const canEdit = Boolean(next.correction_actions?.can_edit);
            visible(trigger, canEdit);
            if (footer) visible(footer, canEdit);
        },
        isSaving: () => saving,
    };
}
