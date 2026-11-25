<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { CarFront, ArrowRight } from '@lucide/vue';
import DesignSystemButton from './DesignSystemButton.vue';
import DesignSystemBadge from './DesignSystemBadge.vue';
import { prototypeAccounts, prototypeVehicles } from '@/mocks/prototype';
import { userEventType, userServiceStatus, type UserService } from '@/lib/user-portal';
import { formatPrototypeTime } from '@/lib/prototype-format';

const props = defineProps<{
    service: UserService;
    busy: boolean;
    detail?: boolean;
    showDate?: boolean;
    simulationAt?: string;
}>();
const emit = defineEmits<{ confirm: [at: string] }>();
const vehicle = computed(() =>
    prototypeVehicles.find((v) => v.id === props.service.session.vehicleId),
);
const driver = computed(() =>
    prototypeAccounts.find((a) => a.id === props.service.session.driverId),
);
const event = computed(() =>
    props.service.session.confirmations.find((e) => e.type === userEventType(props.service.phase)),
);
const waiting = computed(
    () =>
        props.service.phase === 'return' &&
        !props.service.session.confirmations.some((e) => e.type === 'BOARDED'),
);
</script>
<template>
    <section
        class="driver-work-panel portal-stack user-service-panel"
        :aria-label="
            service.phase === 'departure' ? 'Layanan berangkat Anda' : 'Layanan pulang Anda'
        "
    >
        <div class="portal-section-heading">
            <component :is="detail ? 'h2' : 'h3'">{{
                service.phase === 'departure' ? 'Berangkat' : 'Pulang'
            }}</component>
            <span v-if="detail || showDate" class="portal-origin">{{
                service.session.serviceDate
            }}</span>
        </div>
        <div class="ds-person-row">
            <CarFront class="ds-person-icon" aria-hidden="true" /><strong class="ds-user-name">{{
                vehicle?.plate
            }}</strong>
        </div>
        <p class="ds-section-note">{{ vehicle?.name }} · {{ driver?.name }}</p>
        <dl class="portal-recognized">
            <template v-if="service.phase === 'departure'">
                <div>
                    <dt>Jadwal jemput</dt>
                    <dd>
                        {{
                            formatPrototypeTime(
                                service.session.standard.pickupAt,
                                service.session.serviceDate,
                            )
                        }}
                        WIB
                    </dd>
                </div>
                <div v-if="detail">
                    <dt>Asal kendaraan</dt>
                    <dd>{{ service.session.origin }}</dd>
                </div>
            </template>
            <div v-else>
                <dt>Tujuan kendaraan</dt>
                <dd>
                    {{
                        service.session.returnSelections.at(-1)?.destination ??
                        service.session.origin
                    }}
                </dd>
            </div>
            <div v-if="event">
                <dt>{{ service.phase === 'departure' ? 'Anda naik' : 'Anda turun' }}</dt>
                <dd>
                    {{ formatPrototypeTime(event.confirmedAt, service.session.serviceDate) }} WIB
                </dd>
            </div>
        </dl>
        <DesignSystemBadge
            v-if="event || waiting || detail"
            role="status"
            :tone="event ? 'success' : 'pending'"
            >{{ userServiceStatus(service) }}</DesignSystemBadge
        >
        <template v-if="!event">
            <DesignSystemButton
                :busy="busy"
                :disabled="waiting"
                @click="emit('confirm', simulationAt ?? new Date().toISOString())"
                >{{
                    service.phase === 'departure' ? 'Sudah naik' : 'Sudah turun'
                }}</DesignSystemButton
            >
        </template>
        <RouterLink
            v-if="!detail"
            class="portal-inline-link"
            :to="{
                name: 'user-history-detail',
                params: { sessionId: service.session.id },
                query: { phase: service.phase },
            }"
            >Detail layanan<ArrowRight class="ds-icon" aria-hidden="true"
        /></RouterLink>
    </section>
</template>
