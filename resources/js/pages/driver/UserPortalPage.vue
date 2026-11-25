<script setup lang="ts">
import PortalSimulationControls from '@/components/app/PortalSimulationControls.vue';
import PortalSelect from '@/components/app/PortalSelect.vue';
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowLeft, CalendarDays, CloudOff, LogOut } from '@lucide/vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import DesignSystemBadge from '@/components/app/DesignSystemBadge.vue';
import PortalLoadingFrame from '@/components/app/PortalLoadingFrame.vue';
import UserServicePanel from '@/components/app/UserServicePanel.vue';
import { prototypeAccounts, prototypeStandards } from '@/mocks/prototype';
import { usePrototypeStore } from '@/stores/prototype';
import {
    currentUserServices,
    userEventType,
    userServices,
    userServiceStatus,
    type UserService,
} from '@/lib/user-portal';
import { formatPrototypeTime, toJakartaInput } from '@/lib/prototype-format';
import { roleHome } from '@/lib/prototype-navigation';

const store = usePrototypeStore();
const route = useRoute();
const router = useRouter();
const section = computed(() => route.meta.section as string);
const services = computed(() => userServices(store.data.sessions, store.account?.id ?? ''));
const current = computed(() => currentUserServices(services.value, store.today));
const selected = computed(() => {
    const id = route.params.sessionId ?? route.query.session;
    return services.value.filter(
        (s) =>
            (!id || s.session.id === id) && (!route.query.phase || s.phase === route.query.phase),
    );
});
const standard = computed(() => prototypeStandards.find((s) => s.userId === store.account?.id));
const requests = computed(() =>
    (store.data.requests ?? [])
        .filter((r) => r.userId === store.account?.id)
        .sort((a, b) => b.createdAt.localeCompare(a.createdAt)),
);
const month = ref('all');
const status = ref('all');
const months = computed(() => [
    ...new Set(services.value.map((s) => s.session.serviceDate.slice(0, 7))),
]);
const history = computed(() =>
    services.value.filter(
        (s) =>
            (month.value === 'all' || s.session.serviceDate.startsWith(month.value)) &&
            (status.value === 'all' ||
                s.session.confirmations.some((e) => e.type === userEventType(s.phase)) ===
                    (status.value === 'confirmed')),
    ),
);
const simulationOpen = ref(false);
const simulationKey = ref('');
const simulationAt = ref(toJakartaInput(new Date().toISOString()));
const serviceKey = (service: UserService) => `${service.session.id}:${service.phase}`;
const simulationServices = computed(() =>
    (section.value === 'home'
        ? current.value
        : ['service', 'history-detail'].includes(section.value)
          ? selected.value
          : []
    ).filter((s) => !s.session.confirmations.some((e) => e.type === userEventType(s.phase))),
);
watch(
    () => simulationServices.value.map(serviceKey).join(','),
    () => {
        if (!simulationServices.value.some((s) => serviceKey(s) === simulationKey.value)) {
            simulationKey.value = simulationServices.value[0]
                ? serviceKey(simulationServices.value[0])
                : '';
            simulationAt.value = toJakartaInput(new Date().toISOString());
        }
    },
    { immediate: true },
);
const requestDate = ref(store.today);
const targetTime = ref('');
const reason = ref('');
const formOpen = ref(false);
const cancelling = ref('');
const notice = ref('');
const error = ref('');
const chosenAccount = ref(store.account!.login);
const switching = ref(false);
watch(
    () => store.account?.id,
    () => {
        chosenAccount.value = store.account?.login ?? '';
        requestDate.value = store.today;
        targetTime.value = '';
        reason.value = '';
        formOpen.value = false;
        cancelling.value = '';
        month.value = 'all';
        status.value = 'all';
    },
);
watch(
    () => route.fullPath,
    () => {
        error.value = '';
        notice.value = '';
        cancelling.value = '';
        simulationOpen.value = false;
    },
);
async function perform(action: () => Promise<void>, success = ''): Promise<void> {
    if (store.busy || switching.value) return;
    notice.value = '';
    error.value = '';
    try {
        await action();
        notice.value = success;
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Belum berhasil. Coba lagi.';
        await nextTick();
        document.getElementById('user-error')?.focus();
    }
}
function details(service: UserService): void {
    void router.push({
        name: 'user-history-detail',
        params: { sessionId: service.session.id },
        query: { phase: service.phase },
    });
}
function confirm(service: UserService, at: string): void {
    void perform(() => store.confirm(service.session.id, userEventType(service.phase), at), '');
}
async function sendRequest(): Promise<void> {
    await perform(async () => {
        await store.requestSchedule({
            serviceDate: requestDate.value,
            targetTime: targetTime.value,
            reason: reason.value,
        });
        formOpen.value = false;
        targetTime.value = '';
        reason.value = '';
    }, 'Permintaan terkirim.');
}
async function switchAccount(): Promise<void> {
    if (store.busy || switching.value) return;
    switching.value = true;
    error.value = '';
    try {
        await store.signIn(chosenAccount.value, 'drivehub');
        await router.replace(roleHome(store.account!.role));
        await store.load();
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Akun belum dapat diganti.';
    } finally {
        switching.value = false;
    }
}
</script>
<template>
    <PortalLoadingFrame
        :loading="section !== 'account' && ['idle', 'loading'].includes(store.status)"
    >
        <section
            v-if="section !== 'account' && store.status === 'error'"
            class="ds-data-state"
            role="alert"
        >
            <CloudOff class="ds-state-icon" aria-hidden="true" />
            <h2>Gagal memuat data</h2>
            <DesignSystemButton tone="secondary" @click="store.load">Coba lagi</DesignSystemButton>
        </section>
        <div v-show="store.status !== 'error' || section === 'account'" class="portal-stack">
            <template v-if="section === 'home'">
                <div class="portal-section-heading">
                    <h2>Layanan Anda</h2>
                    <span class="portal-origin">{{ store.today }}</span>
                </div>
                <UserServicePanel
                    v-for="service in current"
                    :key="`${service.session.id}-${service.phase}`"
                    :service="service"
                    :busy="store.busy"
                    :show-date="service.session.serviceDate !== store.today"
                    :simulation-at="
                        simulationOpen && simulationKey === serviceKey(service)
                            ? simulationAt
                            : undefined
                    "
                    @confirm="confirm(service, $event)"
                />
                <section v-if="!current.length" class="ds-data-state">
                    <CalendarDays class="ds-state-icon" aria-hidden="true" />
                    <h3>Belum ada layanan</h3>
                    <p>Layanan muncul setelah sopir memilih Anda.</p>
                    <DesignSystemButton tone="secondary" @click="store.load"
                        >Periksa layanan</DesignSystemButton
                    >
                </section>
            </template>
            <template v-else-if="section === 'service' || section === 'history-detail'">
                <DesignSystemButton
                    tone="quiet"
                    @click="router.push(section === 'history-detail' ? '/user/history' : '/user')"
                    ><ArrowLeft class="ds-icon" aria-hidden="true" />{{
                        'Kembali'
                    }}</DesignSystemButton
                >
                <UserServicePanel
                    v-for="service in route.params.sessionId || route.query.session
                        ? selected
                        : current"
                    :key="`${service.session.id}-${service.phase}`"
                    :service="service"
                    :busy="store.busy"
                    detail
                    :simulation-at="
                        simulationOpen && simulationKey === serviceKey(service)
                            ? simulationAt
                            : undefined
                    "
                    @confirm="confirm(service, $event)"
                />
                <section
                    v-if="
                        !(route.params.sessionId || route.query.session ? selected : current).length
                    "
                    class="ds-data-state"
                >
                    <h2>Layanan tidak tersedia</h2>
                    <DesignSystemButton tone="secondary" @click="router.push('/user')"
                        >Ke beranda</DesignSystemButton
                    >
                </section>
            </template>
            <template v-else-if="section === 'history'">
                <div class="driver-filter-grid">
                    <div class="ds-field">
                        <label for="user-month" class="ds-label">Bulan</label
                        ><PortalSelect id="user-month" v-model="month" class="portal-select">
                            <option value="all">Semua bulan</option>
                            <option v-for="item in months" :key="item" :value="item">
                                {{ item }}
                            </option>
                        </PortalSelect>
                    </div>
                    <div class="ds-field">
                        <label for="user-history-status" class="ds-label">Status</label
                        ><PortalSelect
                            id="user-history-status"
                            v-model="status"
                            class="portal-select"
                        >
                            <option value="all">Semua status</option>
                            <option value="confirmed">Terkonfirmasi</option>
                            <option value="pending">Belum dikonfirmasi</option>
                        </PortalSelect>
                    </div>
                </div>
                <button
                    v-for="service in history"
                    :key="`${service.session.id}-${service.phase}`"
                    type="button"
                    class="portal-history-row user-history-row"
                    @click="details(service)"
                >
                    <strong
                        >{{ service.session.serviceDate }} ·
                        {{ service.phase === 'departure' ? 'Berangkat' : 'Pulang' }}</strong
                    ><span>{{
                        prototypeAccounts.find((a) => a.id === service.session.driverId)?.name
                    }}</span
                    ><small>{{ userServiceStatus(service) }}</small>
                </button>
                <section v-if="!history.length" class="ds-data-state">
                    <CalendarDays class="ds-state-icon" aria-hidden="true" />
                    <h2>{{ services.length ? 'Tidak ada hasil' : 'Belum ada riwayat' }}</h2>
                    <DesignSystemButton
                        v-if="services.length"
                        tone="secondary"
                        @click="
                            month = 'all';
                            status = 'all';
                        "
                        >Reset filter</DesignSystemButton
                    >
                </section>
            </template>
            <template v-else-if="section === 'requests'">
                <DesignSystemButton
                    v-if="!formOpen"
                    :disabled="store.busy || !standard"
                    @click="formOpen = true"
                    >Jemput lebih awal</DesignSystemButton
                >
                <form
                    v-show="formOpen"
                    class="portal-stack user-request-form"
                    aria-label="Jemput lebih awal"
                    :aria-busy="store.busy"
                    @submit.prevent="sendRequest"
                >
                    <p class="ds-section-note">Jadwal saat ini {{ standard?.pickupTime }} WIB</p>
                    <div class="ds-field">
                        <label for="request-date" class="ds-label">Tanggal jemput</label
                        ><input
                            id="request-date"
                            v-model="requestDate"
                            type="date"
                            :min="store.today"
                            required
                            class="portal-select"
                            :disabled="store.busy"
                        />
                    </div>
                    <div class="ds-field">
                        <label for="request-time" class="ds-label">Waktu jemput (WIB)</label
                        ><input
                            id="request-time"
                            v-model="targetTime"
                            type="time"
                            required
                            class="portal-select"
                            :disabled="store.busy"
                        />
                    </div>
                    <div class="ds-field">
                        <label for="request-reason" class="ds-label">Alasan</label
                        ><textarea
                            id="request-reason"
                            v-model.trim="reason"
                            maxlength="500"
                            required
                            class="portal-textarea"
                            :disabled="store.busy"
                        />
                    </div>
                    <DesignSystemButton type="submit" :busy="store.busy"
                        >Kirim permintaan</DesignSystemButton
                    ><DesignSystemButton
                        tone="quiet"
                        :disabled="store.busy"
                        @click="formOpen = false"
                        >Tutup</DesignSystemButton
                    >
                </form>
                <section v-if="!requests.length && !formOpen" class="ds-data-state">
                    <CalendarDays class="ds-state-icon" aria-hidden="true" />
                    <h2>Belum ada permintaan</h2>
                </section>
                <section
                    v-for="request in requests"
                    :key="request.id"
                    class="portal-section portal-stack user-request-item"
                >
                    <div class="portal-section-heading">
                        <h2>{{ request.serviceDate }}</h2>
                        <DesignSystemBadge
                            :tone="request.status === 'pending' ? 'review' : 'pending'"
                            >{{
                                request.status === 'pending' ? 'Menunggu peninjauan' : 'Dibatalkan'
                            }}</DesignSystemBadge
                        >
                    </div>
                    <dl class="portal-recognized">
                        <div>
                            <dt>Waktu diminta</dt>
                            <dd>{{ request.targetTime }} WIB</dd>
                        </div>
                        <div>
                            <dt>Jadwal saat diajukan</dt>
                            <dd>{{ request.referencePickupTime }} WIB</dd>
                        </div>
                    </dl>
                    <p>{{ request.reason }}</p>
                    <small class="ds-section-note"
                        >Diajukan {{ formatPrototypeTime(request.createdAt) }}</small
                    >
                    <template v-if="request.status === 'pending'"
                        ><DesignSystemButton
                            v-if="cancelling !== request.id"
                            tone="quiet"
                            :disabled="store.busy"
                            @click="cancelling = request.id"
                            >Batalkan permintaan</DesignSystemButton
                        >
                        <div v-else class="portal-stack">
                            <p>Batalkan permintaan ini?</p>
                            <DesignSystemButton
                                tone="danger"
                                :busy="store.busy"
                                @click="
                                    perform(async () => {
                                        await store.cancelRequest(request.id);
                                        cancelling = '';
                                    }, 'Permintaan dibatalkan.')
                                "
                                >Batalkan permintaan</DesignSystemButton
                            ><DesignSystemButton
                                tone="quiet"
                                :disabled="store.busy"
                                @click="cancelling = ''"
                                >Kembali</DesignSystemButton
                            >
                        </div></template
                    >
                </section>
            </template>
            <template v-else-if="section === 'account'">
                <section class="portal-stack" aria-label="Profil User">
                    <h2>{{ store.account?.name }}</h2>
                    <p class="ds-section-note">{{ store.account?.login }} · User</p>
                    <dl class="portal-recognized">
                        <div>
                            <dt>Jadwal jemput</dt>
                            <dd>{{ standard?.pickupTime ?? 'Belum tersedia' }} WIB</dd>
                        </div>
                    </dl>
                </section>
                <DesignSystemButton
                    tone="secondary"
                    :disabled="store.busy || switching"
                    @click="
                        perform(async () => {
                            store.signOut();
                            await router.replace('/login');
                        })
                    "
                    ><LogOut class="ds-icon" aria-hidden="true" />Keluar</DesignSystemButton
                >
            </template>
            <p v-if="notice" class="portal-notice" role="status">{{ notice }}</p>
        </div>
    </PortalLoadingFrame>
    <PortalSimulationControls :key="route.fullPath" @toggle="simulationOpen = $event">
        <template v-if="simulationServices.length">
            <div class="ds-field">
                <label for="user-simulation-service" class="ds-label">Konfirmasi</label>
                <PortalSelect
                    id="user-simulation-service"
                    v-model="simulationKey"
                    :disabled="store.busy"
                >
                    <option
                        v-for="service in simulationServices"
                        :key="serviceKey(service)"
                        :value="serviceKey(service)"
                    >
                        {{ service.session.serviceDate }} ·
                        {{ service.phase === 'departure' ? 'Berangkat' : 'Pulang' }} ·
                        {{ prototypeAccounts.find((a) => a.id === service.session.driverId)?.name }}
                    </option>
                </PortalSelect>
            </div>
            <div class="ds-field">
                <label for="user-simulation-time" class="ds-label">Waktu konfirmasi (WIB)</label>
                <input
                    id="user-simulation-time"
                    v-model="simulationAt"
                    type="datetime-local"
                    class="portal-select"
                    :disabled="store.busy"
                />
            </div>
        </template>
        <template v-if="section === 'account'">
            <div class="portal-stack">
                <label for="user-switch-account" class="ds-label">Akun</label
                ><PortalSelect
                    id="user-switch-account"
                    v-model="chosenAccount"
                    class="portal-select"
                    :disabled="store.busy || switching"
                >
                    <option
                        v-for="account in prototypeAccounts"
                        :key="account.id"
                        :value="account.login"
                    >
                        {{ account.login }} · {{ account.name }}
                    </option></PortalSelect
                ><DesignSystemButton :busy="store.busy || switching" @click="switchAccount"
                    >Gunakan akun</DesignSystemButton
                >
            </div>
        </template>
    </PortalSimulationControls>
    <p
        v-if="error"
        id="user-error"
        class="ds-form-error portal-action-error"
        role="alert"
        tabindex="-1"
    >
        {{ error }}
    </p>
</template>
