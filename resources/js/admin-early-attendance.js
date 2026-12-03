import { http, apiErrors, apiMessage } from './services/http';
import { escapeTableText as escape } from './admin-datatables';

export function initializeEarlyAttendance(root, { reload, isBusy, onBusy }) {
    const card = document.getElementById('attendance-early-card');
    const content = document.getElementById('attendance-early-content');
    const actions = document.getElementById('attendance-early-actions');
    const modalRoot = document.getElementById('admin-early-review');
    const modal = modalRoot ? bootstrap.Modal.getOrCreateInstance(modalRoot) : null;
    const form = document.getElementById('early-review-form');
    const save = document.getElementById('early-review-save');
    const notes = document.getElementById('early-review-notes');
    const error = document.getElementById('early-review-error');
    const refresh = document.getElementById('early-review-reload');
    let data = null,
        decision = null,
        saving = false;
    function visible(element, show) {
        if (!element) return;
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }
    function time(value) {
        return value
            ? new Intl.DateTimeFormat('id-ID', {
                  timeZone: 'Asia/Jakarta',
                  dateStyle: 'medium',
                  timeStyle: 'medium',
              }).format(new Date(value)) + ' WIB'
            : '—';
    }
    actions?.querySelectorAll('[data-early-decision]').forEach((button) =>
        button.addEventListener('click', () => {
            if (
                saving ||
                isBusy() ||
                !data?.early_actions.can_review ||
                root.getAttribute('aria-busy') === 'true'
            )
                return;
            decision = {
                decision: button.dataset.earlyDecision,
                revision: data.early_actions.revision,
            };
            const approved = decision.decision === 'approved';
            document.getElementById('admin-early-review-title').textContent = approved
                ? 'Setujui absen lebih awal'
                : 'Tolak absen lebih awal';
            document.getElementById('early-review-description').textContent = approved
                ? `Waktu masuk diakui menjadi ${time(data.early_request.requested_start_at)}.`
                : 'Waktu absensi yang diakui tetap.';
            notes.value = '';
            save.textContent = approved ? 'Setujui' : 'Tolak';
            save.disabled = false;
            visible(error, false);
            visible(refresh, false);
            modal.show();
        }),
    );
    modalRoot?.addEventListener('hide.bs.modal', (event) => {
        if (saving) event.preventDefault();
    });
    refresh?.addEventListener('click', () => {
        modal.hide();
        reload();
    });
    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || isBusy() || !decision || !form.reportValidity()) return;
        saving = true;
        onBusy(true);
        save.disabled = true;
        save.textContent = 'Menyimpan…';
        notes.disabled = true;
        visible(error, false);
        try {
            await http.get('/auth/csrf-cookie');
            await http.post(root.dataset.earlyUrl, {
                ...decision,
                notes: notes.value.trim() || null,
            });
            saving = false;
            modal.hide();
            await reload();
            const success = document.getElementById('attendance-review-success');
            success.textContent =
                decision.decision === 'approved'
                    ? 'Absen lebih awal disetujui.'
                    : 'Absen lebih awal ditolak.';
            visible(success, true);
        } catch (failure) {
            error.textContent = Object.values(apiErrors(failure)).flat()[0] ?? apiMessage(failure);
            visible(error, true);
            const stale = failure.response?.status === 409;
            visible(refresh, stale);
            save.disabled = stale;
        } finally {
            saving = false;
            onBusy(false);
            notes.disabled = false;
            save.textContent = decision.decision === 'approved' ? 'Setujui' : 'Tolak';
            if (refresh.hidden) save.disabled = false;
        }
    });
    return {
        isSaving: () => saving,
        render(next) {
            data = next;
            const early = next.early_request;
            visible(card, !!early);
            if (!early) return;
            const [tone, label] = {
                pending: ['warning', 'Menunggu verifikasi'],
                approved: ['success', 'Disetujui'],
                rejected: ['danger', 'Ditolak'],
                cancelled: ['secondary', 'Dibatalkan'],
            }[early.status] ?? ['secondary', early.status];
            document.getElementById('attendance-early-status').innerHTML =
                `<span class="badge bg-label-${tone}">${escape(label)}</span>`;
            content.innerHTML =
                `<dl class="row mb-0"><dt class="col-sm-4 fw-normal text-body-secondary mb-3">Waktu diajukan</dt><dd class="col-sm-8 mb-3">${escape(time(early.requested_start_at))}</dd><dt class="col-sm-4 fw-normal text-body-secondary mb-3">Masuk diakui</dt><dd class="col-sm-8 mb-3">${escape(time(next.times.recognized.start_at))}</dd></dl>` +
                (early.driver_note
                    ? `<p class="mb-3 text-break"><span class="text-body-secondary">Catatan Driver:</span> ${escape(early.driver_note)}</p>`
                    : '') +
                (early.reviewed_at
                    ? `<p class="small text-body-secondary mb-2">${escape(early.reviewed_by || 'Akun tidak tersedia')} · ${escape(time(early.reviewed_at))}</p>`
                    : '') +
                (early.review_notes
                    ? `<p class="mb-0 text-break">${escape(early.review_notes)}</p>`
                    : '');
            visible(actions, next.early_actions.can_review);
        },
    };
}
