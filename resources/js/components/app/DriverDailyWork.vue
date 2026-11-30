<script setup lang="ts">
import { computed, reactive } from 'vue';
import DesignSystemButton from './DesignSystemButton.vue';
import ServiceDriveInForm from './ServiceDriveInForm.vue';
import MobileServiceSummary from './MobileServiceSummary.vue';
import DriverServiceNotes from './DriverServiceNotes.vue';
import { driverWorkStep } from '@/lib/mobile-portal';
import type { PortalOverview, DriverServiceNote } from '@/types/mobile-portal';
const props = defineProps<{ overview: PortalOverview; preparingReturn: boolean }>();
const emit = defineEmits<{
    refresh: [];
    lock: [active: boolean];
    started: [];
    prepare: [];
    cancel: [];
    note: [serviceId: string, note: DriverServiceNote];
}>();
const locks = reactive(new Set<string>());
function lock(key: string, active: boolean): void {
    if (active) locks.add(key);
    else locks.delete(key);
    emit('lock', locks.size > 0);
}
const step = computed(() =>
    driverWorkStep(props.overview.attendance, props.overview.services, props.preparingReturn),
);
const departure = computed(() =>
    props.overview.services.find((service) => service.phase === 'departure'),
);
const returning = computed(() =>
    props.overview.services.find((service) => service.phase === 'return'),
);
const current = computed(() =>
    step.value === 'return-active'
        ? returning.value
        : step.value === 'departure-active'
          ? departure.value
          : undefined,
);
const prior = computed(() =>
    departure.value && ['return-ready', 'return-form', 'return-active'].includes(step.value)
        ? departure.value
        : undefined,
);
</script>
<template>
    <div v-if="step !== 'unavailable'" class="portal-stack">
        <details
            v-if="step === 'completed' && overview.services.length"
            class="driver-api-disclosure"
        >
            <summary>Detail pengantaran</summary>
            <div class="portal-stack">
                <div v-for="service in overview.services" :key="service.id" class="portal-stack">
                    <MobileServiceSummary
                        :service="service"
                        :today="overview.service_date"
                        role="driver"
                    />
                    <DriverServiceNotes
                        v-if="overview.attendance"
                        :session-id="overview.attendance.id"
                        :phase="service.phase"
                        :notes="service.notes ?? []"
                        :available="service.can_add_note === true"
                        @saved="emit('note', service.id, $event)"
                        @refresh="emit('refresh')"
                        @lock="lock('notes-' + service.id, $event)"
                    />
                </div>
            </div>
        </details>
        <details v-if="prior" class="driver-api-disclosure">
            <summary>Berangkat selesai · {{ prior.user_name }}</summary>
            <div class="portal-stack">
                <MobileServiceSummary
                    :service="prior"
                    :today="overview.service_date"
                    role="driver"
                />
                <DriverServiceNotes
                    v-if="overview.attendance"
                    :key="prior.id"
                    :session-id="overview.attendance.id"
                    phase="departure"
                    :notes="prior.notes ?? []"
                    :available="prior.can_add_note === true"
                    @saved="emit('note', prior.id, $event)"
                    @lock="lock('notes-' + prior.id, $event)"
                    @refresh="emit('refresh')"
                />
            </div>
        </details>
        <DesignSystemButton
            v-if="step === 'return-ready'"
            class="ds-full-width"
            @click="emit('prepare')"
            >Siapkan Pulang</DesignSystemButton
        >
        <ServiceDriveInForm
            v-if="step === 'departure-form' || step === 'return-form'"
            :key="step"
            @lock="lock('form', $event)"
            :phase="step === 'return-form' ? 'return' : 'departure'"
            :attendance="overview.attendance"
            :date="overview.service_date"
            :cancelable="step === 'return-form'"
            @started="emit('started')"
            @refresh="emit('refresh')"
            @cancel="emit('cancel')"
        />
        <MobileServiceSummary
            v-if="current"
            :service="current"
            :today="overview.service_date"
            role="driver"
            compact
        />
        <DriverServiceNotes
            v-if="current && overview.attendance"
            :key="current.id"
            :session-id="overview.attendance.id"
            :phase="current.phase"
            :notes="current.notes ?? []"
            :available="current.can_add_note === true"
            @saved="emit('note', current.id, $event)"
            @lock="lock('notes-' + current.id, $event)"
            @refresh="emit('refresh')"
        />
    </div>
</template>
