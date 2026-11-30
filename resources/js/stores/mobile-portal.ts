import { ref, watch } from 'vue';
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
        data.value = null;
        error.value = '';
        status.value = 'idle';
    }
    watch(() => auth.account?.id, clear, { flush: 'sync' });
    async function load(): Promise<void> {
        request?.abort();
        const current = new AbortController();
        request = current;
        const owner = auth.account?.id;
        if (!owner) return clear();
        status.value = 'loading';
        error.value = '';
        try {
            const response = await http.get<ApiResponse<PortalOverview>>('/portal/overview', {
                signal: current.signal,
            });
            if (current.signal.aborted || auth.account?.id !== owner) return;
            data.value = response.data.data;
            status.value = 'ready';
        } catch (reason) {
            if (current.signal.aborted || auth.account?.id !== owner) return;
            data.value = null;
            error.value = apiMessage(reason);
            status.value = 'error';
        }
    }
    function recordNote(serviceId: string, note: DriverServiceNote): void {
        if (auth.account?.role !== 'driver' || !data.value) return;
        data.value.services = appendDriverNote(data.value.services, serviceId, note);
    }
    return { data, status, error, load, clear, recordNote };
});
