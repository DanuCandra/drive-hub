import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useAuthStore } from '@/stores/auth';
import { http, apiErrors, apiMessage } from '@/services/http';
import { gpsMessages, GpsReadError, readGps, type LocationCheck } from '@/lib/gps';
import { checkAttendanceLocation } from '@/services/attendance-location';
import type { ApiResponse } from '@/types/api';
import axios from 'axios';
import { createUuid } from '@/lib/uuid';
import type { GpsFix } from '@/lib/gps';
export function useDriverClockIn({
    recorded,
    refresh,
}: {
    recorded: (location: string, early: boolean) => void;
    refresh: () => void;
}) {
    const auth = useAuthStore();
    const status = ref<'idle' | 'gps' | 'checking' | 'ready' | 'error' | 'expired'>('idle');
    const result = ref<LocationCheck | null>(null);
    const errorTitle = ref('');
    const error = ref('');
    const saving = ref(false);
    const saveError = ref('');
    const earlyOpen = ref(false);
    const driverNote = ref('');
    const pendingEarly = ref(false);
    const pending = ref<(GpsFix & { idempotency_key: string }) | null>(null);
    const busy = computed(
        () => status.value === 'gps' || status.value === 'checking' || saving.value,
    );
    const canRequestEarly = computed(
        () => status.value === 'ready' && result.value?.early_clock_in_available === true,
    );
    const canClockIn = computed(
        () =>
            !busy.value &&
            (pending.value
                ? !pendingEarly.value
                : status.value === 'ready' && result.value?.clock_in_available === true),
    );
    const canSubmitEarly = computed(
        () => !busy.value && (pending.value ? pendingEarly.value : canRequestEarly.value),
    );
    const opensAt = computed(() => {
        const value = result.value?.clock_in_opens_at;
        return canRequestEarly.value && value
            ? new Intl.DateTimeFormat('id-ID', {
                  timeZone: 'Asia/Jakarta',
                  hour: '2-digit',
                  minute: '2-digit',
                  hourCycle: 'h23',
              }).format(new Date(value))
            : null;
    });
    const labels = {
        inside: 'Di lokasi absensi',
        outside: 'Di luar lokasi absensi',
        uncertain: 'Lokasi belum pasti',
        unconfigured: 'Lokasi belum diatur',
    };
    let request: AbortController | null = null;
    let expiry: ReturnType<typeof setTimeout> | undefined;
    let opening: ReturnType<typeof setTimeout> | undefined;
    function reset(): void {
        request?.abort();
        clearTimeout(expiry);
        clearTimeout(opening);
        result.value = null;
        status.value = 'idle';
        error.value = '';
    }
    watch(
        () => auth.account?.id,
        () => {
            reset();
            saving.value = false;
            pending.value = null;
            saveError.value = '';
            earlyOpen.value = false;
            pendingEarly.value = false;
            driverNote.value = '';
        },
        { flush: 'sync' },
    );
    async function check(): Promise<void> {
        if (busy.value || auth.account?.role !== 'driver') return;
        reset();
        const owner = auth.account.id;
        const current = new AbortController();
        request = current;
        status.value = 'gps';
        try {
            const { checked, remaining } = await checkAttendanceLocation(current.signal, () => {
                status.value = 'checking';
            });
            if (current.signal.aborted || auth.account?.id !== owner) return;
            if (remaining <= 0) {
                status.value = 'expired';
                return;
            }
            result.value = checked;
            status.value = 'ready';
            if (checked.clock_in_available) earlyOpen.value = false;
            if (checked.early_clock_in_available && checked.clock_in_opens_at) {
                const untilOpening =
                    Date.parse(checked.clock_in_opens_at) - Date.parse(checked.checked_at);
                if (untilOpening < remaining) {
                    opening = setTimeout(() => {
                        if (status.value !== 'ready' || !result.value) return;
                        result.value = {
                            ...result.value,
                            clock_in_available: true,
                            early_clock_in_available: false,
                        };
                        if (!saving.value && !pending.value) earlyOpen.value = false;
                    }, untilOpening);
                }
            }
            expiry = setTimeout(() => {
                result.value = null;
                status.value = 'expired';
            }, remaining);
        } catch (reason) {
            if (current.signal.aborted || auth.account?.id !== owner) return;
            if (reason instanceof GpsReadError) {
                errorTitle.value = gpsMessages[reason.kind].title;
                error.value = gpsMessages[reason.kind].message;
            } else {
                errorTitle.value = 'Lokasi belum dapat diperiksa';
                error.value = Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason);
            }
            status.value = 'error';
        }
    }
    async function clockIn(early = false): Promise<void> {
        if (!(early ? canSubmitEarly.value : canClockIn.value) || auth.account?.role !== 'driver')
            return;
        const owner = auth.account.id;
        const current = new AbortController();
        request = current;
        saving.value = true;
        if (!pending.value) pendingEarly.value = early;
        saveError.value = '';
        try {
            if (!pending.value) {
                const fix = await readGps(
                    window.isSecureContext,
                    navigator.geolocation,
                    current.signal,
                );
                if (current.signal.aborted || auth.account?.id !== owner) return;
                pending.value = {
                    ...fix,
                    idempotency_key: createUuid(),
                    ...(pendingEarly.value ? { driver_note: driverNote.value.trim() || null } : {}),
                };
            }
            await http.get('/auth/csrf-cookie', { signal: current.signal });
            if (current.signal.aborted || auth.account?.id !== owner) return;
            const response = await http.post<ApiResponse<{ location: { name: string } }>>(
                pendingEarly.value ? '/portal/early-clock-in' : '/portal/clock-in',
                pending.value,
                { signal: current.signal },
            );
            if (current.signal.aborted || auth.account?.id !== owner) return;
            pending.value = null;
            recorded(response.data.data.location.name, early);
        } catch (reason) {
            if (current.signal.aborted || auth.account?.id !== owner) return;
            if (reason instanceof GpsReadError) {
                saveError.value = gpsMessages[reason.kind].message;
            } else {
                const code = axios.isAxiosError(reason) ? reason.response?.status : undefined;
                if (code && code >= 400 && code < 500) {
                    pending.value = null;
                    result.value = null;
                    status.value = 'expired';
                    clearTimeout(opening);
                    clearTimeout(expiry);
                }
                saveError.value = pending.value
                    ? 'Status absensi belum dapat dipastikan. Kirim ulang untuk memeriksa.'
                    : (Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason));
                if (code === 409) refresh();
            }
        } finally {
            if (!current.signal.aborted && auth.account?.id === owner) saving.value = false;
        }
    }
    function hidden(): void {
        if (saving.value || pending.value) return;
        if (document.hidden) reset();
        else void check();
    }
    onMounted(() => {
        document.addEventListener('visibilitychange', hidden);
        if (!document.hidden) void check();
    });
    onBeforeUnmount(() => {
        reset();
        document.removeEventListener('visibilitychange', hidden);
    });
    return {
        status,
        result,
        errorTitle,
        error,
        saving,
        saveError,
        earlyOpen,
        driverNote,
        pendingEarly,
        pending,
        busy,
        canRequestEarly,
        canClockIn,
        canSubmitEarly,
        opensAt,
        labels,
        check,
        clockIn,
    };
}
