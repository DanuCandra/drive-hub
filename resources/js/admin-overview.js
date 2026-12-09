import { apiMessage, http } from './services/http';
import { portalDuration, portalTime } from './lib/mobile-portal';
import {
    escapeTableText as escape,
    normalizeTemplateTable,
    templateTableControl,
    templateTableLanguage,
    templateTableResponsive,
} from './admin-datatables';
import '../views/template/full-version/assets/vendor/libs/apex-charts/apex-charts.css';

const number = new Intl.NumberFormat('id-ID');
const decimal = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });
const shortDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    timeZone: 'Asia/Jakarta',
});
const fullDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
});

const RANGE_BUTTON_LABELS = {
    '7d': '7 Hari',
    '14d': '14 Hari',
    '30d': '30 Hari',
    month: 'Bulan Ini',
};

const AVATAR_TONES = ['primary', 'info', 'success', 'warning', 'secondary'];

const localDay = (day) => new Date(day + 'T12:00:00+07:00');
const formatShortDate = (day) => shortDate.format(localDay(day));
const formatFullDate = (day) => fullDate.format(localDay(day));

function compactDuration(minutes) {
    const safe = Math.max(0, Math.round(minutes ?? 0));
    const hours = Math.floor(safe / 60);
    const remainder = safe % 60;
    return `${number.format(hours)}j ${remainder}m`;
}

function initialsOf(name) {
    const parts = String(name || '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (!parts.length) return '?';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

function visible(element, show) {
    if (!element) return;
    element.hidden = !show;
    element.classList.toggle('d-none', !show);
}

function setText(root, selector, value) {
    const element = root.querySelector(selector);
    if (element) element.textContent = value;
}

function renderAccessibleValues(list, labels) {
    if (!list) return;
    list.replaceChildren(
        ...labels.map((label) => {
            const item = document.createElement('li');
            item.textContent = label;
            return item;
        }),
    );
}

export async function initializeOverview(loadChart) {
    const panel = document.getElementById('admin-summary');
    const hasAttendance = panel.hasAttribute('data-summary-operations');
    const detailUrlTemplate = panel.dataset.detailUrl || '';
    const monthlyDriverUrlTemplate = panel.dataset.monthlyDriverUrl || '';

    let selectedRange = '7d';
    let tableMode = 'active';
    let userPickedTableMode = false;
    let userPickedRouteTab = false;
    let busy = false;
    let charts = [];
    let monitorTable = null;
    let latestOperations = null;
    let themeFrame = 0;

    function show(state) {
        panel.querySelectorAll('[data-summary-state]').forEach((element) => {
            visible(element, element.dataset.summaryState === state);
        });
    }

    function setControlsBusy(isBusy) {
        panel.querySelectorAll('[data-overview-range], [data-overview-refresh]').forEach((el) => {
            el.disabled = isBusy;
        });
    }

    function syncRangeButtons() {
        const label = RANGE_BUTTON_LABELS[selectedRange] || '7 Hari';
        setText(panel, '[data-chart-range-label]', label);
        panel.querySelectorAll('button[data-overview-range]').forEach((button) => {
            const active = button.dataset.overviewRange === selectedRange;
            if (button.classList.contains('dropdown-item')) {
                button.classList.toggle('active', active);
                button.setAttribute('aria-current', active ? 'true' : 'false');
            } else {
                button.classList.toggle('btn-primary', active);
                button.classList.toggle('btn-label-primary', !active);
                button.setAttribute('aria-pressed', String(active));
            }
        });
    }

    function syncTableModeButtons() {
        panel.querySelectorAll('button[data-table-mode]').forEach((button) => {
            const active = button.dataset.tableMode === tableMode;
            button.classList.toggle('btn-primary', active);
            button.classList.toggle('btn-label-primary', !active);
            button.setAttribute('aria-pressed', String(active));
        });
    }

    function destroyCharts() {
        charts.forEach((chart) => chart.destroy());
        charts = [];
    }

    function renderMasterFallback(summary) {
        const ms = summary.master_summary || {};
        setText(panel, '[data-master-kpi="active_drivers"]', number.format(summary.active_drivers));
        setText(panel, '[data-master-sub="drivers_total"]', `${number.format(summary.drivers)} terdaftar`);
        setText(panel, '[data-master-note="drivers_inactive"]', `${number.format(summary.inactive_drivers ?? 0)} nonaktif`);

        setText(panel, '[data-master-kpi="users"]', number.format(summary.users));
        setText(panel, '[data-master-sub="active_users"]', `${number.format(summary.active_users ?? 0)} aktif`);
        setText(
            panel,
            '[data-master-note="users_with_driver"]',
            `${number.format(ms.users_with_default_driver ?? 0)} punya driver default`,
        );

        setText(panel, '[data-master-kpi="vehicles"]', number.format(summary.vehicles));
        setText(
            panel,
            '[data-master-sub="drivers_with_vehicle"]',
            `${number.format(ms.drivers_with_vehicle ?? 0)} default driver`,
        );

        setText(panel, '[data-master-kpi="locations"]', number.format(summary.locations));
        setText(
            panel,
            '[data-master-sub="locations_split"]',
            `${number.format(ms.ast_locations ?? 0)} AST · ${number.format(ms.mess_locations ?? 0)} MESS`,
        );

        setText(panel, '[data-master-detail="drivers_without_vehicle"]', number.format(ms.drivers_without_vehicle ?? 0));
        setText(panel, '[data-master-detail="users_without_default_driver"]', number.format(ms.users_without_default_driver ?? 0));
        setText(panel, '[data-master-detail="security_accounts"]', number.format(ms.security_accounts ?? 0));
        setText(panel, '[data-master-detail="admin_accounts"]', number.format(ms.admin_accounts ?? 0));
    }

    function renderKpis(summary, operations) {
        const open = operations.open_sessions;
        const waitingTotal = open.waiting_security + open.waiting_user;

        setText(panel, '[data-overview-period-badge]', operations.range_label);
        setText(
            panel,
            '[data-overview-dates]',
            `${formatShortDate(operations.period_start)} – ${formatFullDate(operations.period_end)}`,
        );

        setText(panel, '[data-kpi="open_total"]', number.format(open.total));
        setText(panel, '[data-kpi-sub="active_drivers_count"]', `${number.format(summary.active_drivers)} driver aktif`);
        setText(panel, '[data-kpi-note="vehicles_count"]', `${number.format(summary.vehicles)} kendaraan`);

        setText(panel, '[data-kpi="waiting_total"]', number.format(waitingTotal));
        setText(
            panel,
            '[data-kpi-sub="waiting_split"]',
            `${number.format(open.waiting_security)} AST · ${number.format(open.waiting_user)} MESS`,
        );

        setText(panel, '[data-kpi="completed_period"]', number.format(operations.completed_period));
        setText(panel, '[data-kpi-sub="completed_today"]', `${number.format(operations.completed_today)} hari ini`);
        setText(panel, '[data-kpi-note="period_short"]', operations.range_label.toLowerCase());

        setText(panel, '[data-kpi="work_hours"]', compactDuration(operations.work_minutes));
        setText(
            panel,
            '[data-kpi-sub="avg_duration"]',
            operations.avg_duration_minutes !== null ? compactDuration(operations.avg_duration_minutes) : '—',
        );
    }

    function renderTopDrivers(operations) {
        const container = panel.querySelector('[data-top-drivers]');
        if (!container) return;
        const drivers = operations.top_drivers || [];
        container.replaceChildren();

        if (!drivers.length) {
            const empty = document.createElement('div');
            empty.className = 'text-center py-6 text-body-secondary small';
            empty.textContent = 'Belum ada aktivitas driver pada periode ini.';
            container.append(empty);
            return;
        }

        drivers.forEach((driver, index) => {
            const row = document.createElement('div');
            row.className =
                index < drivers.length - 1
                    ? 'd-flex justify-content-between align-items-center mb-5'
                    : 'd-flex justify-content-between align-items-center';

            const left = document.createElement('div');
            left.className = 'd-flex align-items-center flex-grow-1 overflow-hidden me-3';
            left.style.minWidth = '0';

            const avatar = document.createElement('div');
            avatar.className = 'avatar me-3 flex-shrink-0';
            const badge = document.createElement('span');
            badge.className = `avatar-initial rounded-circle bg-label-${AVATAR_TONES[index % AVATAR_TONES.length]}`;
            badge.textContent = initialsOf(driver.name);
            avatar.append(badge);

            const info = document.createElement('div');
            info.className = 'overflow-hidden';
            info.style.minWidth = '0';

            const heading = document.createElement('h6');
            heading.className = 'mb-0 text-truncate';
            if (monthlyDriverUrlTemplate) {
                const link = document.createElement('a');
                link.href = monthlyDriverUrlTemplate.replace('__id__', encodeURIComponent(driver.driver_id));
                link.className = 'text-heading';
                link.textContent = driver.name;
                heading.append(link);
            } else {
                heading.textContent = driver.name;
            }

            const subtitle = document.createElement('small');
            subtitle.className = 'text-truncate d-block text-body-secondary';
            subtitle.textContent =
                [driver.plate_number, driver.vehicle_label].filter(Boolean).join(' · ') || driver.nik;

            info.append(heading, subtitle);
            left.append(avatar, info);

            const right = document.createElement('div');
            right.className = 'text-end flex-shrink-0';

            const hours = document.createElement('h6');
            hours.className = 'mb-0';
            hours.textContent = driver.total_minutes > 0 ? compactDuration(driver.total_minutes) : 'Berjalan';

            const count = document.createElement('small');
            count.className = 'text-body-secondary';
            count.textContent = `${number.format(driver.sessions_count)} absensi`;

            right.append(hours, count);
            row.append(left, right);
            container.append(row);
        });
    }

    function renderTopLocations(operations) {
        const container = panel.querySelector('[data-top-locations]');
        if (!container) return;
        const locations = operations.top_locations || [];
        setText(
            panel,
            '[data-top-locations-subtitle]',
            locations.length > 0
                ? `${operations.range_label} · titik absen masuk & pulang`
                : 'Belum ada penggunaan lokasi pada periode ini',
        );
        container.replaceChildren();

        if (!locations.length) {
            const empty = document.createElement('div');
            empty.className = 'text-center py-6 text-body-secondary small';
            empty.textContent = 'Belum ada catatan lokasi pada periode ini.';
            container.append(empty);
            return;
        }

        const maxCount = Math.max(...locations.map((loc) => loc.events_count), 1);
        const list = document.createElement('ul');
        list.className = 'p-0 m-0';

        locations.forEach((loc, index) => {
            const isAst = loc.type === 'AST';
            const tone = isAst ? 'success' : 'primary';
            const icon = isAst ? 'tabler-building-factory-2' : 'tabler-home';
            const barWidth = Math.max(12, Math.round((loc.events_count / maxCount) * 100));

            const li = document.createElement('li');
            li.className = index < locations.length - 1 ? 'mb-5 d-flex align-items-center' : 'd-flex align-items-center';

            const left = document.createElement('div');
            left.className = 'd-flex w-50 align-items-center me-4 overflow-hidden';
            left.style.minWidth = '0';

            const avatar = document.createElement('div');
            avatar.className = 'avatar avatar-sm flex-shrink-0 me-3';
            avatar.innerHTML = `<span class="avatar-initial rounded bg-label-${tone}"><i class="icon-base ti ${icon} icon-18px" aria-hidden="true"></i></span>`;

            const textWrap = document.createElement('div');
            textWrap.className = 'overflow-hidden';
            textWrap.style.minWidth = '0';
            const title = document.createElement('h6');
            title.className = 'mb-0 text-truncate';
            title.textContent = loc.name;
            const meta = document.createElement('small');
            meta.className = 'text-body-secondary';
            meta.textContent = isAst ? 'Area AST' : 'Area MESS';
            textWrap.append(title, meta);
            left.append(avatar, textWrap);

            const right = document.createElement('div');
            right.className = 'd-flex flex-grow-1 align-items-center';

            const progress = document.createElement('div');
            progress.className = 'progress w-100 me-3';
            progress.style.height = '8px';
            const bar = document.createElement('div');
            bar.className = `progress-bar bg-${tone}`;
            bar.setAttribute('role', 'progressbar');
            bar.style.width = `${barWidth}%`;
            bar.setAttribute('aria-valuenow', String(barWidth));
            bar.setAttribute('aria-valuemin', '0');
            bar.setAttribute('aria-valuemax', '100');
            progress.append(bar);

            const count = document.createElement('span');
            count.className = 'text-heading fw-medium text-nowrap';
            count.textContent = `${number.format(loc.events_count)}x`;

            right.append(progress, count);
            li.append(left, right);
            list.append(li);
        });

        container.append(list);
    }

    function renderRoutes(operations) {
        const activeItems = operations.routes?.active || [];
        const completedItems = operations.routes?.completed || [];
        setText(
            panel,
            '[data-routes-subtitle]',
            activeItems.length > 0
                ? `${number.format(operations.open_sessions.total)} driver sedang bertugas`
                : `${number.format(operations.completed_period)} absensi selesai ${operations.range_label.toLowerCase()}`,
        );

        const emptyMessages = {
            active: 'Saat ini belum ada driver yang sedang bertugas.',
            completed: 'Belum ada absensi selesai pada periode ini.',
        };

        const map = {
            active: activeItems,
            completed: completedItems,
        };

        Object.entries(map).forEach(([tabKey, items]) => {
            const container = panel.querySelector(`[data-route-list="${tabKey}"]`);
            if (!container) return;
            container.replaceChildren();

            if (!items.length) {
                const empty = document.createElement('div');
                empty.className = 'text-center py-6 px-4 text-body-secondary small';
                empty.textContent = emptyMessages[tabKey];
                container.append(empty);
                return;
            }

            items.forEach((item, index) => {
                const list = document.createElement('ul');
                list.className = 'timeline mb-0';

                const detailHref = detailUrlTemplate
                    ? detailUrlTemplate.replace('__id__', encodeURIComponent(item.id))
                    : '';

                const topItem = document.createElement('li');
                topItem.className = 'timeline-item ps-6 border-dashed';
                const topIconWrap = document.createElement('span');
                topIconWrap.className =
                    'timeline-indicator-advanced timeline-indicator-success border-0 shadow-none';
                topIconWrap.innerHTML = '<i class="icon-base ti tabler-circle-check" aria-hidden="true"></i>';

                const topEvent = document.createElement('div');
                topEvent.className = 'timeline-event ps-1';

                const topHeader = document.createElement('div');
                topHeader.className = 'timeline-header';
                const topLabel = document.createElement('small');
                topLabel.className = 'text-success text-uppercase';
                topLabel.textContent = `Masuk · ${portalTime(item.clock_in_at)} WIB`;
                topHeader.append(topLabel);

                const driverHeading = document.createElement('h6');
                driverHeading.className = 'my-50';
                if (detailHref) {
                    const link = document.createElement('a');
                    link.href = detailHref;
                    link.className = 'text-heading';
                    link.textContent = item.driver_name;
                    driverHeading.append(link);
                } else {
                    driverHeading.textContent = item.driver_name;
                }
                if (item.plate_number) {
                    const plate = document.createElement('small');
                    plate.className = 'text-body-secondary fw-normal ms-2';
                    plate.textContent = item.plate_number;
                    driverHeading.append(plate);
                }

                const originText = document.createElement('p');
                originText.className = 'text-body mb-0';
                originText.textContent = item.clock_in_location || 'Lokasi masuk tidak tercatat';

                topEvent.append(topHeader, driverHeading, originText);
                topItem.append(topIconWrap, topEvent);

                const bottomItem = document.createElement('li');
                bottomItem.className = 'timeline-item ps-6 border-transparent';
                const bottomIconWrap = document.createElement('span');
                bottomIconWrap.className =
                    'timeline-indicator-advanced timeline-indicator-primary border-0 shadow-none';
                bottomIconWrap.innerHTML = '<i class="icon-base ti tabler-map-pin" aria-hidden="true"></i>';

                const bottomEvent = document.createElement('div');
                bottomEvent.className = 'timeline-event ps-1';

                const bottomHeader = document.createElement('div');
                bottomHeader.className = 'timeline-header';
                const bottomLabel = document.createElement('small');
                bottomLabel.className = 'text-primary text-uppercase';
                bottomLabel.textContent =
                    tabKey === 'completed' && item.clock_out_at
                        ? `Pulang · ${portalTime(item.clock_out_at)} WIB`
                        : 'Tujuan pulang';
                bottomHeader.append(bottomLabel);

                const destHeading = document.createElement('h6');
                destHeading.className = 'my-50';
                destHeading.textContent = item.destination_label;

                const destMeta = document.createElement('p');
                destMeta.className = 'text-body mb-0';
                const durationPart =
                    item.duration_minutes !== null && item.duration_minutes !== undefined
                        ? `Durasi ${portalDuration(item.duration_minutes)}`
                        : '';
                destMeta.textContent =
                    tabKey === 'completed'
                        ? [item.clock_out_location, durationPart].filter(Boolean).join(' · ') || 'Selesai'
                        : durationPart || 'Sedang berjalan';

                bottomEvent.append(bottomHeader, destHeading, destMeta);
                bottomItem.append(bottomIconWrap, bottomEvent);

                list.append(topItem, bottomItem);
                container.append(list);

                if (index < items.length - 1) {
                    const divider = document.createElement('div');
                    divider.className = 'border-1 border-light border-dashed my-4';
                    container.append(divider);
                }
            });
        });

        if (!userPickedRouteTab && window.bootstrap?.Tab) {
            const targetId =
                activeItems.length > 0 || completedItems.length === 0
                    ? 'overview-tab-active'
                    : 'overview-tab-completed';
            const tabButton = document.getElementById(targetId);
            if (tabButton && !tabButton.classList.contains('active')) {
                window.bootstrap.Tab.getOrCreateInstance(tabButton).show();
            }
        }
    }

    async function renderCharts(operations) {
        const { days, distribution } = operations;
        const totalStarted = operations.started_period;

        setText(
            panel,
            '[data-trend-subtitle]',
            totalStarted > 0
                ? `${number.format(totalStarted)} absensi pada ${operations.range_label.toLowerCase()}`
                : `Belum ada absensi pada ${operations.range_label.toLowerCase()}`,
        );

        renderAccessibleValues(
            panel.querySelector('[data-trend-values]'),
            days.map((day) => `${formatShortDate(day.date)}: ${number.format(day.started)} absensi`),
        );

        const distSlices = [
            { label: 'AST (Security)', value: distribution.ast_completed, colorKey: 'success' },
            { label: 'MESS (User)', value: distribution.mess_completed, colorKey: 'primary' },
            ...(distribution.open_in_period > 0
                ? [{ label: 'Sedang bertugas', value: distribution.open_in_period, colorKey: 'info' }]
                : []),
            ...(distribution.manual_completed > 0
                ? [{ label: 'Lainnya', value: distribution.manual_completed, colorKey: 'warning' }]
                : []),
        ];

        const distTotal = distSlices.reduce((sum, item) => sum + item.value, 0);
        setText(
            panel,
            '[data-distribution-subtitle]',
            distTotal > 0
                ? `${number.format(distribution.ast_completed)} AST · ${number.format(distribution.mess_completed)} MESS`
                : 'Perbandingan pulang AST & MESS',
        );

        renderAccessibleValues(
            panel.querySelector('[data-distribution-values]'),
            distSlices.map((slice) => `${slice.label}: ${number.format(slice.value)} absensi`),
        );

        const barEl = document.getElementById('attendanceDailyBarChart');
        const donutEl = document.getElementById('returnDestinationChart');

        visible(barEl, totalStarted > 0);
        visible(panel.querySelector('[data-trend-empty]'), totalStarted === 0);
        visible(donutEl, distTotal > 0);
        visible(panel.querySelector('[data-distribution-empty]'), distTotal === 0);

        destroyCharts();
        if (totalStarted === 0 && distTotal === 0) return;

        await loadChart();
        const ApexCharts = window.ApexCharts;
        const cfg = window.config;
        const labelColor = cfg.colors.textMuted;
        const headingColor = cfg.colors.headingColor;
        const borderColor = cfg.colors.borderColor;
        const legendColor = cfg.colors.bodyColor;
        const fontFamily = cfg.fontFamily;

        const renderChart = (element, options) => {
            if (!element) return;
            const chart = new ApexCharts(element, options);
            chart.render();
            charts.push(chart);
        };

        if (totalStarted > 0 && barEl) {
            const values = days.map((d) => d.started);
            const peakValue = Math.max(...values, 1);
            const yMax = Math.max(4, Math.ceil((peakValue + 1) / 2) * 2);
            const dense = days.length > 14;
            const barColors = values.map((val) =>
                val === peakValue && val > 0 ? cfg.colors.primary : cfg.colors_label.primary,
            );

            renderChart(barEl, {
                chart: {
                    height: 310,
                    parentHeightOffset: 0,
                    type: 'bar',
                    toolbar: { show: false },
                },
                plotOptions: {
                    bar: {
                        columnWidth: dense ? '56%' : '34%',
                        borderRadius: dense ? 4 : 6,
                        borderRadiusApplication: 'end',
                        distributed: true,
                        dataLabels: { position: 'top' },
                    },
                },
                grid: {
                    strokeDashArray: 6,
                    borderColor,
                    yaxis: { lines: { show: true } },
                    xaxis: { lines: { show: false } },
                    padding: { top: 8, bottom: 0, left: 0, right: 12 },
                },
                colors: barColors,
                dataLabels: {
                    enabled: !dense,
                    formatter: (val) => (val > 0 ? number.format(val) : ''),
                    offsetY: -22,
                    style: {
                        fontSize: '13px',
                        colors: [headingColor],
                        fontWeight: 500,
                        fontFamily,
                    },
                },
                series: [{ name: 'Absensi', data: values }],
                legend: { show: false },
                tooltip: {
                    theme: 'light',
                    custom: ({ dataPointIndex }) => {
                        const day = days[dataPointIndex];
                        if (!day) return '';
                        const duration = day.minutes ? compactDuration(day.minutes) : '0j 0m';
                        return `<div class="px-3 py-2">
                            <div class="fw-medium mb-1">${escape(formatFullDate(day.date))}</div>
                            <div class="small">Jumlah absensi: <strong>${number.format(day.started)}</strong></div>
                            <div class="small">Total jam kerja: <strong>${escape(duration)}</strong></div>
                        </div>`;
                    },
                },
                xaxis: {
                    tickAmount: dense ? 10 : days.length,
                    categories: days.map((d) => formatShortDate(d.date)),
                    axisBorder: { show: true, color: borderColor },
                    axisTicks: { show: false },
                    labels: {
                        style: {
                            colors: labelColor,
                            fontSize: dense ? '12px' : '13px',
                            fontFamily,
                        },
                    },
                },
                yaxis: {
                    min: 0,
                    max: yMax,
                    tickAmount: 4,
                    labels: {
                        style: {
                            colors: labelColor,
                            fontSize: '13px',
                            fontFamily,
                        },
                        formatter: (val) => `${Math.round(val)}`,
                    },
                },
                states: {
                    hover: { filter: { type: 'darken', value: 0.9 } },
                },
                responsive: [
                    {
                        breakpoint: 576,
                        options: {
                            chart: { height: 250 },
                            plotOptions: { bar: { columnWidth: '60%', borderRadius: 4 } },
                            dataLabels: { enabled: false },
                        },
                    },
                ],
            });
        }

        if (distTotal > 0 && donutEl) {
            renderChart(donutEl, {
                chart: {
                    height: 310,
                    parentHeightOffset: 0,
                    type: 'donut',
                },
                labels: distSlices.map((slice) => slice.label),
                series: distSlices.map((slice) => slice.value),
                colors: distSlices.map((slice) => cfg.colors[slice.colorKey]),
                stroke: { width: 0 },
                dataLabels: { enabled: false },
                legend: {
                    show: true,
                    position: 'bottom',
                    offsetY: 8,
                    markers: { width: 8, height: 8, offsetX: -3 },
                    itemMargin: { horizontal: 12, vertical: 6 },
                    fontSize: '13px',
                    fontFamily,
                    fontWeight: 400,
                    labels: { colors: headingColor, useSeriesColors: false },
                },
                tooltip: {
                    theme: 'light',
                    fillSeriesColor: false,
                    custom: ({ series, seriesIndex }) => {
                        const slice = distSlices[seriesIndex];
                        const val = series[seriesIndex] ?? 0;
                        if (!slice) return '';
                        const pct = distTotal ? decimal.format((val / distTotal) * 100) : '0';
                        const dotColor = cfg.colors[slice.colorKey];
                        return `<div class="px-3 py-2 d-flex align-items-center gap-2">
                            <span class="rounded-circle flex-shrink-0" style="width:10px;height:10px;background:${escape(dotColor)}"></span>
                            <div>
                                <div class="fw-medium">${escape(slice.label)}</div>
                                <div class="small">${number.format(val)} absensi (${escape(pct)}%)</div>
                            </div>
                        </div>`;
                    },
                },
                grid: { padding: { top: 8 } },
                plotOptions: {
                    pie: {
                        donut: {
                            size: '75%',
                            labels: {
                                show: true,
                                value: {
                                    fontSize: '24px',
                                    fontFamily,
                                    color: headingColor,
                                    fontWeight: 500,
                                    offsetY: -18,
                                    formatter: (val) => number.format(Number(val)),
                                },
                                name: {
                                    offsetY: 24,
                                    fontFamily,
                                    color: legendColor,
                                },
                                total: {
                                    show: true,
                                    fontSize: '14px',
                                    fontFamily,
                                    color: legendColor,
                                    label: 'Total absensi',
                                    formatter: () => number.format(distTotal),
                                },
                            },
                        },
                    },
                },
                responsive: [
                    {
                        breakpoint: 480,
                        options: { chart: { height: 280 } },
                    },
                ],
            });
        }
    }

    function renderMonitorTable(operations) {
        const activeRows = operations.active_sessions || [];
        const recentRows = operations.recent_sessions || [];

        setText(panel, '[data-table-count="active"]', number.format(activeRows.length));
        setText(panel, '[data-table-count="recent"]', number.format(recentRows.length));

        if (!userPickedTableMode) {
            tableMode = activeRows.length > 0 || recentRows.length === 0 ? 'active' : 'recent';
        }
        syncTableModeButtons();

        const rows = tableMode === 'active' ? activeRows : recentRows;
        setText(
            panel,
            '[data-table-subtitle]',
            tableMode === 'active'
                ? activeRows.length > 0
                    ? `${number.format(activeRows.length)} driver sedang bertugas saat ini`
                    : 'Saat ini tidak ada driver yang sedang bertugas'
                : `${number.format(recentRows.length)} absensi terbaru pada ${operations.range_label.toLowerCase()}`,
        );

        const tableEl = panel.querySelector('.dt-route-vehicles');
        if (!tableEl || typeof window.DataTable !== 'function') return;

        if (monitorTable) {
            monitorTable.clear().rows.add(rows).draw(false);
            const { page, pages } = monitorTable.page.info();
            if (pages && page >= pages) monitorTable.page('last').draw('page');
            return;
        }

        monitorTable = new window.DataTable(tableEl, {
            data: rows,
            columns: [
                templateTableControl,
                {
                    data: 'driver_name',
                    responsivePriority: 1,
                    render: (data, type, row) => {
                        const vehicleMeta = [row.plate_number, row.vehicle_label].filter(Boolean).join(' · ') || row.driver_nik;
                        if (type !== 'display') return `${row.driver_name} ${vehicleMeta}`;
                        const href = detailUrlTemplate
                            ? detailUrlTemplate.replace('__id__', encodeURIComponent(row.id))
                            : '#';
                        return `
                            <div class="d-flex justify-content-start align-items-center user-name">
                                <div class="avatar-wrapper">
                                    <div class="avatar me-4">
                                        <span class="avatar-initial rounded-circle bg-label-secondary">
                                            <i class="icon-base ti tabler-car icon-lg" aria-hidden="true"></i>
                                        </span>
                                    </div>
                                </div>
                                <div class="d-flex flex-column">
                                    <a class="text-heading text-nowrap fw-medium" href="${escape(href)}">${escape(row.driver_name)}</a>
                                    <small class="text-body-secondary text-nowrap">${escape(vehicleMeta)}</small>
                                </div>
                            </div>
                        `;
                    },
                },
                {
                    data: 'clock_in_location',
                    render: (data, type, row) => {
                        const time = `${formatShortDate(row.service_date)} · ${portalTime(row.clock_in_at)} WIB`;
                        const location = row.clock_in_location || '—';
                        if (type !== 'display') return `${location} ${time}`;
                        return `
                            <div class="text-body">
                                <span class="d-block">${escape(location)}</span>
                                <small class="text-body-secondary">${escape(time)}</small>
                            </div>
                        `;
                    },
                },
                {
                    data: 'destination_type',
                    render: (data, type, row) => {
                        if (!row.destination_type && row.status !== 'completed') {
                            return type === 'display'
                                ? '<span class="text-body-secondary">Belum ditentukan</span>'
                                : 'Belum ditentukan';
                        }
                        const actor =
                            row.clock_out_by ||
                            (row.destination_type === 'AST'
                                ? 'Security'
                                : row.destination_type === 'MESS'
                                  ? 'User'
                                  : 'Selesai');
                        const sub = row.clock_out_at
                            ? [row.destination_type, `${portalTime(row.clock_out_at)} WIB`].filter(Boolean).join(' · ')
                            : row.destination_type || '—';
                        if (type !== 'display') return `${actor} ${sub}`;
                        return `
                            <div class="text-body">
                                <span class="d-block">${escape(actor)}</span>
                                <small class="text-body-secondary">${escape(sub)}</small>
                            </div>
                        `;
                    },
                },
                {
                    data: 'status',
                    render: (data, type, row) => {
                        const statusMap = {
                            working: { title: 'Sedang bertugas', cls: 'bg-label-primary' },
                            waiting_security: { title: 'Menunggu Security', cls: 'bg-label-warning' },
                            waiting_user: { title: 'Menunggu User', cls: 'bg-label-info' },
                            completed: { title: 'Selesai', cls: 'bg-label-success' },
                        };
                        const info = statusMap[row.status] || statusMap.working;
                        if (type !== 'display') return info.title;
                        return `<span class="badge rounded ${info.cls}">${info.title}</span>`;
                    },
                },
                {
                    data: 'duration_minutes',
                    render: (data, type, row) => {
                        const durationText = compactDuration(row.duration_minutes);
                        if (type !== 'display') return row.duration_minutes;
                        const progress = Math.max(0, Math.min(100, Number(row.progress_percent || 0)));
                        const barClass = row.status === 'completed' ? 'bg-success' : 'bg-primary';
                        return `
                            <div class="d-flex align-items-center">
                                <div class="progress w-100" style="height: 8px;">
                                    <div
                                        class="progress-bar ${barClass}"
                                        role="progressbar"
                                        style="width: ${progress}%"
                                        aria-valuenow="${progress}"
                                        aria-valuemin="0"
                                        aria-valuemax="100">
                                    </div>
                                </div>
                                <div class="text-body text-nowrap ms-3">${escape(durationText)}</div>
                            </div>
                        `;
                    },
                },
                {
                    data: 'id',
                    className: 'all',
                    orderable: false,
                    searchable: false,
                    render: (id, type) => {
                        if (type !== 'display' || !detailUrlTemplate) return '';
                        const href = detailUrlTemplate.replace('__id__', encodeURIComponent(id));
                        return `<a class="btn btn-sm btn-label-primary" href="${escape(href)}">Detail</a>`;
                    },
                },
            ],
            ordering: false,
            pageLength: 5,
            layout: {
                topStart: {
                    rowClass: 'row m-3 my-0 justify-content-between',
                    features: [],
                },
                topEnd: {
                    features: [{ search: { placeholder: 'Cari driver atau pelat', text: '_INPUT_' } }],
                },
                bottomStart: {
                    rowClass: 'row mx-3 justify-content-between',
                    features: ['info'],
                },
                bottomEnd: 'paging',
            },
            language: {
                ...templateTableLanguage,
                emptyTable: 'Belum ada data absensi untuk ditampilkan',
                zeroRecords: 'Driver atau kendaraan tidak ditemukan',
            },
            responsive: templateTableResponsive((row) => row.driver_name),
            initComplete: () => normalizeTemplateTable(panel),
            drawCallback: () => normalizeTemplateTable(panel),
        });
    }

    async function load(showFullSkeleton = false) {
        if (busy) return;
        busy = true;
        panel.setAttribute('aria-busy', 'true');
        setControlsBusy(true);
        if (showFullSkeleton) show('loading');

        try {
            const url = hasAttendance
                ? `${panel.dataset.url}?range=${encodeURIComponent(selectedRange)}`
                : panel.dataset.url;
            const { data } = await http.get(url);
            const summary = data.data;

            setText(
                panel,
                '[data-overview-updated]',
                `Diperbarui ${portalTime(summary.updated_at)} WIB`,
            );

            show('ready');

            if (hasAttendance && summary.operations) {
                latestOperations = summary.operations;
                syncRangeButtons();
                renderKpis(summary, summary.operations);
                renderTopDrivers(summary.operations);
                renderTopLocations(summary.operations);
                renderRoutes(summary.operations);
                renderMonitorTable(summary.operations);
                await renderCharts(summary.operations);
            } else {
                renderMasterFallback(summary);
            }
        } catch (error) {
            setText(panel, '[data-summary-error]', apiMessage(error));
            show('error');
        } finally {
            busy = false;
            panel.setAttribute('aria-busy', 'false');
            setControlsBusy(false);
        }
    }

    panel.querySelector('[data-summary-retry]')?.addEventListener('click', () => void load(true));
    panel.querySelectorAll('[data-overview-refresh]').forEach((button) => {
        button.addEventListener('click', () => void load(false));
    });
    panel.querySelectorAll('[data-overview-range]').forEach((button) => {
        button.addEventListener('click', () => {
            const nextRange = button.dataset.overviewRange;
            if (!nextRange || nextRange === selectedRange) return;
            selectedRange = nextRange;
            userPickedTableMode = false;
            userPickedRouteTab = false;
            syncRangeButtons();
            void load(false);
        });
    });
    panel.querySelectorAll('button[data-table-mode]').forEach((button) => {
        button.addEventListener('click', () => {
            const nextMode = button.dataset.tableMode;
            if (!nextMode || nextMode === tableMode || !latestOperations) return;
            tableMode = nextMode;
            userPickedTableMode = true;
            renderMonitorTable(latestOperations);
        });
    });
    panel.querySelectorAll('[data-bs-toggle="tab"]').forEach((tabButton) => {
        tabButton.addEventListener('click', () => {
            userPickedRouteTab = true;
        });
    });

    document.addEventListener('drivehub:theme-changed', () => {
        if (!hasAttendance || !latestOperations || panel.querySelector('[data-summary-state="ready"]').hidden) {
            return;
        }
        cancelAnimationFrame(themeFrame);
        themeFrame = requestAnimationFrame(() => {
            void renderCharts(latestOperations);
        });
    });

    await load(true);
}
