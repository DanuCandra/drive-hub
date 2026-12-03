<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { ArrowUpRight, ArrowDownLeft, RefreshCw } from '@lucide/vue';
import DesignSystemButton from './DesignSystemButton.vue';
import PortalRequestState from './PortalRequestState.vue';
import PortalSelect from './PortalSelect.vue';
import PortalSearchSelect from './PortalSearchSelect.vue';
import { useServiceDriveIn } from '@/composables/useServiceDriveIn';
import { portalTime } from '@/lib/mobile-portal';
import type { PortalOverview } from '@/types/mobile-portal';
const props = withDefaults(
    defineProps<{
        attendance: PortalOverview['attendance'];
        date: string;
        phase?: 'departure' | 'return';
        cancelable?: boolean;
    }>(),
    { phase: 'departure' },
);
const emit = defineEmits<{ started: []; refresh: []; cancel: []; lock: [active: boolean] }>();
const {
    isReturn,
    options,
    status,
    error,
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
} = useServiceDriveIn(props, {
    started: () => emit('started'),
    refresh: () => emit('refresh'),
    lock: (active) => emit('lock', active),
});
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
