<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute } from 'vue-router';
import { ArrowLeft, RefreshCw, WifiOff } from '@lucide/vue';
import UserAttendanceCard from '@/components/app/UserAttendanceCard.vue';
import PortalHomeGreeting from '@/components/app/PortalHomeGreeting.vue';
import PortalRequestState from '@/components/app/PortalRequestState.vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import DesignSystemBadge from '@/components/app/DesignSystemBadge.vue';
import PortalSelect from '@/components/app/PortalSelect.vue';
import { Input } from '@/components/ui/input';
import { useUserAttendanceStore } from '@/stores/user-attendance';
import { useAuthStore } from '@/stores/auth';
import { userConfirmationStatus, type UserListScope } from '@/lib/user-attendance';
import type { AttendanceService } from '@/types/attendance';
import '../../../css/driver-attendance.css';
const store = useUserAttendanceStore();
const auth = useAuthStore();
const route = useRoute();
const section = computed(() => String(route.meta.section));
const scope = computed<UserListScope>(() => (section.value === 'history' ? 'history' : 'home'));
const month = ref('');
const status = ref<'' | 'pending' | 'confirmed'>('');
const offline = ref(!navigator.onLine);
const list = computed(() => store[scope.value]);
const requestStatus = computed(() =>
    section.value === 'history-detail'
        ? store.detailStatus
        : store[(scope.value + 'Status') as 'homeStatus' | 'historyStatus'],
);
const requestError = computed(() =>
    section.value === 'history-detail'
        ? store.detailError
        : store[(scope.value + 'Error') as 'homeError' | 'historyError'],
);
const meta = computed(() => store[(scope.value + 'Meta') as 'homeMeta' | 'historyMeta']);
const date = (value: string) =>
    new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(value + 'T00:00:00+07:00'));
const displayDate = computed(() =>
    section.value === 'history-detail'
        ? store.detail?.service_date
        : section.value === 'home'
          ? store.today
          : '',
);
async function load(page = 1, silent = false): Promise<void> {
    if (section.value === 'history-detail')
        await store.loadDetail(String(route.params.serviceId), silent);
    else
        await store.loadList(
            scope.value,
            page,
            section.value === 'history' ? { month: month.value, status: status.value } : {},
            silent,
        );
}
async function confirm(service: AttendanceService): Promise<void> {
    if (await store.confirm(service)) {
        await nextTick();
        document.getElementById('user-notice')?.focus();
        void load(meta.value.current_page, true);
    }
}
function visibleRefresh(): void {
    if (document.visibilityState === 'visible' && !store.saving && section.value !== 'history')
        void load(meta.value.current_page, true);
}
function networkChanged(): void {
    offline.value = !navigator.onLine;
    if (!offline.value) visibleRefresh();
}
watch(
    () => [route.fullPath, auth.account?.id],
    () => {
        store.notice = '';
        store.mutationError = '';
        void load();
    },
    { immediate: true },
);
let poll: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    poll = setInterval(visibleRefresh, 30000);
    document.addEventListener('visibilitychange', visibleRefresh);
    window.addEventListener('online', networkChanged);
    window.addEventListener('offline', networkChanged);
});
onBeforeUnmount(() => {
    clearInterval(poll);
    document.removeEventListener('visibilitychange', visibleRefresh);
    window.removeEventListener('online', networkChanged);
    window.removeEventListener('offline', networkChanged);
});
const canLeave = () => !store.saving || auth.account?.role !== 'user';
onBeforeRouteLeave(canLeave);
onBeforeRouteUpdate(canLeave);
</script>
<template>
    <div class="portal-stack">
        <PortalHomeGreeting v-if="section === 'home'" :name="auth.account?.name ?? ''" heading>
            <button
                type="button"
                class="ds-icon-button"
                aria-label="Perbarui layanan"
                :disabled="store.saving || requestStatus === 'loading'"
                @click="load()"
            >
                <RefreshCw class="ds-icon" aria-hidden="true" />
            </button>
        </PortalHomeGreeting>
        <div v-else class="portal-section-heading">
            <div>
                <p v-if="displayDate" class="portal-origin">{{ date(displayDate) }}</p>
            </div>
            <button
                type="button"
                class="ds-icon-button"
                aria-label="Perbarui layanan"
                :disabled="store.saving || requestStatus === 'loading'"
                @click="load()"
            >
                <RefreshCw class="ds-icon" aria-hidden="true" />
            </button>
        </div>
        <p v-if="offline" role="status" class="driver-api-alert">
            <WifiOff class="ds-icon" aria-hidden="true" />Offline. Sambungkan untuk konfirmasi.
        </p>
        <p v-if="store.notice" id="user-notice" class="portal-notice" role="status" tabindex="-1">
            {{ store.notice }}
        </p>
        <div
            v-if="store.mutationError && requestStatus !== 'error'"
            class="driver-api-alert"
            role="alert"
        >
            <p>{{ store.mutationError }}</p>
            <DesignSystemButton :disabled="store.saving" @click="load()"
                >Muat ulang</DesignSystemButton
            >
        </div>
        <RouterLink
            v-if="section === 'history-detail'"
            to="/user/history"
            class="driver-api-text-link"
            ><ArrowLeft class="ds-icon" aria-hidden="true" />Riwayat</RouterLink
        >
        <form v-if="section === 'history'" class="driver-filter-grid" @submit.prevent="load()">
            <div class="ds-field">
                <label class="ds-label" for="user-history-month">Bulan</label
                ><Input
                    id="user-history-month"
                    v-model="month"
                    class="ds-input"
                    type="month"
                    :disabled="store.saving"
                />
            </div>
            <div class="ds-field">
                <label class="ds-label" for="user-history-status">Status</label
                ><PortalSelect id="user-history-status" v-model="status" :disabled="store.saving"
                    ><option value="">Semua</option>
                    <option value="pending">Belum konfirmasi</option>
                    <option value="confirmed">Tercatat</option></PortalSelect
                >
            </div>
            <DesignSystemButton
                type="submit"
                :busy="requestStatus === 'loading'"
                :disabled="store.saving"
                >Tampilkan</DesignSystemButton
            >
        </form>
        <PortalRequestState
            v-if="requestStatus === 'loading' || requestStatus === 'idle'"
            mode="loading"
        />
        <PortalRequestState
            v-else-if="requestStatus === 'error'"
            mode="error"
            :message="requestError"
            @retry="load()"
        />
        <template v-else-if="section === 'history-detail'">
            <UserAttendanceCard
                v-if="store.detail"
                :service="store.detail"
                :saving="store.saving"
                :busy-id="store.busyId"
                detail
                @confirm="confirm"
            />
        </template>
        <template v-else>
            <PortalRequestState
                v-if="!list.length"
                mode="empty"
                :title="section === 'history' ? 'Belum ada riwayat' : 'Belum ada layanan'"
            >
                <DesignSystemButton
                    v-if="month || status"
                    @click="
                        month = '';
                        status = '';
                        load();
                    "
                    >Hapus filter</DesignSystemButton
                >
            </PortalRequestState>
            <template v-else-if="section === 'home'">
                <template v-for="service in list" :key="service.id">
                    <p v-if="service.service_date !== store.today" class="portal-origin">
                        {{ date(service.service_date) }}
                    </p>
                    <UserAttendanceCard
                        :service="service"
                        :saving="store.saving"
                        :busy-id="store.busyId"
                        @confirm="confirm"
                    />
                </template>
            </template>
            <template v-else>
                <RouterLink
                    v-for="service in list"
                    :key="service.id"
                    class="portal-history-row"
                    :to="'/user/history/' + service.id"
                    ><span
                        ><strong>{{ date(service.service_date) }}</strong
                        ><span
                            >{{ service.phase === 'departure' ? 'Berangkat' : 'Pulang' }} ·
                            {{ service.driver.name }}</span
                        ><DesignSystemBadge :tone="service.confirmation ? 'success' : 'pending'">{{
                            userConfirmationStatus(service)
                        }}</DesignSystemBadge></span
                    ><ArrowLeft class="ds-icon rotate-180" aria-hidden="true"
                /></RouterLink>
            </template>
            <div
                v-if="meta.last_page > 1"
                class="driver-api-pagination"
                aria-label="Halaman layanan"
            >
                <DesignSystemButton
                    :disabled="meta.current_page <= 1 || store.saving"
                    @click="load(meta.current_page - 1)"
                    >Sebelumnya</DesignSystemButton
                ><span>{{ meta.current_page }} / {{ meta.last_page }}</span
                ><DesignSystemButton
                    :disabled="meta.current_page >= meta.last_page || store.saving"
                    @click="load(meta.current_page + 1)"
                    >Berikutnya</DesignSystemButton
                >
            </div>
        </template>
        <div
            v-if="requestError && requestStatus === 'ready' && !store.mutationError"
            role="alert"
            class="driver-api-alert"
        >
            <p>{{ requestError }}</p>
            <DesignSystemButton :disabled="store.saving" @click="load()"
                >Coba lagi</DesignSystemButton
            >
        </div>
    </div>
</template>
