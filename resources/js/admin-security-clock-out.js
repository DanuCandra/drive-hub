import { notify } from './admin-notifications';
import { createUuid } from './lib/uuid';
import { attendanceQueue, isAttendanceRetryable } from './lib/attendance-sync';
import { apiErrors, apiMessage, http } from './services/http';

const assignedTime = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

export async function initializeSecurityClockOut() {
    const root = document.getElementById('security-clock-out');
    const sync = attendanceQueue(root.dataset.actorId, 'security-clock-out');
    const syncPanel = root.querySelector('[data-sync-pending]');
    const syncLabel = syncPanel.querySelector('[data-sync-label]');
    const syncMessage = syncPanel.querySelector('[data-sync-message]');
    const retry = syncPanel.querySelector('[data-sync-retry]');
    const queue = root.querySelector('[data-queue]');
    const search = root.querySelector('input[type="search"]');
    const loadError = root.querySelector('[data-state="error"]');
    const card = document.getElementById('security-queue-card');
    const modalElement = document.getElementById('security-clock-out-modal');
    const modal = window.bootstrap.Modal.getOrCreateInstance(modalElement, {
        backdrop: 'static',
        keyboard: false,
    });
    const form = document.getElementById('security-clock-out-form');
    const location = form.elements.namedItem('location_id');
    const locationError = form.querySelector('.invalid-feedback');
    const submit = modalElement.querySelector('button[type="submit"]');
    const submitLabel = submit.querySelector('[data-submit-label]');
    const spinner = submit.querySelector('.spinner-border');
    let status;
    let loading = false;
    let saving = false;
    let selected;
    let trigger;
    let attempt = sync.read();
    let syncError = '';

    function visible(element, show) {
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }

    function state(name) {
        root.querySelectorAll('[data-state]').forEach((element) =>
            visible(element, element.dataset.state === name),
        );
    }

    function vehicleLabel(assignment) {
        return `${assignment.vehicle_model} · ${assignment.plate_number}`;
    }

    function render() {
        const query = search.value.trim().toLocaleLowerCase('id-ID');
        const results = status.assignments.filter((assignment) =>
            `${assignment.driver_name} ${vehicleLabel(assignment)}`
                .toLocaleLowerCase('id-ID')
                .includes(query),
        );
        const cards = results.map((assignment) => {
            const item = card.content.cloneNode(true);
            item.querySelector('[data-driver]').textContent = assignment.driver_name;
            item.querySelector('[data-vehicle]').textContent = vehicleLabel(assignment);
            const time = item.querySelector('time');
            time.dateTime = assignment.assigned_at;
            time.textContent = `${assignedTime.format(new Date(assignment.assigned_at)).replace('.', ':')} WIB`;
            const button = item.querySelector('[data-assignment]');
            button.dataset.assignment = assignment.id;
            button.setAttribute('aria-label', `Clock Out ${assignment.driver_name}`);
            button.disabled = !status.locations.length || Boolean(attempt) || saving;
            return item;
        });
        queue.replaceChildren(...cards);
        visible(root.querySelector('[data-location-empty]'), !status.locations.length);
        root.querySelector('[data-empty-text]').textContent = status.assignments.length
            ? 'Driver atau kendaraan tidak ditemukan.'
            : 'Belum ada Driver menunggu Clock Out.';
        state(results.length ? 'ready' : 'empty');
    }

    async function load(background = false) {
        if (loading || selected) return;
        loading = true;
        if (!background) {
            root.setAttribute('aria-busy', 'true');
            state('loading');
        }
        try {
            const { data } = await http.get(root.dataset.listUrl);
            if (selected) return;
            const redraw =
                !background ||
                !loadError.hidden ||
                JSON.stringify(status) !== JSON.stringify(data.data);
            status = data.data;
            if (redraw) render();
        } catch (error) {
            if (!background || !status) {
                root.querySelector('[data-load-error]').textContent = apiMessage(error);
                state('error');
            }
        } finally {
            loading = false;
            root.setAttribute('aria-busy', 'false');
        }
    }

    function setLocationError(message = '') {
        locationError.textContent = message;
        location.classList.toggle('is-invalid', Boolean(message));
        location.setAttribute('aria-invalid', String(Boolean(message)));
    }

    function updateControls() {
        form.setAttribute('aria-busy', String(saving));
        location.disabled = saving || Boolean(attempt);
        submit.disabled = saving || !location.value;
        modalElement
            .querySelectorAll('[data-bs-dismiss="modal"]')
            .forEach((button) => (button.disabled = saving));
        visible(spinner, saving);
        submitLabel.textContent = saving ? 'Mencatat…' : attempt ? 'Kirim ulang' : 'Clock Out';
        visible(syncPanel, Boolean(attempt));
        syncPanel.setAttribute('aria-busy', String(saving));
        syncLabel.textContent = saving ? 'Menyinkronkan…' : 'Menunggu sinkronisasi';
        syncMessage.textContent = syncError || 'Clock Out';
        retry.disabled = saving;
        queue.querySelectorAll('[data-assignment]').forEach((button) => {
            button.disabled = saving || Boolean(attempt) || !status?.locations.length;
        });
    }

    root.querySelectorAll('[data-refresh]').forEach((button) =>
        button.addEventListener('click', () => void load()),
    );
    search.addEventListener('input', () => {
        if (status && loadError.hidden && root.getAttribute('aria-busy') !== 'true') render();
    });
    queue.addEventListener('click', (event) => {
        const button = event.target.closest('[data-assignment]');
        attempt = sync.read();
        if (!button || button.disabled || selected || saving || attempt) return;
        const assignment = status.assignments.find(({ id }) => id === button.dataset.assignment);
        if (!assignment) return;

        selected = assignment;
        trigger = button;
        form.querySelector('[data-modal-driver]').textContent = assignment.driver_name;
        form.querySelector('[data-modal-vehicle]').textContent = vehicleLabel(assignment);
        location.replaceChildren(
            new Option('Pilih lokasi AST', ''),
            ...status.locations.map(({ name, id }) => new Option(name, id)),
        );
        setLocationError();
        updateControls();
        modal.show(button);
    });
    modalElement.addEventListener('shown.bs.modal', () => location.focus());
    modalElement.addEventListener('hidden.bs.modal', () => {
        selected = undefined;
        (trigger?.isConnected ? trigger : search).focus();
        trigger = undefined;
        void load(true);
    });
    location.addEventListener('change', () => {
        setLocationError();
        updateControls();
    });
    async function sendAttempt() {
        if (saving) return;
        attempt = sync.read();
        if (!attempt) {
            updateControls();
            return;
        }

        const sendingAttempt = attempt;
        saving = true;
        syncError = '';
        setLocationError();
        updateControls();
        let dismiss = false;
        try {
            if (!navigator.onLine) {
                dismiss = true;
                return;
            }
            await http.get('/auth/csrf-cookie');
            const { data } = await http.post(root.dataset.saveUrl, sendingAttempt, {
                headers: sync.headers,
            });
            sync.clear(sendingAttempt);
            if (status) {
                status.assignments = status.assignments.filter(
                    ({ id }) => id !== data.data.assignment_id,
                );
                render();
            }
            notify('success', `Clock Out tercatat di ${data.data.location_name}.`);
            dismiss = true;
        } catch (error) {
            const code = error.response?.status;
            const retryable = isAttendanceRetryable(code);
            if (!retryable) sync.clear(sendingAttempt);
            const invalidLocation = apiErrors(error).location_id?.[0];
            if (retryable) {
                syncError = apiMessage(error);
            } else if (invalidLocation && selected) {
                setLocationError(invalidLocation);
            } else {
                notify('error', invalidLocation ?? apiMessage(error));
            }
            dismiss = retryable || code === 409;
        } finally {
            saving = false;
            attempt = sync.read();
            updateControls();
            if (dismiss && selected) modal.hide();
            else if (!selected && !attempt) void load(true);
        }
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (saving || !selected || !location.value) return;
        sync.keep({
            assignment_id: selected.id,
            location_id: location.value,
            idempotency_key: createUuid(),
        });
        void sendAttempt();
    });
    retry.addEventListener('click', () => void sendAttempt());

    function refresh() {
        if (!document.hidden && navigator.onLine) void load(true);
    }

    window.setInterval(refresh, 20000);
    document.addEventListener('visibilitychange', refresh);
    window.addEventListener('online', () => {
        if (sync.read()) void sendAttempt();
        else refresh();
    });
    window.addEventListener('storage', (event) => {
        if ((event.key === sync.key || event.key === null) && !saving) {
            attempt = sync.read();
            if (attempt && selected) modal.hide();
            updateControls();
            refresh();
        }
    });
    updateControls();
    await load();
}
