<script setup lang="ts">
import { computed, ref, onMounted, onBeforeUnmount } from 'vue';
import { ClipboardCheck, ArrowRight, MapPin } from '@lucide/vue';
import { RouterLink } from 'vue-router';
import DesignSystemBadge from './DesignSystemBadge.vue';
import DriverClockOutAction from './DriverClockOutAction.vue';
import type { ClockOutResult } from '@/lib/clock-out';
import { portalDuration, portalTime, portalWorkMinutes } from '@/lib/mobile-portal';
import type { PortalOverview } from '@/types/mobile-portal';
const props = defineProps<{ attendance: PortalOverview['attendance']; detail?: boolean }>();
defineEmits<{ refresh: []; recorded: [result: ClockOutResult]; lock: [active: boolean] }>();
const completed = computed(() => !!props.attendance?.clock_out_at);
const now = ref(Date.now());
const workMinutes = computed(() => portalWorkMinutes(props.attendance, now.value));
let timer: ReturnType<typeof setInterval> | undefined;
const tick = () => {
    now.value = Date.now();
};
onMounted(() => {
    timer = setInterval(tick, 1000);
    document.addEventListener('visibilitychange', tick);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', tick);
});
const attendanceEvents = computed(() =>
    [
        {
            label: 'Absen Masuk',
            time: props.attendance?.clock_in_at,
            evidence: props.attendance?.clock_in_evidence,
        },
        {
            label: 'Absen Pulang',
            time: props.attendance?.clock_out_at,
            evidence: props.attendance?.clock_out_evidence,
        },
    ].filter((event) => event.time),
);
</script>
<template>
    <section v-if="attendance" class="mobile-work-panel portal-stack" aria-label="Absensi Driver">
        <template v-if="completed">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="mobile-section-title flex items-center gap-2">
                    <ClipboardCheck class="ds-icon" aria-hidden="true" />Absensi
                </h2>
                <DesignSystemBadge tone="success">Sudah pulang</DesignSystemBadge>
            </div>
            <dl class="grid grid-cols-2 gap-4 mobile-attendance-times mobile-attendance-completed">
                <div>
                    <dt>Masuk</dt>
                    <dd>{{ portalTime(attendance.clock_in_at) }}</dd>
                    <dd
                        v-if="attendance.clock_in_evidence?.location_name"
                        class="mobile-location-name"
                    >
                        <MapPin class="ds-small-icon shrink-0" aria-hidden="true" />
                        <span>{{ attendance.clock_in_evidence.location_name }}</span>
                    </dd>
                </div>
                <div>
                    <dt>Pulang</dt>
                    <dd>{{ portalTime(attendance.clock_out_at) }}</dd>
                    <dd
                        v-if="attendance.clock_out_evidence?.location_name"
                        class="mobile-location-name"
                    >
                        <MapPin class="ds-small-icon shrink-0" aria-hidden="true" />
                        <span>{{ attendance.clock_out_evidence.location_name }}</span>
                    </dd>
                </div>
            </dl>
        </template>
        <p v-if="attendance?.early_status === 'pending'" class="mobile-review-note" role="status">
            Absen lebih awal menunggu verifikasi GA.
        </p>
        <p v-else-if="attendance?.early_status === 'approved'" class="mobile-support" role="status">
            Absen lebih awal disetujui.
        </p>
        <p v-else-if="attendance?.early_status === 'rejected'" class="mobile-support" role="status">
            Absen lebih awal ditolak.
        </p>
        <div v-if="!completed" class="portal-stack">
            <div
                v-for="event in attendanceEvents"
                :key="event.label"
                class="mobile-attendance-place"
            >
                <div v-if="detail" class="flex items-center justify-between gap-3">
                    <span class="mobile-support">{{ event.label }}</span>
                    <time class="font-semibold" :datetime="event.time!">{{
                        portalTime(event.time)
                    }}</time>
                </div>
                <p v-if="event.evidence?.location_name" class="mobile-location-name">
                    <MapPin class="ds-small-icon shrink-0" aria-hidden="true" />
                    <span>{{ event.evidence.location_name }}</span>
                </p>
            </div>
        </div>
        <dl
            v-if="workMinutes !== null"
            class="mobile-work-duration mobile-attendance-completed-duration"
        >
            <div>
                <dt>Waktu Kerja</dt>
                <dd>{{ portalDuration(workMinutes) }}</dd>
            </div>
        </dl>
        <DriverClockOutAction
            v-if="attendance?.clock_in_at && !attendance.clock_out_at"
            :key="attendance.id"
            :attendance="attendance"
            @refresh="$emit('refresh')"
            @recorded="$emit('recorded', $event)"
            @lock="$emit('lock', $event)"
        />
        <RouterLink
            v-if="!detail"
            to="/driver/attendance"
            class="driver-api-text-link justify-between"
            >Detail absensi<ArrowRight class="ds-small-icon" aria-hidden="true"
        /></RouterLink>
    </section>
</template>
