<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Clock3 } from '@lucide/vue';
import axios from 'axios';
import DesignSystemButton from './DesignSystemButton.vue';
import UiMobileButton from './UiMobileButton.vue';
import UiMobileClockOutSheet from './UiMobileClockOutSheet.vue';
import { useAuthStore } from '@/stores/auth';
import { http, apiErrors, apiMessage } from '@/services/http';
import { readGps, GpsReadError, gpsMessages } from '@/lib/gps';
import { createUuid } from '@/lib/uuid';
import {
    clockOutState,
    clockOutIdentity,
    canClockOut,
    createClockOutAction,
    type ClockOutResult,
} from '@/lib/clock-out';
import { portalTime } from '@/lib/mobile-portal';
import type { ApiResponse } from '@/types/api';
import type { PortalOverview } from '@/types/mobile-portal';
const props = defineProps<{
    attendance: NonNullable<PortalOverview['attendance']>;
    appleUi?: boolean;
}>();
const emit = defineEmits<{
    refresh: [];
    recorded: [result: ClockOutResult];
    lock: [active: boolean];
}>();
const auth = useAuthStore();
const state = reactive(clockOutState());
const sheetOpen = ref(false);
const available = computed(() => canClockOut(props.attendance) && auth.account?.role === 'driver');
const action = createClockOutAction(
    state,
    () => (auth.account?.role === 'driver' ? auth.account.id : null),
    () => props.attendance,
    {
        gps: (signal) => readGps(window.isSecureContext, navigator.geolocation, signal),
        csrf: async (signal) => {
            await http.get('/auth/csrf-cookie', { signal });
        },
        send: async (id, input, signal) =>
            (
                await http.post<ApiResponse<ClockOutResult>>(
                    `/portal/sessions/${encodeURIComponent(id)}/clock-out`,
                    input,
                    { signal },
                )
            ).data.data,
    },
    createUuid,
    (reason) => {
        const status = axios.isAxiosError(reason) ? reason.response?.status : undefined;
        if (status === 409 || status === 404) emit('refresh');
        return {
            status,
            message:
                reason instanceof GpsReadError
                    ? gpsMessages[reason.kind].message
                    : (Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason)),
        };
    },
);
watch(
    [() => auth.account?.id, () => clockOutIdentity(props.attendance)],
    () => {
        sheetOpen.value = false;
        action.clear();
    },
    { flush: 'sync' },
);
watch(
    () => sheetOpen.value || state.busy || !!state.pending,
    (active) => emit('lock', active),
    { immediate: true, flush: 'sync' },
);
onBeforeUnmount(() => {
    action.clear();
    emit('lock', false);
});
async function confirm(): Promise<void> {
    const owner = auth.account?.id;
    const response = await action.submit();
    if (response && owner === auth.account?.id) {
        sheetOpen.value = false;
        emit('recorded', response);
    }
}
</script>
<template>
    <template v-if="appleUi">
        <UiMobileButton
            class="ui-mobile-work-action"
            :disabled="!available || !!state.confirmedAt"
            :loading="state.busy"
            aria-haspopup="dialog"
            :aria-expanded="sheetOpen"
            @click="sheetOpen = true"
        >
            <Clock3 v-if="!state.busy" :size="19" aria-hidden="true" />
            {{ state.pending && !state.busy ? 'Kirim ulang absensi' : 'Absen Pulang' }}
        </UiMobileButton>
        <UiMobileClockOutSheet
            v-model:open="sheetOpen"
            :busy="state.busy"
            :pending="!!state.pending"
            :error="state.error"
            @checked="state.error = ''"
            @confirm="confirm"
        />
    </template>
    <div v-else class="portal-stack" :aria-busy="state.busy">
        <p v-if="state.confirmedAt" class="mobile-review-note" role="status">
            Absen Pulang tercatat {{ portalTime(state.confirmedAt) }}.
        </p>
        <template v-else>
            <p v-if="state.error" class="ds-form-error" role="alert">{{ state.error }}</p>
            <DesignSystemButton
                class="ds-full-width"
                :busy="state.busy"
                :disabled="!available"
                @click="confirm"
            >
                {{
                    state.busy
                        ? 'Mencatat Absen Pulang…'
                        : state.pending
                          ? 'Kirim ulang absensi'
                          : 'Absen Pulang'
                }}
            </DesignSystemButton>
            <p v-if="!available" class="mobile-unavailable">Menunggu layanan Pulang selesai.</p>
        </template>
    </div>
</template>
