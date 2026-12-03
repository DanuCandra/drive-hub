import { ref, watch } from 'vue';
import axios from 'axios';
import { defineStore } from 'pinia';
import { http, apiMessage } from '@/services/http';
import { useAuthStore } from './auth';
import type { PortalOverview, DriverServiceNote } from '@/types/mobile-portal';
import { appendDriverNote } from '@/lib/driver-notes';
import type { ApiResponse } from '@/types/api';

export const useMobilePortalStore = defineStore('mobile-portal', () => {
    const auth = useAuthStore();
    const data = ref<PortalOverview | null>(null);
    const status = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');
    const error = ref('');
    let request: AbortController | null = null;
    function clear(): void {
        request?.abort();
        request = null;
        data.value = null;
        error.value = '';
        status.value = 'idle';
    }
    watch(() => auth.account?.id, clear, { flush: 'sync' });
    async function fetchOverview(background: boolean): Promise<void> {
        if (background && (request || status.value !== 'ready')) return;
        request?.abort();
        const current = new AbortController();
        request = current;
        const owner = auth.account?.id;
        if (!owner) return clear();
        if (!background) {
            status.value = 'loading';
            error.value = '';
        }
        try {
            const response = await http.get<ApiResponse<PortalOverview>>('/portal/overview', {
                signal: current.signal,
            });
            if (current.signal.aborted || auth.account?.id !== owner) return;
            data.value = response.data.data;
            status.value = 'ready';
        } catch (reason) {
            if (current.signal.aborted || auth.account?.id !== owner) return;
            const code = axios.isAxiosError(reason) ? reason.response?.status : undefined;
            if (background && code !== 401 && code !== 403 && code !== 419) return;
            data.value = null;
            error.value = apiMessage(reason);
            status.value = 'error';
        } finally {
            if (request === current) request = null;
        }
    }
    const load = () => fetchOverview(false);
    const refresh = () => fetchOverview(true);
    function recordNote(serviceId: string, note: DriverServiceNote): void {
        if (auth.account?.role !== 'driver' || !data.value) return;
        data.value.services = appendDriverNote(data.value.services, serviceId, note);
    }
    return { data, status, error, load, refresh, clear, recordNote };
});
