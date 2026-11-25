<script setup lang="ts">
import { onMounted } from 'vue';
import PortalRequestState from './PortalRequestState.vue';
import { useDriverAttendanceStore } from '@/stores/driver-attendance';
import '../../../css/driver-attendance.css';
const store = useDriverAttendanceStore();
onMounted(() => store.loadContext(!!store.context));
</script>
<template>
    <PortalRequestState
        v-if="!store.context && ['idle', 'loading'].includes(store.contextStatus)"
        mode="loading"
    />
    <PortalRequestState
        v-else-if="!store.context"
        mode="error"
        :message="store.contextError"
        @retry="store.loadContext()"
    />
    <section v-else class="driver-work-panel">
        <h2 class="driver-api-section-title">Default layanan</h2>
        <dl class="auth-details">
            <div>
                <dt>Kendaraan</dt>
                <dd>
                    {{
                        store.context.vehicles.find(
                            (v) => v.id === store.context!.driver.default_vehicle_id,
                        )?.plate_number ??
                        (store.context.driver.default_vehicle_id
                            ? 'Tidak tersedia'
                            : 'Belum diatur')
                    }}
                </dd>
            </div>
            <div>
                <dt>User</dt>
                <dd>
                    {{
                        store.context.passengers.find(
                            (p) => p.id === store.context!.driver.default_passenger_id,
                        )?.name ??
                        (store.context.driver.default_passenger_id
                            ? 'Tidak tersedia'
                            : 'Belum diatur')
                    }}
                </dd>
            </div>
            <div>
                <dt>Asal kendaraan</dt>
                <dd>{{ store.context.driver.default_origin_type ?? 'Belum diatur' }}</dd>
            </div>
            <div>
                <dt>Tujuan pulang</dt>
                <dd>
                    {{ store.context.driver.default_return_destination_type ?? 'Belum diatur' }}
                </dd>
            </div>
        </dl>
    </section>
</template>
