<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import axios from 'axios';
import { ArrowUpRight, ArrowDownLeft, RefreshCw } from '@lucide/vue';
import DesignSystemButton from './DesignSystemButton.vue';
import PortalRequestState from './PortalRequestState.vue';
import PortalSelect from './PortalSelect.vue';
import PortalSearchSelect from './PortalSearchSelect.vue';
import { http, apiErrors, apiMessage } from '@/services/http';
import { useAuthStore } from '@/stores/auth';
import { readGps, GpsReadError, gpsMessages, type GpsFix } from '@/lib/gps';
import { createUuid } from '@/lib/uuid';
import {
    departureDefaults,
    departurePassengers,
    preferredPassenger,
    plannedDeparture,
    canStartDriveIn,
    isDriveInResult,
    type DepartureOptions,
} from '@/lib/departure';
import { portalTime } from '@/lib/mobile-portal';
import type { PortalOverview } from '@/types/mobile-portal';
import type { ApiResponse } from '@/types/api';
const props = withDefaults(
    defineProps<{
        attendance: PortalOverview['attendance'];
        date: string;
        phase?: 'departure' | 'return';
        cancelable?: boolean;
    }>(),
    { phase: 'departure' },
);
const isReturn = computed(() => props.phase === 'return');
const apiPath = computed(() => `/portal/${isReturn.value ? 'return' : 'departure'}`);
const emit = defineEmits<{ started: []; refresh: []; cancel: []; lock: [active: boolean] }>();
const auth = useAuthStore();
const options = ref<DepartureOptions | null>(null);
const status = ref<'loading' | 'ready' | 'error'>('loading');
const error = ref('');
const saving = ref(false);
const origin = ref<'AST' | 'MESS'>('AST');
const mess = ref('');
const passenger = ref('');
const vehicle = ref('');
const pending = ref<
    | (GpsFix & {
          idempotency_key: string;
          work_session_id: string;
          passenger_id: string;
          vehicle_id: string;
          origin_type: 'AST' | 'MESS';
          mess_location_id: string | null;
      })
    | null
>(null);
let request: AbortController | null = null;
const users = computed(() =>
    options.value ? departurePassengers(options.value, origin.value, mess.value) : [],
);
const person = computed(() => users.value.find((item) => item.id === passenger.value));
const chosenVehicle = computed(() =>
    options.value?.vehicles.find((item) => item.id === vehicle.value),
);
const passengerOptions = computed(() =>
    users.value.map((item) => ({
        id: item.id,
        label: `${item.name}${item.is_default ? ' · Default' : ''}${item.available ? '' : ' — Sedang dilayani'}`,
        searchText: item.nik,
        description:
            item.origin_type === 'MESS'
                ? (options.value?.messes.find((site) => site.id === item.mess_location_id)?.name ??
                  'MESS')
                : 'AST',
        disabled: !item.available,
    })),
);
const vehicleOptions = computed(
    () =>
        options.value?.vehicles.map((item) => ({
            id: item.id,
            label: `${item.plate_number}${item.is_default ? ' · Default' : ''}${item.available ? '' : ' — Sedang digunakan'}`,
            description: `${item.brand} ${item.model}`,
            disabled: !item.available,
        })) ?? [],
);
const active = computed(() => canStartDriveIn(props.attendance, props.phase));
const planned = computed(() =>
    plannedDeparture(props.attendance?.service_date ?? props.date, person.value),
);
const locked = computed(() => saving.value || !!pending.value);
watch(locked, (active) => emit('lock', active), { immediate: true, flush: 'sync' });
const canStart = computed(
    () =>
        !saving.value &&
        (pending.value !== null ||
            (active.value &&
                status.value === 'ready' &&
                person.value?.available &&
                chosenVehicle.value?.available)),
);
watch([origin, mess], () => {
    if (!users.value.some((item) => item.id === passenger.value))
        passenger.value =
            preferredPassenger(users.value, options.value?.preferred_passenger_id)?.id ?? '';
});
function clear(): void {
    request?.abort();
    options.value = null;
    pending.value = null;
    saving.value = false;
    error.value = '';
    passenger.value = '';
    vehicle.value = '';
}
watch(() => auth.account?.id, clear, { flush: 'sync' });
async function load(): Promise<void> {
    if (locked.value || auth.account?.role !== 'driver') return;
    request?.abort();
    const current = new AbortController();
    request = current;
    const owner = auth.account.id;
    status.value = 'loading';
    error.value = '';
    try {
        const response = await http.get<ApiResponse<DepartureOptions>>(`${apiPath.value}/options`, {
            signal: current.signal,
            params: isReturn.value ? { work_session_id: props.attendance?.id } : undefined,
        });
        if (current.signal.aborted || auth.account?.id !== owner) return;
        const initial = options.value === null;
        options.value = response.data.data;
        if (initial) {
            const defaults = departureDefaults(options.value);
            origin.value = defaults.origin;
            mess.value = defaults.mess;
            passenger.value = defaults.passenger;
            vehicle.value = defaults.vehicle;
        }
        status.value = 'ready';
    } catch (reason) {
        if (current.signal.aborted || auth.account?.id !== owner) return;
        status.value = 'error';
        error.value = apiMessage(reason);
    }
}
async function start(): Promise<void> {
    if (!canStart.value || !auth.account || !props.attendance) return;
    const owner = auth.account.id;
    const current = new AbortController();
    request = current;
    saving.value = true;
    error.value = '';
    try {
        if (!pending.value) {
            const selection = {
                work_session_id: props.attendance.id,
                passenger_id: passenger.value,
                vehicle_id: vehicle.value,
                origin_type: origin.value,
                mess_location_id: origin.value === 'MESS' ? mess.value : null,
            };
            const fix = await readGps(
                window.isSecureContext,
                navigator.geolocation,
                current.signal,
            );
            if (current.signal.aborted || auth.account?.id !== owner) return;
            pending.value = { ...selection, ...fix, idempotency_key: createUuid() };
        }
        await http.get('/auth/csrf-cookie', { signal: current.signal });
        if (current.signal.aborted || auth.account?.id !== owner) return;
        const response = await http.post<
            ApiResponse<{ id: string; work_session_id: string; phase: string; recorded_at: string }>
        >(`${apiPath.value}/drive-in`, pending.value, { signal: current.signal });
        const result = response.data.data;
        if (!isDriveInResult(result, pending.value.work_session_id, props.phase))
            throw new Error('Hasil Drive In belum dapat dipastikan.');
        if (current.signal.aborted || auth.account?.id !== owner) return;
        pending.value = null;
        emit('started');
    } catch (reason) {
        if (current.signal.aborted || auth.account?.id !== owner) return;
        if (reason instanceof GpsReadError) error.value = gpsMessages[reason.kind].message;
        else {
            const code = axios.isAxiosError(reason) ? reason.response?.status : undefined;
            if (code && code >= 400 && code < 500) pending.value = null;
            error.value = pending.value
                ? 'Status Drive In belum dapat dipastikan. Kirim ulang untuk memeriksa.'
                : (Object.values(apiErrors(reason)).flat()[0] ?? apiMessage(reason));
            if (code === 409) emit('refresh');
        }
    } finally {
        if (!current.signal.aborted && auth.account?.id === owner) saving.value = false;
    }
}
onMounted(load);
onBeforeUnmount(() => {
    clear();
    emit('lock', false);
});
</script>
<template>
    <section class="mobile-work-panel portal-stack" aria-labelledby="service-title">
        <div class="flex items-center justify-between gap-3">
            <h2 id="service-title" class="mobile-section-title flex items-center gap-2">
                <component
                    :is="isReturn ? ArrowDownLeft : ArrowUpRight"
                    class="ds-icon"
                    aria-hidden="true"
                />{{ isReturn ? 'Pulang' : 'Berangkat' }}
            </h2>
            <button
                type="button"
                class="ds-icon-button"
                aria-label="Perbarui pilihan"
                :disabled="locked || status === 'loading'"
                @click="load"
            >
                <RefreshCw class="ds-icon" aria-hidden="true" />
            </button>
        </div>
        <PortalRequestState v-if="status === 'loading'" mode="loading" />
        <PortalRequestState
            v-else-if="status === 'error'"
            mode="error"
            :message="error"
            @retry="load"
        />
        <form v-else-if="options" class="portal-stack" :aria-busy="saving" @submit.prevent="start">
            <div class="ds-field">
                <label for="service-user" class="ds-label">User</label
                ><PortalSearchSelect
                    id="service-user"
                    v-model="passenger"
                    label="User"
                    :options="passengerOptions"
                    :disabled="locked || !users.length"
                />
                <p v-if="!users.length" class="mobile-support">
                    {{
                        origin === 'MESS' && !mess
                            ? 'Pilih MESS terlebih dahulu.'
                            : 'User belum tersedia untuk asal ini.'
                    }}
                </p>
            </div>
            <div class="ds-field">
                <label for="service-vehicle" class="ds-label">Kendaraan</label
                ><PortalSearchSelect
                    id="service-vehicle"
                    v-model="vehicle"
                    label="Kendaraan"
                    :options="vehicleOptions"
                    :disabled="locked || !options.vehicles.length"
                />
                <p v-if="!options.vehicles.length" class="mobile-support">
                    Kendaraan belum diatur. Hubungi GA.
                </p>
            </div>
            <p v-if="person && !isReturn" class="mobile-support">
                Berangkat {{ origin }} {{ planned ? portalTime(planned) : '—' }} · Jemput
                {{ person.pickup_time ?? '—' }}
            </p>
            <details class="driver-api-disclosure">
                <summary>
                    {{
                        origin === 'AST'
                            ? 'AST'
                            : (options.messes.find((site) => site.id === mess)?.name ?? 'MESS')
                    }}
                    · Ubah asal
                </summary>
                <div class="portal-stack">
                    <div class="ds-field">
                        <label for="service-origin" class="ds-label">{{
                            isReturn ? 'Kelompok User' : 'Asal kendaraan'
                        }}</label><PortalSelect
                            id="service-origin"
                            v-model="origin"
                            :disabled="locked"
                            ><option value="AST">AST</option>
                            <option value="MESS">MESS</option></PortalSelect
                        >
                    </div>
                    <div v-if="origin === 'MESS'" class="ds-field">
                        <label for="service-mess" class="ds-label">MESS</label
                        ><PortalSelect id="service-mess" v-model="mess" :disabled="locked"
                            ><option disabled value="">Pilih MESS</option>
                            <option v-for="site in options.messes" :key="site.id" :value="site.id">
                                {{ site.name }}
                            </option></PortalSelect
                        >
                        <p v-if="!options.messes.length" class="mobile-support">
                            MESS belum diatur. Hubungi GA.
                        </p>
                    </div>
                </div>
            </details>
            <p v-if="error" class="ds-form-error" role="alert">{{ error }}</p>
            <p v-if="!active" class="mobile-review-note">
                {{
                    isReturn
                        ? 'Selesaikan Berangkat terlebih dahulu.'
                        : 'Absen Masuk terlebih dahulu.'
                }}
            </p>
            <RouterLink
                v-if="!active && !isReturn"
                to="/driver/attendance"
                class="driver-api-text-link"
                >Buka Absensi</RouterLink
            >
            <DesignSystemButton
                type="submit"
                class="ds-full-width"
                :busy="saving"
                :disabled="!canStart"
                >{{
                    saving
                        ? 'Memproses Drive In…'
                        : pending
                          ? 'Kirim ulang Drive In'
                          : isReturn
                            ? 'Drive In Pulang'
                            : 'Drive In Berangkat'
                }}</DesignSystemButton
            >
        </form>
        <DesignSystemButton
            v-if="cancelable"
            tone="quiet"
            :disabled="locked"
            @click="emit('cancel')"
            >Batal</DesignSystemButton
        >
    </section>
</template>
