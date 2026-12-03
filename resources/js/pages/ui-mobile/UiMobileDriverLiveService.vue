<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import {
    ArrowDownLeft,
    ArrowRight,
    ArrowUpRight,
    ChevronDown,
    Clock3,
    LockKeyhole,
    RotateCw,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import UiMobileButton from '@/components/app/UiMobileButton.vue';
import UiMobileLink from '@/components/app/UiMobileLink.vue';
import UiMobileLiveDriveInForm from '@/components/app/UiMobileLiveDriveInForm.vue';
import UiMobileDriverServiceProgress from '@/components/app/UiMobileDriverServiceProgress.vue';
import UiMobileState from '@/components/app/UiMobileState.vue';
import UiMobileStatus from '@/components/app/UiMobileStatus.vue';
import { useLivePortalRefresh } from '@/composables/useLivePortalRefresh';
import { useMobilePortalStore } from '@/stores/mobile-portal';
import { canStartDriveIn } from '@/lib/departure';

const portal = useMobilePortalStore();
const heading = ref<HTMLHeadingElement | null>(null);
const returnHeading = ref<HTMLHeadingElement | null>(null);
const showDeparture = ref(false);
const preparingReturn = ref(false);
const returnFormLocked = ref(false);
const attendance = computed(() => portal.data?.attendance ?? null);
const departure = computed(() =>
    portal.data?.services.find((service) => service.phase === 'departure'),
);
const returning = computed(() =>
    portal.data?.services.find((service) => service.phase === 'return'),
);
const completion = computed(
    () => departure.value?.boarded_at || departure.value?.boarding_exception_approved_at,
);
const pending = computed(
    () => !!departure.value && !completion.value && attendance.value?.status === 'open',
);
const returnReady = computed(() => !returning.value && canStartDriveIn(attendance.value, 'return'));
const returnWaiting = computed(
    () =>
        !!returning.value && !returning.value.dropped_off_at && attendance.value?.status === 'open',
);
const { refreshLock } = useLivePortalRefresh(() => attendance.value?.status === 'open');
watch(
    () => attendance.value?.id,
    () => {
        preparingReturn.value = false;
        showDeparture.value = false;
    },
);

async function started(phase: 'departure' | 'return'): Promise<void> {
    toast.success(
        phase === 'return' ? 'Drive In Pulang tercatat.' : 'Drive In Berangkat tercatat.',
        { id: 'driver-drive-in-' + phase },
    );
    preparingReturn.value = false;
    await portal.load();
    await nextTick();
    (phase === 'return' ? returnHeading.value : heading.value)?.focus({ preventScroll: true });
}
function lockReturnForm(active: boolean): void {
    returnFormLocked.value = active;
    refreshLock('return-drive-in', active);
}
</script>

<template>
    <div class="ui-mobile-standard ui-mobile-driver-service">
        <h1 class="ui-mobile-sr-only">Layanan</h1>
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
            v-else-if="!portal.data?.profile.driver"
            state="empty"
            title="Profil Driver belum diatur"
            description="Hubungi GA untuk melengkapi profil."
        />
        <template v-else>
            <section class="ui-mobile-departure-section" aria-labelledby="live-departure-title">
                <div class="ui-mobile-departure-heading">
                    <span class="ui-mobile-phase-icon"
                        ><ArrowUpRight :size="20" aria-hidden="true"
                    /></span>
                    <h2 id="live-departure-title" ref="heading" tabindex="-1">Berangkat</h2>
                    <UiMobileStatus
                        v-if="departure"
                        :tone="completion ? 'success' : pending ? 'warning' : 'neutral'"
                    >
                        {{
                            departure.boarding_exception_approved_at
                                ? 'Disahkan GA/IT'
                                : completion
                                  ? 'User sudah naik'
                                  : pending
                                    ? 'Menunggu User naik'
                                    : 'Konfirmasi belum ada'
                        }}
                    </UiMobileStatus>
                </div>
                <template v-if="departure && attendance">
                    <UiMobileButton
                        v-if="completion"
                        variant="quiet"
                        class="ui-mobile-progress-toggle"
                        :aria-expanded="showDeparture"
                        aria-controls="live-departure-details"
                        @click="showDeparture = !showDeparture"
                    >
                        <span>Detail Berangkat</span><ChevronDown :size="18" aria-hidden="true" />
                    </UiMobileButton>
                    <UiMobileDriverServiceProgress
                        v-show="!completion || showDeparture"
                        id="live-departure-details"
                        :key="departure.id"
                        :service="departure"
                        :session-id="attendance.id"
                        @saved="portal.recordNote(departure.id, $event)"
                        @refresh="portal.refresh"
                        @lock="refreshLock('departure-note', $event)"
                    >
                        <UiMobileButton v-if="pending" variant="quiet" @click="portal.refresh">
                            <RotateCw :size="17" aria-hidden="true" />Perbarui status
                        </UiMobileButton>
                    </UiMobileDriverServiceProgress>
                </template>
                <UiMobileLiveDriveInForm
                    v-else-if="attendance && canStartDriveIn(attendance, 'departure') && !returning"
                    :key="attendance.id"
                    :attendance="attendance"
                    :date="portal.data.service_date"
                    @started="started('departure')"
                    @refresh="portal.refresh"
                    @lock="refreshLock('drive-in', $event)"
                />
                <div
                    v-else-if="!attendance?.clock_in_at && attendance?.status !== 'completed'"
                    class="ui-mobile-departure-locked"
                >
                    <p>Absen masuk untuk memulai layanan.</p>
                    <UiMobileLink :to="{ name: 'driver-live-home' }" class="ui-mobile-action">
                        <Clock3 :size="18" aria-hidden="true" />Ke Beranda
                    </UiMobileLink>
                </div>
                <UiMobileState v-else state="empty" title="Belum ada layanan Berangkat" />
            </section>
            <section
                v-if="attendance?.status !== 'completed' || returning"
                class="ui-mobile-departure-section ui-mobile-return-heading"
                aria-labelledby="live-return-title"
            >
                <div class="ui-mobile-departure-heading">
                    <span class="ui-mobile-phase-icon ui-mobile-phase-icon--return">
                        <ArrowDownLeft
                            v-if="returnReady || returning"
                            :size="20"
                            aria-hidden="true"
                        />
                        <LockKeyhole v-else :size="18" aria-hidden="true" />
                    </span>
                    <h2 id="live-return-title" ref="returnHeading" tabindex="-1">Pulang</h2>
                    <UiMobileStatus
                        :tone="
                            returning?.dropped_off_at || returnReady
                                ? 'success'
                                : returnWaiting
                                  ? 'warning'
                                  : 'neutral'
                        "
                    >
                        {{
                            returning?.dropped_off_at
                                ? 'User sudah turun'
                                : returnWaiting
                                  ? 'Menunggu User turun'
                                  : returning
                                    ? 'Konfirmasi belum ada'
                                    : returnReady
                                      ? 'Siap'
                                      : 'Terkunci'
                        }}
                    </UiMobileStatus>
                </div>
                <UiMobileDriverServiceProgress
                    v-if="returning && attendance"
                    :key="returning.id"
                    :service="returning"
                    :session-id="attendance.id"
                    @saved="portal.recordNote(returning.id, $event)"
                    @refresh="portal.refresh"
                    @lock="refreshLock('return-note', $event)"
                >
                    <UiMobileButton v-if="returnWaiting" variant="quiet" @click="portal.refresh">
                        <RotateCw :size="17" aria-hidden="true" />Perbarui status
                    </UiMobileButton>
                </UiMobileDriverServiceProgress>
                <template v-else-if="attendance && returnReady">
                    <template v-if="preparingReturn">
                        <UiMobileLiveDriveInForm
                            :key="'return-' + attendance.id"
                            :attendance="attendance"
                            :date="portal.data.service_date"
                            phase="return"
                            @started="started('return')"
                            @refresh="portal.refresh"
                            @lock="lockReturnForm"
                        />
                        <UiMobileButton
                            variant="quiet"
                            :disabled="returnFormLocked"
                            @click="preparingReturn = false"
                            >Batal</UiMobileButton
                        >
                    </template>
                    <UiMobileButton v-else @click="preparingReturn = true">
                        Siapkan Pulang<ArrowDownLeft :size="18" aria-hidden="true" />
                    </UiMobileButton>
                </template>
                <UiMobileLink
                    v-if="attendance?.can_clock_out"
                    :to="{ name: 'driver-live-home' }"
                    class="ui-mobile-action"
                >
                    Ke Beranda untuk Absen Pulang<ArrowRight :size="18" aria-hidden="true" />
                </UiMobileLink>
            </section>
        </template>
    </div>
</template>
