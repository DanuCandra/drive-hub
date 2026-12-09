import { http, apiMessage } from './services/http';
import { portalDuration } from './lib/mobile-portal';
import analyticsIllustration from '../views/template/full-version/assets/img/illustrations/card-website-analytics-1.png?url';
import '../views/template/full-version/assets/vendor/libs/apex-charts/apex-charts.css';
import '../views/template/full-version/assets/vendor/libs/swiper/swiper.css';
import '../views/template/full-version/assets/vendor/css/pages/cards-advance.css';

const number = new Intl.NumberFormat('id-ID');
const dayLabel = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    timeZone: 'Asia/Jakarta',
});
const weekdayLabel = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
    timeZone: 'Asia/Jakarta',
});
const localDay = (day) => new Date(day + 'T12:00:00+07:00');
const dateLabel = (day) => dayLabel.format(localDay(day));

function visible(element, show) {
    element.hidden = !show;
    element.classList.toggle('d-none', !show);
}

function renderAccessibleValues(list, labels) {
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
    panel.querySelector('[data-overview-illustration]').src = analyticsIllustration;
    const hasAttendance = panel.hasAttribute('data-summary-operations');
    const cards = [...panel.querySelectorAll('[data-summary-value]')];
    let busy = false;
    let charts = [];
    let latestOperations = null;
    let themeFrame = 0;

    function show(state) {
        panel.querySelectorAll('[data-summary-state]').forEach((element) => {
            visible(element, element.dataset.summaryState === state);
        });
    }

    async function renderAnalytics({ days, open_sessions: open }) {
        const today = days.at(-1);
        const progress = panel.querySelector('[data-today-progress]');
        const percent = today.started ? Math.round((100 * today.completed) / today.started) : 0;
        visible(progress, today.started > 0);
        progress.setAttribute('aria-valuenow', String(percent));
        panel.querySelector('[data-completed-segment]').style.width = `${percent}%`;

        const previous = panel.querySelector('[data-overview-previous]');
        previous.textContent = `${number.format(open.previous_days)} dari hari sebelumnya`;
        visible(previous, open.previous_days > 0);
        panel.querySelector('[data-overview-dates]').textContent =
            `${dateLabel(days[0].date)} – ${dateLabel(today.date)}`;

        const hasTrend = days.some((day) => day.started > 0);
        const hasHours = days.some((day) => day.minutes !== null);
        visible(panel.querySelector('[data-hours-empty]'), !hasHours);
        visible(panel.querySelector('[data-trend-empty]'), !hasTrend);
        visible(panel.querySelector('[data-trend-breakdown]'), hasTrend);
        visible(panel.querySelector('[data-session-empty]'), !open.total);

        const waiting = open.waiting_user + open.waiting_security;
        const waitingRate = open.total ? Math.round((100 * waiting) / open.total) : 0;
        panel.querySelector('[data-session-ratio]').textContent = open.total
            ? `${number.format(waitingRate)}% sesi terbuka menunggu Clock Out`
            : '';
        renderAccessibleValues(
            panel.querySelector('[data-hours-values]'),
            hasHours
                ? days.map((day) => `${dateLabel(day.date)} · ${portalDuration(day.minutes ?? 0)}`)
                : [],
        );
        renderAccessibleValues(
            panel.querySelector('[data-trend-values]'),
            hasTrend
                ? days.map(
                      (day) =>
                          `${dateLabel(day.date)} · ${day.started} dimulai, ${day.completed} selesai`,
                  )
                : [],
        );

        const theme = getComputedStyle(panel);
        const color = (key) => theme.getPropertyValue('--bs-' + key).trim();
        const fontFamily = theme.fontFamily;
        const chart = {
            fontFamily,
            animations: { enabled: !matchMedia('(prefers-reduced-motion: reduce)').matches },
        };
        const tooltip = { theme: document.documentElement.dataset.bsTheme };

        charts.forEach((item) => item.destroy());
        charts = [];

        const nextCharts = [];

        // Average Daily Sales from Vuexy Analytics.
        if (hasHours && window.ApexCharts) {
            nextCharts.push(
                new window.ApexCharts(document.getElementById('averageDailySales'), {
                    chart: {
                        ...chart,
                        height: 105,
                        type: 'area',
                        toolbar: { show: false },
                        sparkline: { enabled: true },
                    },
                    markers: { colors: 'transparent', strokeColors: 'transparent' },
                    grid: { show: false },
                    colors: [color('success')],
                    fill: {
                        type: 'gradient',
                        gradient: {
                            shadeIntensity: 1,
                            opacityFrom: 0.4,
                            gradientToColors: [color('body-bg')],
                            opacityTo: 0.1,
                            stops: [0, 100],
                        },
                    },
                    dataLabels: { enabled: false },
                    stroke: { width: 2, curve: 'smooth' },
                    series: [{ name: 'Waktu kerja', data: days.map((day) => day.minutes ?? 0) }],
                    xaxis: { categories: days.map((day) => dateLabel(day.date)) },
                    yaxis: { min: 0, show: false },
                    tooltip: { ...tooltip, y: { formatter: portalDuration } },
                }),
            );
        }

        // Earning Reports from Vuexy Analytics.
        if (hasTrend && window.ApexCharts) {
            nextCharts.push(
                new window.ApexCharts(document.getElementById('weeklyEarningReports'), {
                    chart: {
                        ...chart,
                        height: 161,
                        parentHeightOffset: 0,
                        type: 'bar',
                        toolbar: { show: false },
                    },
                    plotOptions: {
                        bar: {
                            barHeight: '60%',
                            columnWidth: '38%',
                            borderRadius: 4,
                            distributed: true,
                        },
                    },
                    grid: { show: false, padding: { top: -18, bottom: 0, left: -10, right: -10 } },
                    colors: days.map((day) =>
                        color(day === today ? 'primary' : 'primary-border-subtle'),
                    ),
                    dataLabels: { enabled: false },
                    series: [{ name: 'Sesi dimulai', data: days.map((day) => day.started) }],
                    legend: { show: false },
                    xaxis: {
                        categories: days.map((day) => weekdayLabel.format(localDay(day.date))),
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                        labels: {
                            style: {
                                colors: color('secondary-color'),
                                fontSize: '13px',
                                fontFamily,
                            },
                        },
                    },
                    yaxis: { min: 0, show: false },
                    tooltip: {
                        ...tooltip,
                        x: {
                            formatter: (value, options) => {
                                const day = days[options?.dataPointIndex];
                                return day ? dateLabel(day.date) : value;
                            },
                        },
                    },
                    states: {
                        hover: { filter: { type: 'none' } },
                        active: { filter: { type: 'none' } },
                    },
                }),
            );
        }

        // Support Tracker from Vuexy Analytics.
        if (open.total && window.ApexCharts) {
            nextCharts.push(
                new window.ApexCharts(document.getElementById('supportTracker'), {
                    series: [waitingRate],
                    labels: ['Menunggu Clock Out'],
                    chart: { ...chart, height: 230, type: 'radialBar' },
                    plotOptions: {
                        radialBar: {
                            offsetY: 10,
                            startAngle: -140,
                            endAngle: 130,
                            hollow: { size: '65%' },
                            track: { background: color('border-color'), strokeWidth: '100%' },
                            dataLabels: {
                                name: {
                                    offsetY: -15,
                                    color: color('secondary-color'),
                                    fontSize: '11px',
                                    fontWeight: 400,
                                    fontFamily,
                                },
                                value: {
                                    offsetY: 9,
                                    color: color('heading-color'),
                                    fontSize: '28px',
                                    fontWeight: 400,
                                    fontFamily,
                                },
                            },
                        },
                    },
                    colors: [color('primary')],
                    fill: {
                        type: 'gradient',
                        gradient: {
                            shadeIntensity: 0.5,
                            gradientToColors: [color('primary')],
                            inverseColors: true,
                            opacityFrom: 1,
                            opacityTo: 0.6,
                            stops: [30, 70, 100],
                        },
                    },
                    stroke: { dashArray: 10 },
                    grid: { padding: { top: -20, bottom: 5 } },
                }),
            );
        }
        charts = nextCharts;
        await Promise.all(nextCharts.map((item) => item.render()));
    }

    async function load() {
        if (busy) return;
        busy = true;
        latestOperations = null;
        panel.setAttribute('aria-busy', 'true');
        show('loading');
        try {
            const { data: response } = await http.get(panel.dataset.url);
            const { operations, ...counts } = response.data;
            if (hasAttendance) {
                if (!operations) throw new Error('Akses data absensi berubah. Muat ulang halaman.');
                const { days, open_sessions: open, work_minutes: work } = operations;
                const today = days.at(-1);
                const started = days.reduce((sum, day) => sum + day.started, 0);
                const completed = days.reduce((sum, day) => sum + day.completed, 0);
                Object.assign(counts, open, {
                    open_sessions: open.total,
                    started_today: today.started,
                    completed_today: today.completed,
                    open_today: today.started - today.completed,
                    work_hours: Math.floor(work / 60),
                    work_remainder: work % 60,
                    started_week: started,
                    completed_week: completed,
                    open_week: started - completed,
                });
                if (started || open.total || days.some((day) => day.minutes !== null)) {
                    await loadChart();
                }
            }
            for (const card of cards)
                card.textContent = number.format(counts[card.dataset.summaryValue]);
            show('ready');
            if (hasAttendance) {
                latestOperations = operations;
                await renderAnalytics(operations);
            }
        } catch (error) {
            panel.querySelector('[data-summary-error]').textContent = apiMessage(error);
            show('error');
        } finally {
            busy = false;
            panel.setAttribute('aria-busy', 'false');
        }
    }

    document.addEventListener('drivehub:theme-changed', () => {
        if (!hasAttendance || !latestOperations || busy) return;
        cancelAnimationFrame(themeFrame);
        themeFrame = requestAnimationFrame(() => {
            if (!latestOperations || busy) return;
            void renderAnalytics(latestOperations);
        });
    });

    panel.querySelector('[data-summary-retry]').addEventListener('click', load);
    await load();
}
