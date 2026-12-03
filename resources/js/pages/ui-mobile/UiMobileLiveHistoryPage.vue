<script setup lang="ts">
import { computed, onScopeDispose, ref, watch } from 'vue';
import { ArrowDownLeft, ArrowUpRight, ChevronRight, MapPin } from '@lucide/vue';
import { motion, useReducedMotion } from 'motion-v';
import UiMobileButton from '@/components/app/UiMobileButton.vue';
import UiMobileHistoryFilter from '@/components/app/UiMobileHistoryFilter.vue';
import UiMobileHistoryPagination from '@/components/app/UiMobileHistoryPagination.vue';
import UiMobileSheet from '@/components/app/UiMobileSheet.vue';
import UiMobileState from '@/components/app/UiMobileState.vue';
import UiMobileStatus from '@/components/app/UiMobileStatus.vue';
import {
    historyDayDate,
    historyRanges,
    uiMobileBusinessDay,
} from '@/composables/useUiMobileHistory';
import { portalDuration, portalTime } from '@/lib/mobile-portal';
import { apiMessage, http } from '@/services/http';
import type { ApiResponse } from '@/types/api';
import type { PortalHistory, PortalHistoryDay, PortalHistoryService } from '@/types/mobile-portal';

const props = defineProps<{ portal: 'driver' | 'user' }>();
const reduced = useReducedMotion();
const now = Date.now();
const range = ref(historyRanges(now).month);
const page = ref(1);
const pageCount = ref(1);
const history = ref<PortalHistory | null>(null);
const state = ref<'loading' | 'ready' | 'error'>('loading');
const error = ref('');
const detailsOpen = ref(false);
const selected = ref<PortalHistoryDay | null>(null);
const isDriver = computed(() => props.portal === 'driver');
const emptyTitle = computed(() =>
    isDriver.value ? 'Tidak ada absensi pada rentang ini' : 'Tidak ada layanan pada rentang ini',
);
const shortDate = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
});
const weekday = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', weekday: 'short' });
const fullDate = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    dateStyle: 'full',
});
const earlyLabels = {
    pending: 'Menunggu verifikasi GA',
    approved: 'Absen awal disetujui',
    rejected: 'Absen awal ditolak',
    cancelled: 'Pengajuan dibatalkan',
};
const times = computed(() => {
    const attendance = selected.value?.attendance;
    if (!attendance) return [];
    return [
        {
            label: 'Masuk',
            time: attendance.start_at,
            previous: attendance.correction?.previous_start_at,
            location: attendance.clock_in_location,
        },
        {
            label: 'Pulang',
            time: attendance.end_at,
            previous: attendance.correction?.previous_end_at,
            location: attendance.clock_out_location,
        },
    ];
});
let request: AbortController | null = null;

async function load(): Promise<void> {
    request?.abort();
    const current = new AbortController();
    request = current;
    state.value = 'loading';
    error.value = '';
    try {
        const { data } = await http.get<ApiResponse<PortalHistory>>('/portal/history', {
            params: { ...range.value, page: page.value },
            signal: current.signal,
        });
        if (current.signal.aborted) return;
        pageCount.value = data.data.page_count;
        if (page.value > pageCount.value) {
            page.value = pageCount.value;
            return;
        }
        history.value = data.data;
        state.value = 'ready';
    } catch (reason) {
        if (current.signal.aborted) return;
        error.value = apiMessage(reason);
        state.value = 'error';
    }
}

watch(range, () => {
    page.value = 1;
    pageCount.value = 1;
    history.value = null;
});
watch([range, page], () => void load(), { immediate: true });
onScopeDispose(() => request?.abort());

function showDetails(day: PortalHistoryDay): void {
    selected.value = day;
    detailsOpen.value = true;
}

function timeOnDay(value: string | null, day: string): string {
    if (!value) return portalTime(value);
    const timestamp = Date.parse(value);
    return uiMobileBusinessDay(timestamp) === day
        ? portalTime(value)
        : `${portalTime(value)} · ${shortDate.format(timestamp)}`;
}

function serviceName(service: PortalHistoryService): string {
    return service.phase === 'return' ? 'Pulang' : 'Berangkat';
}

function serviceTime(service: PortalHistoryService, day: string): string {
    if (service.confirmed_at) return timeOnDay(service.confirmed_at, day);
    return service.boarding_approved_at ? 'Disahkan GA/IT' : 'Belum dikonfirmasi';
}
</script>

<template>
    <section class="ui-mobile-standard ui-mobile-history-page" aria-labelledby="live-history-title">
        <h1 id="live-history-title" class="ui-mobile-sr-only">Riwayat</h1>
        <UiMobileHistoryFilter v-model="range" :now="now" />
        <div v-if="isDriver && history?.total_work_days" class="ui-mobile-history-total">
            <span
                >Total waktu kerja <small>· {{ history.total_work_days }} hari</small></span
            >
            <strong>{{ portalDuration(history.total_minutes) }}</strong>
        </div>
        <UiMobileHistoryPagination v-model="page" :page-count="pageCount" />
        <UiMobileState
            v-if="state !== 'ready'"
            :state="state"
            :description="error"
            skeleton="history"
            @retry="load"
        />
        <UiMobileState v-else-if="!history?.days.length" state="empty" :title="emptyTitle" />
        <motion.ul
            v-else
            :key="`${range.start}:${range.end}:${page}`"
            class="ui-mobile-history-list"
            :aria-label="isDriver ? 'Riwayat absensi' : 'Riwayat layanan'"
            :initial="reduced ? false : { opacity: 0.7, y: 5 }"
            :animate="{ opacity: 1, y: 0 }"
        >
            <li v-for="entry in history.days" :key="entry.day">
                <UiMobileButton
                    variant="quiet"
                    class="ui-mobile-history-row"
                    aria-haspopup="dialog"
                    @click="showDetails(entry)"
                >
                    <time :datetime="entry.day" class="ui-mobile-history-day">
                        {{ shortDate.format(historyDayDate(entry.day)) }}
                        <small>{{ weekday.format(historyDayDate(entry.day)) }}</small>
                    </time>
                    <span v-if="entry.attendance" class="ui-mobile-history-row-text">
                        <strong>{{
                            entry.attendance.duration_minutes === null
                                ? 'Belum absen pulang'
                                : portalDuration(entry.attendance.duration_minutes)
                        }}</strong>
                        <span>{{
                            [entry.attendance.start_at, entry.attendance.end_at]
                                .filter((time) => time !== null)
                                .map((time) => timeOnDay(time, entry.day))
                                .join('–')
                        }}</span>
                        <UiMobileStatus
                            v-if="entry.attendance.early_status === 'pending'"
                            tone="warning"
                        >
                            Menunggu verifikasi GA
                        </UiMobileStatus>
                        <UiMobileStatus v-else-if="entry.attendance.correction"
                            >Dikoreksi</UiMobileStatus
                        >
                    </span>
                    <span v-else class="ui-mobile-history-row-text ui-mobile-user-history-trips">
                        <span v-for="service in entry.services" :key="service.id">
                            <component
                                :is="service.phase === 'return' ? ArrowDownLeft : ArrowUpRight"
                                :size="15"
                                aria-hidden="true"
                            />
                            <strong>{{ serviceName(service) }}</strong>
                            <span>{{ serviceTime(service, entry.day) }}</span>
                        </span>
                    </span>
                    <ChevronRight :size="18" aria-hidden="true" />
                </UiMobileButton>
            </li>
        </motion.ul>
    </section>

    <UiMobileSheet
        v-model:open="detailsOpen"
        :title="isDriver ? 'Rincian absensi' : 'Rincian layanan'"
        description="Waktu dan layanan pada tanggal terpilih."
    >
        <template v-if="selected">
            <div class="ui-mobile-history-detail-head">
                <time :datetime="selected.day">{{
                    fullDate.format(historyDayDate(selected.day))
                }}</time>
                <UiMobileStatus
                    v-if="selected.attendance?.early_status"
                    :tone="selected.attendance.early_status === 'pending' ? 'warning' : 'neutral'"
                >
                    {{ earlyLabels[selected.attendance.early_status] }}
                </UiMobileStatus>
                <UiMobileStatus v-if="selected.attendance?.correction">Dikoreksi</UiMobileStatus>
            </div>
            <dl v-if="selected.attendance" class="ui-mobile-details ui-mobile-history-detail-list">
                <div v-for="item in times" :key="item.label">
                    <dt>{{ item.label }}</dt>
                    <dd>
                        {{ timeOnDay(item.time, selected.day) }}
                        <small v-if="item.location">
                            <MapPin :size="13" aria-hidden="true" />{{ item.location }}
                        </small>
                        <small v-if="item.previous && item.previous !== item.time">
                            Sebelumnya {{ timeOnDay(item.previous, selected.day) }}
                        </small>
                    </dd>
                </div>
                <div>
                    <dt>Waktu kerja</dt>
                    <dd>{{ portalDuration(selected.attendance.duration_minutes) }}</dd>
                </div>
            </dl>
            <section
                v-for="service in selected.services"
                :key="service.id"
                class="ui-mobile-user-history-detail"
            >
                <h3>{{ serviceName(service) }}</h3>
                <dl class="ui-mobile-details ui-mobile-history-detail-list">
                    <div>
                        <dt>{{ isDriver ? 'User' : 'Driver' }}</dt>
                        <dd>{{ isDriver ? service.user_name : service.driver_name }}</dd>
                    </div>
                    <div>
                        <dt>Kendaraan</dt>
                        <dd>{{ service.vehicle_model }} · {{ service.plate_number }}</dd>
                    </div>
                    <div>
                        <dt>Drive In</dt>
                        <dd>{{ timeOnDay(service.drive_in_at, selected.day) }}</dd>
                    </div>
                    <div>
                        <dt>{{ service.phase === 'return' ? 'Turun' : 'Naik' }}</dt>
                        <dd>
                            {{
                                service.confirmed_at
                                    ? timeOnDay(service.confirmed_at, selected.day)
                                    : 'Belum dikonfirmasi'
                            }}
                        </dd>
                    </div>
                    <div v-if="service.boarding_approved_at && !service.confirmed_at">
                        <dt>Disahkan GA/IT</dt>
                        <dd>{{ timeOnDay(service.boarding_approved_at, selected.day) }}</dd>
                    </div>
                </dl>
            </section>
        </template>
    </UiMobileSheet>
</template>
