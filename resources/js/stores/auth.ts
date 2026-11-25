import { ref } from 'vue';
import { defineStore } from 'pinia';
import axios from 'axios';
import { http, apiMessage } from '@/services/http';
import type { ApiResponse, AuthAccount } from '@/types/api';
export const useAuthStore = defineStore('auth', () => {
    const account = ref<AuthAccount | null>(null);
    const status = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');
    const error = ref('');
    const expired = ref(false);
    let revision = 0;
    let pending: Promise<void> | null = null;
    function clearIdentity(sessionExpired = false): void {
        revision++;
        expired.value = sessionExpired;
        account.value = null;
        status.value = 'ready';
        error.value = '';
    }
    window.addEventListener('drivehub:session-ended', () => clearIdentity(account.value !== null));
    async function load(force = false): Promise<void> {
        if (pending) return pending;
        if (!force && status.value === 'ready') return;
        const currentRevision = revision;
        status.value = 'loading';
        error.value = '';
        pending = (async () => {
            try {
                const response = await http.get<ApiResponse<AuthAccount>>('/auth/me');
                if (currentRevision !== revision) return;
                account.value = response.data.data;
                status.value = 'ready';
                expired.value = false;
            } catch (reason) {
                if (currentRevision !== revision) return;
                if (axios.isAxiosError(reason) && reason.response?.status === 401) {
                    clearIdentity();
                } else if (
                    axios.isAxiosError(reason) &&
                    !reason.response &&
                    ['driver', 'user'].includes(account.value?.role ?? '')
                ) {
                    error.value = apiMessage(reason);
                    status.value = 'ready';
                } else {
                    error.value = apiMessage(reason);
                    status.value = 'error';
                }
            } finally {
                pending = null;
            }
        })();
        return pending;
    }
    async function signIn(nik: string, password: string): Promise<void> {
        await http.get('/auth/csrf-cookie');
        const response = await http.post<ApiResponse<AuthAccount>>('/auth/login', {
            nik: nik.trim(),
            password,
        });
        revision++;
        account.value = response.data.data;
        expired.value = false;
        status.value = 'ready';
    }
    async function signOut(): Promise<void> {
        await http.get('/auth/csrf-cookie');
        await http.post('/auth/logout');
        clearIdentity();
    }
    async function changePassword(
        current: string,
        password: string,
        confirmation: string,
    ): Promise<void> {
        await http.get('/auth/csrf-cookie');
        await http.patch('/auth/password', {
            current_password: current,
            password,
            password_confirmation: confirmation,
        });
        if (account.value) account.value.must_change_password = false;
    }
    return { account, status, error, expired, load, signIn, signOut, changePassword };
});
