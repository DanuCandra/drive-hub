import { reactive, toRefs, watch } from 'vue';
import { defineStore } from 'pinia';
import axios from 'axios';
import { http, apiErrors, apiMessage } from '@/services/http';
import { useAuthStore } from '@/stores/auth';
import {
    createDriverAttendanceController,
    createDriverAttendanceState,
} from '@/lib/driver-attendance';
import type { ApiResponse } from '@/types/api';
import type { AttendanceHistoryPage, AttendanceSession, DriverContext } from '@/types/attendance';

export const useDriverAttendanceStore = defineStore('driver-attendance', () => {
    const auth = useAuthStore();
    const state = reactive(createDriverAttendanceState());
    const controller = createDriverAttendanceController(
        state,
        {
            async context(signal) {
                const response = await http.get<ApiResponse<DriverContext>>(
                    '/attendance/driver-context',
                    { signal },
                );
                return response.data.data;
            },
            async history(page, filters, signal) {
                const response = await http.get<AttendanceHistoryPage>('/attendance/sessions', {
                    params: { page, per_page: 20, ...filters },
                    signal,
                });
                return response.data;
            },
            async detail(id, signal) {
                const response = await http.get<ApiResponse<AttendanceSession>>(
                    `/attendance/sessions/${encodeURIComponent(id)}`,
                    { signal },
                );
                return response.data.data;
            },
            async csrf() {
                await http.get('/auth/csrf-cookie');
            },
            async createSession(selection) {
                const response = await http.post<ApiResponse<AttendanceSession>>(
                    '/attendance/sessions',
                    selection,
                );
                return response.data.data;
            },
            async selectService(id, phase, selection) {
                const response = await http.put<ApiResponse<AttendanceSession>>(
                    `/attendance/sessions/${encodeURIComponent(id)}/services/${phase}`,
                    selection,
                );
                return response.data.data;
            },
            async addNote(id, input) {
                const response = await http.post<ApiResponse<AttendanceSession>>(
                    `/attendance/sessions/${encodeURIComponent(id)}/notes`,
                    input,
                );
                return response.data.data;
            },
        },
        () => auth.account?.id ?? null,
        (reason) => ({
            message: apiMessage(reason),
            fields: apiErrors(reason),
            status: axios.isAxiosError(reason) ? reason.response?.status : undefined,
        }),
        () => navigator.onLine,
    );

    watch(() => auth.account?.id ?? null, controller.reset, { flush: 'sync' });

    return { ...toRefs(state), ...controller };
});
