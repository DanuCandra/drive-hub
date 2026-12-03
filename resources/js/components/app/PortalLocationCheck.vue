<script setup lang="ts">
import { MapPin, LocateFixed } from '@lucide/vue';
import DesignSystemButton from './DesignSystemButton.vue';
import DesignSystemBadge from './DesignSystemBadge.vue';
import { useDriverClockIn } from '@/composables/useDriverClockIn';

const emit = defineEmits<{ recorded: [locationName: string]; refresh: [] }>();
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
    opensAt,
    labels,
    check,
    clockIn,
} = useDriverClockIn({
    recorded: (location) => emit('recorded', location),
    refresh: () => emit('refresh'),
});
</script>
<template>
    <section class="mobile-work-panel portal-stack" aria-labelledby="gps-title" :aria-busy="busy">
        <h2 id="gps-title" class="mobile-section-title flex items-center gap-2">Absen Masuk</h2>
        <div v-if="busy && !saving" role="status" class="portal-stack">
            <p class="mobile-support">Menentukan lokasi…</p>
            <div class="ds-skeleton h-5 rounded" aria-hidden="true" />
            <div class="ds-skeleton h-5 w-2/3 rounded" aria-hidden="true" />
        </div>
        <div v-else-if="status === 'error'" class="portal-stack" role="alert">
            <h3 class="mobile-field-heading">{{ errorTitle }}</h3>
            <p class="mobile-support">{{ error }}</p>
        </div>
        <div v-else-if="status === 'ready' && result" class="portal-stack" role="status">
            <DesignSystemBadge
                v-if="result.status !== 'inside'"
                :tone="result.status === 'outside' ? 'error' : 'review'"
                >{{ labels[result.status] }}</DesignSystemBadge
            >
            <template v-if="result.location">
                <p class="mobile-location-name">
                    <MapPin class="ds-icon shrink-0" aria-hidden="true" />
                    <span
                        >{{ result.status === 'inside' ? '' : 'Terdekat: '
                        }}{{ result.location.name }}</span
                    >
                </p>
                <p v-if="opensAt" id="clock-in-opening" class="mobile-support">
                    Absen Masuk dibuka pukul {{ opensAt }} WIB.
                </p>
                <p v-if="result.status === 'outside'" class="mobile-support">
                    Pindah ke lokasi absensi yang ditentukan.
                </p>
                <p v-if="result.status === 'uncertain'" class="mobile-support">
                    Cek ulang lokasi di tempat yang lebih terbuka.
                </p>
            </template>
            <p v-else class="mobile-support">Hubungi GA untuk mengatur titik absensi.</p>
        </div>
        <p v-else class="mobile-support" role="status">
            {{
                status === 'expired'
                    ? 'Posisi perlu diperbarui. Periksa lokasi kembali.'
                    : 'Periksa lokasi sebelum absen.'
            }}
        </p>
        <p v-if="saveError" class="mobile-review-note" role="alert">{{ saveError }}</p>
        <DesignSystemButton
            class="ds-full-width"
            :busy="saving && !pendingEarly"
            :disabled="!canClockIn"
            :aria-describedby="opensAt ? 'clock-in-opening' : undefined"
            @click="clockIn()"
            >{{
                saving && !pendingEarly
                    ? 'Memproses absensi…'
                    : pending && !pendingEarly
                      ? 'Kirim ulang absensi'
                      : 'Absen Masuk'
            }}</DesignSystemButton
        >
        <div v-if="earlyOpen" id="early-clock-in-form" class="portal-stack">
            <div class="ds-field">
                <label for="early-driver-note" class="ds-label">Catatan (opsional)</label>
                <textarea
                    id="early-driver-note"
                    v-model="driverNote"
                    class="mobile-note-input"
                    rows="2"
                    maxlength="1000"
                    :disabled="saving || !!pending"
                    aria-describedby="early-status-hint"
                />
            </div>
            <p id="early-status-hint" class="mobile-support">
                Waktu lebih awal menunggu verifikasi GA.
            </p>
            <DesignSystemButton
                class="ds-full-width"
                tone="secondary"
                :busy="saving && pendingEarly"
                :disabled="!canSubmitEarly"
                @click="clockIn(true)"
                >{{
                    pending && pendingEarly && !saving ? 'Kirim ulang pengajuan' : 'Kirim pengajuan'
                }}</DesignSystemButton
            >
        </div>
        <button
            v-if="earlyOpen || canRequestEarly"
            type="button"
            class="portal-inline-link disabled:opacity-50"
            :disabled="busy || !!pending"
            :aria-expanded="earlyOpen"
            aria-controls="early-clock-in-form"
            @click="earlyOpen = !earlyOpen"
        >
            {{ earlyOpen ? 'Batal' : 'Ajukan Absen Lebih Awal' }}
        </button>
        <DesignSystemButton
            class="ds-full-width"
            tone="secondary"
            :busy="busy && !saving"
            :disabled="saving || !!pending"
            @click="check"
            ><LocateFixed v-if="!busy" class="ds-icon" aria-hidden="true" />{{
                busy ? 'Memeriksa lokasi…' : status === 'idle' ? 'Cek lokasi' : 'Cek ulang lokasi'
            }}</DesignSystemButton
        >
    </section>
</template>
