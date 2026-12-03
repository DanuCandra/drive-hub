<script setup lang="ts">
import { computed, ref } from 'vue';
import { ChevronRight, MapPin } from '@lucide/vue';
import { motion, useReducedMotion } from 'motion-v';
import UiMobileButton from '@/components/app/UiMobileButton.vue';
import UiMobileHistoryFilter from '@/components/app/UiMobileHistoryFilter.vue';
import UiMobileHistoryPagination from '@/components/app/UiMobileHistoryPagination.vue';
import { historyDayDate as dayDate, useUiMobileHistory } from '@/composables/useUiMobileHistory';
import { useUiMobileHistoryRequest } from '@/composables/useUiMobileHistoryRequest';
import UiMobileSheet from '@/components/app/UiMobileSheet.vue';
import UiMobileState from '@/components/app/UiMobileState.vue';
import UiMobileStatus from '@/components/app/UiMobileStatus.vue';
import { formatUiMobileAttendanceTime } from '@/mocks/ui-mobile-attendance';
import {
    createUiMobileHistoryExamples,
    type UiMobileDriverHistoryEntry,
} from '@/mocks/ui-mobile-history';
import { useUiMobileStore } from '@/stores/ui-mobile';

const preview = useUiMobileStore();
const { state, retry } = useUiMobileHistoryRequest();
const reduced = useReducedMotion();
const now = Date.now();
const examples = createUiMobileHistoryExamples(now);
const rows = computed(() => {
    const entries = new Map(examples.map((entry) => [entry.day, entry]));
    for (const entry of preview.attendanceHistory) entries.set(entry.day, entry);
    return [...entries.values()].sort((first, second) => second.day.localeCompare(first.day));
});
const shortDateFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
});
const weekdayFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    weekday: 'short',
});
const detailDateFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
const { activeRange, filteredRows, visibleRows, page, pageCount, pageKey } = useUiMobileHistory(
    rows,
    now,
);
const totalMinutes = computed(() =>
    filteredRows.value.reduce((total, entry) => total + entry.durationMinutes, 0),
);
const selected = ref<UiMobileDriverHistoryEntry | null>(null);
const detailsOpen = ref(false);

function duration(minutes: number): string {
    return `${Math.floor(minutes / 60)} jam ${minutes % 60} menit`;
}

function showDetails(entry: UiMobileDriverHistoryEntry): void {
    selected.value = entry;
    detailsOpen.value = true;
}
</script>

<template>
    <section
        class="ui-mobile-standard ui-mobile-history-page"
        aria-labelledby="driver-history-title"
    >
        <h1 id="driver-history-title" class="ui-mobile-sr-only">Riwayat</h1>
        <UiMobileHistoryFilter v-model="activeRange" :now="now" />

        <UiMobileState
            v-if="state !== 'ready'"
            :state="state"
            skeleton="history"
            :title="state === 'empty' ? 'Tidak ada absensi pada rentang ini' : undefined"
            @retry="retry"
        />
        <template v-else-if="filteredRows.length">
            <div class="ui-mobile-history-total">
                <span
                    >Total waktu kerja <small>· {{ filteredRows.length }} hari</small></span
                >
                <strong>{{ duration(totalMinutes) }}</strong>
            </div>
            <UiMobileHistoryPagination v-model="page" :page-count="pageCount" />
            <motion.ul
                :key="pageKey"
                class="ui-mobile-history-list"
                aria-label="Riwayat absensi"
                :initial="{ opacity: 0.65, y: reduced ? 0 : 5 }"
                :animate="{ opacity: 1, y: 0 }"
                :transition="{ type: 'spring', bounce: 0, duration: 0.3 }"
            >
                <li v-for="entry in visibleRows" :key="entry.day">
                    <UiMobileButton
                        variant="quiet"
                        class="ui-mobile-history-row"
                        aria-haspopup="dialog"
                        @click="showDetails(entry)"
                    >
                        <time :datetime="entry.day" class="ui-mobile-history-day">
                            {{ shortDateFormat.format(dayDate(entry.day))
                            }}<small>{{ weekdayFormat.format(dayDate(entry.day)) }}</small>
                        </time>
                        <span class="ui-mobile-history-row-text">
                            <strong>{{ duration(entry.durationMinutes) }}</strong>
                            <span>{{ entry.clockIn.time }}–{{ entry.clockOut.time }}</span>
                            <UiMobileStatus v-if="entry.correction">Dikoreksi</UiMobileStatus>
                            <UiMobileStatus v-else-if="entry.earlyPending" tone="warning"
                                >Menunggu verifikasi GA</UiMobileStatus
                            >
                        </span>
                        <ChevronRight :size="18" aria-hidden="true" />
                    </UiMobileButton>
                </li>
            </motion.ul>
        </template>
        <UiMobileState v-else state="empty" title="Tidak ada absensi pada rentang ini" />
    </section>

    <UiMobileSheet
        v-model:open="detailsOpen"
        title="Rincian absensi"
        description="Jam masuk, jam pulang, dan waktu kerja hari terpilih."
    >
        <template v-if="selected">
            <div class="ui-mobile-history-detail-head">
                <time :datetime="selected.day">{{
                    detailDateFormat.format(dayDate(selected.day))
                }}</time>
                <UiMobileStatus v-if="selected.correction">Dikoreksi</UiMobileStatus>
                <UiMobileStatus v-else-if="selected.earlyPending" tone="warning"
                    >Menunggu verifikasi GA</UiMobileStatus
                >
            </div>
            <dl class="ui-mobile-details ui-mobile-history-detail-list">
                <div>
                    <dt>Masuk</dt>
                    <dd>
                        {{ selected.clockIn.time
                        }}<small
                            ><MapPin :size="13" aria-hidden="true" />{{
                                selected.clockIn.location
                            }}</small
                        >
                    </dd>
                </div>
                <div>
                    <dt>Pulang</dt>
                    <dd>
                        {{ selected.clockOut.time
                        }}<small
                            ><MapPin :size="13" aria-hidden="true" />{{
                                selected.clockOut.location
                            }}</small
                        >
                    </dd>
                </div>
                <div>
                    <dt>Waktu kerja</dt>
                    <dd>{{ duration(selected.durationMinutes) }}</dd>
                </div>
                <div v-if="selected.correction">
                    <dt>Jam {{ selected.correction.field.toLowerCase() }} sebelum koreksi</dt>
                    <dd>{{ selected.correction.previousTime }}</dd>
                </div>
                <div v-if="selected.departureUser">
                    <dt>User Berangkat</dt>
                    <dd>{{ selected.departureUser }}</dd>
                </div>
                <div v-if="selected.returnUser">
                    <dt>User Pulang</dt>
                    <dd>{{ selected.returnUser }}</dd>
                </div>
            </dl>
            <section
                v-if="selected.notes?.length"
                class="ui-mobile-history-notes"
                aria-label="Catatan Berangkat"
            >
                <h3>Catatan Berangkat</h3>
                <ul class="ui-mobile-departure-notes">
                    <li v-for="(note, index) in selected.notes" :key="index">
                        <time :datetime="new Date(note.at).toISOString()">{{
                            formatUiMobileAttendanceTime(note.at)
                        }}</time>
                        <p>{{ note.body }}</p>
                    </li>
                </ul>
            </section>
        </template>
    </UiMobileSheet>
</template>
