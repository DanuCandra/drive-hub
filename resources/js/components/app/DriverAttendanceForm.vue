<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import PortalSelect from './PortalSelect.vue';
import DesignSystemButton from './DesignSystemButton.vue';
import {
    formatAttendanceTime,
    initialServiceSelection,
    plannedDeparture,
    serviceForPhase,
} from '@/lib/driver-attendance';
import type {
    DriverContext,
    ServicePhase,
    ServiceSelection,
    ServiceSelectionForm,
} from '@/types/attendance';

const props = defineProps<{
    context: DriverContext;
    phase: ServicePhase;
    busy: boolean;
    errors: Record<string, string[]>;
    refreshToken: number;
}>();
const emit = defineEmits<{ save: [value: ServiceSelection] }>();
const form = ref<ServiceSelectionForm>(initialServiceSelection(props.context, props.phase));
const baseVersion = ref(props.context.current_session?.lock_version);
const localError = ref('');
const storageError = ref('');
const session = computed(() => props.context.current_session);
const existing = computed(() => serviceForPhase(session.value, props.phase));
const passengers = computed(() =>
    props.context.passengers.filter(
        (p) => props.phase === 'return' || p.group === form.value.origin_type,
    ),
);
const selected = computed(() =>
    props.context.passengers.find((p) => p.id === form.value.passenger_id),
);
const usingSnapshot = computed(
    () =>
        existing.value?.passenger.id === form.value.passenger_id &&
        (props.phase === 'return' || existing.value.origin_type === form.value.origin_type),
);
const standard = computed(() =>
    usingSnapshot.value ? existing.value?.standard : selected.value?.standard,
);
const ambiguous = computed(() => !usingSnapshot.value && !!selected.value?.standard_ambiguous);
const pickup = computed(() => standard.value?.pickup_at ?? null);
const departure = computed(() => {
    if (!standard.value || !selected.value || !form.value.origin_type) return null;
    return plannedDeparture(
        { ...selected.value, standard: standard.value, standard_ambiguous: ambiguous.value },
        form.value.origin_type,
    );
});
const key = computed(
    () =>
        'drivehub:driver-draft:v1:' +
        props.context.driver.id +
        ':' +
        (session.value?.id ?? props.context.service_date) +
        ':' +
        props.phase,
);
const prefix = computed(() => 'driver-' + props.phase + '-');
let restoring = false;
function restore(): void {
    restoring = true;
    form.value = initialServiceSelection(props.context, props.phase);
    baseVersion.value = session.value?.lock_version;
    localError.value = '';
    try {
        const raw = localStorage.getItem(key.value);
        if (raw) {
            const draft = JSON.parse(raw);
            if (
                draft?.owner === props.context.driver.id &&
                draft?.phase === props.phase &&
                draft?.session === (session.value?.id ?? null) &&
                draft?.date === (session.value?.service_date ?? props.context.service_date) &&
                typeof draft.passenger_id === 'string' &&
                typeof draft.vehicle_id === 'string' &&
                ['', 'AST', 'MESS'].includes(draft.origin_type) &&
                ['', 'AST', 'MESS'].includes(draft.destination_type)
            ) {
                form.value = {
                    passenger_id: draft.passenger_id,
                    vehicle_id: draft.vehicle_id,
                    origin_type: draft.origin_type,
                    destination_type: draft.destination_type,
                };
                if (Number.isInteger(draft.lock_version)) baseVersion.value = draft.lock_version;
            }
        }
    } catch {
        storageError.value = 'Draf belum dapat disimpan di perangkat. Jangan tutup halaman.';
    }
    void nextTick(() => {
        restoring = false;
    });
}
function clearDraft(draftKey = key.value): void {
    try {
        localStorage.removeItem(draftKey);
    } catch {
        /* The form remains usable without browser storage. */
    }
}
watch(key, restore, { immediate: true });
watch(
    form,
    (value) => {
        if (restoring) return;
        try {
            localStorage.setItem(
                key.value,
                JSON.stringify({
                    ...value,
                    owner: props.context.driver.id,
                    phase: props.phase,
                    session: session.value?.id ?? null,
                    date: session.value?.service_date ?? props.context.service_date,
                    lock_version: baseVersion.value,
                }),
            );
            storageError.value = '';
        } catch {
            storageError.value = 'Draf belum dapat disimpan di perangkat. Jangan tutup halaman.';
        }
    },
    { deep: true },
);
watch(
    () => props.refreshToken,
    () => {
        baseVersion.value = session.value?.lock_version;
    },
);
function chooseGroup(): void {
    if (!passengers.value.some((p) => p.id === form.value.passenger_id))
        form.value.passenger_id = '';
}
async function submit(): Promise<void> {
    localError.value = '';
    if (
        !form.value.passenger_id ||
        !form.value.vehicle_id ||
        !(props.phase === 'departure' ? form.value.origin_type : form.value.destination_type)
    ) {
        localError.value = 'Lengkapi pilihan layanan.';
        await nextTick();
        document
            .getElementById(
                prefix.value +
                    (!form.value.passenger_id
                        ? 'passenger'
                        : !form.value.vehicle_id
                          ? 'vehicle'
                          : 'group'),
            )
            ?.focus();
        return;
    }
    emit('save', {
        passenger_id: form.value.passenger_id,
        vehicle_id: form.value.vehicle_id,
        ...(props.phase === 'departure'
            ? { origin_type: form.value.origin_type }
            : { destination_type: form.value.destination_type }),
        ...(baseVersion.value !== undefined ? { lock_version: baseVersion.value } : {}),
    });
}
defineExpose({ clearDraft, draftKey: () => key.value });
</script>
<template>
    <form class="portal-stack" :aria-busy="busy" @submit.prevent="submit">
        <div class="ds-field">
            <label :for="prefix + 'group'" class="ds-label">{{
                phase === 'departure' ? 'Asal kendaraan' : 'Tujuan akhir kendaraan'
            }}</label>
            <PortalSelect
                :id="prefix + 'group'"
                v-model="form[phase === 'departure' ? 'origin_type' : 'destination_type']"
                :disabled="busy"
                required
                :aria-invalid="!!(errors.origin_type || errors.destination_type)"
                :aria-describedby="
                    errors.origin_type || errors.destination_type
                        ? prefix + 'group-error'
                        : undefined
                "
                @change="chooseGroup"
            >
                <option value="" disabled>Pilih AST atau MESS</option>
                <option value="AST">AST</option>
                <option value="MESS">MESS</option>
            </PortalSelect>
            <p
                v-if="errors.origin_type || errors.destination_type"
                :id="prefix + 'group-error'"
                class="ds-form-error"
            >
                {{ (errors.origin_type ?? errors.destination_type)?.[0] }}
            </p>
        </div>
        <div class="ds-field">
            <label :for="prefix + 'passenger'" class="ds-label">User</label>
            <PortalSelect
                :id="prefix + 'passenger'"
                v-model="form.passenger_id"
                :disabled="busy"
                required
                :aria-invalid="!!errors.passenger_id"
                :aria-describedby="errors.passenger_id ? prefix + 'passenger-error' : undefined"
            >
                <option value="" disabled>Pilih User</option>
                <option
                    v-if="form.passenger_id && !passengers.some((p) => p.id === form.passenger_id)"
                    :value="form.passenger_id"
                    disabled
                >
                    {{ existing?.passenger.name ?? 'User tidak tersedia' }}
                </option>
                <option v-for="person in passengers" :key="person.id" :value="person.id">
                    {{ person.name }}{{ phase === 'return' ? ' · ' + person.group : '' }}
                </option>
            </PortalSelect>
            <p v-if="errors.passenger_id" :id="prefix + 'passenger-error'" class="ds-form-error">
                {{ errors.passenger_id[0] }}
            </p>
            <p v-else-if="!passengers.length" class="ds-section-note">
                User belum tersedia. Hubungi GA/IT.
            </p>
        </div>
        <div class="ds-field">
            <label :for="prefix + 'vehicle'" class="ds-label">Kendaraan</label>
            <PortalSelect
                :id="prefix + 'vehicle'"
                v-model="form.vehicle_id"
                :disabled="busy"
                required
                :aria-invalid="!!errors.vehicle_id"
                :aria-describedby="errors.vehicle_id ? prefix + 'vehicle-error' : undefined"
            >
                <option value="" disabled>Pilih kendaraan</option>
                <option
                    v-if="
                        form.vehicle_id && !context.vehicles.some((v) => v.id === form.vehicle_id)
                    "
                    :value="form.vehicle_id"
                    disabled
                >
                    {{ existing?.vehicle.plate_number ?? 'Kendaraan tidak tersedia' }}
                </option>
                <option v-for="vehicle in context.vehicles" :key="vehicle.id" :value="vehicle.id">
                    {{ vehicle.plate_number }} · {{ vehicle.name }}
                </option>
            </PortalSelect>
            <p v-if="errors.vehicle_id" :id="prefix + 'vehicle-error'" class="ds-form-error">
                {{ errors.vehicle_id[0] }}
            </p>
            <p v-else-if="!context.vehicles.length" class="ds-section-note">
                Kendaraan belum tersedia. Hubungi GA/IT.
            </p>
        </div>
        <dl
            v-if="selected && (phase === 'departure' || form.destination_type === 'AST')"
            class="portal-recognized portal-plan"
        >
            <template v-if="phase === 'departure'">
                <div>
                    <dt>Jemput</dt>
                    <dd>
                        {{
                            formatAttendanceTime(
                                pickup,
                                session?.service_date ?? context.service_date,
                            )
                        }}
                    </dd>
                </div>
                <div>
                    <dt>Berangkat dari {{ form.origin_type || '—' }}</dt>
                    <dd>
                        {{
                            formatAttendanceTime(
                                departure,
                                session?.service_date ?? context.service_date,
                            )
                        }}
                    </dd>
                </div>
            </template>
            <div v-else-if="form.destination_type === 'AST'">
                <dt>Kembali ke AST</dt>
                <dd>
                    {{
                        standard?.return_minutes === null || standard?.return_minutes === undefined
                            ? 'Belum diatur'
                            : standard.return_minutes + ' menit'
                    }}
                </dd>
            </div>
        </dl>
        <p v-if="ambiguous" class="ds-form-error">Standar waktu perlu diperiksa GA/IT.</p>
        <p v-else-if="selected && !standard" class="ds-section-note">Standar waktu belum diatur.</p>
        <p v-if="storageError" class="ds-form-error" role="alert">{{ storageError }}</p>
        <p v-if="localError" class="ds-form-error" role="alert">{{ localError }}</p>
        <DesignSystemButton type="submit" class="ds-full-width" :busy="busy" :disabled="ambiguous">
            Drive In
        </DesignSystemButton>
    </form>
</template>
