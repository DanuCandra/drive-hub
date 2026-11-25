<script setup lang="ts">
import { ArrowRight, CarFront } from '@lucide/vue';
import DesignSystemButton from './DesignSystemButton.vue';
import DesignSystemBadge from './DesignSystemBadge.vue';
import { formatAttendanceTime } from '@/lib/driver-attendance';
import { userConfirmationStatus } from '@/lib/user-attendance';
import type { AttendanceService } from '@/types/attendance';
defineProps<{ service: AttendanceService; saving: boolean; busyId: string; detail?: boolean }>();
defineEmits<{ confirm: [service: AttendanceService] }>();
</script>
<template>
    <section
        class="driver-work-panel portal-stack"
        :aria-label="service.phase === 'departure' ? 'Layanan Berangkat' : 'Layanan Pulang'"
    >
        <div class="portal-section-heading">
            <h2 class="driver-api-section-title">
                {{ service.phase === 'departure' ? 'Berangkat' : 'Pulang' }}
            </h2>
            <DesignSystemBadge :tone="service.confirmation ? 'success' : 'pending'">{{
                userConfirmationStatus(service)
            }}</DesignSystemBadge>
        </div>
        <div class="ds-person-row">
            <CarFront class="ds-person-icon" aria-hidden="true" /><strong class="ds-user-name">{{
                service.vehicle.plate_number
            }}</strong>
        </div>
        <p class="ds-section-note">{{ service.driver.name }}</p>
        <dl class="portal-recognized">
            <div v-if="service.phase === 'departure'">
                <dt>Jemput</dt>
                <dd>
                    {{ formatAttendanceTime(service.standard.pickup_at, service.service_date) }}
                </dd>
            </div>
            <div v-if="detail || service.phase === 'return'">
                <dt>{{ service.phase === 'departure' ? 'Asal kendaraan' : 'Tujuan kendaraan' }}</dt>
                <dd>{{ service.origin_type ?? service.destination_type }}</dd>
            </div>
            <div v-if="service.confirmation">
                <dt>{{ service.phase === 'departure' ? 'Anda naik' : 'Anda turun' }}</dt>
                <dd>
                    {{
                        formatAttendanceTime(
                            service.confirmation.confirmed_at,
                            service.service_date,
                        )
                    }}
                </dd>
            </div>
        </dl>
        <DesignSystemButton
            v-if="!service.confirmation"
            class="ds-full-width"
            :busy="saving && busyId === service.id"
            :disabled="saving || !service.can_confirm"
            @click="$emit('confirm', service)"
            >{{ service.phase === 'departure' ? 'Sudah naik' : 'Sudah turun' }}</DesignSystemButton
        >
        <RouterLink v-if="!detail" class="driver-api-text-link" :to="'/user/history/' + service.id"
            >Detail layanan<ArrowRight class="ds-icon" aria-hidden="true"
        /></RouterLink>
    </section>
</template>
