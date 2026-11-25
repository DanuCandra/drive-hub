<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        points: { label: string; primary: number; secondary?: number }[];
        primaryLabel: string;
        secondaryLabel?: string;
        unit?: string;
        variant?: 'line' | 'bar';
    }>(),
    { unit: '', variant: 'line' },
);

const root = useTemplateRef<HTMLElement>('root');
const plot = useTemplateRef<HTMLElement>('plot');
const dimensions = ref({ width: 600, height: 228 });
const primaryVisible = ref(true);
const secondaryVisible = ref(true);
const hoveredIndex = ref<number | null>(null);
const focusedIndex = ref<number | null>(null);
const pinnedIndex = ref<number | null>(null);
const numberFormatter = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
let resizeObserver: ResizeObserver | undefined;

const hasSecondary = computed(
    () =>
        Boolean(props.secondaryLabel) &&
        props.points.some((point) => point.secondary !== undefined),
);
const hasVisibleSeries = computed(
    () => primaryVisible.value || (hasSecondary.value && secondaryVisible.value),
);
const activeIndex = computed(() => hoveredIndex.value ?? focusedIndex.value ?? pinnedIndex.value);
const activePoint = computed(() =>
    activeIndex.value === null ? undefined : props.points[activeIndex.value],
);
const chartMaximum = computed(() => {
    const values = props.points.flatMap((point) => [point.primary, point.secondary ?? 0]);
    const maximum = Math.max(1, ...values.filter(Number.isFinite));
    const magnitude = 10 ** Math.floor(Math.log10(maximum));
    const step = [1, 2, 2.5, 5, 10].find((value) => value * magnitude >= maximum) ?? 10;

    return step * magnitude;
});
const chartBottom = computed(() => dimensions.value.height - 28);
const grid = computed(() =>
    Array.from({ length: 5 }, (_, index) => {
        const value = (chartMaximum.value * index) / 4;

        return { value, y: pointY(value) };
    }),
);
const positionedPoints = computed(() =>
    props.points.map((point, index) => ({
        ...point,
        x: pointX(index),
        primaryY: pointY(point.primary),
        secondaryY: point.secondary === undefined ? undefined : pointY(point.secondary),
    })),
);
const primaryPath = computed(() =>
    positionedPoints.value
        .map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x} ${point.primaryY}`)
        .join(' '),
);
const secondaryPaths = computed(() => {
    let startsSegment = true;

    return positionedPoints.value
        .map((point) => {
            if (point.secondaryY === undefined) {
                startsSegment = true;

                return '';
            }

            const command = startsSegment ? 'M' : 'L';
            startsSegment = false;

            return `${command} ${point.x} ${point.secondaryY}`;
        })
        .join(' ');
});
const primaryArea = computed(() => {
    const first = positionedPoints.value[0];
    const last = positionedPoints.value.at(-1);

    return first && last
        ? `${primaryPath.value} L ${last.x} ${chartBottom.value} L ${first.x} ${chartBottom.value} Z`
        : '';
});
const barWidth = computed(() =>
    Math.min(24, Math.max(8, (dimensions.value.width - 56) / Math.max(props.points.length, 1) / 4)),
);
const tooltipLeft = computed(() => {
    const x = activeIndex.value === null ? 0 : pointX(activeIndex.value);

    return `${Math.max(4, Math.min(x - 84, dimensions.value.width - 172))}px`;
});

function formatValue(value: number): string {
    return numberFormatter.format(value);
}

function pointX(index: number): number {
    const groupHalfWidth = hasSecondary.value ? barWidth.value + 2 : barWidth.value / 2;
    const inset = props.variant === 'bar' ? groupHalfWidth + 8 : 0;
    const start = 40 + inset;
    const availableWidth = dimensions.value.width - 56 - inset * 2;

    return props.points.length === 1
        ? start + availableWidth / 2
        : start + (index * availableWidth) / Math.max(props.points.length - 1, 1);
}

function pointY(value: number): number {
    return chartBottom.value - (value / chartMaximum.value) * (chartBottom.value - 24);
}

function pointLabel(index: number): string {
    const point = props.points[index];

    if (!point) {
        return '';
    }

    const values = [point.label];

    if (primaryVisible.value) {
        values.push(`${props.primaryLabel}: ${formatValue(point.primary)} ${props.unit}`);
    }

    if (hasSecondary.value && secondaryVisible.value && point.secondary !== undefined) {
        values.push(`${props.secondaryLabel}: ${formatValue(point.secondary)} ${props.unit}`);
    }

    return values.join(', ');
}

function clearSelection(): void {
    hoveredIndex.value = null;
    focusedIndex.value = null;
    pinnedIndex.value = null;
}

function onPointKeydown(event: KeyboardEvent, index: number): void {
    if (event.key === 'Escape') {
        event.preventDefault();
        clearSelection();

        return;
    }

    const nextIndex = {
        ArrowLeft: Math.max(0, index - 1),
        ArrowRight: Math.min(props.points.length - 1, index + 1),
        Home: 0,
        End: props.points.length - 1,
    }[event.key];

    if (nextIndex === undefined) {
        return;
    }

    event.preventDefault();
    const button = event.currentTarget as HTMLButtonElement;
    button.parentElement?.querySelectorAll<HTMLButtonElement>('button')[nextIndex]?.focus();
}

function onDocumentPointerdown(event: PointerEvent): void {
    if (event.target instanceof Node && !root.value?.contains(event.target)) {
        clearSelection();
    }
}

watch([primaryVisible, secondaryVisible, () => props.points], clearSelection);

onMounted(() => {
    if (plot.value) {
        resizeObserver = new ResizeObserver(([entry]) => {
            if (entry && entry.contentRect.width > 0) {
                dimensions.value = {
                    width: entry.contentRect.width,
                    height: entry.contentRect.height,
                };
            }
        });
        resizeObserver.observe(plot.value);
    }

    document.addEventListener('pointerdown', onDocumentPointerdown);
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    document.removeEventListener('pointerdown', onDocumentPointerdown);
});
</script>

<template>
    <figure ref="root" class="admin-trend">
        <div class="admin-trend__legend" role="group" aria-label="Seri grafik">
            <button
                type="button"
                class="admin-trend__legend-button"
                :aria-pressed="primaryVisible"
                :title="`${primaryVisible ? 'Sembunyikan' : 'Tampilkan'} ${primaryLabel}`"
                @click="primaryVisible = !primaryVisible"
            >
                <span class="admin-trend__key" aria-hidden="true" />
                {{ primaryLabel }}
            </button>
            <button
                v-if="hasSecondary"
                type="button"
                class="admin-trend__legend-button"
                :aria-pressed="secondaryVisible"
                :title="`${secondaryVisible ? 'Sembunyikan' : 'Tampilkan'} ${secondaryLabel}`"
                @click="secondaryVisible = !secondaryVisible"
            >
                <span class="admin-trend__key admin-trend__key--secondary" aria-hidden="true" />
                {{ secondaryLabel }}
            </button>
            <span v-if="unit" class="admin-trend__unit">{{ unit }}</span>
        </div>

        <div ref="plot" class="admin-trend__plot">
            <svg
                :viewBox="`0 0 ${dimensions.width} ${dimensions.height}`"
                class="admin-trend__svg"
                aria-hidden="true"
            >
                <g v-for="tick in grid" :key="tick.value" class="admin-trend__grid">
                    <line :x1="40" :x2="dimensions.width - 16" :y1="tick.y" :y2="tick.y" />
                    <text x="0" :y="tick.y + 4">{{ formatValue(tick.value) }}</text>
                </g>

                <template v-if="hasVisibleSeries && variant === 'line'">
                    <path v-if="primaryVisible" :d="primaryArea" class="admin-trend__area" />
                    <path v-if="primaryVisible" :d="primaryPath" class="admin-trend__line" />
                    <path
                        v-if="hasSecondary && secondaryVisible"
                        :d="secondaryPaths"
                        class="admin-trend__line admin-trend__line--secondary"
                    />
                    <g v-for="(point, index) in positionedPoints" :key="index">
                        <circle
                            v-if="primaryVisible"
                            :cx="point.x"
                            :cy="point.primaryY"
                            r="3.5"
                            class="admin-trend__dot"
                        />
                        <rect
                            v-if="
                                hasSecondary && secondaryVisible && point.secondaryY !== undefined
                            "
                            :x="point.x - 3"
                            :y="point.secondaryY - 3"
                            width="6"
                            height="6"
                            rx="1"
                            class="admin-trend__dot admin-trend__dot--secondary"
                        />
                    </g>
                </template>

                <template v-else-if="hasVisibleSeries && variant === 'bar'">
                    <g v-for="(point, index) in positionedPoints" :key="index">
                        <rect
                            v-if="primaryVisible"
                            :x="
                                point.x -
                                (hasSecondary && secondaryVisible ? barWidth + 2 : barWidth / 2)
                            "
                            :y="point.primaryY"
                            :width="barWidth"
                            :height="Math.max(0, chartBottom - point.primaryY)"
                            rx="3"
                            class="admin-trend__bar"
                        />
                        <rect
                            v-if="
                                hasSecondary && secondaryVisible && point.secondaryY !== undefined
                            "
                            :x="point.x + (primaryVisible ? 2 : -barWidth / 2)"
                            :y="point.secondaryY"
                            :width="barWidth"
                            :height="Math.max(0, chartBottom - point.secondaryY)"
                            rx="3"
                            class="admin-trend__bar admin-trend__bar--secondary"
                        />
                    </g>
                </template>

                <line
                    v-if="activePoint && activeIndex !== null && hasVisibleSeries"
                    :x1="pointX(activeIndex)"
                    :x2="pointX(activeIndex)"
                    y1="16"
                    :y2="chartBottom"
                    class="admin-trend__cursor"
                />
                <g v-for="(point, index) in positionedPoints" :key="`label-${index}`">
                    <text
                        :x="point.x"
                        :y="dimensions.height - 3"
                        text-anchor="middle"
                        class="admin-trend__label"
                    >
                        {{ point.label }}
                    </text>
                </g>
            </svg>

            <div
                v-if="points.length && hasVisibleSeries"
                class="admin-trend__targets"
                :style="{ gridTemplateColumns: `repeat(${points.length}, minmax(0, 1fr))` }"
            >
                <button
                    v-for="(_, index) in points"
                    :key="index"
                    type="button"
                    class="admin-trend__target"
                    :aria-label="pointLabel(index)"
                    @pointerenter="hoveredIndex = index"
                    @pointerleave="hoveredIndex = null"
                    @focus="focusedIndex = index"
                    @blur="focusedIndex = null"
                    @click="pinnedIndex = index"
                    @keydown="onPointKeydown($event, index)"
                />
            </div>

            <div
                v-if="activePoint && hasVisibleSeries"
                class="admin-trend__tooltip"
                :style="{ left: tooltipLeft }"
                aria-hidden="true"
            >
                <strong>{{ activePoint.label }}</strong>
                <div v-if="primaryVisible">
                    <span>{{ primaryLabel }}</span>
                    <b>{{ formatValue(activePoint.primary) }} {{ unit }}</b>
                </div>
                <div v-if="hasSecondary && secondaryVisible && activePoint.secondary !== undefined">
                    <span>{{ secondaryLabel }}</span>
                    <b>{{ formatValue(activePoint.secondary) }} {{ unit }}</b>
                </div>
            </div>
            <p v-if="!points.length" class="admin-trend__empty">Belum ada data.</p>
            <p v-else-if="!hasVisibleSeries" class="admin-trend__empty">
                Pilih seri untuk melihat tren.
            </p>
        </div>

        <table class="admin-trend__sr-only">
            <caption>
                {{
                    primaryLabel
                }}{{
                    hasSecondary ? ` dan ${secondaryLabel}` : ''
                }}
                {{
                    unit ? `(${unit})` : ''
                }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">Hari</th>
                    <th scope="col">{{ primaryLabel }}</th>
                    <th v-if="hasSecondary" scope="col">{{ secondaryLabel }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(point, index) in points" :key="index">
                    <th scope="row">{{ point.label }}</th>
                    <td>{{ formatValue(point.primary) }}</td>
                    <td v-if="hasSecondary">
                        {{
                            point.secondary === undefined
                                ? 'Tidak ada data'
                                : formatValue(point.secondary)
                        }}
                    </td>
                </tr>
            </tbody>
        </table>
    </figure>
</template>

<style scoped>
.admin-trend {
    min-width: 0;
    margin: 0;
    color: var(--ds-navy);
    font-variant-numeric: tabular-nums;
}

.admin-trend__legend {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0 12px;
    margin-bottom: 8px;
}

.admin-trend__legend-button {
    display: inline-flex;
    min-width: 44px;
    min-height: 44px;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: 0;
    border-radius: 8px;
    padding: 8px 4px;
    background: transparent;
    color: var(--ds-navy);
    font-family: inherit;
    font-size: 12px;
    font-weight: 500;
    line-height: 1.4;
    cursor: pointer;
    touch-action: manipulation;
    transition: background-color var(--ds-duration) var(--ds-ease);
}

.admin-trend__legend-button:hover,
.admin-trend__legend-button:active {
    background: var(--ds-navy-soft);
}

.admin-trend__legend-button[aria-pressed='false'] {
    color: var(--ds-muted);
    text-decoration: line-through;
}

.admin-trend__key {
    width: 18px;
    border-top: 3px solid var(--ds-navy);
}

.admin-trend__key--secondary {
    border-top: 3px dashed var(--ds-coral);
}

.admin-trend__unit {
    margin-left: auto;
    color: var(--ds-muted);
    font-size: 12px;
}

.admin-trend__plot {
    position: relative;
    width: 100%;
    height: 200px;
}

.admin-trend__svg {
    display: block;
    width: 100%;
    height: 100%;
    overflow: visible;
    font-family: inherit;
    font-size: 12px;
}

.admin-trend__grid line {
    stroke: var(--ds-divider);
    stroke-width: 1;
    shape-rendering: crispEdges;
}

.admin-trend__grid text,
.admin-trend__label {
    fill: var(--ds-muted);
}

.admin-trend__area {
    fill: var(--ds-navy);
    fill-opacity: 0.055;
}

.admin-trend__line {
    fill: none;
    stroke: var(--ds-navy);
    stroke-width: 2.5;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.admin-trend__line--secondary {
    stroke: var(--ds-coral);
    stroke-dasharray: 5 5;
    stroke-width: 2;
}

.admin-trend__dot {
    fill: var(--ds-surface);
    stroke: var(--ds-navy);
    stroke-width: 2;
}

.admin-trend__dot--secondary {
    stroke: var(--ds-coral);
}

.admin-trend__bar {
    fill: var(--ds-navy);
}

.admin-trend__bar--secondary {
    fill: var(--ds-coral);
    fill-opacity: 0.7;
}

.admin-trend__cursor {
    stroke: var(--ds-muted);
    stroke-width: 1;
    stroke-dasharray: 3 4;
}

.admin-trend__targets {
    position: absolute;
    inset: 0;
    display: grid;
}

.admin-trend__target {
    min-width: 44px;
    min-height: 44px;
    border: 0;
    border-radius: 4px;
    padding: 0;
    background: transparent;
    cursor: crosshair;
    touch-action: manipulation;
}

.admin-trend__target:active {
    background: color-mix(in srgb, var(--ds-navy-soft) 35%, transparent);
}

.admin-trend__target:focus-visible {
    outline: 2px solid var(--ds-coral);
    outline-offset: -2px;
    box-shadow: none;
}

.admin-trend__tooltip {
    position: absolute;
    top: 8px;
    z-index: 1;
    display: grid;
    width: 168px;
    gap: 6px;
    border: 1px solid var(--ds-divider);
    border-radius: 8px;
    padding: 10px 12px;
    background: var(--ds-surface);
    font-size: 12px;
    line-height: 1.4;
    pointer-events: none;
}

.admin-trend__tooltip strong {
    font-weight: 600;
}

.admin-trend__tooltip > div {
    display: flex;
    justify-content: space-between;
    gap: 8px;
}

.admin-trend__tooltip span {
    color: var(--ds-muted);
}

.admin-trend__tooltip b {
    font-weight: 600;
    white-space: nowrap;
}

.admin-trend__empty {
    position: absolute;
    inset: 40% 16px auto;
    margin: 0;
    padding: 8px;
    background: var(--ds-surface);
    color: var(--ds-muted);
    font-size: 13px;
    text-align: center;
}

.admin-trend__sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}

@media (min-width: 768px) {
    .admin-trend__plot {
        height: 228px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .admin-trend__legend-button {
        transition: none;
    }
}
</style>
