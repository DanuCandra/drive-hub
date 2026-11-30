<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { ArrowRight, History, RefreshCw, WifiOff } from '@lucide/vue';
import PortalHomeGreeting from '@/components/app/PortalHomeGreeting.vue';
import PortalRequestState from '@/components/app/PortalRequestState.vue';
import MobileAttendanceSummary from '@/components/app/MobileAttendanceSummary.vue';
import UserDailyServices from '@/components/app/UserDailyServices.vue';
import type { ServiceConfirmationResult } from '@/lib/service-confirmation';
import PortalLocationCheck from '@/components/app/PortalLocationCheck.vue';
import DriverDailyWork from '@/components/app/DriverDailyWork.vue';
import { useAuthStore } from '@/stores/auth';
import { useMobilePortalStore } from '@/stores/mobile-portal';
import { portalTime } from '@/lib/mobile-portal';
import { createWorkRefreshGuard } from '@/lib/work-refresh';
import type { ClockOutResult } from '@/lib/clock-out';
import '../../../css/driver-attendance.css';
import '../../../css/mobile-portal.css';

const auth = useAuthStore();
const store = useMobilePortalStore();
const route = useRoute();
const section = computed(() => String(route.meta.section));
const driver = computed(() => auth.account?.role === 'driver');
const home = computed(() => (driver.value ? '/driver' : '/user'));
const overview = computed(() => store.data);
const refreshGuard = createWorkRefreshGuard(() => store.load());
const workLocked = ref(false);
function lock(key: string, active: boolean): void {
    workLocked.value = refreshGuard.lock(key, active);
}
watch(
    () => auth.account?.id,
    () => {
        refreshGuard.clear();
        workLocked.value = false;
    },
    { flush: 'sync' },
);
const userNotice = ref('');
async function userConfirmed(
    result: ServiceConfirmationResult,
    phase: 'departure' | 'return',
): Promise<void> {
    userNotice.value = `Konfirmasi ${phase === 'departure' ? 'naik' : 'turun'} tercatat ${portalTime(result.confirmed_at)}.`;
    await store.load();
}
const clockInNotice = ref('');
const clockOutNotice = ref('');
async function serviceStarted(): Promise<void> {
    clockInNotice.value = '';
    await store.load();
}
async function clockedOut(result: ClockOutResult): Promise<void> {
    clockInNotice.value = '';
    clockOutNotice.value = `Absen Pulang tercatat ${portalTime(result.clock_out_at)}${result.location ? ` di ${result.location.name}` : ''}.`;
    await store.load();
}
async function recorded(location: string): Promise<void> {
    clockInNotice.value = `Absen Masuk tercatat di ${location}.`;
    await store.load();
}
const profile = computed(() => overview.value?.profile);
const returnPreparationSession = ref<string | null>(null);
watch(
    () => auth.account?.id,
    () => {
        returnPreparationSession.value = null;
    },
    { flush: 'sync' },
);
const offline = ref(!navigator.onLine);
const history = computed(() => ['history', 'history-detail'].includes(section.value));
const networkChanged = () => {
    offline.value = !navigator.onLine;
};
watch(
    () => [section.value, auth.account?.id, route.query.phase],
    async () => {
        userNotice.value = '';
        clockInNotice.value = '';
        clockOutNotice.value = '';
        if (!history.value) await store.load();
    },
    { immediate: true },
);
onMounted(() => {
    window.addEventListener('online', networkChanged);
    window.addEventListener('offline', networkChanged);
});
onBeforeUnmount(() => {
    window.removeEventListener('online', networkChanged);
    window.removeEventListener('offline', networkChanged);
});
</script>
<template>
    <div
        class="portal-stack mobile-portal"
        :class="{
            'mobile-driver-home': driver && section === 'home',
            'mobile-user-home': !driver && section === 'home',
        }"
    >
        <PortalHomeGreeting v-if="section === 'home'" :name="auth.account?.name ?? ''" heading>
            <button
                class="ds-icon-button"
                type="button"
                aria-label="Perbarui beranda"
                :disabled="store.status === 'loading' || workLocked"
                @click="refreshGuard.run"
            >
                <RefreshCw class="ds-icon" aria-hidden="true" />
            </button>
        </PortalHomeGreeting>
        <p v-if="offline" class="mobile-review-note flex items-center gap-2" role="status">
            <WifiOff class="ds-icon shrink-0" aria-hidden="true" />Tidak terhubung. Perbarui setelah
            koneksi kembali.
        </p>
        <p v-if="userNotice" class="mobile-review-note" role="status">{{ userNotice }}</p>
        <p v-if="clockInNotice" class="mobile-review-note" role="status">{{ clockInNotice }}</p>
        <p v-if="clockOutNotice" class="mobile-review-note" role="status">
            {{ clockOutNotice }}
        </p>
        <section v-if="history" class="ds-data-state" role="status">
            <History class="ds-state-icon" aria-hidden="true" />
            <h2>Riwayat belum tersedia</h2>
            <RouterLink :to="home" class="driver-api-text-link"
                >Kembali ke beranda<ArrowRight class="ds-small-icon" aria-hidden="true"
            /></RouterLink>
        </section>
        <PortalRequestState v-else-if="['idle', 'loading'].includes(store.status)" mode="loading" />
        <PortalRequestState
            v-else-if="store.status === 'error'"
            mode="error"
            :message="store.error"
            @retry="store.load"
        />
        <PortalRequestState
            v-else-if="driver ? !profile?.driver : !profile?.passenger"
            mode="empty"
            title="Profil belum diatur"
            message="Hubungi GA untuk melengkapi profil."
        />
        <template v-else-if="overview">
            <p
                v-if="
                    driver &&
                    overview.attendance &&
                    overview.attendance.service_date !== overview.service_date
                "
                class="mobile-review-note"
            >
                Sesi
                {{
                    new Intl.DateTimeFormat('id-ID', {
                        dateStyle: 'long',
                        timeZone: 'Asia/Jakarta',
                    }).format(new Date(overview.attendance.service_date + 'T00:00:00+07:00'))
                }}
                {{ overview.attendance.status === 'open' ? 'belum ditutup.' : 'sudah ditutup.' }}
            </p>
            <PortalLocationCheck
                v-if="driver && ['home', 'attendance'].includes(section) && !overview.attendance"
                @recorded="recorded"
                @refresh="store.load"
            />
            <DriverDailyWork
                v-if="section === 'home' && driver"
                :overview="overview"
                :preparing-return="returnPreparationSession === overview.attendance?.id"
                @prepare="returnPreparationSession = overview.attendance?.id ?? null"
                @refresh="store.load"
                @note="store.recordNote"
                @started="serviceStarted"
                @lock="lock('work', $event)"
                @cancel="returnPreparationSession = null"
            />
            <MobileAttendanceSummary
                v-if="driver && ['home', 'attendance'].includes(section) && overview.attendance"
                :attendance="overview.attendance"
                :detail="section === 'attendance'"
                @refresh="store.load"
                @recorded="clockedOut"
                @lock="lock('attendance', $event)"
            />
            <UserDailyServices
                v-if="section === 'home' && !driver"
                :services="overview.services"
                :today="overview.service_date"
                @refresh="store.load"
                @lock="lock('user-work', $event)"
                @recorded="userConfirmed"
            />
        </template>
    </div>
</template>
