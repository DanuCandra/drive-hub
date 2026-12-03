<script setup lang="ts">
import { computed } from 'vue';
import { Clock3, LocateFixed, MapPin } from '@lucide/vue';
import UiMobileButton from './UiMobileButton.vue';
import UiMobileField from './UiMobileField.vue';
import UiMobileSheet from './UiMobileSheet.vue';
import UiMobileState from './UiMobileState.vue';
import UiMobileStatus from './UiMobileStatus.vue';
import { useDriverClockIn } from '@/composables/useDriverClockIn';
import { portalTime } from '@/lib/mobile-portal';

const emit = defineEmits<{ recorded: [early: boolean]; refresh: [] }>();
const {
    status,
    result,
    errorTitle,
    error,
    saving,
    saveError,
    earlyOpen,
    driverNote,
    pendingEarly,
    pending,
    busy,
    canRequestEarly,
    canClockIn,
    canSubmitEarly,
    labels,
    check,
    clockIn,
} = useDriverClockIn({
    recorded: (_location, early) => {
        earlyOpen.value = false;
        emit('recorded', early);
    },
    refresh: () => emit('refresh'),
});
const checking = computed(() => status.value === 'gps' || status.value === 'checking');
const location = computed(() => (result.value?.status === 'inside' ? result.value.location : null));
const opensAt = computed(() =>
    location.value && result.value?.clock_in_opens_at
        ? portalTime(result.value.clock_in_opens_at)
        : null,
);
const locationMessage = computed(() => {
    if (status.value === 'error') return { title: errorTitle.value, description: error.value };
    if (result.value?.status === 'outside')
        return { title: labels.outside, description: 'Dekati titik absensi AST atau MESS.' };
    if (result.value?.status === 'uncertain')
        return {
            title: 'Lokasi belum akurat',
            description: 'Cek ulang di tempat yang lebih terbuka.',
        };
    return status.value === 'expired'
        ? { title: 'Cek ulang lokasi', description: 'Posisi perlu diperbarui.' }
        : { title: 'Lokasi absensi', description: 'Periksa lokasi sebelum absen.' };
});
</script>

<template>
    <section aria-labelledby="driver-clock-in-title">
        <div class="ui-mobile-panel ui-mobile-work-panel" :aria-busy="busy">
            <div class="ui-mobile-work-heading">
                <h2 id="driver-clock-in-title">Absensi</h2>
                <UiMobileStatus tone="neutral">Belum absen</UiMobileStatus>
            </div>
            <div class="mt-4">
                <UiMobileState v-if="checking" state="loading" />
                <UiMobileState
                    v-else-if="result?.status === 'unconfigured'"
                    state="empty"
                    title="Lokasi belum diatur"
                    description="Hubungi GA untuk mengatur titik absensi."
                />
                <div v-else class="ui-mobile-location-result" role="status" aria-live="polite">
                    <span
                        class="ui-mobile-location-icon"
                        :class="{
                            'ui-mobile-location-icon--success': location,
                            'ui-mobile-location-icon--warning': !location && status !== 'idle',
                        }"
                        aria-hidden="true"
                        ><MapPin :size="21"
                    /></span>
                    <div>
                        <h3>{{ location?.name ?? locationMessage.title }}</h3>
                        <p v-if="opensAt" id="driver-clock-in-opens">
                            Dibuka pukul {{ opensAt }} WIB
                        </p>
                        <p v-else>{{ locationMessage.description }}</p>
                    </div>
                </div>
            </div>
            <p v-if="saveError && !earlyOpen" class="ui-mobile-early-copy mt-3" role="alert">
                {{ saveError }}
            </p>
        </div>

        <UiMobileButton
            class="ui-mobile-work-action"
            :disabled="!canClockIn"
            :loading="saving && !pendingEarly"
            :aria-describedby="opensAt ? 'driver-clock-in-opens' : undefined"
            @click="clockIn()"
        >
            <Clock3 v-if="!saving" :size="19" aria-hidden="true" />
            {{ pending && !pendingEarly ? 'Kirim ulang absensi' : 'Absen Masuk' }}
        </UiMobileButton>
        <UiMobileButton
            v-if="canRequestEarly || (pending && pendingEarly)"
            variant="secondary"
            class="ui-mobile-work-action"
            aria-haspopup="dialog"
            :aria-expanded="earlyOpen"
            :disabled="busy"
            @click="earlyOpen = true"
        >
            {{ pending ? 'Kirim ulang pengajuan' : 'Ajukan Absen Lebih Awal' }}
        </UiMobileButton>
        <UiMobileButton
            v-if="!pending"
            variant="quiet"
            class="mt-2"
            :disabled="busy"
            :loading="checking"
            @click="check"
        >
            <LocateFixed v-if="!checking" :size="18" aria-hidden="true" />
            {{
                checking
                    ? 'Memeriksa lokasi…'
                    : status === 'idle'
                      ? 'Cek lokasi'
                      : 'Cek ulang lokasi'
            }}
        </UiMobileButton>
    </section>

    <UiMobileSheet
        v-model:open="earlyOpen"
        title="Absen Lebih Awal"
        description="Ajukan waktu masuk lebih awal untuk diverifikasi GA."
    >
        <form class="ui-mobile-early-form" @submit.prevent="clockIn(true)">
            <UiMobileField
                v-model="driverNote"
                label="Catatan (opsional)"
                hint="Waktu masuk mengikuti jam standar sampai pengajuan disetujui."
                multiline
                maxlength="1000"
                :disabled="saving || !!pending"
            />
            <p v-if="saveError" class="ui-mobile-early-copy" role="alert">{{ saveError }}</p>
            <UiMobileButton
                v-if="canSubmitEarly || saving"
                type="submit"
                :loading="saving"
                :disabled="!canSubmitEarly"
            >
                {{ pending ? 'Kirim ulang pengajuan' : 'Kirim pengajuan' }}
            </UiMobileButton>
            <UiMobileButton v-else variant="secondary" :loading="checking" @click="check">
                Cek ulang lokasi
            </UiMobileButton>
        </form>
    </UiMobileSheet>
</template>
