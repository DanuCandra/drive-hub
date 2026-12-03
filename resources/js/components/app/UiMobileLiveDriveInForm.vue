<script setup lang="ts">
import { computed } from 'vue';
import { ArrowDownLeft, ArrowUpRight, RotateCw } from '@lucide/vue';
import UiMobileButton from './UiMobileButton.vue';
import UiMobilePicker from './UiMobilePicker.vue';
import UiMobileState from './UiMobileState.vue';
import { useServiceDriveIn } from '@/composables/useServiceDriveIn';
import { portalTime } from '@/lib/mobile-portal';
import type { PortalOverview } from '@/types/mobile-portal';

const props = withDefaults(
    defineProps<{
        attendance: NonNullable<PortalOverview['attendance']>;
        date: string;
        phase?: 'departure' | 'return';
    }>(),
    { phase: 'departure' },
);
const emit = defineEmits<{ started: []; refresh: []; lock: [active: boolean] }>();
const {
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
    planned,
    locked,
    canStart,
    load,
    start,
} = useServiceDriveIn(
    {
        get attendance() {
            return props.attendance;
        },
        get date() {
            return props.date;
        },
        get phase() {
            return props.phase;
        },
    },
    {
        started: () => emit('started'),
        refresh: () => emit('refresh'),
        lock: (active) => emit('lock', active),
    },
);

// A picker models strings; the Drive In payload stays constrained to AST/MESS.
const originType = computed({
    get: () => origin.value,
    set: (value: string) => {
        if (value === 'AST' || value === 'MESS') origin.value = value;
    },
});
const originOptions = [
    { value: 'AST', label: 'AST' },
    { value: 'MESS', label: 'MESS' },
];
const messOptions = computed(() =>
    (options.value?.messes ?? []).map((site) => ({
        value: site.id,
        label: site.name,
    })),
);
const userOptions = computed(() =>
    users.value.map((item) => ({
        value: item.id,
        label: item.name,
        description: item.available
            ? !isReturn.value && item.pickup_time
                ? `Jemput ${item.pickup_time}`
                : undefined
            : 'Sedang dilayani',
        preferred: item.is_default,
        searchText: item.nik,
        disabled: !item.available,
    })),
);
const vehicleOptions = computed(() =>
    (options.value?.vehicles ?? []).map((item) => ({
        value: item.id,
        label: `${item.model} · ${item.plate_number}`,
        description: item.available ? item.brand : 'Sedang digunakan',
        disabled: !item.available,
        preferred: item.is_default,
    })),
);
const formError = computed(() => {
    const fields = ['origin_type', 'mess_location_id', 'passenger_id', 'vehicle_id'];
    const otherError = Object.entries(fieldErrors.value).find(([field]) => !fields.includes(field));
    if (otherError) return otherError[1][0];
    return Object.keys(fieldErrors.value).length ? '' : error.value;
});
</script>

<template>
    <UiMobileState v-if="status === 'loading'" state="loading" />
    <UiMobileState
        v-else-if="status === 'error'"
        state="error"
        title="Pilihan belum dapat dimuat"
        :description="error"
        @retry="load"
    />
    <UiMobileState
        v-else-if="!options?.passengers.length || !options?.vehicles.length"
        state="empty"
        :title="!options?.passengers.length ? 'User belum tersedia' : 'Kendaraan belum tersedia'"
        description="Hubungi GA atau muat ulang pilihan."
    >
        <UiMobileButton variant="secondary" @click="load">Perbarui pilihan</UiMobileButton>
    </UiMobileState>
    <form v-else class="ui-mobile-form" :aria-busy="saving" @submit.prevent="start">
        <UiMobilePicker
            v-model="originType"
            :label="isReturn ? 'Kelompok User' : 'Asal kendaraan'"
            :options="originOptions"
            :searchable="false"
            :disabled="locked"
            :error="fieldErrors.origin_type?.[0]"
        />
        <UiMobilePicker
            v-if="origin === 'MESS'"
            v-model="mess"
            label="MESS"
            :options="messOptions"
            :disabled="locked || !messOptions.length"
            :error="fieldErrors.mess_location_id?.[0]"
            :placeholder="messOptions.length ? 'Pilih MESS' : 'MESS belum tersedia'"
        />
        <UiMobilePicker
            v-model="passenger"
            label="User"
            :options="userOptions"
            :disabled="locked || !userOptions.length"
            :error="fieldErrors.passenger_id?.[0]"
            :placeholder="
                origin === 'MESS' && !mess
                    ? 'Pilih MESS dahulu'
                    : userOptions.length
                      ? 'Pilih User'
                      : 'User belum tersedia'
            "
        />
        <UiMobilePicker
            v-model="vehicle"
            label="Kendaraan"
            :options="vehicleOptions"
            :disabled="locked"
            :error="fieldErrors.vehicle_id?.[0]"
            placeholder="Pilih kendaraan"
            search-placeholder="Cari model atau pelat"
        />
        <dl v-if="!isReturn && (person?.pickup_time || planned)" class="ui-mobile-departure-times">
            <div v-if="origin === 'AST' && planned">
                <dt>Berangkat dari AST</dt>
                <dd>{{ portalTime(planned) }}</dd>
            </div>
            <div v-if="person?.pickup_time">
                <dt>{{ origin === 'MESS' ? 'Jemput di MESS' : 'Jemput User' }}</dt>
                <dd>{{ person.pickup_time }}</dd>
            </div>
        </dl>
        <p v-if="formError" class="ui-mobile-field-message" role="alert">{{ formError }}</p>
        <UiMobileButton type="submit" :loading="saving" :disabled="!canStart">
            {{
                saving
                    ? 'Memproses Drive In…'
                    : pending
                      ? 'Kirim ulang Drive In'
                      : isReturn
                        ? 'Drive In Pulang'
                        : 'Drive In'
            }}
            <component
                v-if="!saving"
                :is="isReturn ? ArrowDownLeft : ArrowUpRight"
                :size="18"
                aria-hidden="true"
            />
        </UiMobileButton>
        <UiMobileButton v-if="!pending" variant="quiet" :disabled="locked" @click="load">
            <RotateCw :size="17" aria-hidden="true" />Perbarui pilihan
        </UiMobileButton>
    </form>
</template>
