import { http, apiErrors, apiMessage } from './services/http';
import { comparisonBadge, comparisonSummary } from './admin-return-comparison';
import { escapeTableText as escape } from './admin-datatables';
import { initializeAttendanceCorrection } from './admin-attendance-correction';
import { initializeEarlyAttendance } from './admin-early-attendance';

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
        isBusy: () => saving || early.isSaving(),
        onBusy: (busy) => {
            refresh.disabled = busy;
        },
    });
    function visible(element, show) {
        element.hidden = !show;
        element.classList.toggle('d-none', !show);
    }
    const early = initializeEarlyAttendance(root, {
        reload: load,
        isBusy: () => saving || correction.isSaving(),
        onBusy: (busy) => {
            refresh.disabled = busy;
        },
    });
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
    function timeCell(value, serviceDate) {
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
        const localDate = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' }).format(
            date,
        );
        const day =
            localDate === serviceDate
                ? ''
                : new Intl.DateTimeFormat('id-ID', {
                      timeZone: 'Asia/Jakarta',
                      dateStyle: 'medium',
                  }).format(date);
        return `<span class="text-nowrap fw-medium">${escape(time)}</span>${day ? `<small class="text-body-secondary d-block">${escape(day)}</small>` : ''}`;
    }
    function locationLabel(event) {
        return (
            {
                outside: 'Di luar radius',
                uncertain: 'GPS belum akurat',
            }[event?.location_status] ?? event?.location_name
        );
    }
    function summaryTimes({ times, timeline, service_date: serviceDate }) {
        return [
            ['Masuk', 'start_at', 'clock_in'],
            ['Pulang', 'end_at', 'clock_out'],
            ['Waktu Kerja', 'duration_minutes'],
        ]
            .map(([label, key, eventType]) => {
                const location = locationLabel(timeline.find((entry) => entry.type === eventType));
                return `<tr><th scope="row">${label}</th>${['actual', 'calculated', 'recognized']
                    .map((column) => {
                        const value = times[column][key];
                        const formatted =
                            key === 'duration_minutes'
                                ? escape(duration(value))
                                : timeCell(value, serviceDate);
                        const point =
                            column === 'actual' && location
                                ? `<small class="d-block text-body-secondary">${escape(location)}</small>`
                                : '';
                        return `<td${column === 'recognized' ? ' class="text-heading fw-semibold"' : ''}>${formatted}${point}</td>`;
                    })
                    .join('')}</tr>`;
            })
            .join('');
    }
    function gpsDetails(point) {
        if (!point) return empty('GPS belum tercatat.');
        const latitude = Number(point.latitude),
            longitude = Number(point.longitude);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude))
            return empty('GPS belum tercatat.');
        const coordinates = `${latitude.toFixed(7)}, ${longitude.toFixed(7)}`;
        const href = 'https://www.google.com/maps?q=' + encodeURIComponent(coordinates);
        return `<p class="text-body-secondary small mb-1 text-break"><a href="${href}" target="_blank" rel="noopener noreferrer">${escape(coordinates)}</a>${point.accuracy_meters === null ? '' : ` · Akurasi ±${escape(point.accuracy_meters)} m`}</p>
            ${point.captured_at ? `<p class="text-body-secondary small mb-1">GPS diambil ${escape(dateTime(point.captured_at))}</p>` : ''}`;
    }
    function timeline(events, serviceDate) {
        const labels = {
            clock_in: 'Absen Masuk',
            drive_in: 'Drive In',
            user_boarded: 'User naik',
            user_dropped_off: 'User turun',
            clock_out: 'Absen Pulang',
        };
        return events
            .map((event, index) => {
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
                const detailId = `attendance-event-detail-${index}`;
                const location = locationLabel(event);
                return `<li class="timeline-item timeline-item-transparent pb-3"><span class="timeline-point timeline-point-${color}"></span><div class="timeline-event">
                <div class="timeline-header d-flex align-items-start justify-content-between flex-wrap gap-2 mb-0">
                    <div><h6 class="mb-0">${escape(label)}</h6>${location ? `<small class="text-body-secondary d-block mt-1">${escape(location)}</small>` : ''}</div>
                    <div class="d-flex align-items-center flex-wrap gap-3">
                        <span class="small text-body-secondary">${timeCell(event.recorded_at, serviceDate)}</span>
                        <button type="button" class="btn btn-sm btn-text-secondary" data-bs-toggle="collapse" data-bs-target="#${detailId}" aria-expanded="false" aria-controls="${detailId}" aria-label="GPS ${escape(label)}"><i class="icon-base ti tabler-map-pin icon-16px me-1" aria-hidden="true"></i>GPS</button>
                    </div>
                </div>
                <div class="collapse" id="${detailId}"><div class="border-top mt-3 pt-3">
                    <p class="mb-2">${escape(event.actor.name || 'Akun tidak tersedia')}${event.recorded_offline ? '<span class="badge bg-label-info ms-2">Tersinkron</span>' : ''}</p>
                    ${gpsDetails(event.gps)}
                    ${event.recorded_offline && event.received_at ? `<p class="text-body-secondary small mb-0">Diterima ${escape(dateTime(event.received_at))}</p>` : ''}
                </div></div>
            </div></li>`;
            })
            .join('');
    }
    const serviceContainer = document.getElementById('attendance-detail-services');
    function services(rows, exceptionActions) {
        if (!rows.length) return empty('Belum ada pengantaran.');
        return rows
            .map((service, index) => {
                const returning = service.phase === 'return';
                const confirmedAt = returning ? service.dropped_off_at : service.boarded_at;
                const approval = service.boarding_exception;
                const label = confirmedAt
                    ? null
                    : approval
                      ? 'Disahkan GA/IT'
                      : `Menunggu User ${returning ? 'turun' : 'naik'}`;
                return `<section class="${index ? 'pt-4 mt-4 border-top' : ''}">
                <div class="d-flex justify-content-between flex-wrap gap-2 mb-2"><h6 class="mb-0">${phase(service.phase)}</h6>${label ? `<span class="badge bg-label-${approval ? 'info' : 'warning'}">${label}</span>` : ''}</div>
                <p class="mb-1 fw-medium text-heading">${escape(service.user.name)}</p>
                <p class="small text-body-secondary mb-0"><i class="icon-base ti tabler-car icon-16px me-2" aria-hidden="true"></i>${escape(service.vehicle.plate_number)}</p>
                ${approval ? `<div class="border-top mt-4 pt-3"><p class="mb-1 text-break">${multiline(approval.reason)}</p><small class="text-body-secondary">${escape(approval.approved_by)} · ${escape(dateTime(approval.approved_at))}</small></div>` : ''}
                ${reviewModal && exceptionActions.service_id === service.id ? '<button type="button" class="btn btn-outline-primary mt-4" data-boarding-exception>Sahkan pengecualian</button>' : ''}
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
    function renderComparison(comparison, serviceDate, returnService) {
        const hasEvidence = Boolean(comparison.dropoff_at || comparison.clock_out_at);
        visible(document.getElementById('attendance-return-card'), hasEvidence);
        if (!hasEvidence) return;
        document.getElementById('attendance-comparison-status').innerHTML = comparisonBadge(
            comparison,
            { showSummary: false },
        );
        const pending = comparison.status === 'pending' || comparison.status === 'pending_late';
        const missingStandard = !pending && comparison.reason === 'missing_standard';
        const mess = missingStandard && returnService?.mess_name;
        const destination = comparison.destination_name;
        const summary = comparisonSummary(comparison);
        const rows = [];

        if (mess) rows.push(['MESS layanan', escape(mess)]);
        if (destination) {
            rows.push([pending ? 'Jika absen di' : 'Lokasi Absen Pulang', escape(destination)]);
        }
        if (comparison.target_arrival_at) {
            rows.push([
                pending ? 'Perkiraan tiba di AST' : 'Target tiba di AST',
                timeCell(comparison.target_arrival_at, serviceDate),
            ]);
        }
        const explanation = missingStandard
            ? mess
                ? 'Lokasi Absen Pulang berbeda dari MESS layanan.'
                : comparison.destination_type === 'AST'
                  ? 'Durasi pembanding ke AST belum tercatat.'
                  : 'Durasi pembanding untuk lokasi ini belum tercatat.'
            : '';

        document.getElementById('attendance-return-comparison').innerHTML = `
            ${rows.length ? `<dl class="d-grid gap-2 mb-3">${rows.map(([label, value]) => `<div class="d-flex justify-content-between flex-wrap column-gap-4"><dt class="fw-normal text-body-secondary">${label}</dt><dd class="mb-0 fw-medium">${value}</dd></div>`).join('')}</dl>` : ''}
            ${summary ? `<p class="fw-semibold mb-1 ${comparison.needs_attention ? 'text-danger' : 'text-heading'}">${escape(summary)}</p>` : ''}
            ${explanation ? `<p class="small text-body-secondary mb-0">${explanation}</p>` : ''}`;
    }
    function render(data) {
        currentData = data;
        correction.render(data);
        renderComparison(
            data.return_comparison,
            data.service_date,
            data.services.find((service) => service.phase === 'return'),
        );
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
        document.getElementById('attendance-detail-start').innerHTML = timeCell(
            data.times.recognized.start_at,
            data.service_date,
        );
        document.getElementById('attendance-detail-end').innerHTML = timeCell(
            data.times.recognized.end_at,
            data.service_date,
        );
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
        document.getElementById('attendance-detail-times').innerHTML = summaryTimes(data);
        visible(
            document.getElementById('attendance-time-breakdown'),
            Object.keys(data.times.recognized).some(
                (key) =>
                    data.times.actual[key] !== data.times.calculated[key] ||
                    data.times.calculated[key] !== data.times.recognized[key],
            ),
        );
        early.render(data);
        document.getElementById('attendance-detail-timeline').innerHTML = timeline(
            data.timeline,
            data.service_date,
        );
        visible(document.getElementById('attendance-timeline-empty'), !data.timeline.length);
        visible(document.getElementById('attendance-services-card'), data.services.length > 0);
        serviceContainer.innerHTML = services(data.services, data.boarding_exception_actions);
        visible(document.getElementById('attendance-notes-card'), data.notes.length > 0);
        visible(document.getElementById('attendance-reviews-card'), data.reviews.length > 0);
        visible(document.getElementById('attendance-revisions-card'), data.revisions.length > 0);
        document.getElementById('attendance-detail-notes').innerHTML = notes(data.notes);
        document.getElementById('attendance-detail-revisions').innerHTML = revisions(
            data.revisions,
        );
    }
    async function load({ background = false } = {}) {
        if (saving || correction.isSaving() || early.isSaving()) return;
        request?.abort();
        const current = new AbortController();
        request = current;
        refresh.disabled = true;
        root.setAttribute('aria-busy', 'true');
        if (!background)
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
            if (background && ![401, 403, 404].includes(error.response?.status)) return;
            currentData = null;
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
            early.isSaving() ||
            !currentData ||
            root.getAttribute('aria-busy') === 'true'
        )
            return;
        const actions = currentData.review_actions;
        const boardingRevision = currentData.boarding_exception_actions.revision;
        const [revision, title, description, success] = {
            accepted_as_reasonable: [
                actions.can_accept && actions.revision,
                'Tandai wajar',
                'Jam absensi tetap.',
                'Ditandai wajar. Jam absensi tetap.',
            ],
            reopened: [
                actions.can_reopen && actions.revision,
                'Buka pemeriksaan',
                'Keputusan sebelumnya tetap tersimpan.',
                'Pemeriksaan dibuka kembali.',
            ],
            boarding_exception: [
                boardingRevision,
                'Sahkan pengecualian',
                'Layanan Pulang akan dibuka. Konfirmasi naik tetap belum tercatat.',
                'Pengecualian disahkan. Layanan Pulang tersedia.',
            ],
        }[action];
        if (!revision) return;
        const boarding = action === 'boarding_exception';
        decision = { action, revision, title, success, boarding };
        document.getElementById('admin-attendance-review-title').textContent = title;
        document.getElementById('attendance-review-description').textContent = description;
        document.getElementById('attendance-review-note-label').textContent = boarding
            ? 'Alasan pengesahan'
            : 'Catatan';
        visible(document.getElementById('attendance-review-note-optional'), !boarding);
        reviewNotes.required = boarding;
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
    serviceContainer.addEventListener('click', (event) => {
        if (event.target.closest('[data-boarding-exception]')) openReview('boarding_exception');
    });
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
        const notes = reviewNotes.value.trim();
        if (decision.boarding && !notes) {
            reviewError.textContent = 'Isi alasan pengesahan.';
            visible(reviewError, true);
            reviewNotes.focus();
            return;
        }
        saving = true;
        reviewSave.disabled = true;
        reviewSave.textContent = 'Menyimpan…';
        reviewNotes.disabled = true;
        refresh.disabled = true;
        visible(reviewError, false);
        try {
            await http.get('/auth/csrf-cookie');
            const { action, revision, boarding } = decision;
            if (boarding)
                await http.post(root.dataset.boardingExceptionUrl, { revision, reason: notes });
            else
                await http.post(root.dataset.reviewUrl, { action, revision, notes: notes || null });
            saving = false;
            reviewModal.hide();
            await load();
            const success = document.getElementById('attendance-review-success');
            success.textContent = decision.success;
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
            reviewSave.textContent = decision.title;
            reviewNotes.disabled = false;
            if (reviewReload.hidden) reviewSave.disabled = false;
            refresh.disabled = false;
        }
    });
    refresh.addEventListener('click', load);
    document.getElementById('attendance-detail-retry').addEventListener('click', load);
    window.setInterval(() => {
        if (
            currentData?.status === 'open' &&
            !document.hidden &&
            root.getAttribute('aria-busy') === 'false' &&
            !document.querySelector('.modal.show, #attendance-detail-timeline .collapse.show')
        )
            load({ background: true });
    }, 30000);
    await load();
}
