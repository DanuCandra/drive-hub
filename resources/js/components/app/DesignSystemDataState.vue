<script setup lang="ts">
import { CalendarDays, CloudOff } from '@lucide/vue';
import DesignSystemButton from './DesignSystemButton.vue';

withDefaults(defineProps<{ state: 'loading' | 'empty' | 'error'; passengerName?: string }>(), {
    passengerName: 'Omura',
});
defineEmits<{ retry: []; start: [] }>();
</script>

<template>
    <section
        v-if="state === 'loading'"
        class="ds-loading"
        role="status"
        aria-label="Memuat layanan"
    >
        <span class="ds-sr-only">Memuat layanan…</span>
        <div aria-hidden="true">
            <h2 class="ds-skeleton ds-skeleton-copy ds-skeleton-heading">Layanan hari ini</h2>
            <p class="ds-section-note ds-skeleton ds-skeleton-copy">
                Pagi dan pulang dalam satu sesi kerja
            </p>
        </div>
        <div class="ds-service-panel ds-skeleton-panel" aria-hidden="true">
            <div class="ds-person-row">
                <span class="ds-person-icon ds-skeleton" />
                <h3 class="ds-user-name ds-skeleton ds-skeleton-copy">{{ passengerName }}</h3>
            </div>
            <p class="ds-vehicle-note ds-skeleton ds-skeleton-copy">Asal AST · H 9071 AS</p>
            <div class="ds-phase">
                <h4 class="ds-skeleton ds-skeleton-copy ds-skeleton-heading">
                    <span class="ds-small-icon" />Pagi
                </h4>
                <dl class="ds-schedule">
                    <div>
                        <dt class="ds-skeleton ds-skeleton-copy">Standar berangkat</dt>
                        <dd class="ds-skeleton ds-skeleton-copy">00:00</dd>
                    </div>
                    <div>
                        <dt class="ds-skeleton ds-skeleton-copy">Target jemput</dt>
                        <dd class="ds-skeleton ds-skeleton-copy">00:00</dd>
                    </div>
                </dl>
                <span class="ds-badge ds-skeleton ds-skeleton-copy"
                    ><span class="ds-small-icon" />Menunggu konfirmasi</span
                >
            </div>
            <div class="ds-phase">
                <h4 class="ds-skeleton ds-skeleton-copy ds-skeleton-heading">
                    <span class="ds-small-icon" />Pulang
                </h4>
                <p class="ds-return-note ds-skeleton ds-skeleton-copy">
                    <strong>Dilanjutkan pada sesi yang sama.</strong><br />Konfirmasi User menjadi
                    bukti layanan.
                </p>
            </div>
        </div>
        <div class="ds-skeleton ds-skeleton--action" aria-hidden="true" />
    </section>
    <section v-else-if="state === 'empty'" class="ds-data-state" aria-labelledby="ds-empty-title">
        <CalendarDays class="ds-state-icon" aria-hidden="true" />
        <h2 id="ds-empty-title">Belum ada layanan</h2>
        <p>Pilih User dan kendaraan untuk menyiapkan layanan hari ini.</p>
        <DesignSystemButton @click="$emit('start')">Pilih layanan</DesignSystemButton>
    </section>
    <section v-else class="ds-data-state" role="alert" aria-labelledby="ds-error-title">
        <CloudOff class="ds-state-icon" aria-hidden="true" />
        <h2 id="ds-error-title">Layanan belum dapat dimuat</h2>
        <p>Coba lagi untuk menampilkan layanan hari ini.</p>
        <DesignSystemButton tone="secondary" @click="$emit('retry')">Coba lagi</DesignSystemButton>
    </section>
</template>
