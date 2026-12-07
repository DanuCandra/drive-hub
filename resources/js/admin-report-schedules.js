import { notify } from './admin-notifications';
import { http, apiErrors, apiMessage } from './services/http';
import { createUuid } from './lib/uuid';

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
    const historyRefresh = deliveryPanel.querySelector('[data-delivery-refresh]');
    const historyList = deliveryPanel.querySelector('[data-delivery-list]');
    const historyLoading = deliveryPanel.querySelector('[data-delivery-loading]');
    const historyEmpty = deliveryPanel.querySelector('[data-delivery-empty]');
    const historyError = deliveryPanel.querySelector('[data-delivery-error]');
    const deliveryTemplate = root.querySelector('[data-delivery-template]');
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
    const forms = [...ready.querySelectorAll('[data-schedule]')].map(setupForm);

    function showRecipientOptions(emails) {
        emails.forEach((email) => knownRecipients.add(email));
        recipientOptions.replaceChildren(...[...knownRecipients].sort().map((email) => new Option(email, email)));
    }

    async function loadDeliveries() {
        if (historyRefresh.disabled) return;
        historyRefresh.disabled = true;
        deliveryPanel.setAttribute('aria-busy', 'true');
        for (const element of [historyList, historyEmpty, historyError]) visible(element, false);
        visible(historyLoading, true);
        try {
            const { data } = await http.get(root.dataset.deliveriesUrl);
            const deliveries = data.data.deliveries;
            historyList.replaceChildren(...deliveries.map(renderDelivery));
            visible(historyList, deliveries.length > 0);
            visible(historyEmpty, deliveries.length === 0);
        } catch (error) {
            historyError.textContent = apiMessage(error);
            visible(historyError, true);
        } finally {
            visible(historyLoading, false);
            historyRefresh.disabled = false;
            deliveryPanel.setAttribute('aria-busy', 'false');
        }
    }

    function renderDelivery(delivery) {
        const item = deliveryTemplate.content.firstElementChild.cloneNode(true);
        const frequency = delivery.frequency === 'monthly' ? 'Bulanan' : 'Harian';
        const date = (value) => reportDate.format(new Date(`${value}T00:00:00+07:00`));
        const period = delivery.period_start === delivery.period_end
            ? date(delivery.period_start)
            : `${date(delivery.period_start)} – ${date(delivery.period_end)}`;
        item.querySelector('[data-delivery-name]').textContent = delivery.test ? `${frequency} · Uji` : frequency;
        item.querySelector('[data-delivery-meta]').textContent = `${period} · ${delivery.email}${delivery.scheduled_time ? ` · Jadwal ${delivery.scheduled_time} WIB` : ''}`;
        const states = {
            sent: ['Terkirim', 'success'],
            failed: ['Gagal', 'danger'],
            sending: ['Mengirim', 'info'],
            pending: [delivery.attempts > 0 ? 'Menunggu ulang' : 'Dalam antrean', 'secondary'],
        };
        const [label, color] = states[delivery.status];
        const status = item.querySelector('[data-delivery-status]');
        status.textContent = label;
        status.classList.add(`bg-label-${color}`);
        const remark = item.querySelector('[data-delivery-message]');
        remark.textContent = delivery.error_message ?? '';
        remark.hidden = !delivery.error_message;
        const at = item.querySelector('[data-delivery-time]');
        at.dateTime = delivery.recorded_at;
        at.textContent = `${deliveryDate.format(new Date(delivery.recorded_at))} WIB`;

        return item;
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
            void loadDeliveries();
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
                void loadDeliveries();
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
            void loadDeliveries();
        } catch (error) {
            errorPanel.querySelector('[data-schedules-error-message]').textContent =
                apiMessage(error);
            visible(errorPanel, true);
        } finally {
            visible(loading, false);
            root.setAttribute('aria-busy', 'false');
        }
    }

    historyRefresh.addEventListener('click', () => void loadDeliveries());
    root.querySelector('[data-schedules-retry]').addEventListener('click', () => void load());
    await load();
}
