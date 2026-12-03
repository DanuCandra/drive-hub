<script setup lang="ts">
import { computed, ref } from 'vue';
import { ArrowDownLeft, ArrowUpRight, ChevronRight } from '@lucide/vue';
import { motion, useReducedMotion } from 'motion-v';
import UiMobileButton from '@/components/app/UiMobileButton.vue';
import UiMobileHistoryFilter from '@/components/app/UiMobileHistoryFilter.vue';
import UiMobileHistoryPagination from '@/components/app/UiMobileHistoryPagination.vue';
import UiMobileSheet from '@/components/app/UiMobileSheet.vue';
import UiMobileState from '@/components/app/UiMobileState.vue';
import { historyDayDate, useUiMobileHistory } from '@/composables/useUiMobileHistory';
import { useUiMobileHistoryRequest } from '@/composables/useUiMobileHistoryRequest';
import { formatUiMobileAttendanceTime } from '@/mocks/ui-mobile-attendance';
import { uiMobileDepartureVehicles } from '@/mocks/ui-mobile-departure';
import {
    createUiMobileUserHistoryExamples,
    type UiMobileUserHistoryTrip,
} from '@/mocks/ui-mobile-history';
import { useUiMobileStore } from '@/stores/ui-mobile';

type UserHistoryDay = {
    day: string;
    trips: UiMobileUserHistoryTrip[];
};

const preview = useUiMobileStore();
const { state, retry } = useUiMobileHistoryRequest();
const reduced = useReducedMotion();
const now = Date.now();
const examples = createUiMobileUserHistoryExamples(now);
const rows = computed(() => {
    const trips = new Map<string, UiMobileUserHistoryTrip>();
    for (const trip of [...examples, ...preview.userTripHistory]) {
        if (trip.userId === preview.profiles.user.id) trips.set(`${trip.day}:${trip.phase}`, trip);
    }
    const days = new Map<string, UserHistoryDay>();
    for (const trip of trips.values()) {
        const row = days.get(trip.day) ?? { day: trip.day, trips: [] };
        row.trips.push(trip);
        days.set(trip.day, row);
    }
    for (const row of days.values()) row.trips.sort((a, b) => a.phase.localeCompare(b.phase));
    return [...days.values()].sort((a, b) => b.day.localeCompare(a.day));
});

const { activeRange, visibleRows, page, pageCount, pageKey } = useUiMobileHistory(rows, now);
const selected = ref<UserHistoryDay | null>(null);
const detailsOpen = ref(false);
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
    dateStyle: 'full',
});

function showDetails(entry: UserHistoryDay): void {
    selected.value = entry;
    detailsOpen.value = true;
}

function serviceName(phase: UiMobileUserHistoryTrip['phase']): string {
    return phase === 'return' ? 'Pulang' : 'Berangkat';
}

function vehicleName(id: string): string {
    const vehicle = uiMobileDepartureVehicles.find((item) => item.id === id);
    return vehicle ? `${vehicle.model} · ${vehicle.plateNumber}` : '—';
}
</script>

<template>
    <section class="ui-mobile-standard ui-mobile-history-page" aria-labelledby="user-history-title">
        <h1 id="user-history-title" class="ui-mobile-sr-only">Riwayat</h1>
        <UiMobileHistoryFilter v-model="activeRange" :now="now" />
        <UiMobileHistoryPagination
            v-if="state === 'ready'"
            v-model="page"
            :page-count="pageCount"
        />

        <UiMobileState
            v-if="state !== 'ready'"
            :state="state"
            skeleton="history"
            :title="state === 'empty' ? 'Tidak ada layanan pada rentang ini' : undefined"
            @retry="retry"
        />
        <motion.ul
            v-else-if="visibleRows.length"
            :key="pageKey"
            class="ui-mobile-history-list"
            aria-label="Riwayat layanan"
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
                        {{ shortDateFormat.format(historyDayDate(entry.day))
                        }}<small>{{ weekdayFormat.format(historyDayDate(entry.day)) }}</small>
                    </time>
                    <span class="ui-mobile-history-row-text ui-mobile-user-history-trips">
                        <span v-for="trip in entry.trips" :key="trip.phase">
                            <component
                                :is="trip.phase === 'return' ? ArrowDownLeft : ArrowUpRight"
                                :size="15"
                                aria-hidden="true"
                            />
                            <strong>{{ serviceName(trip.phase) }}</strong>
                            <span>{{
                                trip.outcome === 'exception'
                                    ? 'Disahkan GA/IT'
                                    : formatUiMobileAttendanceTime(trip.recordedAt)
                            }}</span>
                        </span>
                    </span>
                    <ChevronRight :size="18" aria-hidden="true" />
                </UiMobileButton>
            </li>
        </motion.ul>
        <UiMobileState v-else state="empty" title="Tidak ada layanan pada rentang ini" />
    </section>

    <UiMobileSheet
        v-model:open="detailsOpen"
        title="Rincian layanan"
        description="Driver, kendaraan, dan waktu setiap layanan."
    >
        <template v-if="selected">
            <div class="ui-mobile-history-detail-head">
                <time :datetime="selected.day">{{
                    detailDateFormat.format(historyDayDate(selected.day))
                }}</time>
            </div>
            <section
                v-for="trip in selected.trips"
                :key="trip.phase"
                class="ui-mobile-user-history-detail"
            >
                <h3>{{ serviceName(trip.phase) }}</h3>
                <dl class="ui-mobile-details ui-mobile-history-detail-list">
                    <div>
                        <dt>Driver</dt>
                        <dd>{{ preview.profiles.driver.name }}</dd>
                    </div>
                    <div>
                        <dt>Kendaraan</dt>
                        <dd>{{ vehicleName(trip.vehicleId) }}</dd>
                    </div>
                    <div>
                        <dt>Drive In</dt>
                        <dd>{{ formatUiMobileAttendanceTime(trip.startedAt) }}</dd>
                    </div>
                    <div>
                        <dt>{{ trip.phase === 'return' ? 'Turun' : 'Naik' }}</dt>
                        <dd>
                            {{
                                trip.outcome === 'exception'
                                    ? 'Belum dikonfirmasi'
                                    : formatUiMobileAttendanceTime(trip.recordedAt)
                            }}
                        </dd>
                    </div>
                    <div v-if="trip.outcome === 'exception'">
                        <dt>Disahkan GA/IT</dt>
                        <dd>{{ formatUiMobileAttendanceTime(trip.recordedAt) }}</dd>
                    </div>
                </dl>
            </section>
        </template>
    </UiMobileSheet>
</template>
