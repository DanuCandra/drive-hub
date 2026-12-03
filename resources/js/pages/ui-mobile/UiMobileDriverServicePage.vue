<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { useRoute } from 'vue-router';
import { ArrowDownLeft, ArrowUpRight, ChevronDown, Clock3, LockKeyhole } from '@lucide/vue';
import { motion, useReducedMotion } from 'motion-v';
import { toast } from 'vue-sonner';
import UiMobileButton from '@/components/app/UiMobileButton.vue';
import UiMobileDepartureProgress from '@/components/app/UiMobileDepartureProgress.vue';
import UiMobileDriveInForm from '@/components/app/UiMobileDriveInForm.vue';
import UiMobileLink from '@/components/app/UiMobileLink.vue';
import UiMobileStatus from '@/components/app/UiMobileStatus.vue';
import { getUiMobileDriverDay } from '@/mocks/ui-mobile';
import { formatUiMobileAttendanceTime } from '@/mocks/ui-mobile-attendance';
import {
    uiMobileDepartureOrigins as origins,
    uiMobileDepartureUsers as users,
    uiMobileDepartureVehicles as vehicles,
    type UiMobileServiceSelection,
} from '@/mocks/ui-mobile-departure';
import { useUiMobileStore } from '@/stores/ui-mobile';

const route = useRoute();
const preview = useUiMobileStore();
const reduced = useReducedMotion();
const localNow = ref(Date.now());
const started = computed(() => preview.departureToday(route.query.hari, localNow.value));
const returning = computed(() => preview.returnToday(route.query.hari, localNow.value));
const clockOut = computed(() => preview.clockOutToday(route.query.hari, localNow.value));
const clockIn = computed(() => preview.clockInToday(localNow.value));
const day = computed(() =>
    getUiMobileDriverDay(
        clockOut.value
            ? 'selesai'
            : returning.value
              ? returning.value.droppedAt === null
                  ? 'menunggu-turun'
                  : 'siap-absen-pulang'
              : started.value
                ? started.value.completion
                    ? 'siap-pulang'
                    : 'menunggu-naik'
                : (route.query.hari ?? (clockIn.value ? 'siap-berangkat' : undefined)),
    ),
);
const canDepart = computed(() => day.value.key === 'siap-berangkat' && !started.value);
const canReturn = computed(() => day.value.key === 'siap-pulang' && !returning.value);
const stageHeading = ref<HTMLHeadingElement | null>(null);
const returnHeading = ref<HTMLHeadingElement | null>(null);
const showDeparture = ref(false);
const returnUser = computed(() => users.find((user) => user.id === returning.value?.userId));
const returnVehicle = computed(() =>
    vehicles.find((vehicle) => vehicle.id === returning.value?.vehicleId),
);
const returnOrigin = computed(() =>
    origins.find((origin) => origin.id === returning.value?.originId),
);

const departureLabel = computed(() =>
    day.value.departure === 'done' ? 'Selesai' : 'Menunggu User naik',
);
const returnLabel = computed(() => {
    if (day.value.return === 'done') return 'Selesai';
    if (day.value.return === 'waiting') return 'Menunggu User turun';
    return day.value.departure === 'done' ? 'Siap' : 'Terkunci';
});

async function driveIn(selection: UiMobileServiceSelection): Promise<void> {
    localNow.value = Date.now();
    if (!canDepart.value) return;

    const timeOffset = route.query.hari ? 0 : (clockIn.value?.timeOffset ?? 0);
    const recorded = preview.recordDeparture({
        ...selection,
        startedAt: localNow.value + timeOffset,
        timeOffset,
    });
    if (!recorded) return;

    toast.success('Drive In tercatat.', { id: 'ui-mobile-departure' });
    await nextTick();
    stageHeading.value?.focus({ preventScroll: true });
}

async function startReturn(selection: UiMobileServiceSelection): Promise<void> {
    localNow.value = Date.now();
    if (!canReturn.value) return;

    const timeOffset = started.value?.timeOffset ?? 0;
    const startedAt = Math.max(localNow.value + timeOffset, started.value?.completion?.at ?? 0);
    if (!preview.recordReturn({ ...selection, startedAt, timeOffset }, route.query.hari)) {
        toast.error('Pulang belum bisa dimulai.');
        return;
    }

    toast.success('Drive In Pulang tercatat.', { id: 'ui-mobile-return' });
    await nextTick();
    returnHeading.value?.focus({ preventScroll: true });
}
</script>

<template>
    <div class="ui-mobile-standard ui-mobile-driver-service">
        <h1 class="ui-mobile-sr-only">Layanan</h1>
        <section class="ui-mobile-departure-section" aria-labelledby="ui-mobile-departure-title">
            <div class="ui-mobile-departure-heading">
                <span class="ui-mobile-phase-icon"
                    ><ArrowUpRight :size="20" aria-hidden="true"
                /></span>
                <h2 id="ui-mobile-departure-title" ref="stageHeading" tabindex="-1">Berangkat</h2>
                <UiMobileStatus
                    v-if="day.departure !== 'pending'"
                    :tone="day.departure === 'done' ? 'success' : 'warning'"
                >
                    {{ departureLabel }}
                </UiMobileStatus>
            </div>

            <UiMobileDriveInForm v-if="canDepart" phase="departure" @start="driveIn" />
            <div v-else-if="day.action === 'clock-in'" class="ui-mobile-departure-locked">
                <p>Absen masuk untuk memulai layanan.</p>
                <UiMobileLink
                    :to="{ name: 'ui-mobile-driver', query: route.query }"
                    class="ui-mobile-action"
                >
                    <Clock3 :size="18" aria-hidden="true" />Ke Beranda
                </UiMobileLink>
            </div>
            <template v-else>
                <UiMobileButton
                    v-if="day.departure === 'done'"
                    variant="quiet"
                    class="ui-mobile-progress-toggle"
                    :aria-expanded="showDeparture"
                    @click="showDeparture = !showDeparture"
                >
                    <span>Detail berangkat</span>
                    <motion.span
                        :animate="{ rotate: showDeparture ? 180 : 0 }"
                        :transition="{ type: 'spring', bounce: 0, duration: reduced ? 0 : 0.25 }"
                        ><ChevronDown :size="18" aria-hidden="true"
                    /></motion.span>
                </UiMobileButton>
                <UiMobileDepartureProgress
                    v-if="day.departure !== 'done' || showDeparture"
                    :record="started"
                    :completed="day.departure === 'done'"
                />
            </template>
        </section>
        <section
            class="ui-mobile-departure-section ui-mobile-return-heading"
            aria-labelledby="ui-mobile-return-title"
        >
            <div class="ui-mobile-departure-heading">
                <span class="ui-mobile-phase-icon ui-mobile-phase-icon--return">
                    <LockKeyhole v-if="day.departure !== 'done'" :size="18" aria-hidden="true" />
                    <ArrowDownLeft v-else :size="20" aria-hidden="true" />
                </span>
                <h2 id="ui-mobile-return-title" ref="returnHeading" tabindex="-1">Pulang</h2>
                <UiMobileStatus
                    :tone="
                        day.return === 'done'
                            ? 'success'
                            : day.return === 'waiting'
                              ? 'warning'
                              : 'neutral'
                    "
                >
                    {{ returnLabel }}
                </UiMobileStatus>
            </div>
            <UiMobileDriveInForm
                v-if="canReturn"
                phase="return"
                :current-vehicle-id="started?.vehicleId"
                @start="startReturn"
            />
            <motion.div
                v-else-if="returning"
                class="ui-mobile-panel"
                :initial="{ opacity: 0.7, y: reduced ? 0 : 5 }"
                :animate="{ opacity: 1, y: 0 }"
            >
                <div class="ui-mobile-departure-summary">
                    <div>
                        <h3>{{ returnUser?.name }}</h3>
                        <p>{{ returnVehicle?.model }} · {{ returnVehicle?.plateNumber }}</p>
                    </div>
                    <div>
                        <p>Drive In</p>
                        <strong>{{ formatUiMobileAttendanceTime(returning.startedAt) }}</strong>
                    </div>
                </div>
                <p class="ui-mobile-return-origin">{{ returnOrigin?.label }}</p>
                <div v-if="returning.droppedAt !== null" class="ui-mobile-return-dropoff">
                    <span>User turun</span>
                    <strong>{{ formatUiMobileAttendanceTime(returning.droppedAt) }}</strong>
                </div>
            </motion.div>
            <UiMobileLink
                v-if="day.action === 'clock-out'"
                :to="{ name: 'ui-mobile-driver', query: route.query }"
                class="ui-mobile-action"
            >
                <Clock3 :size="18" aria-hidden="true" />Ke Beranda
            </UiMobileLink>
        </section>
    </div>
</template>
