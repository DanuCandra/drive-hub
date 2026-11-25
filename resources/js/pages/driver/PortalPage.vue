<script setup lang="ts">
import PortalSelect from '@/components/app/PortalSelect.vue';
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowRight, CalendarDays, CloudOff, LogOut } from '@lucide/vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import PortalSessionSummary from '@/components/app/PortalSessionSummary.vue';
import PortalLoadingFrame from '@/components/app/PortalLoadingFrame.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    prototypeAccounts,
    prototypeDriverDefaults,
    prototypeStandards,
    prototypeVehicles,
} from '@/mocks/prototype';
import { usePrototypeStore } from '@/stores/prototype';
import {
    calculateSessionWorkTimes,
    demoTimestamp,
    plannedDepartureAt,
    recognizedTimes,
} from '@/lib/prototype';
import {
    formatPrototypeDuration,
    formatPrototypeTime,
    toJakartaInput,
} from '@/lib/prototype-format';
import { roleHome } from '@/lib/prototype-navigation';
import type { Origin } from '@/types/prototype';

const store = usePrototypeStore();
const route = useRoute();
const router = useRouter();
const section = computed(() => route.meta.section as 'home' | 'service' | 'history' | 'account');
const isDriver = computed(() => store.account?.role === 'driver');
const isUser = computed(() => store.account?.role === 'user');
const isReviewer = computed(() => ['ga', 'it'].includes(store.account?.role ?? ''));
const sessions = computed(() =>
    [...store.visibleSessions].sort((a, b) => b.selectedAt.localeCompare(a.selectedAt)),
);
const session = computed(() =>
    route.query.new === '1' && isDriver.value
        ? undefined
        : route.query.session
          ? sessions.value.find((s) => s.id === route.query.session)
          : sessions.value[0],
);
const auto = computed(() => (session.value ? calculateSessionWorkTimes(session.value) : null));
const recognized = computed(() => (session.value ? recognizedTimes(session.value) : null));
const serviceDate = computed(() => store.today);
const defaults = computed(
    () =>
        prototypeDriverDefaults[store.account?.id ?? ''] ?? prototypeDriverDefaults['driver-budi']!,
);
const userId = ref(defaults.value.userId);
const origin = ref<Origin>('AST');
const vehicleId = ref(
    prototypeVehicles.find((v) => v.defaultDriverId === store.account?.id)?.id ?? 'avanza',
);
const standard = computed(() => prototypeStandards.find((s) => s.userId === userId.value)!);
const plan = computed(() =>
    plannedDepartureAt(origin.value, {
        pickupAt: demoTimestamp(`${serviceDate.value || store.today}T${standard.value.pickupTime}`),
        ...standard.value,
    }),
);
const returnUserId = ref(defaults.value.userId);
const returnSelection = computed(() => session.value?.returnSelections.at(-1));
const returnDone = computed(() =>
    session.value?.confirmations.some((e) => e.type === 'DROPPED_OFF'),
);
const noteDrafts = ref({ departure: '', return: '' });
const notePhases = [
    {
        id: 'departure' as const,
        title: 'Berangkat · Absensi masuk',
        placeholder: 'Contoh: User terlambat naik karena rapat.',
    },
    {
        id: 'return' as const,
        title: 'Pulang · Absensi pulang',
        placeholder: 'Contoh: macet saat kembali ke AST.',
    },
];
const allowedConfirmations = computed(() =>
    [
        {
            type: 'BOARDED' as const,
            userId: session.value?.userId,
            label: 'Berangkat - Sudah naik',
        },
        {
            type: 'DROPPED_OFF' as const,
            userId: returnSelection.value?.userId,
            label: 'Pulang - Sudah turun',
        },
    ].filter(
        (phase) =>
            phase.userId === store.account?.id &&
            !session.value?.confirmations.some((e) => e.type === phase.type),
    ),
);
const confirmationAt = ref('');
const confirmationType = ref<'BOARDED' | 'DROPPED_OFF'>('BOARDED');
const reviewReason = ref('');
const revisedStart = ref('');
const revisedEnd = ref('');
const chosenAccount = ref(store.account?.login ?? 'DRV001');
const error = ref('');
const notice = ref('');
const switching = ref(false);
const lastReview = computed(() => session.value?.reviews.at(-1));
watch(
    () => store.account?.id,
    () => {
        vehicleId.value =
            prototypeVehicles.find((v) => v.defaultDriverId === store.account?.id)?.id ?? 'avanza';
        chosenAccount.value = store.account?.login ?? 'DRV001';
        userId.value = defaults.value.userId;
    },
);
watch(
    () =>
        `${session.value?.id}:${session.value?.confirmations.length}:${session.value?.revisions.length}:${session.value?.returnSelections.length}:${store.account?.id}`,
    () => {
        confirmationType.value = allowedConfirmations.value[0]?.type ?? 'BOARDED';
        returnUserId.value = returnSelection.value?.userId ?? defaults.value.userId;
        confirmationAt.value = `${session.value?.serviceDate ?? store.today}T${confirmationType.value === 'BOARDED' ? '06:00' : '19:00'}`;
        revisedStart.value = toJakartaInput(recognized.value?.startAt ?? null);
        revisedEnd.value = toJakartaInput(recognized.value?.endAt ?? null);
    },
    { immediate: true },
);
watch(
    () => session.value?.id,
    () => {
        noteDrafts.value = { departure: '', return: '' };
    },
);
watch(confirmationType, (type) => {
    confirmationAt.value = `${session.value?.serviceDate ?? store.today}T${type === 'BOARDED' ? '06:00' : '19:00'}`;
});
watch(
    () => route.fullPath,
    () => {
        error.value = '';
        notice.value = '';
    },
);
async function perform(action: () => Promise<void>, success: string): Promise<void> {
    if (store.busy) return;
    error.value = '';
    notice.value = '';
    try {
        await action();
        notice.value = success;
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : 'Aksi belum berhasil. Coba lagi.';
        await nextTick();
        document.getElementById('portal-action-error')?.focus();
    }
}
async function create(): Promise<void> {
    await perform(async () => {
        await store.create({
            userId: userId.value,
            vehicleId: vehicleId.value,
            origin: origin.value,
        });
        await router.push(`${roleHome(store.account!.role)}/service`);
    }, 'Layanan berangkat tersimpan.');
}
function openSession(id: string): void {
    void router.push({ path: `${roleHome(store.account!.role)}/service`, query: { session: id } });
}
async function switchAccount(): Promise<void> {
    if (switching.value) return;
    switching.value = true;
    await perform(async () => {
        await store.signIn(chosenAccount.value, 'drivehub');
        await router.replace(roleHome(store.account!.role));
        await store.load();
    }, 'Akun diganti.');
    switching.value = false;
}
async function signOut(): Promise<void> {
    await perform(async () => {
        store.signOut();
        await router.replace('/login');
    }, '');
}
</script>

<template>
    <PortalLoadingFrame
        :loading="section !== 'account' && (store.status === 'idle' || store.status === 'loading')"
    >
        <template v-if="section === 'account'">
            <p>{{ store.account?.name }}</p>
            <p class="ds-section-note">
                ID {{ store.account?.login }} · {{ store.account?.role.toUpperCase() }}
            </p>

            <details class="portal-demo-details">
                <summary>Kontrol simulasi</summary>
                <div class="portal-stack">
                    <Label for="switch-account" class="ds-label">Akun</Label
                    ><PortalSelect
                        id="switch-account"
                        v-model="chosenAccount"
                        class="portal-select"
                        :disabled="store.busy || switching"
                    >
                        <option v-for="a in prototypeAccounts" :key="a.id" :value="a.login">
                            {{ a.login }} · {{ a.name }}
                        </option>
                    </PortalSelect>
                    <DesignSystemButton :busy="store.busy || switching" @click="switchAccount"
                        >Gunakan akun</DesignSystemButton
                    >
                </div>
            </details>
            <DesignSystemButton
                tone="secondary"
                :disabled="store.busy || switching"
                @click="signOut"
                ><LogOut class="ds-icon" aria-hidden="true" />Keluar</DesignSystemButton
            >
        </template>

        <section v-else-if="store.status === 'error'" class="ds-data-state" role="alert">
            <CloudOff class="ds-state-icon" aria-hidden="true" />
            <h2>Data belum dapat dimuat</h2>
            <p>{{ store.error }}</p>
            <DesignSystemButton tone="secondary" @click="store.load">Coba lagi</DesignSystemButton>
        </section>

        <template v-else-if="section === 'history'">
            <p v-if="!sessions.length" class="portal-empty-copy">Belum ada sesi tersimpan.</p>
            <button
                v-for="item in sessions"
                :key="item.id"
                type="button"
                class="portal-history-row"
                @click="openSession(item.id)"
            >
                <span
                    ><strong>{{ item.serviceDate }} · {{ item.origin }}</strong
                    ><span
                        >{{ prototypeAccounts.find((a) => a.id === item.userId)?.name }} ·
                        {{
                            item.returnSelections.at(-1)
                                ? `Pulang: ${prototypeAccounts.find((a) => a.id === item.returnSelections.at(-1)?.userId)?.name} ·`
                                : ''
                        }}
                        {{ formatPrototypeDuration(recognizedTimes(item).durationMinutes) }}</span
                    ></span
                ><ArrowRight class="ds-icon" aria-hidden="true" />
            </button>
        </template>

        <template v-else-if="section === 'home' && isDriver && !session && !route.query.session">
            <h2>Mulai layanan hari ini</h2>

            <DesignSystemButton class="ds-full-width" @click="router.push('/driver/service')">
                Pilih layanan<ArrowRight class="ds-icon" aria-hidden="true" />
            </DesignSystemButton>
        </template>

        <template v-else-if="!session">
            <template v-if="isDriver && !route.query.session">
                <h2>Pilih layanan berangkat</h2>

                <form
                    class="portal-stack portal-form"
                    :aria-busy="store.busy"
                    @submit.prevent="create"
                >
                    <p class="ds-section-note">Layanan hari ini · {{ serviceDate }}</p>
                    <div class="ds-field">
                        <Label for="service-origin" class="ds-label">Asal operasional</Label
                        ><PortalSelect
                            id="service-origin"
                            v-model="origin"
                            class="portal-select"
                            :disabled="store.busy"
                        >
                            <option>AST</option>
                            <option>MESS</option>
                        </PortalSelect>
                    </div>
                    <div class="ds-field">
                        <Label for="service-vehicle" class="ds-label">Kendaraan</Label
                        ><PortalSelect
                            id="service-vehicle"
                            v-model="vehicleId"
                            class="portal-select"
                            :disabled="store.busy"
                        >
                            <option
                                v-for="vehicle in prototypeVehicles"
                                :key="vehicle.id"
                                :value="vehicle.id"
                            >
                                {{ vehicle.plate }} · {{ vehicle.name }}
                            </option>
                        </PortalSelect>
                    </div>
                    <div class="ds-field">
                        <Label for="service-user" class="ds-label">User berangkat</Label
                        ><PortalSelect
                            id="service-user"
                            v-model="userId"
                            class="portal-select"
                            :disabled="store.busy"
                        >
                            <option
                                v-for="person in prototypeAccounts.filter((a) => a.role === 'user')"
                                :key="person.id"
                                :value="person.id"
                            >
                                {{ person.name }}
                            </option>
                        </PortalSelect>
                    </div>

                    <div class="portal-plan" aria-live="polite" aria-atomic="true">
                        <h3>Jadwal dari GA</h3>
                        <dl class="portal-recognized">
                            <div>
                                <dt>Jemput User</dt>
                                <dd>{{ standard.pickupTime }} WIB</dd>
                            </div>
                            <div>
                                <dt>Berangkat dari {{ origin }}</dt>
                                <dd>{{ formatPrototypeTime(plan, serviceDate) }} WIB</dd>
                            </div>
                            <div v-if="origin === 'AST'">
                                <dt>Standar tempuh pergi</dt>
                                <dd>{{ standard.outboundMinutes }} menit</dd>
                            </div>
                        </dl>
                    </div>
                    <DesignSystemButton type="submit" class="ds-full-width" :busy="store.busy"
                        >Simpan layanan berangkat<ArrowRight class="ds-icon" aria-hidden="true"
                    /></DesignSystemButton>
                </form>
            </template>
            <section v-else class="ds-data-state">
                <CalendarDays class="ds-state-icon" aria-hidden="true" />
                <h2>{{ route.query.session ? 'Layanan tidak tersedia' : 'Belum ada layanan' }}</h2>
                <p>
                    {{ isUser ? 'Menunggu layanan dari Driver.' : 'Belum ada layanan tersedia.' }}
                </p>
                <DesignSystemButton
                    tone="secondary"
                    @click="router.push(`${roleHome(store.account!.role)}/account`)"
                    >Buka akun</DesignSystemButton
                >
            </section>
        </template>

        <template v-else>
            <div v-if="section === 'home'" class="portal-section-heading">
                <h2>Layanan terbaru</h2>
                <span class="portal-origin">{{ session.origin }}</span>
            </div>
            <PortalSessionSummary :session="session" />
            <DesignSystemButton
                v-if="section === 'home'"
                class="ds-full-width"
                @click="openSession(session.id)"
                >Lihat layanan<ArrowRight class="ds-icon" aria-hidden="true"
            /></DesignSystemButton>
            <DesignSystemButton
                v-if="
                    section === 'home' &&
                    isDriver &&
                    auto?.endAt &&
                    session.serviceDate !== store.today
                "
                tone="secondary"
                :disabled="store.busy"
                @click="
                    router.push({
                        path: `${roleHome(store.account!.role)}/service`,
                        query: { new: '1' },
                    })
                "
                >Pilih layanan hari ini</DesignSystemButton
            >
            <template v-if="section !== 'home'">
                <section
                    v-if="isDriver && !returnDone"
                    class="portal-section portal-stack"
                    aria-labelledby="return-title"
                >
                    <h3 id="return-title">Layanan pulang</h3>
                    <details class="portal-demo-details" :open="!returnSelection">
                        <summary>
                            {{ returnSelection ? 'Ganti User pulang' : 'Pilih User pulang' }}
                        </summary>
                        <form
                            class="portal-stack"
                            @submit.prevent="
                                perform(
                                    () => store.selectReturn(session!.id, returnUserId),
                                    'Layanan pulang tersimpan.',
                                )
                            "
                        >
                            <Label for="return-user" class="ds-label">User pulang</Label>
                            <PortalSelect
                                id="return-user"
                                v-model="returnUserId"
                                class="portal-select"
                                :disabled="store.busy"
                            >
                                <option
                                    v-for="person in prototypeAccounts.filter(
                                        (a) => a.role === 'user',
                                    )"
                                    :key="person.id"
                                    :value="person.id"
                                >
                                    {{ person.name }}
                                </option>
                            </PortalSelect>

                            <DesignSystemButton
                                type="submit"
                                :busy="store.busy"
                                :disabled="returnSelection?.userId === returnUserId"
                                >Simpan layanan pulang</DesignSystemButton
                            >
                        </form>
                    </details>
                </section>
                <section class="portal-stack portal-section" aria-labelledby="evidence-title">
                    <h3 id="evidence-title">Bukti konfirmasi</h3>
                    <p v-if="!session.confirmations.length" class="ds-section-note">
                        Belum ada konfirmasi.
                    </p>
                    <div
                        v-for="event in session.confirmations"
                        :key="event.id"
                        class="portal-evidence"
                    >
                        <strong>{{
                            event.type === 'BOARDED' ? 'Naik · Berangkat' : 'Turun · Pulang'
                        }}</strong><span>{{ formatPrototypeTime(event.confirmedAt) }}</span
                        ><small
                            >Oleh
                            {{ prototypeAccounts.find((a) => a.id === event.actorId)?.name }}</small
                        >
                    </div>
                </section>
                <section
                    v-if="isUser"
                    class="portal-stack portal-section"
                    aria-labelledby="confirm-title"
                >
                    <h3 id="confirm-title">Konfirmasi layanan Anda</h3>
                    <p v-if="!allowedConfirmations.length" class="ds-section-note">
                        Konfirmasi tersimpan.
                    </p>
                    <template v-else>
                        <Label for="confirmation-type" class="ds-label">Layanan</Label
                        ><PortalSelect
                            id="confirmation-type"
                            v-model="confirmationType"
                            class="portal-select"
                            :disabled="store.busy"
                        >
                            <option
                                v-for="phase in allowedConfirmations"
                                :key="phase.type"
                                :value="phase.type"
                            >
                                {{ phase.label }}
                            </option>
                        </PortalSelect>
                        <details class="portal-demo-details">
                            <summary>Kontrol simulasi</summary>
                            <div class="portal-stack">
                                <Label for="confirmation-time" class="ds-label"
                                    >Waktu konfirmasi (WIB)</Label
                                ><Input
                                    id="confirmation-time"
                                    v-model="confirmationAt"
                                    type="datetime-local"
                                    class="ds-input"
                                    :disabled="store.busy"
                                />
                            </div>
                        </details>
                        <DesignSystemButton
                            :busy="store.busy"
                            @click="
                                perform(
                                    () =>
                                        store.confirm(
                                            session!.id,
                                            confirmationType,
                                            confirmationAt,
                                        ),
                                    'Konfirmasi tersimpan.',
                                )
                            "
                            >{{
                                confirmationType === 'BOARDED' ? 'Sudah naik' : 'Sudah turun'
                            }}</DesignSystemButton
                        >
                    </template>
                </section>
                <section
                    v-if="isDriver"
                    class="portal-stack portal-section"
                    aria-labelledby="chronology-title"
                >
                    <h3 id="chronology-title">Catatan absensi</h3>

                    <details
                        v-for="phase in notePhases"
                        :key="phase.id"
                        class="portal-demo-details"
                    >
                        <summary>{{ phase.title }}</summary>
                        <form
                            class="portal-stack"
                            @submit.prevent="
                                perform(async () => {
                                    await store.note(session!.id, noteDrafts[phase.id], phase.id);
                                    noteDrafts[phase.id] = '';
                                }, 'Catatan tersimpan.')
                            "
                        >
                            <Label class="ds-label" :for="`note-${phase.id}`"
                                >Catatan
                                {{ phase.id === 'departure' ? 'berangkat' : 'pulang' }}
                                (opsional)</Label
                            ><textarea
                                :id="`note-${phase.id}`"
                                v-model="noteDrafts[phase.id]"
                                class="portal-textarea"
                                :disabled="store.busy"
                                :placeholder="phase.placeholder"
                            /><DesignSystemButton
                                tone="secondary"
                                type="submit"
                                :busy="store.busy"
                                :disabled="!noteDrafts[phase.id].trim()"
                                >Simpan catatan</DesignSystemButton
                            >
                        </form>
                    </details>
                </section>
                <section v-if="session.notes.length" class="portal-stack portal-section">
                    <h3>Catatan Driver</h3>
                    <div
                        v-for="(note, index) in session.notes"
                        :key="index"
                        class="portal-evidence"
                    >
                        <strong>{{
                            note.phase === 'departure'
                                ? 'Berangkat · Absensi masuk'
                                : note.phase === 'return'
                                  ? 'Pulang · Absensi pulang'
                                  : 'Catatan umum'
                        }}</strong>
                        <p>{{ note.text }}</p>
                        <small>{{ formatPrototypeTime(note.at) }}</small>
                    </div>
                </section>
                <section
                    v-if="isReviewer"
                    class="portal-stack portal-section"
                    aria-labelledby="review-title"
                >
                    <h3 id="review-title">Peninjauan absensi</h3>

                    <form
                        v-if="recognized?.startAt && recognized.endAt"
                        class="portal-stack"
                        @submit.prevent="
                            perform(
                                () =>
                                    store.revise(
                                        session!.id,
                                        {
                                            startAt: demoTimestamp(revisedStart),
                                            endAt: demoTimestamp(revisedEnd),
                                            durationMinutes: null,
                                        },
                                        reviewReason,
                                    ),
                                'Koreksi tersimpan.',
                            )
                        "
                    >
                        <Label for="recognized-start" class="ds-label">Jam masuk diakui (WIB)</Label
                        ><Input
                            id="recognized-start"
                            v-model="revisedStart"
                            type="datetime-local"
                            class="ds-input"
                            required
                            :disabled="store.busy"
                        />
                        <Label for="recognized-end" class="ds-label">Jam pulang diakui (WIB)</Label
                        ><Input
                            id="recognized-end"
                            v-model="revisedEnd"
                            type="datetime-local"
                            class="ds-input"
                            required
                            :disabled="store.busy"
                        />
                        <Label for="review-reason" class="ds-label">Alasan / bukti peninjauan</Label
                        ><textarea
                            id="review-reason"
                            v-model="reviewReason"
                            class="portal-textarea"
                            required
                            :disabled="store.busy"
                        />
                        <DesignSystemButton type="submit" :busy="store.busy"
                            >Simpan koreksi</DesignSystemButton
                        >
                        <DesignSystemButton
                            tone="secondary"
                            :disabled="store.busy || !reviewReason.trim()"
                            @click="
                                perform(
                                    () =>
                                        store.review(
                                            session!.id,
                                            lastReview?.action === 'verified'
                                                ? 'reopened'
                                                : 'verified',
                                            reviewReason,
                                        ),
                                    'Status review tersimpan.',
                                )
                            "
                            >{{
                                lastReview?.action === 'verified'
                                    ? 'Buka kembali review'
                                    : 'Verifikasi'
                            }}</DesignSystemButton
                        >
                    </form>
                    <p v-else class="ds-section-note">Menunggu konfirmasi berangkat dan pulang.</p>
                </section>
                <section
                    v-if="session.revisions.length || session.reviews.length"
                    class="portal-stack portal-section"
                >
                    <h3>Jejak review</h3>
                    <div
                        v-for="revision in session.revisions"
                        :key="revision.id"
                        class="portal-evidence"
                    >
                        <strong>{{
                            prototypeAccounts.find((a) => a.id === revision.actorId)?.name
                        }}</strong>
                        <p>{{ revision.reason }}</p>
                        <small
                            >Masuk: {{ formatPrototypeTime(revision.before.startAt) }} →
                            {{ formatPrototypeTime(revision.after.startAt) }}<br />Pulang:
                            {{ formatPrototypeTime(revision.before.endAt) }} →
                            {{ formatPrototypeTime(revision.after.endAt) }}<br />{{
                                formatPrototypeTime(revision.at)
                            }}</small
                        >
                    </div>
                    <div
                        v-for="(review, index) in session.reviews"
                        :key="index"
                        class="portal-evidence"
                    >
                        <strong
                            >{{
                                review.action === 'verified'
                                    ? 'Diverifikasi'
                                    : 'Review dibuka kembali'
                            }}
                            ·
                            {{
                                prototypeAccounts.find((a) => a.id === review.actorId)?.name
                            }}</strong
                        >
                        <p>{{ review.reason }}</p>
                        <small>{{ formatPrototypeTime(review.at) }}</small>
                    </div>
                </section>
            </template>
        </template>
        <p v-if="error" id="portal-action-error" tabindex="-1" role="alert" class="ds-form-error">
            {{ error }}
        </p>
        <p v-if="notice" role="status" class="portal-notice">{{ notice }}</p>
    </PortalLoadingFrame>
</template>
