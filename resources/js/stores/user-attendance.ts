import { reactive, toRefs, watch } from 'vue';
import { defineStore } from 'pinia';
import axios from 'axios';
import { http, apiMessage } from '@/services/http';
import { useAuthStore } from './auth';
import { createUuid } from '@/lib/uuid';
import {
    createUserAttendanceController,
    createUserAttendanceState,
    type UserServicePage,
} from '@/lib/user-attendance';
import type { AttendanceService } from '@/types/attendance';
import type { ApiResponse } from '@/types/api';

export const useUserAttendanceStore = defineStore('user-attendance', () => {
    const auth = useAuthStore();
    const state = reactive(createUserAttendanceState());
    const controller = createUserAttendanceController(
        state,
        {
            async list(scope, page, filters, signal) {
                return (
                    await http.get<UserServicePage>('/attendance/services', {
                        params: {
                            scope: scope === 'home' ? 'current' : 'all',
                            page,
                            per_page: 20,
                            ...filters,
                        },
                        signal,
                    })
                ).data;
            },
            async detail(id, signal) {
                return (
                    await http.get<ApiResponse<AttendanceService>>(
                        `/attendance/services/${encodeURIComponent(id)}`,
                        { signal },
                    )
                ).data.data;
            },
            async csrf() {
                await http.get('/auth/csrf-cookie');
            },
            async confirm(id, input) {
                return (
                    await http.post<ApiResponse<AttendanceService>>(
                        `/attendance/services/${encodeURIComponent(id)}/confirm`,
                        input,
                    )
                ).data.data;
            },
        },
        () => auth.account?.id ?? null,
        (error) => ({
            message: apiMessage(error),
            status: axios.isAxiosError(error) ? error.response?.status : undefined,
        }),
        {
            getItem: (key) => localStorage.getItem(key),
            setItem: (key, value) => localStorage.setItem(key, value),
            removeItem: (key) => localStorage.removeItem(key),
        },
        createUuid,
        () => navigator.onLine,
    );
    watch(() => auth.account?.id ?? null, controller.reset, { flush: 'sync' });
    return { ...toRefs(state), ...controller };
});
