import axios from 'axios';
import { computed, onScopeDispose, ref } from 'vue';
import {
    attendanceLocationDeadline,
    GpsReadError,
    gpsMessages,
    readGps,
    type GpsFix,
    type LocationCheck,
} from '@/lib/gps';
import { apiErrors, apiMessage, http } from '@/services/http';
import type { ApiResponse } from '@/types/api';

export type AttendanceLocationPreview =
    | { state: 'checking' }
    | { state: 'checked'; result: Omit<LocationCheck, 'valid_for_seconds'> }
    | { state: 'error'; title: string; message?: string; nearest?: string };

export function useAttendanceLocation(endpoint: string, headers: Record<string, string>) {
    const location = ref<AttendanceLocationPreview | null>(null);
    const verified = ref<{ fix: GpsFix; expiresAt: number } | null>(null);
    const canConfirm = computed(() => verified.value !== null);
    let request: AbortController | undefined;
    let timer: ReturnType<typeof setTimeout> | undefined;

    function resetLocation(): void {
        request?.abort();
        request = undefined;
        clearTimeout(timer);
        verified.value = null;
        location.value = null;
    }

    function expireLocation(): void {
        verified.value = null;
        location.value = { state: 'error', title: 'Lokasi perlu diperbarui' };
    }

    async function checkLocation(): Promise<number | undefined> {
        resetLocation();
        const current = new AbortController();
        request = current;
        const { signal } = current;
        location.value = { state: 'checking' };
        try {
            const fix = await readGps(window.isSecureContext, navigator.geolocation, signal);
            await http.get('/auth/csrf-cookie', { signal });
            const requestedAt = Date.now();
            const { data } = await http.post<ApiResponse<LocationCheck>>(endpoint, fix, {
                signal,
                headers,
            });
            if (signal.aborted) return;
            const result = data.data;
            location.value = { state: 'checked', result };
            if (result.status !== 'inside') return;

            const receivedAt = Date.now();
            const expiresAt = attendanceLocationDeadline(result, requestedAt, receivedAt);
            if (expiresAt === null) {
                expireLocation();
                return;
            }
            verified.value = { fix, expiresAt };
            timer = setTimeout(expireLocation, expiresAt - receivedAt);
        } catch (reason) {
            if (signal.aborted) return;
            if (reason instanceof GpsReadError) {
                location.value = { state: 'error', ...gpsMessages[reason.kind] };
            } else {
                const errors = apiErrors(reason);
                location.value = errors.captured_at
                    ? { state: 'error', title: 'Lokasi perlu diperbarui' }
                    : {
                          state: 'error',
                          title: 'Lokasi belum dapat diperiksa',
                          message: apiMessage(reason),
                      };
            }
            return axios.isAxiosError(reason) ? reason.response?.status : undefined;
        } finally {
            if (request === current) request = undefined;
        }
    }

    function takeFix(): GpsFix | null {
        const evidence = verified.value;
        if (!evidence) return null;
        clearTimeout(timer);
        if (Date.now() >= evidence.expiresAt) {
            expireLocation();
            return null;
        }
        verified.value = null;
        return evidence.fix;
    }

    onScopeDispose(resetLocation);
    return { location, canConfirm, checkLocation, resetLocation, takeFix };
}
