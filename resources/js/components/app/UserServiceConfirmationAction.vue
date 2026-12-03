<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, watch } from 'vue';
import axios from 'axios';
import DesignSystemButton from './DesignSystemButton.vue';
import UiMobileButton from './UiMobileButton.vue';
import { Check } from '@lucide/vue';
import { useAuthStore } from '@/stores/auth';
import { http, apiErrors, apiMessage } from '@/services/http';
import { readGps, GpsReadError, gpsMessages } from '@/lib/gps';
import { createUuid } from '@/lib/uuid';
import {
    serviceConfirmationState,
    serviceConfirmationIdentity,
    canConfirmService,
    createServiceConfirmationAction,
    type ServiceConfirmationResult,
} from '@/lib/service-confirmation';
import { portalTime } from '@/lib/mobile-portal';
import type { ApiResponse } from '@/types/api';
import type { PortalService } from '@/types/mobile-portal';
const props = defineProps<{ service: PortalService; appleUi?: boolean }>();
const emit = defineEmits<{
    refresh: [];
    lock: [active: boolean];
    recorded: [result: ServiceConfirmationResult];
}>();
const auth = useAuthStore();
const state = reactive(serviceConfirmationState());
const isReturn = computed(() => props.service.phase === 'return');
const available = computed(() => canConfirmService(props.service) && auth.account?.role === 'user');
const action = createServiceConfirmationAction(
    state,
    () => (auth.account?.role === 'user' ? auth.account.id : null),
    () => props.service,
    {
        gps: (signal) => readGps(window.isSecureContext, navigator.geolocation, signal),
        csrf: async (signal) => {
            await http.get('/auth/csrf-cookie', { signal });
        },
        send: async (id, input, signal) =>
            (
                await http.post<ApiResponse<ServiceConfirmationResult>>(
                    `/portal/services/${encodeURIComponent(id)}/${isReturn.value ? 'drop-off' : 'board'}`,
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
watch([() => auth.account?.id, () => serviceConfirmationIdentity(props.service)], action.clear, {
    flush: 'sync',
});
watch(
    () => state.busy || !!state.pending,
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
    if (response && owner === auth.account?.id) emit('recorded', response);
}
</script>
<template>
    <div :class="appleUi ? 'ui-mobile-form mt-4' : 'portal-stack mt-4'" :aria-busy="state.busy">
        <p
            v-if="state.confirmedAt"
            :class="appleUi ? 'ui-mobile-user-confirmation' : 'mobile-review-note'"
            role="status"
        >
            Konfirmasi {{ isReturn ? 'turun' : 'naik' }} tercatat
            {{ portalTime(state.confirmedAt) }}.
        </p>
        <template v-else>
            <p
                v-if="state.error"
                :class="appleUi ? 'ui-mobile-field-message' : 'ds-form-error'"
                role="alert"
            >
                {{ state.error }}
            </p>
            <UiMobileButton
                v-if="appleUi"
                :loading="state.busy"
                :disabled="!available"
                @click="confirm"
            >
                <Check v-if="!state.busy" :size="19" aria-hidden="true" />
                {{
                    state.busy
                        ? 'Memproses konfirmasi…'
                        : state.pending
                          ? 'Kirim ulang konfirmasi'
                          : isReturn
                            ? 'Konfirmasi turun'
                            : 'Konfirmasi naik'
                }}
            </UiMobileButton>
            <DesignSystemButton
                v-else
                class="ds-full-width"
                :busy="state.busy"
                :disabled="!available"
                @click="confirm"
                >{{
                    state.busy
                        ? 'Memproses konfirmasi…'
                        : state.pending
                          ? 'Kirim ulang konfirmasi'
                          : isReturn
                            ? 'Sudah turun'
                            : 'Sudah naik'
                }}</DesignSystemButton
            >
            <p v-if="!available" class="mobile-unavailable">
                {{ !service.drive_in_at ? 'Menunggu Drive In.' : 'Konfirmasi belum tersedia.' }}
            </p>
        </template>
    </div>
</template>
