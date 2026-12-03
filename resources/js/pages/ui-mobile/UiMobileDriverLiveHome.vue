<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { ArrowRight, MapPin, RotateCw } from '@lucide/vue';
import { toast } from 'vue-sonner';
import DriverClockOutAction from '@/components/app/DriverClockOutAction.vue';
import UiMobileButton from '@/components/app/UiMobileButton.vue';
import UiMobileDriverClockIn from '@/components/app/UiMobileDriverClockIn.vue';
import UiMobileGreeting from '@/components/app/UiMobileGreeting.vue';
import UiMobileHomeMotion from '@/components/app/UiMobileHomeMotion.vue';
import UiMobileLink from '@/components/app/UiMobileLink.vue';
import UiMobileState from '@/components/app/UiMobileState.vue';
import UiMobileStatus from '@/components/app/UiMobileStatus.vue';
import { portalTime, portalWorkMinutes } from '@/lib/mobile-portal';
import { useAuthStore } from '@/stores/auth';
import { useMobilePortalStore } from '@/stores/mobile-portal';
import { useLivePortalRefresh } from '@/composables/useLivePortalRefresh';
import { canClockOut } from '@/lib/clock-out';

const auth = useAuthStore();
const portal = useMobilePortalStore();
const now = ref(new Date());
let timer: ReturnType<typeof setInterval>;
const attendance = computed(() => portal.data?.attendance ?? null);
const { refreshLock } = useLivePortalRefresh(() => attendance.value?.status === 'open');
const workMinutes = computed(() => portalWorkMinutes(attendance.value, now.value.getTime()));
const localDay = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' });
const shortDate = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
});
function workTime(value: string | null): string {
    if (!value) return portalTime(value);
    const date = new Date(value);
    const time = portalTime(value);
    return localDay.format(date) === portal.data?.service_date
        ? time
        : time + ' · ' + shortDate.format(date);
}
const times = computed(() => {
    const record = attendance.value;
    if (!record) return [];
    const values = [
        { label: 'Masuk', at: record.start_at, location: record.clock_in_evidence?.location_name },
    ];
    if (record.status === 'completed')
        values.push({
            label: 'Pulang',
            at: record.end_at,
            location: record.clock_out_evidence?.location_name,
        });
    return values;
});
const earlyLabels = {
    pending: { label: 'Menunggu verifikasi GA', tone: 'warning' },
    approved: { label: 'Disetujui', tone: 'success' },
    rejected: { label: 'Ditolak', tone: 'danger' },
    cancelled: { label: 'Dibatalkan', tone: 'neutral' },
} as const;
const early = computed(() => {
    const status = attendance.value?.early_status;
    return status ? earlyLabels[status] : null;
});
async function recorded(earlyRequest: boolean): Promise<void> {
    toast.success(earlyRequest ? 'Pengajuan dikirim.' : 'Absen masuk tercatat.', {
        id: 'driver-clock-in',
    });
    await portal.load();
    await nextTick();
    document.getElementById('ui-mobile-content')?.focus({ preventScroll: true });
}
async function clockedOut(): Promise<void> {
    toast.success('Absen pulang tercatat.', { id: 'driver-clock-out' });
    await portal.load();
    await nextTick();
    document.getElementById('ui-mobile-content')?.focus({ preventScroll: true });
}
onMounted(() => {
    timer = setInterval(() => {
        now.value = new Date();
    }, 1000);
});
onUnmounted(() => clearInterval(timer));
</script>

<template>
    <section class="ui-mobile-dashboard">
        <UiMobileGreeting :name="auth.account?.name ?? 'Driver'" :now="now" />
        <UiMobileHomeMotion area="content" class="ui-mobile-dashboard-content ui-mobile-driver-day">
            <UiMobileState
                v-if="portal.status === 'idle' || portal.status === 'loading'"
                state="loading"
            />
            <UiMobileState
                v-else-if="portal.status === 'error'"
                state="error"
                title="Absensi belum dapat dimuat"
                :description="portal.error"
                @retry="portal.load"
            />
            <UiMobileState
                v-else-if="!portal.data?.profile.driver"
                state="empty"
                title="Profil Driver belum diatur"
                description="Hubungi GA untuk melengkapi profil."
            />
            <UiMobileDriverClockIn
                v-else-if="!attendance"
                @recorded="recorded"
                @refresh="portal.load"
            />
            <section v-else aria-labelledby="driver-work-title">
                <div class="ui-mobile-panel ui-mobile-work-panel">
                    <div class="ui-mobile-work-heading">
                        <div>
                            <h2 id="driver-work-title">Waktu kerja</h2>
                            <p v-if="workMinutes !== null" class="ui-mobile-work-duration">
                                {{ Math.floor(workMinutes / 60) }}<small> jam </small
                                >{{ workMinutes % 60 }}<small> menit</small>
                            </p>
                            <p v-else class="ui-mobile-early-copy">Belum tersedia</p>
                        </div>
                        <UiMobileStatus
                            :tone="attendance.status === 'completed' ? 'success' : 'neutral'"
                        >
                            {{ attendance.status === 'completed' ? 'Selesai' : 'Sedang bekerja' }}
                        </UiMobileStatus>
                    </div>
                    <dl class="ui-mobile-work-times">
                        <div v-for="item in times" :key="item.label">
                            <dt>{{ item.label }}</dt>
                            <dd>
                                <strong>{{ workTime(item.at) }}</strong>
                                <span v-if="item.location"
                                    ><MapPin :size="13" aria-hidden="true" />{{
                                        item.location
                                    }}</span
                                >
                            </dd>
                        </div>
                    </dl>
                    <div v-if="early" class="ui-mobile-early-summary">
                        <span>Absen awal · {{ workTime(attendance.clock_in_at) }}</span>
                        <UiMobileStatus :tone="early.tone">{{ early.label }}</UiMobileStatus>
                    </div>
                </div>
                <DriverClockOutAction
                    v-if="canClockOut(attendance)"
                    :key="attendance.id"
                    :attendance="attendance"
                    apple-ui
                    @recorded="clockedOut"
                    @refresh="portal.refresh"
                    @lock="refreshLock('clock-out', $event)"
                />
                <UiMobileLink
                    v-else-if="attendance.status === 'open'"
                    :to="{ name: 'driver-live-service' }"
                    class="ui-mobile-action ui-mobile-work-action"
                >
                    Buka Layanan<ArrowRight :size="18" aria-hidden="true" />
                </UiMobileLink>
                <UiMobileButton
                    v-if="attendance.early_status === 'pending'"
                    variant="quiet"
                    class="mt-2"
                    @click="portal.load"
                >
                    <RotateCw :size="17" aria-hidden="true" />Perbarui status
                </UiMobileButton>
            </section>
        </UiMobileHomeMotion>
    </section>
</template>
