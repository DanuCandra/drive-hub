<script setup lang="ts">
import PortalSimulationControls from '@/components/app/PortalSimulationControls.vue';
import PortalSelect from '@/components/app/PortalSelect.vue';
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowLeft, ArrowRight, CarFront, CalendarDays, CloudOff, LogOut } from '@lucide/vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import DesignSystemBadge from '@/components/app/DesignSystemBadge.vue';
import PortalLoadingFrame from '@/components/app/PortalLoadingFrame.vue';
import DriverServiceForm from '@/components/app/DriverServiceForm.vue';
import DriverSessionDetails from '@/components/app/DriverSessionDetails.vue';
import { usePrototypeStore } from '@/stores/prototype';
import { prototypeAccounts, prototypeDriverDefaults, prototypeVehicles } from '@/mocks/prototype';
import {
    currentDriverSession,
    driverSessions,
    driverSessionStatus,
    filterDriverHistory,
    canChooseReturn,
} from '@/lib/driver-portal';
import { plannedDepartureAt, recognizedTimes } from '@/lib/prototype';
import {
    formatPrototypeDuration,
    formatPrototypeTime,
    toJakartaInput,
} from '@/lib/prototype-format';
import { roleHome } from '@/lib/prototype-navigation';
import type { WorkSession } from '@/types/prototype';

const store = usePrototypeStore();
const route = useRoute();
const router = useRouter();
const section = computed(() => route.meta.section as string);
const sessions = computed(() => driverSessions(store.data.sessions, store.account?.id ?? ''));
const current = computed(() =>
    currentDriverSession(sessions.value, store.account?.id ?? '', store.today),
);
const selected = computed(() => {
    const id = route.params.sessionId ?? route.query.session;
    return id ? sessions.value.find((s) => s.id === id) : current.value;
});
const defaults = computed(
    () =>
        prototypeDriverDefaults[store.account?.id ?? ''] ?? prototypeDriverDefaults['driver-budi']!,
);
const defaultVehicle = computed(() =>
    prototypeVehicles.find((v) => v.id === defaults.value.vehicleId)!,
);
const name = (id?: string) => prototypeAccounts.find((a) => a.id === id)?.name ?? 'Belum dipilih';
const vehicle = (session: WorkSession) => prototypeVehicles.find((v) => v.id === session.vehicleId);
const month = ref('all');
const historyStatus = ref('all');
const months = computed(() => [...new Set(sessions.value.map((s) => s.serviceDate.slice(0, 7)))]);
const history = computed(() =>
    filterDriverHistory(sessions.value, month.value, historyStatus.value),
);
const phase = ref<'departure' | 'return'>('departure');
const simulationAt = ref('');
const returnAllowed = computed(() => !!selected.value && canChooseReturn(selected.value));
const returnEditing = ref(false);
const returnFormOpen = computed(
    () => phase.value === 'return' && !event.value && (!returnUser.value || returnEditing.value),
);
const noteDrafts = ref({ departure: '', return: '' });
const noteDraft = computed({
    get: () => noteDrafts.value[phase.value],
    set: (value: string) => {
        noteDrafts.value[phase.value] = value;
    },
});
const notice = ref('');
const error = ref('');
const chosenAccount = ref(store.account!.login);
const switching = ref(false);
const returnUser = computed(() => selected.value?.returnSelections.at(-1));
const event = computed(() =>
    selected.value?.confirmations.find(
        (item) => item.type === (phase.value === 'departure' ? 'BOARDED' : 'DROPPED_OFF'),
    ),
);
watch(
    () => `${selected.value?.id}:${route.query.phase ?? ''}`,
    () => {
        phase.value =
            (route.query.phase === 'return' && returnAllowed.value) ||
            (selected.value?.calculated.startAt && !selected.value.calculated.endAt)
                ? 'return'
                : 'departure';
        returnEditing.value = false;
        noteDrafts.value = { departure: '', return: '' };
    },
    { immediate: true },
);
watch(
    [phase, () => selected.value?.id],
    () => {
        simulationAt.value = event.value
            ? toJakartaInput(event.value.confirmedAt)
            : `${selected.value?.serviceDate ?? store.today}T${phase.value === 'departure' ? '06:00' : '19:00'}`;
        notice.value = '';
        error.value = '';
    },
    { immediate: true },
);
watch(returnAllowed, (allowed) => {
    if (!allowed) phase.value = 'departure';
});
watch(
    () => route.fullPath,
    () => {
        notice.value = '';
        error.value = '';
    },
);

async function perform(action: () => Promise<void>, success = ''): Promise<void> {
    if (store.busy || switching.value) return;
    error.value = '';
    notice.value = '';
    try {
        await action();
        notice.value = success;
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : 'Belum berhasil. Coba lagi.';
        await nextTick();
        document.getElementById('driver-error')?.focus();
    }
}
function openService(targetPhase?: string): void {
    if (targetPhase === 'return' && current.value && !canChooseReturn(current.value)) return;
    void router.push({
        path: '/driver/service',
        query: current.value
            ? { session: current.value.id, ...(targetPhase ? { phase: targetPhase } : {}) }
            : {},
    });
}
function openHistory(id: string): void {
    void router.push({
        name: 'driver-history-detail',
        params: { sessionId: id },
    });
}
async function saved(): Promise<void> {
    returnEditing.value = false;
    await router.replace({
        path: '/driver/service',
        query: { session: current.value!.id, phase: phase.value },
    });
    notice.value = 'Layanan tersimpan.';
}
async function switchAccount(): Promise<void> {
    if (store.busy || switching.value) return;
    switching.value = true;
    error.value = '';
    try {
        await store.signIn(chosenAccount.value, 'drivehub');
        await router.replace(roleHome(store.account!.role));
        await store.load();
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : 'Akun belum dapat diganti.';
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
                    <h2>
                        {{
                            current?.serviceDate && current.serviceDate !== store.today
                                ? 'Layanan aktif'
                                : 'Layanan hari ini'
                        }}
                    </h2>
                    <span class="portal-origin">{{ current?.serviceDate ?? store.today }}</span>
                </div>
                <template v-if="current">
                    <section class="driver-work-panel portal-stack" aria-label="Layanan aktif">
                        <div class="ds-person-row">
                            <CarFront class="ds-person-icon" aria-hidden="true" />
                            <h3>{{ vehicle(current)?.plate }}</h3>
                        </div>
                        <p class="ds-section-note">
                            {{ vehicle(current)?.name }} · {{ current.origin }}
                        </p>
                        <DesignSystemBadge
                            :tone="
                                current.calculated.durationMinutes !== null ? 'success' : 'pending'
                            "
                            >{{ driverSessionStatus(current) }}</DesignSystemBadge
                        >
                        <button
                            v-for="item in ['departure', 'return'] as const"
                            :key="item"
                            type="button"
                            class="driver-phase-row"
                            :disabled="item === 'return' && !canChooseReturn(current)"
                            @click="openService(item)"
                        >
                            <span
                                ><strong>{{ item === 'departure' ? 'Berangkat' : 'Pulang' }}</strong
                                ><span>{{
                                    name(
                                        item === 'departure'
                                            ? current.userId
                                            : current.returnSelections.at(-1)?.userId,
                                    )
                                }}</span>
                            </span>
                            <span class="driver-phase-end">
                                <small
                                    v-if="
                                        current.confirmations.some(
                                            (e) =>
                                                e.type ===
                                                (item === 'departure' ? 'BOARDED' : 'DROPPED_OFF'),
                                        )
                                    "
                                    >{{
                                        formatPrototypeTime(
                                            current.confirmations.find(
                                                (e) =>
                                                    e.type ===
                                                    (item === 'departure'
                                                        ? 'BOARDED'
                                                        : 'DROPPED_OFF'),
                                            )?.confirmedAt ?? null,
                                            current.serviceDate,
                                        )
                                    }}</small
                                >
                                <ArrowRight class="ds-icon" aria-hidden="true" />
                            </span>
                        </button>
                        <div class="driver-work-time">
                            <h3>Waktu Kerja</h3>
                            <dl class="portal-recognized">
                                <div>
                                    <dt>Masuk</dt>
                                    <dd>
                                        {{
                                            formatPrototypeTime(
                                                recognizedTimes(current).startAt,
                                                current.serviceDate,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Pulang</dt>
                                    <dd>
                                        {{
                                            formatPrototypeTime(
                                                recognizedTimes(current).endAt,
                                                current.serviceDate,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Durasi</dt>
                                    <dd>
                                        {{
                                            formatPrototypeDuration(
                                                recognizedTimes(current).durationMinutes,
                                            )
                                        }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </section>
                    <DesignSystemButton
                        v-if="current.calculated.durationMinutes !== null"
                        @click="openHistory(current.id)"
                    >
                        Detail layanan<ArrowRight class="ds-icon" aria-hidden="true" />
                    </DesignSystemButton>
                </template>
                <template v-else>
                    <p class="ds-section-note">Pilih layanan untuk absensi masuk.</p>
                    <DesignSystemButton @click="openService()"
                        >Pilih layanan<ArrowRight class="ds-icon" aria-hidden="true"
                    /></DesignSystemButton>
                    <button
                        v-if="sessions[0]"
                        class="portal-history-row"
                        type="button"
                        @click="openHistory(sessions[0].id)"
                    >
                        <span
                            ><strong>Layanan terakhir</strong
                            ><span
                                >{{ sessions[0].serviceDate }} ·
                                {{ driverSessionStatus(sessions[0]) }}</span
                            ></span
                        ><ArrowRight class="ds-icon" aria-hidden="true" />
                    </button>
                </template>
            </template>

            <template v-else-if="section === 'history'">
                <div class="driver-filter-grid">
                    <div class="ds-field">
                        <label class="ds-label" for="history-month">Bulan</label
                        ><PortalSelect id="history-month" v-model="month" class="portal-select">
                            <option value="all">Semua bulan</option>
                            <option v-for="item in months" :key="item" :value="item">
                                {{ item }}
                            </option>
                        </PortalSelect>
                    </div>
                    <div class="ds-field">
                        <label class="ds-label" for="history-status">Status</label
                        ><PortalSelect
                            id="history-status"
                            v-model="historyStatus"
                            class="portal-select"
                        >
                            <option value="all">Semua status</option>
                            <option value="complete">Selesai</option>
                            <option value="incomplete">Belum lengkap</option>
                        </PortalSelect>
                    </div>
                </div>
                <p class="ds-section-note" role="status">{{ history.length }} sesi</p>
                <section v-if="!history.length" class="ds-data-state">
                    <CalendarDays class="ds-state-icon" aria-hidden="true" />
                    <h2>{{ sessions.length ? 'Tidak ada hasil' : 'Belum ada riwayat' }}</h2>
                    <DesignSystemButton
                        tone="secondary"
                        @click="
                            sessions.length
                                ? ((month = 'all'), (historyStatus = 'all'))
                                : openService()
                        "
                        >{{
                            sessions.length ? 'Reset filter' : 'Pilih layanan'
                        }}</DesignSystemButton
                    >
                </section>
                <button
                    v-for="item in history"
                    :key="item.id"
                    class="portal-history-row"
                    type="button"
                    @click="openHistory(item.id)"
                >
                    <span
                        ><strong>{{ item.serviceDate }} · {{ item.origin }}</strong
                        ><span
                            >{{ name(item.userId)
                            }}<template v-if="item.returnSelections.length">
                                → {{ name(item.returnSelections.at(-1)?.userId) }}</template
                            ></span
                        ><span
                            >{{ driverSessionStatus(item)
                            }}<template v-if="recognizedTimes(item).durationMinutes !== null">
                                ·
                                {{
                                    formatPrototypeDuration(recognizedTimes(item).durationMinutes)
                                }}</template
                            ></span
                        ></span
                    ><ArrowRight class="ds-icon" aria-hidden="true" />
                </button>
            </template>

            <template v-else-if="section === 'history-detail'">
                <DesignSystemButton
                    tone="quiet"
                    aria-label="Kembali ke riwayat"
                    @click="router.push('/driver/history')"
                    ><ArrowLeft class="ds-icon" aria-hidden="true" />Kembali</DesignSystemButton
                >
                <DriverSessionDetails v-if="selected" :session="selected" />
                <section v-else class="ds-data-state"><h2>Sesi tidak ditemukan</h2></section>
            </template>

            <template v-else-if="section === 'service'">
                <section v-if="!selected && route.query.session" class="ds-data-state">
                    <h2>Layanan tidak ditemukan</h2>
                    <DesignSystemButton tone="secondary" @click="router.replace('/driver/service')"
                        >Layanan hari ini</DesignSystemButton
                    >
                </section>
                <template v-else-if="!selected">
                    <h2>Berangkat</h2>
                    <p class="ds-section-note">{{ store.today }}</p>
                    <DriverServiceForm @saved="saved" />
                </template>
                <template v-else>
                    <div class="portal-section-heading">
                        <p class="ds-section-note">
                            {{ selected.serviceDate }} · {{ vehicle(selected)?.plate }}
                        </p>
                    </div>
                    <div class="driver-phase-switch" aria-label="Fase layanan">
                        <button
                            v-for="item in ['departure', 'return'] as const"
                            :key="item"
                            type="button"
                            :aria-pressed="phase === item"
                            :disabled="store.busy || (item === 'return' && !returnAllowed)"
                            @click="phase = item"
                        >
                            {{ item === 'departure' ? 'Berangkat' : 'Pulang' }}
                        </button>
                    </div>
                    <section
                        class="portal-stack driver-work-panel"
                        :aria-label="phase === 'departure' ? 'Layanan berangkat' : 'Layanan pulang'"
                    >
                        <template v-if="!returnFormOpen">
                            <h2>
                                {{
                                    name(
                                        phase === 'departure'
                                            ? selected.userId
                                            : returnUser?.userId,
                                    )
                                }}
                            </h2>
                            <DesignSystemBadge v-if="!event" tone="pending">{{
                                phase === 'departure' ? 'Menunggu User naik' : 'Menunggu User turun'
                            }}</DesignSystemBadge>
                            <dl class="portal-recognized">
                                <div v-if="phase === 'return' && returnUser">
                                    <dt>Tujuan akhir</dt>
                                    <dd>{{ returnUser.destination ?? selected.origin }}</dd>
                                </div>
                                <template v-if="phase === 'departure'"
                                    ><div>
                                        <dt>Jadwal jemput</dt>
                                        <dd>
                                            {{
                                                formatPrototypeTime(
                                                    selected.standard.pickupAt,
                                                    selected.serviceDate,
                                                )
                                            }}
                                            WIB
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>Berangkat dari {{ selected.origin }}</dt>
                                        <dd>
                                            {{
                                                formatPrototypeTime(
                                                    plannedDepartureAt(
                                                        selected.origin,
                                                        selected.standard,
                                                    ),
                                                    selected.serviceDate,
                                                )
                                            }}
                                            WIB
                                        </dd>
                                    </div></template
                                >
                                <div v-if="event">
                                    <dt>
                                        {{ phase === 'departure' ? 'User naik' : 'User turun' }}
                                    </dt>
                                    <dd>
                                        {{
                                            formatPrototypeTime(
                                                event.confirmedAt,
                                                selected.serviceDate,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div
                                    v-if="
                                        phase === 'return' &&
                                        returnUser &&
                                        (returnUser.destination ?? selected.origin) === 'AST'
                                    "
                                >
                                    <dt>Standar kembali AST</dt>
                                    <dd>{{ returnUser.standard.returnMinutes }} menit</dd>
                                </div>
                            </dl>
                        </template>
                        <DriverServiceForm
                            v-if="returnFormOpen"
                            :session="selected"
                            @saved="saved"
                        />
                        <DesignSystemButton
                            v-if="phase === 'return' && !event && returnUser"
                            tone="secondary"
                            :disabled="store.busy"
                            @click="returnEditing = !returnEditing"
                            >{{ returnEditing ? 'Batal' : 'Ubah layanan' }}</DesignSystemButton
                        >
                    </section>
                    <details :key="`${selected.id}-${phase}`" class="portal-demo-details">
                        <summary>Catatan (opsional)</summary>
                        <form
                            class="portal-stack"
                            @submit.prevent="
                                perform(async () => {
                                    await store.note(selected!.id, noteDraft, phase);
                                    noteDraft = '';
                                }, 'Catatan tersimpan.')
                            "
                        >
                            <label for="driver-note" class="ds-sr-only"
                                >Catatan {{ phase === 'departure' ? 'berangkat' : 'pulang' }}</label
                            ><textarea
                                id="driver-note"
                                v-model="noteDraft"
                                class="portal-textarea"
                                :disabled="store.busy"
                                placeholder="Tulis catatan"
                            /><DesignSystemButton
                                tone="secondary"
                                type="submit"
                                :busy="store.busy"
                                :disabled="!noteDraft.trim()"
                                >Simpan catatan</DesignSystemButton
                            >
                        </form>
                    </details>

                    <DesignSystemButton tone="secondary" @click="openHistory(selected.id)"
                        >Detail layanan<ArrowRight class="ds-icon" aria-hidden="true"
                    /></DesignSystemButton>
                </template>
            </template>

            <template v-else-if="section === 'account'">
                <section class="portal-stack" aria-label="Profil sopir">
                    <h2>{{ store.account?.name }}</h2>
                    <p class="ds-section-note">{{ store.account?.login }} · Sopir</p>
                    <div class="portal-section portal-stack">
                        <h3>Default layanan</h3>
                        <dl class="portal-recognized">
                            <div>
                                <dt>Kendaraan</dt>
                                <dd>{{ defaultVehicle.plate }}</dd>
                            </div>
                            <div>
                                <dt>Model</dt>
                                <dd>{{ defaultVehicle.name }}</dd>
                            </div>
                            <div>
                                <dt>User</dt>
                                <dd>{{ name(defaults.userId) }}</dd>
                            </div>
                            <div>
                                <dt>Tujuan pulang</dt>
                                <dd>{{ defaults.returnDestination }}</dd>
                            </div>
                        </dl>
                    </div>
                </section>
                <DesignSystemButton
                    tone="secondary"
                    @click="
                        perform(async () => {
                            store.signOut();
                            await router.replace('/login');
                        })
                    "
                    ><LogOut class="ds-icon" aria-hidden="true" />Keluar</DesignSystemButton
                >
            </template>
        </div>
        <PortalSimulationControls :key="route.fullPath">
            <template v-if="section === 'service' && selected">
                <div class="portal-stack">
                    <p>
                        {{
                            phase === 'departure'
                                ? selected.origin
                                : (returnUser?.destination ?? defaults.returnDestination)
                        }}
                        -
                        {{ name(phase === 'departure' ? selected.userId : returnUser?.userId) }}
                    </p>
                    <label for="driver-simulation-time" class="ds-label"
                        >Waktu konfirmasi (WIB)</label
                    >
                    <input
                        id="driver-simulation-time"
                        v-model="simulationAt"
                        type="datetime-local"
                        class="portal-select"
                        :disabled="store.busy || !!event"
                    />
                    <DesignSystemButton
                        :busy="store.busy"
                        :disabled="
                            !!event || (phase === 'return' && (!returnAllowed || !returnUser))
                        "
                        @click="
                            perform(
                                () =>
                                    store.simulateConfirmation(
                                        selected!.id,
                                        phase === 'departure' ? 'BOARDED' : 'DROPPED_OFF',
                                        simulationAt,
                                    ),
                                'Konfirmasi tersimpan.',
                            )
                        "
                        >{{
                            phase === 'departure'
                                ? 'Simulasikan User naik'
                                : 'Simulasikan User turun'
                        }}</DesignSystemButton
                    >
                </div>
            </template>
            <template v-if="section === 'account'">
                <div class="portal-stack">
                    <label for="driver-switch" class="ds-label">Akun</label
                    ><PortalSelect
                        id="driver-switch"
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
        <p v-if="error" id="driver-error" role="alert" tabindex="-1" class="ds-form-error">
            {{ error }}
        </p>
        <p v-if="notice" role="status" class="portal-notice">{{ notice }}</p>
    </PortalLoadingFrame>
</template>
