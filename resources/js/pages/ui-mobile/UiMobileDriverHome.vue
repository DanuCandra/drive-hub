<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowDownLeft, ArrowRight, ArrowUpRight, Clock3, MapPin } from '@lucide/vue';
import { toast } from 'vue-sonner';
import UiMobileButton from '@/components/app/UiMobileButton.vue';
import UiMobileAttendanceSheet from '@/components/app/UiMobileAttendanceSheet.vue';
import UiMobileHomeMotion from '@/components/app/UiMobileHomeMotion.vue';
import UiMobileGreeting from '@/components/app/UiMobileGreeting.vue';
import UiMobileLink from '@/components/app/UiMobileLink.vue';
import UiMobileStatus from '@/components/app/UiMobileStatus.vue';
import {
    getUiMobileDriverDay,
    uiMobileDriverAttendance as attendance,
    uiMobileProfiles as profiles,
    uiMobileSchedule as schedule,
} from '@/mocks/ui-mobile';
import {
    createUiMobileClockIn,
    formatUiMobileAttendanceTime,
    getUiMobileLocationExample,
    uiMobileStandardStart,
    uiMobileTimeOnDay,
    type UiMobileClockInLocation,
} from '@/mocks/ui-mobile-attendance';
import { uiMobileDepartureUsers } from '@/mocks/ui-mobile-departure';
import { useUiMobileStore } from '@/stores/ui-mobile';

const route = useRoute();
const router = useRouter();
const preview = useUiMobileStore();
const now = ref(new Date());
let clockTimer: ReturnType<typeof setInterval>;
onMounted(() => {
    clockTimer = setInterval(() => {
        now.value = new Date();
    }, 1000);
});
onUnmounted(() => clearInterval(clockTimer));

const checkedIn = computed(() => preview.clockInToday(now.value.getTime()));
const started = computed(() => preview.departureToday(route.query.hari, now.value.getTime()));
const returning = computed(() => preview.returnToday(route.query.hari, now.value.getTime()));
const clockOut = computed(() => preview.clockOutToday(route.query.hari, now.value.getTime()));
const clockIn = computed(() => (!route.query.hari || returning.value ? checkedIn.value : null));
const clockOutPreset = computed(
    () =>
        route.query.hari === 'siap-absen-pulang' &&
        !returning.value &&
        !started.value &&
        !checkedIn.value,
);
const departedUser = computed(() =>
    uiMobileDepartureUsers.find((user) => user.id === started.value?.userId),
);
const returnUser = computed(() =>
    uiMobileDepartureUsers.find((user) => user.id === returning.value?.userId),
);
const timeOffset = computed(() => {
    if (clockOutPreset.value) {
        const currentTime = Date.now();
        return (
            uiMobileTimeOnDay(attendance.clockOut.time.replace('.', ':'), currentTime) - currentTime
        );
    }
    if (route.query.waktu !== 'awal') return clockIn.value?.timeOffset ?? 0;
    const result = getUiMobileLocationExample(route.query.lokasi);
    const currentTime = Date.now();
    return result.kind === 'inside'
        ? uiMobileStandardStart(result.location, currentTime) - 15 * 60_000 - currentTime
        : 0;
});
const clockTime = computed(() => new Date(now.value.getTime() + timeOffset.value));
const day = computed(() => {
    if (clockOut.value) return getUiMobileDriverDay('selesai');
    if (returning.value)
        return getUiMobileDriverDay(
            returning.value.droppedAt === null ? 'menunggu-turun' : 'siap-absen-pulang',
        );
    if (started.value)
        return getUiMobileDriverDay(started.value.completion ? 'siap-pulang' : 'menunggu-naik');
    if (route.query.hari === 'siap-absen-pulang' && checkedIn.value)
        return getUiMobileDriverDay('siap-berangkat');
    return getUiMobileDriverDay(route.query.hari ?? (clockIn.value ? 'siap-berangkat' : undefined));
});
const workMinutes = computed(() => {
    if (clockOut.value) return clockOut.value.durationMinutes;
    if (!clockIn.value && !returning.value) return day.value.workMinutes;
    const current = clockTime.value.getTime();
    const start =
        clockIn.value?.effectiveAt ??
        uiMobileTimeOnDay(attendance.clockIn.time.replace('.', ':'), current);
    return Math.max(0, Math.floor((current - start) / 60_000));
});
const clockInOpen = ref(false);
const clockOutOpen = ref(false);
const savingClockIn = ref(false);

async function recordClockOut(location: UiMobileClockInLocation): Promise<void> {
    if (!clockOutOpen.value || day.value.action !== 'clock-out') return;
    if (!preview.recordClockOut(location.name, Date.now() + timeOffset.value, route.query.hari)) {
        toast.error('Absen pulang belum tersimpan.');
        return;
    }
    clockOutOpen.value = false;
    toast.success('Absen pulang tercatat.', { id: 'ui-mobile-clock-out' });
    await nextTick();
    document.getElementById('ui-mobile-content')?.focus({ preventScroll: true });
}

async function recordClockIn(
    location: UiMobileClockInLocation,
    request: { note: string } | null,
): Promise<void> {
    if (savingClockIn.value || !clockInOpen.value || day.value.action !== 'clock-in') return;
    const offset = timeOffset.value;
    const record = createUiMobileClockIn(location, Date.now() + offset);
    if (request && record.actualAt >= record.effectiveAt) {
        toast.error('Jam standar sudah dimulai. Gunakan Absen Masuk.');
        return;
    }
    savingClockIn.value = true;
    try {
        if (route.query.hari || route.query.lokasi || route.query.waktu) {
            const failure = await router.replace({ name: 'ui-mobile-driver' });
            if (failure) {
                toast.error('Absensi belum tersimpan. Coba lagi.');
                return;
            }
        }
        if (!clockInOpen.value) return;
        preview.recordClockIn({
            ...record,
            timeOffset: offset,
            earlyRequest: request ? { ...request, status: 'pending' } : null,
        });
        clockInOpen.value = false;
        toast.success(request ? 'Pengajuan dikirim.' : 'Absen masuk tercatat.', {
            id: 'ui-mobile-clock-in',
        });
        await nextTick();
        document.getElementById('ui-mobile-content')?.focus({ preventScroll: true });
    } catch {
        toast.error('Absensi belum tersimpan. Coba lagi.');
    } finally {
        savingClockIn.value = false;
    }
}
const steps = computed(() => [
    {
        name: 'Berangkat',
        icon: ArrowUpRight,
        time: departedUser.value?.pickup ?? schedule.departureTime,
        user: departedUser.value?.name ?? profiles.user.name,
        stage: day.value.departure,
        status:
            day.value.departure === 'waiting'
                ? 'Menunggu User naik'
                : started.value?.completion?.kind === 'exception'
                  ? 'Disahkan GA/IT'
                  : 'Selesai',
    },
    {
        name: 'Pulang',
        icon: ArrowDownLeft,
        time: returning.value
            ? formatUiMobileAttendanceTime(returning.value.droppedAt ?? returning.value.startedAt)
            : schedule.returnTime,
        user: returnUser.value?.name ?? profiles.user.name,
        stage: day.value.return,
        status: day.value.return === 'waiting' ? 'Menunggu User turun' : 'Selesai',
    },
]);
</script>

<template>
    <section class="ui-mobile-dashboard">
        <UiMobileGreeting :name="profiles.driver.name" :now="clockTime" />

        <UiMobileHomeMotion area="content" class="ui-mobile-dashboard-content ui-mobile-driver-day">
            <section aria-labelledby="driver-attendance-title">
                <div class="ui-mobile-panel ui-mobile-work-panel">
                    <div class="ui-mobile-work-heading">
                        <div>
                            <h2 id="driver-attendance-title">
                                {{ workMinutes === null ? 'Absensi' : 'Waktu kerja' }}
                            </h2>
                            <p v-if="workMinutes === null" class="ui-mobile-work-location">
                                <MapPin :size="15" aria-hidden="true" />Cek lokasi sebelum absen
                            </p>
                            <p v-else class="ui-mobile-work-duration">
                                {{ Math.floor(workMinutes / 60) }}<small> jam </small
                                >{{ workMinutes % 60 }}<small> menit</small>
                            </p>
                        </div>
                        <UiMobileStatus :tone="day.action === 'complete' ? 'success' : 'neutral'">
                            {{
                                workMinutes === null
                                    ? 'Belum absen'
                                    : day.action === 'complete'
                                      ? 'Selesai'
                                      : 'Sedang bekerja'
                            }}
                        </UiMobileStatus>
                    </div>
                    <dl v-if="workMinutes !== null" class="ui-mobile-work-times">
                        <div>
                            <dt>Masuk</dt>
                            <dd>
                                <strong>{{ clockIn?.time ?? attendance.clockIn.time }}</strong><span
                                    ><MapPin :size="13" aria-hidden="true" />{{
                                        clockIn?.location ?? attendance.clockIn.location
                                    }}</span
                                >
                            </dd>
                        </div>
                        <div v-if="day.action === 'complete'">
                            <dt>Pulang</dt>
                            <dd>
                                <strong>{{
                                    clockOut?.time ?? attendance.clockOut.time
                                }}</strong><span
                                    ><MapPin :size="13" aria-hidden="true" />{{
                                        clockOut?.location ?? attendance.clockOut.location
                                    }}</span
                                >
                            </dd>
                        </div>
                    </dl>
                    <div
                        v-if="clockIn?.earlyRequest?.status === 'pending'"
                        class="ui-mobile-early-summary"
                    >
                        <span>Diajukan {{ formatUiMobileAttendanceTime(clockIn.actualAt) }}</span>
                        <UiMobileStatus tone="warning">Menunggu verifikasi GA</UiMobileStatus>
                    </div>
                </div>

                <UiMobileButton
                    v-if="day.action === 'clock-in'"
                    class="ui-mobile-work-action"
                    aria-haspopup="dialog"
                    :aria-expanded="clockInOpen"
                    @click="clockInOpen = true"
                >
                    <Clock3 :size="19" aria-hidden="true" />Absen Masuk
                </UiMobileButton>
                <UiMobileButton
                    v-else-if="day.action === 'clock-out'"
                    class="ui-mobile-work-action"
                    aria-haspopup="dialog"
                    :aria-expanded="clockOutOpen"
                    @click="clockOutOpen = true"
                >
                    <Clock3 :size="19" aria-hidden="true" />Absen Pulang
                </UiMobileButton>
                <UiMobileLink
                    v-else-if="day.action === 'service'"
                    :to="{ name: 'ui-mobile-driver-service', query: { hari: route.query.hari } }"
                    class="ui-mobile-action ui-mobile-work-action"
                >
                    Buka Layanan<ArrowRight :size="18" aria-hidden="true" />
                </UiMobileLink>
            </section>

            <section
                v-if="workMinutes !== null"
                class="ui-mobile-work-services"
                aria-labelledby="driver-services-title"
            >
                <h2 id="driver-services-title">Jadwal</h2>
                <ul class="ui-mobile-work-list">
                    <li v-for="step in steps" :key="step.name">
                        <span
                            class="ui-mobile-phase-icon"
                            :class="{ 'ui-mobile-phase-icon--return': step.name === 'Pulang' }"
                        >
                            <component :is="step.icon" :size="19" aria-hidden="true" />
                        </span>
                        <div>
                            <h3>{{ step.name }}</h3>
                            <p v-if="step.stage !== 'pending'">{{ step.user }}</p>
                        </div>
                        <div class="ui-mobile-work-step-time">
                            <time>{{ step.time }}</time>
                            <p
                                v-if="step.stage !== 'pending'"
                                :class="{ 'is-waiting': step.stage === 'waiting' }"
                            >
                                {{ step.status }}
                            </p>
                        </div>
                    </li>
                </ul>
            </section>
        </UiMobileHomeMotion>
    </section>

    <UiMobileAttendanceSheet
        v-model:open="clockInOpen"
        mode="in"
        :example="route.query.lokasi"
        :now="clockTime.getTime()"
        :saving="savingClockIn"
        @confirm="recordClockIn"
    />
    <UiMobileAttendanceSheet
        v-model:open="clockOutOpen"
        mode="out"
        :example="route.query.lokasi"
        :now="clockTime.getTime()"
        :saving="false"
        @confirm="recordClockOut"
    />
</template>
