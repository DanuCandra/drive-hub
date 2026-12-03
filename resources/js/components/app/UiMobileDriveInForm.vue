<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ArrowDownLeft, ArrowUpRight } from '@lucide/vue';
import UiMobileButton from './UiMobileButton.vue';
import UiMobilePicker from './UiMobilePicker.vue';
import { uiMobileVehicle } from '@/mocks/ui-mobile';
import {
    uiMobileDefaultOriginId,
    uiMobileDepartureOrigins as origins,
    uiMobileDepartureStart,
    uiMobileDepartureUsers as users,
    uiMobileDepartureVehicles as vehicles,
    type UiMobileServiceSelection,
} from '@/mocks/ui-mobile-departure';

const props = defineProps<{ phase: 'departure' | 'return'; currentVehicleId?: string }>();
const emit = defineEmits<{ start: [selection: UiMobileServiceSelection] }>();

const originId = ref<string>(uiMobileDefaultOriginId);
const userId = ref(
    users.find((user) => user.originId === originId.value && user.preferred)?.id ?? '',
);
const currentVehicle = vehicles.find(
    (vehicle) => vehicle.id === props.currentVehicleId && vehicle.available,
);
const defaultVehicle = vehicles.find(
    (vehicle) => vehicle.id === uiMobileVehicle.id && vehicle.available,
);
const vehicleId = ref(currentVehicle?.id ?? defaultVehicle?.id ?? '');

const origin = computed(() => origins.find((item) => item.id === originId.value));
const originOptions = origins.map((item) => ({ value: item.id, label: item.label }));
const eligibleUsers = computed(() => users.filter((user) => user.originId === originId.value));
const userOptions = computed(() =>
    eligibleUsers.value.map((user) => ({
        value: user.id,
        label: user.name,
        description: props.phase === 'departure' ? `Jemput ${user.pickup}` : undefined,
        preferred: user.preferred,
    })),
);
const vehicleOptions = vehicles.map((vehicle) => ({
    value: vehicle.id,
    label: `${vehicle.model} · ${vehicle.plateNumber}`,
    description: vehicle.available ? vehicle.brand : 'Sedang digunakan',
    preferred: vehicle.id === uiMobileVehicle.id,
    disabled: !vehicle.available,
}));
const selectedUser = computed(() => eligibleUsers.value.find((user) => user.id === userId.value));
const selectedVehicle = computed(() =>
    vehicles.find((vehicle) => vehicle.id === vehicleId.value && vehicle.available),
);
watch(originId, () => {
    userId.value = eligibleUsers.value.find((user) => user.preferred)?.id ?? '';
});

function submit(): void {
    if (!origin.value || !selectedUser.value || !selectedVehicle.value) return;
    emit('start', {
        originId: origin.value.id,
        userId: selectedUser.value.id,
        vehicleId: selectedVehicle.value.id,
    });
}
</script>

<template>
    <form class="ui-mobile-form" @submit.prevent="submit">
        <UiMobilePicker
            v-model="originId"
            :label="phase === 'return' ? 'Kelompok User' : 'Asal kendaraan'"
            :options="originOptions"
            :searchable="false"
        />
        <UiMobilePicker
            v-model="userId"
            label="User"
            placeholder="Pilih User"
            :options="userOptions"
        />
        <UiMobilePicker
            v-model="vehicleId"
            label="Kendaraan"
            placeholder="Pilih kendaraan"
            :options="vehicleOptions"
            search-placeholder="Cari model atau plat"
        />

        <dl
            v-if="phase === 'departure' && selectedUser && origin"
            class="ui-mobile-departure-times"
        >
            <div v-if="origin.type === 'ast'">
                <dt>Berangkat dari AST</dt>
                <dd>
                    {{ uiMobileDepartureStart(selectedUser.pickup, selectedUser.driveMinutes) }}
                </dd>
            </div>
            <div>
                <dt>{{ origin.type === 'mess' ? 'Jemput di MESS' : 'Jemput User' }}</dt>
                <dd>{{ selectedUser.pickup }}</dd>
            </div>
        </dl>

        <UiMobileButton type="submit" :disabled="!origin || !selectedUser || !selectedVehicle">
            <template v-if="phase === 'return'"
                >Drive In Pulang<ArrowDownLeft :size="18" aria-hidden="true"
            /></template>
            <template v-else>Drive In<ArrowUpRight :size="18" aria-hidden="true" /></template>
        </UiMobileButton>
    </form>
</template>
