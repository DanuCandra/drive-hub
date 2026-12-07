import axios from 'axios';
import { computed, onMounted, onScopeDispose, ref } from 'vue';
import { toast } from 'vue-sonner';
import type { GpsFix } from '@/lib/gps';
import { isAttendanceRetryable } from '@/lib/attendance-sync';
import { createUuid } from '@/lib/uuid';
import { usePendingAttendance } from './usePendingAttendance';
import { useAttendanceLocation } from './useAttendanceLocation';
import { apiErrors, apiMessage, http } from '@/services/http';
import type { ApiResponse } from '@/types/api';

interface ClockInSession {
    id: string;
    clock_in_at: string;
    location_name: string | null;
    active: boolean;
}

interface ClockInStatus {
    profile_configured: boolean;
    session: (ClockInSession & { elapsed_seconds: number; return_started: boolean }) | null;
    completed_session: {
        id: string;
        service_date: string;
        clock_in_at: string;
        clock_out_at: string;
        duration_minutes: number;
    } | null;
}

export function useDriverClockIn() {
    const attendance = ref<ClockInStatus | null>(null);
    const loading = ref(true);
    const saving = ref(false);
    const loadError = ref('');
    const sync = usePendingAttendance<GpsFix & { idempotency_key: string }>('clock-in');
    const { pending } = sync;
    const saveError = ref('');
    const {
        location,
        canConfirm,
        checkLocation: verifyLocation,
        resetLocation,
        takeFix,
    } = useAttendanceLocation('/portal/location-check', sync.headers);
    let request: AbortController | undefined;
    let statusRequest: AbortSignal | undefined;
    let refreshTimer: ReturnType<typeof setInterval>;

    function startRequest(): AbortSignal {
        request?.abort();
        request = new AbortController();
        return request.signal;
    }

    function checkLocation(): void {
        if (saving.value || pending.value || attendance.value?.session) return;
        saveError.value = '';
        void verifyLocation();
    }

    async function load(background = false): Promise<void> {
        if (saving.value || (background && (loading.value || pending.value || statusRequest)))
            return;
        const signal = startRequest();
        statusRequest = signal;
        if (!background) {
            loading.value = true;
            loadError.value = '';
        }
        try {
            const response = await http.get<ApiResponse<ClockInStatus>>('/portal/clock-in', {
                signal,
            });
            if (signal.aborted) return;
            attendance.value = response.data.data;
            loadError.value = '';
        } catch (reason) {
            if (!signal.aborted && (!background || !attendance.value))
                loadError.value = apiMessage(reason);
        } finally {
            if (statusRequest === signal) statusRequest = undefined;
            if (!signal.aborted) loading.value = false;
        }
    }

    async function clockIn(): Promise<boolean> {
        if (saving.value) return false;
        let attempt = sync.restore();
        if (
            !attempt &&
            (loading.value || !attendance.value?.profile_configured || attendance.value.session)
        )
            return false;
        if (!attempt) {
            const fix = takeFix();
            if (!fix) return false;
            attempt = sync.keep({ ...fix, idempotency_key: createUuid() });
        }
        const signal = startRequest();
        saving.value = true;
        saveError.value = '';
        let refresh = false;
        let confirmed = false;
        try {
            if (!navigator.onLine) return false;
            await http.get('/auth/csrf-cookie', { signal });
            await http.post<ApiResponse<ClockInSession>>('/portal/clock-in', attempt, {
                signal,
                headers: sync.headers,
            });
            if (signal.aborted) return false;
            sync.clear(attempt);
            refresh = true;
            confirmed = true;
            toast.success('Clock In tercatat.', { id: 'driver-clock-in' });
        } catch (reason) {
            if (signal.aborted) return false;
            const response = axios.isAxiosError<{ data?: { nearest_location_name?: string } }>(
                reason,
            )
                ? reason.response
                : undefined;
            const code = response?.status;
            const retryable = isAttendanceRetryable(code);
            if (!retryable) sync.clear(attempt);
            refresh = code === 409 || (!attendance.value && !retryable);
            const nearest = response?.data?.data?.nearest_location_name;
            const errors = apiErrors(reason);
            saveError.value =
                retryable && !code
                    ? 'Koneksi terputus.'
                    : (Object.values(errors).flat()[0] ?? apiMessage(reason));
            if (!retryable) {
                location.value = nearest
                    ? { state: 'error', title: 'Di luar radius', nearest }
                    : errors.captured_at
                      ? { state: 'error', title: 'Lokasi perlu diperbarui' }
                      : {
                            state: 'error',
                            title: 'Clock In belum tercatat',
                            message: saveError.value,
                        };
                if (nearest)
                    saveError.value = `Di luar radius absensi. Lokasi terdekat · ${nearest}`;
                toast.error(saveError.value, { id: 'driver-clock-in' });
            }
        } finally {
            if (!signal.aborted) {
                sync.restore();
                saving.value = false;
            }
        }
        if (refresh && !signal.aborted) void load();
        return confirmed;
    }

    function refreshStatus(): void {
        if (!document.hidden && navigator.onLine) void load(true);
    }

    function reconnect(): void {
        if (sync.restore()) void clockIn();
        else refreshStatus();
    }

    onMounted(() => {
        void load();
        refreshTimer = setInterval(() => {
            if (attendance.value?.session) refreshStatus();
        }, 20000);
        document.addEventListener('visibilitychange', refreshStatus);
        window.addEventListener('online', reconnect);
    });
    onScopeDispose(() => {
        request?.abort();
        clearInterval(refreshTimer);
        document.removeEventListener('visibilitychange', refreshStatus);
        window.removeEventListener('online', reconnect);
    });

    return {
        attendance,
        loading,
        saving,
        loadError,
        pending,
        saveError,
        location,
        canConfirm: computed(() => canConfirm.value && !saving.value && !pending.value),
        checkLocation,
        resetLocation,
        load,
        clockIn,
    };
}
