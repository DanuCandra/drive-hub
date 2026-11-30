<script setup lang="ts">
import { CarFront, UserRound } from '@lucide/vue';
import DesignSystemBadge from './DesignSystemBadge.vue';
import UserServiceConfirmationAction from './UserServiceConfirmationAction.vue';
import { portalServiceStatus, portalTime } from '@/lib/mobile-portal';
import type { PortalService } from '@/types/mobile-portal';
defineProps<{
    service: PortalService;
    role: 'driver' | 'user';
    today: string;
    compact?: boolean;
    embedded?: boolean;
    readOnly?: boolean;
}>();
defineEmits<{ refresh: [] }>();
</script>
<template>
    <section :class="{ 'mobile-work-panel': !embedded }">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="mobile-section-title">
                {{ service.phase === 'departure' ? 'Berangkat' : 'Pulang' }}
            </h2>
            <DesignSystemBadge
                :tone="service.boarded_at || service.dropped_off_at ? 'success' : 'pending'"
                >{{ portalServiceStatus(service) }}</DesignSystemBadge
            >
        </div>
        <p v-if="service.service_date !== today" class="mobile-support mt-3">
            {{
                new Intl.DateTimeFormat('id-ID', {
                    dateStyle: 'long',
                    timeZone: 'Asia/Jakarta',
                }).format(new Date(service.service_date + 'T00:00:00+07:00'))
            }}
        </p>
        <dl class="auth-details">
            <div>
                <dt>
                    <UserRound class="ds-small-icon" aria-hidden="true" />{{
                        role === 'driver' ? 'User' : 'Driver'
                    }}
                </dt>
                <dd>{{ role === 'driver' ? service.user_name : service.driver_name }}</dd>
            </div>
            <div>
                <dt><CarFront class="ds-small-icon" aria-hidden="true" />Kendaraan</dt>
                <dd>{{ service.plate_number }}</dd>
            </div>
            <div v-if="!compact && service.pickup_at">
                <dt>Jadwal jemput</dt>
                <dd>{{ portalTime(service.pickup_at) }}</dd>
            </div>
            <div v-if="!compact && service.drive_in_at">
                <dt>{{ service.phase === 'return' ? 'Kelompok User' : 'Asal kendaraan' }}</dt>
                <dd>{{ service.origin_type }}</dd>
            </div>
            <div v-if="!compact && service.planned_departure_at">
                <dt>Berangkat dari {{ service.origin_type }}</dt>
                <dd>{{ portalTime(service.planned_departure_at) }}</dd>
            </div>
            <div
                v-if="
                    service.drive_in_at &&
                    (!compact || !(service.boarded_at || service.dropped_off_at))
                "
            >
                <dt>Drive In</dt>
                <dd>{{ portalTime(service.drive_in_at) }}</dd>
            </div>
            <div v-if="service.boarded_at">
                <dt>User naik</dt>
                <dd>{{ portalTime(service.boarded_at) }}</dd>
            </div>
            <div v-if="service.dropped_off_at">
                <dt>User turun</dt>
                <dd>{{ portalTime(service.dropped_off_at) }}</dd>
            </div>
        </dl>
        <UserServiceConfirmationAction
            v-if="
                role === 'user' &&
                !readOnly &&
                !(service.phase === 'departure' ? service.boarded_at : service.dropped_off_at)
            "
            :service="service"
            @refresh="$emit('refresh')"
            @recorded="$emit('refresh')"
        />
    </section>
</template>
