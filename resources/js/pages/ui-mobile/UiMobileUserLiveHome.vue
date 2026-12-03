<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { ArrowDownLeft, ArrowUpRight, CarFront, Check, UserRound } from '@lucide/vue';
import { toast } from 'vue-sonner';
import UiMobileButton from '@/components/app/UiMobileButton.vue';
import UiMobileGreeting from '@/components/app/UiMobileGreeting.vue';
import UiMobileHomeMotion from '@/components/app/UiMobileHomeMotion.vue';
import UiMobileState from '@/components/app/UiMobileState.vue';
import UiMobileStatus from '@/components/app/UiMobileStatus.vue';
import UserServiceConfirmationAction from '@/components/app/UserServiceConfirmationAction.vue';
import { useAuthStore } from '@/stores/auth';
import { useMobilePortalStore } from '@/stores/mobile-portal';
import { useLivePortalRefresh } from '@/composables/useLivePortalRefresh';
import { portalServiceCompletedAt, portalTime, userServiceGroups } from '@/lib/mobile-portal';
import { canConfirmService } from '@/lib/service-confirmation';
import type { PortalService } from '@/types/mobile-portal';

const auth = useAuthStore();
const portal = useMobilePortalStore();
const now = ref(new Date());
let clock: ReturnType<typeof setInterval>;
const groups = computed(() => userServiceGroups(portal.data?.services ?? []));
const services = computed(() => [...groups.value.active, ...groups.value.completed]);
const { refreshLock } = useLivePortalRefresh(
    () =>
        groups.value.active.length > 0 ||
        !groups.value.completed.some((service) => service.phase === 'return'),
);
const dayFormat = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeZone: 'Asia/Jakarta' });
const serviceDay = (value: string) => dayFormat.format(new Date(value + 'T00:00:00+07:00'));
onMounted(() => {
    clock = setInterval(() => {
        now.value = new Date();
    }, 1000);
});
onUnmounted(() => clearInterval(clock));

function statusLabel(service: PortalService): string {
    if (service.phase === 'return')
        return service.dropped_off_at
            ? 'Sudah turun'
            : service.drive_in_at
              ? 'Dalam perjalanan'
              : 'Terjadwal';
    if (service.boarded_at) return 'Sudah naik';
    if (service.boarding_exception_approved_at) return 'Disahkan GA/IT';
    return service.drive_in_at ? 'Driver berangkat' : 'Terjadwal';
}
function serviceTime(service: PortalService): string | null {
    return service.phase === 'return'
        ? service.drive_in_at
        : (service.pickup_at ?? service.drive_in_at);
}
async function confirmed(service: PortalService): Promise<void> {
    const label = service.phase === 'return' ? 'turun' : 'naik';
    toast.success(`Konfirmasi ${label} tercatat.`, { id: 'user-confirmation-' + service.phase });
    await portal.load();
    await nextTick();
    document.getElementById('user-confirmed-' + service.id)?.focus({ preventScroll: true });
}
</script>

<template>
    <section class="ui-mobile-dashboard">
        <UiMobileGreeting :name="auth.account?.name ?? 'User'" :now="now" />
        <UiMobileHomeMotion area="content" class="ui-mobile-dashboard-content ui-mobile-user-day">
            <UiMobileState
                v-if="portal.status === 'idle' || portal.status === 'loading'"
                state="loading"
            />
            <UiMobileState
                v-else-if="portal.status === 'error'"
                state="error"
                title="Layanan belum dapat dimuat"
                :description="portal.error"
                @retry="portal.load"
            />
            <UiMobileState
                v-else-if="!portal.data?.profile.passenger"
                state="empty"
                title="Profil User belum diatur"
                description="Hubungi GA untuk melengkapi profil."
            />
            <template v-else>
                <UiMobileState v-if="!services.length" state="empty" title="Belum ada layanan">
                    <UiMobileButton variant="secondary" @click="portal.load"
                        >Perbarui</UiMobileButton
                    >
                </UiMobileState>
                <section
                    v-for="service in services"
                    :key="service.id"
                    class="ui-mobile-panel ui-mobile-user-pickup"
                    :aria-labelledby="'pickup-' + service.id"
                >
                    <div class="ui-mobile-user-pickup-top">
                        <h2 :id="'pickup-' + service.id">
                            <component
                                :is="service.phase === 'return' ? ArrowDownLeft : ArrowUpRight"
                                :size="17"
                                aria-hidden="true"
                            />
                            {{ service.phase === 'return' ? 'Pengantaran pulang' : 'Penjemputan' }}
                        </h2>
                        <UiMobileStatus
                            :tone="
                                portalServiceCompletedAt(service) &&
                                !service.boarding_exception_approved_at
                                    ? 'success'
                                    : 'neutral'
                            "
                        >
                            {{ statusLabel(service) }}
                        </UiMobileStatus>
                    </div>
                    <p
                        v-if="service.service_date !== portal.data.service_date"
                        class="ui-mobile-user-pickup-place"
                    >
                        {{ serviceDay(service.service_date) }}
                    </p>
                    <template v-if="serviceTime(service)">
                        <time
                            class="ui-mobile-user-pickup-time"
                            :datetime="serviceTime(service) ?? undefined"
                        >
                            {{ portalTime(serviceTime(service)) }}
                        </time>
                        <p class="ui-mobile-user-pickup-place">
                            {{
                                service.phase === 'return'
                                    ? 'Pulang dimulai'
                                    : service.pickup_at
                                      ? 'Jadwal jemput'
                                      : 'Driver berangkat'
                            }}
                            ·
                            {{ service.origin_type }}
                        </p>
                    </template>
                    <dl class="ui-mobile-user-pickup-details">
                        <div>
                            <dt><UserRound :size="17" aria-hidden="true" />Driver</dt>
                            <dd>{{ service.driver_name }}</dd>
                        </div>
                        <div>
                            <dt><CarFront :size="17" aria-hidden="true" />Kendaraan</dt>
                            <dd>{{ service.plate_number }}</dd>
                        </div>
                    </dl>
                    <UserServiceConfirmationAction
                        v-if="canConfirmService(service)"
                        :service="service"
                        apple-ui
                        @recorded="confirmed(service)"
                        @refresh="portal.refresh"
                        @lock="refreshLock(service.id, $event)"
                    />
                    <p
                        v-else-if="
                            service.phase === 'return' ? service.dropped_off_at : service.boarded_at
                        "
                        :id="'user-confirmed-' + service.id"
                        class="ui-mobile-user-confirmation"
                        tabindex="-1"
                    >
                        <Check :size="18" aria-hidden="true" />
                        {{ service.phase === 'return' ? 'Turun pukul' : 'Naik pukul' }}
                        {{
                            portalTime(
                                service.phase === 'return'
                                    ? service.dropped_off_at
                                    : service.boarded_at,
                            )
                        }}
                    </p>
                    <p
                        v-else-if="service.boarding_exception_approved_at"
                        class="ui-mobile-early-copy mt-3"
                    >
                        Konfirmasi naik belum tercatat.
                    </p>
                </section>
            </template>
        </UiMobileHomeMotion>
    </section>
</template>
