<script setup lang="ts">
import { computed, reactive } from 'vue';
import { CarFront, UserRound } from '@lucide/vue';
import MobileServiceSummary from './MobileServiceSummary.vue';
import UserServiceConfirmationAction from './UserServiceConfirmationAction.vue';
import PortalRequestState from './PortalRequestState.vue';
import { portalServiceCompletedAt, portalTime, userServiceGroups } from '@/lib/mobile-portal';
import type { ServiceConfirmationResult } from '@/lib/service-confirmation';
import type { PortalService } from '@/types/mobile-portal';
const props = defineProps<{ services: PortalService[]; today: string }>();
const emit = defineEmits<{
    refresh: [];
    lock: [active: boolean];
    recorded: [result: ServiceConfirmationResult, phase: 'departure' | 'return'];
}>();
const groups = computed(() => userServiceGroups(props.services));
const locks = reactive(new Set<string>());
function lock(id: string, active: boolean): void {
    if (active) locks.add(id);
    else locks.delete(id);
    emit('lock', locks.size > 0);
}
function date(value: string): string {
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeZone: 'Asia/Jakarta' }).format(
        new Date(value + 'T00:00:00+07:00'),
    );
}
</script>
<template>
    <div class="portal-stack">
        <PortalRequestState v-if="!services.length" mode="empty" title="Belum ada penjemputan" />
        <section v-for="service in groups.active" :key="service.id" class="mobile-work-panel">
            <h2 class="mobile-section-title">
                {{ service.phase === 'departure' ? 'Berangkat' : 'Pulang' }}
            </h2>
            <p v-if="service.service_date !== today" class="mobile-support mt-2">
                {{ date(service.service_date) }}
            </p>
            <dl class="auth-details">
                <div>
                    <dt><UserRound class="ds-small-icon" aria-hidden="true" />Driver</dt>
                    <dd>{{ service.driver_name }}</dd>
                </div>
                <div>
                    <dt><CarFront class="ds-small-icon" aria-hidden="true" />Kendaraan</dt>
                    <dd>{{ service.plate_number }}</dd>
                </div>
            </dl>
            <UserServiceConfirmationAction
                :service="service"
                @refresh="emit('refresh')"
                @lock="lock(service.id, $event)"
                @recorded="emit('recorded', $event, service.phase)"
            />
            <details class="driver-api-disclosure mt-4">
                <summary>Detail layanan</summary>
                <MobileServiceSummary
                    :service="service"
                    :today="today"
                    role="user"
                    embedded
                    read-only
                />
            </details>
        </section>
        <details
            v-for="service in groups.completed"
            :key="service.id"
            class="driver-api-disclosure"
        >
            <summary>
                {{
                    service.boarding_exception_approved_at
                        ? 'Berangkat disahkan'
                        : service.phase === 'departure'
                          ? 'Berangkat selesai'
                          : 'Pulang selesai'
                }}
                · {{ portalTime(portalServiceCompletedAt(service))
                }}<span v-if="service.service_date !== today" class="mobile-support block">{{
                    date(service.service_date)
                }}</span>
            </summary>
            <MobileServiceSummary
                :service="service"
                :today="today"
                role="user"
                embedded
                read-only
            />
        </details>
    </div>
</template>
