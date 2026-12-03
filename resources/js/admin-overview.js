import { http, apiMessage } from './services/http';
import { comparisonBadge } from './admin-return-comparison';
import {
    escapeTableText as escape,
    normalizeTemplateTable,
    templateTableControl,
    templateTableLanguage,
    templateTableLayout,
    templateTableResponsive,
} from './admin-datatables';
import '../views/template/full-version/assets/vendor/libs/apex-charts/apex-charts.css';
import '../views/template/full-version/assets/vendor/css/pages/app-logistics-dashboard.css';

const number = new Intl.NumberFormat('id-ID');
const hours = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });
const dayLabel = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    timeZone: 'Asia/Jakarta',
});
const dateLabel = (day) => dayLabel.format(new Date(day + 'T12:00:00+07:00'));
const duration = (minutes) =>
    `${number.format(Math.floor(minutes / 60))} jam ${minutes % 60} menit`;

export async function initializeOverview(loadAssets) {
    const panel = document.getElementById('admin-summary');
    const retry = panel.querySelector('[data-summary-retry]');
    const cards = [...panel.querySelectorAll('[data-summary-value]')];
    const hasAttendance = Boolean(panel.dataset.attendanceUrl);
    let busy = false;
    let workChart;
    let reviewChart;
    let table;

    function show(state) {
        panel.querySelectorAll('[data-summary-state]').forEach((element) => {
            const active = element.dataset.summaryState === state;
            element.hidden = !active;
            element.classList.toggle('d-none', !active);
        });
    }

    async function renderChart(days) {
        const container = document.getElementById('shipmentStatisticsChart');
        const empty = document.getElementById('overview-work-empty');
        const accessibleValues = document.getElementById('overview-work-values');
        const recorded = days.filter((day) => day.minutes !== null);
        const hasData = recorded.length > 0;
        const total = recorded.reduce((sum, day) => sum + day.minutes, 0);
        workChart?.destroy();
        workChart = undefined;
        empty.hidden = hasData;
        empty.classList.toggle('d-none', hasData);
        document.getElementById('overview-work-total').textContent = hasData
            ? duration(total)
            : '—';
        accessibleValues.replaceChildren();
        if (!hasData) return;

        for (const day of days) {
            const row = document.createElement('li');
            row.textContent = `${dateLabel(day.date)} · ${day.minutes === null ? 'Belum ada catatan' : duration(day.minutes)}`;
            accessibleValues.append(row);
        }

        // Vuexy app-logistics-dashboard.js shipment statistics.
        const theme = getComputedStyle(panel);
        const color = (key) => theme.getPropertyValue('--bs-' + key).trim();
        const label = {
            colors: color('secondary-color'),
            fontSize: '13px',
            fontFamily: theme.fontFamily,
        };
        const average = Math.round(total / recorded.length);
        workChart = new window.ApexCharts(container, {
            series: [
                { name: 'Waktu kerja', type: 'column', data: days.map((day) => day.minutes) },
                { name: 'Rata-rata harian', type: 'line', data: days.map(() => average) },
            ],
            chart: {
                height: 320,
                type: 'line',
                stacked: false,
                parentHeightOffset: 0,
                toolbar: { show: false },
                zoom: { enabled: false },
                fontFamily: theme.fontFamily,
                animations: { enabled: !matchMedia('(prefers-reduced-motion: reduce)').matches },
            },
            markers: {
                size: [0, 4],
                colors: [color('body-bg')],
                strokeColors: color('primary'),
                hover: { size: 6 },
            },
            stroke: { curve: 'smooth', width: [0, 3], lineCap: 'round' },
            legend: {
                show: true,
                position: 'bottom',
                markers: { size: 4, strokeWidth: 0, shape: 'circle', offsetX: -3 },
                height: 40,
                itemMargin: { horizontal: 10, vertical: 0 },
                fontSize: '13px',
                fontFamily: theme.fontFamily,
                fontWeight: 400,
                labels: { colors: color('heading-color'), useSeriesColors: false },
                offsetY: 8,
            },
            grid: { strokeDashArray: 8, borderColor: color('border-color') },
            colors: [color('warning'), color('primary')],
            fill: { opacity: [1, 1] },
            plotOptions: { bar: { columnWidth: '30%', borderRadius: 4 } },
            dataLabels: { enabled: false },
            xaxis: {
                categories: days.map((day) => dateLabel(day.date)),
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: { style: label },
            },
            yaxis: {
                min: 0,
                tickAmount: 4,
                labels: {
                    formatter: (value) => `${hours.format(value / 60)} jam`,
                    style: label,
                },
            },
            tooltip: {
                theme: document.documentElement.dataset.bsTheme,
                y: { formatter: duration },
            },
            responsive: [
                {
                    breakpoint: 480,
                    options: { chart: { height: 270 }, legend: { height: 58, offsetY: 4 } },
                },
            ],
        });
        await workChart.render();
    }

    async function renderReviewChart(operations) {
        const container = document.getElementById('deliveryExceptionsChart');
        const empty = document.getElementById('overview-review-empty');
        const accessibleValues = document.getElementById('overview-review-values');
        const items = [
            { name: 'Absen awal', value: operations.early_pending, tone: 'warning' },
            { name: 'Pulang', value: operations.return_attention, tone: 'danger' },
        ];
        const total = items.reduce((sum, item) => sum + item.value, 0);
        reviewChart?.destroy();
        reviewChart = undefined;
        accessibleValues.replaceChildren();
        empty.hidden = total > 0;
        empty.classList.toggle('d-none', total > 0);
        if (!total) return;

        for (const item of items) {
            const row = document.createElement('li');
            row.textContent = `${item.name} · ${number.format(item.value)}`;
            accessibleValues.append(row);
        }

        // Vuexy app-logistics-dashboard.js delivery exceptions.
        const theme = getComputedStyle(panel);
        const color = (key) => theme.getPropertyValue('--bs-' + key).trim();
        reviewChart = new window.ApexCharts(container, {
            chart: {
                height: 300,
                parentHeightOffset: 0,
                type: 'donut',
                fontFamily: theme.fontFamily,
                animations: { enabled: !matchMedia('(prefers-reduced-motion: reduce)').matches },
            },
            labels: items.map((item) => item.name),
            series: items.map((item) => item.value),
            colors: items.map((item) => color(item.tone)),
            stroke: { width: 0 },
            dataLabels: { enabled: false },
            legend: {
                show: true,
                position: 'bottom',
                offsetY: 12,
                markers: { size: 4, offsetX: -3 },
                itemMargin: { horizontal: 9, vertical: 3 },
                fontSize: '13px',
                fontFamily: theme.fontFamily,
                labels: { colors: color('heading-color'), useSeriesColors: false },
            },
            tooltip: { theme: document.documentElement.dataset.bsTheme },
            grid: { padding: { top: 15 } },
            plotOptions: {
                pie: {
                    donut: {
                        size: '77%',
                        labels: {
                            show: true,
                            value: {
                                fontSize: '24px',
                                fontFamily: theme.fontFamily,
                                color: color('heading-color'),
                                fontWeight: 500,
                                offsetY: -16,
                            },
                            name: { offsetY: 24, fontFamily: theme.fontFamily },
                            total: {
                                show: true,
                                fontSize: '13px',
                                fontFamily: theme.fontFamily,
                                color: color('secondary-color'),
                                label: 'Pemeriksaan',
                                formatter: () => number.format(total),
                            },
                        },
                    },
                },
            },
        });
        await reviewChart.render();
    }

    function renderAttention(operations) {
        const rows = operations.attention_items;
        document.getElementById('overview-attention-period').textContent =
            operations.attention_total > rows.length
                ? `${rows.length} terbaru dari ${operations.attention_total} absensi · 7 hari terakhir`
                : '7 hari terakhir';
        if (table) {
            table.clear().rows.add(rows).draw();
            return;
        }
        table = new window.DataTable('#overview-attention-table', {
            data: rows,
            pageLength: 5,
            order: [[1, 'desc']],
            columns: [
                templateTableControl,
                {
                    data: 'date',
                    render: (value, type) =>
                        type === 'display' ? escape(dateLabel(value)) : value,
                },
                {
                    data: 'driver',
                    className: 'all',
                    render: (value, type) =>
                        type === 'display'
                            ? `<span class="text-heading fw-medium">${escape(value)}</span>`
                            : value,
                },
                {
                    data: null,
                    orderable: false,
                    render: (row, type) => {
                        if (type !== 'display') return '';
                        const early = row.early_pending
                            ? '<span class="badge bg-label-warning">Absen awal</span>'
                            : '';
                        const returning = row.return_comparison
                            ? comparisonBadge(row.return_comparison)
                            : '';
                        return `<div class="d-flex align-items-start flex-wrap gap-2">${early}${returning ? `<div>${returning}</div>` : ''}</div>`;
                    },
                },
                {
                    data: 'id',
                    className: 'all',
                    orderable: false,
                    searchable: false,
                    render: (id, type) =>
                        type === 'display'
                            ? `<a class="btn btn-sm btn-label-primary" href="${escape(panel.dataset.attendanceUrl.replace('__id__', encodeURIComponent(id)))}">Detail</a>`
                            : id,
                },
            ],
            responsive: templateTableResponsive((row) => row.driver),
            layout: {
                ...templateTableLayout('Cari Driver'),
                topStart: null,
            },
            language: {
                ...templateTableLanguage,
                emptyTable: 'Tidak ada absensi yang perlu ditinjau.',
                zeroRecords: 'Driver tidak ditemukan.',
            },
            drawCallback: () => normalizeTemplateTable(panel),
        });
    }

    async function load() {
        if (busy) return;
        busy = true;
        panel.setAttribute('aria-busy', 'true');
        show('loading');
        try {
            const { data: response } = await http.get(panel.dataset.url);
            const summary = response.data;
            const operations = summary?.operations;
            const counts = hasAttendance ? operations : summary;
            if (
                !counts ||
                !cards.every((card) => Number.isInteger(counts[card.dataset.summaryValue]))
            ) {
                throw new Error('Ringkasan belum dapat dimuat. Coba lagi.');
            }
            if (hasAttendance) {
                await loadAssets({
                    chart:
                        operations.days.some((day) => day.minutes !== null) ||
                        operations.early_pending > 0 ||
                        operations.return_attention > 0,
                    table: true,
                });
            }
            for (const card of cards) {
                card.textContent = number.format(counts[card.dataset.summaryValue]);
            }
            show('ready');
            if (hasAttendance) {
                await Promise.all([renderChart(operations.days), renderReviewChart(operations)]);
                renderAttention(operations);
            }
        } catch (error) {
            panel.querySelector('[data-summary-error]').textContent = apiMessage(error);
            show('error');
        } finally {
            busy = false;
            panel.setAttribute('aria-busy', 'false');
        }
    }

    retry.addEventListener('click', () => void load());
    await load();
}
