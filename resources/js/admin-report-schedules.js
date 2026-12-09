import { notify } from './admin-notifications';
import { http, apiErrors, apiMessage } from './services/http';
import { createUuid } from './lib/uuid';
import {
    escapeTableText,
    normalizeTemplateTable,
    templateTableControl,
    templateTableLanguage,
    templateTableLayout,
    templateTableResponsive,
} from './admin-datatables';

function visible(element, show) {
    element.hidden = !show;
    element.classList.toggle('d-none', !show);
}

export async function initializeReportSchedules() {
    const root = document.getElementById('admin-report-schedules');
    const loading = root.querySelector('[data-schedules-loading]');
    const ready = root.querySelector('[data-schedules-ready]');
    const errorPanel = root.querySelector('[data-schedules-error]');
    const recipientTemplate = root.querySelector('[data-recipient-template]');
    const recipientOptions = root.querySelector('#report-recipient-options');
    const knownRecipients = new Set();
    const deliveryPanel = root.querySelector('[data-delivery-panel]');
    const deliveryFilters = deliveryPanel.querySelector('[data-delivery-filters]');
    const historyRefresh = deliveryPanel.querySelector('[data-delivery-refresh]');
    const historyTableWrap = deliveryPanel.querySelector('[data-delivery-table]');
    const historyLoading = deliveryPanel.querySelector('[data-delivery-loading]');
    const historyError = deliveryPanel.querySelector('[data-delivery-error]');
    const historyRetry = deliveryPanel.querySelector('[data-delivery-retry]');
    const reportDate = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeZone: 'Asia/Jakarta' });
    const deliveryDate = new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Jakarta',
    });
    const testDialog = root.querySelector('#report-test-dialog');
    const testModal = bootstrap.Modal.getOrCreateInstance(testDialog, { backdrop: 'static', keyboard: false });
    const testForm = testDialog.querySelector('[data-report-test-form]');
    const testEmail = testForm.elements.namedItem('email');
    const testSubmit = testForm.querySelector('[type="submit"]');
    let testUrl;
    let testId;
    let testBusy = false;
    let deliveriesTable;
    let deliveryRequest;
    const forms = [...ready.querySelectorAll('[data-schedule]')].map(setupForm);

    function showRecipientOptions(emails) {
        emails.forEach((email) => knownRecipients.add(email));
        recipientOptions.replaceChildren(...[...knownRecipients].sort().map((email) => new Option(email, email)));
    }

    function deliveryPeriod(delivery) {
        const format = (value) => reportDate.format(new Date(`${value}T00:00:00+07:00`));
        return delivery.period_start === delivery.period_end
            ? format(delivery.period_start)
            : `${format(delivery.period_start)} – ${format(delivery.period_end)}`;
    }

    function deliveryStatusMeta(delivery) {
        const states = {
            sent: ['Terkirim', 'success'],
            failed: ['Gagal', 'danger'],
            sending: ['Mengirim', 'info'],
            pending: [delivery.attempts > 0 ? 'Menunggu ulang' : 'Dalam antrean', 'secondary'],
        };
        return states[delivery.status] ?? [delivery.status, 'secondary'];
    }

    function ensureDeliveriesTable() {
        if (deliveriesTable) return deliveriesTable;
        const text = DataTable.render.text();
        deliveriesTable = new DataTable('#report-deliveries-table', {
            serverSide: true,
            processing: true,
            searchDelay: 350,
            ordering: false,
            layout: templateTableLayout('Cari email, periode, atau keterangan'),
            language: {
                ...templateTableLanguage,
                emptyTable: 'Belum ada riwayat pengiriman',
                zeroRecords: 'Riwayat pengiriman tidak ditemukan',
            },
            responsive: templateTableResponsive((row) => `${row.frequency === 'monthly' ? 'Bulanan' : 'Harian'} · ${row.email}`),
            columns: [
                templateTableControl,
                {
                    data: 'recorded_at',
                    className: 'text-nowrap',
                    render: (value, type) => {
                        const formatted = `${deliveryDate.format(new Date(value)).replace('.', ':')} WIB`;
                        return type === 'display'
                            ? `<time datetime="${escapeTableText(value)}">${escapeTableText(formatted)}</time>`
                            : formatted;
                    },
                },
                {
                    data: 'frequency',
                    className: 'all',
                    render: (frequency, type, row) => {
                        const label = frequency === 'monthly' ? 'Bulanan' : 'Harian';
                        const period = deliveryPeriod(row);
                        const schedule = row.scheduled_time ? ` · Jadwal ${row.scheduled_time} WIB` : '';
                        if (type !== 'display') {
                            return `${label}${row.test ? ' Uji' : ''} ${period}`;
                        }
                        const testBadge = row.test ? '<span class="badge bg-label-info ms-2">Uji</span>' : '';
                        return `<span class="d-block fw-medium">${escapeTableText(label)}${testBadge}</span><small class="text-body-secondary">${escapeTableText(`${period}${schedule}`)}</small>`;
                    },
                },
                {
                    data: 'email',
                    className: 'text-break',
                    render: text,
                },
                {
                    data: 'attempts',
                    className: 'text-nowrap',
                    render: (value) => `${Number(value ?? 0)}×`,
                },
                {
                    data: 'status',
                    className: 'all text-nowrap',
                    render: (_value, type, row) => {
                        const [label, color] = deliveryStatusMeta(row);
                        return type === 'display'
                            ? `<span class="badge bg-label-${color}">${escapeTableText(label)}</span>`
                            : label;
                    },
                },
                {
                    data: 'error_message',
                    render: (value, type) => {
                        if (!value) {
                            return type === 'display' ? '<span class="text-body-secondary">—</span>' : '';
                        }
                        return type === 'display'
                            ? `<span class="small text-danger text-break">${escapeTableText(value)}</span>`
                            : value;
                    },
                },
            ],
            drawCallback: () => normalizeTemplateTable(deliveryPanel),
            ajax: async (query, callback) => {
                deliveryRequest?.abort();
                const request = new AbortController();
                deliveryRequest = request;
                historyRefresh.disabled = true;
                visible(historyError, false);
                deliveryPanel.setAttribute('aria-busy', 'true');
                try {
                    const params = {
                        ...Object.fromEntries(new FormData(deliveryFilters)),
                        q: query.search.value,
                        page: Math.floor(query.start / query.length) + 1,
                        per_page: query.length,
                    };
                    Object.keys(params).forEach((key) => {
                        if (params[key] === '') delete params[key];
                    });
                    const { data } = await http.get(root.dataset.deliveriesUrl, {
                        signal: request.signal,
                        params,
                    });
                    if (request.signal.aborted) return;
                    visible(historyTableWrap, true);
                    callback({
                        draw: query.draw,
                        data: data.data.deliveries,
                        recordsTotal: data.meta.unfiltered_total,
                        recordsFiltered: data.meta.total,
                    });
                } catch (error) {
                    if (request.signal.aborted) return;
                    historyError.querySelector('[data-delivery-error-message]').textContent =
                        Object.values(apiErrors(error)).flat()[0] ?? apiMessage(error);
                    callback({ draw: query.draw, data: [], recordsTotal: 0, recordsFiltered: 0 });
                    visible(historyError, true);
                } finally {
                    if (deliveryRequest === request) {
                        visible(historyLoading, false);
                        historyRefresh.disabled = false;
                        deliveryPanel.setAttribute('aria-busy', 'false');
                    }
                }
            },
        });
        return deliveriesTable;
    }

    function reloadDeliveries(resetPaging = false) {
        if (!deliveriesTable) {
            ensureDeliveriesTable();
            return;
        }
        deliveriesTable.ajax.reload(null, resetPaging);
    }

    function openTest(form, recipients) {
        testUrl = form.dataset.testUrl;
        testId = createUuid();
        testDialog.querySelector('#report-test-title').textContent = `Kirim uji laporan ${form.dataset.label.toLowerCase()}`;
        testEmail.replaceChildren(new Option('Pilih email', ''), ...recipients.map((email) => new Option(email, email)));
        testModal.show(form.querySelector('[data-schedule-test]'));
    }

    testDialog.addEventListener('shown.bs.modal', () => testEmail.focus());
    testDialog.addEventListener('hide.bs.modal', (event) => {
        if (testBusy) event.preventDefault();
    });
    testEmail.addEventListener('change', () => {
        testId = createUuid();
    });
    testForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (testBusy || !testEmail.value) return;
        testBusy = true;
        testEmail.disabled = true;
        testSubmit.disabled = true;
        testSubmit.textContent = 'Mengirim…';
        testForm.setAttribute('aria-busy', 'true');
        let sent = false;
        try {
            await http.get('/auth/csrf-cookie');
            const { data } = await http.post(testUrl, { email: testEmail.value, request_id: testId });
            const { status, error_message: errorMessage } = data.data;
            sent = true;
            if (status === 'sent') {
                notify('success', 'Server SMTP menerima email uji.');
            } else if (status === 'failed' || errorMessage) {
                notify('error', errorMessage ?? 'Email uji gagal dikirim.');
            } else {
                notify('success', 'Email uji masuk antrean.');
            }
        } catch (error) {
            notify('error', apiErrors(error).email?.[0] ?? apiMessage(error));
        } finally {
            testBusy = false;
            testEmail.disabled = false;
            testSubmit.disabled = false;
            testSubmit.textContent = 'Kirim email uji';
            testForm.setAttribute('aria-busy', 'false');
            if (sent) testModal.hide();
            reloadDeliveries(true);
        }
    });

    function setupForm(form) {
        const frequency = form.dataset.schedule;
        const fields = form.querySelector('fieldset');
        const add = form.querySelector('[data-recipient-add]');
        const save = form.querySelector('[data-schedule-save]');
        const test = form.querySelector('[data-schedule-test]');
        const reload = form.querySelector('[data-schedule-reload]');
        const list = form.querySelector('[data-recipient-list]');
        const empty = form.querySelector('[data-recipients-empty]');
        const sendDay = form.elements.namedItem('day_of_month');
        const input = (key) => form.elements.namedItem(key);
        const periodMode = input('period_mode');
        let canEdit = false;
        let revision;
        let savedRecipients = [];
        let canSendTest = false;
        let busy = false;

        function updateList() {
            [...list.children].forEach((row, index) => {
                const field = row.querySelector('input');
                const error = row.querySelector('[data-recipient-error]');
                error.id = `${frequency}-recipient-${index + 1}-error`;
                field.setAttribute('aria-describedby', error.id);
                field.setAttribute('aria-label', `Email penerima ${index + 1}`);
            });
            visible(empty, !list.children.length);
        }

        function addRecipient(email) {
            const row = recipientTemplate.content.firstElementChild.cloneNode(true);
            const field = row.querySelector('input');
            field.value = email;
            visible(row.querySelector('[data-recipient-remove]'), canEdit);
            list.append(row);
            return field;
        }

        function clearErrors() {
            form.querySelectorAll('[aria-invalid]').forEach((field) => {
                field.classList.remove('is-invalid');
                field.removeAttribute('aria-invalid');
            });
            form.querySelectorAll('[data-field-error], [data-recipient-error]').forEach(
                (element) => {
                    element.textContent = '';
                    element.classList.remove('d-block');
                    element.hidden = true;
                },
            );
        }

        function updateSendDayHint() {
            if (sendDay)
                form.querySelector('#monthly-send-day-hint').hidden = Number(sendDay.value) < 29;
        }

        function updatePeriodFields() {
            if (!periodMode) return;
            const custom = periodMode.value === 'custom';
            visible(form.querySelector('[data-custom-period]'), custom);
            visible(form.querySelector('[data-custom-send-date]'), custom);
            visible(form.querySelector('[data-recurring-send-day]'), !custom);
        }

        function render(data, editable, testAllowed = canSendTest) {
            revision = data.revision;
            canEdit = editable;
            canSendTest = testAllowed;
            savedRecipients = data.recipients;
            showRecipientOptions(savedRecipients);
            input('send_time').value = data.send_time;
            input('is_enabled').checked = data.is_enabled;
            if (sendDay) sendDay.value = data.day_of_month;
            if (periodMode) {
                periodMode.value = data.period_mode;
                input('period_start').value = data.period_start ?? '';
                input('period_end').value = data.period_end ?? '';
                input('send_on_date').value = data.send_on_date ?? '';
                updatePeriodFields();
            }
            updateSendDayHint();
            list.replaceChildren();
            data.recipients.forEach(addRecipient);
            updateList();
            clearErrors();
            visible(add, editable);
            visible(save, editable);
            visible(test, canSendTest);
            test.disabled = savedRecipients.length === 0;
            visible(reload, false);
            save.disabled = !editable;
            fields.disabled = !editable;
        }

        test.addEventListener('click', () => {
            if (canSendTest && !busy) openTest(form, savedRecipients);
        });
        add.addEventListener('click', () => {
            if (!canEdit || busy) return;
            clearErrors();
            const field = addRecipient('');
            updateList();
            field.focus();
        });
        list.addEventListener('click', (event) => {
            const button = event.target.closest('[data-recipient-remove]');
            if (!button || !canEdit || busy) return;
            clearErrors();
            button.closest('[data-recipient-row]').remove();
            updateList();
            add.focus();
        });
        form.addEventListener('input', () => {
            clearErrors();
            updateSendDayHint();
        });
        periodMode?.addEventListener('change', updatePeriodFields);
        reload.addEventListener('click', async () => {
            if (busy) return;
            busy = true;
            reload.disabled = true;
            fields.disabled = true;
            form.setAttribute('aria-busy', 'true');
            try {
                const { data } = await http.get(root.dataset.url);
                showRecipientOptions(data.data.recipient_options);
                const schedule = data.data.schedules[frequency];
                render(schedule, data.data.can_edit, schedule.can_send_test);
            } catch (error) {
                notify('error', apiMessage(error));
            } finally {
                busy = false;
                reload.disabled = false;
                fields.disabled = !canEdit;
                form.setAttribute('aria-busy', 'false');
            }
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!canEdit || busy || !reload.hidden) return;
            clearErrors();
            const draft = {
                send_time: input('send_time').value,
                is_enabled: input('is_enabled').checked,
                recipients: new FormData(form).getAll('recipients[]'),
                revision,
            };
            if (periodMode) {
                draft.period_mode = periodMode.value;
                if (draft.period_mode === 'custom') {
                    draft.period_start = input('period_start').value;
                    draft.period_end = input('period_end').value;
                    draft.send_on_date = input('send_on_date').value;
                } else {
                    draft.day_of_month = sendDay.value;
                }
            }
            busy = true;
            fields.disabled = true;
            form.setAttribute('aria-busy', 'true');
            save.textContent = 'Menyimpan…';
            let invalid;
            try {
                await http.get('/auth/csrf-cookie');
                const { data } = await http.put(form.dataset.updateUrl, draft);
                render(data.data, canEdit);
                notify('success', 'Jadwal email tersimpan.');
                reloadDeliveries(true);
            } catch (error) {
                let shown = false;
                for (const [key, messages] of Object.entries(apiErrors(error))) {
                    const recipientIndex = key.match(/^recipients\.(\d+)$/)?.[1];
                    const row =
                        recipientIndex === undefined ? null : list.children[Number(recipientIndex)];
                    const field = row?.querySelector('input') ?? input(key);
                    const feedback =
                        row?.querySelector('[data-recipient-error]') ??
                        form.querySelector(`[data-field-error="${key}"]`);
                    if (!feedback) continue;
                    feedback.textContent = messages[0];
                    feedback.hidden = false;
                    feedback.classList.add('d-block');
                    field?.classList.add('is-invalid');
                    field?.setAttribute('aria-invalid', 'true');
                    invalid ??= field ?? add;
                    shown = true;
                }
                if (!shown) notify('error', apiMessage(error));
                visible(reload, error.response?.status === 409);
            } finally {
                busy = false;
                fields.disabled = !canEdit;
                save.disabled = !reload.hidden;
                form.setAttribute('aria-busy', 'false');
                save.textContent = 'Simpan';
                invalid?.focus();
            }
        });

        return { frequency, render };
    }

    async function load() {
        visible(loading, true);
        visible(errorPanel, false);
        root.setAttribute('aria-busy', 'true');
        try {
            const { data } = await http.get(root.dataset.url);
            showRecipientOptions(data.data.recipient_options);
            forms.forEach((form) =>
                form.render(data.data.schedules[form.frequency], data.data.can_edit, data.data.schedules[form.frequency].can_send_test),
            );
            visible(ready, true);
            reloadDeliveries(false);
        } catch (error) {
            errorPanel.querySelector('[data-schedules-error-message]').textContent =
                apiMessage(error);
            visible(errorPanel, true);
        } finally {
            visible(loading, false);
            root.setAttribute('aria-busy', 'false');
        }
    }

    deliveryFilters.addEventListener('submit', (event) => event.preventDefault());
    deliveryFilters.addEventListener('change', () => reloadDeliveries(true));
    deliveryFilters.addEventListener('reset', () =>
        queueMicrotask(() => {
            if (!deliveriesTable) return;
            deliveriesTable.search('').ajax.reload();
        }),
    );
    historyRefresh.addEventListener('click', () => reloadDeliveries(false));
    historyRetry.addEventListener('click', () => reloadDeliveries(false));
    root.querySelector('[data-schedules-retry]').addEventListener('click', () => void load());
    await load();
}
