<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import { ArrowLeft, ArrowRight, CarFront, RefreshCw, WifiOff } from '@lucide/vue';
import PortalHomeGreeting from '@/components/app/PortalHomeGreeting.vue';
import PortalRequestState from '@/components/app/PortalRequestState.vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import DesignSystemBadge from '@/components/app/DesignSystemBadge.vue';
import PortalSelect from '@/components/app/PortalSelect.vue';
import DriverAttendanceForm from '@/components/app/DriverAttendanceForm.vue';
import DriverAttendanceDetails from '@/components/app/DriverAttendanceDetails.vue';
import { Input } from '@/components/ui/input';
import { useDriverAttendanceStore } from '@/stores/driver-attendance';
import { useAuthStore } from '@/stores/auth';
import {
    formatAttendanceDuration,
    formatAttendanceTime,
    serviceForPhase,
} from '@/lib/driver-attendance';
import type { AttendanceSession, ServicePhase, ServiceSelection } from '@/types/attendance';
import '../../../css/driver-attendance.css';

const store = useDriverAttendanceStore();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const section = computed(() => String(route.meta.section));
const context = computed(() => store.context);
const current = computed(() => context.value?.current_session ?? null);
const displayDate = computed(() =>
    section.value === 'history-detail'
        ? store.detailStatus === 'ready' && store.detail?.id === String(route.params.sessionId)
            ? store.detail.service_date
            : null
        : section.value === 'history'
          ? null
          : (current.value?.service_date ?? context.value?.service_date),
);
const phase = computed<ServicePhase>(() =>
    route.query.phase === 'return' &&
    (current.value?.return_available || serviceForPhase(current.value, 'return'))
        ? 'return'
        : 'departure',
);
const selectedService = computed(() => serviceForPhase(current.value, phase.value));
const editing = ref(false);
const refreshToken = ref(0);
const form = ref<InstanceType<typeof DriverAttendanceForm> | null>(null);
const note = ref('');
const noteOpen = ref(false);
const noteError = ref('');
const offline = ref(!navigator.onLine);
const month = ref('');
const statusFilter = ref<'' | 'pending' | 'completed' | 'needs_review'>('');
const readonly = computed(
    () =>
        !!current.value &&
        (current.value.status === 'completed' ||
            current.value.review_status === 'verified' ||
            !!selectedService.value?.confirmation ||
            (phase.value === 'departure' && current.value.revisions.length > 0)),
);
const showForm = computed(() => !readonly.value && (editing.value || !selectedService.value));
const noteKey = computed(
    () =>
        'drivehub:driver-note:v1:' + auth.account?.id + ':' + current.value?.id + ':' + phase.value,
);
const date = (value: string) =>
    new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(value + 'T00:00:00+07:00'));
const sessionLabel = (session: AttendanceSession) =>
    session.review_status === 'needs_review'
        ? 'Perlu pemeriksaan'
        : session.review_status === 'verified'
          ? 'Diverifikasi'
          : session.status === 'completed'
            ? 'Selesai'
            : session.return_available
              ? 'Dalam layanan'
              : 'Menunggu User naik';
const sessionTone = (session: AttendanceSession) =>
    session.review_status === 'needs_review'
        ? ('review' as const)
        : session.status === 'completed' || session.review_status === 'verified'
          ? ('success' as const)
          : ('pending' as const);
let poll: ReturnType<typeof setInterval> | undefined;
let noteRestoring = false;

async function refresh(): Promise<void> {
    await store.loadContext();
    if (store.contextStatus === 'ready' && !store.contextError) refreshToken.value++;
    if (section.value === 'history') await loadHistory();
    if (section.value === 'history-detail') await store.loadDetail(String(route.params.sessionId));
}
async function loadHistory(page = 1): Promise<void> {
    await store.loadHistory(page, { month: month.value, status: statusFilter.value });
}
function goPhase(value: ServicePhase): void {
    if (
        store.saving ||
        (value === 'return' &&
            !current.value?.return_available &&
            !serviceForPhase(current.value, 'return'))
    )
        return;
    editing.value = false;
    void router.push({ path: '/driver/service', query: { phase: value } });
}
async function saveSelection(selection: ServiceSelection): Promise<void> {
    const editor = form.value;
    const draftKey = editor?.draftKey();
    if (await store.saveService(phase.value, selection)) {
        editor?.clearDraft(draftKey);
        editing.value = false;
        await nextTick();
        document.getElementById('driver-notice')?.focus();
    }
}
async function saveNote(): Promise<void> {
    noteError.value = '';
    if (!note.value.trim()) {
        noteError.value = 'Isi catatan terlebih dahulu.';
        return;
    }
    const draftKey = noteKey.value;
    if (current.value && (await store.addNote(current.value.id, phase.value, note.value.trim()))) {
        try {
            localStorage.removeItem(draftKey);
        } catch {
            /* Saving to the server remains authoritative. */
        }
        if (noteKey.value === draftKey) {
            note.value = '';
            noteOpen.value = false;
        }
    }
}
function restoreNote(): void {
    noteRestoring = true;
    try {
        const raw = localStorage.getItem(noteKey.value);
        note.value = raw && raw.length <= 2000 ? raw : '';
    } catch {
        note.value = '';
    }
    void nextTick(() => {
        noteRestoring = false;
    });
}
watch(noteKey, restoreNote, { immediate: true });
watch(
    () => route.fullPath,
    () => {
        store.notice = '';
        store.mutationError = '';
        store.fieldErrors = {};
        noteError.value = '';
        noteOpen.value = false;
    },
);
watch(note, (value) => {
    if (noteRestoring || !current.value) return;
    try {
        if (value) localStorage.setItem(noteKey.value, value);
        else localStorage.removeItem(noteKey.value);
    } catch {
        noteError.value = 'Draf belum dapat disimpan di perangkat. Jangan tutup halaman.';
    }
});
watch(
    () => [section.value, route.params.sessionId, auth.account?.id],
    async () => {
        editing.value = false;
        await store.loadContext(!!context.value);
        if (section.value === 'history') await loadHistory();
        if (section.value === 'history-detail')
            await store.loadDetail(String(route.params.sessionId));
    },
    { immediate: true },
);
function refreshVisible(): void {
    if (
        document.visibilityState === 'visible' &&
        !store.saving &&
        ['home', 'service'].includes(section.value)
    )
        void store.loadContext(true);
}
function networkChanged(): void {
    offline.value = !navigator.onLine;
    if (!offline.value) refreshVisible();
}
onMounted(() => {
    poll = setInterval(refreshVisible, 30000);
    window.addEventListener('online', networkChanged);
    window.addEventListener('offline', networkChanged);
    document.addEventListener('visibilitychange', refreshVisible);
});
onBeforeUnmount(() => {
    clearInterval(poll);
    window.removeEventListener('online', networkChanged);
    window.removeEventListener('offline', networkChanged);
    document.removeEventListener('visibilitychange', refreshVisible);
});
onBeforeRouteLeave(() => !store.saving || auth.account?.role !== 'driver');
onBeforeRouteUpdate(() => !store.saving || auth.account?.role !== 'driver');
</script>
<template>
    <div class="portal-stack">
        <p v-if="offline" class="driver-api-alert" role="status">
            <WifiOff class="ds-icon" aria-hidden="true" />Offline. Isian belum dikirim.
        </p>
        <PortalRequestState
            v-if="!context && ['idle', 'loading'].includes(store.contextStatus)"
            mode="loading"
        />
        <PortalRequestState
            v-else-if="!context"
            mode="error"
            :message="store.contextError"
            @retry="refresh"
        />
        <template v-else>
            <PortalHomeGreeting v-if="section === 'home'" :name="auth.account?.name ?? ''" heading>
                <button
                    class="ds-icon-button"
                    type="button"
                    aria-label="Perbarui layanan"
                    :disabled="store.saving"
                    @click="refresh"
                >
                    <RefreshCw class="ds-icon" aria-hidden="true" />
                </button>
            </PortalHomeGreeting>
            <div v-else class="portal-section-heading">
                <div>
                    <p v-if="displayDate" class="portal-origin">{{ date(displayDate) }}</p>
                </div>
                <button
                    class="ds-icon-button"
                    type="button"
                    aria-label="Perbarui layanan"
                    :disabled="store.saving"
                    @click="refresh"
                >
                    <RefreshCw class="ds-icon" aria-hidden="true" />
                </button>
            </div>
            <div
                v-if="store.contextError && ['home', 'service'].includes(section)"
                class="driver-api-alert"
                role="alert"
            >
                <p>{{ store.contextError }}</p>
                <DesignSystemButton @click="refresh">Coba lagi</DesignSystemButton>
            </div>
            <p
                v-if="store.notice"
                id="driver-notice"
                class="portal-notice"
                role="status"
                tabindex="-1"
            >
                {{ store.notice }}
            </p>
            <div v-if="store.mutationError" class="driver-api-alert" role="alert">
                <p>{{ store.mutationError }}</p>
                <DesignSystemButton :disabled="store.saving" @click="refresh"
                    >Muat ulang</DesignSystemButton
                >
            </div>
            <template v-if="section === 'home'">
                <section v-if="!current" class="driver-work-panel portal-stack">
                    <CarFront class="ds-state-icon" aria-hidden="true" />
                    <p>Untuk absensi masuk, pilih layanan.</p>
                    <dl class="portal-recognized">
                        <div>
                            <dt>User default</dt>
                            <dd>
                                {{
                                    context.passengers.find(
                                        (p) => p.id === context?.driver.default_passenger_id,
                                    )?.name ?? 'Belum diatur'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>Kendaraan</dt>
                            <dd>
                                {{
                                    context.vehicles.find(
                                        (v) => v.id === context?.driver.default_vehicle_id,
                                    )?.plate_number ?? 'Belum diatur'
                                }}
                            </dd>
                        </div>
                    </dl>
                    <DesignSystemButton class="ds-full-width" @click="goPhase('departure')"
                        >Pilih layanan<ArrowRight class="ds-icon" aria-hidden="true"
                    /></DesignSystemButton>
                </section>
                <section v-else class="driver-work-panel portal-stack">
                    <div class="portal-section-heading">
                        <h2 class="driver-api-section-title">{{ current.driver.name }}</h2>
                        <DesignSystemBadge :tone="sessionTone(current)">{{
                            sessionLabel(current)
                        }}</DesignSystemBadge>
                    </div>
                    <button
                        v-for="item in ['departure', 'return'] as const"
                        :key="item"
                        class="driver-phase-row"
                        type="button"
                        :disabled="
                            item === 'return' &&
                            !current.return_available &&
                            !serviceForPhase(current, 'return')
                        "
                        @click="goPhase(item)"
                    >
                        <span
                            ><strong>{{ item === 'departure' ? 'Berangkat' : 'Pulang' }}</strong>
                            <span>{{
                                serviceForPhase(current, item)?.passenger.name ?? 'Belum dipilih'
                            }}</span>
                            <small v-if="serviceForPhase(current, item)?.confirmation"
                                >{{ item === 'departure' ? 'User naik' : 'User turun' }}
                                {{
                                    formatAttendanceTime(
                                        serviceForPhase(current, item)?.confirmation
                                            ?.confirmed_at ?? null,
                                        current.service_date,
                                    )
                                }}</small
                            > </span
                        ><ArrowRight class="ds-icon" aria-hidden="true" />
                    </button>
                    <h2 class="driver-api-section-title">Waktu Kerja</h2>
                    <dl class="portal-recognized">
                        <div>
                            <dt>Masuk</dt>
                            <dd>
                                {{
                                    formatAttendanceTime(
                                        current.recognized.start_at,
                                        current.service_date,
                                    )
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>Pulang</dt>
                            <dd>
                                {{
                                    formatAttendanceTime(
                                        current.recognized.end_at,
                                        current.service_date,
                                    )
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>Durasi</dt>
                            <dd>
                                {{ formatAttendanceDuration(current.recognized.duration_seconds) }}
                            </dd>
                        </div>
                    </dl>
                    <RouterLink :to="'/driver/history/' + current.id" class="driver-api-text-link"
                        >Lihat detail<ArrowRight class="ds-small-icon" aria-hidden="true"
                    /></RouterLink>
                </section>
            </template>
            <template v-else-if="section === 'service'">
                <div class="driver-phase-switch" aria-label="Fase layanan">
                    <button
                        type="button"
                        :aria-pressed="phase === 'departure'"
                        :disabled="store.saving"
                        @click="goPhase('departure')"
                    >
                        Berangkat
                    </button>
                    <button
                        type="button"
                        :aria-pressed="phase === 'return'"
                        :disabled="
                            store.saving ||
                            (!current?.return_available && !serviceForPhase(current, 'return'))
                        "
                        @click="goPhase('return')"
                    >
                        Pulang
                    </button>
                </div>
                <template v-if="showForm">
                    <section class="driver-work-panel">
                        <DriverAttendanceForm
                            ref="form"
                            :key="
                                context.driver.id +
                                ':' +
                                (current?.id ?? context.service_date) +
                                ':' +
                                phase
                            "
                            :context="context"
                            :phase="phase"
                            :busy="store.saving"
                            :errors="store.fieldErrors"
                            :refresh-token="refreshToken"
                            @save="saveSelection"
                        />
                    </section>
                    <DesignSystemButton
                        v-if="selectedService"
                        :disabled="store.saving"
                        @click="editing = false"
                        >Batal</DesignSystemButton
                    >
                </template>
                <template v-else-if="current && selectedService">
                    <DriverAttendanceDetails :session="current" :phase="phase" compact />
                    <DesignSystemButton
                        v-if="!readonly"
                        :disabled="store.saving"
                        @click="editing = true"
                        >Ubah layanan</DesignSystemButton
                    >
                </template>
                <details
                    v-if="current && selectedService"
                    class="driver-api-disclosure"
                    :open="noteOpen"
                    @toggle="noteOpen = ($event.target as HTMLDetailsElement).open"
                >
                    <summary>Catatan {{ phase === 'departure' ? 'Berangkat' : 'Pulang' }}</summary>
                    <div class="portal-stack">
                        <p
                            v-for="item in current.notes.filter((n) => n.phase === phase)"
                            :key="item.id"
                            class="driver-api-preserve-lines"
                        >
                            {{ item.body }}
                        </p>
                        <form
                            v-if="current.review_status !== 'verified'"
                            class="portal-stack"
                            :aria-busy="store.saving"
                            @submit.prevent="saveNote"
                        >
                            <label for="driver-note" class="ds-label">Catatan</label>
                            <textarea
                                id="driver-note"
                                v-model="note"
                                class="portal-textarea"
                                maxlength="2000"
                                rows="3"
                                :disabled="store.saving"
                                :aria-invalid="!!store.fieldErrors.body || !!noteError"
                                :aria-describedby="
                                    store.fieldErrors.body || noteError
                                        ? 'driver-note-error'
                                        : undefined
                                "
                            />
                            <p
                                v-if="store.fieldErrors.body || noteError"
                                id="driver-note-error"
                                class="ds-form-error"
                                role="alert"
                            >
                                {{ store.fieldErrors.body?.[0] ?? noteError }}
                            </p>
                            <DesignSystemButton type="submit" :busy="store.saving"
                                >Simpan catatan</DesignSystemButton
                            >
                        </form>
                    </div>
                </details>
            </template>
            <template v-else-if="section === 'history'">
                <form class="driver-filter-grid" @submit.prevent="loadHistory()">
                    <div class="ds-field">
                        <label for="driver-history-month" class="ds-label">Bulan</label>
                        <Input
                            id="driver-history-month"
                            v-model="month"
                            type="month"
                            class="ds-input"
                        />
                    </div>
                    <div class="ds-field">
                        <label for="driver-history-status" class="ds-label">Status</label>
                        <PortalSelect id="driver-history-status" v-model="statusFilter"
                            ><option value="">Semua</option>
                            <option value="pending">Belum selesai</option>
                            <option value="completed">Selesai</option>
                            <option value="needs_review">Perlu pemeriksaan</option></PortalSelect
                        >
                    </div>
                    <DesignSystemButton type="submit" :busy="store.historyStatus === 'loading'"
                        >Tampilkan</DesignSystemButton
                    >
                </form>
                <PortalRequestState
                    v-if="['idle', 'loading'].includes(store.historyStatus)"
                    mode="loading"
                />
                <PortalRequestState
                    v-else-if="store.historyStatus === 'error'"
                    mode="error"
                    :message="store.historyError"
                    @retry="loadHistory()"
                />
                <PortalRequestState
                    v-else-if="!store.history.length"
                    mode="empty"
                    title="Belum ada riwayat"
                >
                    <DesignSystemButton
                        v-if="month || statusFilter"
                        @click="
                            month = '';
                            statusFilter = '';
                            loadHistory();
                        "
                        >Hapus filter</DesignSystemButton
                    >
                </PortalRequestState>
                <template v-else>
                    <RouterLink
                        v-for="session in store.history"
                        :key="session.id"
                        :to="'/driver/history/' + session.id"
                        class="portal-history-row"
                    >
                        <span
                            ><strong>{{ date(session.service_date) }}</strong
                            ><span>{{
                                serviceForPhase(session, 'departure')?.passenger.name ?? '—'
                            }}</span>
                            <DesignSystemBadge :tone="sessionTone(session)">{{
                                sessionLabel(session)
                            }}</DesignSystemBadge></span
                        >
                        <ArrowRight class="ds-icon" aria-hidden="true" />
                    </RouterLink>
                    <div
                        v-if="store.historyMeta.last_page > 1"
                        class="driver-api-pagination"
                        aria-label="Halaman riwayat"
                    >
                        <DesignSystemButton
                            :disabled="store.historyMeta.current_page <= 1"
                            @click="loadHistory(store.historyMeta.current_page - 1)"
                            >Sebelumnya</DesignSystemButton
                        >
                        <span
                            >{{ store.historyMeta.current_page }} /
                            {{ store.historyMeta.last_page }}</span
                        >
                        <DesignSystemButton
                            :disabled="
                                store.historyMeta.current_page >= store.historyMeta.last_page
                            "
                            @click="loadHistory(store.historyMeta.current_page + 1)"
                            >Berikutnya</DesignSystemButton
                        >
                    </div>
                </template>
            </template>
            <template v-else-if="section === 'history-detail'">
                <RouterLink to="/driver/history" class="driver-api-text-link"
                    ><ArrowLeft class="ds-icon" aria-hidden="true" />Riwayat</RouterLink
                >
                <PortalRequestState
                    v-if="['idle', 'loading'].includes(store.detailStatus)"
                    mode="loading"
                />
                <PortalRequestState
                    v-else-if="store.detailStatus === 'error' || !store.detail"
                    mode="error"
                    :message="store.detailError"
                    @retry="store.loadDetail(String(route.params.sessionId))"
                />
                <DriverAttendanceDetails v-else :session="store.detail" />
            </template>
        </template>
    </div>
</template>
