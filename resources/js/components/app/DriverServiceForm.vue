<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import DesignSystemButton from './DesignSystemButton.vue';
import {
    prototypeAccounts,
    prototypeDriverDefaults,
    prototypeStandards,
    prototypeVehicles,
} from '@/mocks/prototype';
import { demoTimestamp, plannedDepartureAt } from '@/lib/prototype';
import { formatPrototypeTime } from '@/lib/prototype-format';
import { usePrototypeStore } from '@/stores/prototype';
import type { Origin, WorkSession } from '@/types/prototype';

const props = defineProps<{ session?: WorkSession }>();
const emit = defineEmits<{ saved: [] }>();
const store = usePrototypeStore();
const defaults = prototypeDriverDefaults[store.account!.id]!;
const userId = ref(props.session?.returnSelections.at(-1)?.userId ?? defaults.userId);
const vehicleId = ref(defaults.vehicleId);
const origin = ref<Origin>('AST');
const error = ref('');
const standard = computed(() => prototypeStandards.find((item) => item.userId === userId.value)!);
const departure = computed(() =>
    plannedDepartureAt(origin.value, {
        ...standard.value,
        pickupAt: demoTimestamp(`${store.today}T${standard.value.pickupTime}`),
    }),
);
watch(
    () => props.session?.returnSelections.length,
    () => {
        userId.value = props.session?.returnSelections.at(-1)?.userId ?? defaults.userId;
    },
);
async function save(): Promise<void> {
    if (store.busy) return;
    error.value = '';
    try {
        if (props.session) await store.selectReturn(props.session.id, userId.value);
        else
            await store.create({
                userId: userId.value,
                vehicleId: vehicleId.value,
                origin: origin.value,
            });
        emit('saved');
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : 'Belum tersimpan. Coba lagi.';
    }
}
</script>

<template>
    <form class="portal-stack" :aria-busy="store.busy" @submit.prevent="save">
        <template v-if="!session">
            <div class="ds-field">
                <label for="driver-origin" class="ds-label">Asal operasional</label>
                <select
                    id="driver-origin"
                    v-model="origin"
                    class="portal-select"
                    :disabled="store.busy"
                >
                    <option>AST</option>
                    <option>MESS</option>
                </select>
            </div>
            <div class="ds-field">
                <label for="driver-vehicle" class="ds-label">Kendaraan</label>
                <select
                    id="driver-vehicle"
                    v-model="vehicleId"
                    class="portal-select"
                    :disabled="store.busy"
                >
                    <option
                        v-for="vehicle in prototypeVehicles"
                        :key="vehicle.id"
                        :value="vehicle.id"
                    >
                        {{ vehicle.plate }} · {{ vehicle.name }}
                    </option>
                </select>
            </div>
        </template>
        <div class="ds-field">
            <label for="driver-user" class="ds-label"
                >User {{ session ? 'pulang' : 'berangkat' }}</label
            >
            <select id="driver-user" v-model="userId" class="portal-select" :disabled="store.busy">
                <option
                    v-for="person in prototypeAccounts.filter((a) => a.role === 'user')"
                    :key="person.id"
                    :value="person.id"
                >
                    {{ person.name }}
                </option>
            </select>
        </div>
        <dl class="portal-recognized driver-plan">
            <template v-if="!session">
                <div>
                    <dt>Jadwal jemput</dt>
                    <dd>{{ standard.pickupTime }} WIB</dd>
                </div>
                <div>
                    <dt>Berangkat dari {{ origin }}</dt>
                    <dd>{{ formatPrototypeTime(departure, store.today) }} WIB</dd>
                </div>
            </template>
            <div v-else-if="session.origin === 'AST'">
                <dt>Standar kembali AST</dt>
                <dd>{{ standard.returnMinutes }} menit</dd>
            </div>
        </dl>
        <p v-if="error" role="alert" class="ds-form-error">{{ error }}</p>
        <DesignSystemButton
            type="submit"
            :busy="store.busy"
            :disabled="!!session && session.returnSelections.at(-1)?.userId === userId"
            >Simpan layanan {{ session ? 'pulang' : 'berangkat' }}</DesignSystemButton
        >
    </form>
</template>
