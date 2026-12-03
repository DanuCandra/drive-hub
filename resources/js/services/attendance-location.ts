import { GpsReadError, gpsTimeToLive, readGps, type LocationCheck } from '@/lib/gps';
import type { ApiResponse } from '@/types/api';
import { http } from './http';

export async function checkAttendanceLocation(signal: AbortSignal, onPosition?: () => void) {
    const fix = await readGps(window.isSecureContext, navigator.geolocation, signal);
    if (signal.aborted) throw new GpsReadError('cancelled');
    onPosition?.();
    await http.get('/auth/csrf-cookie', { signal });
    const requestStarted = performance.now();
    const response = await http.post<ApiResponse<LocationCheck>>('/portal/location-check', fix, {
        signal,
    });
    const checked = response.data.data;
    return {
        checked,
        remaining: gpsTimeToLive(checked.valid_for_seconds, requestStarted, performance.now()),
    };
}
