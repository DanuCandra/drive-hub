<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { MapPin, RotateCw } from '@lucide/vue';
import UiMobileButton from './UiMobileButton.vue';
import UiMobileSheet from './UiMobileSheet.vue';
import UiMobileState from './UiMobileState.vue';
import { checkAttendanceLocation } from '@/services/attendance-location';
import { apiErrors, apiMessage } from '@/services/http';
import { GpsReadError, gpsMessages, type LocationCheck } from '@/lib/gps';

const props = defineProps<{ busy: boolean; pending: boolean; error: string }>();
const emit = defineEmits<{ checked: []; confirm: [] }>();
const open = defineModel<boolean>('open', { default: false });
const result = ref<LocationCheck | null>(null);
const checking = ref(false);
const checkError = ref('');
let request: AbortController | undefined;
let expiry: ReturnType<typeof setTimeout> | undefined;
let validUntil = 0;
const messages = {
    outside: ['Di luar lokasi absensi', 'Dekati titik absensi AST atau MESS.'],
    uncertain: ['Lokasi belum akurat', 'Pindah ke tempat yang lebih terbuka, lalu cek ulang.'],
    unconfigured: ['Lokasi belum diatur', 'Hubungi GA untuk mengatur titik absensi.'],
} as const;
const location = computed(() => (result.value?.status === 'inside' ? result.value.location : null));
const locationMessage = computed(() => {
    if (result.value && result.value.status !== 'inside') return messages[result.value.status];
    return ['Lokasi Absen Pulang', 'Periksa lokasi sebelum absen.'] as const;
});
function reset(): void {
    request?.abort();
    clearTimeout(expiry);
    checking.value = false;
    result.value = null;
    checkError.value = '';
    validUntil = 0;
}
async function check(): Promise<void> {
    if (!open.value || props.busy || props.pending) return;
    reset();
    emit('checked');
    const current = new AbortController();
    request = current;
    checking.value = true;
    try {
        const { checked, remaining } = await checkAttendanceLocation(current.signal);
        if (current.signal.aborted) return;
        if (remaining <= 0) {
            checkError.value = 'Posisi perlu diperbarui. Cek ulang lokasi.';
            return;
        }
        result.value = checked;
        validUntil = performance.now() + remaining;
        expiry = setTimeout(() => {
            result.value = null;
            if (!props.pending && !props.busy)
                checkError.value = 'Posisi perlu diperbarui. Cek ulang lokasi.';
        }, remaining);
    } catch (reason) {
        if (current.signal.aborted) return;
        checkError.value =
            reason instanceof GpsReadError
                ? gpsMessages[reason.kind].message
                : (Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason));
    } finally {
        if (!current.signal.aborted) checking.value = false;
    }
}
watch(open, (visible) => {
    if (visible && !props.pending && !props.busy) void check();
    else if (!visible) reset();
});
watch(
    () => props.error,
    (error) => {
        if (error && !props.pending) reset();
    },
);
onBeforeUnmount(reset);

function confirm(): void {
    if (props.busy || !open.value) return;
    if (props.pending || (location.value && performance.now() < validUntil)) emit('confirm');
    else void check();
}
</script>

<template>
    <UiMobileSheet
        v-model:open="open"
        title="Absen Pulang"
        description="Periksa titik absensi sebelum menyelesaikan waktu kerja."
    >
        <UiMobileState v-if="checking" state="loading" />
        <UiMobileState
            v-else-if="checkError && !pending"
            state="error"
            title="Lokasi belum dapat diperiksa"
            :description="checkError"
            @retry="check"
        />
        <template v-else>
            <div class="ui-mobile-location-result" role="status">
                <span
                    class="ui-mobile-location-icon"
                    :class="{ 'ui-mobile-location-icon--success': location }"
                >
                    <MapPin :size="22" aria-hidden="true" />
                </span>
                <div>
                    <h3>{{ location?.name ?? locationMessage[0] }}</h3>
                    <p v-if="!pending">
                        {{ location ? 'Dalam radius absensi' : locationMessage[1] }}
                    </p>
                </div>
            </div>
            <div class="ui-mobile-form ui-mobile-location-actions">
                <p v-if="error" class="ui-mobile-field-message" role="alert">{{ error }}</p>
                <UiMobileButton
                    v-if="location || pending || busy"
                    :loading="busy"
                    @click="confirm"
                    >{{
                        busy
                            ? 'Mencatat Absen Pulang…'
                            : pending
                              ? 'Kirim ulang absensi'
                              : 'Catat Absen Pulang'
                    }}</UiMobileButton
                >
                <UiMobileButton v-else variant="secondary" @click="check">
                    <RotateCw :size="17" aria-hidden="true" />Cek ulang lokasi
                </UiMobileButton>
            </div>
        </template>
    </UiMobileSheet>
</template>
