<script setup lang="ts">
import axios from 'axios';
import { computed, onMounted, onScopeDispose, ref, watch } from 'vue';
import { Check, LogOut, MapPin, UserRound } from '@lucide/vue';
import { toast } from 'vue-sonner';
import UiMobileAttendanceSync from './UiMobileAttendanceSync.vue';
import UiMobileAttendanceLocationSheet from './UiMobileAttendanceLocationSheet.vue';
import UiMobileButton from './UiMobileButton.vue';
import UiMobileState from './UiMobileState.vue';
import type { GpsFix, LocationCheck } from '@/lib/gps';
import { portalTime } from '@/lib/mobile-portal';
import { isAttendanceRetryable } from '@/lib/attendance-sync';
import { createUuid } from '@/lib/uuid';
import { apiErrors, apiMessage, http } from '@/services/http';
import { usePendingAttendance } from '@/composables/usePendingAttendance';
import { useAttendanceLocation } from '@/composables/useAttendanceLocation';
import type { ApiResponse } from '@/types/api';

interface MessClockOutStatus {
    profile_configured: boolean;
    assignments: {
        id: string;
        driver_name: string;
        vehicle_brand: string | null;
        vehicle_model: string;
        plate_number: string;
    }[];
}

type UserLocationCheck = Omit<LocationCheck, 'valid_for_seconds'>;

interface ClockOutReceipt {
    assignment_id: string;
    clock_out_at: string;
    location_name: string;
}

type ClockOutAttempt = GpsFix & { assignment_id: string; idempotency_key: string };

const endpoint = '/portal/mess-clock-out';
const status = ref<MessClockOutStatus | null>(null);
const receipt = ref<ClockOutReceipt | null>(null);
const loading = ref(true);
const loadError = ref('');
const savingAssignment = ref<string | null>(null);
const actionError = ref<{ assignmentId: string; message: string } | null>(null);
const sync = usePendingAttendance<ClockOutAttempt>('mess-clock-out');
const { pending } = sync;
const {
    location,
    canConfirm,
    checkLocation: verifyLocation,
    resetLocation,
    takeFix,
} = useAttendanceLocation(`${endpoint}/location-check`, sync.headers);
const selectedId = ref<string | null>(null);
const selectedAssignment = computed(() =>
    status.value?.assignments.find(({ id }) => id === selectedId.value),
);
const clockOutOpen = computed({
    get: () => selectedId.value !== null,
    set: (open: boolean) => {
        if (!open) selectedId.value = null;
    },
});
const actionRequest = new AbortController();
let listRequest: AbortController | undefined;
let refreshTimer: ReturnType<typeof setInterval>;

async function load(background = false): Promise<void> {
    if (listRequest || savingAssignment.value) return;
    if (!background) {
        loading.value = true;
        loadError.value = '';
    }
    const request = new AbortController();
    listRequest = request;
    try {
        const response = await http.get<ApiResponse<MessClockOutStatus>>(endpoint, {
            signal: request.signal,
        });
        if (request.signal.aborted) return;
        status.value = response.data.data;
        loadError.value = '';
    } catch (error) {
        if (!request.signal.aborted && (!background || !status.value))
            loadError.value = apiMessage(error);
    } finally {
        if (listRequest === request) listRequest = undefined;
        if (!request.signal.aborted) loading.value = false;
    }
}

function refresh(): void {
    if (!document.hidden && navigator.onLine) void load(true);
}

async function checkLocation(): Promise<void> {
    if (!selectedAssignment.value || savingAssignment.value || pending.value) return;
    actionError.value = null;
    if ((await verifyLocation()) === 409) void load(true);
}

function openClockOut(id: string): void {
    if (!savingAssignment.value && !pending.value) selectedId.value = id;
}

function confirmClockOut(): void {
    if (selectedAssignment.value) void clockOut(selectedAssignment.value.id);
}

async function clockOut(id: string): Promise<void> {
    if (savingAssignment.value) return;
    let attempt = sync.restore();
    if (attempt && attempt.assignment_id !== id) return;
    if (!attempt) {
        if (selectedAssignment.value?.id !== id) return;
        const fix = takeFix();
        if (!fix) return;
        attempt = sync.keep({ ...fix, assignment_id: id, idempotency_key: createUuid() });
        if (attempt.assignment_id !== id) return;
    }

    listRequest?.abort();
    const signal = actionRequest.signal;
    savingAssignment.value = id;
    actionError.value = null;
    let refreshAfterConflict = false;
    try {
        if (!navigator.onLine) return;
        await http.get('/auth/csrf-cookie', { signal });
        const response = await http.post<ApiResponse<ClockOutReceipt>>(endpoint, attempt, {
            signal,
            headers: sync.headers,
        });
        if (signal.aborted) return;
        receipt.value = response.data.data;
        selectedId.value = null;
        if (status.value) {
            status.value.assignments = status.value.assignments.filter(
                ({ id: assignmentId }) => assignmentId !== id,
            );
        }
        sync.clear(attempt);
        refreshAfterConflict = !status.value;
        toast.success('Clock Out tercatat.', { id: 'mess-clock-out' });
    } catch (error) {
        if (signal.aborted) return;
        const response = axios.isAxiosError<{ data?: UserLocationCheck }>(error)
            ? error.response
            : undefined;
        const code = response?.status;
        const retryable = isAttendanceRetryable(code);
        const errors = apiErrors(error);
        const message =
            !code && retryable
                ? 'Koneksi terputus.'
                : (Object.values(errors).flat()[0] ?? apiMessage(error));
        actionError.value = { assignmentId: id, message };
        if (!retryable) {
            sync.clear(attempt);
            const result = response?.data?.data;
            location.value =
                result && code === 422
                    ? { state: 'checked', result }
                    : errors.captured_at
                      ? { state: 'error', title: 'Lokasi perlu diperbarui' }
                      : { state: 'error', title: 'Clock Out belum tercatat', message };
            toast.error(message, { id: 'mess-clock-out' });
        }
        refreshAfterConflict = code === 409 || (!status.value && !retryable);
    } finally {
        if (!signal.aborted) {
            sync.restore();
            savingAssignment.value = null;
        }
    }
    if (refreshAfterConflict && !signal.aborted) await load();
}

function retry(): void {
    const attempt = sync.restore();
    if (attempt) void clockOut(attempt.assignment_id);
}

function reconnect(): void {
    if (sync.restore()) retry();
    else refresh();
}

watch(selectedId, (id) => {
    if (id) void checkLocation();
    else resetLocation();
});
watch([selectedAssignment, pending], ([assignment, queued]) => {
    if (!assignment || queued) selectedId.value = null;
});

onMounted(() => {
    void load();
    refreshTimer = setInterval(refresh, 20000);
    document.addEventListener('visibilitychange', refresh);
    window.addEventListener('online', reconnect);
});

onScopeDispose(() => {
    clearInterval(refreshTimer);
    listRequest?.abort();
    actionRequest.abort();
    document.removeEventListener('visibilitychange', refresh);
    window.removeEventListener('online', reconnect);
});
</script>

<template>
    <UiMobileAttendanceSync
        v-if="pending"
        action="Clock Out"
        :sending="!!savingAssignment"
        :message="actionError?.message"
        @retry="retry"
    />
    <UiMobileState v-else-if="loading" state="loading" />
    <UiMobileState
        v-else-if="loadError"
        state="error"
        title="Layanan belum dapat dimuat"
        :description="loadError"
        @retry="load()"
    />
    <UiMobileState
        v-else-if="!status?.profile_configured"
        state="empty"
        title="Profil User belum diatur"
        description="Hubungi admin."
    />
    <UiMobileState
        v-else-if="!status.assignments.length && !receipt"
        state="empty"
        title="Belum ada layanan pulang"
    >
        <UiMobileButton variant="secondary" @click="load()">Perbarui</UiMobileButton>
    </UiMobileState>
    <div v-else class="ui-mobile-user-day">
        <div v-if="receipt" class="ui-mobile-panel" aria-live="polite">
            <p class="ui-mobile-user-confirmation">
                <Check :size="18" aria-hidden="true" /> Clock Out pukul
                {{ portalTime(receipt.clock_out_at) }}
            </p>
            <p class="ui-mobile-user-pickup-place">
                <MapPin :size="16" aria-hidden="true" />{{ receipt.location_name }}
            </p>
        </div>
        <section
            v-for="assignment in status.assignments"
            :key="assignment.id"
            class="ui-mobile-panel"
            :aria-labelledby="`clock-out-${assignment.id}`"
        >
            <div class="ui-mobile-clock-out-driver">
                <span class="ui-mobile-clock-out-driver-icon">
                    <UserRound :size="20" aria-hidden="true" />
                </span>
                <div>
                    <p>Driver</p>
                    <h2 :id="`clock-out-${assignment.id}`">{{ assignment.driver_name }}</h2>
                </div>
            </div>
            <dl class="ui-mobile-work-times ui-mobile-clock-out-vehicle">
                <div>
                    <dt>Mobil</dt>
                    <dd>
                        <strong>{{
                            [assignment.vehicle_brand, assignment.vehicle_model].join(' ').trim()
                        }}</strong>
                    </dd>
                </div>
                <div>
                    <dt>Plat nomor</dt>
                    <dd>
                        <strong>{{ assignment.plate_number }}</strong>
                    </dd>
                </div>
            </dl>
            <p
                v-if="actionError?.assignmentId === assignment.id && selectedId !== assignment.id"
                class="ui-mobile-field-message ui-mobile-work-action"
                role="alert"
            >
                {{ actionError.message }}
            </p>
            <UiMobileButton
                class="ui-mobile-work-action ui-mobile-clock-out-button"
                :loading="savingAssignment === assignment.id"
                :disabled="!!savingAssignment"
                aria-haspopup="dialog"
                @click="openClockOut(assignment.id)"
            >
                <LogOut v-if="savingAssignment !== assignment.id" :size="18" aria-hidden="true" />
                {{ savingAssignment === assignment.id ? 'Mencatat Clock Out…' : 'Clock Out' }}
            </UiMobileButton>
        </section>
    </div>
    <UiMobileAttendanceLocationSheet
        v-model:open="clockOutOpen"
        action="Clock Out"
        :location="location"
        :saving="!!savingAssignment"
        :can-confirm="canConfirm && !!selectedAssignment && !pending"
        @confirm="confirmClockOut"
        @refresh="checkLocation"
    />
</template>
