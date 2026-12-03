import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import axios from 'axios';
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
import type { PortalOverview } from '@/types/mobile-portal';
import type { ApiResponse } from '@/types/api';
export function useServiceDriveIn(
    props: {
        attendance: PortalOverview['attendance'];
        date: string;
        phase: 'departure' | 'return';
    },
    callbacks: { started: () => void; refresh: () => void; lock: (active: boolean) => void },
) {
    const isReturn = computed(() => props.phase === 'return');
    const apiPath = computed(() => `/portal/${props.phase}`);
    const auth = useAuthStore();
    const options = ref<DepartureOptions | null>(null);
    const status = ref<'loading' | 'ready' | 'error'>('loading');
    const error = ref('');
    const fieldErrors = ref<Record<string, string[]>>({});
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
    const active = computed(() => canStartDriveIn(props.attendance, props.phase));
    const planned = computed(() =>
        plannedDeparture(props.attendance?.service_date ?? props.date, person.value),
    );
    const locked = computed(() => saving.value || !!pending.value);
    watch(locked, (active) => callbacks.lock(active), { immediate: true, flush: 'sync' });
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
    watch([origin, mess, passenger, vehicle], () => {
        if (!locked.value && Object.keys(fieldErrors.value).length) {
            fieldErrors.value = {};
            error.value = '';
        }
    });
    function clear(): void {
        request?.abort();
        options.value = null;
        pending.value = null;
        saving.value = false;
        error.value = '';
        fieldErrors.value = {};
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
        fieldErrors.value = {};
        try {
            const response = await http.get<ApiResponse<DepartureOptions>>(
                `${apiPath.value}/options`,
                {
                    signal: current.signal,
                    params: isReturn.value ? { work_session_id: props.attendance?.id } : undefined,
                },
            );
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
        fieldErrors.value = {};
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
                ApiResponse<{
                    id: string;
                    work_session_id: string;
                    phase: string;
                    recorded_at: string;
                }>
            >(`${apiPath.value}/drive-in`, pending.value, { signal: current.signal });
            const result = response.data.data;
            if (!isDriveInResult(result, pending.value.work_session_id, props.phase))
                throw new Error('Hasil Drive In belum dapat dipastikan.');
            if (current.signal.aborted || auth.account?.id !== owner) return;
            pending.value = null;
            callbacks.started();
        } catch (reason) {
            if (current.signal.aborted || auth.account?.id !== owner) return;
            if (reason instanceof GpsReadError) error.value = gpsMessages[reason.kind].message;
            else {
                const code = axios.isAxiosError(reason) ? reason.response?.status : undefined;
                if (code && code >= 400 && code < 500 && code !== 408) pending.value = null;
                fieldErrors.value = apiErrors(reason);
                error.value = pending.value
                    ? 'Status Drive In belum dapat dipastikan. Kirim ulang untuk memeriksa.'
                    : (Object.values(fieldErrors.value).flat()[0] ?? apiMessage(reason));
                if (code === 409) callbacks.refresh();
            }
        } finally {
            if (!current.signal.aborted && auth.account?.id === owner) saving.value = false;
        }
    }
    onMounted(load);
    onBeforeUnmount(() => {
        clear();
        callbacks.lock(false);
    });
    return {
        isReturn,
        options,
        status,
        error,
        fieldErrors,
        saving,
        origin,
        mess,
        passenger,
        vehicle,
        pending,
        users,
        person,
        active,
        planned,
        locked,
        canStart,
        load,
        start,
    };
}
