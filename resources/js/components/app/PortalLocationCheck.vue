<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { MapPin, LocateFixed } from '@lucide/vue';
import DesignSystemButton from './DesignSystemButton.vue';
import DesignSystemBadge from './DesignSystemBadge.vue';
import { useAuthStore } from '@/stores/auth';
import { http, apiErrors, apiMessage } from '@/services/http';
import { gpsMessages, gpsTimeToLive, GpsReadError, readGps, type LocationCheck } from '@/lib/gps';
import type { ApiResponse } from '@/types/api';
import axios from 'axios';
import { createUuid } from '@/lib/uuid';
import type { GpsFix } from '@/lib/gps';
const emit = defineEmits<{ recorded: [locationName: string]; refresh: [] }>();
const auth = useAuthStore();
const status = ref<'idle' | 'gps' | 'checking' | 'ready' | 'error' | 'expired'>('idle');
const result = ref<LocationCheck | null>(null);
const errorTitle = ref('');
const error = ref('');
const saving = ref(false);
const saveError = ref('');
const pending = ref<(GpsFix & { idempotency_key: string }) | null>(null);
const busy = computed(() => status.value === 'gps' || status.value === 'checking' || saving.value);
const canClockIn = computed(
    () =>
        !busy.value &&
        (pending.value !== null || (status.value === 'ready' && result.value?.status === 'inside')),
);
const labels = {
    inside: 'Di lokasi absensi',
    outside: 'Di luar lokasi absensi',
    uncertain: 'Lokasi belum pasti',
    unconfigured: 'Lokasi belum diatur',
};
let request: AbortController | null = null;
let expiry: ReturnType<typeof setTimeout> | undefined;
function reset(): void {
    request?.abort();
    clearTimeout(expiry);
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
        const fix = await readGps(window.isSecureContext, navigator.geolocation, current.signal);
        if (current.signal.aborted || auth.account?.id !== owner) return;
        status.value = 'checking';
        await http.get('/auth/csrf-cookie', { signal: current.signal });
        const requestStarted = performance.now();
        const response = await http.post<ApiResponse<LocationCheck>>(
            '/portal/location-check',
            fix,
            { signal: current.signal },
        );
        if (current.signal.aborted || auth.account?.id !== owner) return;
        const remaining = gpsTimeToLive(
            response.data.data.valid_for_seconds,
            requestStarted,
            performance.now(),
        );
        if (remaining <= 0) {
            status.value = 'expired';
            return;
        }
        result.value = response.data.data;
        status.value = 'ready';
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
async function clockIn(): Promise<void> {
    if (!canClockIn.value || auth.account?.role !== 'driver') return;
    const owner = auth.account.id;
    const current = new AbortController();
    request = current;
    saving.value = true;
    saveError.value = '';
    try {
        if (!pending.value) {
            const fix = await readGps(
                window.isSecureContext,
                navigator.geolocation,
                current.signal,
            );
            if (current.signal.aborted || auth.account?.id !== owner) return;
            pending.value = { ...fix, idempotency_key: createUuid() };
        }
        await http.get('/auth/csrf-cookie', { signal: current.signal });
        if (current.signal.aborted || auth.account?.id !== owner) return;
        const response = await http.post<ApiResponse<{ location: { name: string } }>>(
            '/portal/clock-in',
            pending.value,
            { signal: current.signal },
        );
        if (current.signal.aborted || auth.account?.id !== owner) return;
        pending.value = null;
        emit('recorded', response.data.data.location.name);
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
            }
            saveError.value = pending.value
                ? 'Status absensi belum dapat dipastikan. Kirim ulang untuk memeriksa.'
                : (Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason));
            if (code === 409) emit('refresh');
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
</script>
<template>
    <section class="mobile-work-panel portal-stack" aria-labelledby="gps-title" :aria-busy="busy">
        <h2 id="gps-title" class="mobile-section-title flex items-center gap-2">Absen Masuk</h2>
        <div v-if="busy && !saving" role="status" class="portal-stack">
            <p class="mobile-support">Menentukan lokasi…</p>
            <div class="ds-skeleton h-5 rounded" aria-hidden="true" />
            <div class="ds-skeleton h-5 w-2/3 rounded" aria-hidden="true" />
        </div>
        <div v-else-if="status === 'error'" class="portal-stack" role="alert">
            <h3 class="mobile-field-heading">{{ errorTitle }}</h3>
            <p class="mobile-support">{{ error }}</p>
        </div>
        <div v-else-if="status === 'ready' && result" class="portal-stack" role="status">
            <DesignSystemBadge
                v-if="result.status !== 'inside'"
                :tone="result.status === 'outside' ? 'error' : 'review'"
                >{{ labels[result.status] }}</DesignSystemBadge
            >
            <template v-if="result.location">
                <p class="mobile-location-name">
                    <MapPin class="ds-icon shrink-0" aria-hidden="true" />
                    <span
                        >{{ result.status === 'inside' ? '' : 'Terdekat: '
                        }}{{ result.location.name }}</span
                    >
                </p>
                <p v-if="result.status === 'outside'" class="mobile-support">
                    Pindah ke lokasi absensi yang ditentukan.
                </p>
                <p v-if="result.status === 'uncertain'" class="mobile-support">
                    Cek ulang lokasi di tempat yang lebih terbuka.
                </p>
            </template>
            <p v-else class="mobile-support">Hubungi GA untuk mengatur titik absensi.</p>
        </div>
        <p v-else class="mobile-support" role="status">
            {{
                status === 'expired'
                    ? 'Posisi perlu diperbarui. Periksa lokasi kembali.'
                    : 'Periksa lokasi sebelum absen.'
            }}
        </p>
        <p v-if="saveError" class="mobile-review-note" role="alert">{{ saveError }}</p>
        <DesignSystemButton
            class="ds-full-width"
            :busy="saving"
            :disabled="!canClockIn"
            @click="clockIn"
            >{{
                saving ? 'Memproses absensi…' : pending ? 'Kirim ulang absensi' : 'Absen Masuk'
            }}</DesignSystemButton
        >
        <DesignSystemButton
            class="ds-full-width"
            tone="secondary"
            :busy="busy && !saving"
            :disabled="saving || !!pending"
            @click="check"
            ><LocateFixed v-if="!busy" class="ds-icon" aria-hidden="true" />{{
                busy ? 'Memeriksa lokasi…' : status === 'idle' ? 'Cek lokasi' : 'Cek ulang lokasi'
            }}</DesignSystemButton
        >
    </section>
</template>
