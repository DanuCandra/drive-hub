import { http, apiErrors, apiMessage } from './services/http';
import { comparisonBadge, comparisonLabel, signedMinutes } from './admin-return-comparison';
import { escapeTableText as escape } from './admin-datatables';
import { initializeAttendanceCorrection } from './admin-attendance-correction';

export async function initializeAttendanceDetail() {
    const root = document.getElementById('admin-attendance-detail');
    const refresh = document.getElementById('attendance-detail-refresh');
    let request = null,
        currentData = null,
        saving = false,
        decision = null;
    const reviewRoot = document.getElementById('admin-attendance-review');
    const reviewForm = document.getElementById('attendance-review-form');
    const reviewSave = document.getElementById('attendance-review-save');
    const reviewNotes = document.getElementById('attendance-review-notes');
    const reviewError = document.getElementById('attendance-review-error');
    const reviewReload = document.getElementById('attendance-review-reload');
    const reviewModal = reviewRoot ? bootstrap.Modal.getOrCreateInstance(reviewRoot) : null;
    const correction = initializeAttendanceCorrection(root, {
        reload: load,
        isBusy: () => saving,
        onBusy: (busy) => {
            refresh.disabled = busy;
        },
    });
    function visible(element, show) {
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }
    const empty = (message) => `<p class="text-body-secondary mb-0">${escape(message)}</p>`;
    const phase = (value) => (value === 'return' ? 'Pulang' : 'Berangkat');
    function dateTime(value) {
        if (!value) return '—';
        return (
            new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hourCycle: 'h23',
            }).format(new Date(value)) + ' WIB'
        );
    }
    function duration(minutes) {
        return minutes === null ? '—' : `${Math.floor(minutes / 60)} jam ${minutes % 60} menit`;
    }
    const multiline = (value) => escape(value).replace(/\r?\n/g, '<br>');
    function timeCell(value) {
        if (!value) return '<span class="text-body-secondary">—</span>';
        const date = new Date(value);
        const time = new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hourCycle: 'h23',
        })
            .format(date)
            .replaceAll('.', ':');
        const day = new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            dateStyle: 'medium',
        }).format(date);
        return `<span class="text-heading fw-medium">${escape(time)}</span><small class="text-body-secondary d-block">${escape(day)}</small>`;
    }
    function summaryTimes(times) {
        return [
            ['Masuk', 'start_at'],
            ['Pulang', 'end_at'],
            ['Waktu Kerja', 'duration_minutes'],
        ]
            .map(
                ([label, key]) =>
                    `<tr><th scope="row">${label}</th>${['actual', 'calculated', 'recognized'].map((column) => `<td>${key === 'duration_minutes' ? escape(duration(times[column][key])) : timeCell(times[column][key])}</td>`).join('')}</tr>`,
            )
            .join('');
    }
    function gps(event) {
        const point = event.gps;
        if (!point) return empty('GPS belum tercatat.');
        const latitude = Number(point.latitude),
            longitude = Number(point.longitude);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude))
            return empty('GPS belum tercatat.');
        const coordinates = `${latitude.toFixed(7)}, ${longitude.toFixed(7)}`;
        const href = 'https://www.google.com/maps?q=' + encodeURIComponent(coordinates);
        const locationStatus =
            event.location_status === 'outside'
                ? '<span class="badge bg-label-warning ms-2">Di luar radius</span>'
                : event.location_status === 'uncertain'
                  ? '<span class="badge bg-label-warning ms-2">GPS belum akurat</span>'
                  : '';
        return `<p class="mb-2"><a href="${href}" target="_blank" rel="noopener noreferrer" class="d-inline-flex align-items-center"><i class="icon-base ti tabler-map-pin icon-18px me-1" aria-hidden="true"></i>${escape(event.location_name || 'Lihat lokasi')}</a>${locationStatus}</p>
            <p class="text-body-secondary small mb-1 text-break">${escape(coordinates)}${point.accuracy_meters === null ? '' : ` · Akurasi ±${escape(point.accuracy_meters)} m`}</p>
            <p class="text-body-secondary small mb-1">GPS ${escape(dateTime(point.captured_at))}</p>`;
    }
    function timeline(events) {
        const labels = {
            clock_in: 'Absen Masuk',
            drive_in: 'Drive In',
            user_boarded: 'User naik',
            user_dropped_off: 'User turun',
            clock_out: 'Absen Pulang',
        };
        return events
            .map((event) => {
                const label =
                    event.type === 'drive_in'
                        ? `Drive In ${phase(event.phase)}`
                        : labels[event.type];
                const color =
                    event.type === 'clock_in' || event.type === 'clock_out'
                        ? 'primary'
                        : event.type === 'drive_in'
                          ? 'info'
                          : 'success';
                return `<li class="timeline-item timeline-item-transparent"><span class="timeline-point timeline-point-${color}"></span><div class="timeline-event">
                <div class="timeline-header mb-3"><h6 class="mb-0">${escape(label)}</h6><small class="text-body-secondary">${escape(dateTime(event.recorded_at))}</small></div>
                <p class="mb-2">${escape(event.actor.name || 'Akun tidak tersedia')}${event.recorded_offline ? '<span class="badge bg-label-info ms-2">Tersinkron</span>' : ''}</p>
                ${gps(event)}<p class="text-body-secondary small mb-0">Diterima ${escape(dateTime(event.received_at))}</p>
            </div></li>`;
            })
            .join('');
    }
    function services(rows) {
        if (!rows.length) return empty('Belum ada pengantaran.');
        return rows
            .map((service, index) => {
                const confirmedAt =
                    service.phase === 'return' ? service.dropped_off_at : service.boarded_at;
                return `<section class="${index ? 'pt-5 mt-5 border-top' : ''}"><div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><h6 class="mb-0">${phase(service.phase)}</h6><span class="badge bg-label-${confirmedAt ? 'success' : 'warning'}">${confirmedAt ? 'Selesai' : service.phase === 'return' ? 'Menunggu User turun' : 'Menunggu User naik'}</span></div>
                <p class="mb-1 fw-medium text-heading">${escape(service.user.name)}</p><p class="small text-body-secondary mb-3">${escape(service.user.nik)}</p>
                <p class="mb-1"><i class="icon-base ti tabler-car icon-18px me-2" aria-hidden="true"></i>${escape(service.vehicle.plate_number)}</p>
                <p class="small text-body-secondary mb-3">${escape(service.vehicle.brand)} ${escape(service.vehicle.model)} · ${escape(service.mess_name || service.origin_type)}</p>
                <dl class="row mb-0"><dt class="col-4 fw-normal text-body-secondary mb-2">Drive In</dt><dd class="col-8 mb-2">${escape(dateTime(service.drive_in_at))}</dd>
                <dt class="col-4 fw-normal text-body-secondary mb-0">User ${service.phase === 'return' ? 'turun' : 'naik'}</dt><dd class="col-8 mb-0">${confirmedAt ? escape(dateTime(confirmedAt)) : 'Belum tercatat'}</dd></dl>
            </section>`;
            })
            .join('');
    }
    function notes(rows) {
        if (!rows.length) return empty('Tidak ada catatan.');
        return rows
            .map(
                (note, index) =>
                    `<div class="${index ? 'border-top mt-4 pt-4' : ''}"><div class="d-flex flex-wrap justify-content-between gap-2 mb-2"><span class="badge bg-label-secondary">${phase(note.phase)}</span><small class="text-body-secondary">${escape(dateTime(note.created_at))}</small></div><p class="mb-2 text-break">${multiline(note.body)}</p><small class="text-body-secondary">${escape(note.author || 'Akun tidak tersedia')}</small></div>`,
            )
            .join('');
    }
    function revisions(rows) {
        if (!rows.length) return empty('Belum ada koreksi.');
        return rows
            .map(
                (
                    revision,
                    index,
                ) => `<section class="${index ? 'border-top mt-5 pt-5' : ''}"><div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><h6 class="mb-0">${escape(revision.author || 'Akun tidak tersedia')}</h6><small class="text-body-secondary">${escape(dateTime(revision.revised_at))}</small></div>
            <div class="table-responsive"><table class="table table-sm"><thead><tr><th></th><th>Sebelum</th><th>Sesudah</th></tr></thead><tbody>${[
                ['Masuk', 'start_at'],
                ['Pulang', 'end_at'],
                ['Waktu Kerja', 'duration_minutes'],
            ]
                .map(
                    ([label, key]) =>
                        `<tr><th scope="row">${label}</th>${['before', 'after'].map((column) => `<td>${key === 'duration_minutes' ? escape(duration(revision[column][key])) : timeCell(revision[column][key])}</td>`).join('')}</tr>`,
                )
                .join(
                    '',
                )}</tbody></table></div>${revision.notes ? `<p class="text-break mb-0">${multiline(revision.notes)}</p>` : ''}</section>`,
            )
            .join('');
    }
    function renderComparison(comparison) {
        document.getElementById('attendance-comparison-status').innerHTML =
            comparisonBadge(comparison);
        const [label] = comparisonLabel(comparison);
        const route = [comparison.user_name, comparison.destination_name]
            .filter(Boolean)
            .map(escape)
            .join(' → ');
        const minutes = (value) => (value == null ? '—' : escape(value + ' menit'));
        const tolerance =
            comparison.tolerance_minutes === null
                ? 'Belum diatur'
                : comparison.tolerance_minutes + ' menit';
        document.getElementById('attendance-return-comparison').innerHTML =
            `${route ? `<p class="fw-medium text-heading mb-4">${route}</p>` : ''}<div class="row g-4 mb-4"><div class="col-md-6"><small class="text-body-secondary d-block">User turun</small>${escape(dateTime(comparison.dropoff_at))}</div><div class="col-md-6"><small class="text-body-secondary d-block">Absen Pulang</small>${escape(dateTime(comparison.clock_out_at))}</div></div>
            <div class="row g-4"><div class="col-sm-4"><small class="text-body-secondary d-block">Standar</small><span class="fw-medium">${minutes(comparison.standard_minutes)}</span></div><div class="col-sm-4"><small class="text-body-secondary d-block">Aktual</small><span class="fw-medium">${minutes(comparison.actual_minutes)}</span></div><div class="col-sm-4"><small class="text-body-secondary d-block">Selisih</small><span class="fw-medium">${escape(signedMinutes(comparison.deviation_minutes))}</span></div></div>
            <p class="text-body-secondary small mt-4 mb-0">${comparison.status === 'unavailable' || comparison.status === 'pending' || comparison.status === 'cancelled' ? escape(label) : comparison.deviation_minutes <= 0 ? 'Tidak melebihi standar.' : 'Batas lebih lambat: ' + escape(tolerance) + '.'}</p>`;
    }
    function render(data) {
        currentData = data;
        correction.render(data);
        renderComparison(data.return_comparison);
        const accept = document.getElementById('attendance-accept');
        const reopen = document.getElementById('attendance-reopen');
        if (accept) visible(accept, data.review_actions.can_accept);
        if (reopen) visible(reopen, data.review_actions.can_reopen);
        if (accept)
            visible(
                document.getElementById('attendance-review-actions'),
                data.review_actions.can_accept || data.review_actions.can_reopen,
            );
        document.getElementById('attendance-detail-reviews').innerHTML = data.reviews.length
            ? data.reviews
                  .map(
                      (review, index) =>
                          `<div class="${index ? 'border-top mt-4 pt-4' : ''}"><div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2"><span class="badge bg-label-${review.action === 'accepted_as_reasonable' ? 'success' : 'warning'}">${review.action === 'accepted_as_reasonable' ? 'Wajar' : 'Dibuka kembali'}</span><small class="text-body-secondary">${escape(dateTime(review.reviewed_at))}</small></div><span class="fw-medium">${escape(review.author || 'Akun tidak tersedia')}</span>${review.notes ? `<p class="text-break mb-0 mt-2">${multiline(review.notes)}</p>` : ''}</div>`,
                  )
                  .join('')
            : empty('Belum ada pemeriksaan.');
        document.getElementById('attendance-detail-driver').textContent = data.driver.name;
        document.getElementById('attendance-detail-date').textContent =
            data.driver.nik +
            ' · ' +
            new Intl.DateTimeFormat('id-ID', {
                dateStyle: 'long',
                timeZone: 'Asia/Jakarta',
            }).format(new Date(data.service_date + 'T00:00:00+07:00'));
        document.getElementById('attendance-detail-duration').textContent =
            data.times.recognized.duration_minutes === null
                ? data.status === 'open'
                    ? 'Belum selesai'
                    : 'Belum tersedia'
                : duration(data.times.recognized.duration_minutes);
        const [tone, label] = {
            open: ['warning', 'Berjalan'],
            completed: ['success', 'Selesai'],
            cancelled: ['secondary', 'Dibatalkan'],
        }[data.status] ?? ['secondary', data.status];
        document.getElementById('attendance-detail-status').innerHTML =
            `<span class="badge bg-label-${tone}">${escape(label)}</span>`;
        document.getElementById('attendance-detail-times').innerHTML = summaryTimes(data.times);
        document.getElementById('attendance-detail-timeline').innerHTML = timeline(data.timeline);
        visible(document.getElementById('attendance-timeline-empty'), !data.timeline.length);
        document.getElementById('attendance-detail-services').innerHTML = services(data.services);
        document.getElementById('attendance-detail-notes').innerHTML = notes(data.notes);
        document.getElementById('attendance-detail-revisions').innerHTML = revisions(
            data.revisions,
        );
    }
    async function load() {
        if (saving || correction.isSaving()) return;
        request?.abort();
        const current = new AbortController();
        request = current;
        refresh.disabled = true;
        root.setAttribute('aria-busy', 'true');
        root.querySelectorAll('[data-detail-state]').forEach((element) =>
            visible(element, element.dataset.detailState === 'loading'),
        );
        try {
            const { data } = await http.get(root.dataset.url, { signal: current.signal });
            if (current.signal.aborted) return;
            render(data.data);
            root.querySelectorAll('[data-detail-state]').forEach((element) =>
                visible(element, element.dataset.detailState === 'ready'),
            );
        } catch (error) {
            if (current.signal.aborted) return;
            document.getElementById('attendance-detail-error').textContent = apiMessage(error);
            root.querySelectorAll('[data-detail-state]').forEach((element) =>
                visible(element, element.dataset.detailState === 'error'),
            );
        } finally {
            if (request === current) {
                refresh.disabled = false;
                root.setAttribute('aria-busy', 'false');
            }
        }
    }
    function openReview(action) {
        if (
            saving ||
            correction.isSaving() ||
            !currentData ||
            root.getAttribute('aria-busy') === 'true'
        )
            return;
        if (
            !(action === 'accepted_as_reasonable'
                ? currentData.review_actions.can_accept
                : currentData.review_actions.can_reopen)
        )
            return;
        decision = { action, revision: currentData.review_actions.revision };
        const title = action === 'accepted_as_reasonable' ? 'Tandai wajar' : 'Buka pemeriksaan';
        document.getElementById('admin-attendance-review-title').textContent = title;
        document.getElementById('attendance-review-description').textContent =
            action === 'accepted_as_reasonable'
                ? 'Jam absensi tetap.'
                : 'Keputusan sebelumnya tetap tersimpan.';
        reviewSave.textContent = title;
        reviewSave.disabled = false;
        reviewNotes.value = '';
        visible(reviewError, false);
        visible(reviewReload, false);
        reviewModal.show();
    }
    document
        .getElementById('attendance-accept')
        ?.addEventListener('click', () => openReview('accepted_as_reasonable'));
    document
        .getElementById('attendance-reopen')
        ?.addEventListener('click', () => openReview('reopened'));
    reviewRoot?.addEventListener('hide.bs.modal', (event) => {
        if (saving) event.preventDefault();
    });
    reviewReload?.addEventListener('click', () => {
        reviewModal.hide();
        load();
    });
    reviewForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || !decision || !reviewForm.reportValidity()) return;
        saving = true;
        reviewSave.disabled = true;
        reviewSave.textContent = 'Menyimpan…';
        reviewNotes.disabled = true;
        refresh.disabled = true;
        visible(reviewError, false);
        try {
            await http.get('/auth/csrf-cookie');
            await http.post(root.dataset.reviewUrl, {
                ...decision,
                notes: reviewNotes.value.trim() || null,
            });
            const accepted = decision.action === 'accepted_as_reasonable';
            saving = false;
            reviewModal.hide();
            await load();
            const success = document.getElementById('attendance-review-success');
            success.textContent = accepted
                ? 'Ditandai wajar. Jam absensi tetap.'
                : 'Pemeriksaan dibuka kembali.';
            visible(success, true);
        } catch (error) {
            reviewError.textContent =
                Object.values(apiErrors(error)).flat()[0] ?? apiMessage(error);
            visible(reviewError, true);
            const stale = error.response?.status === 409;
            visible(reviewReload, stale);
            reviewSave.disabled = stale;
        } finally {
            saving = false;
            reviewSave.textContent =
                decision.action === 'accepted_as_reasonable' ? 'Tandai wajar' : 'Buka pemeriksaan';
            reviewNotes.disabled = false;
            if (reviewReload.hidden) reviewSave.disabled = false;
            refresh.disabled = false;
        }
    });
    refresh.addEventListener('click', load);
    document.getElementById('attendance-detail-retry').addEventListener('click', load);
    window.addEventListener('drivehub:return-policy-updated', load);
    await load();
}
