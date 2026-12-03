<script setup lang="ts">
import { computed } from 'vue';
import DriverServiceNotes from './DriverServiceNotes.vue';
import { portalTime } from '@/lib/mobile-portal';
import type { DriverServiceNote, PortalService } from '@/types/mobile-portal';

const props = defineProps<{ service: PortalService; sessionId: string }>();
const emit = defineEmits<{
    saved: [note: DriverServiceNote];
    refresh: [];
    lock: [active: boolean];
}>();
const returning = computed(() => props.service.phase === 'return');
const milestones = computed(() =>
    [
        { label: 'Drive In', time: props.service.drive_in_at },
        returning.value
            ? { label: 'User turun', time: props.service.dropped_off_at }
            : props.service.boarding_exception_approved_at
              ? { label: 'Pengesahan GA/IT', time: props.service.boarding_exception_approved_at }
              : { label: 'User naik', time: props.service.boarded_at },
    ].filter((milestone) => milestone.time),
);
</script>

<template>
    <div class="ui-mobile-panel ui-mobile-departure-progress">
        <div class="ui-mobile-departure-summary">
            <div>
                <h3>{{ service.user_name }}</h3>
                <p>{{ service.plate_number }}</p>
            </div>
            <div v-if="!returning && service.pickup_at">
                <p>Jadwal jemput</p>
                <strong>{{ portalTime(service.pickup_at) }}</strong>
            </div>
        </div>
        <dl v-if="milestones.length" class="ui-mobile-work-times">
            <div v-for="milestone in milestones" :key="milestone.label">
                <dt>{{ milestone.label }}</dt>
                <dd>
                    <strong>{{ portalTime(milestone.time) }}</strong>
                </dd>
            </div>
        </dl>
        <DriverServiceNotes
            apple-ui
            :session-id="sessionId"
            :phase="service.phase"
            :notes="service.notes ?? []"
            :available="service.can_add_note === true"
            @saved="emit('saved', $event)"
            @refresh="emit('refresh')"
            @lock="emit('lock', $event)"
        />
        <slot />
    </div>
</template>
