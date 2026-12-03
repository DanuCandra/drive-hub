import { computed, ref, watch, type ComputedRef } from 'vue';

export type UiMobileDateRange = { start: string; end: string };

export const historyDayDate = (day: string) => new Date(`${day}T12:00:00Z`);
const businessDateParts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

export function uiMobileBusinessDay(timestamp: number): string {
    const parts = businessDateParts.formatToParts(timestamp);
    return ['year', 'month', 'day']
        .map((type) => parts.find((part) => part.type === type)?.value)
        .join('-');
}

export function historyRanges(now: number) {
    const today = uiMobileBusinessDay(now);
    const first = historyDayDate(`${today.slice(0, 7)}-01`);
    const monthOffset = (offset: number, date: number) =>
        uiMobileBusinessDay(
            Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + offset, date, 12),
        );
    return {
        month: { start: monthOffset(0, 1), end: monthOffset(1, 0) },
        lastMonth: { start: monthOffset(-1, 1), end: monthOffset(0, 0) },
        lastWeek: { start: uiMobileBusinessDay(now - 6 * 86_400_000), end: today },
    };
}

export function useUiMobileHistory<T extends { day: string }>(
    rows: ComputedRef<readonly T[]>,
    now: number,
) {
    const activeRange = ref<UiMobileDateRange>(historyRanges(now).month);
    const filteredRows = computed(() =>
        rows.value.filter(
            (entry) => entry.day >= activeRange.value.start && entry.day <= activeRange.value.end,
        ),
    );
    const pageSize = 7;
    const page = ref(1);
    const pageCount = computed(() => Math.max(1, Math.ceil(filteredRows.value.length / pageSize)));
    const visibleRows = computed(() =>
        filteredRows.value.slice((page.value - 1) * pageSize, page.value * pageSize),
    );
    const pageKey = computed(
        () => `${activeRange.value.start}:${activeRange.value.end}:${page.value}`,
    );

    watch(activeRange, () => {
        page.value = 1;
    });
    watch(pageCount, (count) => {
        page.value = Math.min(page.value, count);
    });

    return { activeRange, filteredRows, visibleRows, page, pageCount, pageKey };
}
